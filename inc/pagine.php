<?php
declare(strict_types=1);

require_once __DIR__ . '/validazione.php';

// Limite della pagina salvata: le pagine di prova pesano pochi KB.
const PAGINA_DIMENSIONE_MASSIMA = 2097152;

function cartella_pagine_salvate(): string
{
    $cartella = getenv('ANALISI_PAGINE_SALVATE');
    if (is_string($cartella) && trim($cartella) !== '') {
        return rtrim(trim($cartella), '/\\');
    }

    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'pagine-salvate';
}

function percorso_pagina_salvata(int $sessioneId): string
{
    if ($sessioneId <= 0) {
        throw new InvalidArgumentException('La sessione indicata non è valida.');
    }

    // Il nome file dipende solo dall'id numerico: nessun input testuale nel percorso.
    return cartella_pagine_salvate() . DIRECTORY_SEPARATOR . 'sessione-' . $sessioneId . '.html';
}

function pagina_salvata_esiste(int $sessioneId): bool
{
    return $sessioneId > 0 && is_file(percorso_pagina_salvata($sessioneId));
}

function data_pagina_salvata(int $sessioneId): ?int
{
    if (!pagina_salvata_esiste($sessioneId)) {
        return null;
    }

    $data = filemtime(percorso_pagina_salvata($sessioneId));
    return $data === false ? null : $data;
}

function url_pagina_salvata(int $sessioneId): string
{
    $versione = data_pagina_salvata($sessioneId) ?? 0;
    return 'pagina-salvata.php?id=' . $sessioneId . '&v=' . $versione;
}

function normalizza_valore_url(string $valore): string
{
    // I browser ignorano spazi e caratteri di controllo: "java\tscript:" vale "javascript:".
    return strtolower((string) preg_replace('/[\x00-\x20]+/', '', $valore));
}

