# AGENTS.md

Regole di lavoro per il progetto "Valutazione di Usabilità dei siti web tramite un analizzatore".

## 1. Scopo del progetto

- Creare un analizzatore di siti web per studenti delle classi prime e seconde di scuola superiore.
- Visualizzare un sito inserendo il suo URL e modificarne le pagine in modalità drag and drop, senza intervenire nel codice.
- Rilevare e mostrare allo studente i segnali di frustrazione: tempo di permanenza su link o bottoni, ritorni ripetuti nelle stesse zone, flussi troppo lunghi, lentezza e instabilità, navigazione confusa, design disordinato, scarsa leggibilità e accessibilità, non responsività.
- Permettere di migliorare questi problemi con prove pratiche: grandezza del font, dimensione dei bottoni, spostamento di immagini e bottoni, cambiamento dei colori di testo, sfondi ed elementi.
- Memorizzare nel backend le azioni compiute come report da analizzare.
- Interfaccia in italiano, utilizzabile anche su smartphone.

## 2. Stack e struttura delle cartelle

- Stack: HTML5, CSS3, jQuery, Bootstrap, PHP, MySQL/XAMPP.

```text
/
├─ index.php               # inserimento URL e avvio analisi
├─ analizza.php            # analisi e salvataggio delle azioni
├─ css/
│  ├─ bootstrap.min.css    # libreria, non modificare
│  └─ stile.css            # stili del progetto
├─ js/
│  ├─ jquery.min.js        # libreria, non modificare
│  ├─ bootstrap.bundle.min.js
│  └─ app.js               # drag and drop e rilevamento dei segnali
├─ inc/
│  ├─ config.php           # configurazione locale, senza segreti
│  └─ db.php               # connessione PDO e query
├─ sql/schema.sql          # tabelle del database
├─ report/                 # report delle azioni
└─ tests/run.php           # test base in PHP, senza dipendenze
```

- `PIANO.md` e `DECISIONI.md` stanno nella radice, accanto a questo file.

## 3. Comandi

- Installare: installare XAMPP (Apache, PHP, MySQL); copiare la cartella del progetto in `htdocs/analisi-siti-web`; creare il database da `sql/schema.sql`.
- Avviare in locale: avviare Apache e MySQL da XAMPP; aprire `http://localhost/analisi-siti-web/`.
- Eseguire i test: `php tests/run.php` dalla radice del progetto; poi verifica manuale nel browser, anche su smartphone.

## 4. Convenzioni di codice

- Nomi: `snake_case` per funzioni e variabili PHP, `camelCase` per variabili JavaScript, `kebab-case` per classi CSS; nomi descrittivi.
- Commenti in italiano, brevi, usati solo quando spiegano il perché.
- Funzioni piccole, una sola responsabilità, preferibilmente sotto le 30 righe.
- Separare le responsabilità: PHP per dati e regole, HTML/CSS per la presentazione, JavaScript per le interazioni.
- Usare le copie locali di Bootstrap e jQuery; evitare stili e script inline nel markup.
- Indentazione di 4 spazi, file UTF-8, fine riga coerente.

## 5. Regole di sicurezza e privacy

- Nessun dato personale reale: solo dati fittizi per studenti e siti di esempio.
- Nessuna chiave, password o segreto nel codice: usare variabili d'ambiente o un file di configurazione locale non versionato.
- Validare e sanitizzare ogni input (URL, GET, POST) prima dell'uso; usare query prepare con PDO.
- Salvare solo le azioni di modifica necessarie al report, non dati personali o contenuti di siti terzi.
- Non includere script remoti di terze parti; usare solo librerie locali.

## 6. Regole di lavoro per l'agente

- Leggere `AGENTS.md`, `PIANO.md` e `DECISIONI.md` all'inizio di ogni sessione.
- Lavorare su un solo passo del piano per volta; aggiornare il piano solo dopo aver completato quel passo.
- Scrivere o aggiornare i test insieme al codice, non in un secondo momento.
- Non aggiungere dipendenze senza chiedere prima all'utente.
- Non modificare né cancellare test per farli passare: correggere il codice.
- Non uscire dal perimetro del progetto: toccare solo file della cartella del progetto.
- Fermarsi e chiedere se un requisito è ambiguo.

## 7. Definizione di "fatto"

- I test passano con `php tests/run.php`.
- La funzione è verificata nel browser, anche su smartphone.
- `PIANO.md` è aggiornato con il passo completato.
