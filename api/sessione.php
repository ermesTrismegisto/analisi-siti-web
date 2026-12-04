<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/validazione.php';
require_once __DIR__ . '/../inc/azioni.php';
require_once __DIR__ . '/../inc/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    risposta_json(405, errore_json('Metodo non consentito. Usa POST.'));
}

$dati = leggi_input();
$pseudonimo = trim((string) ($dati['pseudonimo'] ?? ''));
$url = trim((string) ($dati['url'] ?? ''));

if (!valida_pseudonimo($pseudonimo)) {
    risposta_json(
        422,
        errore_json('Il nome fittizio è obbligatorio, non può superare 50 caratteri e non può contenere email o dati personali.')
    );
}

if (!valida_url($url)) {
    risposta_json(422, errore_json('L\'URL deve iniziare con http:// o https://.'));
}

try {
    $pdo = connessione_db();
    $idSessione = crea_sessione($pdo, $pseudonimo, $url);
    risposta_json(201, [
        'ok' => true,
        'sessione_id' => $idSessione,
        'pseudonimo' => $pseudonimo,
        'url' => $url,
    ]);
} catch (PDOException $e) {
    error_log('Errore creazione sessione: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare la sessione. Riprova.'));
}
