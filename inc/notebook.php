<?php
declare(strict_types=1);

require_once __DIR__ . '/metriche.php';

// Notebook .ipynb per Google Colab: azioni, segnali di comportamento e confronto tra sessioni.
// Il notebook non misura emozioni: mostra solo segnali ricavati dagli eventi registrati.

function notebook_soglie(): array
{
    // Stesse soglie usate da calcola_metriche(), più la pausa lunga usata solo nel notebook.
    return [
        'SOGLIA_RITORNI' => 4,
        'SOGLIA_PERMANENZA_S' => 600,
        'SOGLIA_PAUSA_S' => 60,
        'SOGLIA_SPOSTAMENTI' => 8,
        'SOGLIA_ANNULLAMENTI' => 3,
    ];
}

function notebook_righe(string $testo): array
{
    $testo = str_replace("\r\n", "\n", trim($testo, "\n"));
    $righe = explode("\n", $testo);
    $ultima = count($righe) - 1;

    foreach ($righe as $indice => $riga) {
        if ($indice < $ultima) {
            $righe[$indice] = $riga . "\n";
        }
    }

    return $righe;
}

function notebook_cella_testo(string $id, string $testo): array
{
    return [
        'cell_type' => 'markdown',
        'id' => $id,
        'metadata' => new stdClass(),
        'source' => notebook_righe($testo),
    ];
}

function notebook_cella_codice(string $id, string $codice): array
{
    return [
        'cell_type' => 'code',
        'execution_count' => null,
        'id' => $id,
        'metadata' => new stdClass(),
        'outputs' => [],
        'source' => notebook_righe($codice),
    ];
}

