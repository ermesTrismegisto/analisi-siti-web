<?php
declare(strict_types=1);

function crea_sessione(PDO $pdo, string $pseudonimo, string $url): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO sessioni (pseudonimo, url) VALUES (:pseudonimo, :url)'
    );
    $stmt->execute([
        ':pseudonimo' => trim($pseudonimo),
        ':url' => trim($url),
    ]);

    return (int) $pdo->lastInsertId();
}

function trova_sessione(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, pseudonimo, url, creato_il FROM sessioni WHERE id = :id'
    );
    $stmt->execute([':id' => $id]);
    $sessione = $stmt->fetch();

    return $sessione === false ? null : $sessione;
}

function salva_azione(
    PDO $pdo,
    int $sessioneId,
    string $tipo,
    string $elemento,
    ?string $valorePrima,
    ?string $valoreDopo,
    ?string $dettaglio = null
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO azioni
            (sessione_id, tipo, elemento, valore_prima, valore_dopo, dettaglio)
         VALUES
            (:sessione_id, :tipo, :elemento, :valore_prima, :valore_dopo, :dettaglio)'
    );
    $stmt->execute([
        ':sessione_id' => $sessioneId,
        ':tipo' => trim($tipo),
        ':elemento' => trim($elemento),
        ':valore_prima' => $valorePrima,
        ':valore_dopo' => $valoreDopo,
        ':dettaglio' => $dettaglio,
    ]);

    return (int) $pdo->lastInsertId();
}

function zone_spostamento(): array
{
    return ['Zona alta', 'Zona bassa'];
}

function elementi_spostabili(): array
{
    return ['immagine', 'bottone', 'video'];
}

function zona_spostamento_valida(string $zona): bool
{
    return in_array($zona, zone_spostamento(), true);
}

function elemento_spostabile_valido(string $elemento): bool
{
    return in_array($elemento, elementi_spostabili(), true);
}

function salva_spostamento(
    PDO $pdo,
    int $sessioneId,
    string $elemento,
    string $zonaPartenza,
    string $zonaArrivo
): int {
    if (!elemento_spostabile_valido($elemento)) {
        throw new InvalidArgumentException('Elemento da spostare non valido.');
    }

    if (!zona_spostamento_valida($zonaPartenza) || !zona_spostamento_valida($zonaArrivo)) {
        throw new InvalidArgumentException('Zona di spostamento non valida.');
    }

    if ($zonaPartenza === $zonaArrivo) {
        throw new InvalidArgumentException('La zona di arrivo deve essere diversa da quella di partenza.');
    }

    return salva_azione(
        $pdo,
        $sessioneId,
        'sposta',
        $elemento,
        $zonaPartenza,
        $zonaArrivo,
        'Spostato da ' . $zonaPartenza . ' a ' . $zonaArrivo
    );
}
