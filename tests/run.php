<?php
declare(strict_types=1);

$radice = dirname(__DIR__);
$totale = 0;
$fallimenti = 0;

function verifica(string $descrizione, bool $esito): void
{
    global $totale, $fallimenti;
    $totale++;

    if ($esito) {
        echo "[OK] {$descrizione}\n";
        return;
    }

    $fallimenti++;
    echo "[KO] {$descrizione}\n";
}

function percorso(string $radice, string $file): string
{
    return $radice . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
}

function file_progetto(string $radice): array
{
    $cartella = new RecursiveDirectoryIterator($radice, FilesystemIterator::SKIP_DOTS);
    $filtro = new RecursiveCallbackFilterIterator(
        $cartella,
        static fn (SplFileInfo $file): bool => $file->isDir() || $file->getExtension() === 'php'
    );

    $percorsi = [];
    foreach (new RecursiveIteratorIterator($filtro) as $file) {
        if ($file->isFile()) {
            $percorsi[] = $file->getPathname();
        }
    }

    sort($percorsi);
    return $percorsi;
}

function controlla_sintassi(string $radice): void
{
    foreach (file_progetto($radice) as $file) {
        $uscita = [];
        $codice = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $uscita, $codice);
        verifica('Sintassi PHP valida: ' . basename($file), $codice === 0);
    }
}

function schema_ha_tabella(string $schema, string $tabella): bool
{
    $pattern = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?'
        . preg_quote($tabella, '/') . '`?\s*\(/i';

    return preg_match($pattern, $schema) === 1;
}

function esegui_schema(PDO $pdo, string $schema): void
{
    $schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? '';
    $schema = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*/im', '', $schema) ?? '';
    $schema = preg_replace('/^\s*USE\s+[^;]+;\s*/im', '', $schema) ?? '';

    foreach (array_filter(array_map('trim', explode(';', $schema))) as $istruzione) {
        $pdo->exec($istruzione);
    }
}

function prepara_database_test(string $radice): PDO
{
    require_once percorso($radice, 'inc/db.php');
    $config = require percorso($radice, 'inc/config.php');
    $nome = (string) ($config['test_name'] ?? 'analisi_siti_web_test');
    $nomeSql = '`' . str_replace('`', '``', $nome) . '`';

    $server = connessione_server();
    $server->exec('DROP DATABASE IF EXISTS ' . $nomeSql);
    $server->exec(
        'CREATE DATABASE ' . $nomeSql
        . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );

    $pdo = connessione_db($nome);
    $schema = (string) file_get_contents(percorso($radice, 'sql/schema.sql'));
    esegui_schema($pdo, $schema);

    return $pdo;
}

function colonne_tabella(PDO $pdo, string $tabella): array
{
    $colonne = [];
    $righe = $pdo->query(
        'SHOW COLUMNS FROM `' . str_replace('`', '``', $tabella) . '`'
    );

    foreach ($righe as $riga) {
        $colonne[] = (string) $riga['Field'];
    }

    return $colonne;
}

$fileRichiesti = [
    'index.php',
    'editor.php',
    'inc/config.php',
    'inc/db.php',
    'inc/validazione.php',
    'inc/sessioni.php',
    'inc/eventi.php',
    'sql/schema.sql',
    'css/stile.css',
    'css/bootstrap.min.css',
    'js/app.js',
    'js/bootstrap.bundle.min.js',
    'vendor/alpine.min.js',
    'vendor/interact.min.js',
    'vendor/chart.umd.min.js',
    'tests/run.php',
];

foreach ($fileRichiesti as $file) {
    verifica('Esiste ' . $file, is_file(percorso($radice, $file)));
}

controlla_sintassi($radice);

$schema = (string) file_get_contents(percorso($radice, 'sql/schema.sql'));
verifica('Schema: tabella sessioni', schema_ha_tabella($schema, 'sessioni'));
verifica('Schema: tabella eventi', schema_ha_tabella($schema, 'eventi'));

$index = (string) file_get_contents(percorso($radice, 'index.php'));
$editor = (string) file_get_contents(percorso($radice, 'editor.php'));
$css = (string) file_get_contents(percorso($radice, 'css/stile.css'));
$appJs = (string) file_get_contents(percorso($radice, 'js/app.js'));

verifica('Home: modulo di avvio sessione', str_contains($index, '<form') && str_contains($index, 'name="pseudonimo"') && str_contains($index, 'name="url"'));
verifica('Home: esempi inclusi AgenteAI', str_contains($index, 'AgenteAI'));
verifica('Home: nessuna risorsa remota', !str_contains($index, 'cdn.') && !str_contains($index, 'https://cdn'));
verifica('Editor: contenitore editor', str_contains($editor, 'id="editor"') && str_contains($editor, 'data-sessione'));
verifica('Editor: anteprima locale', str_contains($editor, 'id="anteprima-pagina"') && str_contains($editor, 'url_per_iframe'));
verifica('CSS: variabili e layout moderno', str_contains($css, ':root') && str_contains($css, 'display: grid') && str_contains($css, '--target-minimo: 44px'));
verifica('CSS: adattamento mobile', str_contains($css, '@media (max-width: 420px)') && str_contains($css, '@media (max-width: 800px)'));
verifica('JS: modulo ES', str_contains($appJs, 'export function') && str_contains($appJs, 'DOMContentLoaded'));

