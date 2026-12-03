# DECISIONI.md — Registro delle decisioni di progetto

Decisioni prese dal gruppo, con data, motivo e alternative scartate. Le decisioni si aggiornano solo dopo una discussione del gruppo.

| Data | Decisione | Motivo | Alternative scartate |
|---|---|---|---|
| 02/12/2026 | Useremo HTML5, CSS3, jQuery e Bootstrap per l'interfaccia e PHP con MySQL su XAMPP per il backend. | Serve un backend che salvi ogni azione degli studenti e produca il CSV; sono le tecnologie che studiamo in laboratorio e XAMPP funziona sui computer della scuola senza installazioni complesse. | Solo HTML/JavaScript senza backend, con salvataggio nel browser (i dati si perdono e non si possono raccogliere per la classe); framework come React o Laravel (troppo complessi per il nostro livello). |
| 02/12/2026 | Gli studenti modificano le pagine solo con barre, drag & drop e pulsanti (sposta, copia, taglia, incolla, cancella), mai scrivendo codice; ogni trascinamento ha anche un'alternativa con tocco o tastiera. | Gli utenti sono studenti di prima e seconda senza conoscenze di programmazione; devono concentrarsi su leggibilità, colori e ordine della pagina, non sulla sintassi. L'alternativa al trascinamento serve su smartphone e per l'accessibilità (WCAG 2.2, criterio 2.5.7). | Editor di codice HTML/CSS; strumenti per sviluppatori del browser. |
| 02/12/2026 | Nessun dato personale reale; ogni studente usa un nome fittizio scelto da lui; nessuna password o chiave nel codice. | Gli utenti sono minorenni; per analizzare l'usabilità non serve sapere chi sono. | Account con nome, cognome ed email; accesso con account Google della scuola. |
| 02/12/2026 | I dati si esportano in CSV con intestazioni di colonna in italiano. | Si apre con Excel o Fogli Google e permette di confrontare i dati oggettivi (tempi, ritorni, azioni) con ciò che gli studenti dicono nei test, perché i giudizi personali da soli possono essere poco affidabili. | Report PDF (non si può rielaborare); solo grafici dentro l'app. |
| 02/12/2026 | Gli user test si fanno con il browser Ego Lite, in cui l'agente AI muove il cursore in modo visibile, e con test a coppie tra studenti (co-scoperta). | Con Ego Lite tutto il gruppo vede passo per passo cosa fa l'agente; il test a coppie fa parlare gli studenti in modo naturale ed è meno intimidatorio del test da soli davanti a un adulto. Condizione: Ego Lite usa un profilo dedicato al progetto, senza account personali, solo su localhost e sulle pagine di prova. | Test automatici senza finestra visibile (la classe non vede nulla); test individuale con "pensiero ad alta voce". |
| — | *Da compilare dal gruppo.* | — | — |

## Da decidere
