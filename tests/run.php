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

function avvia_server_test(string $radice, string $nomeDb, array $ambienteExtra = []): array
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
    foreach ($ambienteExtra as $nome => $valore) {
        $ambiente[$nome] = $valore;
    }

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

function elimina_cartella(string $cartella): void
{
    if (!is_dir($cartella)) {
        return;
    }

    foreach (scandir($cartella) ?: [] as $voce) {
        if ($voce === '.' || $voce === '..') {
            continue;
        }
        $percorsoVoce = $cartella . DIRECTORY_SEPARATOR . $voce;
        is_dir($percorsoVoce) ? elimina_cartella($percorsoVoce) : @unlink($percorsoVoce);
    }

    @rmdir($cartella);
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
    'inc/export.php',
    'inc/notebook.php',
    'api/sessione.php',
    'api/evento.php',
    'api/metriche.php',
    'api/export.php',
    'api/salva-pagina.php',
    'inc/pagine.php',
    'pagina-salvata.php',
    'pagine-salvate/.gitkeep',
    'pagine-salvate/.htaccess',
    'js/salva-pagina.js',
    'js/versioni-pagina.js',
    'report/.gitkeep',
    'pagine-prova/demo-agente.html',
    'docs/demo-ego-lite.md',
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
$apiExport = (string) file_get_contents(percorso($radice, 'api/export.php'));
$exportPhp = (string) file_get_contents(percorso($radice, 'inc/export.php'));
$demoDoc = (string) file_get_contents(percorso($radice, 'docs/demo-ego-lite.md'));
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
verifica(
    'JS editor: pulsante Salva pagina collegato',
    str_contains($jsEditor, 'salvaPaginaCorrente')
    && str_contains($jsEditor, 'serializzaPagina(documentoAnteprima)')
    && str_contains($jsEditor, "addEventListener('beforeunload'")
);
verifica('JS api: funzione salvaPagina', str_contains($jsApi, 'export async function salvaPagina') && str_contains($jsApi, 'api/salva-pagina.php'));
$jsSalvaPagina = (string) file_get_contents(percorso($radice, 'js/salva-pagina.js'));
$jsVersioni = (string) file_get_contents(percorso($radice, 'js/versioni-pagina.js'));
verifica(
    'JS versioni: riapre nell editor la versione scelta',
    str_contains($jsVersioni, 'export function creaGestoreVersioni')
    && str_contains($jsVersioni, "button[data-versione]")
    && str_contains($jsVersioni, 'iframe.src = pulsante.dataset.url')
    && str_contains($jsVersioni, "setAttribute('aria-pressed'")
    && str_contains($jsVersioni, "searchParams.set('versione'")
    && str_contains($jsVersioni, 'primaDiCambiare()')
);
verifica(
    'JS editor: conferma prima di perdere modifiche e registra l apertura',
    str_contains($jsEditor, "from './versioni-pagina.js'")
    && str_contains($jsEditor, 'function confermaCambioVersione')
    && str_contains($jsEditor, 'window.confirm(')
    && str_contains($jsEditor, "tipo: 'apri_versione'")
    && str_contains($jsEditor, 'gestoreVersioni.mostraNuovaVersione(versione)')
);
verifica(
    'CSS: editor a piena pagina con barra compatta e pannello comandi accanto',
    str_contains($css, 'width: calc(100% - 2 * var(--margine-editor))')
    && preg_match('/\.spazio-lavoro \{[^}]*display: flex;[^}]*flex-direction: column;[^}]*height: calc\(100dvh - 2 \* var\(--margine-editor\)\);/s', $css) === 1
    && preg_match('/\.spazio-lavoro \.area-editor \{[^}]*flex: 1 1 auto;[^}]*grid-template-rows: minmax\(0, 1fr\);/s', $css) === 1
    && preg_match('/\.spazio-lavoro \.pannello-comandi \{[^}]*overflow-y: auto;/s', $css) === 1
    && str_contains($css, 'grid-template-columns: minmax(0, 1fr) 320px')
    && preg_match('/\.elenco-versioni \{[^}]*flex-wrap: nowrap;[^}]*overflow-x: auto;/s', $css) === 1
    && str_contains($editor, '<body class="pagina-editor">')
);
verifica(
    'Editor: barra di salvataggio e area di lavoro nello stesso spazio a piena pagina',
    preg_match('/<div class="spazio-lavoro">\s*<header class="barra-salvataggio"[^>]*>\s*<h1 class="titolo-barra">Editor visuale<\/h1>/', $editor) === 1
    && substr_count($editor, '<h1') === 2
    && substr_count($editor, 'href="index.php">Nuova sessione</a>') === 2
    && str_contains($editor, 'aria-label="Dati della sessione"')
    && str_contains($editor, 'aria-label="Apri la versione in una nuova scheda"')
    && str_contains($editor, 'aria-label="Apri l\'originale in una nuova scheda"')
    && strpos($editor, 'class="spazio-lavoro"') < strpos($editor, 'id="editor"')
    && strpos($editor, 'id="editor"') < strpos($editor, 'id="cruscotto"')
);
verifica(
    'CSS: pulsanti delle versioni da 44 px e versione aperta evidenziata',
    str_contains($css, '.pulsante-versione')
    && str_contains($css, '.pulsante-versione[aria-pressed="true"]')
    && str_contains($css, '.elenco-versioni')
    && preg_match('/\.pulsante-versione \{[^}]*min-height: var\(--target-minimo\)/s', $css) === 1
);
verifica(
    'JS salva pagina: rimuove le tracce dell editor',
    str_contains($jsSalvaPagina, '#stile-editor-v2')
    && str_contains($jsSalvaPagina, '[data-editor-maniglia]')
    && str_contains($jsSalvaPagina, 'data-editor-selezionato')
    && str_contains($jsSalvaPagina, 'export function serializzaPagina')
);
verifica(
    'JS salva pagina: toglie gli attributi style vuoti',
    str_contains($jsSalvaPagina, "querySelectorAll('[style=\"\"]')")
    && str_contains($jsSalvaPagina, "removeAttribute('style')")
);
verifica(
    'JS editor: la selezione fatta durante il caricamento resta',
    str_contains($jsEditor, 'gestoreGeometria.seleziona(elementoSelezionato)')
);
verifica('CSS: barra di salvataggio', str_contains($css, '.barra-salvataggio') && str_contains($css, '.azioni-salvataggio'));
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
    'JS drag and drop: rilascio in un altro contenitore sposta davvero l elemento',
    str_contains($jsDragDrop, 'function destinazioneNelPunto')
    && str_contains($jsDragDrop, 'documento.elementFromPoint(x, y)')
    && str_contains($jsDragDrop, 'function spostaInContenitore')
    && str_contains($jsDragDrop, 'destinazione.contenitore.insertBefore(elemento, prima)')
    && str_contains($jsDragDrop, "elemento.style.left = '';")
    && str_contains($jsDragDrop, "onFine('drag', risultato, spostamento)")
    && str_contains($jsEditor, 'function registraModificaGeometria')
    && str_contains($jsEditor, 'contenitore_precedente: creaSelettore(spostamento.precedente)')
);
verifica(
    'JS drag and drop: ripristino riporta l elemento nel contenitore originale',
    str_contains($jsDragDrop, 'luogoOriginale = { contenitore: elemento.parentElement, successivo: elemento.nextSibling }')
    && str_contains($jsDragDrop, 'luogoOriginale.contenitore.insertBefore(elemento, successivo)')
);
verifica(
    'JS drag and drop: elemento e maniglia restano dentro la pagina',
    str_contains($jsDragDrop, 'function limitaPosizione')
    && str_contains($jsDragDrop, 'posizione = limitaPosizione(nuovaPosizione)')
    && str_contains($jsDragDrop, 'Math.max(0, larghezzaVista - 44)')
    && str_contains($jsDragDrop, 'return { bloccato: true }')
    && str_contains($jsEditor, 'risultato.bloccato')
    && str_contains($jsEditor, 'già al bordo della pagina')
);
verifica(
    'JS editor: un solo evento per regolazione dei cursori',
    str_contains($jsEditor, 'const RITARDO_REGOLAZIONE = 800')
    && str_contains($jsEditor, 'function programmaRegolazione')
    && str_contains($jsEditor, 'function registraRegolazioneInAttesa')
    && str_contains($jsEditor, "programmaRegolazione('dimensione-testo'")
    && str_contains($jsEditor, "programmaRegolazione('dimensione-bottone'")
    && str_contains($jsEditor, "programmaRegolazione('resize'")
    && !str_contains($jsEditor, "registraModifica('modifica_dimensione', { proprieta: 'testo', dimensione: valore })")
);
verifica(
    'JS editor: colore di sfondo calcolato non diventa nero',
    str_contains($jsEditor, 'Array.isArray(valore) ? [...valore.slice(0, 3), 1] : parseColore(valore)')
    && str_contains($jsEditor, 'coloreInHex(coloreSfondoEffettivo(elemento))')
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
verifica(
    'Editor: pulsanti export presenti',
    str_contains($editor, 'api/export.php?id=')
    && str_contains($editor, 'formato=csv_excel')
    && str_contains($editor, 'formato=csv_python')
    && str_contains($editor, 'formato=json')
    && str_contains($editor, 'formato=colab')
    && str_contains($editor, 'Notebook Colab (.ipynb)')
    && !str_contains($editor, 'formato=python')
);
verifica(
    'Export PHP: formati CSV, JSON e notebook Colab',
    str_contains($exportPhp, 'csv_excel')
    && str_contains($exportPhp, 'csv_python')
    && str_contains($exportPhp, 'export_contenuto_json')
    && str_contains($exportPhp, 'export_contenuto_notebook')
    && str_contains($exportPhp, "'colab' => \$base . '-colab.ipynb'")
    && !str_contains($exportPhp, 'export_contenuto_python')
    && str_contains($exportPhp, "return ['csv_excel', 'csv_python', 'json', 'colab'];")
);
verifica(
    'API export: GET, sessione e attachment',
    str_contains($apiExport, 'richiedi_get')
    && str_contains($apiExport, 'export_contenuto')
    && str_contains($apiExport, 'Content-Disposition: attachment')
);
verifica(
    'Demo Ego Lite: documento con passi e pseudonimo AgenteAI',
    str_contains($demoDoc, 'AgenteAI')
    && str_contains($demoDoc, 'drag and drop')
    && str_contains($demoDoc, 'contrasto')
    && str_contains($demoDoc, 'pulsanti export')
    && str_contains($demoDoc, 'Mobile 360')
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
require_once percorso($radice, 'inc/export.php');
require_once percorso($radice, 'inc/pagine.php');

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
verifica('Esiste export_contenuto_csv_excel', function_exists('export_contenuto_csv_excel'));
verifica('Esiste export_contenuto_csv_python', function_exists('export_contenuto_csv_python'));
verifica('Esiste export_contenuto_json', function_exists('export_contenuto_json'));
verifica('Esiste export_contenuto_notebook', function_exists('export_contenuto_notebook'));
verifica('Formato python sostituito dal notebook', !in_array('python', export_formati_validi(), true));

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

// Passo 8: salvataggio della pagina modificata (copia per sessione, originale intatto).
$cartellaPagineTest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'analisi-pagine-' . bin2hex(random_bytes(4));
putenv('ANALISI_PAGINE_SALVATE=' . $cartellaPagineTest);

verifica('Pagine salvate: cartella configurabile per i test', cartella_pagine_salvate() === $cartellaPagineTest);
verifica('Pagine salvate: nome file sicuro per versione', basename(percorso_versione_pagina(7, 3)) === 'sessione-7-v3.html');
$idNonValidoRifiutato = false;
try {
    percorso_versione_pagina(0, 1);
} catch (InvalidArgumentException $e) {
    $idNonValidoRifiutato = true;
}
verifica('Pagine salvate: id non valido rifiutato', $idNonValidoRifiutato);
$versioneNonValidaRifiutata = false;
try {
    percorso_versione_pagina(7, 0);
} catch (InvalidArgumentException $e) {
    $versioneNonValidaRifiutata = true;
}
verifica('Pagine salvate: numero di versione non valido rifiutato', $versioneNonValidaRifiutata);
verifica('Pagine salvate: tipo evento salva_pagina previsto', in_array('salva_pagina', tipi_evento_validi(), true));
verifica('Pagine salvate: tipo evento apri_versione previsto', in_array('apri_versione', tipi_evento_validi(), true));

$casiRisorsa = [
    ['base.js', true],
    ['../js/prova.js', true],
    ['http://localhost/analisi-siti-web/pagine-prova/lenta.js', true],
    ['https://cdn.example.com/x.js', false],
    ['//cdn.example.com/x.js', false],
    ['javascript:alert(1)', false],
    ["java\tscript:alert(1)", false],
    ['data:text/javascript,alert(1)', false],
    ['', false],
];
foreach ($casiRisorsa as [$valoreRisorsa, $attesoRisorsa]) {
    verifica(
        'url_risorsa_sicura(' . var_export($valoreRisorsa, true) . ') = ' . ($attesoRisorsa ? 'true' : 'false'),
        url_risorsa_sicura($valoreRisorsa) === $attesoRisorsa
    );
}

$urlBasePagina = 'http://localhost/analisi-siti-web/pagine-prova/base.html';
$htmlModificato = '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Prova</title>'
    . '<base href="https://example.com/">'
    . '<link rel="stylesheet" href="base.css">'
    . '<style id="stile-editor-v2">[data-editor-selezionato]{outline:3px solid}</style>'
    . '<script src="http://localhost/analisi-siti-web/vendor/interact.min.js" data-editor-interact="true"></script>'
    . '<script src="lenta.js"></script>'
    . '<script src="https://cdn.example.com/spia.js"></script>'
    . '<script>alert("inline")</script>'
    . '<meta http-equiv="refresh" content="0;url=https://example.com">'
    . '</head><body>'
    . '<h1 style="color: #000000; font-size: 32px;" class="titolo editor-v2-hover" data-editor-selezionato="true">Perché è così</h1>'
    . '<img src="immagine-prova.svg" alt="Prova" style="position: relative; left: 70px; top: 35px;" onerror="alert(1)">'
    . '<a href="javascript:alert(1)" class="editor-v2-hover">Link</a>'
    . '<iframe srcdoc="<script>alert(1)</script>" src="https://example.com"></iframe>'
    . '<object data="x.swf"></object>'
    . '<div class="editor-v2-maniglia" data-editor-maniglia="true"></div>'
    . '</body></html>';
$htmlPulito = pulisci_html_pagina($htmlModificato, $urlBasePagina);

verifica('Pulizia pagina: inizia con doctype', str_starts_with($htmlPulito, "<!DOCTYPE html>\n"));
verifica('Pulizia pagina: base verso la pagina originale', str_contains($htmlPulito, '<base href="' . $urlBasePagina . '">'));
verifica('Pulizia pagina: una sola base e nessuna base esterna', substr_count($htmlPulito, '<base') === 1 && !str_contains($htmlPulito, 'https://example.com/"'));
verifica('Pulizia pagina: charset UTF-8', str_contains($htmlPulito, '<meta charset="utf-8">'));
verifica('Pulizia pagina: accenti conservati', str_contains($htmlPulito, 'Perché è così'));
verifica('Pulizia pagina: modifiche di stile conservate', str_contains($htmlPulito, 'font-size: 32px') && str_contains($htmlPulito, 'left: 70px'));
verifica('Pulizia pagina: CSS e script locali conservati', str_contains($htmlPulito, 'href="base.css"') && str_contains($htmlPulito, 'src="lenta.js"'));
verifica('Pulizia pagina: classi proprie conservate', str_contains($htmlPulito, 'class="titolo"'));
verifica(
    'Pulizia pagina: nessuna traccia dell editor',
    !str_contains($htmlPulito, 'stile-editor-v2')
    && !str_contains($htmlPulito, 'data-editor-')
    && !str_contains($htmlPulito, 'editor-v2-')
    && !str_contains($htmlPulito, 'interact.min.js')
);
verifica(
    'Pulizia pagina: script inline ed esterni rimossi',
    !str_contains($htmlPulito, 'alert("inline")') && !str_contains($htmlPulito, 'cdn.example.com')
);
verifica(
    'Pulizia pagina: gestori evento e javascript rimossi',
    !str_contains($htmlPulito, 'onerror') && !str_contains(strtolower($htmlPulito), 'javascript:')
);
verifica(
    'Pulizia pagina: iframe esterni, object e refresh rimossi',
    !str_contains($htmlPulito, '<iframe') && !str_contains($htmlPulito, 'srcdoc') && !str_contains($htmlPulito, '<object') && !str_contains($htmlPulito, 'http-equiv')
);
verifica('Pulizia pagina: risalvare non duplica la base', substr_count(pulisci_html_pagina($htmlPulito, $urlBasePagina), '<base') === 1);

$baseEsternaRifiutata = false;
try {
    pulisci_html_pagina($htmlModificato, 'https://example.com/pagina.html');
} catch (InvalidArgumentException $e) {
    $baseEsternaRifiutata = true;
}
verifica('Pulizia pagina: URL originale esterno rifiutato', $baseEsternaRifiutata);

// Passo 10: ogni salvataggio crea una nuova versione, le precedenti restano.
$primaVersione = salva_nuova_versione(7, $htmlPulito);
verifica('Salvataggio pagina: prima versione scritta', $primaVersione['numero'] === 1 && $primaVersione['byte'] === strlen($htmlPulito) && pagina_salvata_esiste(7));
verifica('Salvataggio pagina: contenuto identico', file_get_contents(percorso_versione_pagina(7, 1)) === $htmlPulito);
$secondaVersione = salva_nuova_versione(7, str_replace('Perché', 'Ecco perché', $htmlPulito));
verifica('Salvataggio pagina: nuovo salvataggio crea la versione 2', $secondaVersione['numero'] === 2 && str_contains((string) file_get_contents(percorso_versione_pagina(7, 2)), 'Ecco perché'));
verifica('Salvataggio pagina: la versione 1 resta invariata', file_get_contents(percorso_versione_pagina(7, 1)) === $htmlPulito);
verifica('Salvataggio pagina: elenco versioni in ordine', array_column(elenca_versioni_pagina(7), 'numero') === [1, 2]);
verifica('Salvataggio pagina: ultima versione', (ultima_versione_pagina(7)['numero'] ?? 0) === 2 && trova_versione_pagina(7, 9) === null);
verifica('Salvataggio pagina: nessun file temporaneo residuo', !is_file(percorso_versione_pagina(7, 2) . '.tmp'));
verifica('Salvataggio pagina: URL della versione', url_versione_pagina(7, 2) === 'pagina-salvata.php?id=7&versione=2');
$descrizioneVersione = descrivi_versione_pagina(7, $secondaVersione);
verifica(
    'Salvataggio pagina: descrizione della versione per l editor',
    $descrizioneVersione['etichetta'] === 'Versione 2'
    && str_starts_with($descrizioneVersione['descrizione'], 'Versione 2, salvata il ')
    && $descrizioneVersione['url'] === 'pagina-salvata.php?id=7&versione=2'
);
verifica('Salvataggio pagina: sessione senza copia', !pagina_salvata_esiste(8) && elenca_versioni_pagina(8) === []);

// La copia unica del passo 8 diventa la versione 1.
file_put_contents(percorso_pagina_precedente(9), $htmlPulito);
verifica(
    'Salvataggio pagina: copia del passo 8 riconosciuta come versione 1',
    array_column(elenca_versioni_pagina(9), 'numero') === [1]
    && !is_file(percorso_pagina_precedente(9))
    && file_get_contents(percorso_versione_pagina(9, 1)) === $htmlPulito
);

for ($numeroVersione = 3; $numeroVersione <= PAGINA_VERSIONI_MASSIME; $numeroVersione++) {
    salva_nuova_versione(7, $htmlPulito);
}
$limiteVersioni = false;
try {
    salva_nuova_versione(7, $htmlPulito);
} catch (InvalidArgumentException $e) {
    $limiteVersioni = str_contains($e->getMessage(), (string) PAGINA_VERSIONI_MASSIME);
}
verifica('Salvataggio pagina: massimo ' . PAGINA_VERSIONI_MASSIME . ' versioni per sessione', $limiteVersioni && count(elenca_versioni_pagina(7)) === PAGINA_VERSIONI_MASSIME);
// Le sessioni del database di test possono avere gli stessi id: si riparte da una cartella vuota.
elimina_cartella($cartellaPagineTest);

$metricheSoloSalvataggio = calcola_metriche(
    ['id' => 1, 'pseudonimo' => 'CoppiaA', 'url' => $urlBasePagina, 'creato_il' => '2026-12-09 10:00:00'],
    [['tipo' => 'salva_pagina', 'target' => 'pagina', 'valore' => '{}', 'esito' => 'ok', 'ora' => '2026-12-09 10:01:00']]
);
verifica(
    'Metriche: il salvataggio non conta come modifica',
    ($metricheSoloSalvataggio['parametri']['efficacia']['stato'] ?? '') === 'nessun_dato'
);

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

    $csvExcel = export_contenuto_csv_excel($sessioneMetriche, $eventiMetriche);
    $righeExcel = preg_split("/\r\n|\n/", rtrim($csvExcel, "\r\n"));
    verifica('Export CSV Excel: BOM UTF-8', str_starts_with($csvExcel, "\xEF\xBB\xBF"));
    verifica(
        'Export CSV Excel: separatore punto e virgola e intestazioni',
        is_array($righeExcel)
        && count($righeExcel) === 9
        && str_contains((string) ($righeExcel[0] ?? ''), 'sessione_id;pseudonimo;url_sessione;evento_id;ora;tipo;target;valore;esito')
    );
    verifica(
        'Export CSV Excel: riga evento presente',
        str_contains($csvExcel, '99;CoppiaMetriche;')
        && str_contains($csvExcel, ';modifica_testo;')
        && str_contains($csvExcel, ';ok')
    );

    $csvPython = export_contenuto_csv_python($sessioneMetriche, $eventiMetriche);
    $righePython = preg_split("/\r\n|\n/", rtrim($csvPython, "\r\n"));
    verifica('Export CSV Python: senza BOM', !str_starts_with($csvPython, "\xEF\xBB\xBF"));
    verifica(
        'Export CSV Python: separatore virgola e intestazioni',
        is_array($righePython)
        && count($righePython) === 9
        && str_contains((string) ($righePython[0] ?? ''), 'sessione_id,pseudonimo,url_sessione,evento_id,ora,tipo,target,valore,esito')
    );

    $jsonExport = export_contenuto_json($sessioneMetriche, $eventiMetriche, $metriche);
    $datiExport = json_decode($jsonExport, true);
    verifica(
        'Export JSON: struttura valida',
        is_array($datiExport)
        && ($datiExport['sessione']['id'] ?? 0) === 99
        && count($datiExport['eventi'] ?? []) === 8
        && isset($datiExport['metriche']['parametri']['efficacia'])
        && isset($datiExport['generato_il'])
    );

    $notebookTesto = export_contenuto_notebook($sessioneMetriche);
    $notebook = json_decode($notebookTesto, true);
    $celle = is_array($notebook) ? ($notebook['cells'] ?? []) : [];
    $codiceNotebook = '';
    $testoNotebook = '';
    $celleValide = $celle !== [];
    $idCelle = [];
    foreach ($celle as $cella) {
        $sorgente = implode('', (array) ($cella['source'] ?? []));
        $idCelle[] = (string) ($cella['id'] ?? '');
        if (($cella['cell_type'] ?? '') === 'code') {
            $codiceNotebook .= $sorgente . "\n";
            $celleValide = $celleValide && ($cella['outputs'] ?? null) === [] && array_key_exists('execution_count', $cella);
        } elseif (($cella['cell_type'] ?? '') === 'markdown') {
            $testoNotebook .= $sorgente . "\n";
        } else {
            $celleValide = false;
        }
    }
    verifica(
        'Export notebook: JSON ipynb valido (nbformat 4, kernel Python 3)',
        is_array($notebook)
        && ($notebook['nbformat'] ?? 0) === 4
        && ($notebook['nbformat_minor'] ?? 0) === 5
        && ($notebook['metadata']['kernelspec']['name'] ?? '') === 'python3'
        && ($notebook['metadata']['colab']['name'] ?? '') === 'sessione-coppiametriche-99-colab.ipynb'
        && $celleValide
        && count(array_unique($idCelle)) === count($idCelle)
    );
    verifica(
        'Export notebook: carica JSON o CSV della sessione, anche in Colab',
        str_contains($codiceNotebook, 'FILE_SESSIONE = "sessione-coppiametriche-99.json"')
        && str_contains($codiceNotebook, 'CSV_SESSIONE = "sessione-coppiametriche-99-python.csv"')
        && str_contains($codiceNotebook, 'ID_SESSIONE = 99')
        && str_contains($codiceNotebook, 'from google.colab import files')
        && str_contains($codiceNotebook, 'files.upload()')
        && str_contains($codiceNotebook, 'json.load')
        && str_contains($codiceNotebook, 'read_csv')
    );
    verifica(
        'Export notebook: pandas, matplotlib e grafici di azioni, segnali e parametri',
        str_contains($codiceNotebook, 'import pandas as pd')
        && str_contains($codiceNotebook, 'import matplotlib.pyplot as plt')
        && str_contains($codiceNotebook, 'Azioni registrate per tipo')
        && str_contains($codiceNotebook, 'Segnali di comportamento per sessione')
        && str_contains($codiceNotebook, 'axvspan')
        && str_contains($codiceNotebook, 'Parametri di usabilità')
    );
    verifica(
        'Export notebook: segnali di frustrazione con le soglie del cruscotto',
        str_contains($codiceNotebook, 'SOGLIA_RITORNI = 4')
        && str_contains($codiceNotebook, 'SOGLIA_PERMANENZA_S = 600')
        && str_contains($codiceNotebook, 'SOGLIA_PAUSA_S = 60')
        && str_contains($codiceNotebook, 'SOGLIA_SPOSTAMENTI = 8')
        && str_contains($codiceNotebook, 'SOGLIA_ANNULLAMENTI = 3')
        && str_contains($codiceNotebook, '"Elementi rivisitati"')
        && str_contains($codiceNotebook, '"Pause lunghe"')
        && str_contains($codiceNotebook, 'livello_frustrazione')
        && str_contains($codiceNotebook, 'nessun_dato')
    );
    verifica(
        'Export notebook: dichiara che non misura emozioni',
        str_contains($testoNotebook, "L'app **non misura emozioni**")
        && str_contains($testoNotebook, 'segnali di comportamento')
    );
    verifica(
        'Export notebook: confronto tra più sessioni e riepilogo CSV',
        str_contains($codiceNotebook, 'glob("sessione-*.json")')
        && str_contains($codiceNotebook, 'id_letti')
        && str_contains($codiceNotebook, 'riepilogo.to_csv("riepilogo-sessioni.csv")')
        && str_contains($testoNotebook, 'confrontare più sessioni')
    );
    // Lo pseudonimo finisce in una stringa Python: virgolette e barre devono restare innocue.
    $notebookSpeciale = json_decode(export_contenuto_notebook(['id' => 7, 'pseudonimo' => 'Coppia"B\\', 'url' => '', 'creato_il' => null]), true);
    $impostazioniSpeciali = implode('', (array) ($notebookSpeciale['cells'][1]['source'] ?? []));
    verifica(
        'Export notebook: pseudonimo racchiuso in modo sicuro nel codice Python',
        str_contains($impostazioniSpeciali, 'PSEUDONIMO_SESSIONE = "Coppia\"B\\\\"')
    );

    $csvVuoto = export_contenuto_csv_excel(['id' => 100, 'pseudonimo' => 'Vuota', 'url' => $urlLocale, 'creato_il' => '2026-12-08 11:00:00'], []);
    $righeVuote = preg_split("/\r\n|\n/", rtrim($csvVuoto, "\r\n"));
    verifica('Export CSV vuoto: solo intestazioni', is_array($righeVuote) && count($righeVuote) === 1);

    $jsonVuoto = json_decode(export_contenuto_json(
        ['id' => 100, 'pseudonimo' => 'Vuota', 'url' => $urlLocale, 'creato_il' => '2026-12-08 11:00:00'],
        [],
        $metricheVuote
    ), true);
    verifica(
        'Export JSON vuoto: struttura valida',
        is_array($jsonVuoto)
        && ($jsonVuoto['sessione']['id'] ?? 0) === 100
        && $jsonVuoto['eventi'] === []
        && ($jsonVuoto['metriche']['totale_eventi'] ?? -1) === 0
    );

    $sessioneAgente = [
        'id' => 77,
        'pseudonimo' => 'AgenteAI',
        'url' => $urlLocale,
        'creato_il' => '2026-12-08 12:00:00',
    ];
    $eventiAgente = [
        ['id' => 1, 'sessione_id' => 77, 'tipo' => 'modifica_testo', 'target' => 'main p', 'valore' => '{"testo":"Corretto","avvisi":[]}', 'esito' => 'ok', 'ora' => '2026-12-08 12:00:05'],
        ['id' => 2, 'sessione_id' => 77, 'tipo' => 'drag', 'target' => 'main img', 'valore' => '{"metodo":"mouse"}', 'esito' => 'ok', 'ora' => '2026-12-08 12:00:10'],
    ];
    $metricheAgente = calcola_metriche($sessioneAgente, $eventiAgente);
    $jsonAgente = json_decode(export_contenuto_json($sessioneAgente, $eventiAgente, $metricheAgente), true);
    $csvAgente = export_contenuto_csv_python($sessioneAgente, $eventiAgente);
    verifica(
        'Export AgenteAI: sessione distinta nei dati',
        is_array($jsonAgente)
        && ($jsonAgente['sessione']['pseudonimo'] ?? '') === 'AgenteAI'
        && count($jsonAgente['eventi'] ?? []) === 2
        && ($jsonAgente['metriche']['sessione']['pseudonimo'] ?? '') === 'AgenteAI'
    );
    verifica(
        'Export AgenteAI: CSV contiene pseudonimo ed eventi',
        str_contains($csvAgente, 'AgenteAI')
        && str_contains($csvAgente, 'modifica_testo')
        && str_contains($csvAgente, 'drag')
    );

    $configTest = require percorso($radice, 'inc/config.php');
    $nomeDbTest = (string) ($configTest['test_name'] ?? 'analisi_siti_web_test');
    $serverApi = null;

    try {
        $serverApi = avvia_server_test($radice, $nomeDbTest, ['ANALISI_PAGINE_SALVATE' => $cartellaPagineTest]);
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

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idApi . '&formato=csv_excel');
        $intestazioniExport = strtoupper(implode("\n", $risposta['intestazioni']));
        verifica('API export CSV Excel: status 200', $risposta['stato'] === 200);
        verifica('API export CSV Excel: content type CSV', str_contains($intestazioniExport, 'CONTENT-TYPE: TEXT/CSV'));
        verifica('API export CSV Excel: attachment filename', str_contains($intestazioniExport, 'CONTENT-DISPOSITION: ATTACHMENT; FILENAME="SESSIONE-'));
        verifica('API export CSV Excel: BOM e punto e virgola', str_starts_with($risposta['corpo'], "\xEF\xBB\xBF") && str_contains($risposta['corpo'], 'sessione_id;pseudonimo;'));
        verifica('API export CSV Excel: contiene eventi sessione', str_contains($risposta['corpo'], (string) $idApi) && str_contains($risposta['corpo'], 'drag'));
        verifica('API export CSV Excel: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idApi . '&formato=csv_python');
        $intestazioniExport = strtoupper(implode("\n", $risposta['intestazioni']));
        verifica('API export CSV Python: status 200', $risposta['stato'] === 200);
        verifica('API export CSV Python: senza BOM e con virgola', !str_starts_with($risposta['corpo'], "\xEF\xBB\xBF") && str_contains($risposta['corpo'], 'sessione_id,pseudonimo,'));
        verifica('API export CSV Python: filename python', str_contains($intestazioniExport, '-PYTHON.CSV"'));
        verifica('API export CSV Python: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idApi . '&formato=json');
        $jsonExportApi = $risposta['json'];
        verifica('API export JSON: status 200', $risposta['stato'] === 200);
        verifica(
            'API export JSON: sessione eventi e metriche',
            is_array($jsonExportApi)
            && ($jsonExportApi['sessione']['id'] ?? 0) === $idApi
            && count($jsonExportApi['eventi'] ?? []) === 4
            && isset($jsonExportApi['metriche']['parametri']['efficacia'])
        );
        verifica('API export JSON: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idApi . '&formato=colab');
        $intestazioniExport = strtoupper(implode("\n", $risposta['intestazioni']));
        $notebookApi = json_decode($risposta['corpo'], true);
        verifica('API export notebook: status 200', $risposta['stato'] === 200);
        verifica('API export notebook: content type ipynb', str_contains($intestazioniExport, 'CONTENT-TYPE: APPLICATION/X-IPYNB+JSON'));
        verifica('API export notebook: filename colab.ipynb', str_contains($intestazioniExport, '-COLAB.IPYNB"'));
        verifica(
            'API export notebook: notebook valido con pandas e matplotlib',
            is_array($notebookApi)
            && ($notebookApi['nbformat'] ?? 0) === 4
            && str_contains($risposta['corpo'], 'import pandas as pd')
            && str_contains($risposta['corpo'], 'matplotlib.pyplot')
        );
        verifica('API export notebook: nessun errore PHP', risposta_senza_errori_php($risposta));
        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idApi . '&formato=python');
        verifica('API export: il vecchio formato python è rifiutato', $risposta['stato'] === 422);

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idSessioneVuota . '&formato=csv_excel');
        $righeExportVuoto = preg_split("/\r\n|\n/", rtrim($risposta['corpo'], "\r\n"));
        verifica('API export vuoto CSV: solo intestazioni', $risposta['stato'] === 200 && is_array($righeExportVuoto) && count($righeExportVuoto) === 1);

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idSessioneVuota . '&formato=json');
        $jsonExportVuoto = $risposta['json'];
        verifica(
            'API export vuoto JSON: struttura valida',
            $risposta['stato'] === 200
            && is_array($jsonExportVuoto)
            && $jsonExportVuoto['eventi'] === []
            && ($jsonExportVuoto['metriche']['totale_eventi'] ?? -1) === 0
        );

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=' . $idApi . '&formato=pdf');
        verifica('API export formato non valido: status 422', $risposta['stato'] === 422);
        verifica('API export formato non valido: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/api/export.php?id=999999&formato=json');
        verifica('API export sessione inesistente: status 404', $risposta['stato'] === 404);
        verifica('API export sessione inesistente: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'POST', '/api/export.php?id=' . $idApi . '&formato=json');
        verifica('API export: metodo POST rifiutato', $risposta['stato'] === 405);
        verifica('API export: header Allow GET', str_contains(strtoupper(implode("\n", $risposta['intestazioni'])), 'ALLOW: GET'));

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

        // Passo 8: salvataggio della pagina dall'editor.
        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idSessione);
        verifica('Editor: pulsante Salva pagina presente', str_contains($risposta['corpo'], 'id="salva-pagina"') && str_contains($risposta['corpo'], 'id="stato-pagina"'));
        verifica('Editor senza salvataggio: anteprima della pagina originale', str_contains($risposta['corpo'], 'src="' . $urlLocale . '"'));
        verifica('Editor senza salvataggio: link alla copia nascosto', preg_match('/id="apri-pagina-salvata"[^>]*hidden/s', $risposta['corpo']) === 1);
        verifica(
            'Editor senza salvataggio: pulsante Originale attivo e messaggio senza versioni',
            preg_match('/data-versione="0"[^>]*aria-pressed="true"[^>]*>Originale</s', $risposta['corpo']) === 1
            && preg_match('/id="nessuna-versione"[^>]*hidden/s', $risposta['corpo']) === 0
            && str_contains($risposta['corpo'], 'Salva nuova versione')
            && str_contains($risposta['corpo'], 'la pagina originale')
        );

        $htmlDaSalvare = '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Base</title></head><body>'
            . '<h1 style="font-size: 30px; color: #111111;">Titolo più leggibile</h1>'
            . '<button onclick="alert(1)">Invia</button><script>alert(2)</script></body></html>';
        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', [
            'sessione_id' => $idSessione,
            'html' => $htmlDaSalvare,
        ]);
        $jsonPagina = $risposta['json'];
        verifica('API salva pagina: status 201', $risposta['stato'] === 201);
        verifica('API salva pagina: risposta ok', is_array($jsonPagina) && ($jsonPagina['ok'] ?? false) === true);
        verifica('API salva pagina: file della versione 1', ($jsonPagina['file'] ?? '') === 'sessione-' . $idSessione . '-v1.html' && ($jsonPagina['versione'] ?? 0) === 1);
        verifica('API salva pagina: URL della versione', ($jsonPagina['url'] ?? '') === 'pagina-salvata.php?id=' . $idSessione . '&versione=1');
        verifica(
            'API salva pagina: dati della versione per l editor',
            ($jsonPagina['versione_salvata']['etichetta'] ?? '') === 'Versione 1'
            && str_starts_with((string) ($jsonPagina['versione_salvata']['descrizione'] ?? ''), 'Versione 1, salvata il ')
        );
        verifica('API salva pagina: nessun errore PHP', risposta_senza_errori_php($risposta));
        $fileSalvato = $cartellaPagineTest . DIRECTORY_SEPARATOR . 'sessione-' . $idSessione . '-v1.html';
        $contenutoSalvato = is_file($fileSalvato) ? (string) file_get_contents($fileSalvato) : '';
        verifica('API salva pagina: file scritto e ripulito', str_contains($contenutoSalvato, 'Titolo più leggibile') && !str_contains($contenutoSalvato, 'alert('));

        $eventiSalvataggio = $pdoTest->prepare('SELECT COUNT(*) FROM eventi WHERE sessione_id = :id AND tipo = :tipo AND esito = :esito');
        $eventiSalvataggio->execute([':id' => $idSessione, ':tipo' => 'salva_pagina', ':esito' => 'ok']);
        verifica('API salva pagina: evento salva_pagina registrato', (int) $eventiSalvataggio->fetchColumn() === 1);

        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=' . $idSessione);
        $intestazioniPagina = strtoupper(implode("\n", $risposta['intestazioni']));
        verifica('Pagina salvata: status 200', $risposta['stato'] === 200);
        verifica('Pagina salvata: HTML UTF-8', str_contains($intestazioniPagina, 'CONTENT-TYPE: TEXT/HTML; CHARSET=UTF-8'));
        verifica('Pagina salvata: mostra le modifiche', str_contains($risposta['corpo'], 'font-size: 30px') && str_contains($risposta['corpo'], 'Titolo più leggibile'));
        verifica('Pagina salvata: risorse dalla pagina originale', str_contains($risposta['corpo'], '<base href="' . $urlLocale . '">'));

        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', [
            'sessione_id' => $idSessione,
            'html' => str_replace('Titolo più leggibile', 'Titolo della versione due', $htmlDaSalvare),
        ]);
        verifica('API salva pagina: secondo salvataggio crea la versione 2', $risposta['stato'] === 201 && ($risposta['json']['versione'] ?? 0) === 2);
        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=' . $idSessione . '&versione=1');
        verifica('Pagina salvata: la versione 1 si riapre invariata', $risposta['stato'] === 200 && str_contains($risposta['corpo'], 'Titolo più leggibile') && !str_contains($risposta['corpo'], 'versione due'));
        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=' . $idSessione);
        verifica('Pagina salvata: senza numero mostra l ultima versione', $risposta['stato'] === 200 && str_contains($risposta['corpo'], 'Titolo della versione due'));
        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=' . $idSessione . '&versione=7');
        verifica('Pagina salvata: versione inesistente 404', $risposta['stato'] === 404 && str_contains($risposta['corpo'], 'non esiste'));
        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=' . $idSessione . '&versione=../1');
        verifica('Pagina salvata: versione manipolata 422', $risposta['stato'] === 422);

        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idSessione);
        verifica('Editor con versioni: anteprima dell ultima versione', str_contains($risposta['corpo'], 'src="pagina-salvata.php?id=' . $idSessione . '&amp;versione=2"'));
        verifica('Editor con versioni: messaggio versione aperta', str_contains($risposta['corpo'], 'Versione 2, salvata il '));
        verifica('Editor con versioni: link alla versione visibile', preg_match('/id="apri-pagina-salvata"[^>]*hidden/s', $risposta['corpo']) === 0);
        verifica(
            'Editor con versioni: pulsanti Originale, Versione 1 e Versione 2 visibili',
            str_contains($risposta['corpo'], '>Originale</button>')
            && preg_match('/data-versione="1"[^>]*aria-pressed="false"[^>]*>Versione 1 /s', $risposta['corpo']) === 1
            && preg_match('/data-versione="2"[^>]*aria-pressed="true"[^>]*>Versione 2 /s', $risposta['corpo']) === 1
            && preg_match('/id="nessuna-versione"[^>]*hidden/s', $risposta['corpo']) === 1
        );
        verifica('Editor con versioni: nessun errore PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idSessione . '&versione=1');
        verifica('Editor: riapre la versione richiesta', str_contains($risposta['corpo'], 'src="pagina-salvata.php?id=' . $idSessione . '&amp;versione=1"') && preg_match('/data-versione="1"[^>]*aria-pressed="true"/s', $risposta['corpo']) === 1);
        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idSessione . '&versione=originale');
        verifica('Editor: riapre l originale anche con versioni salvate', str_contains($risposta['corpo'], 'src="' . $urlLocale . '"') && preg_match('/data-versione="0"[^>]*aria-pressed="true"/s', $risposta['corpo']) === 1);
        $risposta = richiesta_api($portaApi, 'GET', '/editor.php?id=' . $idSessione . '&versione=99');
        verifica('Editor: versione inesistente apre l ultima con avviso', str_contains($risposta['corpo'], 'versione=2"') && str_contains($risposta['corpo'], 'La versione richiesta non esiste'));
        verifica('Editor: versione inesistente senza errori PHP', risposta_senza_errori_php($risposta));

        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=' . $idApi);
        verifica('Pagina salvata assente: status 404', $risposta['stato'] === 404 && str_contains($risposta['corpo'], 'non ha ancora una pagina salvata'));
        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=abc');
        verifica('Pagina salvata id non valido: status 422', $risposta['stato'] === 422);
        $risposta = richiesta_api($portaApi, 'GET', '/pagina-salvata.php?id=../../inc/config');
        verifica('Pagina salvata: percorso manipolato rifiutato', $risposta['stato'] === 422 && !str_contains($risposta['corpo'], 'ANALISI_DB'));

        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', ['sessione_id' => $idSessione]);
        verifica('API salva pagina senza HTML: status 422', $risposta['stato'] === 422 && str_contains((string) ($risposta['json']['errore'] ?? ''), 'Non è arrivata'));
        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', ['sessione_id' => $idSessione, 'html' => 'solo testo']);
        verifica('API salva pagina non HTML: status 422', $risposta['stato'] === 422);
        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', [
            'sessione_id' => $idSessione,
            'html' => '<html><body>' . str_repeat('a', PAGINA_DIMENSIONE_MASSIMA) . '</body></html>',
        ]);
        verifica('API salva pagina troppo grande: status 422', $risposta['stato'] === 422 && str_contains((string) ($risposta['json']['errore'] ?? ''), '2 MB'));
        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', ['sessione_id' => 999999, 'html' => $htmlDaSalvare]);
        verifica('API salva pagina sessione inesistente: status 404', $risposta['stato'] === 404);
        $risposta = richiesta_api($portaApi, 'POST', '/api/salva-pagina.php', ['sessione_id' => $idEsterno, 'html' => $htmlDaSalvare]);
        verifica('API salva pagina URL esterno: status 422', $risposta['stato'] === 422 && elenca_versioni_pagina($idEsterno) === []);
        $risposta = richiesta_api($portaApi, 'GET', '/api/salva-pagina.php');
        verifica('API salva pagina: metodo GET rifiutato', $risposta['stato'] === 405);
        verifica('API salva pagina: errori senza warning PHP', risposta_senza_errori_php($risposta));
    } finally {
        if ($serverApi !== null) {
            ferma_server_test($serverApi);
        }
    }

    $pdoTest->exec('DELETE FROM eventi');
    $pdoTest->exec('DELETE FROM sessioni');
} catch (Throwable $e) {
    verifica('Test database e salvataggio: ' . $e->getMessage(), false);
} finally {
    elimina_cartella($cartellaPagineTest);
    putenv('ANALISI_PAGINE_SALVATE');
}

echo "\n{$totale} verifiche, {$fallimenti} fallite.\n";
