<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/azioni.php';
require_once __DIR__ . '/../inc/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    risposta_json(405, errore_json('Metodo non consentito. Usa POST.'));
}

$dati = leggi_input();
$sessioneId = filter_var($dati['sessione_id'] ?? null, FILTER_VALIDATE_INT);
$tipo = trim((string) ($dati['tipo'] ?? ''));
$elemento = trim((string) ($dati['elemento'] ?? ''));
$valorePrima = isset($dati['valore_prima']) ? (string) $dati['valore_prima'] : null;
$valoreDopo = isset($dati['valore_dopo']) ? (string) $dati['valore_dopo'] : null;
$dettaglio = isset($dati['dettaglio']) ? (string) $dati['dettaglio'] : null;

if ($sessioneId === false || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

if ($tipo === '' || mb_strlen($tipo) > 50) {
    risposta_json(422, errore_json('Il tipo di azione è obbligatorio e non può superare 50 caratteri.'));
}

if ($elemento === '' || mb_strlen($elemento) > 255) {
    risposta_json(422, errore_json('L\'elemento è obbligatorio e non può superare 255 caratteri.'));
}

try {
    $pdo = connessione_db();
    if (trova_sessione($pdo, $sessioneId) === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $idAzione = salva_azione(
        $pdo,
        $sessioneId,
        $tipo,
        $elemento,
        $valorePrima,
        $valoreDopo,
        $dettaglio
    );
    risposta_json(201, ['ok' => true, 'azione_id' => $idAzione]);
} catch (PDOException $e) {
    error_log('Errore salvataggio azione: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare l\'azione. Riprova.'));
}
