<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/validazione.php';
require_once __DIR__ . '/inc/azioni.php';
require_once __DIR__ . '/inc/db.php';

$pseudonimo = '';
$url = '';
$errori = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $pseudonimo = trim((string) ($_POST['pseudonimo'] ?? ''));
    $url = trim((string) ($_POST['url'] ?? ''));

    if (!valida_pseudonimo($pseudonimo)) {
        $errori[] = 'Il nome fittizio è obbligatorio, non può superare 50 caratteri e non può contenere email o dati personali.';
    }

    if (!valida_url($url)) {
        $errori[] = 'L\'URL deve iniziare con http:// o https://.';
    }

    if ($errori === []) {
        try {
            $pdo = connessione_db();
            $idSessione = crea_sessione($pdo, $pseudonimo, $url);
            header('Location: analizza.php?id=' . $idSessione);
            exit;
        } catch (PDOException $e) {
            error_log('Errore creazione sessione: ' . $e->getMessage());
            $errori[] = 'Non è stato possibile salvare la sessione. Controlla che MySQL sia avviato e riprova.';
        }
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
    <title>Analizzatore di usabilità</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="css/stile.css">
    <script src="js/app.js" defer></script>
</head>
<body>
    <header class="intestazione">
        <h1>Analizzatore di usabilità</h1>
        <p>Valuta l'usabilità di una pagina web e migliorala senza scrivere codice.</p>
    </header>

    <main class="contenuto">
        <section class="pannello">
            <h2>Nuova sessione</h2>
            <p class="testo-introduttivo">
                Inserisci un nome fittizio e l'URL di una pagina di prova servita da XAMPP.
            </p>

            <?php if ($errori !== []): ?>
                <div class="errore" role="alert">
                    <p>Controlla i dati inseriti:</p>
                    <ul>
                        <?php foreach ($errori as $errore): ?>
                            <li><?= h($errore) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form class="modulo" method="post" action="index.php">
                <div class="campo">
                    <label for="pseudonimo">Nome fittizio</label>
                    <input
                        type="text"
                        id="pseudonimo"
                        name="pseudonimo"
                        maxlength="50"
                        required
                        autocomplete="off"
                        aria-describedby="aiuto-pseudonimo"
                        value="<?= h($pseudonimo) ?>"
                    >
                    <p class="aiuto" id="aiuto-pseudonimo">
                        Non usare nome, cognome o email. Per esempio: Studente01.
                    </p>
                </div>

                <div class="campo">
                    <label for="url">URL della pagina di prova</label>
                    <input
                        type="url"
                        id="url"
                        name="url"
                        required
                        autocomplete="off"
                        inputmode="url"
                        placeholder="http://localhost/analisi-siti-web/pagine-prova/base.html"
                        aria-describedby="aiuto-url"
                        value="<?= h($url) ?>"
                    >
                    <p class="aiuto" id="aiuto-url">
                        Solo pagine locali. Puoi usare
                        <a href="pagine-prova/base.html" target="_blank" rel="noopener">la pagina di prova</a>.
                    </p>
                </div>

                <button class="pulsante" type="submit">Avvia l'analisi</button>
            </form>
        </section>
    </main>
</body>
</html>
