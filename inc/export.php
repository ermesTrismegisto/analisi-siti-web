<?php
declare(strict_types=1);

require_once __DIR__ . '/metriche.php';
require_once __DIR__ . '/notebook.php';

function export_formati_validi(): array
{
    return ['csv_excel', 'csv_python', 'json', 'colab'];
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
        'colab' => $base . '-colab.ipynb',
        default => $base . '.txt',
    };
}

function export_content_type(string $formato): string
{
    return match ($formato) {
        'csv_excel', 'csv_python' => 'text/csv; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'colab' => 'application/x-ipynb+json; charset=utf-8',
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

function export_contenuto(array $sessione, array $eventi, array $metriche, string $formato): string
{
    return match ($formato) {
        'csv_excel' => export_contenuto_csv_excel($sessione, $eventi),
        'csv_python' => export_contenuto_csv_python($sessione, $eventi),
        'json' => export_contenuto_json($sessione, $eventi, $metriche),
        'colab' => export_contenuto_notebook($sessione),
        default => throw new InvalidArgumentException('Formato di export non valido.'),
    };
}
