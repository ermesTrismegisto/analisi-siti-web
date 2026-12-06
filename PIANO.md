# PIANO.md — MVP "Valutazione di Usabilità dei siti web tramite un analizzatore"

Piano di sviluppo a piccoli passi. Ogni passo lascia l'app avviabile e utilizzabile; si lavora su un passo per volta e si passa al successivo solo quando test automatici e user test sono stati completati.

## Riepilogo

| Passo | Obiettivo | Stato |
|---|---|---|
| 0 | Scheletro del progetto, database da script SQL, avvio su XAMPP e primo test che passa | fatto (codice e test automatici; user test da svolgere) |
| 1 | Salvare pseudonimo, URL e azioni nel database | fatto (codice e test automatici; user test da svolgere) |
| 2 | Mostrare la pagina da analizzare dentro l'analizzatore, anche su smartphone | fatto (codice e test automatici; user test da svolgere) |
| 3 | Modificare font con barra, grandezza bottoni e colori in tempo reale | fatto (codice e test automatici; user test da svolgere) |
| 4 | Spostare oggetti, immagini, bottoni e video con drag & drop e alternativa accessibile | fatto (codice e test automatici; user test da svolgere) |
| 5 | Copiare, tagliare, incollare e cancellare oggetti, immagini e video | fatto (codice e test automatici; user test da svolgere) |
| 6 | Rilevare e salvare i segnali di frustrazione | fatto (codice e test automatici; user test da svolgere) |
| 7 | Esportare azioni e segnali in CSV con intestazioni italiane | fatto (codice e test automatici; user test da svolgere) |

## Nota di perimetro

- Le pagine da analizzare sono pagine di prova servite da XAMPP (`http://localhost/...`), scelte dal docente. Il browser non permette di modificare il DOM di pagine di altri domini e non è previsto un proxy: non si aggiunge questa funzionalità.
- Non si aggiungono funzioni non elencate in `AGENTS.md` o in questo piano: niente login, account, undo/reset, report PDF, intelligenza artificiale o servizi esterni.
- Test automatici: unico runner `php tests/run.php`, senza PHPUnit, Composer o altre librerie. I test di logica non richiedono database; i test di salvataggio usano un database di test MySQL previsto dallo stack, con XAMPP avviato.

---

## Passo 0 — Scheletro, database e primo test

**Obiettivo:** creare la struttura minima del progetto, lo schema SQL, la pagina iniziale e un runner di test che passa.

**File coinvolti:**
- `index.php`, `analizza.php`
- `inc/config.php`, `inc/db.php`
- `sql/schema.sql`
- `css/stile.css`, `js/app.js`
- `tests/run.php`

**Test automatico da scrivere:**
- Verifica che esistano i file minimi e che tutti i file PHP passino il controllo di sintassi.
- Verifica che `sql/schema.sql` contenga le tabelle `sessioni`, `azioni` e `segnali`.
- Verifica la funzione di validazione URL: accetta `http://` e `https://`, rifiuta vuoto, `javascript:` e `ftp:`.
- Il comando `php tests/run.php` termina con esito positivo.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Avviare Apache e MySQL da XAMPP e aprire `http://localhost/analisi-siti-web/`.
2. Controllare che la home mostri il titolo del progetto e un collegamento all'analizzatore.
3. Aprire `analizza.php` e verificare che la pagina si carichi senza errori PHP e senza errori nella console del browser.
4. A schermo devono comparire: intestazione, area di lavoro vuota e navigazione verso la home; nessun avviso o stack trace.

**User test con gli studenti (coppia):**
- Compito: "Aprite la home e l'analizzatore e spiegate a voce alta cosa pensate si possa fare."
- Osservare: se capiscono lo scopo, se trovano la navigazione, quali parti sembrano mancanti o poco chiare.

**Verifica su smartphone (larghezza 360 px):**
- Home e analizzatore leggibili, nessuno scorrimento orizzontale, menu e collegamenti raggiungibili con il tocco.

**Commit suggerito:** `passo 0: scheletro del progetto e primo test`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 26 verifiche automatiche superate; pagine caricate in Chrome headless a 360 px e 1280 px senza errori PHP e senza scorrimento orizzontale.

