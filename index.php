<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/sessioni.php';
require_once __DIR__ . '/inc/validazione.php';

$pseudonimo = '';
$url = '';
$errori = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $pseudonimo = trim((string) ($_POST['pseudonimo'] ?? ''));
    $url = trim((string) ($_POST['url'] ?? ''));

    if (!valida_pseudonimo($pseudonimo)) {
        $errori[] = 'Il nome fittizio è obbligatorio, non può superare 50 caratteri e non può contenere email o dati personali.';
    }

    if (!valida_url_locale($url)) {
        $errori[] = 'Usa un indirizzo locale: http://localhost/... oppure http://127.0.0.1/....';
    }

    if ($errori === []) {
        try {
            $pdo = connessione_db();
            $idSessione = crea_sessione($pdo, $pseudonimo, $url);
            header('Location: editor.php?id=' . $idSessione);
            exit;
        } catch (PDOException $e) {
            error_log('Errore creazione sessione v2: ' . $e->getMessage());
            $errori[] = 'Non è stato possibile salvare la sessione. Controlla che MySQL sia avviato.';
        }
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
    <link rel="icon" href="data:,">
    <title>Analizzatore di usabilità — avvio sessione</title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/stile.css">
</head>
<body class="pagina-avvio">
    <header class="intestazione">
        <div class="contenitore">
            <h1>Analizzatore di usabilità</h1>
            <p>Editor visuale per studiare l'usabilità di una pagina web locale.</p>
        </div>
    </header>

    <main class="contenitore">
        <section class="pannello" aria-labelledby="titolo-avvio">
            <h2 id="titolo-avvio">Inizia una sessione</h2>
            <p class="testo-introduttivo">
                Inserisci uno pseudonimo e l'indirizzo di una pagina locale servita da XAMPP.
                Non servono registrazione, email o password.
            </p>

            <?php if ($errori !== []): ?>
                <div class="avviso avviso-errore" role="alert">
                    <ul>
                        <?php foreach ($errori as $errore): ?>
                            <li><?= h($errore) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="index.php" class="modulo">
                <div class="campo">
                    <label for="pseudonimo">Pseudonimo</label>
                    <input
                        type="text"
                        id="pseudonimo"
                        name="pseudonimo"
                        value="<?= h($pseudonimo) ?>"
                        maxlength="50"
                        autocomplete="off"
                        required
                    >
                    <small>Esempi: CoppiaA, Studente01, AgenteAI.</small>
                </div>

                <div class="campo">
                    <label for="url">URL della pagina locale</label>
                    <input
                        type="url"
                        id="url"
                        name="url"
                        value="<?= h($url) ?>"
                        placeholder="http://localhost/analisi-siti-web/pagine-prova/base.html"
                        required
                    >
                    <small>Solo indirizzi localhost o 127.0.0.1.</small>
                </div>

                <button type="submit" class="pulsante">Avvia sessione</button>
            </form>
        </section>
    </main>

    <script type="module" src="js/app.js"></script>
</body>
</html>
