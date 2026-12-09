<?php
declare(strict_types=1);

require_once __DIR__ . '/metriche.php';

function export_formati_validi(): array
{
    return ['csv_excel', 'csv_python', 'json', 'python'];
}

function export_pulisci_nome_file(string $nome): string
{
    $nome = preg_replace('/[^A-Za-z0-9_-]+/', '-', $nome) ?? '';
    $nome = trim($nome, '-_');

    return $nome !== '' ? strtolower($nome) : 'sessione';
}

function export_nome_base(array $sessione): string
{
    $id = (int) ($sessione['id'] ?? 0);
    $pseudonimo = export_pulisci_nome_file((string) ($sessione['pseudonimo'] ?? ''));

    return 'sessione-' . $pseudonimo . '-' . $id;
}

function export_nome_file(array $sessione, string $formato): string
{
    $base = export_nome_base($sessione);

    return match ($formato) {
        'csv_excel' => $base . '-excel.csv',
        'csv_python' => $base . '-python.csv',
        'json' => $base . '.json',
        'python' => $base . '-colab.py',
        default => $base . '.txt',
    };
}

function export_content_type(string $formato): string
{
    return match ($formato) {
        'csv_excel', 'csv_python' => 'text/csv; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'python' => 'text/x-python; charset=utf-8',
        default => 'application/octet-stream',
    };
}

function export_intestazioni_csv(): array
{
    return [
        'sessione_id',
        'pseudonimo',
        'url_sessione',
        'evento_id',
        'ora',
        'tipo',
        'target',
        'valore',
        'esito',
    ];
}

function export_righe_csv(array $sessione, array $eventi): array
{
    $righe = [];

    foreach ($eventi as $evento) {
        $righe[] = [
            'sessione_id' => (string) ($sessione['id'] ?? ''),
            'pseudonimo' => (string) ($sessione['pseudonimo'] ?? ''),
            'url_sessione' => (string) ($sessione['url'] ?? ''),
            'evento_id' => (string) ($evento['id'] ?? ''),
            'ora' => (string) ($evento['ora'] ?? ''),
            'tipo' => (string) ($evento['tipo'] ?? ''),
            'target' => (string) ($evento['target'] ?? ''),
            'valore' => (string) ($evento['valore'] ?? ''),
            'esito' => (string) ($evento['esito'] ?? ''),
        ];
    }

    return $righe;
}

function export_genera_csv(array $righe, array $intestazioni, string $delimitatore = ',', bool $bom = false): string
{
    $flusso = fopen('php://temp', 'r+');
    if ($flusso === false) {
        throw new RuntimeException('Non è stato possibile preparare il CSV.');
    }

    fputcsv($flusso, $intestazioni, $delimitatore, '"', '');
    foreach ($righe as $riga) {
        $campi = [];
        foreach ($intestazioni as $intestazione) {
            $campi[] = isset($riga[$intestazione]) ? (string) $riga[$intestazione] : '';
        }
        fputcsv($flusso, $campi, $delimitatore, '"', '');
    }

    rewind($flusso);
    $csv = stream_get_contents($flusso);
    fclose($flusso);

    if ($csv === false) {
        throw new RuntimeException('Non è stato possibile leggere il CSV.');
    }

    if ($bom) {
        return "\xEF\xBB\xBF" . $csv;
    }

    return $csv;
}

function export_contenuto_csv_excel(array $sessione, array $eventi): string
{
    return export_genera_csv(
        export_righe_csv($sessione, $eventi),
        export_intestazioni_csv(),
        ';',
        true
    );
}

function export_contenuto_csv_python(array $sessione, array $eventi): string
{
    return export_genera_csv(
        export_righe_csv($sessione, $eventi),
        export_intestazioni_csv(),
        ',',
        false
    );
}

function export_contenuto_json(array $sessione, array $eventi, array $metriche): string
{
    $dati = [
        'sessione' => [
            'id' => (int) ($sessione['id'] ?? 0),
            'pseudonimo' => (string) ($sessione['pseudonimo'] ?? ''),
            'url' => (string) ($sessione['url'] ?? ''),
            'creato_il' => (string) ($sessione['creato_il'] ?? ''),
        ],
        'eventi' => array_values(array_map(static function (array $evento): array {
            return [
                'id' => (int) ($evento['id'] ?? 0),
                'sessione_id' => (int) ($evento['sessione_id'] ?? 0),
                'tipo' => (string) ($evento['tipo'] ?? ''),
                'target' => (string) ($evento['target'] ?? ''),
                'valore' => $evento['valore'] ?? null,
                'esito' => (string) ($evento['esito'] ?? ''),
                'ora' => (string) ($evento['ora'] ?? ''),
            ];
        }, $eventi)),
        'metriche' => $metriche,
        'generato_il' => date('Y-m-d H:i:s'),
    ];

    return json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}