// Valore Python sicuro: le stringhe JSON (senza barre escape) sono valide anche in Python.
function notebook_valore_python(mixed $valore): string
{
    if (is_int($valore)) {
        return (string) $valore;
    }

    return json_encode((string) $valore, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function notebook_dizionario_python(array $voci): string
{
    $righe = [];
    foreach ($voci as $chiave => $valore) {
        $righe[] = '    ' . notebook_valore_python((string) $chiave) . ': ' . notebook_valore_python($valore) . ',';
    }

    return "{\n" . implode("\n", $righe) . "\n}";
}

function notebook_lista_python(array $voci): string
{
    return '[' . implode(', ', array_map('notebook_valore_python', array_values($voci))) . ']';
}

function notebook_codice_impostazioni(array $sessione): string
{
    $base = export_nome_base($sessione);
    $righe = [
        '# Impostazioni generate dall\'app: di solito non serve cambiarle.',
        'FILE_SESSIONE = ' . notebook_valore_python($base . '.json'),
        'CSV_SESSIONE = ' . notebook_valore_python($base . '-python.csv'),
        'ID_SESSIONE = ' . (int) ($sessione['id'] ?? 0),
        'PSEUDONIMO_SESSIONE = ' . notebook_valore_python((string) ($sessione['pseudonimo'] ?? '')),
        '',
        '# Soglie dei segnali di comportamento (le stesse del cruscotto dell\'app).',
    ];

    foreach (notebook_soglie() as $nome => $valore) {
        $righe[] = $nome . ' = ' . $valore;
    }

    $etichette = metriche_etichette_tipi() + [
        'salva_pagina' => 'Salvataggio pagina',
        'apri_versione' => 'Apertura versione',
    ];
    $righe[] = '';
    $righe[] = 'TIPI_AZIONE = ' . notebook_lista_python(metriche_tipi_azione());
    $righe[] = 'ETICHETTE_TIPI = ' . notebook_dizionario_python($etichette);
    $righe[] = 'ETICHETTE_PARAMETRI = ' . notebook_dizionario_python([
        'efficacia' => 'Efficacia',
        'efficienza' => 'Efficienza',
        'errori' => 'Errori',
        'apprendibilita' => 'Apprendibilità',
        'frustrazione' => 'Frustrazione',
        'accessibilita' => 'Accessibilità',
    ]);

    return implode("\n", $righe);
}

function notebook_testo_introduzione(array $sessione): string
{
    $pseudonimo = (string) ($sessione['pseudonimo'] ?? '');
    $id = (int) ($sessione['id'] ?? 0);
    $nomeJson = export_nome_base($sessione) . '.json';

    return <<<MD
# Analisi di usabilità — sessione {$pseudonimo} (ID {$id})

Notebook generato dall'app *Analizzatore di usabilità web per la scuola*.

**Come si usa in Google Colab**
1. Scarica dall'app anche il file **JSON completo** della sessione (`{$nomeJson}`).
2. Esegui le celle in ordine con *Runtime → Esegui tutto*.
3. Quando compare il pulsante *Scegli file*, carica il JSON. Per **confrontare più sessioni** (per esempio una coppia di studenti e `AgenteAI`) seleziona insieme tutti i file JSON delle sessioni.

Se hai solo il file CSV per Python, caricalo al posto del JSON: vedrai azioni e segnali, ma non i punteggi dei sei parametri.

I dati contengono solo pseudonimi di sessione: nessun dato personale.
MD;
}

function notebook_codice_librerie(): string
{
    return <<<'PY'
import json
from pathlib import Path

import matplotlib.pyplot as plt
import pandas as pd
from IPython.display import display
from matplotlib.ticker import MaxNLocator

pd.set_option("display.max_colwidth", 80)
plt.rcParams["figure.dpi"] = 100
PY;
}

function notebook_codice_caricamento(): string
{
    return <<<'PY'
def file_json_presenti():
    return sorted(Path(".").glob("sessione-*.json"))


# In Colab, se i file non sono ancora stati caricati, si apre la finestra per sceglierli.
if not file_json_presenti() and not Path(CSV_SESSIONE).exists():
    try:
        from google.colab import files

        print("Carica il JSON di questa sessione (puoi sceglierne più di uno per il confronto).")
        files.upload()
    except ImportError:
        print("Copia i file JSON della sessione nella stessa cartella del notebook.")


def leggi_json(percorso):
    with open(percorso, "r", encoding="utf-8") as file:
        return json.load(file)


sessioni = []
id_letti = set()
for percorso in file_json_presenti():
    try:
        dati = leggi_json(percorso)
    except (ValueError, OSError):
        print("File non leggibile, lo salto:", percorso.name)
        continue
    if not isinstance(dati, dict) or "sessione" not in dati or "eventi" not in dati:
        continue
    id_sessione = dati["sessione"].get("id")
    # Colab rinomina i file caricati due volte: si tiene una sola copia per sessione.
    if id_sessione in id_letti:
        continue
    id_letti.add(id_sessione)
    sessioni.append(dati)

if not sessioni and Path(CSV_SESSIONE).exists():
    tabella_csv = pd.read_csv(CSV_SESSIONE).fillna("")
    sessioni.append({
        "sessione": {"id": ID_SESSIONE, "pseudonimo": PSEUDONIMO_SESSIONE, "url": "", "creato_il": None},
        "eventi": [
            {
                "id": riga["evento_id"],
                "tipo": riga["tipo"],
                "target": riga["target"],
                "valore": riga["valore"],
                "esito": riga["esito"],
                "ora": riga["ora"],
            }
            for riga in tabella_csv.to_dict(orient="records")
        ],
        "metriche": {},
    })
    print("Uso il CSV: i punteggi dei sei parametri non sono disponibili.")

if not sessioni:
    raise FileNotFoundError(
        "Nessuna sessione trovata: carica il file " + FILE_SESSIONE + " e riesegui questa cella."
    )

# La sessione di questo notebook viene per prima, le altre in ordine di ID.
sessioni.sort(key=lambda dati: (dati["sessione"].get("id") != ID_SESSIONE, dati["sessione"].get("id") or 0))


def nome_sessione(sessione):
    return f"{sessione.get('pseudonimo', '?')} (ID {sessione.get('id', '?')})"


ordine_sessioni = [nome_sessione(dati["sessione"]) for dati in sessioni]
print("Sessioni caricate:")
for dati in sessioni:
    print(f"- {nome_sessione(dati['sessione'])}: {len(dati['eventi'])} eventi")
PY;
}

function notebook_codice_eventi(): string
{
    return <<<'PY'
def decodifica_valore(valore):
    if isinstance(valore, dict):
        return valore
    if isinstance(valore, str) and valore.strip().startswith("{"):
        try:
            return json.loads(valore)
        except ValueError:
            return {}
    return {}


righe = []
inizi = {}
for dati in sessioni:
    sessione = dati["sessione"]
    nome = nome_sessione(sessione)
    inizi[nome] = pd.to_datetime(sessione.get("creato_il"), errors="coerce")
    for evento in dati["eventi"]:
        dettagli = decodifica_valore(evento.get("valore"))
        avvisi = dettagli.get("avvisi") or []
        righe.append({
            "sessione": nome,
            "evento_id": evento.get("id"),
            "ora": evento.get("ora"),
            "tipo": evento.get("tipo") or "",
            "azione": ETICHETTE_TIPI.get(evento.get("tipo") or "", evento.get("tipo") or ""),
            "elemento": dettagli.get("elemento", ""),
            "target": evento.get("target") or "",
            "esito": evento.get("esito") or "ok",
            "avvisi": ", ".join(str(avviso) for avviso in avvisi) if isinstance(avvisi, list) else str(avvisi),
        })

colonne = ["sessione", "evento_id", "ora", "tipo", "azione", "elemento", "target", "esito", "avvisi"]
eventi = pd.DataFrame(righe, columns=colonne)
eventi["ora"] = pd.to_datetime(eventi["ora"], errors="coerce")
eventi["sessione"] = pd.Categorical(eventi["sessione"], categories=ordine_sessioni, ordered=True)
eventi = eventi.sort_values(["sessione", "ora", "evento_id"]).reset_index(drop=True)

# Tempo dall'inizio della sessione e pausa rispetto all'azione precedente (in secondi).
eventi["secondi_da_inizio"] = 0.0
eventi["pausa_prima_s"] = 0.0
for nome, gruppo in eventi.groupby("sessione", observed=True):
    ore = gruppo["ora"]
    partenza = inizi.get(nome)
    if partenza is None or pd.isna(partenza):
        partenza = ore.min()
    da_inizio = (ore - partenza).dt.total_seconds()
    eventi.loc[gruppo.index, "secondi_da_inizio"] = da_inizio
    eventi.loc[gruppo.index, "pausa_prima_s"] = da_inizio.diff().fillna(da_inizio.iloc[0])

print("Eventi totali:", len(eventi))
display(eventi[["sessione", "ora", "azione", "elemento", "esito", "avvisi", "pausa_prima_s"]])
PY;
}

function notebook_codice_azioni(): string
{
    return <<<'PY'
if eventi.empty:
    print("Nessun evento registrato: non ci sono azioni da mostrare.")
else:
    azioni_per_tipo = pd.crosstab(eventi["azione"], eventi["sessione"])
    azioni_per_tipo.plot(kind="bar", figsize=(10, 4), rot=20)
    plt.ylabel("Numero di azioni")
    plt.gca().yaxis.set_major_locator(MaxNLocator(integer=True))
    plt.title("Azioni registrate per tipo")
    plt.tight_layout()
    plt.show()

    etichette_esiti = {"ok": "Riuscite", "parziale": "Con avviso", "errore": "Errori", "annullato": "Annullate"}
    esiti = pd.crosstab(eventi["esito"].map(lambda esito: etichette_esiti.get(esito, esito)), eventi["sessione"])
    esiti.plot(kind="bar", figsize=(8, 4), rot=0, color=["#1d4ed8", "#b45309", "#b91c1c", "#6b7280"][: len(esiti.columns)])
    plt.ylabel("Numero di azioni")
    plt.gca().yaxis.set_major_locator(MaxNLocator(integer=True))
    plt.title("Esiti delle azioni")
    plt.tight_layout()
    plt.show()
PY;
}

function notebook_testo_comportamenti(): string
{
    return <<<'MD'
## Comportamenti e segnali di frustrazione

L'app **non misura emozioni**: niente telecamera, voce o dati biometrici. Qui ci sono solo **segnali di comportamento** ricavati dagli eventi, che *possono* indicare difficoltà o frustrazione:

| Segnale | Come si calcola |
|---|---|
| Errori | azioni con esito `errore` (valori non validi, tentativi falliti) |
| Annullamenti | azioni con esito `annullato` (es. "Ripristina posizione") |
| Avvisi di accessibilità | modifiche con esito `parziale` (contrasto o target troppo piccoli) |
| Elementi rivisitati | elementi modificati almeno `SOGLIA_RITORNI` volte |
| Pause lunghe | pause di almeno `SOGLIA_PAUSA_S` secondi tra due azioni |
| Sessione lunga | durata di almeno `SOGLIA_PERMANENZA_S` secondi |
| Layout instabile | almeno `SOGLIA_SPOSTAMENTI` spostamenti/ridimensionamenti o `SOGLIA_ANNULLAMENTI` annullamenti |

Questi numeri vanno **confrontati con le osservazioni** e con quello che dicono gli studenti (e con il questionario SUS, che resta esterno all'app).
MD;
}

function notebook_codice_segnali(): string
{
    return <<<'PY'
def durata_sessione(dati, gruppo):
    durata = (dati.get("metriche") or {}).get("durata_secondi")
    if durata is not None:
        return float(durata)
    return float(gruppo["secondi_da_inizio"].max()) if not gruppo.empty else 0.0


def elementi_rivisitati(gruppo):
    azioni = gruppo[gruppo["tipo"].isin(TIPI_AZIONE) & (gruppo["target"] != "")]
    conteggi = azioni["target"].value_counts()
    return set(conteggi[conteggi >= SOGLIA_RITORNI].index)


righe_segnali = []
rivisitati_per_sessione = {}
for dati in sessioni:
    nome = nome_sessione(dati["sessione"])
    gruppo = eventi[eventi["sessione"] == nome]
    rivisitati = elementi_rivisitati(gruppo)
    rivisitati_per_sessione[nome] = rivisitati
    durata = durata_sessione(dati, gruppo)
    annullamenti = int((gruppo["esito"] == "annullato").sum())
    spostamenti = int(gruppo["tipo"].isin(["drag", "resize"]).sum())
    frustrazione = ((dati.get("metriche") or {}).get("parametri") or {}).get("frustrazione") or {}
    righe_segnali.append({
        "sessione": nome,
        "Errori": int((gruppo["esito"] == "errore").sum()),
        "Annullamenti": annullamenti,
        "Avvisi accessibilità": int((gruppo["esito"] == "parziale").sum()),
        "Elementi rivisitati": len(rivisitati),
        "Pause lunghe": int((gruppo["pausa_prima_s"] >= SOGLIA_PAUSA_S).sum()),
        "Durata (min)": round(durata / 60, 1),
        "Sessione lunga": "sì" if durata >= SOGLIA_PERMANENZA_S else "no",
        "Layout instabile": "sì" if spostamenti >= SOGLIA_SPOSTAMENTI or annullamenti >= SOGLIA_ANNULLAMENTI else "no",
        # Senza eventi l'app non ha dati: il livello non va mostrato come "alto".
        "Livello frustrazione (0-100)": None
        if frustrazione.get("stato") == "nessun_dato"
        else (frustrazione.get("dettagli") or {}).get("livello_frustrazione"),
        "Giudizio dell'app": frustrazione.get("stato_etichetta", ""),
    })

segnali = pd.DataFrame(righe_segnali).set_index("sessione")
display(segnali)

conteggi_segnali = segnali[["Errori", "Annullamenti", "Avvisi accessibilità", "Elementi rivisitati", "Pause lunghe"]]
conteggi_segnali.T.plot(kind="bar", figsize=(10, 4), rot=0)
plt.ylabel("Numero")
plt.gca().yaxis.set_major_locator(MaxNLocator(integer=True))
plt.title("Segnali di comportamento per sessione")
plt.tight_layout()
plt.show()
PY;
}

function notebook_codice_linea_tempo(): string
{
    return <<<'PY'
# Linea del tempo: ogni punto è un'azione; le fasce grigie sono le pause lunghe.
CATEGORIE = [
    ("Azione riuscita", "#1d4ed8", "o"),
    ("Avviso accessibilità", "#b45309", "s"),
    ("Annullamento", "#6b7280", "X"),
    ("Errore", "#b91c1c", "X"),
    ("Elemento rivisitato", "#7c3aed", "D"),
]


def categoria_evento(riga):
    if riga["esito"] == "errore":
        return "Errore"
    if riga["esito"] == "annullato":
        return "Annullamento"
    if riga["esito"] == "parziale":
        return "Avviso accessibilità"
    return "Azione riuscita"


if eventi.empty:
    print("Nessun evento: la linea del tempo è vuota.")
else:
    figura, assi = plt.subplots(len(ordine_sessioni), 1, figsize=(11, 2.6 * len(ordine_sessioni)), squeeze=False)
    for asse, nome in zip(assi[:, 0], ordine_sessioni):
        gruppo = eventi[eventi["sessione"] == nome].copy()
        gruppo["minuti"] = gruppo["secondi_da_inizio"] / 60
        gruppo["categoria"] = gruppo.apply(categoria_evento, axis=1)
        rivisitati = gruppo[gruppo["target"].isin(rivisitati_per_sessione.get(nome, set()))]

        for _, riga in gruppo[gruppo["pausa_prima_s"] >= SOGLIA_PAUSA_S].iterrows():
            asse.axvspan(riga["minuti"] - riga["pausa_prima_s"] / 60, riga["minuti"], color="#e5e7eb", zorder=0)

        for livello, (categoria, colore, marcatore) in enumerate(CATEGORIE):
            punti = rivisitati if categoria == "Elemento rivisitato" else gruppo[gruppo["categoria"] == categoria]
            asse.scatter(punti["minuti"], [livello] * len(punti), color=colore, marker=marcatore, s=45, label=categoria, zorder=2)

        asse.set_yticks(range(len(CATEGORIE)))
        asse.set_yticklabels([categoria for categoria, _, _ in CATEGORIE])
        asse.set_xlabel("Minuti dall'inizio della sessione")
        asse.set_title(nome)
        asse.grid(axis="x", alpha=0.3)
        asse.set_ylim(-0.6, len(CATEGORIE) - 0.4)
        asse.set_xlim(left=0)

    plt.tight_layout()
    plt.show()
PY;
}

function notebook_codice_frustrazione(): string
{
    return <<<'PY'
# Livello di frustrazione stimato dall'app (0 = nessun segnale, 100 = molti segnali).
livelli = segnali["Livello frustrazione (0-100)"].dropna()
if livelli.empty:
    print("Livello stimato non disponibile: servono i file JSON di sessioni con almeno un evento.")
else:
    colori = ["#15803d" if valore <= 25 else "#b45309" if valore <= 60 else "#b91c1c" for valore in livelli]
    plt.figure(figsize=(8, 3 + 0.3 * len(livelli)))
    plt.barh(livelli.index.astype(str), livelli.values, color=colori)
    plt.axvline(25, color="#6b7280", linestyle="--", linewidth=1)
    plt.axvline(60, color="#6b7280", linestyle="--", linewidth=1)
    plt.xlim(0, 100)
    plt.xlabel("Livello stimato dai segnali (fino a 25 basso, fino a 60 medio, oltre alto)")
    plt.title("Segnali di frustrazione: livello stimato")
    plt.gca().invert_yaxis()
    plt.tight_layout()
    plt.show()
PY;
}

function notebook_codice_parametri(): string
{
    return <<<'PY'
righe_parametri = []
for dati in sessioni:
    parametri = (dati.get("metriche") or {}).get("parametri") or {}
    for chiave, etichetta in ETICHETTE_PARAMETRI.items():
        if chiave in parametri:
            righe_parametri.append({
                "sessione": nome_sessione(dati["sessione"]),
                "parametro": etichetta,
                "punteggio": parametri[chiave].get("punteggio", 0),
                "giudizio": parametri[chiave].get("stato_etichetta", ""),
                "riassunto": parametri[chiave].get("riassunto", ""),
            })

if not righe_parametri:
    print("Punteggi non disponibili: carica il file JSON della sessione.")
else:
    tabella_parametri = pd.DataFrame(righe_parametri)
    display(tabella_parametri)

    punteggi = tabella_parametri.pivot(index="parametro", columns="sessione", values="punteggio")
    punteggi = punteggi.reindex([etichetta for etichetta in ETICHETTE_PARAMETRI.values() if etichetta in punteggi.index])
    punteggi = punteggi[[nome for nome in ordine_sessioni if nome in punteggi.columns]]
    punteggi.plot(kind="bar", figsize=(10, 4), rot=20)
    plt.ylim(0, 100)
    plt.ylabel("Punteggio (0-100, più alto è meglio)")
    plt.title("Parametri di usabilità")
    plt.tight_layout()
    plt.show()
PY;
}

function notebook_codice_confronto(): string
{
    return <<<'PY'
righe_riepilogo = []
for dati in sessioni:
    nome = nome_sessione(dati["sessione"])
    gruppo = eventi[eventi["sessione"] == nome]
    parametri = (dati.get("metriche") or {}).get("parametri") or {}
    riga = {
        "sessione": nome,
        "Eventi": len(gruppo),
        "Modifiche": int(gruppo["tipo"].isin(TIPI_AZIONE).sum()),
    }
    for chiave, etichetta in ETICHETTE_PARAMETRI.items():
        riga["Punteggio " + etichetta] = parametri.get(chiave, {}).get("punteggio")
    righe_riepilogo.append(riga)

riepilogo = pd.DataFrame(righe_riepilogo).set_index("sessione").join(segnali)
display(riepilogo)

riepilogo.to_csv("riepilogo-sessioni.csv")
print("Riepilogo salvato in riepilogo-sessioni.csv (lo trovi nel pannello File a sinistra).")

if len(sessioni) < 2:
    print("Per il confronto carica anche altri file JSON (per esempio la sessione AgenteAI) e riesegui il notebook.")
PY;
}

function notebook_testo_note(): string
{
    return <<<'MD'
## Note per l'analisi

- I punteggi dei sei parametri vanno da 0 (peggiore) a 100 (migliore); per la frustrazione il *livello stimato* va letto al contrario (più alto = più segnali).
- I segnali di comportamento non sono emozioni: una pausa lunga può voler dire difficoltà, ma anche che la coppia sta discutendo o leggendo le istruzioni.
- Il caricamento lento della pagina non viene misurato automaticamente.
- Il questionario SUS resta esterno all'app: confronta i suoi risultati con questi dati.
MD;
}

function notebook_celle(array $sessione): array
{
    return [
        notebook_cella_testo('introduzione', notebook_testo_introduzione($sessione)),
        notebook_cella_codice('impostazioni', notebook_codice_impostazioni($sessione)),
        notebook_cella_codice('librerie', notebook_codice_librerie()),
        notebook_cella_testo('titolo-caricamento', "## 1. Caricamento delle sessioni"),
        notebook_cella_codice('caricamento', notebook_codice_caricamento()),
        notebook_cella_testo('titolo-azioni', "## 2. Azioni registrate\n\nOgni riga è un'azione fatta nell'editor: tipo, elemento modificato, esito e pausa rispetto all'azione precedente."),
        notebook_cella_codice('eventi', notebook_codice_eventi()),
        notebook_cella_codice('grafici-azioni', notebook_codice_azioni()),
        notebook_cella_testo('titolo-comportamenti', notebook_testo_comportamenti()),
        notebook_cella_codice('segnali', notebook_codice_segnali()),
        notebook_cella_codice('linea-tempo', notebook_codice_linea_tempo()),
        notebook_cella_codice('frustrazione', notebook_codice_frustrazione()),
        notebook_cella_testo('titolo-parametri', "## 3. Parametri di usabilità\n\nI sei punteggi calcolati dall'app, con giudizio e riassunto."),
        notebook_cella_codice('parametri', notebook_codice_parametri()),
        notebook_cella_testo('titolo-confronto', "## 4. Confronto tra sessioni\n\nUna riga per sessione: azioni, segnali di comportamento e punteggi."),
        notebook_cella_codice('confronto', notebook_codice_confronto()),
        notebook_cella_testo('note', notebook_testo_note()),
    ];
}

function export_contenuto_notebook(array $sessione): string
{
    $notebook = [
        'cells' => notebook_celle($sessione),
        'metadata' => [
            'colab' => [
                'name' => export_nome_base($sessione) . '-colab.ipynb',
                'provenance' => [],
            ],
            'kernelspec' => [
                'display_name' => 'Python 3',
                'language' => 'python',
                'name' => 'python3',
            ],
            'language_info' => [
                'name' => 'python',
            ],
        ],
        'nbformat' => 4,
        'nbformat_minor' => 5,
    ];

    return json_encode($notebook, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
}
