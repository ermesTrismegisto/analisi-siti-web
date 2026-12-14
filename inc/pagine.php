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

// Ogni salvataggio crea una nuova versione: sessione-<id>-v<numero>.html.
const PAGINA_VERSIONI_MASSIME = 30;

function controlla_id_sessione(int $sessioneId): void
{
    if ($sessioneId <= 0) {
        throw new InvalidArgumentException('La sessione indicata non è valida.');
    }
}

function percorso_versione_pagina(int $sessioneId, int $numero): string
{
    controlla_id_sessione($sessioneId);
    if ($numero <= 0) {
        throw new InvalidArgumentException('La versione indicata non è valida.');
    }

    // Il nome file dipende solo da numeri: nessun input testuale nel percorso.
    return cartella_pagine_salvate() . DIRECTORY_SEPARATOR
        . 'sessione-' . $sessioneId . '-v' . $numero . '.html';
}

// Copia unica creata dal passo 8, prima delle versioni.
function percorso_pagina_precedente(int $sessioneId): string
{
    controlla_id_sessione($sessioneId);
    return cartella_pagine_salvate() . DIRECTORY_SEPARATOR . 'sessione-' . $sessioneId . '.html';
}

function migra_pagina_precedente(int $sessioneId): void
{
    $vecchia = percorso_pagina_precedente($sessioneId);
    $prima = percorso_versione_pagina($sessioneId, 1);

    if (is_file($vecchia) && !is_file($prima)) {
        @rename($vecchia, $prima);
        clearstatcache(true, $prima);
    }
}

function elenca_versioni_pagina(int $sessioneId): array
{
    controlla_id_sessione($sessioneId);
    migra_pagina_precedente($sessioneId);

    $cartella = cartella_pagine_salvate();
    $nomi = is_dir($cartella) ? (scandir($cartella) ?: []) : [];
    $schema = '/^sessione-' . $sessioneId . '-v([1-9][0-9]{0,5})\.html$/';
    $versioni = [];

    foreach ($nomi as $nome) {
        if (preg_match($schema, $nome, $parti) !== 1) {
            continue;
        }

        $percorso = $cartella . DIRECTORY_SEPARATOR . $nome;
        $versioni[] = [
            'numero' => (int) $parti[1],
            'data' => (int) (filemtime($percorso) ?: 0),
            'byte' => (int) (filesize($percorso) ?: 0),
        ];
    }

    usort($versioni, static fn (array $a, array $b): int => $a['numero'] <=> $b['numero']);
    return $versioni;
}

function trova_versione_pagina(int $sessioneId, int $numero): ?array
{
    foreach (elenca_versioni_pagina($sessioneId) as $versione) {
        if ($versione['numero'] === $numero) {
            return $versione;
        }
    }

    return null;
}

function ultima_versione_pagina(int $sessioneId): ?array
{
    $versioni = elenca_versioni_pagina($sessioneId);
    return $versioni === [] ? null : $versioni[count($versioni) - 1];
}

function pagina_salvata_esiste(int $sessioneId): bool
{
    return $sessioneId > 0 && ultima_versione_pagina($sessioneId) !== null;
}

function url_versione_pagina(int $sessioneId, int $numero): string
{
    return 'pagina-salvata.php?id=' . $sessioneId . '&versione=' . $numero;
}

// Dati di una versione pronti per l'editor e per le risposte JSON.
function descrivi_versione_pagina(int $sessioneId, array $versione): array
{
    $numero = (int) $versione['numero'];
    $data = (int) $versione['data'];

    return [
        'numero' => $numero,
        'etichetta' => 'Versione ' . $numero,
        'data_breve' => date('d/m H:i', $data),
        'descrizione' => 'Versione ' . $numero . ', salvata il ' . date('d/m/Y', $data) . ' alle ' . date('H:i', $data),
        'url' => url_versione_pagina($sessioneId, $numero),
    ];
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

function salva_nuova_versione(int $sessioneId, string $htmlPulito): array
{
    controlla_id_sessione($sessioneId);
    $cartella = cartella_pagine_salvate();

    if (!is_dir($cartella) && !mkdir($cartella, 0775, true) && !is_dir($cartella)) {
        throw new RuntimeException('Cartella delle pagine salvate non disponibile.');
    }

    // Il blocco evita che due salvataggi contemporanei usino lo stesso numero di versione.
    $blocco = fopen($cartella . DIRECTORY_SEPARATOR . 'sessione-' . $sessioneId . '.lock', 'c');
    if ($blocco === false || !flock($blocco, LOCK_EX)) {
        throw new RuntimeException('Salvataggio della versione non riuscito.');
    }

    try {
        $versioni = elenca_versioni_pagina($sessioneId);
        if (count($versioni) >= PAGINA_VERSIONI_MASSIME) {
            throw new InvalidArgumentException(
                'Hai già salvato ' . PAGINA_VERSIONI_MASSIME . ' versioni di questa pagina: è il massimo per una sessione.'
            );
        }

        $numero = $versioni === [] ? 1 : $versioni[count($versioni) - 1]['numero'] + 1;
        $percorso = percorso_versione_pagina($sessioneId, $numero);

        // Scrittura su file temporaneo e rinomina: niente pagine salvate a metà.
        $temporaneo = $percorso . '.tmp';
        $byte = file_put_contents($temporaneo, $htmlPulito, LOCK_EX);
        if ($byte === false || !rename($temporaneo, $percorso)) {
            @unlink($temporaneo);
            throw new RuntimeException('Scrittura della pagina non riuscita.');
        }

        clearstatcache(true, $percorso);
        return [
            'numero' => $numero,
            'data' => (int) (filemtime($percorso) ?: time()),
            'byte' => $byte,
        ];
    } finally {
        flock($blocco, LOCK_UN);
        fclose($blocco);
    }
}
