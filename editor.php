<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/sessioni.php';
require_once __DIR__ . '/inc/validazione.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$sessione = null;
$errore = '';
$urlIframe = '';

if ($id === false || $id === null || $id <= 0) {
    $errore = 'Nessuna sessione selezionata. Torna alla home per iniziare.';
} else {
    try {
        $pdo = connessione_db();
        $sessione = trova_sessione($pdo, $id);

        if ($sessione === null) {
            http_response_code(404);
            $errore = 'Sessione non trovata.';
        } elseif (!valida_url_locale((string) $sessione['url'])) {
            $errore = 'L\'URL salvato non è una pagina locale. Torna alla home e usa localhost o 127.0.0.1.';
        } else {
            $urlIframe = url_per_iframe((string) $sessione['url']);
        }
    } catch (PDOException $e) {
        error_log('Errore lettura sessione v2: ' . $e->getMessage());
        $errore = 'Non è stato possibile leggere la sessione. Controlla che MySQL sia avviato.';
    }
}

function h(string $valore): string
{
    return htmlspecialchars($valore, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Analizzatore di usabilità — editor</title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/stile.css">
</head>
<body class="pagina-editor">
    <header class="intestazione">
        <div class="contenitore intestazione-editor">
            <div>
                <h1>Editor visuale</h1>
                <p>Modifica la pagina senza scrivere codice.</p>
            </div>
            <a class="pulsante pulsante-secondario" href="index.php">Nuova sessione</a>
        </div>
    </header>

    <main class="contenitore">
        <?php if ($errore !== ''): ?>
            <section class="pannello" role="alert">
                <h2>Non riesco ad aprire la sessione</h2>
                <p><?= h($errore) ?></p>
                <a class="pulsante" href="index.php">Torna alla home</a>
            </section>
        <?php else: ?>
            <section class="barra-sessione" aria-label="Dati della sessione">
                <span><strong>Pseudonimo:</strong> <?= h((string) $sessione['pseudonimo']) ?></span>
                <span class="url-sessione"><strong>Pagina:</strong> <?= h((string) $sessione['url']) ?></span>
            </section>

            <section class="area-editor" id="editor" data-sessione="<?= (int) $sessione['id'] ?>">
                <div class="anteprima-editor">
                    <iframe
                        id="anteprima-pagina"
                        title="Pagina da analizzare e selezionare"
                        src="<?= $urlIframe ?>"
                        aria-describedby="istruzioni-selezione"
                        loading="lazy"
                    ></iframe>
                </div>

                <aside class="pannello-comandi" aria-labelledby="titolo-comandi">
                    <h2 id="titolo-comandi">Selezione</h2>
                    <p id="istruzioni-selezione" class="nota">
                        Clicca o tocca un elemento dell'anteprima per selezionarlo.
                        I comandi per modificarlo arriveranno nel passo 3.
                    </p>

                    <div id="avviso-origine" class="avviso avviso-errore" role="alert" hidden>
                        Non riesco a leggere la pagina dentro l'anteprima. Apri l'app
                        con lo stesso indirizzo della pagina: <strong>localhost</strong>
                        oppure <strong>127.0.0.1</strong>.
                    </div>

                    <div id="stato-selezione" aria-live="polite">
                        <div id="selezione-vuota" class="selezione-vuota">
                            <p>Nessun elemento selezionato.</p>
                        </div>

                        <div id="selezione-dettaglio" class="selezione-dettaglio" hidden>
                            <p class="etichetta-tipo" id="selezione-tipo">Elemento</p>
                            <p class="testo-selezionato" id="selezione-testo"></p>
                            <button type="button" id="deseleziona" class="pulsante pulsante-secondario pulsante-piccolo">
                                Deseleziona
                            </button>
                        </div>
                    </div>

                    <p class="nota">Sessione <strong>#<?= (int) $sessione['id'] ?></strong></p>
                </aside>
            </section>
        <?php endif; ?>
    </main>

    <script type="module" src="js/app.js"></script>
    <script type="module" src="js/editor.js"></script>
</body>
</html>
