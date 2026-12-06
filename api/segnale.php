<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/azioni.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/segnali.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    risposta_json(405, errore_json('Metodo non consentito. Usa POST.'));
}

$dati = leggi_input();
$sessioneId = filter_var($dati['sessione_id'] ?? null, FILTER_VALIDATE_INT);
$tipo = trim((string) ($dati['tipo'] ?? ''));
$elemento = isset($dati['elemento']) ? trim((string) $dati['elemento']) : null;
$valore = isset($dati['valore']) ? trim((string) $dati['valore']) : null;
$dettaglio = isset($dati['dettaglio']) ? trim((string) $dati['dettaglio']) : null;

if ($sessioneId === false || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

if ($tipo === '' || mb_strlen($tipo) > 50) {
    risposta_json(422, errore_json('Il tipo di segnale è obbligatorio e non può superare 50 caratteri.'));
}

if (!tipo_segnale_valido($tipo)) {
    risposta_json(422, errore_json('Il tipo di segnale non è previsto.'));
}

if ($elemento !== null && mb_strlen($elemento) > 255) {
    risposta_json(422, errore_json('L\'elemento o la zona non possono superare 255 caratteri.'));
}

if ($valore === null || $valore === '' || mb_strlen($valore) > 255) {
    risposta_json(422, errore_json('Il valore del segnale è obbligatorio e non può superare 255 caratteri.'));
}

if ($dettaglio !== null && mb_strlen($dettaglio) > 1000) {
    risposta_json(422, errore_json('Il dettaglio del segnale non può superare 1000 caratteri.'));
}

if (in_array($tipo, ['permanenza', 'ritorni'], true) && ($elemento === null || $elemento === '')) {
    risposta_json(422, errore_json('Il segnale deve indicare un elemento o una zona.'));
}

try {
    $pdo = connessione_db();
    if (trova_sessione($pdo, $sessioneId) === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $idSegnale = salva_segnale($pdo, $sessioneId, $tipo, $elemento, $valore, $dettaglio);
    risposta_json(201, ['ok' => true, 'segnale_id' => $idSegnale]);
} catch (InvalidArgumentException $e) {
    risposta_json(422, errore_json($e->getMessage()));
} catch (PDOException $e) {
    error_log('Errore salvataggio segnale: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare il segnale. Riprova.'));
}
