<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/sessioni.php';
require_once __DIR__ . '/../inc/eventi.php';
require_once __DIR__ . '/../inc/metriche.php';
require_once __DIR__ . '/../inc/export.php';
require_once __DIR__ . '/../inc/db.php';

richiedi_get();

$idGrezzo = $_GET['id'] ?? null;
$formatoGrezzo = $_GET['formato'] ?? '';
$sessioneId = filter_var($idGrezzo, FILTER_VALIDATE_INT);
$formato = is_scalar($formatoGrezzo) ? trim((string) $formatoGrezzo) : '';

if ($sessioneId === false || $sessioneId === null || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

if (!in_array($formato, export_formati_validi(), true)) {
    risposta_json(422, errore_json('Formato di export non valido.'));
}

try {
    $pdo = connessione_db();
    $sessione = trova_sessione($pdo, $sessioneId);

    if ($sessione === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $eventi = elenca_eventi_sessione($pdo, $sessioneId);
    $metriche = calcola_metriche($sessione, $eventi);
    $contenuto = export_contenuto($sessione, $eventi, $metriche, $formato);
    $nomeFile = export_nome_file($sessione, $formato);

    http_response_code(200);
    header('Content-Type: ' . export_content_type($formato));
    header('Content-Disposition: attachment; filename="' . $nomeFile . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo $contenuto;
    exit;
} catch (PDOException $e) {
    error_log('Errore API export: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile generare l\'export. Riprova.'));
} catch (RuntimeException $e) {
    error_log('Errore generazione export: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile generare il file. Riprova.'));
}
