<?php
declare(strict_types=1);

function richiedi_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        risposta_json(405, errore_json('Metodo non consentito. Usa POST.'));
    }
}

function richiedi_get(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        risposta_json(405, errore_json('Metodo non consentito. Usa GET.'));
    }
}

function leggi_input(): array
{
    $tipo = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($tipo, 'application/json') !== false) {
        $corpo = file_get_contents('php://input');
        $dati = json_decode((string) $corpo, true);
        return is_array($dati) ? $dati : [];
    }

    return $_POST;
}

function errore_json(string $messaggio): array
{
    return ['ok' => false, 'errore' => $messaggio];
}

function risposta_json(int $codice, array $dati): void
{
    http_response_code($codice);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dati, JSON_UNESCAPED_UNICODE);
    exit;
}
