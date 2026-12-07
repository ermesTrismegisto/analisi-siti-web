<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/api.php';
require_once __DIR__ . '/../inc/eventi.php';
require_once __DIR__ . '/../inc/sessioni.php';
require_once __DIR__ . '/../inc/db.php';

richiedi_post();

$dati = leggi_input();
$sessioneId = filter_var($dati['sessione_id'] ?? null, FILTER_VALIDATE_INT);
$tipoGrezzo = $dati['tipo'] ?? null;
$targetGrezzo = $dati['target'] ?? null;
$valoreGrezzo = $dati['valore'] ?? null;
$esitoGrezzo = $dati['esito'] ?? 'ok';

if ($sessioneId === false || $sessioneId === null || $sessioneId <= 0) {
    risposta_json(422, errore_json('La sessione indicata non è valida.'));
}

if (!is_scalar($tipoGrezzo) || !is_scalar($targetGrezzo) || !is_scalar($esitoGrezzo)) {
    risposta_json(422, errore_json('Tipo, target ed esito devono essere testo.'));
}

if ($valoreGrezzo !== null && !is_scalar($valoreGrezzo)) {
    risposta_json(422, errore_json('Il valore dell\'evento deve essere testo o un numero.'));
}

$tipo = trim((string) $tipoGrezzo);
$target = trim((string) $targetGrezzo);
$valore = $valoreGrezzo === null ? null : (string) $valoreGrezzo;
$esito = trim((string) $esitoGrezzo);

if ($tipo === '' || !in_array($tipo, tipi_evento_validi(), true)) {
    risposta_json(422, errore_json('Il tipo di evento non è previsto.'));
}

if ($target === '' || mb_strlen($target) > 255) {
    risposta_json(422, errore_json('Il target è obbligatorio e non può superare 255 caratteri.'));
}

if ($valore !== null && mb_strlen($valore) > 5000) {
    risposta_json(422, errore_json('Il valore dell\'evento non può superare 5000 caratteri.'));
}

if (!in_array($esito, esiti_evento_validi(), true)) {
    risposta_json(422, errore_json('L\'esito dell\'evento non è previsto.'));
}

try {
    $pdo = connessione_db();
    if (trova_sessione($pdo, $sessioneId) === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    $idEvento = salva_evento($pdo, $sessioneId, $tipo, $target, $valore, $esito);
    $evento = trova_evento($pdo, $idEvento);

    risposta_json(201, [
        'ok' => true,
        'evento_id' => $idEvento,
        'sessione_id' => (int) ($evento['sessione_id'] ?? $sessioneId),
        'tipo' => $evento['tipo'] ?? $tipo,
        'target' => $evento['target'] ?? $target,
        'valore' => $evento['valore'] ?? $valore,
        'esito' => $evento['esito'] ?? $esito,
        'ora' => $evento['ora'] ?? null,
    ]);
} catch (InvalidArgumentException $e) {
    risposta_json(422, errore_json($e->getMessage()));
} catch (PDOException $e) {
    error_log('Errore API salvataggio evento: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare l\'evento. Riprova.'));
}
