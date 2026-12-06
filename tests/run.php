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
    $server->exec(
        'CREATE DATABASE IF NOT EXISTS ' . $nomeSql
        . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );

    $pdo = connessione_db($nome);
    $schema = (string) file_get_contents(percorso($radice, 'sql/schema.sql'));
    esegui_schema($pdo, $schema);

    $pdo->exec('DELETE FROM azioni');
    $pdo->exec('DELETE FROM segnali');
    $pdo->exec('DELETE FROM sessioni');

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

function esegui_api_cli(
    string $radice,
    string $file,
    array $post,
    string $metodo = 'POST',
    array $get = []
): array {
    $codice = '$_SERVER["REQUEST_METHOD"] = ' . var_export($metodo, true)
        . '; $_POST = ' . var_export($post, true)
        . '; $_GET = ' . var_export($get, true)
        . '; require ' . var_export($file, true) . ';';

    $descrittori = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $processo = proc_open([PHP_BINARY, '-r', $codice], $descrittori, $pipes, $radice);
    if (!is_resource($processo)) {
        return ['uscita' => '', 'errore' => 'Impossibile avviare il processo PHP.'];
    }

    $uscita = stream_get_contents($pipes[1]);
    $errore = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($processo);

    return ['uscita' => (string) $uscita, 'errore' => (string) $errore];
}

function leggi_csv(string $csv): array
{
    $flusso = fopen('php://temp', 'r+');
    if ($flusso === false) {
        return [];
    }

    fwrite($flusso, $csv);
    rewind($flusso);

    $righe = [];
    while (($riga = fgetcsv($flusso, 0, ',', '"', '')) !== false) {
        $righe[] = $riga;
    }

    fclose($flusso);
    return $righe;
}

$file_minimi = [
    'index.php',
    'analizza.php',
    'inc/config.php',
    'inc/db.php',
    'inc/validazione.php',
    'inc/azioni.php',
    'inc/segnali.php',
    'inc/csv.php',
    'inc/api.php',
    'api/sessione.php',
    'api/azione.php',
    'api/segnale.php',
    'api/esporta.php',
    'sql/schema.sql',
    'css/stile.css',
    'js/app.js',
    'js/editor.js',
    'js/segnali.js',
    'pagine-prova/base.html',
    'pagine-prova/base.css',
    'pagine-prova/immagine-prova.svg',
    'pagine-prova/lenta.html',
    'pagine-prova/lenta.js',
    'pagine-prova/instabile.html',
    'pagine-prova/instabile.js',
    'tests/run.php',
];

foreach ($file_minimi as $file) {
    verifica('Esiste ' . $file, is_file(percorso($radice, $file)));
}

controlla_sintassi($radice);

$schema = (string) file_get_contents(percorso($radice, 'sql/schema.sql'));
foreach (['sessioni', 'azioni', 'segnali'] as $tabella) {
    verifica('Lo schema contiene la tabella ' . $tabella, schema_ha_tabella($schema, $tabella));
}

require_once percorso($radice, 'inc/validazione.php');
verifica('Esiste la funzione valida_url', function_exists('valida_url'));
verifica('Esiste la funzione valida_pseudonimo', function_exists('valida_pseudonimo'));

if (function_exists('valida_url')) {
    $casiUrl = [
        ['http://localhost/analisi-siti-web/pagine-prova/base.html', true],
        ['https://example.com', true],
        ['  https://example.com  ', true],
        ['', false],
        ['   ', false],
        ['javascript:alert(1)', false],
        ['ftp://example.com', false],
        ['non-un-url', false],
        ['http://', false],
    ];

    foreach ($casiUrl as [$url, $atteso]) {
        verifica(
            'valida_url(' . var_export($url, true) . ') = ' . ($atteso ? 'true' : 'false'),
            valida_url($url) === $atteso
        );
    }
}

