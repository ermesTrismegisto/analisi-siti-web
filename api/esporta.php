<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/azioni.php';
require_once __DIR__ . '/../inc/csv.php';
require_once __DIR__ . '/../inc/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    risposta_json(405, errore_json('Metodo non consentito. Usa GET.'));
}

$sessioneId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($sessioneId === false || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

try {
    $pdo = connessione_db();
    $sessione = trova_sessione($pdo, $sessioneId);
    if ($sessione === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $csv = csv_con_bom(genera_csv(righe_csv_sessione($pdo, $sessioneId)));
    $nomeFile = nome_file_csv($sessione);

    http_response_code(200);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomeFile . '"');
    header('Content-Length: ' . strlen($csv));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $csv;
    exit;
} catch (PDOException $e) {
    error_log('Errore esportazione CSV: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile preparare il file CSV. Riprova.'));
}
