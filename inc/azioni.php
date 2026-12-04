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
