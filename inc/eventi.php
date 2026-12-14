<?php
declare(strict_types=1);

function tipi_evento_validi(): array
{
    return [
        'click',
        'drag',
        'resize',
        'modifica_testo',
        'modifica_colore',
        'modifica_font',
        'modifica_dimensione',
        'navigazione',
        'errore',
        'compito',
        'salva_pagina',
        'apri_versione',
    ];
}

function esiti_evento_validi(): array
{
    return ['ok', 'errore', 'parziale', 'annullato'];
}

function tipi_evento_stile(): array
{
    return ['modifica_testo', 'modifica_colore', 'modifica_font', 'modifica_dimensione'];
}

function valida_valore_evento(string $tipo, ?string $valore): void
{
    if (!in_array($tipo, tipi_evento_stile(), true)) {
        return;
    }

    if ($valore === null || trim($valore) === '') {
        throw new InvalidArgumentException('Il valore della modifica è obbligatorio.');
    }

    $dati = json_decode($valore, true);
    if (!is_array($dati) || json_last_error() !== JSON_ERROR_NONE) {
        throw new InvalidArgumentException('Il valore della modifica non è un JSON valido.');
    }

    if ($tipo === 'modifica_testo') {
        $testo = $dati['testo'] ?? null;
        if (!is_string($testo) || trim($testo) === '' || mb_strlen($testo) > 500) {
            throw new InvalidArgumentException('Il testo deve contenere da 1 a 500 caratteri.');
        }
        return;
    }

    if ($tipo === 'modifica_colore') {
        $proprieta = $dati['proprieta'] ?? null;
        $colore = $dati['colore'] ?? null;

        if (!is_string($proprieta) || !in_array($proprieta, ['testo', 'sfondo'], true)) {
            throw new InvalidArgumentException('La proprietà del colore non è prevista.');
        }

        if (!is_string($colore) || preg_match('/^#[0-9a-fA-F]{6}$/', $colore) !== 1) {
            throw new InvalidArgumentException('Il colore deve essere nel formato #RRGGBB.');
        }
        return;
    }

    if ($tipo === 'modifica_font') {
        $font = $dati['font'] ?? null;
        $consentiti = ['Predefinito', 'Arial', 'Verdana', 'Georgia', 'Courier New', 'Times New Roman'];

        if (!is_string($font) || !in_array($font, $consentiti, true)) {
            throw new InvalidArgumentException('Il carattere scelto non è previsto.');
        }
        return;
    }

    $proprieta = $dati['proprieta'] ?? null;
    $dimensione = $dati['dimensione'] ?? null;

    if (!is_string($proprieta) || !in_array($proprieta, ['testo', 'bottone'], true)) {
        throw new InvalidArgumentException('La proprietà della dimensione non è prevista.');
    }

    if (is_string($dimensione) && preg_match('/^\d+$/', $dimensione) === 1) {
        $dimensione = (int) $dimensione;
    }

    if (!is_int($dimensione)) {
        throw new InvalidArgumentException('La dimensione deve essere un numero intero.');
    }

    $minimo = $proprieta === 'testo' ? 12 : 44;
    $massimo = $proprieta === 'testo' ? 48 : 96;

    if ($dimensione < $minimo || $dimensione > $massimo) {
        throw new InvalidArgumentException(
            'La dimensione deve essere compresa tra ' . $minimo . ' e ' . $massimo . ' px.'
        );
    }
}

function salva_evento(
    PDO $pdo,
    int $sessioneId,
    string $tipo,
    string $target,
    ?string $valore = null,
    string $esito = 'ok'
): int {
    if ($sessioneId <= 0) {
        throw new InvalidArgumentException('La sessione dell\'evento non è valida.');
    }

    if (!in_array($tipo, tipi_evento_validi(), true)) {
        throw new InvalidArgumentException('Il tipo di evento non è previsto.');
    }

    valida_valore_evento($tipo, $valore);

    $target = trim($target);
    if ($target === '' || mb_strlen($target) > 255) {
        throw new InvalidArgumentException('Il target dell\'evento è obbligatorio e non può superare 255 caratteri.');
    }

    if ($valore !== null && mb_strlen($valore) > 5000) {
        throw new InvalidArgumentException('Il valore dell\'evento non può superare 5000 caratteri.');
    }

    if (!in_array($esito, esiti_evento_validi(), true)) {
        throw new InvalidArgumentException('L\'esito dell\'evento non è previsto.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO eventi (sessione_id, tipo, target, valore, esito)
         VALUES (:sessione_id, :tipo, :target, :valore, :esito)'
    );
    $stmt->execute([
        ':sessione_id' => $sessioneId,
        ':tipo' => $tipo,
        ':target' => $target,
        ':valore' => $valore,
        ':esito' => $esito,
    ]);

    return (int) $pdo->lastInsertId();
}

function trova_evento(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, sessione_id, tipo, target, valore, esito, ora
         FROM eventi
         WHERE id = :id'
    );
    $stmt->execute([':id' => $id]);
    $evento = $stmt->fetch();

    return $evento === false ? null : $evento;
}

function elenca_eventi_sessione(PDO $pdo, int $sessioneId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, sessione_id, tipo, target, valore, esito, ora
         FROM eventi
         WHERE sessione_id = :sessione_id
         ORDER BY ora, id'
    );
    $stmt->execute([':sessione_id' => $sessioneId]);

    return $stmt->fetchAll();
}
