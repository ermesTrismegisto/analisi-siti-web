<?php
declare(strict_types=1);

// Calcolo dei sei parametri di usabilità a partire dalle sessioni e dagli eventi salvati.
// I punteggi vanno da 0 (peggiore) a 100 (migliore) per poterli confrontare nei grafici.

function metriche_tipi_modifica(): array
{
    return ['modifica_testo', 'modifica_colore', 'modifica_font', 'modifica_dimensione', 'drag', 'resize'];
}

function metriche_tipi_azione(): array
{
    return array_merge(['click', 'navigazione', 'compito'], metriche_tipi_modifica());
}

function metriche_tipi_aiuto(): array
{
    return ['aiuto', 'richiesta_aiuto'];
}

function metriche_etichette_tipi(): array
{
    return [
        'click' => 'Clic/tocco',
        'drag' => 'Spostamenti',
        'resize' => 'Ridimensionamenti',
        'modifica_testo' => 'Testo',
        'modifica_colore' => 'Colori',
        'modifica_font' => 'Carattere',
        'modifica_dimensione' => 'Dimensioni',
        'navigazione' => 'Navigazione',
        'errore' => 'Errori',
        'compito' => 'Compiti',
    ];
}

function metriche_arrotonda(float $valore): int
{
    return (int) max(0, min(100, round($valore)));
}

// 100 quando il valore è entro la soglia buona, 0 quando supera quella critica.
function metriche_lineare(float $valore, float $buono, float $cattivo): int
{
    if ($valore <= $buono) {
        return 100;
    }

    if ($valore >= $cattivo) {
        return 0;
    }

    return metriche_arrotonda(100 * (($cattivo - $valore) / max(0.0001, $cattivo - $buono)));
}

function metriche_istante(?string $data): ?int
{
    if ($data === null || trim($data) === '') {
        return null;
    }

    $istante = strtotime($data);
    return $istante === false ? null : $istante;
}

function metriche_secondi_tra(?string $inizio, ?string $fine): int
{
    $da = metriche_istante($inizio);
    $a = metriche_istante($fine);

    if ($da === null || $a === null) {
        return 0;
    }

    return max(0, $a - $da);
}

function metriche_formatta_secondi(int $secondi): string
{
    if ($secondi < 60) {
        return $secondi . ' s';
    }

    $minuti = intdiv($secondi, 60);
    $resto = $secondi % 60;

    if ($minuti < 60) {
        return $resto === 0 ? $minuti . ' min' : $minuti . ' min ' . $resto . ' s';
    }

    $ore = intdiv($minuti, 60);
    $minuti = $minuti % 60;
    return $minuti === 0 ? $ore . ' h' : $ore . ' h ' . $minuti . ' min';
}

function metriche_decodifica_valore(array $evento): array
{
    $valore = $evento['valore'] ?? null;
    if (!is_string($valore) || trim($valore) === '') {
        return [];
    }

    $dati = json_decode($valore, true);
    return is_array($dati) ? $dati : [];
}

function metriche_avvisi_evento(array $evento): array
{
    $dati = metriche_decodifica_valore($evento);
    $avvisi = $dati['avvisi'] ?? [];

    if (!is_array($avvisi)) {
        return [];
    }

    return array_values(array_filter($avvisi, 'is_string'));
}

function metriche_conta_esiti(array $eventi): array
{
    $conteggi = ['ok' => 0, 'parziale' => 0, 'errore' => 0, 'annullato' => 0];

    foreach ($eventi as $evento) {
        $esito = (string) ($evento['esito'] ?? 'ok');
        if (array_key_exists($esito, $conteggi)) {
            $conteggi[$esito]++;
        }
    }

    return $conteggi;
}

function metriche_conta_tipi(array $eventi): array
{
    $conteggi = array_fill_keys(array_keys(metriche_etichette_tipi()), 0);

    foreach ($eventi as $evento) {
        $tipo = (string) ($evento['tipo'] ?? '');
        if (array_key_exists($tipo, $conteggi)) {
            $conteggi[$tipo]++;
        }
    }

    return $conteggi;
}

