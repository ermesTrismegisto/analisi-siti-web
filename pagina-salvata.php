<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/pagine.php';

// Mostra la copia salvata di una sessione; la pagina originale non viene mai toccata.
function risposta_testo(int $codice, string $messaggio): void
{
    http_response_code($codice);
    header('Content-Type: text/plain; charset=utf-8');
    echo $messaggio;
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    risposta_testo(405, 'Metodo non consentito. Usa GET.');
}

$sessioneId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($sessioneId === false || $sessioneId === null || $sessioneId <= 0) {
    risposta_testo(422, 'La sessione indicata non è valida.');
}

// Senza numero di versione si mostra l'ultima salvata.
$versioneGrezza = $_GET['versione'] ?? null;
if ($versioneGrezza === null || $versioneGrezza === '') {
    $versione = ultima_versione_pagina($sessioneId);
    if ($versione === null) {
        risposta_testo(404, 'Questa sessione non ha ancora una pagina salvata.');
    }
} else {
    $numero = filter_var($versioneGrezza, FILTER_VALIDATE_INT);
    if ($numero === false || $numero <= 0) {
        risposta_testo(422, 'La versione indicata non è valida.');
    }
    $versione = trova_versione_pagina($sessioneId, $numero);
    if ($versione === null) {
        risposta_testo(404, 'Questa versione della pagina non esiste.');
    }
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
readfile(percorso_versione_pagina($sessioneId, $versione['numero']));
