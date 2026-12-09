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

function trova_porta_libera(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $codice, $messaggio);
    if ($socket === false) {
        throw new RuntimeException('Non trovo una porta libera per il server di test.');
    }

    $nome = (string) stream_socket_get_name($socket, false);
    fclose($socket);

    return (int) substr($nome, (int) strrpos($nome, ':') + 1);
}

function avvia_server_test(string $radice, string $nomeDb): array
{
    $porta = trova_porta_libera();
    $log = tempnam(sys_get_temp_dir(), 'api-test-');
    if ($log === false) {
        throw new RuntimeException('Non riesco a creare il log del server di test.');
    }

    $descrittori = [
        0 => ['pipe', 'r'],
        1 => ['file', $log, 'a'],
        2 => ['file', $log, 'a'],
    ];
    $ambiente = getenv();
    if (!is_array($ambiente)) {
        $ambiente = [];
    }
    $ambiente['ANALISI_DB_NAME'] = $nomeDb;
    $ambiente['ANALISI_DB_NAME_TEST'] = $nomeDb;

    $processo = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $porta, '-t', $radice],
        $descrittori,
        $pipes,
        $radice,
        $ambiente
    );

    if (!is_resource($processo)) {
        throw new RuntimeException('Non riesco ad avviare il server PHP di test.');
    }

    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }

    $pronto = false;
    for ($tentativo = 0; $tentativo < 60; $tentativo++) {
        $connessione = @fsockopen('127.0.0.1', $porta, $codice, $messaggio, 0.2);
        if (is_resource($connessione)) {
            fclose($connessione);
            $pronto = true;
            break;
        }
        usleep(100000);
    }

    if (!$pronto) {
        proc_terminate($processo);
        proc_close($processo);
        $contenutoLog = (string) @file_get_contents($log);
        @unlink($log);
        throw new RuntimeException('Server API di test non avviato. ' . $contenutoLog);
    }

    return ['processo' => $processo, 'porta' => $porta, 'log' => $log];
}

function ferma_server_test(array $server): void
{
    if (isset($server['processo']) && is_resource($server['processo'])) {
        proc_terminate($server['processo']);
        proc_close($server['processo']);
    }

    if (!empty($server['log']) && is_file((string) $server['log'])) {
        @unlink((string) $server['log']);
    }
}

function richiesta_api(
    int $porta,
    string $metodo,
    string $percorso,
    $dati = null,
    ?string $corpoGrezzo = null
): array {
    $url = 'http://127.0.0.1:' . $porta . $percorso;
    $intestazioni = "Content-Type: application/json\r\nAccept: application/json\r\n";
    $contenuto = $corpoGrezzo;

    if ($dati !== null) {
        $contenuto = json_encode($dati, JSON_UNESCAPED_UNICODE);
    }

    $opzioni = [
        'http' => [
            'method' => $metodo,
            'header' => $intestazioni,
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ];

    if ($contenuto !== null) {
        $opzioni['http']['content'] = $contenuto;
    }

    $corpo = @file_get_contents($url, false, stream_context_create($opzioni));
    $righe = $http_response_header ?? [];
    $stato = 0;
    foreach ($righe as $riga) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $riga, $corrispondenza) === 1) {
            $stato = (int) $corrispondenza[1];
        }
    }

    $testo = $corpo === false ? '' : $corpo;
    $json = json_decode($testo, true);

    return [
        'stato' => $stato,
        'corpo' => $testo,
        'json' => is_array($json) ? $json : null,
        'intestazioni' => $righe,
    ];
}

function risposta_senza_errori_php(array $risposta): bool
{
    $corpo = (string) ($risposta['corpo'] ?? '');

    return !str_contains($corpo, 'Warning')
        && !str_contains($corpo, 'Notice')
        && !str_contains($corpo, 'Fatal error')
        && !str_contains($corpo, 'Parse error');
}