function metriche_modifiche(array $eventi): array
{
    $tipi = metriche_tipi_modifica();

    return array_values(array_filter(
        $eventi,
        static fn (array $evento): bool => in_array((string) ($evento['tipo'] ?? ''), $tipi, true)
    ));
}

// Restituisce il primo successo (ok o parziale) e il numero di tentativi fatti per arrivarci.
function metriche_primo_successo(array $eventi): ?array
{
    $tipi = metriche_tipi_modifica();
    $tentativo = 0;

    foreach ($eventi as $indice => $evento) {
        if (!in_array((string) ($evento['tipo'] ?? ''), $tipi, true)) {
            continue;
        }

        $tentativo++;
        $esito = (string) ($evento['esito'] ?? 'ok');

        if ($esito === 'ok' || $esito === 'parziale') {
            return [
                'indice' => $indice,
                'tentativo' => $tentativo,
                'evento' => $evento,
            ];
        }
    }

    return null;
}

function metriche_target_ripetuti(array $eventi, int $soglia = 4): int
{
    $tipi = metriche_tipi_azione();
    $conteggi = [];

    foreach ($eventi as $evento) {
        if (!in_array((string) ($evento['tipo'] ?? ''), $tipi, true)) {
            continue;
        }

        $target = trim((string) ($evento['target'] ?? ''));
        if ($target === '') {
            continue;
        }

        $conteggi[$target] = ($conteggi[$target] ?? 0) + 1;
    }

    $ripetuti = 0;
    foreach ($conteggi as $conteggio) {
        if ($conteggio >= $soglia) {
            $ripetuti++;
        }
    }

    return $ripetuti;
}

