<?php
declare(strict_types=1);

// Configurazione locale: i valori possono essere sovrascritti da variabili d'ambiente.
return [
    'host' => getenv('ANALISI_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('ANALISI_DB_PORT') ?: '3306',
    'name' => getenv('ANALISI_DB_NAME') ?: 'analisi_siti_web',
    'test_name' => getenv('ANALISI_DB_NAME_TEST') ?: 'analisi_siti_web_test',
    'user' => getenv('ANALISI_DB_USER') ?: 'root',
    'pass' => getenv('ANALISI_DB_PASS') ?: '',
    'charset' => 'utf8mb4',
];