function export_contenuto_python(array $sessione): string
{
    $base = export_nome_base($sessione);
    $nomeJson = $base . '.json';
    $nomeCsv = $base . '-python.csv';
    $pseudonimo = addslashes((string) ($sessione['pseudonimo'] ?? ''));
    $id = (int) ($sessione['id'] ?? 0);

    return <<<PYTHON
# Analisi sessione {$pseudonimo} (ID {$id})
# Script generato dall'app "Analizzatore di usabilità web per la scuola".
# Uso in Google Colab:
# 1. Carica questo file .py oppure copia il codice in una cella.
# 2. Carica nella stessa cartella anche "{$nomeJson}" (consigliato) o "{$nomeCsv}".
# 3. Esegui la cella per vedere tabella e grafici.

import json
from pathlib import Path

import matplotlib.pyplot as plt
import pandas as pd

NOME_JSON = "{$nomeJson}"
NOME_CSV = "{$nomeCsv}"


def carica_dati():
    percorso_json = Path(NOME_JSON)
    if percorso_json.exists():
        with percorso_json.open("r", encoding="utf-8") as file:
            dati = json.load(file)
        eventi = pd.DataFrame(dati.get("eventi", []))
        parametri = dati.get("metriche", {}).get("parametri", {})
        return dati, eventi, parametri

    percorso_csv = Path(NOME_CSV)
    if percorso_csv.exists():
        eventi = pd.read_csv(percorso_csv)
        return {"sessione": {}, "eventi": eventi.to_dict(orient="records"), "metriche": {}}, eventi, {}

    raise FileNotFoundError(
        "Carica prima il file JSON o CSV della sessione nella stessa cartella."
    )


dati, eventi, parametri = carica_dati()
sessione = dati.get("sessione", {})

print("Sessione:", sessione.get("pseudonimo", ""), "(ID", sessione.get("id", ""), ")")
print("URL:", sessione.get("url", ""))
print("Numero eventi:", len(eventi))
print()
print(eventi)

# Grafico 1: punteggi dei sei parametri di usabilità.
if parametri:
    etichette = {
        "efficacia": "Efficacia",
        "efficienza": "Efficienza",
        "errori": "Errori",
        "apprendibilita": "Apprendibilità",
        "frustrazione": "Frustrazione",
        "accessibilita": "Accessibilità",
    }
    nomi = [etichette[chiave] for chiave in etichette if chiave in parametri]
    punteggi = [parametri[chiave].get("punteggio", 0) for chiave in etichette if chiave in parametri]

    plt.figure(figsize=(9, 4))
    plt.bar(nomi, punteggi, color="#1d4ed8")
    plt.ylim(0, 100)
    plt.ylabel("Punteggio (0-100)")
    plt.title("Parametri di usabilità")
    plt.xticks(rotation=20)
    plt.tight_layout()
    plt.show()

# Grafico 2: numero di eventi per tipo.
if not eventi.empty and "tipo" in eventi.columns:
    conteggio_tipi = eventi["tipo"].value_counts().sort_index()

    plt.figure(figsize=(9, 4))
    conteggio_tipi.plot(kind="bar", color="#0f766e")
    plt.ylabel("Numero di eventi")
    plt.title("Azioni registrate per tipo")
    plt.xticks(rotation=20)
    plt.tight_layout()
    plt.show()

# Grafico 3: esiti delle azioni.
if not eventi.empty and "esito" in eventi.columns:
    conteggio_esiti = eventi["esito"].value_counts()

    plt.figure(figsize=(6, 4))
    conteggio_esiti.plot(kind="bar", color="#b45309")
    plt.ylabel("Numero di eventi")
    plt.title("Esiti delle azioni")
    plt.xticks(rotation=0)
    plt.tight_layout()
    plt.show()
PYTHON;
}

function export_contenuto(array $sessione, array $eventi, array $metriche, string $formato): string
{
    return match ($formato) {
        'csv_excel' => export_contenuto_csv_excel($sessione, $eventi),
        'csv_python' => export_contenuto_csv_python($sessione, $eventi),
        'json' => export_contenuto_json($sessione, $eventi, $metriche),
        'python' => export_contenuto_python($sessione),
        default => throw new InvalidArgumentException('Formato di export non valido.'),
    };
}