$librerie = [
    'css/bootstrap.min.css',
    'js/bootstrap.bundle.min.js',
    'vendor/alpine.min.js',
    'vendor/interact.min.js',
    'vendor/chart.umd.min.js',
];

foreach ($librerie as $file) {
    verifica('Libreria locale presente: ' . $file, is_file(percorso($radice, $file)) && filesize(percorso($radice, $file)) > 1000);
}

require_once percorso($radice, 'inc/validazione.php');
require_once percorso($radice, 'inc/sessioni.php');
require_once percorso($radice, 'inc/eventi.php');

verifica('Esiste valida_url_locale', function_exists('valida_url_locale'));
verifica('Esiste crea_sessione', function_exists('crea_sessione'));
verifica('Esiste trova_sessione', function_exists('trova_sessione'));
verifica('Esiste elenca_sessioni', function_exists('elenca_sessioni'));
verifica('Esiste salva_evento', function_exists('salva_evento'));
verifica('Esiste elenca_eventi_sessione', function_exists('elenca_eventi_sessione'));

$casiPseudonimo = [
    ['CoppiaA', true],
    ['AgenteAI', true],
    ['Studente 01', true],
    ['Ànna_01', true],
    ['', false],
    ['   ', false],
    [str_repeat('a', 50), true],
    [str_repeat('a', 51), false],
    ['mario.rossi@example.com', false],
];

foreach ($casiPseudonimo as [$pseudonimo, $atteso]) {
    verifica(
        'valida_pseudonimo(' . var_export($pseudonimo, true) . ') = ' . ($atteso ? 'true' : 'false'),
        valida_pseudonimo($pseudonimo) === $atteso
    );
}

$casiUrl = [
    ['http://localhost/analisi-siti-web/pagine-prova/base.html', true],
    ['http://127.0.0.1/analisi-siti-web/pagine-prova/base.html', true],
    ['https://localhost/analisi-siti-web/', true],
    ['http://[::1]/analisi-siti-web/', true],
    ['https://example.com', false],
    ['http://192.168.1.10/test.html', false],
    ['javascript:alert(1)', false],
    ['ftp://localhost/test.html', false],
    ['', false],
    ['non-un-url', false],
];

foreach ($casiUrl as [$url, $atteso]) {
    verifica(
        'valida_url_locale(' . var_export($url, true) . ') = ' . ($atteso ? 'true' : 'false'),
        valida_url_locale($url) === $atteso
    );
}

try {
    $pdoTest = prepara_database_test($radice);
    verifica('Database di test disponibile', true);

    $colonneSessioni = colonne_tabella($pdoTest, 'sessioni');
    foreach (['id', 'pseudonimo', 'url', 'creato_il'] as $colonna) {
        verifica('Tabella sessioni: colonna ' . $colonna, in_array($colonna, $colonneSessioni, true));
    }

    $colonneEventi = colonne_tabella($pdoTest, 'eventi');
    foreach (['id', 'sessione_id', 'tipo', 'target', 'valore', 'esito', 'ora'] as $colonna) {
        verifica('Tabella eventi: colonna ' . $colonna, in_array($colonna, $colonneEventi, true));
    }

    $urlLocale = 'http://localhost/analisi-siti-web/pagine-prova/base.html';
    $idSessione = crea_sessione($pdoTest, 'AgenteAI', $urlLocale);
    verifica('Sessione AgenteAI creata', $idSessione > 0);

    $sessione = trova_sessione($pdoTest, $idSessione);
    verifica('Sessione riletta', is_array($sessione));
    verifica('Pseudonimo AgenteAI salvato', is_array($sessione) && $sessione['pseudonimo'] === 'AgenteAI');
    verifica('URL locale salvato', is_array($sessione) && $sessione['url'] === $urlLocale);

    $sessioni = elenca_sessioni($pdoTest);
    verifica('Elenco sessioni contiene la sessione', count($sessioni) === 1 && (int) $sessioni[0]['id'] === $idSessione);

    $idEvento = salva_evento(
        $pdoTest,
        $idSessione,
        'click',
        'Pulsante di prova',
        '1',
        'ok'
    );
    verifica('Evento salvato', $idEvento > 0);

    $eventi = elenca_eventi_sessione($pdoTest, $idSessione);
    verifica('Evento riletto', count($eventi) === 1);
    verifica('Evento: tipo salvato', count($eventi) === 1 && $eventi[0]['tipo'] === 'click');
    verifica('Evento: target salvato', count($eventi) === 1 && $eventi[0]['target'] === 'Pulsante di prova');
    verifica('Evento: esito salvato', count($eventi) === 1 && $eventi[0]['esito'] === 'ok');

    $tipoRifiutato = false;
    try {
        salva_evento($pdoTest, $idSessione, 'tipo_non_valido', 'Test');
    } catch (InvalidArgumentException $e) {
        $tipoRifiutato = true;
    }
    verifica('Tipo evento non valido rifiutato', $tipoRifiutato);

    $esitoRifiutato = false;
    try {
        salva_evento($pdoTest, $idSessione, 'click', 'Test', null, 'esito_non_valido');
    } catch (InvalidArgumentException $e) {
        $esitoRifiutato = true;
    }
    verifica('Esito evento non valido rifiutato', $esitoRifiutato);

    $pdoTest->exec('DELETE FROM eventi');
    $pdoTest->exec('DELETE FROM sessioni');
} catch (Throwable $e) {
    verifica('Test database e salvataggio: ' . $e->getMessage(), false);
}

echo "\n{$totale} verifiche, {$fallimenti} fallite.\n";
