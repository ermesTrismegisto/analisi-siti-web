<?php
declare(strict_types=1);

require_once __DIR__ . '/azioni.php';
require_once __DIR__ . '/segnali.php';

function intestazioni_csv(): array
{
    return [
        'pseudonimo',
        'url',
        'tipo_record',
        'azione',
        'elemento',
        'valore_prima',
        'valore_dopo',
        'dettaglio',
        'ora',
    ];
}

function riga_csv_azione(array $sessione, array $azione): array
{
    return [
        'pseudonimo' => (string) ($sessione['pseudonimo'] ?? ''),
        'url' => (string) ($sessione['url'] ?? ''),
        'tipo_record' => 'Azione',
        'azione' => (string) ($azione['tipo'] ?? ''),
        'elemento' => (string) ($azione['elemento'] ?? ''),
        'valore_prima' => (string) ($azione['valore_prima'] ?? ''),
        'valore_dopo' => (string) ($azione['valore_dopo'] ?? ''),
        'dettaglio' => (string) ($azione['dettaglio'] ?? ''),
        'ora' => (string) ($azione['ora'] ?? ''),
    ];
}

function riga_csv_segnale(array $sessione, array $segnale): array
{
    return [
        'pseudonimo' => (string) ($sessione['pseudonimo'] ?? ''),
        'url' => (string) ($sessione['url'] ?? ''),
        'tipo_record' => 'Segnale',
        'azione' => (string) ($segnale['tipo'] ?? ''),
        'elemento' => (string) ($segnale['elemento'] ?? ''),
        'valore_prima' => '',
        'valore_dopo' => (string) ($segnale['valore'] ?? ''),
        'dettaglio' => (string) ($segnale['dettaglio'] ?? ''),
        'ora' => (string) ($segnale['ora'] ?? ''),
    ];
}

function confronta_righe_csv(array $prima, array $dopo): int
{
    $confronto = strcmp($prima['ora'], $dopo['ora']);
    if ($confronto !== 0) {
        return $confronto;
    }

    $confronto = $prima['_record'] <=> $dopo['_record'];
    if ($confronto !== 0) {
        return $confronto;
    }

    return $prima['_ordine'] <=> $dopo['_ordine'];
}

function righe_csv_sessione(PDO $pdo, int $sessioneId): array
{
    $sessione = trova_sessione($pdo, $sessioneId);
    if ($sessione === null) {
        return [];
    }

    $righe = [];
    foreach (elenca_azioni_sessione($pdo, $sessioneId) as $azione) {
        $riga = riga_csv_azione($sessione, $azione);
        $riga['_ordine'] = (int) ($azione['id'] ?? 0);
        $riga['_record'] = 0;
        $righe[] = $riga;
    }

    foreach (elenca_segnali_sessione($pdo, $sessioneId) as $segnale) {
        $riga = riga_csv_segnale($sessione, $segnale);
        $riga['_ordine'] = (int) ($segnale['id'] ?? 0);
        $riga['_record'] = 1;
        $righe[] = $riga;
    }

    usort($righe, 'confronta_righe_csv');
    foreach ($righe as &$riga) {
        unset($riga['_ordine'], $riga['_record']);
    }
    unset($riga);

    return $righe;
}

function genera_csv(array $righe, ?array $intestazioni = null): string
{
    $intestazioni = $intestazioni ?? intestazioni_csv();
    $flusso = fopen('php://temp', 'r+');
    if ($flusso === false) {
        throw new RuntimeException('Non è stato possibile preparare il CSV.');
    }

    fputcsv($flusso, $intestazioni, ',', '"', '');
    foreach ($righe as $riga) {
        $campi = [];
        foreach ($intestazioni as $intestazione) {
            $campi[] = isset($riga[$intestazione]) ? (string) $riga[$intestazione] : '';
        }
        fputcsv($flusso, $campi, ',', '"', '');
    }

    rewind($flusso);
    $csv = stream_get_contents($flusso);
    fclose($flusso);

    if ($csv === false) {
        throw new RuntimeException('Non è stato possibile leggere il CSV.');
    }

    return $csv;
}

function csv_con_bom(string $csv): string
{
    return "\xEF\xBB\xBF" . $csv;
}

function pulisci_nome_file(string $nome): string
{
    $nome = strtr($nome, [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'Ç' => 'C', 'Ñ' => 'N',
    ]);

    $nome = preg_replace('/[^A-Za-z0-9_-]+/', '-', $nome) ?? '';

    return trim($nome, '-_');
}

function nome_file_csv(array $sessione): string
{
    $pseudonimo = pulisci_nome_file((string) ($sessione['pseudonimo'] ?? ''));
    if ($pseudonimo === '') {
        $pseudonimo = 'sessione';
    }

    $id = (int) ($sessione['id'] ?? 0);

    return 'report-' . $pseudonimo . '-' . $id . '.csv';
}
