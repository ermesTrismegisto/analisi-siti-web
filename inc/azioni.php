<?php
declare(strict_types=1);

function crea_sessione(PDO $pdo, string $pseudonimo, string $url): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO sessioni (pseudonimo, url) VALUES (:pseudonimo, :url)'
    );
    $stmt->execute([
        ':pseudonimo' => trim($pseudonimo),
        ':url' => trim($url),
    ]);

    return (int) $pdo->lastInsertId();
}

function trova_sessione(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, pseudonimo, url, creato_il FROM sessioni WHERE id = :id'
    );
    $stmt->execute([':id' => $id]);
    $sessione = $stmt->fetch();

    return $sessione === false ? null : $sessione;
}

function elenca_azioni_sessione(PDO $pdo, int $sessioneId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, tipo, elemento, valore_prima, valore_dopo, dettaglio, ora
         FROM azioni
         WHERE sessione_id = :sessione_id
         ORDER BY ora, id'
    );
    $stmt->execute([':sessione_id' => $sessioneId]);

    return $stmt->fetchAll();
}

function salva_azione(
    PDO $pdo,
    int $sessioneId,
    string $tipo,
    string $elemento,
    ?string $valorePrima,
    ?string $valoreDopo,
    ?string $dettaglio = null
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO azioni
            (sessione_id, tipo, elemento, valore_prima, valore_dopo, dettaglio)
         VALUES
            (:sessione_id, :tipo, :elemento, :valore_prima, :valore_dopo, :dettaglio)'
    );
    $stmt->execute([
        ':sessione_id' => $sessioneId,
        ':tipo' => trim($tipo),
        ':elemento' => trim($elemento),
        ':valore_prima' => $valorePrima,
        ':valore_dopo' => $valoreDopo,
        ':dettaglio' => $dettaglio,
    ]);

    return (int) $pdo->lastInsertId();
}

function zone_spostamento(): array
{
    return ['Zona alta', 'Zona bassa'];
}

function elementi_spostabili(): array
{
    return ['immagine', 'bottone', 'video'];
}

function zona_spostamento_valida(string $zona): bool
{
    return in_array($zona, zone_spostamento(), true);
}

function elemento_spostabile_valido(string $elemento): bool
{
    return in_array($elemento, elementi_spostabili(), true);
}

function tipi_azione_validi(): array
{
    return ['font', 'bottone', 'colore', 'sposta', 'copia', 'taglia', 'incolla', 'cancella'];
}

function tipo_azione_valido(string $tipo): bool
{
    return in_array($tipo, tipi_azione_validi(), true);
}

function stato_appunti(): string
{
    return 'Appunti';
}

function stato_cancellato(): string
{
    return 'Cancellato';
}

function salva_spostamento(
    PDO $pdo,
    int $sessioneId,
    string $elemento,
    string $zonaPartenza,
    string $zonaArrivo
): int {
    if (!elemento_spostabile_valido($elemento)) {
        throw new InvalidArgumentException('Elemento da spostare non valido.');
    }

    if (!zona_spostamento_valida($zonaPartenza) || !zona_spostamento_valida($zonaArrivo)) {
        throw new InvalidArgumentException('Zona di spostamento non valida.');
    }

    if ($zonaPartenza === $zonaArrivo) {
        throw new InvalidArgumentException('La zona di arrivo deve essere diversa da quella di partenza.');
    }

    return salva_azione(
        $pdo,
        $sessioneId,
        'sposta',
        $elemento,
        $zonaPartenza,
        $zonaArrivo,
        'Spostato da ' . $zonaPartenza . ' a ' . $zonaArrivo
    );
}

function salva_copia(
    PDO $pdo,
    int $sessioneId,
    string $elemento,
    string $zonaOrigine
): int {
    if (!elemento_spostabile_valido($elemento)) {
        throw new InvalidArgumentException('L\'elemento da copiare non è valido. Usa immagine, bottone o video.');
    }

    if (!zona_spostamento_valida($zonaOrigine)) {
        throw new InvalidArgumentException('La zona di partenza non è valida.');
    }

    return salva_azione(
        $pdo,
        $sessioneId,
        'copia',
        $elemento,
        $zonaOrigine,
        stato_appunti(),
        'Copiato ' . $elemento . ' da ' . $zonaOrigine . ' negli appunti'
    );
}

function salva_taglio(
    PDO $pdo,
    int $sessioneId,
    string $elemento,
    string $zonaOrigine
): int {
    if (!elemento_spostabile_valido($elemento)) {
        throw new InvalidArgumentException('L\'elemento da tagliare non è valido. Usa immagine, bottone o video.');
    }

    if (!zona_spostamento_valida($zonaOrigine)) {
        throw new InvalidArgumentException('La zona di partenza non è valida.');
    }

    return salva_azione(
        $pdo,
        $sessioneId,
        'taglia',
        $elemento,
        $zonaOrigine,
        stato_appunti(),
        'Tagliato ' . $elemento . ' da ' . $zonaOrigine . ' negli appunti'
    );
}

function salva_incolla(
    PDO $pdo,
    int $sessioneId,
    string $elemento,
    string $zonaDestinazione
): int {
    if (!elemento_spostabile_valido($elemento)) {
        throw new InvalidArgumentException('L\'elemento da incollare non è valido. Usa immagine, bottone o video.');
    }

    if (!zona_spostamento_valida($zonaDestinazione)) {
        throw new InvalidArgumentException('La zona di destinazione non è valida.');
    }

    return salva_azione(
        $pdo,
        $sessioneId,
        'incolla',
        $elemento,
        stato_appunti(),
        $zonaDestinazione,
        'Incollato ' . $elemento . ' in ' . $zonaDestinazione
    );
}

function salva_cancellazione(
    PDO $pdo,
    int $sessioneId,
    string $elemento,
    string $zonaOrigine
): int {
    if (!elemento_spostabile_valido($elemento)) {
        throw new InvalidArgumentException('L\'elemento da cancellare non è valido. Usa immagine, bottone o video.');
    }

    if (!zona_spostamento_valida($zonaOrigine)) {
        throw new InvalidArgumentException('La zona dell\'elemento da cancellare non è valida.');
    }

    return salva_azione(
        $pdo,
        $sessioneId,
        'cancella',
        $elemento,
        $zonaOrigine,
        stato_cancellato(),
        'Cancellato ' . $elemento . ' da ' . $zonaOrigine
    );
}
