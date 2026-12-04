<?php
declare(strict_types=1);

function configurazione_db(): array
{
    return require __DIR__ . '/config.php';
}

function opzioni_pdo(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
}

function connessione_server(): PDO
{
    $config = configurazione_db();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['charset']
    );

    return new PDO($dsn, $config['user'], $config['pass'], opzioni_pdo());
}

function connessione_db(?string $nome = null): PDO
{
    $config = configurazione_db();
    $nome = $nome ?? $config['name'];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $nome,
        $config['charset']
    );

    return new PDO($dsn, $config['user'], $config['pass'], opzioni_pdo());
}

function connessione_db_test(): PDO
{
    $config = configurazione_db();
    return connessione_db($config['test_name']);
}
