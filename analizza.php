<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/azioni.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/validazione.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$sessione = null;
$errore = '';
$erroreUrl = '';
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
        } else {
            $urlSalvata = (string) $sessione['url'];
            if (e_url_locale($urlSalvata)) {
                $urlIframe = url_per_iframe($urlSalvata);
            } else {
                $erroreUrl = 'L\'URL salvato non è una pagina locale. Usa un indirizzo http://localhost/... oppure http://127.0.0.1/....';
            }
        }
    } catch (PDOException $e) {
        error_log('Errore lettura sessione: ' . $e->getMessage());
        $errore = 'Non è stato possibile leggere la sessione. Controlla che MySQL sia avviato.';
    }
}

function h(string $valore): string
{
    return htmlspecialchars($valore, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Analizzatore di usabilità — Area di lavoro</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="css/stile.css">
    <script src="js/app.js" defer></script>
</head>
<body>
    <header class="intestazione">
        <a class="collegamento-indietro" href="index.php">Torna alla home</a>
        <h1>Area di lavoro</h1>
        <p>Qui potrai osservare e modificare la pagina scelta.</p>
    </header>

    <main class="contenuto">
        <?php if ($errore !== ''): ?>
            <div class="errore" role="alert">
                <p><?= h($errore) ?></p>
                <p><a href="index.php">Torna alla home</a></p>
            </div>
        <?php endif; ?>

        <?php if ($sessione !== null): ?>
            <div class="conferma" role="status">
                <p><strong>Sessione salvata.</strong></p>
                <dl class="dati-sessione">
                    <dt>Nome fittizio</dt>
                    <dd><?= h((string) $sessione['pseudonimo']) ?></dd>
                    <dt>URL</dt>
                    <dd class="url-sessione"><?= h((string) $sessione['url']) ?></dd>
                    <dt>Data</dt>
                    <dd><?= h((string) $sessione['creato_il']) ?></dd>
                </dl>
            </div>

            <?php if ($erroreUrl !== ''): ?>
                <div class="errore" role="alert">
                    <p><?= h($erroreUrl) ?></p>
                    <p><a href="index.php">Torna alla home</a></p>
                </div>
            <?php else: ?>
                <section class="area-lavoro" aria-label="Pagina da analizzare">
                    <p class="stato-anteprima" role="status">Caricamento della pagina…</p>
                    <iframe
                        id="pagina-analizzata"
                        class="anteprima-pagina"
                        title="Pagina da analizzare"
                        src="<?= $urlIframe ?>"
                    ></iframe>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
