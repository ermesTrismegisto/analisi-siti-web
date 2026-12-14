# Analisi siti web

**Valutazione di usabilità dei siti web tramite un analizzatore**

Questa web app è pensata per gli studenti delle classi prime e seconde della scuola superiore. Lo studente inserisce l'indirizzo di una pagina web e la migliora **senza scrivere codice**: usa barre, drag & drop e pulsanti. L'analizzatore registra ogni azione e i segnali di frustrazione dell'utente, poi li esporta in un file CSV da analizzare.

> Progetto didattico in sviluppo. Lo stato dei lavori è in [PIANO.md](PIANO.md).

---

## Cosa fa

- Inserisci l'URL di una pagina e scegli un **nome fittizio**
- Visualizza la pagina dentro l'analizzatore, su computer e su smartphone
- Modifica la pagina senza toccare il codice:
  - grandezza del font con una barra
  - grandezza dei bottoni
  - colori di testo, sfondi ed elementi
  - spostamento di oggetti, immagini, bottoni e video con **drag & drop**
  - **copia, taglia, incolla e cancella** degli elementi
- Rileva i **segnali di frustrazione**: permanenza su link e bottoni, ritorni nelle stesse zone, lentezza, instabilità della pagina
- Salva ogni azione nel database ed **esporta tutto in CSV** con intestazioni di colonna

## Per chi è

- **Studenti** di 14-16 anni, senza conoscenze di programmazione
- **Docenti**, per usare i dati raccolti nelle attività su usabilità, accessibilità, UX e UI

---

## Tecnologie

| Parte | Tecnologia |
|---|---|
| Interfaccia | HTML5, CSS3, jQuery, Bootstrap |
| Server | PHP |
| Database | MySQL / MariaDB |
| Ambiente locale | XAMPP |
| User test | Browser Ego Lite (agente AI con cursore visibile) + test a coppie con gli studenti |

## Requisiti

- [XAMPP](https://www.apachefriends.org/) con Apache, PHP e MySQL attivi
- Un browser aggiornato (anche da smartphone)
- Per gli user test guidati dall'AI: Ego Lite

---

## Installazione

1. Scarica o clona il repository nella cartella `htdocs` di XAMPP:
   ```
   C:\xampp\htdocs\analisi-siti-web
   ```
2. Avvia **Apache** e **MySQL** dal pannello di controllo di XAMPP.
3. Apri phpMyAdmin (`http://localhost/phpmyadmin`) e importa lo script SQL del database (cartella e nome del file sono indicati in [AGENTS.md](AGENTS.md)).
4. Copia il file di configurazione d'esempio e inserisci i dati di connessione al database. **Non caricare mai su GitHub il file con le credenziali.**

## Avvio

Apri nel browser:

```
http://localhost/analisi-siti-web
```

Per provarlo da smartphone, collega il telefono alla stessa rete Wi-Fi e usa l'indirizzo IP del computer al posto di `localhost`.

## Test

```
php tests/run.php
```

> I comandi definitivi vengono aggiornati alla fine del Passo 0 del [PIANO.md](PIANO.md).

---

## Documenti del progetto

| File | Contenuto |
|---|---|
| [AGENTS.md](AGENTS.md) | Regole di lavoro per l'agente AI: stack, struttura, convenzioni, sicurezza |
| [PIANO.md](PIANO.md) | Passi di sviluppo dell'MVP, test e stato di avanzamento |
| [DECISIONI.md](DECISIONI.md) | Registro delle decisioni: cosa abbiamo scelto, perché e cosa abbiamo scartato |

## User test

Ogni passo del piano si verifica in due modi:

1. **Con Ego Lite**: l'agente AI esegue lo scenario muovendo il cursore in modo visibile e il gruppo osserva.
2. **A coppie**: due studenti esplorano insieme la pagina e commentano ad alta voce. Un terzo osserva e annota esitazioni, tempi e blocchi.

Ego Lite si usa con un **profilo dedicato al progetto**, senza account personali, solo su `localhost` e sulle pagine di prova.

---

## Privacy e sicurezza

- Nessun dato personale reale: gli studenti usano solo un **nome fittizio**.
- Nessuna password o chiave nel codice.
- Le pagine analizzate restano dentro l'app solo per l'attività didattica.

## Licenza

Da definire.
