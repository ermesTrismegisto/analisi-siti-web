<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/sessioni.php';
require_once __DIR__ . '/../inc/eventi.php';
require_once __DIR__ . '/../inc/metriche.php';
require_once __DIR__ . '/../inc/db.php';

richiedi_get();

$idGrezzo = $_GET['id'] ?? null;
$sessioneId = filter_var($idGrezzo, FILTER_VALIDATE_INT);

if ($sessioneId === false || $sessioneId === null || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

try {
    $pdo = connessione_db();
    $sessione = trova_sessione($pdo, $sessioneId);

    if ($sessione === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $eventi = elenca_eventi_sessione($pdo, $sessioneId);
    $metriche = calcola_metriche($sessione, $eventi);

    $risposta = ['ok' => true];
    foreach ($metriche as $chiave => $valore) {
        $risposta[$chiave] = $valore;
    }
    $risposta['aggiornato_il'] = date('Y-m-d H:i:s');

    risposta_json(200, $risposta);
} catch (PDOException $e) {
    error_log('Errore API metriche: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile calcolare le metriche. Riprova.'));
}
