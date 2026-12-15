<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/pagine.php';
require_once __DIR__ . '/inc/sessioni.php';
require_once __DIR__ . '/inc/validazione.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$sessione = null;
$errore = '';
$urlIframe = '';
$urlOriginale = '';
$versioni = [];
$versioneAttiva = null;
$avvisoVersione = '';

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
            $urlOriginale = url_per_iframe((string) $sessione['url']);
            $versioni = array_map(
                static fn (array $versione): array => descrivi_versione_pagina($id, $versione),
                elenca_versioni_pagina($id)
            );
            [$versioneAttiva, $avvisoVersione] = scegli_versione_attiva($versioni, $_GET['versione'] ?? null);
            $urlIframe = $versioneAttiva === null ? $urlOriginale : h($versioneAttiva['url']);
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

// Versione da aprire: quella richiesta, altrimenti l'ultima salvata, altrimenti l'originale.
function scegli_versione_attiva(array $versioni, mixed $richiesta): array
{
    $ultima = $versioni === [] ? null : $versioni[count($versioni) - 1];

    if ($richiesta === 'originale') {
        return [null, ''];
    }
    if ($richiesta === null || $richiesta === '') {
        return [$ultima, ''];
    }

    $numero = filter_var($richiesta, FILTER_VALIDATE_INT);
    foreach ($versioni as $versione) {
        if ($numero !== false && $versione['numero'] === $numero) {
            return [$versione, ''];
        }
    }

    return [$ultima, 'La versione richiesta non esiste: ho aperto ' . ($ultima === null ? 'la pagina originale.' : 'l\'ultima versione salvata.')];
}
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title>Analizzatore di usabilità — editor</title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/stile.css">
</head>
<body class="pagina-editor">
    <?php if ($errore !== ''): ?>
        <header class="intestazione">
            <div class="contenitore intestazione-editor">
                <div>
                    <h1>Editor visuale</h1>
                    <p>Modifica la pagina senza scrivere codice.</p>
                </div>
                <a class="pulsante pulsante-secondario" href="index.php">Nuova sessione</a>
            </div>
        </header>
    <?php endif; ?>

    <main class="contenitore">
        <?php if ($errore !== ''): ?>
            <section class="pannello" role="alert">
                <h2>Non riesco ad aprire la sessione</h2>
                <p><?= h($errore) ?></p>
                <a class="pulsante" href="index.php">Torna alla home</a>
            </section>
        <?php else: ?>
            <div class="spazio-lavoro">
            <header class="barra-salvataggio" id="barra-salvataggio" aria-labelledby="titolo-salvataggio">
                <h1 class="titolo-barra">Editor visuale</h1>
                <h2 id="titolo-salvataggio" class="visually-hidden">Salva e riapri le versioni</h2>
                <div class="testo-salvataggio">
                    <p class="barra-sessione" aria-label="Dati della sessione">
                        <span><strong>Pseudonimo:</strong> <?= h((string) $sessione['pseudonimo']) ?></span>
                        <span class="url-sessione" title="<?= h((string) $sessione['url']) ?>"><strong>Pagina:</strong> <?= h((string) $sessione['url']) ?></span>
                    </p>
                    <p id="versione-pagina" class="nota">
                        Stai modificando:
                        <strong id="nome-versione-attiva"><?= $versioneAttiva === null ? 'la pagina originale' : h($versioneAttiva['descrizione']) ?></strong>.
                    </p>
                    <p id="stato-pagina" class="stato-salvataggio" role="status" aria-live="polite"><?= h($avvisoVersione) ?></p>
                </div>
                <div class="versioni-pagina">
                    <h3 id="titolo-versioni">Riapri nell'editor:</h3>
                    <ul id="elenco-versioni" class="elenco-versioni" aria-labelledby="titolo-versioni">
                        <li>
                            <button
                                type="button"
                                class="pulsante-versione"
                                data-versione="0"
                                data-url="<?= $urlOriginale ?>"
                                data-descrizione="la pagina originale"
                                aria-pressed="<?= $versioneAttiva === null ? 'true' : 'false' ?>"
                            >Originale</button>
                        </li>
                        <?php foreach ($versioni as $versione): ?>
                            <li>
                                <button
                                    type="button"
                                    class="pulsante-versione"
                                    data-versione="<?= (int) $versione['numero'] ?>"
                                    data-url="<?= h($versione['url']) ?>"
                                    data-descrizione="<?= h($versione['descrizione']) ?>"
                                    aria-pressed="<?= $versioneAttiva !== null && $versioneAttiva['numero'] === $versione['numero'] ? 'true' : 'false' ?>"
                                ><?= h($versione['etichetta']) ?> <span class="data-versione"><?= h($versione['data_breve']) ?></span></button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p id="nessuna-versione" class="nota" <?= $versioni !== [] ? 'hidden' : '' ?>>
                        Nessuna versione salvata: premi «Salva nuova versione» per conservare le modifiche.
                    </p>
                </div>
                <div class="azioni-salvataggio">
                    <button type="button" id="salva-pagina" class="pulsante">Salva nuova versione</button>
                    <a
                        id="apri-pagina-salvata"
                        class="pulsante pulsante-secondario pulsante-piccolo"
                        href="<?= $versioneAttiva !== null ? h($versioneAttiva['url']) : '#' ?>"
                        target="_blank"
                        rel="noopener"
                        <?= $versioneAttiva === null ? 'hidden' : '' ?>
                        aria-label="Apri la versione in una nuova scheda"
                        title="Apri la versione in una nuova scheda"
                    >Apri versione ↗</a>
                    <a
                        class="pulsante pulsante-secondario pulsante-piccolo"
                        href="<?= $urlOriginale ?>"
                        target="_blank"
                        rel="noopener"
                        aria-label="Apri l'originale in una nuova scheda"
                        title="Apri l'originale in una nuova scheda"
                    >Apri originale ↗</a>
                    <a class="pulsante pulsante-secondario pulsante-piccolo" href="index.php">Nuova sessione</a>
                </div>
            </header>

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
                        Poi trascinalo per spostarlo, usa la maniglia arancione per
                        ridimensionarlo oppure i pulsanti del pannello.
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

                            <p id="nota-elemento" class="aiuto" hidden>
                                Questo elemento non ha testo o colori da modificare,
                                ma puoi spostarlo e ridimensionarlo.
                            </p>

                            <div id="strumenti-modifica" class="strumenti-modifica" hidden>
                                <h3>Modifica</h3>

                                <div class="gruppo-controllo" id="gruppo-testo">
                                    <label for="controllo-testo">Testo</label>
                                    <textarea id="controllo-testo" class="campo-testo" rows="2" maxlength="500"></textarea>
                                    <p class="aiuto">Massimo 500 caratteri.</p>
                                </div>

                                <p id="nota-testo" class="aiuto" hidden>
                                    Per cambiare il testo, seleziona un elemento di testo semplice.
                                </p>

                                <div class="gruppo-controllo" id="gruppo-font">
                                    <label for="controllo-font">Carattere</label>
                                    <select id="controllo-font" class="campo-select">
                                        <option value="">Predefinito</option>
                                        <option value="Arial">Arial</option>
                                        <option value="Verdana">Verdana</option>
                                        <option value="Georgia">Georgia</option>
                                        <option value="Courier New">Courier New</option>
                                        <option value="Times New Roman">Times New Roman</option>
                                    </select>
                                </div>

                                <div class="gruppo-controllo" id="gruppo-dimensione">
                                    <label for="controllo-dimensione">Dimensione testo</label>
                                    <div class="riga-range">
                                        <input type="range" id="controllo-dimensione" min="12" max="48" step="1" value="16">
                                        <output id="valore-dimensione" for="controllo-dimensione">16 px</output>
                                    </div>
                                </div>

                                <div class="gruppo-controllo" id="gruppo-colori">
                                    <span class="etichetta-gruppo">Colori</span>
                                    <div class="riga-colori">
                                        <label class="campo-colore">
                                            <span>Testo</span>
                                            <input type="color" id="controllo-colore-testo" value="#000000">
                                        </label>
                                        <label class="campo-colore">
                                            <span>Sfondo</span>
                                            <input type="color" id="controllo-colore-sfondo" value="#ffffff">
                                        </label>
                                    </div>
                                </div>

                                <div class="gruppo-controllo" id="gruppo-dimensione-bottone" hidden>
                                    <label for="controllo-dimensione-bottone">Dimensione bottone</label>
                                    <div class="riga-range">
                                        <input type="range" id="controllo-dimensione-bottone" min="44" max="96" step="2" value="44">
                                        <output id="valore-dimensione-bottone" for="controllo-dimensione-bottone">44 px</output>
                                    </div>
                                    <p class="aiuto">Minimo 44 px per il tocco.</p>
                                </div>

                                <div class="gruppo-controllo" id="gruppo-geometria">
                                    <span class="etichetta-gruppo">Posizione e dimensione</span>
                                    <p class="aiuto">
                                        Trascina l'elemento per spostarlo. Trascina la maniglia
                                        arancione per ridimensionarlo.
                                    </p>

                                    <div class="griglia-spostamento" role="group" aria-label="Sposta l'elemento selezionato">
                                        <span aria-hidden="true"></span>
                                        <button type="button" class="pulsante pulsante-secondario pulsante-freccia" id="sposta-su" aria-label="Sposta su di 10 pixel">↑</button>
                                        <span aria-hidden="true"></span>
                                        <button type="button" class="pulsante pulsante-secondario pulsante-freccia" id="sposta-sinistra" aria-label="Sposta a sinistra di 10 pixel">←</button>
                                        <span class="centro-griglia" aria-hidden="true">10 px</span>
                                        <button type="button" class="pulsante pulsante-secondario pulsante-freccia" id="sposta-destra" aria-label="Sposta a destra di 10 pixel">→</button>
                                        <span aria-hidden="true"></span>
                                        <button type="button" class="pulsante pulsante-secondario pulsante-freccia" id="sposta-giu" aria-label="Sposta giù di 10 pixel">↓</button>
                                        <span aria-hidden="true"></span>
                                    </div>

                                    <p id="posizione-elemento" class="valore-geometria">Posizione: 0, 0 px</p>

                                    <div class="gruppo-controllo">
                                        <label for="controllo-larghezza">Larghezza</label>
                                        <div class="riga-range">
                                            <input type="range" id="controllo-larghezza" min="44" max="1000" step="1" value="100">
                                            <output id="valore-larghezza" for="controllo-larghezza">100 px</output>
                                        </div>
                                    </div>

                                    <div class="gruppo-controllo">
                                        <label for="controllo-altezza">Altezza</label>
                                        <div class="riga-range">
                                            <input type="range" id="controllo-altezza" min="44" max="1000" step="1" value="100">
                                            <output id="valore-altezza" for="controllo-altezza">100 px</output>
                                        </div>
                                    </div>

                                    <p id="dimensioni-elemento" class="valore-geometria">Dimensione: 100 × 100 px</p>

                                    <button type="button" id="ripristina-geometria" class="pulsante pulsante-secondario pulsante-piccolo">
                                        Ripristina posizione e dimensione
                                    </button>
                                    <p class="aiuto">Minimo 44 px. I pulsanti funzionano anche con la tastiera.</p>
                                </div>
                            </div>

                            <div id="avvisi-accessibilita" class="avvisi-accessibilita" role="status" aria-live="polite" hidden>
                                <p id="avviso-contrasto" hidden></p>
                                <p id="avviso-target" hidden></p>
                            </div>

                            <p id="stato-salvataggio" class="stato-salvataggio" role="status" aria-live="polite"></p>

                            <button type="button" id="deseleziona" class="pulsante pulsante-secondario pulsante-piccolo">
                                Deseleziona
                            </button>
                        </div>
                    </div>

                    <p class="nota">Sessione <strong>#<?= (int) $sessione['id'] ?></strong></p>
                </aside>
            </section>
            </div>

            <section class="cruscotto" id="cruscotto" data-sessione="<?= (int) $sessione['id'] ?>" aria-labelledby="titolo-cruscotto" aria-busy="true">
                <div class="intestazione-cruscotto">
                    <div>
                        <h2 id="titolo-cruscotto">Cruscotto di usabilità</h2>
                        <p class="nota">
                            I punteggi vanno da 0 a 100: più alti sono, meglio è.
                            Il cruscotto si aggiorna dopo ogni modifica salvata.
                        </p>
                    </div>
                    <button type="button" id="aggiorna-cruscotto" class="pulsante pulsante-secondario pulsante-piccolo">
                        Aggiorna
                    </button>
                </div>

                <p id="stato-cruscotto" class="stato-cruscotto" role="status" aria-live="polite">
                    Caricamento del cruscotto...
                </p>

                <p id="cruscotto-vuoto" class="avviso avviso-informativo" hidden>
                    Nessuna azione registrata per ora. Seleziona e modifica un elemento
                    della pagina per vedere i primi dati.
                </p>

                <div id="metriche-riepilogo" class="griglia-metriche" aria-live="polite"></div>

                <div id="grafici-cruscotto" class="griglia-grafici" hidden>
                    <figure class="riquadro-grafico">
                        <figcaption>Punteggio dei sei parametri</figcaption>
                        <div class="contenitore-grafico">
                            <canvas id="grafico-parametri" role="img" aria-label="Punteggio dei sei parametri di usabilità"></canvas>
                        </div>
                    </figure>

                    <figure class="riquadro-grafico">
                        <figcaption>Esito delle azioni</figcaption>
                        <div class="contenitore-grafico">
                            <canvas id="grafico-esiti" role="img" aria-label="Distribuzione degli esiti delle azioni"></canvas>
                        </div>
                    </figure>

                    <figure class="riquadro-grafico">
                        <figcaption>Tipi di azione registrati</figcaption>
                        <div class="contenitore-grafico contenitore-grafico-alto">
                            <canvas id="grafico-azioni" role="img" aria-label="Numero di azioni per tipo"></canvas>
                        </div>
                    </figure>
                </div>

                <p class="nota">
                    Il caricamento lento della pagina non viene misurato automaticamente;
                    il questionario SUS resta esterno all'app.
                </p>

                <div class="esporta-dati" aria-labelledby="titolo-export">
                    <h3 id="titolo-export">Scarica i dati della sessione</h3>
                    <p class="nota">
                        I file contengono solo gli eventi di questa sessione e nessun dato personale.
                    </p>
                    <div class="griglia-export">
                        <a class="pulsante pulsante-secondario pulsante-piccolo" href="api/export.php?id=<?= (int) $sessione['id'] ?>&formato=csv_excel">
                            CSV per Excel (;)
                        </a>
                        <a class="pulsante pulsante-secondario pulsante-piccolo" href="api/export.php?id=<?= (int) $sessione['id'] ?>&formato=csv_python">
                            CSV per Python (,)
                        </a>
                        <a class="pulsante pulsante-secondario pulsante-piccolo" href="api/export.php?id=<?= (int) $sessione['id'] ?>&formato=json">
                            JSON completo
                        </a>
                        <a class="pulsante pulsante-secondario pulsante-piccolo" href="api/export.php?id=<?= (int) $sessione['id'] ?>&formato=colab">
                            Notebook Colab (.ipynb)
                        </a>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <script src="vendor/chart.umd.min.js"></script>
    <script src="vendor/interact.min.js"></script>
    <script type="module" src="js/app.js"></script>
    <script type="module" src="js/editor.js"></script>
    <script type="module" src="js/cruscotto.js"></script>
</body>
</html>
