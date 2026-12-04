<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/azioni.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/validazione.php';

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

if ($tipo === 'font' && (!valida_dimensione_font($valorePrima) || !valida_dimensione_font($valoreDopo))) {
    risposta_json(422, errore_json('La grandezza del testo deve essere un numero tra 12 e 24 px.'));
}

if ($tipo === 'bottone' && (!valida_dimensione_bottone($valorePrima) || !valida_dimensione_bottone($valoreDopo))) {
    risposta_json(422, errore_json('La grandezza del bottone deve essere un numero tra 12 e 24 px.'));
}

if ($tipo === 'colore' && (!valida_colore_esadecimale($valorePrima) || !valida_colore_esadecimale($valoreDopo))) {
    risposta_json(422, errore_json('Il colore deve essere in formato #RRGGBB.'));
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
