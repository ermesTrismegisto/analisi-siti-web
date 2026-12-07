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
    ];
}

function esiti_evento_validi(): array
{
    return ['ok', 'errore', 'parziale', 'annullato'];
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
