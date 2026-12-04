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

if (!tipo_azione_valido($tipo)) {
    risposta_json(422, errore_json('Il tipo di azione non è previsto. Usa font, bottone, colore, sposta, copia, taglia, incolla o cancella.'));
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

if ($tipo === 'sposta') {
    if (!elemento_spostabile_valido($elemento)) {
        risposta_json(422, errore_json('L\'elemento da spostare non è valido. Usa immagine, bottone o video.'));
    }

    $zonaPartenza = $valorePrima ?? '';
    $zonaArrivo = $valoreDopo ?? '';

    if (!zona_spostamento_valida($zonaPartenza) || !zona_spostamento_valida($zonaArrivo)) {
        risposta_json(422, errore_json('La zona di partenza o di arrivo non è valida.'));
    }

    if ($zonaPartenza === $zonaArrivo) {
        risposta_json(422, errore_json('La zona di arrivo deve essere diversa da quella di partenza.'));
    }
}

if (in_array($tipo, ['copia', 'taglia', 'incolla', 'cancella'], true)) {
    if (!elemento_spostabile_valido($elemento)) {
        risposta_json(422, errore_json('L\'elemento scelto non è valido. Usa immagine, bottone o video.'));
    }
}

if (in_array($tipo, ['copia', 'taglia', 'cancella'], true)) {
    if (!zona_spostamento_valida($valorePrima ?? '')) {
        risposta_json(422, errore_json('La zona di partenza non è valida.'));
    }
}

if ($tipo === 'incolla') {
    if (($valorePrima ?? '') !== stato_appunti()) {
        risposta_json(422, errore_json('Non c\'è nulla negli appunti: prima copia o taglia un oggetto.'));
    }

    if (!zona_spostamento_valida($valoreDopo ?? '')) {
        risposta_json(422, errore_json('La zona di destinazione non è valida.'));
    }
}

try {
    $pdo = connessione_db();
    if (trova_sessione($pdo, $sessioneId) === null) {
        risposta_json(404, errore_json('Sessione non trovata.'));
    }

    if ($tipo === 'sposta') {
        $idAzione = salva_spostamento(
            $pdo,
            $sessioneId,
            $elemento,
            (string) $valorePrima,
            (string) $valoreDopo
        );
    } elseif ($tipo === 'copia') {
        $idAzione = salva_copia($pdo, $sessioneId, $elemento, (string) $valorePrima);
    } elseif ($tipo === 'taglia') {
        $idAzione = salva_taglio($pdo, $sessioneId, $elemento, (string) $valorePrima);
    } elseif ($tipo === 'incolla') {
        $idAzione = salva_incolla($pdo, $sessioneId, $elemento, (string) $valoreDopo);
    } elseif ($tipo === 'cancella') {
        $idAzione = salva_cancellazione($pdo, $sessioneId, $elemento, (string) $valorePrima);
    } else {
        $idAzione = salva_azione(
            $pdo,
            $sessioneId,
            $tipo,
            $elemento,
            $valorePrima,
            $valoreDopo,
            $dettaglio
        );
    }

    risposta_json(201, ['ok' => true, 'azione_id' => $idAzione]);
} catch (InvalidArgumentException $e) {
    risposta_json(422, errore_json($e->getMessage()));
} catch (PDOException $e) {
    error_log('Errore salvataggio azione: ' . $e->getMessage());
    risposta_json(500, errore_json('Non è stato possibile salvare l\'azione. Riprova.'));
}
