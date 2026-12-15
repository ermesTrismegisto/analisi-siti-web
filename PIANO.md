# PIANO.md — V2 "Analizzatore di usabilità web per la scuola"

Piano di sviluppo della versione 2. Sostituisce il MVP v1 (passi 0-7 completati nel codice) con un editor visuale ispirato a Google Sites, metriche di usabilità realistiche ed export per analisi. Si lavora su un solo passo per volta.

## Riepilogo

| Passo | Obiettivo | Stato |
|---|---|---|
| 0 | Base v2: struttura, librerie locali, schema DB, avvio sessione con pseudonimo/URL locale | fatto |
| 1 | API JSON per sessioni ed eventi; salvataggio metriche base | fatto |
| 2 | Editor visuale: anteprima pagina locale e selezione blocchi | fatto |
| 3 | Modifiche visuali: testo, font, colori, dimensione bottoni | fatto |
| 4 | Drag and drop e ridimensionamento con alternativa accessibile | fatto |
| 5 | Misurazione 6 parametri e cruscotto con grafici | fatto |
| 6 | Export CSV/JSON e script Python `.py` per Colab | fatto |
| 7 | Demo Ego Lite con sessione `AgenteAI` e verifica finale | fatto |
| 8 | Pulsante "Salva pagina": conservare le modifiche e mostrare la pagina salvata | fatto |
| 9 | Notebook `.ipynb` per Colab al posto dello script `.py`: azioni, segnali di frustrazione e confronto tra sessioni | fatto |
| 10 | Versioni della pagina: ogni salvataggio crea una nuova versione; pulsanti sempre visibili per riaprire nell'editor l'originale o una versione | fatto |
| 11 | Anteprima dell'editor quasi a piena pagina, con il pannello dei comandi accanto a destra | fatto |

## Nota di perimetro

- Solo pagine locali su XAMPP (`http://localhost/...`, `http://127.0.0.1/...`).
- Nessuna registrazione/password/account: solo pseudonimo di sessione (anche `AgenteAI`).
- Nessun servizio esterno, nessun CDN, nessun dato personale reale.
- Eye-tracking, biometria e questionari automatici non sono implementati; il SUS resta esterno.
- Test automatici: `php tests/run.php`, senza dipendenze esterne.

## Parametri misurabili (v2)

| Parametro | Come si misura |
|---|---|
| Efficacia | compito completato/parziale/non completato |
| Efficienza | tempo, clic/tocchi, passaggi |
| Errori | azioni non valide, tentativi falliti, correzioni |
| Apprendibilità/autonomia | tempo al primo successo, tentativi, richieste aiuto |
| Frustrazione/comportamento | permanenza eccessiva, ritorni ripetuti, caricamento lento, layout instabile |
| Accessibilità/leggibilità CCI | font, contrasto, target >= 44 px, alternativa tastiera/tocco, etichette |

---

## Passo 0 — Base v2

**Obiettivo:** preparare la nuova struttura con librerie locali, DB e avvio sessione.

**File coinvolti:** `index.php`, `editor.php`, `inc/config.php`, `inc/db.php`, `inc/validazione.php`, `inc/sessioni.php`, `inc/eventi.php`, `sql/schema.sql`, `css/stile.css`, `js/app.js`, `vendor/*`, `tests/run.php`.

**Test automatico:**
- Esistono file/cartelle v2 richieste.
- `valida_pseudonimo` accetta pseudonimi fittizi (incluso `AgenteAI`) e rifiuta email/dati personali.
- `valida_url_locale` accetta solo localhost/127.0.0.1/[::1].
- Lo schema crea tabelle `sessioni` ed `eventi`.

**User test (Ego Lite):** aprire home, inserire `CoppiaA` e URL locale di prova, avviare sessione; ripetere con `AgenteAI`.
**User test (studenti):** capire dove inserire nome fittizio e URL.
**Mobile 360 px:** form leggibile, pulsanti raggiungibili.
**Commit:** `passo 0: base v2 con sessione locale`

**Verifica eseguita:**
- `php tests/run.php`: 97 verifiche, 0 fallite.
- Browser headless a 360 px: home ed editor senza scorrimento orizzontale (`scrollWidth` 360), campi e pulsanti alti 45 px, editor disposto su una colonna.
- Avvio sessione reale via HTTP con `CoppiaA` e `AgenteAI`; URL esterno rifiutato con messaggio in italiano.
- Test manuale in aula e demo Ego Lite con cursore visibile ancora da fare.