function valore_url_pericoloso(string $valore): bool
{
    $normalizzato = normalizza_valore_url(html_entity_decode($valore, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if (str_starts_with($normalizzato, 'javascript:') || str_starts_with($normalizzato, 'vbscript:')) {
        return true;
    }

    return str_starts_with($normalizzato, 'data:') && !str_starts_with($normalizzato, 'data:image/');
}

// Script e contenuti incorporati possono arrivare solo da percorsi relativi o da host locali.
function url_risorsa_sicura(string $valore): bool
{
    $normalizzato = normalizza_valore_url($valore);
    if ($normalizzato === '' || valore_url_pericoloso($valore)) {
        return false;
    }

    $haSchema = preg_match('/^[a-z][a-z0-9+.-]*:/', $normalizzato) === 1;
    if (!$haSchema && !str_starts_with($normalizzato, '//')) {
        return true;
    }

    return e_url_locale(trim($valore));
}

function carica_documento_html(string $html): DOMDocument
{
    $documento = new DOMDocument('1.0', 'UTF-8');
    $precedente = libxml_use_internal_errors(true);

    // L'istruzione xml forza la lettura in UTF-8 (accenti italiani corretti).
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($precedente);

    foreach (iterator_to_array($documento->childNodes) as $nodo) {
        if ($nodo->nodeType === XML_PI_NODE) {
            $documento->removeChild($nodo);
        }
    }

    return $documento;
}

function nodi_xpath(DOMXPath $xpath, string $espressione): array
{
    $risultato = $xpath->query($espressione);
    return $risultato === false ? [] : iterator_to_array($risultato);
}

function rimuovi_nodi(DOMXPath $xpath, string $espressione): void
{
    foreach (nodi_xpath($xpath, $espressione) as $nodo) {
        if ($nodo->parentNode !== null) {
            $nodo->parentNode->removeChild($nodo);
        }
    }
}

function rimuovi_tracce_editor(DOMXPath $xpath): void
{
    rimuovi_nodi($xpath, '//style[@id="stile-editor-v2"]');
    rimuovi_nodi($xpath, '//*[@data-editor-maniglia]');
    rimuovi_nodi($xpath, '//script[@data-editor-interact]');

    foreach (nodi_xpath($xpath, '//*[@data-editor-selezionato]') as $elemento) {
        $elemento->removeAttribute('data-editor-selezionato');
    }

    foreach (nodi_xpath($xpath, '//*[contains(@class, "editor-v2-")]') as $elemento) {
        $classi = preg_split('/\s+/', trim($elemento->getAttribute('class'))) ?: [];
        $classi = array_filter($classi, static fn (string $classe): bool => !str_starts_with($classe, 'editor-v2-'));

        if ($classi === []) {
            $elemento->removeAttribute('class');
        } else {
            $elemento->setAttribute('class', implode(' ', $classi));
        }
    }
}

function rimuovi_contenuti_pericolosi(DOMXPath $xpath): void
{
    rimuovi_nodi($xpath, '//object | //embed | //base | //meta[@http-equiv]');

    // Restano solo script esterni locali: gli script inline non vengono salvati.
    foreach (nodi_xpath($xpath, '//script | //iframe | //frame') as $elemento) {
        $sorgente = $elemento->getAttribute('src');
        if ($sorgente === '' && strtolower($elemento->nodeName) !== 'script') {
            continue;
        }
        if (!url_risorsa_sicura($sorgente) && $elemento->parentNode !== null) {
            $elemento->parentNode->removeChild($elemento);
        }
    }

    foreach (nodi_xpath($xpath, '//*[@*]') as $elemento) {
        foreach (iterator_to_array($elemento->attributes) as $attributo) {
            $nome = strtolower($attributo->nodeName);
            if (str_starts_with($nome, 'on') || $nome === 'srcdoc' || valore_url_pericoloso($attributo->nodeValue ?? '')) {
                $elemento->removeAttribute($attributo->nodeName);
            }
        }
    }
}

function prepara_intestazione(DOMDocument $documento, string $urlBase): void
{
    $html = $documento->documentElement;
    if ($html === null) {
        $html = $documento->appendChild($documento->createElement('html'));
    }

    $head = $documento->getElementsByTagName('head')->item(0);
    if ($head === null) {
        $head = $documento->createElement('head');
        $html->insertBefore($head, $html->firstChild);
    }

    foreach (iterator_to_array($head->getElementsByTagName('meta')) as $meta) {
        if ($meta->hasAttribute('charset')) {
            $head->removeChild($meta);
        }
    }

    // La base fa trovare CSS e immagini relativi alla pagina originale.
    $base = $documento->createElement('base');
    $base->setAttribute('href', $urlBase);
    $head->insertBefore($base, $head->firstChild);

    $charset = $documento->createElement('meta');
    $charset->setAttribute('charset', 'utf-8');
    $head->insertBefore($charset, $head->firstChild);
}

function pulisci_html_pagina(string $html, string $urlBase): string
{
    if (!valida_url_locale($urlBase)) {
        throw new InvalidArgumentException('L\'indirizzo della pagina originale non è locale.');
    }

    $documento = carica_documento_html($html);
    $xpath = new DOMXPath($documento);

    rimuovi_tracce_editor($xpath);
    rimuovi_contenuti_pericolosi($xpath);
    prepara_intestazione($documento, trim($urlBase));

    if ($documento->getElementsByTagName('body')->item(0) === null) {
        throw new InvalidArgumentException('Il contenuto inviato non è una pagina HTML.');
    }

    return "<!DOCTYPE html>\n" . $documento->saveHTML($documento->documentElement) . "\n";
}

function salva_pagina_sessione(int $sessioneId, string $htmlPulito): int
{
    $percorso = percorso_pagina_salvata($sessioneId);
    $cartella = dirname($percorso);

    if (!is_dir($cartella) && !mkdir($cartella, 0775, true) && !is_dir($cartella)) {
        throw new RuntimeException('Cartella delle pagine salvate non disponibile.');
    }

    // Scrittura su file temporaneo e rinomina: niente pagine salvate a metà.
    $temporaneo = $percorso . '.tmp';
    $byte = file_put_contents($temporaneo, $htmlPulito, LOCK_EX);
    if ($byte === false) {
        throw new RuntimeException('Scrittura della pagina non riuscita.');
    }

    if (is_file($percorso)) {
        unlink($percorso);
    }
    if (!rename($temporaneo, $percorso)) {
        @unlink($temporaneo);
        throw new RuntimeException('Scrittura della pagina non riuscita.');
    }

    clearstatcache(true, $percorso);
    return $byte;
}