---

## Passo 1 — Dati e salvataggio

**Obiettivo:** salvare automaticamente pseudonimo, URL e ogni azione con elemento, valore prima, valore dopo e ora.

**File coinvolti:**
- `index.php`, `analizza.php`
- `sql/schema.sql`
- `inc/db.php`, `inc/validazione.php`, `inc/azioni.php`
- `api/sessione.php`, `api/azione.php`
- `js/app.js`
- `tests/run.php`
- `pagine-prova/base.html` (pagina di prova minima)

**Test automatico da scrivere:**
- Lo schema contiene `sessioni` (pseudonimo, URL, data di creazione) e `azioni` (sessione, tipo, elemento, valore prima, valore dopo, ora).
- La validazione accetta solo URL `http/https`, rimuove gli spazi esterni e rifiuta stringhe vuote, `javascript:` e `ftp:`.
- Lo pseudonimo è obbligatorio, ha una lunghezza massima e non prevede campi di dati personali.
- Inserimento e rilettura di una sessione e di un'azione nel database di test.
- Le API restituiscono un errore JSON chiaro per input non valido.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Inserire pseudonimo `Studente01` e l'URL della pagina di prova.
2. Inviare il modulo: deve comparire una conferma con pseudonimo e URL.
3. Aprire phpMyAdmin e mostrare la riga salvata nella tabella `sessioni`.
4. A schermo devono comparire: messaggio di conferma in italiano, pseudonimo e URL corretti, nessun dato personale richiesto.

**User test con gli studenti (coppia):**
- Compito: "Inserite un nome fittizio e l'URL della pagina di prova; poi trovate dove è stato salvato."
- Osservare: se capiscono cosa significa "nome fittizio", se sanno quale URL usare, se i messaggi di errore li aiutano.

**Verifica su smartphone (larghezza 360 px):**
- Campi a tutta larghezza, tastiera che non copre il pulsante di invio, conferma leggibile.

**Commit suggerito:** `passo 1: salvataggio di pseudonimo, url e azioni`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 75 verifiche automatiche superate; API di sessione e azione provate; modulo verificato a 360 px con invio, conferma e nessuno scorrimento orizzontale.

---

## Passo 2 — Visualizzazione della pagina

**Obiettivo:** mostrare la pagina di prova dentro l'analizzatore in un'area dedicata e responsive.

**File coinvolti:**
- `analizza.php`
- `css/stile.css`
- `js/app.js`
- `inc/validazione.php`
- `pagine-prova/base.html`
- `tests/run.php`

**Test automatico da scrivere:**
- La pagina dell'analizzatore include il meta viewport e un contenitore riconoscibile per la pagina da analizzare.
- L'URL passato dall'utente viene validato e inserito nel markup in modo sicuro.
- Un URL non valido o non locale mostra un errore in italiano.
- La pagina di prova esiste e contiene gli elementi di base usati dai passi successivi.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Dalla home inserire pseudonimo e URL della pagina di prova.
2. Aprire l'analizzatore: la pagina di prova deve comparire nell'area dedicata.
3. Ridimensionare la finestra e scorrere: l'area deve adattarsi senza rompere il layout.
4. A schermo devono comparire: titolo dell'analizzatore, pseudonimo, URL e contenuto della pagina di prova; console senza errori.

**User test con gli studenti (coppia):**
- Compito: "Aprite la pagina di prova nell'analizzatore, trovate il titolo e il bottone della pagina."
- Osservare: se distinguono l'interfaccia dell'analizzatore dalla pagina analizzata, se capiscono dove scorrere, se il layout li confonde.

**Verifica su smartphone (larghezza 360 px):**
- L'area della pagina resta visibile e scorrevole, i comandi non si sovrappongono, nessuno scorrimento orizzontale.

**Commit suggerito:** `passo 2: visualizzazione della pagina nell'analizzatore`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 94 verifiche automatici superate; browser headless a 360 px e 1280 px mostra l'iframe con la pagina di prova, nessuno scorrimento orizzontale e nessun errore PHP visibile; URL non locale salvato mostra errore in italiano.