**Stato:** fatto

## Passo 1 — API JSON ed eventi

**Obiettivo:** salvare sessioni ed eventi tramite API JSON.

**File coinvolti:** `api/sessione.php`, `api/evento.php`, `inc/api.php`, `inc/sessioni.php`, `inc/eventi.php`, `js/api.js`, `tests/run.php`.

**Test automatico:**
- POST sessione valida crea sessione e risponde JSON.
- POST evento valida salva tipo, target, valore, tempo, esito.
- Input non valido restituisce errore JSON chiaro (4xx), senza PHP warning.

**User test (Ego Lite):** creare sessione e generare un evento; vedere conferma.
**User test (studenti):** messaggio comprensibile in caso di URL errato.
**Mobile 360 px:** messaggi visibili senza scroll orizzontale.
**Commit:** `passo 1: api json per sessioni ed eventi`

**Verifica eseguita:**
- `php tests/run.php`: 143 verifiche, 0 fallite, inclusi test HTTP reali su server PHP temporaneo.
- `POST /api/sessione.php`: 201 con sessione salvata; URL esterno e pseudonimo con email rifiutati con 422.
- `POST /api/evento.php`: 201 con tipo, target, valore, esito e ora salvati; sessione inesistente 404, input non valido 422.
- Metodi diversi da POST: 405 con header `Allow: POST`; JSON non valido: 422 senza warning PHP.
- `js/api.js` verificato in browser headless: crea sessione e salva un evento con `fetch()`.
- I messaggi di errore visibili nell'interfaccia e la verifica mobile saranno integrati nell'editor del passo 2.

**Stato:** fatto

## Passo 2 — Editor visuale

**Obiettivo:** mostrare la pagina locale nell'editor e selezionare blocchi.

**File coinvolti:** `editor.php`, `js/editor.js`, `css/stile.css`, `pagine-prova/*`, `tests/run.php`.

**Test automatico:**
- Editor mostra anteprima pagina locale.
- URL esterno rifiutato.
- Selezione blocco produce stato attivo visibile.

**User test (Ego Lite):** caricare pagina di prova, selezionare titolo/immagine/bottone.
**User test (studenti):** capire quale elemento è selezionato.
**Mobile 360 px:** anteprima e pannello comandi utilizzabili.
**Commit:** `passo 2: editor visuale con anteprima locale`

**Verifica eseguita:**
- `php tests/run.php`: 162 verifiche, 0 fallite, inclusi test HTTP reali su server PHP temporaneo.
- Editor locale: anteprima, pannello di selezione e modulo `js/editor.js` presenti; nessun warning PHP.
- Sessione con URL esterno: messaggio "non è una pagina locale", nessuna anteprima; sessione inesistente: 404.
- Browser headless Edge, sessione `AgenteAI`: selezione di titolo, immagine e bottone con evidenziazione e pannello aggiornato; deselezione con pulsante ed Esc; hover visibile.
- Browser headless Edge, 360 px: selezione funzionante, pannello sotto l'anteprima, nessuno scroll orizzontale, pulsante di deselezione alto 44 px.
- Pagina con host diverso (`localhost` vs `127.0.0.1`): avviso di origine visibile e dettaglio selezione nascosto.

**Stato:** fatto

## Passo 3 — Modifiche visuali

**Obiettivo:** modificare testo, font, colori e dimensioni con controlli semplici.

**File coinvolti:** `js/editor.js`, `editor.php`, `css/stile.css`, `inc/eventi.php`, `tests/run.php`.

**Test automatico:**
- Cambio font/colore/dimensione applica stile e salva evento.
- Valori fuori range rifiutati.
- Contrasto/target troppo piccolo generano avviso.

**User test (Ego Lite):** aumentare font, cambiare colore sfondo/testo, ingrandire bottone.
**User test (studenti):** completare una modifica senza aiuto.
**Mobile 360 px:** slider e pulsanti usabili con tocco.
**Commit:** `passo 3: modifiche visuali accessibili`

**Verifica:** `php tests/run.php` con 204 verifiche superate (validazione JSON lato PHP, range 12–48 px per il testo e 44–96 px per i bottoni, valori fuori range e colori errati rifiutati). Browser headless Edge con sessione `VerificaPasso3`: testo, font Georgia, dimensione 36 px, colori testo/sfondo e bottone a 96 px applicati; avviso di contrasto e avviso target sotto 44 px visibili; testo vuoto rifiutato; 10 eventi salvati, inclusi 2 con esito `parziale` per il contrasto e 1 `errore` per il valore non valido. Mobile 360 px: nessuno scroll orizzontale, pannello sotto l'anteprima, slider alto 44 px, campi colore 44×44 px e pulsante di deselezione alto 44 px.

