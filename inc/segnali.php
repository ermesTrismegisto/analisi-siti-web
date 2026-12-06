<?php
declare(strict_types=1);

function tipi_segnale_validi(): array
{
    return ['permanenza', 'ritorni', 'caricamento_lento', 'layout_instabile'];
}

function tipo_segnale_valido(string $tipo): bool
{
    return in_array($tipo, tipi_segnale_validi(), true);
}

function etichette_segnali(): array
{
    return [
        'permanenza' => 'Tempo di permanenza',
        'ritorni' => 'Ritorni nella zona',
        'caricamento_lento' => 'Caricamento lento',
        'layout_instabile' => 'Layout instabile',
    ];
}

function soglie_segnali(): array
{
    return [
        'permanenza_ms' => 2500,
        'visite_ritorno' => 3,
        'caricamento_ms' => 1500,
        'layout_px' => 40,
        'layout' => 0.1,
    ];
}

function elenca_segnali_sessione(PDO $pdo, int $sessioneId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, tipo, elemento, valore, dettaglio, ora
         FROM segnali
         WHERE sessione_id = :sessione_id
         ORDER BY ora, id'
    );
    $stmt->execute([':sessione_id' => $sessioneId]);

    return $stmt->fetchAll();
}

function salva_segnale(
    PDO $pdo,
    int $sessioneId,
    string $tipo,
    ?string $elemento,
    ?string $valore,
    ?string $dettaglio = null
): int {
    if ($sessioneId <= 0) {
        throw new InvalidArgumentException('La sessione del segnale non è valida.');
    }

    $tipo = trim($tipo);
    if (!tipo_segnale_valido($tipo)) {
        throw new InvalidArgumentException('Il tipo di segnale non è previsto.');
    }

    $elemento = $elemento === null || trim($elemento) === '' ? null : trim($elemento);
    $valore = $valore === null ? null : trim($valore);
    $dettaglio = $dettaglio === null || trim($dettaglio) === '' ? null : trim($dettaglio);

    if ($valore === null || $valore === '') {
        throw new InvalidArgumentException('Il valore del segnale è obbligatorio.');
    }

    if (in_array($tipo, ['permanenza', 'ritorni'], true) && $elemento === null) {
        throw new InvalidArgumentException('Il segnale deve indicare un elemento o una zona.');
    }

    if (mb_strlen($tipo) > 50
        || ($elemento !== null && mb_strlen($elemento) > 255)
        || mb_strlen($valore) > 255
        || ($dettaglio !== null && mb_strlen($dettaglio) > 1000)
    ) {
        throw new InvalidArgumentException('I dati del segnale sono troppo lunghi.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO segnali (sessione_id, tipo, elemento, valore, dettaglio)
         VALUES (:sessione_id, :tipo, :elemento, :valore, :dettaglio)'
    );
    $stmt->execute([
        ':sessione_id' => $sessioneId,
        ':tipo' => $tipo,
        ':elemento' => $elemento,
        ':valore' => $valore,
        ':dettaglio' => $dettaglio,
    ]);

    return (int) $pdo->lastInsertId();
}
