# Demo Ego Lite — sessione `AgenteAI`

Questa demo mostra come un agente AI può usare l'editor visuale per migliorare una pagina locale e come le azioni vengono registrate nelle metriche.

## Obiettivo

- Aprire una pagina locale con problemi di usabilità.
- Correggere gli elementi con l'editor (senza scrivere codice).
- Registrare la sessione con lo pseudonimo `AgenteAI`.
- Confrontare i dati con una sessione manuale di studenti.

## Prerequisiti

- XAMPP avviato (Apache + MySQL).
- Progetto in `http://localhost/analisi-siti-web/`.
- Database importato da `sql/schema.sql`.
- Pagina demo locale: `http://localhost/analisi-siti-web/pagine-prova/demo-agente.html`.

La pagina demo contiene volutamente problemi: testo con contrasto basso, carattere piccolo, bottone piccolo e immagine da riposizionare.

## Procedura (Ego Lite, cursore visibile)

1. Apri `http://localhost/analisi-siti-web/`.
2. Inserisci pseudonimo `AgenteAI` e URL `http://localhost/analisi-siti-web/pagine-prova/demo-agente.html`.
3. Premi **Inizia**: si apre l'editor con l'anteprima locale.
4. Seleziona il testo poco leggibile.
5. Aumenta la dimensione del carattere (es. 20 px) e correggi il contrasto cambiando colore testo/sfondo.
6. Seleziona il bottone **Iscriviti** e aumenta la dimensione (minimo 44 px).
7. Seleziona l'immagine e spostala con drag and drop (oppure con i pulsanti freccia).
8. Correggi un elemento poco usabile: per esempio porta il testo a contrasto sufficiente e dimensione leggibile.
9. Controlla il cruscotto: devono comparire eventi, punteggi e grafici.
10. Scarica i 4 export (CSV Excel, CSV Python, JSON, notebook Colab `.ipynb`).

## Dati da osservare

- **Efficacia**: le modifiche completate aumentano il punteggio.
- **Efficienza**: tempo e numero di passaggi.
- **Errori**: azioni non valide/annullate.
- **Apprendibilità**: quanto tempo serve al primo successo.
- **Frustrazione**: segnali come ripetizioni o annullamenti.
- **Accessibilità**: avvisi di contrasto/target e uso alternative a mouse.

La sessione `AgenteAI` è distinta nei dati perché il campo `pseudonimo` vale `AgenteAI` e compare in CSV/JSON/export.

## Confronto con sessione manuale

1. Ripeti la stessa procedura con uno pseudonimo studente (es. `CoppiaA`).
2. Esporta entrambe le sessioni.
3. Confronta nel CSV/JSON o in Colab: apri il notebook `.ipynb` di una sessione con *File → Carica notebook*, esegui tutto e, quando richiesto, carica insieme i JSON delle due sessioni:
   - numero eventi e tempo;
   - errori/annullamenti;
   - punteggio accessibilità dopo le correzioni;
   - differenze tra azioni dell'agente e azioni manuali.

## Mobile 360 px

- Aprire la stessa sessione su viewport stretta.
- Controllare che anteprima, controlli, cruscotto e pulsanti export siano raggiungibili.
- I target touch devono restare almeno 44 px.

## Nota

La demo automatizzata di verifica può essere eseguita anche con browser headless/CDP (stessi passaggi, senza cursore visibile). Per la dimostrazione in classe usare Ego Lite con cursore visibile.