---

## Passo 3 — Font, bottoni e colori

**Obiettivo:** modificare in tempo reale la grandezza del font con una barra, la grandezza dei bottoni e i colori di testo, sfondi ed elementi.

**File coinvolti:**
- `analizza.php`
- `js/editor.js`, `js/app.js`
- `css/stile.css`
- `api/azione.php`, `inc/azioni.php`, `inc/validazione.php`
- `pagine-prova/base.html`, `pagine-prova/base.css`
- `tests/run.php`

**Test automatico da scrivere:**
- La validazione accetta solo dimensioni del font e dei bottoni entro intervalli definiti e colori esadecimali validi.
- Ogni modifica produce un'azione con tipo, elemento, valore prima, valore dopo e ora.
- La pagina dell'editor contiene una barra per il font, controlli per i bottoni e selettori di colore con etichette in italiano.
- Valori fuori intervallo o colori non validi vengono rifiutati con un messaggio chiaro.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Aprire l'analizzatore con la pagina di prova.
2. Spostare la barra del font: il testo della pagina deve cambiare subito e il valore deve essere visibile.
3. Aumentare e diminuire la grandezza del bottone: il bottone deve cambiare dimensione.
4. Cambiare colore del testo, dello sfondo e di un elemento: il cambiamento deve essere immediato.
5. A schermo devono comparire: controlli in italiano, anteprima aggiornata e nessun ricaricamento della pagina.

**User test con gli studenti (coppia):**
- Compito: "Rendete il testo più grande e il bottone più facile da premere; cambiate il colore del testo."
- Osservare: se trovano subito i controlli, se capiscono l'effetto di ogni comando, se esagerano e come reagiscono senza un pulsante di annullamento.

**Verifica su smartphone (larghezza 360 px):**
- Barra e selettori utilizzabili con il tocco, controlli impilati, anteprima ancora visibile.

**Commit suggerito:** `passo 3: barra del font, bottoni e colori`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 155 verifiche automatiche superate; browser headless a 360 px mostra i cinque controlli impilati, le modifiche live a font, bottoni e colori, nessun ricaricamento, nessuno scorrimento orizzontale e nessun errore in console; le cinque azioni di prova sono state salvate nel database con tipo, elemento, valore prima e valore dopo.

---

## Passo 4 — Drag & drop e alternativa accessibile

**Obiettivo:** spostare oggetti, immagini, bottoni e video con il trascinamento e con l'alternativa "seleziona → Metti qui" per tocco e tastiera.

**File coinvolti:**
- `analizza.php`
- `js/editor.js`
- `css/stile.css`
- `api/azione.php`, `inc/azioni.php`
- `pagine-prova/base.html` (con immagine, bottone e video di prova)
- `pagine-prova/base.css`, `pagine-prova/immagine-prova.svg`
- `tests/run.php`

**Test automatico da scrivere:**
- Un movimento valido salva elemento, zona di partenza, zona di arrivo, valore prima, valore dopo e ora.
- Un movimento verso una zona non valida viene rifiutato.
- Il markup contiene il pulsante "Metti qui" e le istruzioni per la tastiera.
- Gli elementi da spostare sono raggiungibili con Tab e hanno un'etichetta leggibile.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Trascinare l'immagine da una zona all'altra: deve spostarsi e l'azione deve essere salvata.
2. Trascinare il bottone e poi il video: devono spostarsi nella zona scelta.
3. Usare la tastiera: Tab fino all'elemento, Invio o Spazio per selezionare, Tab fino alla zona, Invio su "Metti qui".
4. Provare la stessa sequenza con il tocco o con una finestra stretta.
5. A schermo devono comparire: elemento selezionato, zona evidenziata, pulsante "Metti qui" e conferma del movimento; nessun ricaricamento.

**User test con gli studenti (coppia):**
- Compito: "Spostate l'immagine e il bottone dove secondo voi sono più chiari; poi fatelo senza mouse."
- Osservare: se scoprono il trascinamento, se capiscono "Metti qui", se fanno cadute accidentali e come recuperano.

