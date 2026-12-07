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

function elenca_sessioni(PDO $pdo, int $limite = 20): array
{
    $limite = max(1, min(100, $limite));
    $stmt = $pdo->query(
        'SELECT id, pseudonimo, url, creato_il FROM sessioni ORDER BY id DESC LIMIT ' . $limite
    );

    return $stmt->fetchAll();
}
