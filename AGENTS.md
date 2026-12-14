# AGENTS.md

Regole di lavoro per il progetto "Analizzatore di usabilità web per la scuola".

## 1. Scopo del progetto

- Creare una web app per l'analisi di usabilità di pagine web locali, pensata per studenti delle classi prime e seconde di scuola superiore.
- Offrire un editor visuale semplice, ispirato a Google Sites: lo studente vede la pagina dentro l'app e la modifica con controlli visuali, senza scrivere codice.
- Permettere modifiche drag and drop e con controlli: spostare e ridimensionare blocchi/immagini/video/bottoni, cambiare testo, colore testo, colore sfondo e dimensione carattere.
- Analizzare pagine locali servite da XAMPP (`http://localhost/...` o `http://127.0.0.1/...`), scelte dal docente e copiate nella cartella del progetto quando serve.
- Identificare l'utente solo con uno pseudonimo di sessione (nessuna registrazione, nessuna password). Lo pseudonimo può essere anche `AgenteAI` per la demo con Ego Lite.
- Registrare nel backend eventi e metriche di usabilità per ogni sessione e produrre export per l'analisi (CSV, JSON e notebook `.ipynb` per Google Colab).
- Supportare una demo didattica con Ego Lite: l'agente AI può usare l'editor (mouse, click, drag and drop) per migliorare accessibilità/usabilità; le azioni restano registrate come sessione `AgenteAI`.
- Interfaccia in italiano, semplice, utilizzabile anche su smartphone.

## 2. Parametri di usabilità da misurare (solo realistici)

1. **Efficacia**: compito completato, parziale o non completato; obiettivo raggiunto.
2. **Efficienza**: tempo per compito/azione, numero di clic/tocchi, numero di passaggi.
3. **Errori**: azioni non valide, tentativi falliti, annullamenti/correzioni.
4. **Apprendibilità e autonomia**: tempo al primo successo, numero di tentativi, bisogno di aiuto o istruzioni.
5. **Frustrazione/comportamento**: permanenza eccessiva, ritorni ripetuti nella stessa zona, caricamento lento, layout instabile.
6. **Accessibilità e leggibilità (CCI)**: dimensione testo/bottoni, contrasto, target toccabili >= 44 px, alternativa tastiera/tocco al drag and drop, etichette chiare.

Fuori perimetro di misurazione automatica: eye-tracking, biometria, analisi fisiologica, integrazioni AI esterne. Il questionario SUS resta esterno.

## 3. Stack e struttura delle cartelle

- Frontend: HTML5 semantico, CSS moderno (Grid/Flexbox/variabili), Bootstrap 5.3, JavaScript ES modules (`type="module"`), `fetch()`, Alpine.js 3, interact.js, Chart.js 4.
- Backend: PHP 8.0+ con API JSON e PDO.
- Database: MySQL/MariaDB su XAMPP.
- Export: CSV per Excel (`;`), CSV per Python (`,`), JSON, notebook `.ipynb` per Google Colab (pandas/matplotlib).
- Tutte le librerie sono locali nella cartella del progetto: nessun CDN o script remoto.

```text
/
├─ index.php                 # avvio sessione (pseudonimo + URL locale)
├─ editor.php                # editor visuale e cruscotto metriche
├─ api/                      # endpoint JSON (sessione, eventi, export)
├─ inc/                      # config, db, validazione, metriche, export
├─ css/                      # Bootstrap locale + stile.css
├─ js/                       # moduli ES (app, editor, metriche, grafici)
├─ vendor/                   # librerie locali (alpine, interact, chart)
├─ pagine-prova/             # pagine locali di test
├─ report/                   # export generati per sessione
├─ sql/schema.sql            # schema database
├─ tests/run.php             # test PHP senza dipendenze esterne
├─ AGENTS.md
├─ PIANO.md
└─ DECISIONI.md
```

## 4. Comandi

- Installare: installare XAMPP (Apache, PHP 8.0+, MySQL/MariaDB); copiare la cartella del progetto in `htdocs/analisi-siti-web`; creare il database importando `sql/schema.sql`.
- Avviare in locale: avviare Apache e MySQL da XAMPP; aprire `http://localhost/analisi-siti-web/`.
- Eseguire i test: `C:\xampp\php\php.exe tests/run.php` (Windows/XAMPP) oppure `php tests/run.php` dalla radice del progetto.

## 5. Convenzioni di codice

- Nomi: `snake_case` per funzioni/variabili PHP, `camelCase` per JavaScript, `kebab-case` per classi CSS; nomi descrittivi.
- Commenti in italiano, brevi, solo quando spiegano il perché.
- Funzioni piccole, una sola responsabilità.
- Separare responsabilità: PHP per dati/regole/export, HTML/CSS per presentazione, JS per interazioni.
- API PHP: input validato, output JSON chiaro, errori comprensibili in italiano.
- Usare librerie locali; niente CDN, niente script inline, niente segreti nel codice.
- Indentazione di 4 spazi, UTF-8.

## 6. Regole di sicurezza e privacy

- Nessun dato personale reale: solo pseudonimi fittizi (es. `CoppiaA`, `AgenteAI`).
- Nessuna password, chiave o token nel codice: usare `inc/config.php` locale e/o variabili d'ambiente.
- Validare e sanitizzare ogni input (URL, GET, POST, JSON) prima dell'uso; query SQL solo con PDO preparato.
- Accettare solo URL locali (`localhost`, `127.0.0.1`, `[::1]`); non caricare né salvare siti esterni.
- Salvare solo dati necessari all'analisi (eventi, tempi, metriche, modifiche). Non salvare contenuti personali.
- I file export devono contenere solo dati della sessione richiesta e nomi file sicuri.

## 7. Regole di lavoro per l'agente

- Leggere `AGENTS.md`, `PIANO.md` e `DECISIONI.md` all'inizio di ogni sessione.
- Lavorare su un solo passo del piano per volta; aggiornare il piano solo dopo aver completato quel passo.
- Scrivere o aggiornare i test insieme al codice.
- Prima di aggiungere una nuova libreria locale, verificare che sia gratuita e coerente con le decisioni; non aggiungere servizi esterni.
- Non modificare né cancellare test per farli passare: correggere il codice.
- Non uscire dal perimetro del progetto.
- Fermarsi e chiedere se un requisito è ambiguo.

## 8. Definizione di "fatto"

- I test passano con `php tests/run.php`.
- La funzione è verificata nel browser, anche su smartphone.
- L'export richiesto dal passo è valido e apribile.
- `PIANO.md` è aggiornato con il passo completato.