**Verifica su smartphone (larghezza 360 px):**
- Trascinamento con il dito e "Metti qui" funzionanti, zone di destinazione abbastanza grandi, scorrimento della pagina non bloccato.

**Commit suggerito:** `passo 4: spostamento con drag and drop e alternativa accessibile`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 203 verifiche automatiche superate; browser headless a 360 px con trascinamento dell'immagine, selezione del bottone con Invio e spostamento con "Metti qui", trascinamento del video con il tocco; nessun ricaricamento, nessuno scorrimento orizzontale e nessun errore in console; le tre azioni `sposta` sono state salvate nel database con elemento, zona di partenza, zona di arrivo, valore prima, valore dopo, dettaglio e ora. Le sessioni di prova sono state rimosse dopo la verifica.

---

## Passo 5 — Copia, taglia, incolla e cancella

**Obiettivo:** copiare, tagliare, incollare e cancellare oggetti, elementi, immagini e video.

**File coinvolti:**
- `analizza.php`
- `js/editor.js`, `js/app.js`
- `css/stile.css`
- `api/azione.php`, `inc/azioni.php`
- `pagine-prova/base.html`
- `tests/run.php`

**Test automatico da scrivere:**
- Le azioni `copia`, `taglia`, `incolla` e `cancella` vengono salvate con elemento, valore prima, valore dopo e ora.
- "Incolla" richiede un elemento copiato o tagliato e una zona valida; altrimenti restituisce un errore chiaro.
- Il server accetta solo i tipi di operazione previsti.
- La pagina contiene i quattro comandi con etichette italiane.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Selezionare l'immagine, premere "Copia", scegliere una zona e premere "Incolla": deve comparire una copia.
2. Selezionare il bottone, premere "Taglia", scegliere una zona e premere "Incolla": l'originale deve sparire e la copia deve comparire nella zona scelta.
3. Selezionare il video e premere "Cancella": il video deve sparire.
4. Provare "Incolla" senza aver prima copiato o tagliato: deve comparire un messaggio italiano che spiega cosa manca.
5. A schermo devono comparire: elemento selezionato, comando attivo, risultato immediato e nessun ricaricamento.

**User test con gli studenti (coppia):**
- Compito: "Copiate l'immagine in un'altra zona, tagliate il bottone e incollatelo vicino al titolo, cancellate il video."
- Osservare: se confondono copia e taglia, se perdono l'elemento selezionato, se i messaggi chiariscono lo stato del "clipboard".

**Verifica su smartphone (larghezza 360 px):**
- I quattro comandi sono raggiungibili e non troppo piccoli, il tocco non attiva per errore "Cancella", i messaggi sono leggibili.

**Commit suggerito:** `passo 5: copia, taglia, incolla e cancella`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 279 verifiche automatiche superate; 50 controlli nel browser headless a 360 px con i quattro comandi alti 48 px, messaggi leggibili, "Cancella" separato da "Incolla" e a tutta larghezza; copia dell'immagine con incolla nella zona scelta, taglio del bottone con scomparsa dell'originale e nuovo incolla, cancellazione del video, incolla a vuoto con messaggio italiano; nessun ricaricamento, nessuno scorrimento orizzontale e nessun errore in console. Le cinque azioni `copia`, `incolla`, `taglia`, `incolla` e `cancella` sono state salvate nel database con elemento, valore prima, valore dopo, dettaglio e ora. Con nessun oggetto selezionato il comando "Cancella" non elimina nulla e mostra un messaggio. La sessione di prova è stata rimossa dopo la verifica.

---

## Passo 6 — Segnali di frustrazione

**Obiettivo:** rilevare e mostrare tempo di permanenza su link e bottoni, ritorni nelle stesse zone, caricamento lento e instabilità del layout, salvando ogni segnale.

**File coinvolti:**
- `analizza.php`
- `js/segnali.js`, `js/app.js`
- `css/stile.css`
- `api/segnale.php`, `inc/segnali.php`
- `sql/schema.sql`
- `pagine-prova/base.html`, `pagine-prova/base.css`
- `pagine-prova/lenta.html`, `pagine-prova/lenta.js`
- `pagine-prova/instabile.html`, `pagine-prova/instabile.js`
- `tests/run.php`

