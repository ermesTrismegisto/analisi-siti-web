# Analisi siti web

**Analizzatore di usabilità web per la scuola**

Web app didattica per gli studenti delle classi prime e seconde della scuola superiore. Lo studente apre una pagina web locale scelta dal docente e la migliora **senza scrivere codice**, con un editor visuale semplice ispirato a Google Sites. L'app registra ogni azione, calcola sei parametri di usabilità e prepara i dati per l'analisi in Excel e in Google Colab.

> Progetto didattico. Lo stato dei lavori, passo per passo, è in [PIANO.md](PIANO.md).

---

## Cosa fa

### Sessione con pseudonimo
- Si inizia scegliendo uno **pseudonimo** (per esempio `CoppiaA`) e l'indirizzo di una **pagina locale** servita da XAMPP (`http://localhost/...` o `http://127.0.0.1/...`).
- Nessuna registrazione, email o password. Lo pseudonimo `AgenteAI` si usa per la demo con l'agente AI di Ego Lite.

### Editor visuale
- La pagina si vede dentro l'editor, in un'anteprima grande quasi a piena pagina, con il pannello dei comandi accanto.
- Si clicca o si tocca un elemento per selezionarlo, poi si modificano:
  - **testo**, **tipo di carattere** e **dimensione del testo**;
  - **colore del testo** e **colore di sfondo**;
  - **dimensione dei bottoni**;
  - **posizione e dimensione** con drag and drop e maniglia di ridimensionamento.
- Ogni trascinamento ha un'**alternativa accessibile**: frecce per spostare di 10 px e cursori per larghezza e altezza. Tutti i comandi sono grandi almeno 44 px, anche su smartphone.
- Trascinando un elemento in un'altra zona della pagina, l'elemento viene spostato davvero lì. "Ripristina posizione e dimensione" lo riporta com'era.
- Gli **avvisi di accessibilità** compaiono subito: contrasto insufficiente tra testo e sfondo, oppure bottoni troppo piccoli da toccare.

### Versioni della pagina
- **"Salva nuova versione"** conserva la pagina modificata completa come Versione 1, 2, 3… (fino a 30 per sessione). La pagina originale del docente non viene mai modificata.
- I pulsanti **Originale · Versione 1 · Versione 2…** riaprono nell'editor la versione scelta per continuare a modificarla. Se ci sono modifiche non salvate, l'editor chiede conferma.
- Ogni versione si può aprire anche in una nuova scheda.

### Cruscotto di usabilità
L'app calcola sei parametri, con punteggi da 0 a 100 e grafici:

| Parametro | Cosa misura |
|---|---|
| Efficacia | modifiche completate, parziali o non riuscite |
| Efficienza | tempo, numero di azioni e di passaggi |
| Errori | azioni non valide e annullamenti |
| Apprendibilità | tempo e tentativi prima del primo successo |
| Frustrazione | elementi rivisitati più volte, permanenza lunga, layout instabile |
| Accessibilità | contrasto, target da almeno 44 px, testi sotto 16 px, uso delle alternative al mouse |

L'app **non misura emozioni**: niente telecamera, voce o dati biometrici. La frustrazione è stimata solo dal comportamento registrato. Il questionario SUS resta esterno all'app.

### Export dei dati
Per ogni sessione si scaricano:
- **CSV per Excel**, con separatore `;`;
- **CSV per Python**, con separatore `,`;
- **JSON completo**, con sessione, eventi e metriche;
- **Notebook Colab (`.ipynb`)**: si apre in Google Colab con *File → Carica notebook*. Contiene la tabella delle azioni, i grafici dei segnali di comportamento, la linea del tempo della sessione e i sei parametri. Caricando insieme più JSON, confronta più sessioni, per esempio una coppia di studenti e `AgenteAI`.

## Per chi è

- **Studenti** di 14-16 anni, senza conoscenze di programmazione.
- **Docenti**, per usare i dati raccolti nelle attività su usabilità, accessibilità, UX e UI.

---

## Tecnologie

Tutte le librerie sono **locali** nella cartella del progetto: nessun CDN e nessun servizio esterno.

| Parte | Tecnologia |
|---|---|
| Interfaccia | HTML5, CSS (Grid/Flexbox), Bootstrap 5.3, JavaScript ES modules |
| Drag and drop | interact.js 1.10 |
| Grafici | Chart.js 4.4 |
| Server | PHP 8.0+ con API JSON e PDO |
| Database | MySQL / MariaDB su XAMPP |
| Analisi dei dati | Google Colab (pandas, matplotlib) |
| User test | Browser Ego Lite (agente AI con cursore visibile) e test a coppie con gli studenti |