if (function_exists('valida_pseudonimo')) {
    $casiPseudonimo = [
        ['Studente01', true],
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
}

$analizzatore = (string) file_get_contents(percorso($radice, 'analizza.php'));
verifica('Analizzatore: meta viewport presente', str_contains($analizzatore, 'name="viewport"'));
verifica('Analizzatore: contenitore della pagina presente', str_contains($analizzatore, 'id="pagina-analizzata"'));
verifica('Analizzatore: titolo accessibile dell\'iframe', str_contains($analizzatore, 'title="Pagina da analizzare"'));
verifica('Analizzatore: errore URL in italiano presente', str_contains($analizzatore, 'non è una pagina locale'));

$comandiItaliani = [
    'comando-copia' => 'Copia',
    'comando-taglia' => 'Taglia',
    'comando-incolla' => 'Incolla',
    'comando-cancella' => 'Cancella',
];

foreach ($comandiItaliani as $idComando => $etichettaComando) {
    verifica(
        'Analizzatore: comando ' . $etichettaComando . ' presente con etichetta italiana',
        str_contains($analizzatore, 'id="' . $idComando . '"')
            && str_contains($analizzatore, '>' . $etichettaComando . '</button>')
    );
}

verifica(
    'Analizzatore: zona di destinazione per Incolla',
    str_contains($analizzatore, 'id="zona-incolla"')
        && str_contains($analizzatore, '<select')
        && str_contains($analizzatore, 'foreach (zone_spostamento() as $zona)')
);
verifica(
    'Analizzatore: riepilogo di selezione, comando e appunti',
    str_contains($analizzatore, 'class="comandi-selezione"')
        && str_contains($analizzatore, 'class="comandi-attivo"')
        && str_contains($analizzatore, 'class="comandi-appunti"')
        && str_contains($analizzatore, 'class="comandi-risultato"')
        && str_contains($analizzatore, 'aria-live="polite"')
);
verifica(
    'Analizzatore: istruzioni per copiare, tagliare, incollare e cancellare',
    str_contains($analizzatore, 'Per copiare, tagliare o cancellare')
        && str_contains($analizzatore, 'Per incollare')
);
verifica(
    'Analizzatore: pannello dei segnali presente',
    str_contains($analizzatore, 'class="segnali"')
        && str_contains($analizzatore, 'Segnali di frustrazione')
        && str_contains($analizzatore, 'Nessun segnale rilevato per ora')
);
verifica(
    'Analizzatore: pannello dei segnali collegato alla sessione e alle soglie',
    str_contains($analizzatore, 'data-sessione-id=')
        && str_contains($analizzatore, 'data-soglia-permanenza=')
        && str_contains($analizzatore, 'data-visite-ritorno=')
        && str_contains($analizzatore, 'data-soglia-caricamento=')
        && str_contains($analizzatore, 'data-soglia-layout=')
        && str_contains($analizzatore, 'data-etichette=')
);
verifica(
    'Analizzatore: pannello dei segnali annunciato agli screen reader',
    str_contains($analizzatore, 'role="log"')
        && str_contains($analizzatore, 'aria-live="polite"')
        && str_contains($analizzatore, 'class="stato-segnali" role="status"')
);
verifica(
    'Analizzatore: script dei segnali caricato',
    str_contains($analizzatore, 'src="js/segnali.js"')
);
verifica(
    'Analizzatore: pulsante Scarica CSV presente',
    str_contains($analizzatore, 'Scarica CSV')
        && str_contains($analizzatore, 'api/esporta.php?id=')
        && str_contains($analizzatore, 'download')
);
verifica(
    'Analizzatore: esportazione CSV spiegata in italiano',
    str_contains($analizzatore, 'Esporta il report')
        && str_contains($analizzatore, 'Excel o Fogli Google')
);

$paginaProva = (string) file_get_contents(percorso($radice, 'pagine-prova/base.html'));
verifica('Pagina di prova: titolo presente', str_contains($paginaProva, '<h1'));
verifica('Pagina di prova: collegamento presente', str_contains($paginaProva, '<a '));
verifica('Pagina di prova: pulsante presente', str_contains($paginaProva, '<button'));
verifica('Pagina di prova: meta viewport presente', str_contains($paginaProva, 'name="viewport"'));
verifica('Pagina di prova: immagine presente', str_contains($paginaProva, '<img'));
verifica('Pagina di prova: video presente', str_contains($paginaProva, '<video'));
verifica('Pagina di prova: zona alta presente', str_contains($paginaProva, 'data-zona="Zona alta"'));
verifica('Pagina di prova: zona bassa presente', str_contains($paginaProva, 'data-zona="Zona bassa"'));
verifica('Pagina di prova: pulsanti Metti qui presenti', substr_count($paginaProva, 'Metti qui') >= 2);
verifica(
    'Pagina di prova: istruzioni per la tastiera',
    str_contains($paginaProva, 'Tab')
        && str_contains($paginaProva, 'Invio')
        && str_contains($paginaProva, 'Spazio')
);
verifica('Pagina di prova: tre elementi spostabili', substr_count($paginaProva, 'data-elemento=') === 3);
verifica('Pagina di prova: tre elementi trascinabili', substr_count($paginaProva, 'draggable="true"') === 3);
verifica('Pagina di prova: tre elementi raggiungibili con Tab', substr_count($paginaProva, 'tabindex="0"') >= 3);
verifica(
    'Pagina di prova: istruzioni collegate agli oggetti',
    substr_count($paginaProva, 'aria-describedby="istruzioni-spostamento"') === 3
);
verifica('Pagina di prova: etichetta immagine', str_contains($paginaProva, 'alt="Immagine di prova"'));
verifica('Pagina di prova: etichetta video', str_contains($paginaProva, 'aria-label="Video di prova"'));
verifica(
    'Pagina di prova: stato del movimento annunciato',
    str_contains($paginaProva, 'class="stato-movimento"')
        && str_contains($paginaProva, 'role="status"')
);

$paginaLenta = (string) file_get_contents(percorso($radice, 'pagine-prova/lenta.html'));
verifica(
    'Pagina lenta: contenuto e script locale',
    str_contains($paginaLenta, 'Pagina lenta')
        && str_contains($paginaLenta, 'src="lenta.js"')
        && !str_contains($paginaLenta, 'http://')
        && !str_contains($paginaLenta, 'https://')
);
$jsLenta = (string) file_get_contents(percorso($radice, 'pagine-prova/lenta.js'));
verifica(
    'Pagina lenta: ritardo simulato nel caricamento',
    str_contains($jsLenta, 'Date.now()') && str_contains($jsLenta, 'while')
);

$paginaInstabile = (string) file_get_contents(percorso($radice, 'pagine-prova/instabile.html'));
verifica(
    'Pagina instabile: contenuto e script locale',
    str_contains($paginaInstabile, 'Pagina instabile')
        && str_contains($paginaInstabile, 'class="spazio-instabile"')
        && str_contains($paginaInstabile, 'src="instabile.js"')
        && !str_contains($paginaInstabile, 'http://')
        && !str_contains($paginaInstabile, 'https://')
);
$jsInstabile = (string) file_get_contents(percorso($radice, 'pagine-prova/instabile.js'));
verifica(
    'Pagina instabile: spostamento del contenuto dopo il caricamento',
    str_contains($jsInstabile, 'window.addEventListener(\'load\'')
        && str_contains($jsInstabile, '.spazio-instabile')
        && str_contains($jsInstabile, 'classList.add(\'attivo\')')
);

$immagineProva = (string) file_get_contents(percorso($radice, 'pagine-prova/immagine-prova.svg'));
verifica('Immagine di prova SVG presente', str_contains($immagineProva, '<svg'));

require_once percorso($radice, 'inc/azioni.php');
require_once percorso($radice, 'inc/segnali.php');
require_once percorso($radice, 'inc/csv.php');
verifica('Esiste la funzione zone_spostamento', function_exists('zone_spostamento'));
verifica('Esiste la funzione elementi_spostabili', function_exists('elementi_spostabili'));
verifica('Esiste la funzione zona_spostamento_valida', function_exists('zona_spostamento_valida'));
verifica('Esiste la funzione elemento_spostabile_valido', function_exists('elemento_spostabile_valido'));
verifica('Esiste la funzione salva_spostamento', function_exists('salva_spostamento'));
verifica('Esiste la funzione tipi_azione_validi', function_exists('tipi_azione_validi'));
verifica('Esiste la funzione tipo_azione_valido', function_exists('tipo_azione_valido'));
verifica('Esiste la funzione stato_appunti', function_exists('stato_appunti'));
verifica('Esiste la funzione stato_cancellato', function_exists('stato_cancellato'));
verifica('Esiste la funzione salva_copia', function_exists('salva_copia'));
verifica('Esiste la funzione salva_taglio', function_exists('salva_taglio'));
verifica('Esiste la funzione salva_incolla', function_exists('salva_incolla'));
verifica('Esiste la funzione salva_cancellazione', function_exists('salva_cancellazione'));

if (function_exists('tipi_azione_validi')) {
    verifica(
        'Tipi di azione previsti',
        tipi_azione_validi() === ['font', 'bottone', 'colore', 'sposta', 'copia', 'taglia', 'incolla', 'cancella']
    );
}

if (function_exists('tipo_azione_valido')) {
    verifica('Tipo copia riconosciuto', tipo_azione_valido('copia'));
    verifica('Tipo taglia riconosciuto', tipo_azione_valido('taglia'));
    verifica('Tipo incolla riconosciuto', tipo_azione_valido('incolla'));
    verifica('Tipo cancella riconosciuto', tipo_azione_valido('cancella'));
    verifica('Tipo non previsto rifiutato', !tipo_azione_valido('elimina'));
}

if (function_exists('stato_appunti')) {
    verifica('Stato degli appunti leggibile', stato_appunti() === 'Appunti');
}

if (function_exists('stato_cancellato')) {
    verifica('Stato della cancellazione leggibile', stato_cancellato() === 'Cancellato');
}

if (function_exists('zone_spostamento')) {
    verifica('Zone di spostamento previste', zone_spostamento() === ['Zona alta', 'Zona bassa']);
}

if (function_exists('elementi_spostabili')) {
    verifica('Elementi spostabili previsti', elementi_spostabili() === ['immagine', 'bottone', 'video']);
}

if (function_exists('zona_spostamento_valida')) {
    verifica('Zona alta riconosciuta', zona_spostamento_valida('Zona alta'));
    verifica('Zona inesistente rifiutata', !zona_spostamento_valida('Zona inesistente'));
}

if (function_exists('elemento_spostabile_valido')) {
    verifica('Immagine riconosciuta come spostabile', elemento_spostabile_valido('immagine'));
    verifica('Elemento non spostabile rifiutato', !elemento_spostabile_valido('testo'));
}

verifica('Esiste la funzione tipi_segnale_validi', function_exists('tipi_segnale_validi'));
verifica('Esiste la funzione tipo_segnale_valido', function_exists('tipo_segnale_valido'));
verifica('Esiste la funzione etichette_segnali', function_exists('etichette_segnali'));
verifica('Esiste la funzione soglie_segnali', function_exists('soglie_segnali'));
verifica('Esiste la funzione salva_segnale', function_exists('salva_segnale'));
verifica('Esiste la funzione elenca_azioni_sessione', function_exists('elenca_azioni_sessione'));
verifica('Esiste la funzione elenca_segnali_sessione', function_exists('elenca_segnali_sessione'));
verifica('Esiste la funzione intestazioni_csv', function_exists('intestazioni_csv'));
verifica('Esiste la funzione righe_csv_sessione', function_exists('righe_csv_sessione'));
verifica('Esiste la funzione genera_csv', function_exists('genera_csv'));
verifica('Esiste la funzione csv_con_bom', function_exists('csv_con_bom'));
verifica('Esiste la funzione nome_file_csv', function_exists('nome_file_csv'));

if (function_exists('tipi_segnale_validi')) {
    verifica(
        'Tipi di segnale previsti',
        tipi_segnale_validi() === ['permanenza', 'ritorni', 'caricamento_lento', 'layout_instabile']
    );
}

if (function_exists('tipo_segnale_valido')) {
    verifica('Tipo permanenza riconosciuto', tipo_segnale_valido('permanenza'));
    verifica('Tipo ritorni riconosciuto', tipo_segnale_valido('ritorni'));
    verifica('Tipo caricamento lento riconosciuto', tipo_segnale_valido('caricamento_lento'));
    verifica('Tipo layout instabile riconosciuto', tipo_segnale_valido('layout_instabile'));
    verifica('Tipo di segnale non previsto rifiutato', !tipo_segnale_valido('click'));
}

if (function_exists('etichette_segnali')) {
    $etichette = etichette_segnali();
    verifica('Etichetta italiana del tempo di permanenza', ($etichette['permanenza'] ?? null) === 'Tempo di permanenza');
    verifica('Etichetta italiana dei ritorni', ($etichette['ritorni'] ?? null) === 'Ritorni nella zona');
    verifica('Etichetta italiana del caricamento lento', ($etichette['caricamento_lento'] ?? null) === 'Caricamento lento');
    verifica('Etichetta italiana del layout instabile', ($etichette['layout_instabile'] ?? null) === 'Layout instabile');
}

if (function_exists('soglie_segnali')) {
    $soglie = soglie_segnali();
    verifica('Soglia di permanenza definita', ($soglie['permanenza_ms'] ?? 0) === 2500);
    verifica('Numero di visite per i ritorni definito', ($soglie['visite_ritorno'] ?? 0) === 3);
    verifica('Soglia di caricamento lento definita', ($soglie['caricamento_ms'] ?? 0) === 1500);
    verifica('Soglia in pixel per lo spostamento del layout definita', ($soglie['layout_px'] ?? 0) === 40);
    verifica('Soglia CLS di riserva per il layout definita', ($soglie['layout'] ?? 0) === 0.1);
}

if (function_exists('intestazioni_csv')) {
    verifica(
        'CSV: intestazioni di colonna in italiano',
        intestazioni_csv() === [
            'pseudonimo',
            'url',
            'tipo_record',
            'azione',
            'elemento',
            'valore_prima',
            'valore_dopo',
            'dettaglio',
            'ora',
        ]
    );
}

if (function_exists('genera_csv') && function_exists('intestazioni_csv')) {
    $csvVuoto = genera_csv([]);
    $righeCsvVuoto = leggi_csv($csvVuoto);
    verifica('CSV: sessione senza dati produce solo intestazione', count($righeCsvVuoto) === 1);
    verifica('CSV: intestazione del file vuoto corretta', ($righeCsvVuoto[0] ?? []) === intestazioni_csv());

    $csvAccenti = genera_csv([[
        'pseudonimo' => 'Città',
        'url' => 'http://localhost/pagine-prova/base.html',
        'tipo_record' => 'Azione',
        'azione' => 'font',
        'elemento' => 'Testo è',
        'valore_prima' => '12',
        'valore_dopo' => '16',
        'dettaglio' => 'Dettaglio più lungo',
        'ora' => '2026-12-06 10:00:00',
    ]]);
    verifica(
        'CSV: contenuto UTF-8 con accenti',
        mb_check_encoding($csvAccenti, 'UTF-8')
            && str_contains($csvAccenti, 'Città')
            && str_contains($csvAccenti, 'è')
    );
}

if (function_exists('csv_con_bom')) {
    verifica(
        'CSV: BOM UTF-8 per i fogli di calcolo',
        str_starts_with(csv_con_bom('pseudonimo'), "\xEF\xBB\xBF")
    );
}

if (function_exists('nome_file_csv')) {
    $nomeFile = nome_file_csv(['id' => 12, 'pseudonimo' => 'Città È!']);
    verifica(
        'CSV: nome del file leggibile e sicuro',
        $nomeFile === 'report-Citta-E-12.csv'
    );
}

verifica('Esiste la funzione e_url_locale', function_exists('e_url_locale'));
verifica('Esiste la funzione url_per_iframe', function_exists('url_per_iframe'));

if (function_exists('e_url_locale')) {
    $casiLocali = [
        ['http://localhost/analisi-siti-web/pagine-prova/base.html', true],
        ['http://127.0.0.1:8123/pagine-prova/base.html', true],
        ['http://[::1]/pagine-prova/base.html', true],
        ['https://example.com', false],
        ['javascript:alert(1)', false],
        ['', false],
    ];

    foreach ($casiLocali as [$url, $atteso]) {
        verifica(
            'e_url_locale(' . var_export($url, true) . ') = ' . ($atteso ? 'true' : 'false'),
            e_url_locale($url) === $atteso
        );
    }
}

if (function_exists('url_per_iframe')) {
    $urlConVirgolette = "http://localhost/prova?a=1&b='x'";
    $urlEscapata = url_per_iframe($urlConVirgolette);
    verifica('URL iframe locale accettato', $urlEscapata !== '');
    verifica(
        'URL iframe inserito in modo sicuro',
        str_contains($urlEscapata, '&amp;')
            && str_contains($urlEscapata, '&#039;')
            && !str_contains($urlEscapata, "'")
    );
    verifica('URL iframe non locale rifiutato', url_per_iframe('https://example.com') === '');
}

verifica('Esiste la funzione valida_dimensione_font', function_exists('valida_dimensione_font'));
verifica('Esiste la funzione valida_dimensione_bottone', function_exists('valida_dimensione_bottone'));
verifica('Esiste la funzione valida_colore_esadecimale', function_exists('valida_colore_esadecimale'));

if (function_exists('valida_dimensione_font')) {
    $casiFont = [
        ['16', true],
        ['12', true],
        ['24', true],
        ['11', false],
        ['25', false],
        ['16px', true],
        ['16 px', true],
        ['12px', true],
        ['11px', false],
        ['25px', false],
        ['px', false],
        ['abc', false],
        ['', false],
        [null, false],
    ];

    foreach ($casiFont as [$valore, $atteso]) {
        verifica(
            'valida_dimensione_font(' . var_export($valore, true) . ') = ' . ($atteso ? 'true' : 'false'),
            valida_dimensione_font($valore) === $atteso
        );
    }
}

if (function_exists('valida_dimensione_bottone')) {
    $casiBottone = [
        ['16', true],
        ['12', true],
        ['24', true],
        ['11', false],
        ['25', false],
        ['16px', true],
        ['16 px', true],
        ['12px', true],
        ['11px', false],
        ['25px', false],
        ['px', false],
        [null, false],
    ];

    foreach ($casiBottone as [$valore, $atteso]) {
        verifica(
            'valida_dimensione_bottone(' . var_export($valore, true) . ') = ' . ($atteso ? 'true' : 'false'),
            valida_dimensione_bottone($valore) === $atteso
        );
    }
}

if (function_exists('valida_colore_esadecimale')) {
    $casiColore = [
        ['#1a2b3c', true],
        ['#FFFFFF', true],
        ['#fff', false],
        ['1a2b3c', false],
        ['red', false],
        ['#gghhii', false],
        ['', false],
        [null, false],
    ];

    foreach ($casiColore as [$colore, $atteso]) {
        verifica(
            'valida_colore_esadecimale(' . var_export($colore, true) . ') = ' . ($atteso ? 'true' : 'false'),
            valida_colore_esadecimale($colore) === $atteso
        );
    }
}

foreach (['controllo-font', 'controllo-bottone', 'colore-testo', 'colore-sfondo', 'colore-elemento'] as $controllo) {
    verifica('Analizzatore: controllo ' . $controllo, str_contains($analizzatore, 'id="' . $controllo . '"'));
}

verifica(
    'Analizzatore: etichette italiane dei controlli',
    str_contains($analizzatore, 'Grandezza del testo')
        && str_contains($analizzatore, 'Grandezza dei bottoni')
        && str_contains($analizzatore, 'Colore del testo')
        && str_contains($analizzatore, 'Colore dello sfondo')
        && str_contains($analizzatore, 'Colore degli elementi')
);
verifica('Analizzatore: editor collegato alla sessione', str_contains($analizzatore, 'data-sessione-id='));

$jsEditor = (string) file_get_contents(percorso($radice, 'js/editor.js'));
verifica('Editor JS: applica la grandezza del testo', str_contains($jsEditor, '--font-size'));
verifica('Editor JS: applica la grandezza dei bottoni', str_contains($jsEditor, '--button-size'));
verifica('Editor JS: applica i colori', str_contains($jsEditor, '--colore-testo') && str_contains($jsEditor, '--colore-sfondo'));
verifica('Editor JS: salva le azioni', str_contains($jsEditor, 'api/azione.php'));
verifica(
    'Editor JS: gestisce il trascinamento',
    str_contains($jsEditor, 'dragstart')
        && str_contains($jsEditor, 'dragover')
        && str_contains($jsEditor, 'drop')
);
verifica('Editor JS: gestisce il tocco', str_contains($jsEditor, 'pointerdown'));
verifica('Editor JS: alternativa Metti qui', str_contains($jsEditor, '.metti-qui'));
verifica(
    'Editor JS: salva lo spostamento',
    str_contains($jsEditor, "'sposta'") && str_contains($jsEditor, 'salvaSpostamento')
);
verifica('Editor JS: aggiorna lo stato del movimento', str_contains($jsEditor, '.stato-movimento'));
verifica(
    'Editor JS: gestisce copia, taglia, incolla e cancella',
    str_contains($jsEditor, 'eseguiCopia')
        && str_contains($jsEditor, 'eseguiTaglia')
        && str_contains($jsEditor, 'eseguiIncolla')
        && str_contains($jsEditor, 'eseguiCancella')
        && str_contains($jsEditor, "'copia'")
        && str_contains($jsEditor, "'taglia'")
        && str_contains($jsEditor, "'incolla'")
        && str_contains($jsEditor, "'cancella'")
);
verifica(
    'Editor JS: conserva gli appunti tra copia e incolla',
    str_contains($jsEditor, 'let appunti')
        && str_contains($jsEditor, 'appunti.nodo.cloneNode')
        && str_contains($jsEditor, 'appunti.operazione')
);
verifica(
    'Editor JS: messaggio chiaro con appunti vuoti',
    str_contains($jsEditor, 'nulla da incollare')
        && str_contains($jsEditor, 'Prima copia o taglia un oggetto')
);
verifica(
    'Editor JS: richiede una zona di destinazione per incollare',
    str_contains($jsEditor, 'Scegli una zona di destinazione prima di incollare')
);
verifica(
    'Editor JS: messaggi chiari senza oggetto selezionato',
    str_contains($jsEditor, 'Prima seleziona un oggetto da copiare')
        && str_contains($jsEditor, 'Prima seleziona un oggetto da tagliare')
        && str_contains($jsEditor, 'Prima seleziona un oggetto da cancellare')
);
verifica(
    'Editor JS: ripristina l\'oggetto se il salvataggio fallisce',
    substr_count($jsEditor, 'contenitore.insertBefore') >= 2
        && str_contains($jsEditor, 'contenitore.removeChild(nuovo)')
);
verifica(
    'Editor JS: aggiorna selezione, comando attivo e appunti',
    str_contains($jsEditor, '.comandi-selezione')
        && str_contains($jsEditor, '.comandi-attivo')
        && str_contains($jsEditor, '.comandi-appunti')
        && str_contains($jsEditor, '.comandi-risultato')
);

$jsSegnali = (string) file_get_contents(percorso($radice, 'js/segnali.js'));
verifica(
    'Segnali JS: legge sessione, soglie ed etichette dal pannello',
    str_contains($jsSegnali, 'dataset.sessioneId')
        && str_contains($jsSegnali, 'sogliaPermanenza')
        && str_contains($jsSegnali, 'visiteRitorno')
        && str_contains($jsSegnali, 'sogliaCaricamento')
        && str_contains($jsSegnali, 'sogliaLayout')
        && str_contains($jsSegnali, 'dataset.etichette')
);
verifica(
    'Segnali JS: gestisce i quattro tipi di segnale',
    str_contains($jsSegnali, "'permanenza'")
        && str_contains($jsSegnali, "'ritorni'")
        && str_contains($jsSegnali, "'caricamento_lento'")
        && str_contains($jsSegnali, "'layout_instabile'")
);
verifica(
    'Segnali JS: tempo di permanenza su link e bottoni',
    str_contains($jsSegnali, 'pointerover')
        && str_contains($jsSegnali, 'focusin')
        && str_contains($jsSegnali, 'setTimeout')
        && str_contains($jsSegnali, 'formattaDurata')
);
verifica(
    'Segnali JS: ritorni nelle zone anche con il tocco',
    str_contains($jsSegnali, 'pointerdown')
        && str_contains($jsSegnali, 'visiteZone')
        && str_contains($jsSegnali, 'zonaCorrente')
);
verifica(
    'Segnali JS: caricamento lento misurato con la Navigation Timing',
    str_contains($jsSegnali, "getEntriesByType('navigation')")
        && str_contains($jsSegnali, 'sogliaCaricamento')
);
verifica(
    'Segnali JS: instabilità del layout rilevata',
    str_contains($jsSegnali, 'PerformanceObserver')
        && str_contains($jsSegnali, 'layout-shift')
        && str_contains($jsSegnali, 'hadRecentInput')
);
verifica(
    'Segnali JS: salva i segnali e mostra la conferma',
    str_contains($jsSegnali, 'api/segnale.php')
        && str_contains($jsSegnali, 'Salvataggio in corso')
        && str_contains($jsSegnali, 'Salvato nel report.')
        && str_contains($jsSegnali, 'Non salvato')
);
verifica(
    'Segnali JS: evita segnali duplicati',
    str_contains($jsSegnali, 'new Set()') && str_contains($jsSegnali, 'emessi.has')
);

$cssBase = (string) file_get_contents(percorso($radice, 'pagine-prova/base.css'));
foreach (['--font-size', '--button-size', '--colore-testo', '--colore-sfondo', '--colore-elemento'] as $variabile) {
    verifica('CSS pagina di prova: variabile ' . $variabile, str_contains($cssBase, $variabile));
}
verifica(
    'CSS pagina di prova: zone evidenziate',
    str_contains($cssBase, '.zona-destinazione') && str_contains($cssBase, '.zona-sopra')
);
verifica('CSS pagina di prova: oggetti trascinabili', str_contains($cssBase, 'touch-action: none'));
verifica('CSS pagina di prova: pulsante Metti qui', str_contains($cssBase, '.metti-qui'));

$cssStile = (string) file_get_contents(percorso($radice, 'css/stile.css'));
verifica('CSS analizzatore: comandi degli oggetti', str_contains($cssStile, '.comandi-oggetto'));
verifica('CSS analizzatore: comandi alti almeno 44 px', str_contains($cssStile, '.comando-oggetto') && str_contains($cssStile, 'min-height: 44px'));
verifica('CSS analizzatore: tocco senza doppio zoom', str_contains($cssStile, 'touch-action: manipulation'));
verifica('CSS analizzatore: comandi su due colonne a 360 px', str_contains($cssStile, 'grid-template-columns: repeat(2, minmax(0, 1fr))'));
verifica('CSS analizzatore: Cancella separato dagli altri comandi', str_contains($cssStile, '.comando-oggetto[data-comando="incolla"]') && str_contains($cssStile, '.comando-pericoloso'));
verifica('CSS analizzatore: messaggi dei comandi leggibili', str_contains($cssStile, '.stato-comandi') && str_contains($cssStile, '.comandi-risultato'));
verifica(
    'CSS analizzatore: pannello dei segnali',
    str_contains($cssStile, '.segnali')
        && str_contains($cssStile, '.elenco-segnali')
        && str_contains($cssStile, '.segnale-esito')
        && str_contains($cssStile, '.segnale-vuoto')
        && str_contains($cssStile, '.stato-segnali')
);
verifica(
    'CSS analizzatore: segnali leggibili a 360 px',
    str_contains($cssStile, '.segnali {')
        && str_contains($cssStile, '.segnale-valore')
        && str_contains($cssStile, 'overflow-wrap: anywhere')
);
verifica(
    'CSS analizzatore: sezione di esportazione CSV',
    str_contains($cssStile, '.esportazione {')
        && str_contains($cssStile, '.esportazione h2')
        && str_contains($cssStile, '.esportazione .pulsante')
);
verifica(
    'CSS analizzatore: pulsante CSV raggiungibile a 360 px',
    preg_match(
        '/\.esportazione \.pulsante \{[^}]*display:\s*block;[^}]*width:\s*100%;/s',
        $cssStile
    ) === 1
);
verifica(
    'CSS pagina di prova: spazio per il layout instabile',
    str_contains($cssBase, '.spazio-instabile')
        && str_contains($cssBase, '.spazio-instabile.attivo')
);

try {
    $pdoTest = prepara_database_test($radice);
    require_once percorso($radice, 'inc/azioni.php');
    verifica('Database di test disponibile', true);

    $colonneSessioni = colonne_tabella($pdoTest, 'sessioni');
    foreach (['id', 'pseudonimo', 'url', 'creato_il'] as $colonna) {
        verifica('Tabella sessioni: colonna ' . $colonna, in_array($colonna, $colonneSessioni, true));
    }

    $colonneAzioni = colonne_tabella($pdoTest, 'azioni');
    foreach (['id', 'sessione_id', 'tipo', 'elemento', 'valore_prima', 'valore_dopo', 'ora'] as $colonna) {
        verifica('Tabella azioni: colonna ' . $colonna, in_array($colonna, $colonneAzioni, true));
    }

    $colonneSegnali = colonne_tabella($pdoTest, 'segnali');
    foreach (['id', 'sessione_id', 'tipo', 'elemento', 'valore', 'dettaglio', 'ora'] as $colonna) {
        verifica('Tabella segnali: colonna ' . $colonna, in_array($colonna, $colonneSegnali, true));
    }

    $urlProva = 'http://localhost/analisi-siti-web/pagine-prova/base.html';
    $idSessione = crea_sessione($pdoTest, 'StudenteTest', $urlProva);
    $sessione = trova_sessione($pdoTest, $idSessione) ?? [];

    verifica('Sessione salvata e riletta', $sessione !== []);
    verifica('Pseudonimo salvato', ($sessione['pseudonimo'] ?? null) === 'StudenteTest');
    verifica('URL salvato', ($sessione['url'] ?? null) === $urlProva);
    verifica('Data di creazione presente', !empty($sessione['creato_il']));

    $idAzione = salva_azione($pdoTest, $idSessione, 'prova', 'bottone', '10', '12', 'verifica automatica');
    $stmt = $pdoTest->prepare(
        'SELECT sessione_id, tipo, elemento, valore_prima, valore_dopo, ora
         FROM azioni WHERE id = :id'
    );
    $stmt->execute([':id' => $idAzione]);
    $azione = $stmt->fetch() ?: [];

    verifica('Azione salvata e riletta', $azione !== []);
    verifica('Azione collegata alla sessione', (int) ($azione['sessione_id'] ?? 0) === $idSessione);
    verifica('Tipo azione salvato', ($azione['tipo'] ?? null) === 'prova');
    verifica('Elemento azione salvato', ($azione['elemento'] ?? null) === 'bottone');
    verifica('Valore prima salvato', ($azione['valore_prima'] ?? null) === '10');
    verifica('Valore dopo salvato', ($azione['valore_dopo'] ?? null) === '12');
    verifica('Ora azione presente', !empty($azione['ora']));

    $idSpostamento = salva_spostamento($pdoTest, $idSessione, 'immagine', 'Zona alta', 'Zona bassa');
    $stmtSpostamento = $pdoTest->prepare(
        'SELECT tipo, elemento, valore_prima, valore_dopo, dettaglio, ora
         FROM azioni WHERE id = :id'
    );
    $stmtSpostamento->execute([':id' => $idSpostamento]);
    $spostamento = $stmtSpostamento->fetch() ?: [];

    verifica('Spostamento salvato e riletto', $spostamento !== []);
    verifica('Spostamento: tipo salvato', ($spostamento['tipo'] ?? null) === 'sposta');
    verifica('Spostamento: elemento salvato', ($spostamento['elemento'] ?? null) === 'immagine');
    verifica('Spostamento: zona di partenza salvata', ($spostamento['valore_prima'] ?? null) === 'Zona alta');
    verifica('Spostamento: zona di arrivo salvata', ($spostamento['valore_dopo'] ?? null) === 'Zona bassa');
    verifica(
        'Spostamento: dettaglio leggibile',
        str_contains((string) ($spostamento['dettaglio'] ?? ''), 'Zona alta')
            && str_contains((string) ($spostamento['dettaglio'] ?? ''), 'Zona bassa')
    );
    verifica('Spostamento: ora presente', !empty($spostamento['ora']));

    $spostamentoRifiutato = false;
    try {
        salva_spostamento($pdoTest, $idSessione, 'video', 'Zona alta', 'Zona alta');
    } catch (InvalidArgumentException $e) {
        $spostamentoRifiutato = true;
    }
    verifica('Spostamento verso la stessa zona rifiutato dal salvataggio', $spostamentoRifiutato);

    $idCopia = salva_copia($pdoTest, $idSessione, 'immagine', 'Zona alta');
    $stmtCopia = $pdoTest->prepare(
        'SELECT tipo, elemento, valore_prima, valore_dopo, dettaglio, ora
         FROM azioni WHERE id = :id'
    );
    $stmtCopia->execute([':id' => $idCopia]);
    $copia = $stmtCopia->fetch() ?: [];

    verifica('Copia salvata e riletta', $copia !== []);
    verifica('Copia: tipo salvato', ($copia['tipo'] ?? null) === 'copia');
    verifica('Copia: elemento salvato', ($copia['elemento'] ?? null) === 'immagine');
    verifica('Copia: zona di partenza salvata', ($copia['valore_prima'] ?? null) === 'Zona alta');
    verifica('Copia: stato degli appunti salvato', ($copia['valore_dopo'] ?? null) === stato_appunti());
    verifica('Copia: dettaglio leggibile', str_contains((string) ($copia['dettaglio'] ?? ''), 'immagine'));
    verifica('Copia: ora presente', !empty($copia['ora']));

    $idTaglio = salva_taglio($pdoTest, $idSessione, 'bottone', 'Zona alta');
    $stmtTaglio = $pdoTest->prepare(
        'SELECT tipo, elemento, valore_prima, valore_dopo, dettaglio, ora
         FROM azioni WHERE id = :id'
    );
    $stmtTaglio->execute([':id' => $idTaglio]);
    $taglio = $stmtTaglio->fetch() ?: [];

    verifica('Taglio salvato e riletto', $taglio !== []);
    verifica('Taglio: tipo salvato', ($taglio['tipo'] ?? null) === 'taglia');
    verifica('Taglio: elemento salvato', ($taglio['elemento'] ?? null) === 'bottone');
    verifica('Taglio: zona di partenza salvata', ($taglio['valore_prima'] ?? null) === 'Zona alta');
    verifica('Taglio: stato degli appunti salvato', ($taglio['valore_dopo'] ?? null) === stato_appunti());
    verifica('Taglio: ora presente', !empty($taglio['ora']));

    $idIncolla = salva_incolla($pdoTest, $idSessione, 'bottone', 'Zona bassa');
    $stmtIncolla = $pdoTest->prepare(
        'SELECT tipo, elemento, valore_prima, valore_dopo, dettaglio, ora
         FROM azioni WHERE id = :id'
    );
    $stmtIncolla->execute([':id' => $idIncolla]);
    $incolla = $stmtIncolla->fetch() ?: [];

    verifica('Incolla salvato e riletto', $incolla !== []);
    verifica('Incolla: tipo salvato', ($incolla['tipo'] ?? null) === 'incolla');
    verifica('Incolla: elemento salvato', ($incolla['elemento'] ?? null) === 'bottone');
    verifica('Incolla: appunti salvati come valore prima', ($incolla['valore_prima'] ?? null) === stato_appunti());
    verifica('Incolla: zona di destinazione salvata', ($incolla['valore_dopo'] ?? null) === 'Zona bassa');
    verifica('Incolla: dettaglio leggibile', str_contains((string) ($incolla['dettaglio'] ?? ''), 'Zona bassa'));
    verifica('Incolla: ora presente', !empty($incolla['ora']));

    $idCancella = salva_cancellazione($pdoTest, $idSessione, 'video', 'Zona bassa');
    $stmtCancella = $pdoTest->prepare(
        'SELECT tipo, elemento, valore_prima, valore_dopo, dettaglio, ora
         FROM azioni WHERE id = :id'
    );
    $stmtCancella->execute([':id' => $idCancella]);
    $cancella = $stmtCancella->fetch() ?: [];

    verifica('Cancellazione salvata e riletta', $cancella !== []);
    verifica('Cancellazione: tipo salvato', ($cancella['tipo'] ?? null) === 'cancella');
    verifica('Cancellazione: elemento salvato', ($cancella['elemento'] ?? null) === 'video');
    verifica('Cancellazione: zona di partenza salvata', ($cancella['valore_prima'] ?? null) === 'Zona bassa');
    verifica('Cancellazione: stato salvato come valore dopo', ($cancella['valore_dopo'] ?? null) === stato_cancellato());
    verifica('Cancellazione: ora presente', !empty($cancella['ora']));

    $copiaRifiutata = false;
    try {
        salva_copia($pdoTest, $idSessione, 'testo', 'Zona alta');
    } catch (InvalidArgumentException $e) {
        $copiaRifiutata = true;
    }
    verifica('Copia di un elemento non valido rifiutata dal salvataggio', $copiaRifiutata);

    $incollaRifiutato = false;
    try {
        salva_incolla($pdoTest, $idSessione, 'immagine', 'Zona inesistente');
    } catch (InvalidArgumentException $e) {
        $incollaRifiutato = true;
    }
    verifica('Incolla verso una zona non valida rifiutato dal salvataggio', $incollaRifiutato);

    $casiSegnali = [
        ['permanenza', 'Pulsante di prova', '2,7 secondi', 'Permanenza di 2,7 secondi su Pulsante di prova.'],
        ['ritorni', 'Zona alta', '3 visite', 'Ritorni ripetuti in Zona alta: 3 visite.'],
        ['caricamento_lento', 'Pagina', '2,2 secondi', 'La pagina ha impiegato 2,2 secondi a caricarsi.'],
        ['layout_instabile', 'Contenuto della pagina', '180 px', 'Spostamento del layout rilevato: 180 px.'],
    ];

    foreach ($casiSegnali as [$tipoSegnale, $elementoSegnale, $valoreSegnale, $dettaglioSegnale]) {
        $idSegnale = salva_segnale(
            $pdoTest,
            $idSessione,
            $tipoSegnale,
            $elementoSegnale,
            $valoreSegnale,
            $dettaglioSegnale
        );
        $stmtSegnale = $pdoTest->prepare(
            'SELECT sessione_id, tipo, elemento, valore, dettaglio, ora
             FROM segnali WHERE id = :id'
        );
        $stmtSegnale->execute([':id' => $idSegnale]);
        $segnale = $stmtSegnale->fetch() ?: [];

        verifica('Segnale ' . $tipoSegnale . ' salvato e riletto', $segnale !== []);
        verifica('Segnale ' . $tipoSegnale . ': sessione collegata', (int) ($segnale['sessione_id'] ?? 0) === $idSessione);
        verifica('Segnale ' . $tipoSegnale . ': tipo salvato', ($segnale['tipo'] ?? null) === $tipoSegnale);
        verifica('Segnale ' . $tipoSegnale . ': elemento o zona salvato', ($segnale['elemento'] ?? null) === $elementoSegnale);
        verifica('Segnale ' . $tipoSegnale . ': valore salvato', ($segnale['valore'] ?? null) === $valoreSegnale);
        verifica('Segnale ' . $tipoSegnale . ': dettaglio salvato', ($segnale['dettaglio'] ?? null) === $dettaglioSegnale);
        verifica('Segnale ' . $tipoSegnale . ': ora presente', !empty($segnale['ora']));
    }

    $segnaleTipoRifiutato = false;
    try {
        salva_segnale($pdoTest, $idSessione, 'click', 'Pulsante', '1 secondo');
    } catch (InvalidArgumentException $e) {
        $segnaleTipoRifiutato = true;
    }
    verifica('Segnale con tipo non previsto rifiutato dal salvataggio', $segnaleTipoRifiutato);

    $segnaleValoreRifiutato = false;
    try {
        salva_segnale($pdoTest, $idSessione, 'caricamento_lento', 'Pagina', '');
    } catch (InvalidArgumentException $e) {
        $segnaleValoreRifiutato = true;
    }
    verifica('Segnale senza valore rifiutato dal salvataggio', $segnaleValoreRifiutato);

    $segnaleElementoRifiutato = false;
    try {
        salva_segnale($pdoTest, $idSessione, 'permanenza', null, '2,7 secondi');
    } catch (InvalidArgumentException $e) {
        $segnaleElementoRifiutato = true;
    }
    verifica('Segnale di permanenza senza elemento rifiutato dal salvataggio', $segnaleElementoRifiutato);

    salva_azione(
        $pdoTest,
        $idSessione,
        'prova',
        "Elemento, \"speciale\"\nseconda riga",
        'prima, con virgola',
        'dopo "virgolette"',
        "dettaglio\nmultilinea"
    );

    $conteggioAzioni = (int) $pdoTest->query('SELECT COUNT(*) FROM azioni')->fetchColumn();
    $conteggioSegnali = (int) $pdoTest->query('SELECT COUNT(*) FROM segnali')->fetchColumn();
    $righeCsv = righe_csv_sessione($pdoTest, $idSessione);
    $intestazioniCsv = intestazioni_csv();
    $righeCsvLette = array_slice(leggi_csv(genera_csv($righeCsv)), 1);

    verifica(
        'Elenco azioni della sessione',
        count(elenca_azioni_sessione($pdoTest, $idSessione)) === $conteggioAzioni
    );
    verifica(
        'Elenco segnali della sessione',
        count(elenca_segnali_sessione($pdoTest, $idSessione)) === $conteggioSegnali
    );
    verifica(
        'CSV: azioni e segnali esportati nello stesso file',
        count($righeCsv) === $conteggioAzioni + $conteggioSegnali
    );
    verifica(
        'CSV: tipo_record distingue azioni e segnali',
        in_array('Azione', array_column($righeCsv, 'tipo_record'), true)
            && in_array('Segnale', array_column($righeCsv, 'tipo_record'), true)
    );

    $righeCsvAssociative = [];
    foreach ($righeCsvLette as $rigaLetta) {
        if (count($rigaLetta) === count($intestazioniCsv)) {
            $righeCsvAssociative[] = array_combine($intestazioniCsv, $rigaLetta);
        }
    }

    $rigaSpeciale = null;
    foreach ($righeCsvAssociative as $riga) {
        if (($riga['elemento'] ?? '') === "Elemento, \"speciale\"\nseconda riga") {
            $rigaSpeciale = $riga;
            break;
        }
    }
    verifica(
        'CSV: virgole, virgolette e a capo gestiti correttamente',
        $rigaSpeciale !== null
            && ($rigaSpeciale['valore_prima'] ?? null) === 'prima, con virgola'
            && ($rigaSpeciale['valore_dopo'] ?? null) === 'dopo "virgolette"'
            && ($rigaSpeciale['dettaglio'] ?? null) === "dettaglio\nmultilinea"
    );

    $rigaSpostamento = null;
    $rigaPermanenza = null;
    foreach ($righeCsvAssociative as $riga) {
        if (($riga['tipo_record'] ?? '') === 'Azione' && ($riga['azione'] ?? '') === 'sposta') {
            $rigaSpostamento = $riga;
        }
        if (($riga['tipo_record'] ?? '') === 'Segnale' && ($riga['azione'] ?? '') === 'permanenza') {
            $rigaPermanenza = $riga;
        }
    }

    verifica(
        'CSV: azione esportata con valore prima e dopo',
        $rigaSpostamento !== null
            && ($rigaSpostamento['valore_prima'] ?? null) === 'Zona alta'
            && ($rigaSpostamento['valore_dopo'] ?? null) === 'Zona bassa'
    );
    verifica(
        'CSV: segnale esportato con valore e elemento',
        $rigaPermanenza !== null
            && ($rigaPermanenza['elemento'] ?? null) === 'Pulsante di prova'
            && ($rigaPermanenza['valore_prima'] ?? null) === ''
            && ($rigaPermanenza['valore_dopo'] ?? null) === '2,7 secondi'
    );

    $righeComplete = true;
    foreach ($righeCsv as $riga) {
        if (($riga['pseudonimo'] ?? null) !== 'StudenteTest' || ($riga['url'] ?? null) !== $urlProva) {
            $righeComplete = false;
        }
    }
    verifica('CSV: pseudonimo e URL presenti in ogni riga', $righeComplete);

    $idSessioneVuota = crea_sessione($pdoTest, 'SessioneVuota', $urlProva);
    $righeVuote = righe_csv_sessione($pdoTest, $idSessioneVuota);
    verifica(
        'CSV: sessione senza dati produce solo intestazione',
        $righeVuote === [] && count(leggi_csv(genera_csv($righeVuote))) === 1
    );
} catch (Throwable $e) {
    verifica('Database di test disponibile', false);
    echo '  Dettaglio: ' . $e->getMessage() . "\n";
}

$rispostaApiSessione = esegui_api_cli(
    $radice,
    'api/sessione.php',
    ['pseudonimo' => '', 'url' => 'javascript:alert(1)']
);
$jsonSessione = json_decode($rispostaApiSessione['uscita'], true);
verifica('API sessione: risposta JSON', is_array($jsonSessione));
verifica(
    'API sessione: errore chiaro per input non valido',
    is_array($jsonSessione) && ($jsonSessione['ok'] ?? null) === false && !empty($jsonSessione['errore'])
);
verifica('API sessione: nessun avviso PHP', trim($rispostaApiSessione['errore']) === '');

$rispostaApiAzione = esegui_api_cli(
    $radice,
    'api/azione.php',
    ['sessione_id' => '0', 'tipo' => '', 'elemento' => '']
);
$jsonAzione = json_decode($rispostaApiAzione['uscita'], true);
verifica('API azione: risposta JSON', is_array($jsonAzione));
verifica(
    'API azione: errore chiaro per input non valido',
    is_array($jsonAzione) && ($jsonAzione['ok'] ?? null) === false && !empty($jsonAzione['errore'])
);
verifica('API azione: nessun avviso PHP', trim($rispostaApiAzione['errore']) === '');

$casiApiAzione = [
    [
        ['sessione_id' => '1', 'tipo' => 'font', 'elemento' => 'testo', 'valore_prima' => '11', 'valore_dopo' => '16'],
        'tra 12 e 24 px',
    ],
    [
        ['sessione_id' => '1', 'tipo' => 'bottone', 'elemento' => 'bottone', 'valore_prima' => '16', 'valore_dopo' => '25'],
        'tra 12 e 24 px',
    ],
    [
        ['sessione_id' => '1', 'tipo' => 'colore', 'elemento' => 'testo', 'valore_prima' => '#fff', 'valore_dopo' => '#ffffff'],
        '#RRGGBB',
    ],
];

foreach ($casiApiAzione as $indice => [$post, $fraseAttesa]) {
    $rispostaApiValore = esegui_api_cli($radice, 'api/azione.php', $post);
    $jsonValore = json_decode($rispostaApiValore['uscita'], true);
    verifica(
        'API azione: valore fuori intervallo rifiutato (caso ' . ($indice + 1) . ')',
        is_array($jsonValore)
            && ($jsonValore['ok'] ?? null) === false
            && str_contains((string) ($jsonValore['errore'] ?? ''), $fraseAttesa)
    );
    verifica(
        'API azione: nessun avviso PHP per valore non valido (caso ' . ($indice + 1) . ')',
        trim($rispostaApiValore['errore']) === ''
    );
}

$casiApiOperazioni = [
    [
        'tipo non previsto',
        ['sessione_id' => '1', 'tipo' => 'elimina', 'elemento' => 'immagine'],
        'non è previsto',
    ],
    [
        'copia di un elemento non valido',
        ['sessione_id' => '1', 'tipo' => 'copia', 'elemento' => 'testo', 'valore_prima' => 'Zona alta'],
        'elemento',
    ],
    [
        'copia da una zona non valida',
        ['sessione_id' => '1', 'tipo' => 'copia', 'elemento' => 'immagine', 'valore_prima' => 'Zona inesistente'],
        'zona',
    ],
    [
        'incolla senza appunti',
        ['sessione_id' => '1', 'tipo' => 'incolla', 'elemento' => 'immagine', 'valore_prima' => '', 'valore_dopo' => 'Zona alta'],
        'appunti',
    ],
    [
        'incolla verso una zona non valida',
        ['sessione_id' => '1', 'tipo' => 'incolla', 'elemento' => 'immagine', 'valore_prima' => 'Appunti', 'valore_dopo' => 'Zona inesistente'],
        'zona',
    ],
    [
        'cancellazione da una zona non valida',
        ['sessione_id' => '1', 'tipo' => 'cancella', 'elemento' => 'video', 'valore_prima' => 'Zona inesistente'],
        'zona',
    ],
];

foreach ($casiApiOperazioni as [$descrizione, $post, $fraseAttesa]) {
    $rispostaApiOperazione = esegui_api_cli($radice, 'api/azione.php', $post);
    $jsonOperazione = json_decode($rispostaApiOperazione['uscita'], true);
    verifica(
        'API operazioni: ' . $descrizione . ' rifiutato',
        is_array($jsonOperazione)
            && ($jsonOperazione['ok'] ?? null) === false
            && str_contains((string) ($jsonOperazione['errore'] ?? ''), $fraseAttesa)
    );
    verifica(
        'API operazioni: nessun avviso PHP per ' . $descrizione,
        trim($rispostaApiOperazione['errore']) === ''
    );
}

$casiApiSpostamento = [
    [
        'zona non valida',
        [
            'sessione_id' => '1',
            'tipo' => 'sposta',
            'elemento' => 'immagine',
            'valore_prima' => 'Zona alta',
            'valore_dopo' => 'Zona inesistente',
        ],
        'zona',
    ],
    [
        'elemento non valido',
        [
            'sessione_id' => '1',
            'tipo' => 'sposta',
            'elemento' => 'testo',
            'valore_prima' => 'Zona alta',
            'valore_dopo' => 'Zona bassa',
        ],
        'elemento',
    ],
    [
        'zona di arrivo uguale alla partenza',
        [
            'sessione_id' => '1',
            'tipo' => 'sposta',
            'elemento' => 'video',
            'valore_prima' => 'Zona alta',
            'valore_dopo' => 'Zona alta',
        ],
        'diversa',
    ],
];

foreach ($casiApiSpostamento as [$descrizione, $post, $fraseAttesa]) {
    $rispostaApiSpostamento = esegui_api_cli($radice, 'api/azione.php', $post);
    $jsonSpostamento = json_decode($rispostaApiSpostamento['uscita'], true);
    verifica(
        'API spostamento: ' . $descrizione . ' rifiutato',
        is_array($jsonSpostamento)
            && ($jsonSpostamento['ok'] ?? null) === false
            && str_contains((string) ($jsonSpostamento['errore'] ?? ''), $fraseAttesa)
    );
    verifica(
        'API spostamento: nessun avviso PHP per ' . $descrizione,
        trim($rispostaApiSpostamento['errore']) === ''
    );
}

$rispostaApiSegnale = esegui_api_cli(
    $radice,
    'api/segnale.php',
    ['sessione_id' => '0', 'tipo' => '', 'valore' => '']
);
$jsonSegnale = json_decode($rispostaApiSegnale['uscita'], true);
verifica('API segnale: risposta JSON', is_array($jsonSegnale));
verifica(
    'API segnale: errore chiaro per sessione non valida',
    is_array($jsonSegnale)
        && ($jsonSegnale['ok'] ?? null) === false
        && str_contains((string) ($jsonSegnale['errore'] ?? ''), 'sessione')
);
verifica('API segnale: nessun avviso PHP per sessione non valida', trim($rispostaApiSegnale['errore']) === '');

$casiApiSegnale = [
    [
        'tipo non previsto',
        ['sessione_id' => '1', 'tipo' => 'click', 'elemento' => 'Pulsante', 'valore' => '1 secondo'],
        'non è previsto',
    ],
    [
        'valore mancante',
        ['sessione_id' => '1', 'tipo' => 'caricamento_lento', 'elemento' => 'Pagina', 'valore' => ''],
        'valore',
    ],
    [
        'elemento mancante per la permanenza',
        ['sessione_id' => '1', 'tipo' => 'permanenza', 'elemento' => '', 'valore' => '2,7 secondi'],
        'elemento o una zona',
    ],
    [
        'elemento troppo lungo',
        ['sessione_id' => '1', 'tipo' => 'permanenza', 'elemento' => str_repeat('a', 256), 'valore' => '2,7 secondi'],
        '255',
    ],
];

foreach ($casiApiSegnale as [$descrizione, $post, $fraseAttesa]) {
    $rispostaApiSegnaleCaso = esegui_api_cli($radice, 'api/segnale.php', $post);
    $jsonSegnaleCaso = json_decode($rispostaApiSegnaleCaso['uscita'], true);
    verifica(
        'API segnale: ' . $descrizione . ' rifiutato',
        is_array($jsonSegnaleCaso)
            && ($jsonSegnaleCaso['ok'] ?? null) === false
            && str_contains((string) ($jsonSegnaleCaso['errore'] ?? ''), $fraseAttesa)
    );
    verifica(
        'API segnale: nessun avviso PHP per ' . $descrizione,
        trim($rispostaApiSegnaleCaso['errore']) === ''
    );
}

$rispostaApiEsportaPost = esegui_api_cli($radice, 'api/esporta.php', []);
$jsonEsportaPost = json_decode($rispostaApiEsportaPost['uscita'], true);
verifica(
    'API esporta: metodo non consentito rifiutato',
    is_array($jsonEsportaPost)
        && ($jsonEsportaPost['ok'] ?? null) === false
        && str_contains((string) ($jsonEsportaPost['errore'] ?? ''), 'GET')
);
verifica('API esporta: nessun avviso PHP per metodo non valido', trim($rispostaApiEsportaPost['errore']) === '');

$rispostaApiEsportaId = esegui_api_cli(
    $radice,
    'api/esporta.php',
    [],
    'GET',
    ['id' => '0']
);
$jsonEsportaId = json_decode($rispostaApiEsportaId['uscita'], true);
verifica(
    'API esporta: sessione non valida rifiutata',
    is_array($jsonEsportaId)
        && ($jsonEsportaId['ok'] ?? null) === false
        && str_contains((string) ($jsonEsportaId['errore'] ?? ''), 'sessione')
);
verifica('API esporta: nessun avviso PHP per sessione non valida', trim($rispostaApiEsportaId['errore']) === '');

echo "\n{$totale} verifiche, {$fallimenti} fallite.\n";
exit($fallimenti === 0 ? 0 : 1);