**Stato:** fatto

## Passo 4 — Drag/drop e ridimensionamento

**Obiettivo:** spostare e ridimensionare elementi con interact.js e alternativa accessibile.

**File coinvolti:** `js/dragdrop.js`, `js/editor.js`, `css/stile.css`, `tests/run.php`.

**Test automatico:**
- Spostamento salva posizione/area.
- Resize salva dimensione.
- Esiste alternativa senza drag (pulsanti/tastiera).

**User test (Ego Lite):** trascinare immagine, ridimensionare bottone, usare alternativa tastiera.
**User test (studenti):** spostare un elemento e annullare errore.
**Mobile 360 px:** drag funziona con dito, target >= 44 px.
**Commit:** `passo 4: drag drop e resize accessibili`

**Verifica eseguita:**
- `php tests/run.php`: 222 verifiche, 0 fallite.
- Browser headless Edge, sessione `AgenteAI`: immagine trascinata a `70,35 px`; bottone ridimensionato con maniglia a `215×69 px`; slider larghezza portato a `240 px`; spostamento con tastiera a `top: -10 px`; ripristino di posizione e dimensione con esito `annullato`.
- La maniglia dedicata misura 44×44 px e accetta il trascinamento da tutto il suo interno. Il ridimensionamento via slider salva un evento `resize` con dimensioni precedenti e nuove.
- Interact.js viene caricato dentro l'iframe dell'anteprima: il caricamento nella pagina padre non faceva partire gli eventi di trascinamento sugli elementi dell'anteprima.
- Il ripristino rimette anche `display`, oltre a posizione e dimensioni, evitando residui dello stile applicato per il resize.
- Eventi verificati nel DB: `drag` per immagine e spostamento con pulsanti, `resize` da maniglia e da slider, `drag` con esito `annullato` per il ripristino.
- Mobile 360 px: nessuno scroll orizzontale, pannello sotto l'anteprima, frecce 44×44 px, slider alti 44 px, ripristino alto 58 px, maniglia 44×44 px; trascinamento dell'immagine a `55,30 px` con evento salvato.

**Stato:** fatto

## Passo 5 — Metriche e cruscotto

**Obiettivo:** calcolare i 6 parametri e mostrarli in grafici.

**File coinvolti:** `inc/metriche.php`, `api/metriche.php`, `js/cruscotto.js`, `editor.php`, `tests/run.php`.

**Test automatico:**
- Calcolo efficacia/efficienza/errori/apprendibilità/frustrazione/accessibilità.
- API metriche restituisce JSON coerente.
- Dati cruscotto gestiscono sessione vuota.

**User test (Ego Lite):** eseguire compito, vedere aggiornamento grafici.
**User test (studenti):** capire quale grafico indica un problema.
**Mobile 360 px:** grafici leggibili.
**Commit:** `passo 5: metriche e cruscotto`