**Test automatico da scrivere:**
- Il calcolo del tempo di permanenza genera un segnale oltre la soglia definita.
- Il conteggio dei ritorni nella stessa zona genera un segnale dopo almeno tre visite.
- Un caricamento oltre la soglia genera il segnale "caricamento lento".
- Uno spostamento del layout oltre la soglia genera il segnale "layout instabile".
- Il segnale viene salvato con sessione, tipo, zona o elemento, valore e ora; nessun dato personale.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Aprire la pagina di prova, fermarsi su un link o un bottone oltre la soglia: deve comparire il segnale sul tempo di permanenza.
2. Tornare tre volte nella stessa zona: deve comparire il segnale sui ritorni ripetuti.
3. Aprire la pagina lenta: deve comparire il segnale di caricamento lento.
4. Aprire la pagina instabile: quando il contenuto si sposta deve comparire il segnale di layout instabile.
5. A schermo devono comparire: pannello dei segnali con etichette italiane, valore o durata e conferma del salvataggio.

**User test con gli studenti (coppia):**
- Compito: "Provate a capire perché questa pagina vi sembra frustrante: navigate e osservate i segnali che compaiono."
- Osservare: se capiscono il significato dei segnali, se li collegano al proprio comportamento, se le etichette sono chiare o spaventano.

**Verifica su smartphone (larghezza 360 px):**
- Il pannello dei segnali è leggibile, il tocco genera gli stessi segnali del mouse, nessun elemento copre la pagina.

**Commit suggerito:** `passo 6: rilevamento e salvataggio dei segnali di frustrazione`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 376 verifiche automatiche superate; 9 controlli nel browser headless a 360 px con pannello leggibile, nessuna sovrapposizione con la pagina e nessuno scorrimento orizzontale. Verificati il tempo di permanenza su un bottone con il mouse e su un link con il tocco, tre ritorni nella Zona alta con eventi di tocco, il caricamento lento della pagina di prova e il layout instabile dopo lo spostamento del contenuto. I cinque segnali sono stati salvati nel database con sessione, tipo, elemento o zona, valore, dettaglio e ora: permanenza su "Pulsante di prova" (2,5 secondi), permanenza sul link delle istruzioni (2,5 secondi), tre visite nella "Zona alta", caricamento lento (2,3 secondi) e layout instabile (355 px). La sessione di prova è stata rimossa dopo la verifica.

---

## Passo 7 — Esportazione CSV

**Obiettivo:** scaricare tutte le azioni e tutti i segnali in un file CSV con intestazioni di colonna in italiano.

**File coinvolti:**
- `analizza.php`
- `api/esporta.php`
- `inc/csv.php`, `inc/azioni.php`, `inc/segnali.php`
- `css/stile.css`
- `tests/run.php`

**Test automatico da scrivere:**
- Il CSV contiene le intestazioni: `pseudonimo`, `url`, `tipo_record`, `azione`, `elemento`, `valore_prima`, `valore_dopo`, `dettaglio`, `ora`.
- Le righe di azione e le righe di segnale sono esportate nello stesso file, distinguibili da `tipo_record`.
- Virgole, virgolette e a capo nei valori vengono gestiti correttamente.
- Una sessione senza dati produce solo l'intestazione.
- Il file è UTF-8 e il nome del file è leggibile.

**User test in Ego Lite (cursore visibile, gruppo che osserva):**
1. Fare una sessione breve: inserire pseudonimo e URL, cambiare il font, spostare un'immagine, cancellare un elemento e generare un segnale.
2. Premere "Scarica CSV": il file deve essere scaricato.
3. Aprire il CSV con un foglio di calcolo: intestazioni italiane, una riga per azione o segnale, valori prima e dopo leggibili.
4. A schermo devono comparire: pulsante di download, conferma e file apribile senza errori.

**User test con gli studenti (coppia):**
- Compito: "Fate tre modifiche, scaricate il CSV e trovate nel file la modifica del font e lo spostamento dell'immagine."
- Osservare: se sanno aprire il file, se capiscono le intestazioni, se riescono a collegare un'azione fatta a una riga del CSV.

