<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/azioni.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/segnali.php';
require_once __DIR__ . '/inc/validazione.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$sessione = null;
$errore = '';
$erroreUrl = '';
$urlIframe = '';
$soglieSegnali = soglie_segnali();
$etichetteSegnali = etichette_segnali();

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
    <script src="js/editor.js" defer></script>
    <script src="js/segnali.js" defer></script>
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

            <section class="esportazione" aria-labelledby="titolo-esportazione">
                <h2 id="titolo-esportazione">Esporta il report</h2>
                <p class="aiuto">
                    Scarica tutte le azioni e tutti i segnali di questa sessione in un file CSV,
                    apribile con Excel o Fogli Google.
                </p>
                <a class="pulsante" href="api/esporta.php?id=<?= (int) $id ?>" download>Scarica CSV</a>
                <p class="aiuto">Il download inizia subito. Il file contiene una riga per ogni azione o segnale.</p>
            </section>

            <?php if ($erroreUrl !== ''): ?>
                <div class="errore" role="alert">
                    <p><?= h($erroreUrl) ?></p>
                    <p><a href="index.php">Torna alla home</a></p>
                </div>
            <?php else: ?>
                <section class="editor" data-sessione-id="<?= (int) $id ?>" aria-labelledby="titolo-editor">
                    <h2 id="titolo-editor">Modifica la pagina</h2>
                    <p class="aiuto">La pagina cambia subito. Ogni modifica viene salvata nel report.</p>
                    <p class="aiuto">Per spostare un oggetto: trascinalo in una zona, oppure selezionalo e premi "Metti qui".</p>
                    <p class="aiuto">Per copiare, tagliare o cancellare: seleziona un oggetto nella pagina. Per incollare: copia o taglia, scegli la zona di destinazione e premi "Incolla".</p>
                    <div class="comandi-oggetto" role="group" aria-label="Copia, taglia, incolla e cancella l'oggetto selezionato">
                        <button type="button" id="comando-copia" class="comando-oggetto" data-comando="copia">Copia</button>
                        <button type="button" id="comando-taglia" class="comando-oggetto" data-comando="taglia">Taglia</button>
                        <button type="button" id="comando-incolla" class="comando-oggetto" data-comando="incolla">Incolla</button>
                        <button type="button" id="comando-cancella" class="comando-oggetto comando-pericoloso" data-comando="cancella">Cancella</button>
                    </div>
                    <div class="campo-zona">
                        <label for="zona-incolla">Zona di destinazione per Incolla</label>
                        <select id="zona-incolla" name="zona_incolla">
                            <option value="">Scegli una zona</option>
                            <?php foreach (zone_spostamento() as $zona): ?>
                                <option value="<?= h($zona) ?>"><?= h($zona) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="stato-comandi" role="status" aria-live="polite">
                        <p class="comandi-selezione">Nessun oggetto selezionato.</p>
                        <p class="comandi-attivo">Comando attivo: nessuno.</p>
                        <p class="comandi-appunti">Appunti vuoti.</p>
                        <p class="comandi-risultato">Seleziona un oggetto nella pagina per iniziare.</p>
                    </div>
                    <div class="controlli-griglia">
                        <div class="controllo">
                            <label for="controllo-font">Grandezza del testo</label>
                            <div class="riga-controllo">
                                <input type="range" id="controllo-font" name="font" min="12" max="24" step="1" value="16">
                                <output id="controllo-font-valore" for="controllo-font">16 px</output>
                            </div>
                        </div>
                        <div class="controllo">
                            <label for="controllo-bottone">Grandezza dei bottoni</label>
                            <div class="riga-controllo">
                                <input type="range" id="controllo-bottone" name="bottone" min="12" max="24" step="1" value="16">
                                <output id="controllo-bottone-valore" for="controllo-bottone">16 px</output>
                            </div>
                        </div>
                        <div class="controllo">
                            <label for="colore-testo">Colore del testo</label>
                            <input type="color" id="colore-testo" name="colore_testo" value="#1f2933">
                        </div>
                        <div class="controllo">
                            <label for="colore-sfondo">Colore dello sfondo</label>
                            <input type="color" id="colore-sfondo" name="colore_sfondo" value="#ffffff">
                        </div>
                        <div class="controllo">
                            <label for="colore-elemento">Colore degli elementi</label>
                            <input type="color" id="colore-elemento" name="colore_elemento" value="#1d4ed8">
                        </div>
                    </div>
                    <p class="stato-editor" role="status">Pronto per le modifiche.</p>
                </section>

                <section class="area-lavoro" aria-label="Pagina da analizzare">
                    <p class="stato-anteprima" role="status">Caricamento della pagina…</p>
                    <iframe
                        id="pagina-analizzata"
                        class="anteprima-pagina"
                        title="Pagina da analizzare"
                        src="<?= $urlIframe ?>"
                    ></iframe>
                </section>

                <section
                    class="segnali"
                    data-sessione-id="<?= (int) $id ?>"
                    data-soglia-permanenza="<?= (int) $soglieSegnali['permanenza_ms'] ?>"
                    data-visite-ritorno="<?= (int) $soglieSegnali['visite_ritorno'] ?>"
                    data-soglia-caricamento="<?= (int) $soglieSegnali['caricamento_ms'] ?>"
                    data-soglia-layout="<?= (int) $soglieSegnali['layout_px'] ?>"
                    data-etichette='<?= h((string) json_encode($etichetteSegnali, JSON_UNESCAPED_UNICODE)) ?>'
                    aria-labelledby="titolo-segnali"
                >
                    <h2 id="titolo-segnali">Segnali di frustrazione</h2>
                    <p class="aiuto">Il pannello si aggiorna mentre usi la pagina. Mostra attese sui comandi, ritorni nelle zone, caricamenti lenti e spostamenti del layout.</p>
                    <ul class="elenco-segnali" role="log" aria-live="polite" aria-relevant="additions">
                        <li class="segnale-vuoto">Nessun segnale rilevato per ora.</li>
                    </ul>
                    <p class="stato-segnali" role="status">In ascolto della pagina…</p>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