**Verifica eseguita:**
- `php tests/run.php`: 271 verifiche, 0 fallite (calcolo metriche su eventi sintetici, sessione vuota con tutti i parametri a `nessun_dato`, API GET con JSON coerente/404/405/422, dashboard presente nell'editor).
- Browser headless Edge su server PHP locale, sessione `VerificaMetriche`: dashboard iniziale con 6 schede a `0/100`, messaggio "Nessun evento registrato" e grafici nascosti; dopo 5 modifiche reali (testo, dimensione testo, colore a basso contrasto, trascinamento immagine, dimensione bottone) il cruscotto si è aggiornato a 5 eventi, con efficacia `90/100` (Parziale), accessibilità sotto 100 per il contrasto, grafici visibili e somma esiti coerente.
- API `GET /api/metriche.php?id=...`: risposta `200` con sessione, 6 parametri e dati per i 3 grafici.
- Mobile 360 px: nessuno scroll orizzontale, schede su una colonna, grafici entro la larghezza e leggibili.
- Correzione durante la verifica: per sessione vuota l'apprendibilità restituiva `nessun_successo`; portata a `nessun_dato` per coerenza con gli altri parametri.

**Stato:** fatto

## Passo 6 — Export

**Obiettivo:** generare CSV, JSON e script Python `.py` per sessione.

**File coinvolti:** `api/export.php`, `inc/export.php`, `report/.gitkeep`, `tests/run.php`.

**Test automatico:**
- CSV Excel usa `;` e UTF-8 BOM; CSV Python usa `,`.
- JSON contiene sessione, eventi e metriche.
- `.py` Colab è generato, legge il CSV/JSON e crea grafici pandas/matplotlib.
- Sessione vuota esporta struttura valida.

**User test (Ego Lite):** scaricare i 4 file e aprire lo script in Colab.
**User test (studenti):** trovare la riga della propria azione nel CSV.
**Mobile 360 px:** pulsanti export raggiungibili.
**Commit:** `passo 6: export csv json e python colab`

**Verifica eseguita:**
- `php tests/run.php`: 318 verifiche, 0 fallite (CSV Excel con `;` e BOM UTF-8, CSV Python con `,`, JSON con sessione/eventi/metriche, script Python con pandas/matplotlib/json/csv, sessione vuota valida, API export 200/404/405/422).
- Download reale dei 4 file da `api/export.php` (sessione di prova con 2 eventi): CSV Excel/Python leggibili con riga azione trovabile (`modifica_testo`, `drag`), JSON completo, script `.py` compilato (`py_compile`) ed eseguito localmente su JSON esportato (lettura dati + grafici matplotlib generati).
- Mobile 360 px (Edge headless): 4 pulsanti export visibili e raggiungibili (44 px di altezza, larghezza piena), nessuno scroll orizzontale.

**Stato:** fatto

## Passo 7 — Demo Ego Lite `AgenteAI`

**Obiettivo:** dimostrare l'uso dell'editor da parte dell'agente AI e confrontare i dati.

**File coinvolti:** `pagine-prova/*`, `docs/demo-ego-lite.md` (o sezione in PIANO), `tests/run.php`.

**Test automatico:**
- Sessione con pseudonimo `AgenteAI` viene accettata e distinta nei report.
- Export include eventi generati da `AgenteAI`.

**User test (Ego Lite, cursore visibile):** l'agente apre la pagina locale, aumenta contrasto, ingrandisce font/bottone, sposta un blocco con drag and drop e corregge un elemento poco usabile; i parametri vengono registrati.
**User test (studenti):** osservare la demo e confrontare con una sessione manuale.
**Mobile 360 px:** verifica layout e target touch.
**Commit:** `passo 7: demo ego lite agente ai`

**Verifica eseguita:**
- `php tests/run.php`: 323 verifiche, 0 fallite (pseudonimo `AgenteAI` accettato, export con sessione `AgenteAI` distinta da altre sessioni, presenza di pagina demo e documento della demo).
- Pagina demo `pagine-prova/demo-agente.html` con problemi voluti (testo a basso contrasto, carattere piccolo, bottone 51×20 px) e procedura in `docs/demo-ego-lite.md`.
- Demo automatizzata con Edge headless (stessi passaggi della demo Ego Lite, senza cursore visibile) sulla sessione `AgenteAI` (id 18): 7 eventi registrati — contrasto del testo corretto, sfondo chiaro, carattere a 20 px, testo riscritto, contrasto del bottone corretto, bottone portato a 56 px, immagine trascinata con drag and drop. Il cruscotto passa da vuoto a 7 eventi; i parametri risultano: efficacia `93`, efficienza `100`, errori `100`, apprendibilità `97`, frustrazione `80`, accessibilità `86`.
- Accessibilità: gli avvisi live di contrasto e target spariscono dopo le correzioni; la metrica registra `0` avvisi di contrasto, `1` avviso di target (storico del passaggio in cui il bottone era ancora piccolo) e `0` testi sotto 16 px.
- Export della sessione `AgenteAI`: CSV Excel/Python, JSON e script Colab includono lo pseudonimo `AgenteAI` e i 7 eventi (`modifica_colore`, `modifica_dimensione`, `modifica_testo`, `drag`).
- Confronto con sessione manuale `CoppiaA` (3 eventi, carattere 14 px e colore a basso contrasto): efficacia `83`, accessibilità `33`; l'agente ottiene efficacia `93` e accessibilità `86`. Le due sessioni restano distinte nei report e negli export. La sessione manuale di confronto è stata eliminata dopo la verifica; resta la sessione demo `AgenteAI`.
- Mobile 360 px: nessuno scroll orizzontale, cruscotto con 6 schede e grafici, target touch almeno 44 px e 4 pulsanti export raggiungibili.

**Stato:** fatto

## Passo 8 — Salvataggio della pagina modificata

**Obiettivo:** con il pulsante "Salva pagina" conservare i cambiamenti fatti nell'editor e mostrare subito la pagina salvata.

**Scelta:** la pagina originale del docente non viene mai sovrascritta. Ogni sessione ha la sua copia `pagine-salvate/sessione-<id>.html`, servita da `pagina-salvata.php?id=<id>`; un nuovo salvataggio sostituisce la copia della stessa sessione.

**File coinvolti:** `inc/pagine.php`, `api/salva-pagina.php`, `pagina-salvata.php`, `pagine-salvate/` (`.gitignore`, `.gitkeep`, `.htaccess`), `js/salva-pagina.js`, `js/api.js`, `js/editor.js`, `editor.php`, `css/stile.css`, `inc/eventi.php`, `tests/run.php`.

**Test automatico:**
- La pagina salvata conserva testi e stili modificati (anche gli accenti) e non contiene tracce dell'editor (stile di selezione, maniglia, interact.js, classi `editor-v2-`).
- Pulizia di sicurezza lato server: via script inline, script/iframe esterni, `object`/`embed`, attributi `on*`, `srcdoc`, link `javascript:` e `meta refresh`; restano CSS e script locali.
- Una sola `<base>` verso la pagina originale, così CSS e immagini relativi continuano a funzionare.
- API `POST /api/salva-pagina.php`: 201 con file e URL della copia, evento `salva_pagina` registrato; 422 senza HTML, con testo non HTML, oltre 2 MB o con sessione su URL esterno; 404 sessione inesistente; 405 con GET.
- `pagina-salvata.php`: 200 HTML UTF-8 con le modifiche; 404 se la sessione non ha copia; 422 con id non valido o manipolato.
- Editor: senza copia mostra l'originale; con copia carica la versione salvata e mostra il link "Apri la pagina salvata".
- L'evento `salva_pagina` non cambia efficacia ed errori (non è una modifica).

**User test (Ego Lite):** modificare titolo e colori, spostare un elemento, premere "Salva pagina", aprire la pagina salvata in una nuova scheda; ricaricare l'editor e verificare che riparta dalla versione salvata.
**User test (studenti):** capire se le modifiche sono salvate (messaggio "Ci sono modifiche non ancora salvate" e avviso se si esce senza salvare).
**Mobile 360 px:** barra di salvataggio sopra l'anteprima, pulsanti a tutta larghezza alti almeno 44 px.
**Commit:** `passo 8: salvataggio della pagina modificata`

**Verifica eseguita:**
- `php tests/run.php`: 398 verifiche, 0 fallite.
- Browser headless Edge su server PHP locale e database di test, sessione `VerificaSalva` su `pagine-prova/base.html`: titolo portato a 36 px, colore testo cambiato e titolo spostato di 20 px con le frecce; compare "Ci sono modifiche non ancora salvate". Dopo "Salva pagina": messaggio "Pagina salvata alle ...", anteprima ricaricata dalla copia salvata con le modifiche e con il CSS originale, link "Apri la pagina salvata" visibile.
- Ricaricando l'editor l'anteprima parte dalla copia salvata (titolo ancora a 36 px), gli elementi restano selezionabili e non compare l'avviso di origine.
- Il file salvato non contiene tracce dell'editor; il cruscotto registra 5 eventi (4 modifiche + 1 `salva_pagina`).
- Mobile 360 px: nessuno scroll orizzontale, barra di salvataggio prima dell'anteprima, "Salva pagina" 308×45 px, "Apri la pagina salvata" 308×44 px.
- Limite noto: nella copia salvata i link interni `#ancora` puntano alla pagina originale, per effetto della `<base>` che serve a caricare CSS e immagini.
- Test manuale in aula ancora da fare.

**User test Ego Lite (cursore visibile) e correzioni:**
- Sessione `AgenteAI` su `base.html`: modifica del titolo (testo, 35 px, colore, spostamento), immagine trascinata nella "Zona bassa", "Salva pagina", apertura della copia in nuova scheda, ricarica dell'editor. Salvataggio, copia pulita, originale intatto e mobile 360 px risultano corretti.
- Problemi trovati e corretti:
  1. Il trascinamento salvava solo uno scostamento in pixel: aperta a tutta larghezza, la pagina salvata mostrava l'immagine tra le due zone. Ora, se l'elemento è rilasciato in un altro contenitore (o in un altro punto dello stesso), viene spostato davvero lì e lo scostamento torna a 0; l'evento `drag` registra `contenitore_precedente` e `contenitore`, il messaggio dice "Elemento spostato in: ...". "Ripristina posizione e dimensione" lo riporta nel contenitore originale. I piccoli spostamenti nello stesso punto restano spostamenti liberi.
  2. Un elemento spostato a destra usciva dalla pagina e la maniglia veniva tagliata: ora lo spostamento si ferma ai bordi della pagina (messaggio "L'elemento è già al bordo della pagina") e la maniglia resta sempre visibile.
  3. Ogni passo dei cursori (frecce/rotellina) registrava un evento: ora dimensione testo, dimensione bottone, larghezza e altezza registrano un solo evento a fine regolazione (800 ms, o prima di un'altra azione, cambio di selezione, salvataggio o uscita).
  4. Il selettore "Sfondo" mostrava nero per gli elementi senza sfondo proprio: ora mostra il colore di sfondo effettivo.
- Corretti anche: selezione persa se fatta mentre interact.js si stava caricando; attributi `style=""` vuoti nella pagina salvata.
- Verifica dopo le correzioni (`php tests/run.php`: 405 verifiche, 0 fallite; Ego Lite, sessione `AgenteAI`): un solo evento per 6 passi del cursore, titolo fermato a 16 px dal bordo senza scorrimento orizzontale, immagine spostata nel DOM della "Zona bassa" e ripristinata, pagina salvata corretta a 1024 px senza tracce dell'editor né `style=""`.
- Limite noto: con le frecce del pannello lo spostamento resta in pixel (non cambia contenitore); per spostare tra zone si usa il trascinamento.

**Stato:** fatto

## Passo 9 — Notebook Colab `.ipynb`

**Obiettivo:** sostituire lo script `.py` con un notebook `.ipynb` da caricare direttamente in Google Colab, con azioni, comportamenti e segnali di frustrazione, e confronto tra più sessioni.

**Scelte (decise con il docente, 14/12/2026):** il notebook sostituisce il `.py` (formato `colab`, il vecchio `python` non è più accettato); le "emozioni" sono rese solo come segnali di comportamento ricavati dagli eventi, dichiarando che non sono emozioni misurate; il notebook carica uno o più JSON per il confronto.

**File coinvolti:** `inc/notebook.php`, `inc/export.php`, `editor.php`, `tests/run.php`, `AGENTS.md`, `DECISIONI.md`, `docs/demo-ego-lite.md`.

**Test automatico:**
- Il notebook è JSON `nbformat` 4.5 valido, kernel Python 3, celle con id unici, celle di codice senza output.
- Legge il JSON (o, in mancanza, il CSV Python) della sessione; in Colab apre `files.upload()`; carica tutti i `sessione-*.json` per il confronto, una copia per sessione.
- Contiene grafici di azioni, segnali, linea del tempo e parametri; soglie uguali al cruscotto (`4` ritorni, `600` s, `8` spostamenti, `3` annullamenti) più pausa lunga `60` s.
- Dichiara che l'app non misura emozioni; pseudonimo inserito in modo sicuro nel codice Python.
- API: `formato=colab` restituisce `application/x-ipynb+json` con nome `-colab.ipynb`; `formato=python` restituisce 422.

**User test (Ego Lite):** scaricare il notebook dall'editor, aprirlo in Colab, eseguire tutto e caricare i JSON di due sessioni.
**User test (studenti):** leggere la linea del tempo e riconoscere dove la coppia ha avuto difficoltà.
**Mobile 360 px:** i 4 pulsanti export restano raggiungibili.
**Commit:** `passo 9: notebook colab con segnali di comportamento`

**Verifica eseguita:**
- `php tests/run.php`: 415 verifiche, 0 fallite.
- Notebook generato dalle sessioni `AgenteAI` #25 e #23 ed eseguito cella per cella in locale (pandas 2.3, matplotlib 3.10): 2 sessioni caricate, tabelle e 6 grafici (azioni per tipo, esiti, segnali, linea del tempo, livello di frustrazione, parametri), `riepilogo-sessioni.csv` scritto.
- Casi limite eseguiti: solo CSV (azioni e segnali, punteggi non disponibili con messaggio), sessione senza eventi (nessun grafico vuoto, livello di frustrazione non mostrato come "alto").
- Ego Lite: download dal pulsante "Notebook Colab (.ipynb)" dell'editor → `sessione-agenteai-25-colab.ipynb`, eseguito senza errori con il JSON della sessione. Mobile 360 px: nessuno scroll orizzontale, 4 pulsanti export 317×44 px.
- Da fare: apertura reale in Google Colab (*File → Carica notebook*) con account della scuola; test con gli studenti.

**Stato:** fatto

## Passo 10 — Versioni della pagina modificata

**Obiettivo:** salvare ogni volta una nuova versione completa della pagina modificata e poterla riaprire nell'editor, così come l'originale, con pulsanti sempre visibili.

**Scelte (decise con il docente, 14/12/2026):** si riapre nell'editor (non da una pagina separata); la versione salvata resta nell'app e usa CSS e immagini della pagina originale tramite `<base>`; ogni salvataggio crea una nuova versione e le precedenti restano. Sostituisce la scelta del passo 8 "una copia per sessione".

**File coinvolti:** `inc/pagine.php`, `api/salva-pagina.php`, `pagina-salvata.php`, `editor.php`, `js/versioni-pagina.js`, `js/editor.js`, `css/stile.css`, `inc/eventi.php`, `inc/notebook.php`, `tests/run.php`, `DECISIONI.md`.

**Funzionamento:**
- "Salva nuova versione" crea `pagine-salvate/sessione-<id>-v<N>.html` (massimo 30 versioni per sessione); la copia unica del passo 8 (`sessione-<id>.html`) diventa automaticamente la Versione 1.
- Nella barra "Salva e riapri le versioni" i pulsanti "Originale", "Versione 1", "Versione 2"... riaprono la versione nell'anteprima per continuare a modificarla; la versione aperta è evidenziata (✓, `aria-pressed`). Se ci sono modifiche non salvate l'editor chiede conferma prima di cambiare.
- `editor.php?id=<id>&versione=<N|originale>` riapre la versione scelta anche dopo una ricarica; senza parametro si apre l'ultima versione salvata (o l'originale se non ce ne sono).
- `pagina-salvata.php?id=<id>&versione=<N>` mostra una versione (senza numero: l'ultima); restano i link "Apri la versione / l'originale in una nuova scheda".
- Nuovo evento `apri_versione` (`{"versione": N}` oppure `"originale"`); `salva_pagina` registra anche il numero di versione.

**Test automatico:**
- Nomi file sicuri per versione, id e numero non validi rifiutati; la versione 1 resta invariata dopo il secondo salvataggio; elenco in ordine; limite di 30 versioni; migrazione della copia del passo 8.
- API: primo salvataggio → versione 1, secondo → versione 2, con dati della versione per l'editor.
- `pagina-salvata.php`: versione 1 invariata, ultima versione senza numero, 404 per versione inesistente, 422 per versione manipolata.
- Editor: pulsante "Originale" attivo senza versioni; con versioni pulsanti Originale/Versione 1/Versione 2 e anteprima dell'ultima; `versione=1`, `versione=originale` e versione inesistente (apre l'ultima con avviso).
- JS e CSS: conferma prima di perdere modifiche, evento `apri_versione`, pulsanti da 44 px.

**User test (Ego Lite):** salvare una nuova versione, riaprire l'originale e una versione precedente, cambiare versione con modifiche non salvate, ricaricare l'editor.
**User test (studenti):** capire quale versione stanno modificando e tornare a una versione precedente.
**Mobile 360 px:** pulsanti delle versioni a tutta larghezza, alti almeno 44 px.
**Commit:** `passo 10: versioni della pagina riaperte nell'editor`

**Verifica eseguita:**
- `php tests/run.php`: 439 verifiche, 0 fallite.
- Ego Lite su server PHP locale, sessione `AgenteAI` #25: la vecchia copia del passo 8 compare come "Versione 1"; dopo una modifica al titolo "Salva nuova versione" crea la Versione 2, la apre (✓) e la aggiunge ai pulsanti. "Originale" riapre la pagina originale senza domande; con una modifica non salvata, "Versione 1" chiede conferma: con *Annulla* la modifica resta, con *OK* si apre la Versione 1. Ricaricando l'editor resta aperta la Versione 1 (`?versione=1`). Eventi registrati: `salva_pagina` con `versione: 2`, `apri_versione` con `originale` e `1`.
- Mobile 360 px: nessuno scroll orizzontale, "Salva nuova versione" 309×45 px, pulsanti delle versioni 309×44 px.
- Da fare: test con gli studenti.

**Stato:** fatto

## Passo 11 — Anteprima grande nell'editor

**Obiettivo:** vedere più grande la pagina da modificare, quasi a piena pagina, mantenendo accanto il pannello dei comandi.

**Scelta (decisa con il docente, 14/12/2026):** il pannello dei comandi resta a destra, largo 320 px.

**File coinvolti:** `css/stile.css`, `tests/run.php`.

**Funzionamento:**
- Nell'editor il contenitore arriva fino a 2000 px (prima 1100 px): l'anteprima prende tutta la larghezza rimasta.
- Anteprima alta quanto la finestra (`100vh - 2rem`, minimo 480 px); il pannello dei comandi ha la stessa altezza, resta fisso accanto (`sticky`) e scorre al suo interno.
- Sotto gli 800 px il pannello va sotto l'anteprima (alta il 75% dello schermo, minimo 360 px) senza altezza fissa.

**Test automatico:** CSS con contenitore largo, altezza dell'editor, pannello `sticky` con scorrimento interno e colonna comandi da 320 px.

**Verifica eseguita:**
- `php tests/run.php`: 440 verifiche, 0 fallite.
- Ego Lite, sessione #25: anteprima 1215×868 px a 1600×900 (prima circa 764×480), 895×688 a 1280×720, 639×670 a 1024×702; pannello sempre a destra da 320 px, nessuno scroll orizzontale. Con il titolo selezionato il pannello (1488 px di contenuto) scorre al suo interno accanto all'anteprima; selezione e pulsanti di spostamento funzionano.
- Mobile 360 px: anteprima 326×555 px, pannello sotto, nessuno scroll orizzontale.

**Stato:** fatto

## Passo 12 — Editor a piena pagina come Google Sites

**Obiettivo:** vedere subito, appena si apre l'editor, la pagina da modificare grande quasi quanto lo schermo, come in Google Sites.

**File coinvolti:** `editor.php`, `css/stile.css`, `tests/run.php`.

**Funzionamento:**
- L'intestazione grande, la barra della sessione e la barra di salvataggio diventano una sola barra compatta in alto: titolo "Editor visuale", pseudonimo e pagina, "Stai modificando…", pulsanti delle versioni su una riga (scorrono in orizzontale se sono tante), "Salva nuova versione", "Apri versione ↗", "Apri originale ↗", "Nuova sessione". I due link hanno `aria-label` con il testo completo ("… in una nuova scheda").
- Barra e area di lavoro stanno in `.spazio-lavoro`, alto quanto la finestra (`100dvh`, minimo 480 px); l'anteprima prende tutto lo spazio rimasto, il pannello dei comandi resta a destra (320 px) e scorre al suo interno. Margini esterni di 0,5 rem.
- Il cruscotto resta sotto l'area di lavoro.
- Sotto gli 800 px: barra a più righe, anteprima alta il 75% dello schermo, pannello sotto; sotto i 420 px "Salva nuova versione" a tutta larghezza e gli altri pulsanti due per riga (tutti alti almeno 44 px).
- Se la sessione non è valida resta l'intestazione normale con il messaggio di errore.

**Test automatico:** CSS dello spazio di lavoro a piena finestra (flex in colonna, `100dvh`, riga della griglia `minmax(0, 1fr)`, pannello con scorrimento interno, versioni su una riga); markup con barra e area di lavoro dentro `.spazio-lavoro`, un solo titolo `h1` per caso, link con `aria-label`, cruscotto dopo l'editor.

**Verifica eseguita:**
- `php tests/run.php`: 441 verifiche, 0 fallite.
- Ego Lite su Apache di XAMPP (copia in htdocs), sessione #25: anteprima visibile subito da 1006×629 px a 1366×768 (prima iniziava a circa 350 px dall'alto), 1559×992 a 1920×1080, 919×581 a 1280×720; barra alta 62 px a 1920 e 113 px a 1366; nessuno scroll orizzontale. Selezionando il titolo il pannello (1488 px di contenuto) scorre al suo interno accanto all'anteprima.
- Mobile 360 px: barra 349 px, anteprima 342×555 px, pulsanti alti almeno 44 px, nessuno scroll orizzontale.
- Nota: il server interno di PHP (`php -S`) su questo computer troncava `bootstrap.min.css`; la verifica è stata fatta con Apache.

**Stato:** fatto