**Verifica su smartphone (larghezza 360 px):**
- Il pulsante di download è raggiungibile; il file scaricato si apre o viene condiviso correttamente sul telefono.

**Commit suggerito:** `passo 7: esportazione csv di azioni e segnali`

**Stato:** fatto (codice e test automatici; user test con gli studenti da svolgere)

**Verifica eseguita:** 410 verifiche automatiche superate. Il CSV contiene le nove intestazioni richieste, esporta azioni e segnali nello stesso file con `tipo_record` uguale a `Azione` o `Segnale`, gestisce virgole, virgolette e a capo e, per una sessione senza dati, produce solo l'intestazione. Il file è UTF-8 con BOM per Excel e il nome è `report-<pseudonimo>-<id>.csv`, con caratteri non validi sostituiti. L'API risponde con HTTP 200, `Content-Type: text/csv; charset=UTF-8` e `Content-Disposition: attachment`. Verificati 7 controlli nel browser headless a 360 px: sezione di esportazione visibile, link alla sessione con attributo `download`, pulsante "Scarica CSV" largo 305 px e alto 48 px raggiungibile con il tocco, nessuno scorrimento orizzontale, download avviato, file con BOM, UTF-8 e intestazioni italiane, azioni e segnali presenti, nessuna eccezione JavaScript. La sessione di prova `CoppiaCSV` (3 azioni e 2 segnali) ha prodotto il file `report-CoppiaCSV-26.csv`, poi è stata rimossa. La prova su un telefono reale e lo user test con gli studenti restano da svolgere.

---

## Come si conduce lo user test

### Regole per Ego Lite

- Usare un profilo del browser dedicato al progetto, senza account personali e senza sincronizzazione.
- L'agente lavora solo su `localhost` e sulle pagine di prova scelte dal docente; nessun sito esterno.
- Nessuna password reale: se un sito di prova richiede un accesso, si usa una credenziale fittizia concordata.
- Tenere il cursore visibile e comunicare ad alta voce i passi mentre il gruppo osserva.
- Per la verifica smartphone usare una finestra larga 360 px o l'emulazione touch di Ego Lite.
- Non suggerire la soluzione: se la coppia si blocca, attendere almeno due minuti prima di intervenire.

### Test a coppie (co-scoperta)

- Due studenti esplorano insieme e commentano ad alta voce; un terzo studente osserva e annota esitazioni, ripensamenti e tempi.
- I ruoli si scambiano alla fine di ogni compito.
- Ogni compito dura 5-7 minuti; l'adulto non aiuta salvo blocco totale.
- Usare pseudonimi per la coppia (per esempio "Coppia A", "Coppia B"), mai nomi reali.

**Scheda di osservazione:**

| Campo | Note |
|---|---|
| Passo e compito | |
| Riuscito | sì / in parte / no |
| Tempo totale | |
| Punti in cui si è bloccata | |
| Frasi dette | |
| Segnali osservati | |
| Note per il gruppo | |

### Questionario finale di gradimento

Da compilare su carta o su un modulo esterno. **Non è una funzione dell'app.**

Adattamento semplice del SUS per giovani utenti (Putnam et al., CHI 2020), con scala a faccine e etichette scritte:

| Domanda | 😀 Sì | 🙂 Abbastanza | 😐 Così così | 🙁 Poco | 😞 No |
|---|---|---|---|---|---|
| È stato facile capire cosa fare. | | | | | |
| I comandi erano facili da trovare. | | | | | |
| Il risultato delle mie azioni si vedeva subito. | | | | | |
| Mi sono sentito sicuro mentre modificavo la pagina. | | | | | |
| Userei di nuovo l'analizzatore. | | | | | |
| Sul telefono era facile usarlo. | | | | | |

### Confronto tra parole e dati

- Confrontare ciò che gli studenti dicono con i dati oggettivi del CSV: tempi, ritorni nelle zone, azioni compiute.
- I giudizi personali da soli possono essere poco affidabili: cercare le differenze tra "mi sembrava facile" e i tempi o gli errori registrati.
- Annotare le discrepanze e usarle per decidere il passo successivo, senza modificare il piano senza discuterne con il gruppo.