function calcola_metriche(array $sessione, array $eventi): array
{
    $tipiModifica = metriche_tipi_modifica();
    $modifiche = metriche_modifiche($eventi);
    $totaleEventi = count($eventi);
    $esiti = metriche_conta_esiti($eventi);
    $conteggiTipi = metriche_conta_tipi($eventi);
    $creatoIl = isset($sessione['creato_il']) ? (string) $sessione['creato_il'] : null;
    $ultimoEvento = $totaleEventi > 0 ? $eventi[$totaleEventi - 1] : null;
    $durata = metriche_secondi_tra($creatoIl, $ultimoEvento['ora'] ?? null);

    $tentativi = count($modifiche);
    $esitiModifiche = metriche_conta_esiti($modifiche);
    $successiPieni = $esitiModifiche['ok'];
    $successiParziali = $esitiModifiche['parziale'];
    $successi = $successiPieni + $successiParziali;

    // Efficacia: le modifiche riuscite pesano 1, quelle parziali 0,5.
    if ($tentativi === 0) {
        $punteggioEfficacia = 0;
        $statoEfficacia = 'nessun_dato';
        $riassuntoEfficacia = 'Nessuna modifica registrata.';
    } else {
        $punteggioEfficacia = metriche_arrotonda(
            100 * (($successiPieni + (0.5 * $successiParziali)) / $tentativi)
        );

        if ($successi === 0) {
            $statoEfficacia = 'non_completato';
            $riassuntoEfficacia = 'Nessuna modifica completata su ' . $tentativi . ' tentativi.';
        } elseif ($successiPieni === $tentativi) {
            $statoEfficacia = 'completato';
            $riassuntoEfficacia = $successiPieni . ' modifiche completate su ' . $tentativi . '.';
        } else {
            $statoEfficacia = 'parziale';
            $riassuntoEfficacia = $successi . ' modifiche riuscite su ' . $tentativi
                . ' tentativi, con ' . ($tentativi - $successi) . ' non riuscite.';
        }
    }

    // Efficienza: tempo totale, tempo per azione e passaggi per ogni successo.
    $azioni = 0;
    foreach ($eventi as $evento) {
        if (in_array((string) ($evento['tipo'] ?? ''), metriche_tipi_azione(), true)) {
            $azioni++;
        }
    }

    $tempoMedioAzione = $azioni > 0 ? $durata / $azioni : 0;
    $passaggiPerSuccesso = $successi > 0 ? $totaleEventi / $successi : null;

    if ($azioni === 0) {
        $punteggioEfficienza = 0;
        $statoEfficienza = 'nessun_dato';
        $riassuntoEfficienza = 'Nessuna azione registrata.';
    } elseif ($successi === 0) {
        $punteggioEfficienza = 0;
        $statoEfficienza = 'non_valutabile';
        $riassuntoEfficienza = 'Ci sono azioni, ma nessuna modifica riuscita: l\'efficienza non è valutabile.';
    } else {
        $punteggioEfficienza = metriche_arrotonda((
            metriche_lineare($durata, 120, 900)
            + metriche_lineare($tempoMedioAzione, 10, 120)
            + metriche_lineare($passaggiPerSuccesso, 1.5, 8)
        ) / 3);

        if ($punteggioEfficienza >= 75) {
            $statoEfficienza = 'buona';
        } elseif ($punteggioEfficienza >= 50) {
            $statoEfficienza = 'media';
        } else {
            $statoEfficienza = 'bassa';
        }

        $riassuntoEfficienza = metriche_formatta_secondi($durata) . ' totali, '
            . $azioni . ' azioni e ' . $totaleEventi . ' passaggi; '
            . number_format($tempoMedioAzione, 1, ',', '.') . ' s per azione.';
    }

    // Errori: azioni fallite e annullamenti sul totale degli eventi.
    $problemi = $esiti['errore'] + $esiti['annullato'];
    $tassoErrori = $totaleEventi > 0 ? round(100 * $problemi / $totaleEventi, 1) : 0.0;
    $punteggioErrori = $totaleEventi > 0
        ? metriche_arrotonda(100 * (1 - ($problemi / $totaleEventi)))
        : 0;

    if ($totaleEventi === 0) {
        $statoErrori = 'nessun_dato';
        $riassuntoErrori = 'Nessun evento registrato.';
    } elseif ($problemi === 0) {
        $statoErrori = 'nessun_errore';
        $riassuntoErrori = 'Nessun errore e nessun annullamento.';
    } elseif ($tassoErrori <= 10) {
        $statoErrori = 'pochi_errori';
        $riassuntoErrori = $esiti['errore'] . ' errori e ' . $esiti['annullato'] . ' annullamenti su '
            . $totaleEventi . ' eventi.';
    } elseif ($tassoErrori <= 25) {
        $statoErrori = 'da_controllare';
        $riassuntoErrori = $esiti['errore'] . ' errori e ' . $esiti['annullato'] . ' annullamenti su '
            . $totaleEventi . ' eventi.';
    } else {
        $statoErrori = 'molti_errori';
        $riassuntoErrori = $esiti['errore'] . ' errori e ' . $esiti['annullato'] . ' annullamenti su '
            . $totaleEventi . ' eventi.';
    }

    // Apprendibilità/autonomia: tempo, tentativi ed errori prima del primo successo.
    $primoSuccesso = metriche_primo_successo($eventi);
    $richiesteAiuto = 0;
    foreach ($eventi as $evento) {
        if (in_array((string) ($evento['tipo'] ?? ''), metriche_tipi_aiuto(), true)) {
            $richiesteAiuto++;
        }
    }

    if ($primoSuccesso === null) {
        $punteggioApprendibilita = 0;
        $statoApprendibilita = $totaleEventi === 0 ? 'nessun_dato' : 'nessun_successo';
        $tempoPrimoSuccesso = null;
        $tentativiPrimoSuccesso = null;
        $erroriPrima = null;
        $riassuntoApprendibilita = $totaleEventi === 0
            ? 'Nessun evento registrato.'
            : 'Nessuna modifica riuscita: non c\'è ancora un primo successo.';
    } else {
        $indiceSuccesso = (int) $primoSuccesso['indice'];
        $tempoPrimoSuccesso = metriche_secondi_tra(
            $creatoIl,
            $primoSuccesso['evento']['ora'] ?? null
        );
        $tentativiPrimoSuccesso = (int) $primoSuccesso['tentativo'];
        $erroriPrima = 0;

        foreach (array_slice($eventi, 0, $indiceSuccesso) as $eventoPrecedente) {
            $esitoPrecedente = (string) ($eventoPrecedente['esito'] ?? 'ok');
            if ($esitoPrecedente === 'errore' || $esitoPrecedente === 'annullato') {
                $erroriPrima++;
            }
        }

        $punteggioApprendibilita = metriche_arrotonda((
            metriche_lineare($tentativiPrimoSuccesso, 1, 8)
            + metriche_lineare($erroriPrima, 0, 5)
            + metriche_lineare($tempoPrimoSuccesso, 30, 300)
        ) / 3 - ($richiesteAiuto * 20));

        if ($richiesteAiuto > 0 || $punteggioApprendibilita < 75) {
            $statoApprendibilita = $punteggioApprendibilita >= 40 ? 'con_qualche_aiuto' : 'da_guidare';
        } else {
            $statoApprendibilita = 'autonomo';
        }

        $riassuntoApprendibilita = 'Primo successo dopo '
            . metriche_formatta_secondi($tempoPrimoSuccesso) . ' e '
            . $tentativiPrimoSuccesso . ' tentativ' . ($tentativiPrimoSuccesso === 1 ? 'o' : 'i')
            . ($erroriPrima > 0 ? ', con ' . $erroriPrima . ' errori prima.' : ', senza errori prima.');
    }

    // Frustrazione: ritorni ripetuti, permanenza lunga e layout instabile.
    $ritorniRipetuti = metriche_target_ripetuti($eventi);
    $permanenzaLunga = $totaleEventi > 0 && $durata >= 600;
    $layoutInstabile = ($conteggiTipi['drag'] + $conteggiTipi['resize'] >= 8)
        || $esiti['annullato'] >= 3;
    $penalita = min(40, $ritorniRipetuti * 20)
        + ($permanenzaLunga ? 25 : 0)
        + ($layoutInstabile ? 20 : 0);
    $livelloFrustrazione = $totaleEventi > 0 ? min(100, $penalita) : 100;
    $punteggioFrustrazione = $totaleEventi > 0 ? max(0, 100 - $livelloFrustrazione) : 0;

    if ($totaleEventi === 0) {
        $statoFrustrazione = 'nessun_dato';
        $riassuntoFrustrazione = 'Nessun comportamento da analizzare.';
    } elseif ($livelloFrustrazione <= 25) {
        $statoFrustrazione = 'bassa';
        $riassuntoFrustrazione = 'Nessun segnale forte di frustrazione.';
    } elseif ($livelloFrustrazione <= 60) {
        $statoFrustrazione = 'media';
        $riassuntoFrustrazione = 'Alcuni segnali da osservare: '
            . $ritorniRipetuti . ' zone rivisitate, '
            . ($permanenzaLunga ? 'permanenza lunga' : 'tempo nella norma') . '.';
    } else {
        $statoFrustrazione = 'alta';
        $riassuntoFrustrazione = 'Molti segnali di frustrazione: '
            . $ritorniRipetuti . ' zone rivisitate, '
            . ($permanenzaLunga ? 'permanenza lunga' : 'tempo nella norma')
            . ($layoutInstabile ? ', layout instabile.' : '.');
    }

    // Accessibilità/leggibilità: avvisi di contrasto e target, testi sotto 16 px.
    $avvisiContrasto = 0;
    $avvisiTarget = 0;
    $fontPiccoli = 0;
    $usiAlternativa = 0;
    $modificheConProblemi = 0;

    foreach ($modifiche as $modifica) {
        $avvisi = metriche_avvisi_evento($modifica);
        $haProblema = false;

        if (in_array('contrasto', $avvisi, true)) {
            $avvisiContrasto++;
            $haProblema = true;
        }
        if (in_array('target', $avvisi, true)) {
            $avvisiTarget++;
            $haProblema = true;
        }

        $dati = metriche_decodifica_valore($modifica);
        $tipo = (string) ($modifica['tipo'] ?? '');

        if ($tipo === 'modifica_dimensione'
            && ($dati['proprieta'] ?? '') === 'testo'
            && (int) ($dati['dimensione'] ?? 0) < 16
        ) {
            $fontPiccoli++;
            $haProblema = true;
        }

        if ($tipo === 'drag' || $tipo === 'resize') {
            $metodo = (string) ($dati['metodo'] ?? '');
            if (in_array($metodo, ['pulsanti', 'controlli', 'tastiera', 'tocco'], true)) {
                $usiAlternativa++;
            }
        }

        if ($haProblema) {
            $modificheConProblemi++;
        }
    }

    if ($tentativi === 0) {
        $punteggioAccessibilita = 0;
        $statoAccessibilita = 'nessun_dato';
        $riassuntoAccessibilita = 'Nessuna modifica da controllare.';
    } else {
        $punteggioAccessibilita = metriche_arrotonda(
            100 * (1 - ($modificheConProblemi / $tentativi))
        );

        if ($punteggioAccessibilita >= 80) {
            $statoAccessibilita = 'buona';
        } elseif ($punteggioAccessibilita >= 50) {
            $statoAccessibilita = 'da_migliorare';
        } else {
            $statoAccessibilita = 'critica';
        }

        $riassuntoAccessibilita = $avvisiContrasto . ' avvisi di contrasto, '
            . $avvisiTarget . ' di target e ' . $fontPiccoli . ' testi sotto 16 px; '
            . $usiAlternativa . ' azioni con alternativa al mouse.';
    }

    $parametri = [
        'efficacia' => [
            'punteggio' => $punteggioEfficacia,
            'stato' => $statoEfficacia,
            'stato_etichetta' => metriche_etichetta_stato($statoEfficacia),
            'riassunto' => $riassuntoEfficacia,
            'dettagli' => [
                'tentativi' => $tentativi,
                'successi' => $successi,
                'successi_pieni' => $successiPieni,
                'successi_parziali' => $successiParziali,
            ],
        ],
        'efficienza' => [
            'punteggio' => $punteggioEfficienza,
            'stato' => $statoEfficienza,
            'stato_etichetta' => metriche_etichetta_stato($statoEfficienza),
            'riassunto' => $riassuntoEfficienza,
            'dettagli' => [
                'tempo_secondi' => $durata,
                'azioni' => $azioni,
                'passaggi' => $totaleEventi,
                'tempo_medio_azione_secondi' => round($tempoMedioAzione, 1),
                'passaggi_per_successo' => $passaggiPerSuccesso === null
                    ? null
                    : round($passaggiPerSuccesso, 1),
            ],
        ],
        'errori' => [
            'punteggio' => $punteggioErrori,
            'stato' => $statoErrori,
            'stato_etichetta' => metriche_etichetta_stato($statoErrori),
            'riassunto' => $riassuntoErrori,
            'dettagli' => [
                'errori' => $esiti['errore'],
                'annullamenti' => $esiti['annullato'],
                'parziali' => $esiti['parziale'],
                'tasso_percento' => $tassoErrori,
            ],
        ],
        'apprendibilita' => [
            'punteggio' => $punteggioApprendibilita,
            'stato' => $statoApprendibilita,
            'stato_etichetta' => metriche_etichetta_stato($statoApprendibilita),
            'riassunto' => $riassuntoApprendibilita,
            'dettagli' => [
                'tempo_primo_successo_secondi' => $tempoPrimoSuccesso,
                'tentativi_primo_successo' => $tentativiPrimoSuccesso,
                'errori_prima_del_successo' => $erroriPrima,
                'richieste_aiuto' => $richiesteAiuto,
            ],
        ],
        'frustrazione' => [
            'punteggio' => $punteggioFrustrazione,
            'stato' => $statoFrustrazione,
            'stato_etichetta' => metriche_etichetta_stato($statoFrustrazione),
            'riassunto' => $riassuntoFrustrazione,
            'dettagli' => [
                'livello_frustrazione' => $livelloFrustrazione,
                'ritorni_ripetuti' => $ritorniRipetuti,
                'permanenza_lunga' => $permanenzaLunga,
                'layout_instabile' => $layoutInstabile,
                'caricamento_lento' => false,
            ],
        ],
        'accessibilita' => [
            'punteggio' => $punteggioAccessibilita,
            'stato' => $statoAccessibilita,
            'stato_etichetta' => metriche_etichetta_stato($statoAccessibilita),
            'riassunto' => $riassuntoAccessibilita,
            'dettagli' => [
                'avvisi_contrasto' => $avvisiContrasto,
                'avvisi_target' => $avvisiTarget,
                'font_piccoli' => $fontPiccoli,
                'usi_alternativa' => $usiAlternativa,
                'modifiche_con_problemi' => $modificheConProblemi,
            ],
        ],
    ];

    $etichetteParametri = [
        'efficacia' => 'Efficacia',
        'efficienza' => 'Efficienza',
        'errori' => 'Errori',
        'apprendibilita' => 'Apprendibilità',
        'frustrazione' => 'Frustrazione',
        'accessibilita' => 'Accessibilità',
    ];

    $parametriGrafico = [];
    foreach ($etichetteParametri as $chiave => $etichetta) {
        $parametriGrafico[] = [
            'chiave' => $chiave,
            'etichetta' => $etichetta,
            'punteggio' => $parametri[$chiave]['punteggio'],
            'stato' => $parametri[$chiave]['stato'],
        ];
    }

    $etichetteEsiti = [
        'ok' => 'Riusciti',
        'parziale' => 'Parziali',
        'errore' => 'Errori',
        'annullato' => 'Annullati',
    ];
    $esitiGrafico = [];
    foreach ($etichetteEsiti as $chiave => $etichetta) {
        $esitiGrafico[] = [
            'chiave' => $chiave,
            'etichetta' => $etichetta,
            'valore' => $esiti[$chiave],
        ];
    }

    $etichetteTipi = metriche_etichette_tipi();
    $azioniGrafico = [];
    foreach ($etichetteTipi as $chiave => $etichetta) {
        $azioniGrafico[] = [
            'chiave' => $chiave,
            'etichetta' => $etichetta,
            'valore' => $conteggiTipi[$chiave],
        ];
    }

    return [
        'sessione' => [
            'id' => (int) ($sessione['id'] ?? 0),
            'pseudonimo' => (string) ($sessione['pseudonimo'] ?? ''),
            'url' => (string) ($sessione['url'] ?? ''),
            'creato_il' => $creatoIl,
        ],
        'totale_eventi' => $totaleEventi,
        'durata_secondi' => $durata,
        'parametri' => $parametri,
        'grafici' => [
            'parametri' => $parametriGrafico,
            'esiti' => $esitiGrafico,
            'azioni' => $azioniGrafico,
        ],
        'note' => [
            'I punteggi vanno da 0 (peggiore) a 100 (migliore).',
            'Il caricamento lento non viene misurato: non ci sono eventi di caricamento della pagina.',
            'Il questionario SUS resta esterno all\'applicazione.',
        ],
    ];
}

function metriche_etichetta_stato(string $stato): string
{
    $etichette = [
        'nessun_dato' => 'Nessun dato',
        'completato' => 'Completato',
        'parziale' => 'Parziale',
        'non_completato' => 'Non completato',
        'buona' => 'Buona',
        'media' => 'Media',
        'bassa' => 'Bassa',
        'non_valutabile' => 'Non valutabile',
        'nessun_errore' => 'Nessun errore',
        'pochi_errori' => 'Pochi errori',
        'da_controllare' => 'Da controllare',
        'molti_errori' => 'Molti errori',
        'nessun_successo' => 'Nessun successo',
        'autonomo' => 'Autonomo',
        'con_qualche_aiuto' => 'Con qualche aiuto',
        'da_guidare' => 'Da guidare',
        'alta' => 'Alta',
        'da_migliorare' => 'Da migliorare',
        'critica' => 'Critica',
    ];

    return $etichette[$stato] ?? ucfirst(str_replace('_', ' ', $stato));
}