$fileRichiesti = [
    'index.php',
    'editor.php',
    'inc/api.php',
    'inc/config.php',
    'inc/db.php',
    'inc/validazione.php',
    'inc/sessioni.php',
    'inc/eventi.php',
    'inc/metriche.php',
    'api/sessione.php',
    'api/evento.php',
    'api/metriche.php',
    'js/api.js',
    'js/editor.js',
    'js/dragdrop.js',
    'js/cruscotto.js',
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
$apiSessione = (string) file_get_contents(percorso($radice, 'api/sessione.php'));
$apiEvento = (string) file_get_contents(percorso($radice, 'api/evento.php'));
$apiMetriche = (string) file_get_contents(percorso($radice, 'api/metriche.php'));
$jsApi = (string) file_get_contents(percorso($radice, 'js/api.js'));
$jsEditor = (string) file_get_contents(percorso($radice, 'js/editor.js'));
$jsDragDrop = (string) file_get_contents(percorso($radice, 'js/dragdrop.js'));
$jsCruscotto = (string) file_get_contents(percorso($radice, 'js/cruscotto.js'));

verifica('Home: modulo di avvio sessione', str_contains($index, '<form') && str_contains($index, 'name="pseudonimo"') && str_contains($index, 'name="url"'));
verifica('Home: esempi inclusi AgenteAI', str_contains($index, 'AgenteAI'));
verifica('Home: nessuna risorsa remota', !str_contains($index, 'cdn.') && !str_contains($index, 'https://cdn'));
verifica('Editor: contenitore editor', str_contains($editor, 'id="editor"') && str_contains($editor, 'data-sessione'));
verifica('Editor: anteprima locale', str_contains($editor, 'id="anteprima-pagina"') && str_contains($editor, 'url_per_iframe'));
verifica('Editor: pannello di selezione', str_contains($editor, 'id="selezione-dettaglio"') && str_contains($editor, 'id="deseleziona"') && str_contains($editor, 'id="stato-selezione"'));
verifica('Editor: carica js/editor.js', str_contains($editor, 'js/editor.js'));
verifica('CSS: variabili e layout moderno', str_contains($css, ':root') && str_contains($css, 'display: grid') && str_contains($css, '--target-minimo: 44px'));
verifica('CSS: adattamento mobile', str_contains($css, '@media (max-width: 420px)') && str_contains($css, '@media (max-width: 800px)'));
verifica('CSS: evidenzia selezione e hover', str_contains($css, '[hidden]') && str_contains($css, '.selezione-dettaglio') && str_contains($css, '.pulsante-piccolo'));
verifica('JS: modulo ES', str_contains($appJs, 'export function') && str_contains($appJs, 'DOMContentLoaded'));
verifica('JS editor: selezione nell iframe', str_contains($jsEditor, 'contentDocument') && str_contains($jsEditor, 'data-editor-selezionato') && str_contains($jsEditor, "addEventListener('click'"));
verifica('JS editor: hover e deselezione', str_contains($jsEditor, 'editor-v2-hover') && str_contains($jsEditor, 'function deseleziona'));
verifica('JS editor: stile iniettato nell anteprima', str_contains($jsEditor, 'outline: 3px solid #f59e0b'));
verifica(
    'Editor: controlli per testo, font, colori e dimensioni',
    str_contains($editor, 'id="controllo-testo"')
    && str_contains($editor, 'id="controllo-font"')
    && str_contains($editor, 'id="controllo-dimensione"')
    && str_contains($editor, 'id="controllo-colore-testo"')
    && str_contains($editor, 'id="controllo-colore-sfondo"')
    && str_contains($editor, 'id="controllo-dimensione-bottone"')
);
verifica(
    'Editor: area avvisi e stato salvataggio',
    str_contains($editor, 'id="avvisi-accessibilita"')
    && str_contains($editor, 'id="avviso-contrasto"')
    && str_contains($editor, 'id="avviso-target"')
    && str_contains($editor, 'id="stato-salvataggio"')
);
verifica(
    'CSS: controlli accessibili e avvisi',
    str_contains($css, '.strumenti-modifica')
    && str_contains($css, '.gruppo-controllo')
    && str_contains($css, '.campo-colore')
    && str_contains($css, '.avvisi-accessibilita')
);
verifica(
    'JS editor: salva le modifiche come eventi',
    str_contains($jsEditor, "from './api.js'")
    && str_contains($jsEditor, 'async function registraModifica')
    && str_contains($jsEditor, "tipo: 'errore'")
);
verifica(
    'JS editor: controlla contrasto e target',
    str_contains($jsEditor, 'function rapportoContrasto')
    && str_contains($jsEditor, 'function controllaContrasto')
    && str_contains($jsEditor, 'function controllaTarget')
);
verifica(
    'Editor: carica interact.js locale',
    str_contains($editor, '<script src="vendor/interact.min.js"></script>')
);
verifica(
    'Editor: controlli per spostamento e ridimensionamento',
    str_contains($editor, 'id="gruppo-geometria"')
    && str_contains($editor, 'id="sposta-su"')
    && str_contains($editor, 'id="sposta-giu"')
    && str_contains($editor, 'id="sposta-sinistra"')
    && str_contains($editor, 'id="sposta-destra"')
    && str_contains($editor, 'id="ripristina-geometria"')
    && str_contains($editor, 'id="controllo-larghezza"')
    && str_contains($editor, 'id="controllo-altezza"')
    && str_contains($editor, 'id="posizione-elemento"')
    && str_contains($editor, 'id="dimensioni-elemento"')
);
verifica(
    'CSS: griglia di spostamento e pulsanti da 44 px',
    str_contains($css, '.griglia-spostamento')
    && str_contains($css, '.pulsante.pulsante-freccia')
    && str_contains($css, 'var(--target-minimo)')
    && str_contains($css, '.valore-geometria')
);
verifica(
    'JS drag and drop: interact, mouse, dito e limiti',
    str_contains($jsDragDrop, 'export function creaGestoreGeometria')
    && str_contains($jsDragDrop, 'apiInteract(elemento).draggable')
    && str_contains($jsDragDrop, 'apiInteract(maniglia).draggable')
    && str_contains($jsDragDrop, 'interactApi = null')
    && str_contains($jsDragDrop, 'minimo: 44')
    && str_contains($jsDragDrop, 'data-editor-maniglia')
    && str_contains($jsEditor, 'touch-action: none')
);
verifica(
    'JS editor: carica interact nella pagina di anteprima',
    str_contains($jsEditor, 'function assicuraInteract')
    && str_contains($jsEditor, 'const finestra = documento.defaultView')
    && str_contains($jsEditor, 'finestra.interact')
    && str_contains($jsEditor, "new URL('vendor/interact.min.js', window.location.href)")
    && str_contains($jsEditor, 'data-editor-interact')
);
verifica(
    'JS editor: usa il gestore geometria e salva drag/resize',
    str_contains($jsEditor, "from './dragdrop.js'")
    && str_contains($jsEditor, 'creaGestoreGeometria')
    && str_contains($jsEditor, 'interactApi')
    && str_contains($jsEditor, "registraModifica('drag'")
    && str_contains($jsEditor, "registraModifica('resize'")
    && str_contains($jsEditor, "esito: 'annullato'")
);
verifica(
    'Editor: sezione cruscotto e grafici',
    str_contains($editor, 'id="cruscotto"')
    && str_contains($editor, 'data-sessione="<?= (int) $sessione[\'id\'] ?>"')
    && str_contains($editor, 'id="aggiorna-cruscotto"')
    && str_contains($editor, 'id="metriche-riepilogo"')
    && str_contains($editor, 'id="grafico-parametri"')
    && str_contains($editor, 'id="grafico-esiti"')
    && str_contains($editor, 'id="grafico-azioni"')
);
verifica(
    'Editor: carica Chart.js e il modulo cruscotto',
    str_contains($editor, '<script src="vendor/chart.umd.min.js"></script>')
    && str_contains($editor, '<script type="module" src="js/cruscotto.js"></script>')
);
verifica(
    'JS cruscotto: legge l API, disegna i grafici e si aggiorna',
    str_contains($jsCruscotto, 'api/metriche.php?id=')
    && str_contains($jsCruscotto, 'new ChartApi')
    && str_contains($jsCruscotto, "analisi:evento-salvato")
    && str_contains($jsCruscotto, 'grafico-parametri')
    && str_contains($jsCruscotto, 'Nessun evento registrato')
);
verifica(
    'JS editor: notifica il cruscotto dopo il salvataggio',
    str_contains($jsEditor, 'function notificaEventoSalvato')
    && str_contains($jsEditor, "new CustomEvent('analisi:evento-salvato')")
);
verifica(
    'API metriche: calcolo e sola lettura GET',
    str_contains($apiMetriche, 'calcola_metriche')
    && str_contains($apiMetriche, 'richiedi_get')
    && str_contains($apiMetriche, 'elenca_eventi_sessione')
);
verifica(
    'CSS: schede metriche e grafici adattivi',
    str_contains($css, '.cruscotto')
    && str_contains($css, '.griglia-metriche')
    && str_contains($css, '.card-metrica')
    && str_contains($css, '.griglia-grafici')
    && str_contains($css, '.contenitore-grafico')
);
verifica('API sessione: valida solo URL locali', str_contains($apiSessione, 'valida_url_locale'));
verifica('API evento: usa salva_evento', str_contains($apiEvento, 'salva_evento'));
verifica('JS API: funzioni export e fetch', str_contains($jsApi, 'export async function creaSessione') && str_contains($jsApi, 'export async function salvaEvento') && str_contains($jsApi, 'fetch('));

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
require_once percorso($radice, 'inc/metriche.php');

verifica('Esiste valida_url_locale', function_exists('valida_url_locale'));
verifica('Esiste crea_sessione', function_exists('crea_sessione'));
verifica('Esiste trova_sessione', function_exists('trova_sessione'));
verifica('Esiste elenca_sessioni', function_exists('elenca_sessioni'));
verifica('Esiste salva_evento', function_exists('salva_evento'));
verifica('Esiste valida_valore_evento', function_exists('valida_valore_evento'));
verifica('Esiste trova_evento', function_exists('trova_evento'));
verifica('Esiste elenca_eventi_sessione', function_exists('elenca_eventi_sessione'));
verifica('Esiste calcola_metriche', function_exists('calcola_metriche'));
verifica('Esiste metriche_primo_successo', function_exists('metriche_primo_successo'));
verifica('Esiste metriche_target_ripetuti', function_exists('metriche_target_ripetuti'));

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

    $targetVuotoRifiutato = false;
    try {
        salva_evento($pdoTest, $idSessione, 'click', '   ');
    } catch (InvalidArgumentException $e) {
        $targetVuotoRifiutato = true;
    }
    verifica('Target evento vuoto rifiutato', $targetVuotoRifiutato);

    $idEventoStile = salva_evento(
        $pdoTest,
        $idSessione,
        'modifica_font',
        'header > h1',
        '{"font":"Arial"}',
        'ok'
    );
    verifica('Evento modifica font salvato', $idEventoStile > 0);
    $eventoStile = trova_evento($pdoTest, $idEventoStile);
    verifica(
        'Evento modifica font: tipo e valore salvati',
        is_array($eventoStile)
        && $eventoStile['tipo'] === 'modifica_font'
        && $eventoStile['valore'] === '{"font":"Arial"}'
    );

    $valoreDrag = '{"posizione":{"left":12,"top":-8},"metodo":"mouse"}';
    $idEventoDrag = salva_evento($pdoTest, $idSessione, 'drag', 'main img', $valoreDrag, 'ok');
    $eventoDrag = trova_evento($pdoTest, $idEventoDrag);
    verifica('Evento drag salvato', $idEventoDrag > 0);
    verifica(
        'Evento drag: posizione salvata',
        is_array($eventoDrag)
        && $eventoDrag['tipo'] === 'drag'
        && $eventoDrag['valore'] === $valoreDrag
    );

    $valoreResize = '{"dimensione":{"larghezza":180,"altezza":44},"metodo":"pulsanti"}';
    $idEventoResize = salva_evento($pdoTest, $idSessione, 'resize', 'main button', $valoreResize, 'ok');
    $eventoResize = trova_evento($pdoTest, $idEventoResize);
    verifica('Evento resize salvato', $idEventoResize > 0);
    verifica(
        'Evento resize: dimensione salvata',
        is_array($eventoResize)
        && $eventoResize['tipo'] === 'resize'
        && $eventoResize['valore'] === $valoreResize
    );

    $casiValoreStile = [
        ['modifica_font', '{"font":"Arial"}', true],
        ['modifica_font', '{"font":"Predefinito"}', true],
        ['modifica_font', '{"font":"Comic Sans"}', false],
        ['modifica_dimensione', '{"proprieta":"testo","dimensione":12}', true],
        ['modifica_dimensione', '{"proprieta":"testo","dimensione":11}', false],
        ['modifica_dimensione', '{"proprieta":"testo","dimensione":48}', true],
        ['modifica_dimensione', '{"proprieta":"testo","dimensione":49}', false],
        ['modifica_dimensione', '{"proprieta":"bottone","dimensione":44}', true],
        ['modifica_dimensione', '{"proprieta":"bottone","dimensione":43}', false],
        ['modifica_dimensione', '{"proprieta":"bottone","dimensione":96}', true],
        ['modifica_dimensione', '{"proprieta":"bottone","dimensione":97}', false],
        ['modifica_dimensione', '{"proprieta":"testo","dimensione":"36"}', true],
        ['modifica_dimensione', '{"proprieta":"testo","dimensione":36.5}', false],
        ['modifica_colore', '{"proprieta":"testo","colore":"#112233"}', true],
        ['modifica_colore', '{"proprieta":"sfondo","colore":"#FFFFFF"}', true],
        ['modifica_colore', '{"proprieta":"testo","colore":"rosso"}', false],
        ['modifica_colore', '{"proprieta":"bordo","colore":"#112233"}', false],
        ['modifica_testo', '{"testo":"Nuovo testo"}', true],
        ['modifica_testo', '{"testo":""}', false],
        ['modifica_testo', '{"testo":"' . str_repeat('a', 501) . '"}', false],
        ['modifica_dimensione', 'non-json', false],
    ];

    foreach ($casiValoreStile as [$tipoStile, $valoreStile, $attesoStile]) {
        $accettato = true;
        try {
            salva_evento($pdoTest, $idSessione, $tipoStile, 'Elemento di prova', $valoreStile);
        } catch (InvalidArgumentException $e) {
            $accettato = false;
        }

        verifica(
            'Valore ' . $tipoStile . ' ' . ($attesoStile ? 'valido' : 'fuori range')
            . ($attesoStile ? ' accettato' : ' rifiutato'),
            $accettato === $attesoStile
        );
    }

    $sessioneMetriche = [
        'id' => 99,
        'pseudonimo' => 'CoppiaMetriche',
        'url' => $urlLocale,
        'creato_il' => '2026-12-08 10:00:00',
    ];

    $eventiMetriche = [
        ['id' => 1, 'tipo' => 'click', 'target' => 'header > h1', 'valore' => '1', 'esito' => 'ok', 'ora' => '2026-12-08 10:00:05'],
        ['id' => 2, 'tipo' => 'modifica_testo', 'target' => 'header > h1', 'valore' => '{"testo":"Titolo","avvisi":[]}', 'esito' => 'ok', 'ora' => '2026-12-08 10:00:10'],
        ['id' => 3, 'tipo' => 'modifica_colore', 'target' => 'header > h1', 'valore' => '{"proprieta":"testo","colore":"#cccccc","avvisi":["contrasto"]}', 'esito' => 'parziale', 'ora' => '2026-12-08 10:00:20'],
        ['id' => 4, 'tipo' => 'drag', 'target' => 'main img', 'valore' => '{"metodo":"mouse"}', 'esito' => 'errore', 'ora' => '2026-12-08 10:00:30'],
        ['id' => 5, 'tipo' => 'drag', 'target' => 'main img', 'valore' => '{"metodo":"pulsanti","ripristino":true}', 'esito' => 'annullato', 'ora' => '2026-12-08 10:00:40'],
        ['id' => 6, 'tipo' => 'modifica_dimensione', 'target' => 'main p', 'valore' => '{"proprieta":"testo","dimensione":14,"avvisi":[]}', 'esito' => 'ok', 'ora' => '2026-12-08 10:00:50'],
        ['id' => 7, 'tipo' => 'resize', 'target' => 'main button', 'valore' => '{"dimensione":{"larghezza":180,"altezza":44},"metodo":"controlli","avvisi":[]}', 'esito' => 'ok', 'ora' => '2026-12-08 10:01:00'],
        ['id' => 8, 'tipo' => 'modifica_font', 'target' => 'header > h1', 'valore' => '{"font":"Georgia","avvisi":[]}', 'esito' => 'ok', 'ora' => '2026-12-08 10:01:05'],
    ];

    $metriche = calcola_metriche($sessioneMetriche, $eventiMetriche);
    verifica('Metriche: totale eventi', $metriche['totale_eventi'] === 8);
    verifica('Metriche: durata sessione', $metriche['durata_secondi'] === 65);
    verifica(
        'Metriche: efficacia calcolata',
        $metriche['parametri']['efficacia']['punteggio'] === 64
        && $metriche['parametri']['efficacia']['stato'] === 'parziale'
        && $metriche['parametri']['efficacia']['dettagli']['tentativi'] === 7
        && $metriche['parametri']['efficacia']['dettagli']['successi'] === 5
    );
    verifica(
        'Metriche: efficienza calcolata',
        $metriche['parametri']['efficienza']['punteggio'] === 99
        && $metriche['parametri']['efficienza']['stato'] === 'buona'
        && $metriche['parametri']['efficienza']['dettagli']['azioni'] === 8
        && $metriche['parametri']['efficienza']['dettagli']['tempo_secondi'] === 65
    );
    verifica(
        'Metriche: errori e annullamenti',
        $metriche['parametri']['errori']['punteggio'] === 75
        && $metriche['parametri']['errori']['dettagli']['errori'] === 1
        && $metriche['parametri']['errori']['dettagli']['annullamenti'] === 1
        && $metriche['parametri']['errori']['dettagli']['tasso_percento'] === 25.0
    );
    verifica(
        'Metriche: apprendibilita e primo successo',
        $metriche['parametri']['apprendibilita']['punteggio'] === 100
        && $metriche['parametri']['apprendibilita']['stato'] === 'autonomo'
        && $metriche['parametri']['apprendibilita']['dettagli']['tempo_primo_successo_secondi'] === 10
        && $metriche['parametri']['apprendibilita']['dettagli']['tentativi_primo_successo'] === 1
    );
    verifica(
        'Metriche: frustrazione da ritorni ripetuti',
        $metriche['parametri']['frustrazione']['punteggio'] === 80
        && $metriche['parametri']['frustrazione']['stato'] === 'bassa'
        && $metriche['parametri']['frustrazione']['dettagli']['ritorni_ripetuti'] === 1
    );
    verifica(
        'Metriche: accessibilita, contrasto e testi piccoli',
        $metriche['parametri']['accessibilita']['punteggio'] === 71
        && $metriche['parametri']['accessibilita']['stato'] === 'da_migliorare'
        && $metriche['parametri']['accessibilita']['dettagli']['avvisi_contrasto'] === 1
        && $metriche['parametri']['accessibilita']['dettagli']['font_piccoli'] === 1
        && $metriche['parametri']['accessibilita']['dettagli']['usi_alternativa'] === 2
    );

    $punteggiValidi = true;
    foreach ($metriche['parametri'] as $parametro) {
        $punteggio = $parametro['punteggio'];
        if (!is_int($punteggio) || $punteggio < 0 || $punteggio > 100 || $parametro['riassunto'] === '') {
            $punteggiValidi = false;
        }
    }
    verifica('Metriche: punteggi tra 0 e 100 con riassunto', $punteggiValidi);
    verifica('Metriche: grafico dei sei parametri', count($metriche['grafici']['parametri']) === 6);
    verifica('Metriche: grafico degli esiti', count($metriche['grafici']['esiti']) === 4);
    verifica('Metriche: grafico dei tipi di azione', count($metriche['grafici']['azioni']) === 10);

    $eventiConAiuto = $eventiMetriche;
    array_splice($eventiConAiuto, 1, 0, [[
        'id' => 98,
        'tipo' => 'aiuto',
        'target' => 'main',
        'valore' => '{"messaggio":"Come sposto l\'immagine?"}',
        'esito' => 'ok',
        'ora' => '2026-12-08 10:00:06',
    ]]);
    $metricheAiuto = calcola_metriche($sessioneMetriche, $eventiConAiuto);
    verifica(
        'Metriche: richieste di aiuto riducono l autonomia',
        $metricheAiuto['parametri']['apprendibilita']['dettagli']['richieste_aiuto'] === 1
        && $metricheAiuto['parametri']['apprendibilita']['punteggio'] < 100
    );

    $metricheVuote = calcola_metriche([
        'id' => 100,
        'pseudonimo' => 'SessioneVuota',
        'url' => $urlLocale,
        'creato_il' => '2026-12-08 11:00:00',
    ], []);
    verifica('Metriche sessione vuota: totale zero', $metricheVuote['totale_eventi'] === 0 && $metricheVuote['durata_secondi'] === 0);
    $parametriVuotiValidi = true;
    foreach ($metricheVuote['parametri'] as $parametro) {
        if ($parametro['punteggio'] !== 0 || $parametro['stato'] !== 'nessun_dato') {
            $parametriVuotiValidi = false;
        }
    }
    verifica('Metriche sessione vuota: parametri senza dati', $parametriVuotiValidi);
    verifica(
        'Metriche sessione vuota: grafici a zero',
        count($metricheVuote['grafici']['parametri']) === 6
        && count($metricheVuote['grafici']['esiti']) === 4
        && count($metricheVuote['grafici']['azioni']) === 10
        && $metricheVuote['grafici']['esiti'][0]['valore'] === 0
    );

    $configTest = require percorso($radice, 'inc/config.php');
    $nomeDbTest = (string) ($configTest['test_name'] ?? 'analisi_siti_web_test');
    $serverApi = null;

    try {
        $serverApi = avvia_server_test($radice, $nomeDbTest);
        $portaApi = (int) $serverApi['porta'];
        verifica('Server API di test avviato', $portaApi > 0);

        $risposta = richiesta_api($portaApi, 'POST', '/api/sessione.php', [
            'pseudonimo' => 'CoppiaA',
            'url' => $urlLocale,
        ]);
        $jsonSessione = $risposta['json'];
        verifica('API sessione valida: status 201', $risposta['stato'] === 201);
        verifica('API sessione valida: risposta JSON', is_array($jsonSessione) && ($jsonSessione['ok'] ?? false) === true);
        verifica('API sessione valida: content-type JSON', str_contains(strtolower(implode("\n", $risposta['intestazioni'])), 'application/json'));
        $idApi = (int) ($jsonSessione['sessione_id'] ?? 0);
        verifica('API sessione valida: id restituito', $idApi > 0);
        $sessioneApi = trova_sessione($pdoTest, $idApi);
        verifica('API sessione valida: salvata nel database', is_array($sessioneApi) && $sessioneApi['pseudonimo'] === 'CoppiaA');
        verifica('API sessione valida: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/sessione.php', [
            'pseudonimo' => 'CoppiaA',
            'url' => 'https://example.com',
        ]);
        verifica('API sessione esterna: status 422', $risposta['stato'] === 422);
        verifica('API sessione esterna: errore locale', str_contains(strtolower($risposta['corpo']), 'locale'));
        verifica('API sessione esterna: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/sessione.php', [
            'pseudonimo' => 'mario.rossi@example.com',
            'url' => $urlLocale,
        ]);
        verifica('API sessione con email: status 422', $risposta['stato'] === 422);
        verifica('API sessione con email: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/sessione.php');
        verifica('API sessione: metodo GET rifiutato', $risposta['stato'] === 405);
        verifica('API sessione: header Allow POST', str_contains(strtoupper(implode("\n", $risposta['intestazioni'])), 'ALLOW: POST'));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'click',
            'target' => 'Pulsante principale',
            'valore' => '1',
            'esito' => 'ok',
        ]);
        $jsonEvento = $risposta['json'];
        verifica('API evento valido: status 201', $risposta['stato'] === 201);
        verifica('API evento valido: risposta JSON', is_array($jsonEvento) && ($jsonEvento['ok'] ?? false) === true);
        $idEventoApi = (int) ($jsonEvento['evento_id'] ?? 0);
        verifica('API evento valido: id restituito', $idEventoApi > 0);
        verifica('API evento valido: tipo salvato', ($jsonEvento['tipo'] ?? '') === 'click');
        verifica('API evento valido: target salvato', ($jsonEvento['target'] ?? '') === 'Pulsante principale');
        verifica('API evento valido: valore salvato', ($jsonEvento['valore'] ?? '') === '1');
        verifica('API evento valido: esito salvato', ($jsonEvento['esito'] ?? '') === 'ok');
        verifica('API evento valido: tempo salvato', is_string($jsonEvento['ora'] ?? null) && $jsonEvento['ora'] !== '');
        $eventoApi = trova_evento($pdoTest, $idEventoApi);
        verifica('API evento valido: salvato nel database', is_array($eventoApi) && (int) $eventoApi['sessione_id'] === $idApi);
        verifica('API evento valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'modifica_dimensione',
            'target' => 'header > h1',
            'valore' => '{"proprieta":"testo","dimensione":36}',
            'esito' => 'parziale',
        ]);
        $jsonEventoStile = $risposta['json'];
        verifica('API modifica dimensione valida: status 201', $risposta['stato'] === 201);
        verifica(
            'API modifica dimensione valida: tipo e valore salvati',
            is_array($jsonEventoStile)
            && ($jsonEventoStile['tipo'] ?? '') === 'modifica_dimensione'
            && ($jsonEventoStile['valore'] ?? '') === '{"proprieta":"testo","dimensione":36}'
        );
        verifica('API modifica dimensione valida: esito parziale', is_array($jsonEventoStile) && ($jsonEventoStile['esito'] ?? '') === 'parziale');
        verifica('API modifica dimensione valida: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'drag',
            'target' => 'main img',
            'valore' => '{"posizione":{"left":24,"top":16}}',
            'esito' => 'ok',
        ]);
        $jsonEventoDrag = $risposta['json'];
        verifica('API drag valido: status 201', $risposta['stato'] === 201);
        verifica(
            'API drag valido: tipo e posizione salvati',
            is_array($jsonEventoDrag)
            && ($jsonEventoDrag['tipo'] ?? '') === 'drag'
            && ($jsonEventoDrag['valore'] ?? '') === '{"posizione":{"left":24,"top":16}}'
        );
        verifica('API drag valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'resize',
            'target' => 'main button',
            'valore' => '{"dimensione":{"larghezza":180,"altezza":44}}',
            'esito' => 'ok',
        ]);
        $jsonEventoResize = $risposta['json'];
        verifica('API resize valido: status 201', $risposta['stato'] === 201);
        verifica(
            'API resize valido: tipo e dimensione salvati',
            is_array($jsonEventoResize)
            && ($jsonEventoResize['tipo'] ?? '') === 'resize'
            && ($jsonEventoResize['valore'] ?? '') === '{"dimensione":{"larghezza":180,"altezza":44}}'
        );
        verifica('API resize valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'modifica_dimensione',
            'target' => 'header > h1',
            'valore' => '{"proprieta":"testo","dimensione":99}',
            'esito' => 'ok',
        ]);
        verifica('API modifica dimensione fuori range: status 422', $risposta['stato'] === 422);
        verifica('API modifica dimensione fuori range: messaggio chiaro', str_contains($risposta['corpo'], 'dimensione') && str_contains($risposta['corpo'], '12'));
        verifica('API modifica dimensione fuori range: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'modifica_colore',
            'target' => 'header > h1',
            'valore' => '{"proprieta":"testo","colore":"rosso"}',
            'esito' => 'ok',
        ]);
        verifica('API modifica colore non valido: status 422', $risposta['stato'] === 422);
        verifica('API modifica colore non valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'modifica_testo',
            'target' => 'header > h1',
            'valore' => '{"testo":""}',
            'esito' => 'ok',
        ]);
        verifica('API modifica testo vuoto: status 422', $risposta['stato'] === 422);
        verifica('API modifica testo vuoto: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'modifica_font',
            'target' => 'header > h1',
            'valore' => '{"font":',
            'esito' => 'ok',
        ]);
        verifica('API modifica font con JSON non valido: status 422', $risposta['stato'] === 422);
        verifica('API modifica font con JSON non valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => 999999,
            'tipo' => 'click',
            'target' => 'Pulsante',
        ]);
        verifica('API evento con sessione inesistente: status 404', $risposta['stato'] === 404);
        verifica('API evento con sessione inesistente: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'tipo_non_valido',
            'target' => 'Pulsante',
        ]);
        verifica('API evento con tipo errato: status 422', $risposta['stato'] === 422);
        verifica('API evento con tipo errato: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'click',
            'target' => '   ',
        ]);
        verifica('API evento con target vuoto: status 422', $risposta['stato'] === 422);

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'click',
            'target' => 'Pulsante',
            'esito' => 'esito_non_valido',
        ]);
        verifica('API evento con esito errato: status 422', $risposta['stato'] === 422);

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', [
            'sessione_id' => $idApi,
            'tipo' => 'click',
            'target' => ['non', 'testo'],
        ]);
        verifica('API evento con target non testuale: status 422', $risposta['stato'] === 422);
        verifica('API evento con target non testuale: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/evento.php', null, '{"sessione_id":');
        verifica('API evento con JSON non valido: status 422', $risposta['stato'] === 422);
        verifica('API evento con JSON non valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/evento.php');
        verifica('API evento: metodo GET rifiutato', $risposta['stato'] === 405);
        verifica('API evento: header Allow POST', str_contains(strtoupper(implode("\n", $risposta['intestazioni'])), 'ALLOW: POST'));

        $risposta = richiesta_api($portaApi, 'GET', '/api/metriche.php?id=' . $idApi);
        $jsonMetriche = $risposta['json'];
        verifica('API metriche: status 200', $risposta['stato'] === 200);
        verifica('API metriche: risposta JSON valida', is_array($jsonMetriche) && ($jsonMetriche['ok'] ?? false) === true);
        verifica(
            'API metriche: sessione e totale eventi',
            is_array($jsonMetriche)
            && (int) ($jsonMetriche['sessione']['id'] ?? 0) === $idApi
            && ($jsonMetriche['totale_eventi'] ?? -1) === 4
        );
        verifica(
            'API metriche: sei parametri completi',
            is_array($jsonMetriche)
            && count($jsonMetriche['parametri'] ?? []) === 6
            && isset(
                $jsonMetriche['parametri']['efficacia'],
                $jsonMetriche['parametri']['efficienza'],
                $jsonMetriche['parametri']['errori'],
                $jsonMetriche['parametri']['apprendibilita'],
                $jsonMetriche['parametri']['frustrazione'],
                $jsonMetriche['parametri']['accessibilita']
            )
        );
        verifica(
            'API metriche: dati per i grafici',
            is_array($jsonMetriche)
            && count($jsonMetriche['grafici']['parametri'] ?? []) === 6
            && count($jsonMetriche['grafici']['esiti'] ?? []) === 4
            && count($jsonMetriche['grafici']['azioni'] ?? []) === 10
        );
        verifica('API metriche: nessun errore PHP', risposta_senza_errori_php($risposta));

        $idSessioneVuota = crea_sessione($pdoTest, 'MetricheVuote', $urlLocale);
        $risposta = richiesta_api($portaApi, 'GET', '/api/metriche.php?id=' . $idSessioneVuota);
        $jsonMetricheVuote = $risposta['json'];
        $parametriVuotiApi = true;
        foreach (($jsonMetricheVuote['parametri'] ?? []) as $parametroApi) {
            if (($parametroApi['punteggio'] ?? -1) !== 0 || ($parametroApi['stato'] ?? '') !== 'nessun_dato') {
                $parametriVuotiApi = false;
            }
        }
        verifica('API metriche sessione vuota: status 200', $risposta['stato'] === 200);
        verifica(
            'API metriche sessione vuota: totale zero e parametri senza dati',
            is_array($jsonMetricheVuote)
            && ($jsonMetricheVuote['totale_eventi'] ?? -1) === 0
            && $parametriVuotiApi
        );
        verifica('API metriche sessione vuota: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/metriche.php');
        verifica('API metriche senza id: status 422', $risposta['stato'] === 422);
        verifica('API metriche senza id: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/metriche.php?id=abc');
        verifica('API metriche con id non valido: status 422', $risposta['stato'] === 422);

        $risposta = richiesta_api($portaApi, 'GET', '/api/metriche.php?id=999999');
        verifica('API metriche con sessione inesistente: status 404', $risposta['stato'] === 404);
        verifica('API metriche con sessione inesistente: messaggio', str_contains($risposta['corpo'], 'Sessione non trovata'));
        verifica('API metriche con sessione inesistente: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/metriche.php?id=' . $idApi);
        verifica('API metriche: metodo POST rifiutato', $risposta['stato'] === 405);
        verifica('API metriche: header Allow GET', str_contains(strtoupper(implode("\n", $risposta['intestazioni'])), 'ALLOW: GET'));
        verifica('API metriche: nessun errore PHP dopo POST', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idSessione);
        verifica('Editor locale: status 200', $risposta['stato'] === 200);
        verifica('Editor locale: anteprima presente', str_contains($risposta['corpo'], 'id="anteprima-pagina"'));
        verifica('Editor locale: pannello selezione presente', str_contains($risposta['corpo'], 'id="selezione-dettaglio"') && str_contains($risposta['corpo'], 'id="deseleziona"'));
        verifica('Editor locale: modulo selezione caricato', str_contains($risposta['corpo'], 'js/editor.js'));
        verifica('Editor locale: interact e controlli geometria caricati', str_contains($risposta['corpo'], 'vendor/interact.min.js') && str_contains($risposta['corpo'], 'id="gruppo-geometria"'));
        verifica(
            'Editor locale: cruscotto e grafici presenti',
            str_contains($risposta['corpo'], 'id="cruscotto"')
            && str_contains($risposta['corpo'], 'id="grafico-parametri"')
            && str_contains($risposta['corpo'], 'vendor/chart.umd.min.js')
            && str_contains($risposta['corpo'], 'js/cruscotto.js')
        );
        verifica('Editor locale: nessun errore PHP', risposta_senza_errori_php($risposta));

        $idEsterno = crea_sessione($pdoTest, 'Esterno', 'https://example.com');
        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idEsterno);
        verifica('Editor URL esterno: status 200 con errore', $risposta['stato'] === 200);
        verifica('Editor URL esterno: messaggio locale', str_contains($risposta['corpo'], 'non è una pagina locale'));
        verifica('Editor URL esterno: nessuna anteprima', !str_contains($risposta['corpo'], 'id="anteprima-pagina"'));
        verifica('Editor URL esterno: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=999999');
        verifica('Editor sessione inesistente: status 404', $risposta['stato'] === 404);
        verifica('Editor sessione inesistente: messaggio', str_contains($risposta['corpo'], 'Sessione non trovata'));
        verifica('Editor sessione inesistente: nessun errore PHP', risposta_senza_errori_php($risposta));
    } finally {
        if ($serverApi !== null) {
            ferma_server_test($serverApi);
        }
    }

    $pdoTest->exec('DELETE FROM eventi');
    $pdoTest->exec('DELETE FROM sessioni');
} catch (Throwable $e) {
    verifica('Test database e salvataggio: ' . $e->getMessage(), false);
}

echo "\n{$totale} verifiche, {$fallimenti} fallite.\n";
