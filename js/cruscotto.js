// Cruscotto dei sei parametri: legge i dati dall'API e aggiorna schede e grafici.
const sezioneCruscotto = document.querySelector('#cruscotto');

if (sezioneCruscotto) {
    const idSessione = Number(sezioneCruscotto.dataset.sessione || 0);
    const statoCruscotto = document.querySelector('#stato-cruscotto');
    const messaggioVuoto = document.querySelector('#cruscotto-vuoto');
    const grigliaMetriche = document.querySelector('#metriche-riepilogo');
    const contenitoreGrafici = document.querySelector('#grafici-cruscotto');
    const pulsanteAggiorna = document.querySelector('#aggiorna-cruscotto');
    const canvasParametri = document.querySelector('#grafico-parametri');
    const canvasEsiti = document.querySelector('#grafico-esiti');
    const canvasAzioni = document.querySelector('#grafico-azioni');

    const ordineParametri = [
        ['efficacia', 'Efficacia'],
        ['efficienza', 'Efficienza'],
        ['errori', 'Errori'],
        ['apprendibilita', 'Apprendibilità'],
        ['frustrazione', 'Frustrazione'],
        ['accessibilita', 'Accessibilità']
    ];

    const istanzeGrafici = new Map();
    let generazioneRichiesta = 0;
    let timerAggiornamento = null;

    function numero(valore) {
        const convertito = Number(valore);
        return Number.isFinite(convertito) ? convertito : 0;
    }

    function colorePunteggio(punteggio) {
        if (punteggio >= 75) {
            return '#15803d';
        }
        if (punteggio >= 50) {
            return '#d97706';
        }
        return '#b91c1c';
    }

    function livelloPunteggio(punteggio, stato) {
        if (stato === 'nessun_dato') {
            return 'nessun-dato';
        }
        if (punteggio >= 75) {
            return 'ottimo';
        }
        if (punteggio >= 50) {
            return 'medio';
        }
        return 'basso';
    }

    function oraAggiornamento(valore) {
        if (typeof valore !== 'string' || valore.length < 19) {
            return '';
        }
        return valore.slice(11, 19);
    }

    function creaCard(chiave, etichetta, dati) {
        const punteggio = numero(dati.punteggio);
        const card = document.createElement('article');
        card.className = 'card-metrica';
        card.dataset.parametro = chiave;
        card.dataset.livello = livelloPunteggio(punteggio, String(dati.stato || ''));

        const intestazione = document.createElement('div');
        intestazione.className = 'intestazione-metrica';

        const titolo = document.createElement('h3');
        titolo.textContent = etichetta;

        const valore = document.createElement('span');
        valore.className = 'punteggio-metrica';
        valore.textContent = punteggio + '/100';

        intestazione.append(titolo, valore);

        const barra = document.createElement('div');
        barra.className = 'barra-metrica';
        barra.setAttribute('role', 'progressbar');
        barra.setAttribute('aria-label', 'Punteggio ' + etichetta);
        barra.setAttribute('aria-valuemin', '0');
        barra.setAttribute('aria-valuemax', '100');
        barra.setAttribute('aria-valuenow', String(punteggio));

        const riempimento = document.createElement('span');
        riempimento.style.width = punteggio + '%';
        barra.appendChild(riempimento);

        const stato = document.createElement('p');
        stato.className = 'stato-metrica';
        stato.textContent = String(dati.stato_etichetta || 'Nessun dato');

        const riassunto = document.createElement('p');
        riassunto.className = 'riassunto-metrica';
        riassunto.textContent = String(dati.riassunto || '');

        card.append(intestazione, barra, stato, riassunto);
        return card;
    }

    function aggiornaSchede(parametri) {
        if (!grigliaMetriche) {
            return;
        }

        const frammento = document.createDocumentFragment();
        ordineParametri.forEach(([chiave, etichetta]) => {
            const dati = parametri && parametri[chiave] ? parametri[chiave] : {};
            frammento.appendChild(creaCard(chiave, etichetta, dati));
        });

        while (grigliaMetriche.firstChild) {
            grigliaMetriche.removeChild(grigliaMetriche.firstChild);
        }
        grigliaMetriche.appendChild(frammento);
    }

    function disegnaGrafico(chiave, canvas, configurazione) {
        const ChartApi = typeof window.Chart === 'function' ? window.Chart : null;
        if (!ChartApi || !canvas) {
            return;
        }

        if (istanzeGrafici.has(chiave)) {
            const grafico = istanzeGrafici.get(chiave);
            grafico.data = configurazione.data;
            grafico.update();
            return;
        }

        istanzeGrafici.set(chiave, new ChartApi(canvas, configurazione));
    }

    function aggiornaGrafici(grafici) {
        const parametri = Array.isArray(grafici.parametri) ? grafici.parametri : [];
        const esiti = Array.isArray(grafici.esiti) ? grafici.esiti : [];
        const azioni = (Array.isArray(grafici.azioni) ? grafici.azioni : [])
            .filter((azione) => numero(azione.valore) > 0);

        if (canvasParametri) {
            canvasParametri.setAttribute(
                'aria-label',
                'Punteggi: ' + parametri.map((parametro) => parametro.etichetta + ' '
                    + numero(parametro.punteggio) + ' su 100').join(', ')
            );
        }

        disegnaGrafico('parametri', canvasParametri, {
            type: 'bar',
            data: {
                labels: parametri.map((parametro) => parametro.etichetta),
                datasets: [{
                    label: 'Punteggio',
                    data: parametri.map((parametro) => numero(parametro.punteggio)),
                    backgroundColor: parametri.map((parametro) => colorePunteggio(numero(parametro.punteggio))),
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (contesto) => contesto.parsed.x + ' su 100'
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        max: 100,
                        ticks: { stepSize: 20 }
                    },
                    y: { ticks: { autoSkip: false } }
                }
            }
        });

        if (canvasEsiti) {
            canvasEsiti.setAttribute(
                'aria-label',
                'Esiti: ' + esiti.map((esito) => esito.etichetta + ' ' + numero(esito.valore)).join(', ')
            );
        }

        disegnaGrafico('esiti', canvasEsiti, {
            type: 'doughnut',
            data: {
                labels: esiti.map((esito) => esito.etichetta),
                datasets: [{
                    data: esiti.map((esito) => numero(esito.valore)),
                    backgroundColor: ['#15803d', '#d97706', '#b91c1c', '#64748b'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 12 }
                    },
                    tooltip: {
                        callbacks: {
                            label: (contesto) => contesto.label + ': ' + contesto.parsed
                        }
                    }
                }
            }
        });

        if (canvasAzioni) {
            canvasAzioni.setAttribute(
                'aria-label',
                'Azioni: ' + azioni.map((azione) => azione.etichetta + ' ' + numero(azione.valore)).join(', ')
            );
        }

        disegnaGrafico('azioni', canvasAzioni, {
            type: 'bar',
            data: {
                labels: azioni.map((azione) => azione.etichetta),
                datasets: [{
                    label: 'Azioni',
                    data: azioni.map((azione) => numero(azione.valore)),
                    backgroundColor: '#1d4ed8',
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (contesto) => contesto.parsed.x + ' azioni'
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    },
                    y: { ticks: { autoSkip: false } }
                }
            }
        });
    }

    function mostraErrore(messaggio) {
        if (statoCruscotto) {
            statoCruscotto.textContent = messaggio;
            statoCruscotto.classList.add('stato-errore');
        }
        sezioneCruscotto.setAttribute('aria-busy', 'false');
    }

    function applicaMetriche(dati) {
        const totale = numero(dati.totale_eventi);
        const aggiornato = oraAggiornamento(dati.aggiornato_il);

        sezioneCruscotto.setAttribute('aria-busy', 'false');

        if (statoCruscotto) {
            statoCruscotto.classList.remove('stato-errore');
            if (totale === 0) {
                statoCruscotto.textContent = 'Nessun evento registrato per questa sessione.';
            } else {
                statoCruscotto.textContent = totale + (totale === 1 ? ' evento registrato' : ' eventi registrati')
                    + (aggiornato !== '' ? ' · aggiornato alle ' + aggiornato : '');
            }
        }

        aggiornaSchede(dati.parametri || {});

        if (totale === 0) {
            if (messaggioVuoto) {
                messaggioVuoto.hidden = false;
            }
            if (contenitoreGrafici) {
                contenitoreGrafici.hidden = true;
            }
            return;
        }

        if (messaggioVuoto) {
            messaggioVuoto.hidden = true;
        }
        if (contenitoreGrafici) {
            contenitoreGrafici.hidden = false;
        }

        aggiornaGrafici(dati.grafici || {});
    }

    async function caricaMetriche() {
        if (idSessione <= 0) {
            mostraErrore('Sessione non valida: non posso caricare il cruscotto.');
            return;
        }

        const generazione = ++generazioneRichiesta;
        sezioneCruscotto.setAttribute('aria-busy', 'true');

        try {
            const risposta = await fetch('api/metriche.php?id=' + encodeURIComponent(idSessione), {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });

            let risultato;
            try {
                risultato = await risposta.json();
            } catch (errore) {
                throw new Error('Il server ha restituito una risposta non valida.');
            }

            if (generazione !== generazioneRichiesta) {
                return;
            }

            if (!risposta.ok || risultato.ok !== true) {
                throw new Error(risultato.errore || 'Operazione non riuscita.');
            }

            applicaMetriche(risultato);
        } catch (errore) {
            if (generazione === generazioneRichiesta) {
                mostraErrore('Non riesco ad aggiornare il cruscotto: ' + errore.message);
            }
        }
    }

    function programmaAggiornamento() {
        if (timerAggiornamento !== null) {
            clearTimeout(timerAggiornamento);
        }

        // Attende la fine di salvataggi ravvicinati prima di interrogare l'API.
        timerAggiornamento = setTimeout(() => {
            timerAggiornamento = null;
            caricaMetriche();
        }, 300);
    }

    if (pulsanteAggiorna) {
        pulsanteAggiorna.addEventListener('click', () => caricaMetriche());
    }

    document.addEventListener('analisi:evento-salvato', programmaAggiornamento);

    caricaMetriche();
}
