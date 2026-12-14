<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/eventi.php';
require_once __DIR__ . '/../inc/pagine.php';
require_once __DIR__ . '/../inc/sessioni.php';
require_once __DIR__ . '/../inc/validazione.php';

richiedi_post();

$dati = leggi_input();
$sessioneId = filter_var($dati['sessione_id'] ?? null, FILTER_VALIDATE_INT);
$html = $dati['html'] ?? null;

if ($sessioneId === false || $sessioneId === null || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

if (!is_string($html) || trim($html) === '') {
    risposta_json(422, errore_json('Non è arrivata nessuna pagina da salvare.'));
}

if (strlen($html) > PAGINA_DIMENSIONE_MASSIMA) {
    risposta_json(422, errore_json('La pagina è troppo grande: il massimo è 2 MB.'));
}

if (stripos($html, '<body') === false) {
    risposta_json(422, errore_json('Il contenuto inviato non è una pagina HTML.'));
}

try {
    $pdo = connessione_db();
    $sessione = trova_sessione($pdo, $sessioneId);
    if ($sessione === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $urlOriginale = (string) $sessione['url'];
    if (!valida_url_locale($urlOriginale)) {
        risposta_json(422, errore_json('La pagina della sessione non è locale: non posso salvarla.'));
    }

    $pulita = pulisci_html_pagina($html, $urlOriginale);
    $versione = salva_nuova_versione($sessioneId, $pulita);
    $nomeFile = basename(percorso_versione_pagina($sessioneId, $versione['numero']));

    salva_evento(
        $pdo,
        $sessioneId,
        'salva_pagina',
        'pagina',
        json_encode(
            ['file' => $nomeFile, 'byte' => $versione['byte'], 'versione' => $versione['numero']],
            JSON_UNESCAPED_UNICODE
        ),
        'ok'
    );

    $descrizione = descrivi_versione_pagina($sessioneId, $versione);
    risposta_json(201, [
        'ok' => true,
        'sessione_id' => $sessioneId,
        'versione' => $versione['numero'],
        'file' => $nomeFile,
        'byte' => $versione['byte'],
        'url' => $descrizione['url'],
        'salvato_il' => date('Y-m-d H:i:s', $versione['data']),
        'versione_salvata' => $descrizione,
    ]);
} catch (InvalidArgumentException $e) {
    risposta_json(422, errore_json($e->getMessage()));
} catch (RuntimeException $e) {
    error_log('Errore salvataggio pagina: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare la pagina. Controlla che la cartella pagine-salvate sia scrivibile.'));
} catch (PDOException $e) {
    error_log('Errore database salvataggio pagina: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare la pagina. Controlla che MySQL sia avviato.'));
}