## Requisiti

- [XAMPP](https://www.apachefriends.org/) con Apache, PHP 8.0 o superiore e MySQL/MariaDB.
- Un browser aggiornato, anche da smartphone.
- Per la demo con l'agente AI: Ego Lite.

---

## Installazione

1. Copia il progetto nella cartella `htdocs` di XAMPP:
   ```
   C:\xampp\htdocs\analisi-siti-web
   ```
2. Avvia **Apache** e **MySQL** dal pannello di controllo di XAMPP.
3. Crea il database importando [sql/schema.sql](sql/schema.sql) da phpMyAdmin (`http://localhost/phpmyadmin`).
4. La connessione usa i valori di [inc/config.php](inc/config.php): di default `root` senza password su `127.0.0.1`, come in XAMPP. Per valori diversi usa le variabili d'ambiente `ANALISI_DB_HOST`, `ANALISI_DB_PORT`, `ANALISI_DB_NAME`, `ANALISI_DB_USER` e `ANALISI_DB_PASS`. **Non scrivere mai password nel codice.**

Se lavori in una cartella diversa da `htdocs`, dopo ogni modifica ricopia il progetto, senza la cartella `.git` e senza le pagine salvate:

```powershell
robocopy C:\percorso\analisi-siti-web C:\xampp\htdocs\analisi-siti-web /E /XD .git /XF "sessione-*.html" "sessione-*.lock"
```

## Avvio

Apri nel browser:

```
http://localhost/analisi-siti-web/
```

Per una prova veloce usa la pagina `http://localhost/analisi-siti-web/pagine-prova/base.html`.

Le pagine di prova sono nella cartella [pagine-prova/](pagine-prova/). Una pagina analizzata deve avere lo stesso indirizzo dell'app (`localhost` oppure `127.0.0.1`), altrimenti l'editor non può leggerla.

## Test

```
C:\xampp\php\php.exe tests/run.php
```

Su sistemi con PHP nel percorso basta `php tests/run.php`. I test non hanno dipendenze esterne. Usano il database `analisi_siti_web_test` e una cartella temporanea per le pagine salvate.

---

## Struttura

```text
index.php              avvio della sessione (pseudonimo + pagina locale)
editor.php             editor visuale, versioni, cruscotto ed export
pagina-salvata.php     mostra una versione salvata della pagina
api/                   API JSON: sessioni, eventi, metriche, export, salvataggio
inc/                   configurazione, database, validazione, metriche, export, notebook
js/                    moduli dell'editor, drag and drop, versioni, cruscotto
css/                   Bootstrap locale e stile dell'app
vendor/                librerie locali (interact.js, Chart.js)
pagine-prova/          pagine locali per le prove
pagine-salvate/        versioni salvate delle pagine (non vanno su GitHub)
sql/schema.sql         schema del database
tests/run.php          test automatici
docs/                  guida della demo con Ego Lite
```

## Documenti del progetto

| File | Contenuto |
|---|---|
| [AGENTS.md](AGENTS.md) | Regole di lavoro per l'agente AI: scopo, stack, struttura, convenzioni, sicurezza |
| [PIANO.md](PIANO.md) | Passi di sviluppo, test e verifiche eseguite |
| [DECISIONI.md](DECISIONI.md) | Registro delle decisioni: cosa abbiamo scelto, perché e cosa abbiamo scartato |
| [docs/demo-ego-lite.md](docs/demo-ego-lite.md) | Procedura della demo con l'agente AI `AgenteAI` |

## User test

Ogni passo del piano si verifica in due modi:

1. **Con Ego Lite**: l'agente AI usa l'editor muovendo il cursore in modo visibile (clic, drag and drop) e il gruppo osserva. Le sue azioni sono registrate come sessione `AgenteAI` e si possono confrontare con quelle degli studenti.
2. **A coppie**: due studenti lavorano insieme sulla pagina e commentano ad alta voce. Un terzo osserva e annota esitazioni, tempi e blocchi.

Ego Lite si usa con un **profilo dedicato al progetto**, senza account personali, solo su `localhost` e sulle pagine di prova.

---

## Privacy e sicurezza

- Nessun dato personale reale: si usano solo **pseudonimi fittizi**.
- Si analizzano solo **pagine locali** (`localhost`, `127.0.0.1`): nessun sito esterno viene caricato o salvato.
- Ogni input viene controllato; le query al database usano solo PDO con istruzioni preparate.
- Le pagine salvate vengono ripulite: niente script inline, attributi `on…`, link `javascript:` o contenuti esterni.
- Gli export contengono solo i dati della sessione richiesta.

## Licenza

Da definire.
