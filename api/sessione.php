<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/validazione.php';
require_once __DIR__ . '/../inc/sessioni.php';
require_once __DIR__ . '/../inc/db.php';

richiedi_post();

$dati = leggi_input();
$pseudonimoGrezzo = $dati['pseudonimo'] ?? null;
$urlGrezzo = $dati['url'] ?? null;

if (!is_scalar($pseudonimoGrezzo) || !is_scalar($urlGrezzo)) {
    risposta_json(422, errore_json('Inserisci uno pseudonimo e un URL locale come testo.'));
}

$pseudonimo = trim((string) $pseudonimoGrezzo);
$url = trim((string) $urlGrezzo);

if (!valida_pseudonimo($pseudonimo)) {
    risposta_json(
        422,
        errore_json('Il nome fittizio è obbligatorio, non può superare 50 caratteri e non può contenere email o dati personali.')
    );
}

if (!valida_url_locale($url)) {
    risposta_json(422, errore_json('Usa un indirizzo locale: http://localhost/... oppure http://127.0.0.1/....'));
}

try {
    $pdo = connessione_db();
    $idSessione = crea_sessione($pdo, $pseudonimo, $url);
    $sessione = trova_sessione($pdo, $idSessione);

    risposta_json(201, [
        'ok' => true,
        'sessione_id' => $idSessione,
        'pseudonimo' => $pseudonimo,
        'url' => $url,
        'creato_il' => $sessione['creato_il'] ?? null,
    ]);
} catch (PDOException $e) {
    error_log('Errore API creazione sessione: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare la sessione. Riprova.'));
}
