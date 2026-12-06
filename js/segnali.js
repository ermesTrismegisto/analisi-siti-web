'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const pannello = document.querySelector('.segnali');
    const iframe = document.querySelector('#pagina-analizzata');
    if (!pannello || !iframe) {
        return;
    }

    const sessioneId = Number(pannello.dataset.sessioneId);
    if (!Number.isInteger(sessioneId) || sessioneId <= 0) {
        return;
    }

    const sogliaPermanenza = Number(pannello.dataset.sogliaPermanenza) || 2500;
    const visiteRitorno = Number(pannello.dataset.visiteRitorno) || 3;
    const sogliaCaricamento = Number(pannello.dataset.sogliaCaricamento) || 1500;
    const sogliaLayout = Number(pannello.dataset.sogliaLayout) || 40;
    const sogliaLayoutCls = 0.1;

    let etichette = {
        permanenza: 'Tempo di permanenza',
        ritorni: 'Ritorni nella zona',
        caricamento_lento: 'Caricamento lento',
        layout_instabile: 'Layout instabile',
    };

    try {
        const lette = JSON.parse(pannello.dataset.etichette || '');
        if (lette && typeof lette === 'object') {
            etichette = lette;
        }
    } catch (errore) {
        console.warn('Etichette dei segnali non leggibili:', errore);
    }

    const lista = pannello.querySelector('.elenco-segnali');
    const stato = pannello.querySelector('.stato-segnali');
    if (!lista || !stato) {
        return;
    }

    const emessi = new Set();
    const visiteZone = new Map();
    let elementoPermanenza = null;
    let timerPermanenza = null;
    let zonaCorrente = null;
    let documentoCollegato = null;
    let osservatoreLayout = null;
    let timerOsservatoreLayout = null;

    function formattaDurata(millisecondi) {
        const secondi = Math.max(0, millisecondi) / 1000;
        return secondi.toFixed(1).replace('.', ',') + ' secondi';
    }

    function formattaNumero(valore) {
        return valore.toFixed(2).replace('.', ',');
    }

    function etichettaElemento(elemento) {
        const testo = elemento.dataset.etichetta
            || elemento.getAttribute('aria-label')
            || elemento.textContent
            || elemento.tagName;
        const pulito = testo.replace(/\s+/g, ' ').trim();
        return pulito.slice(0, 80) || 'Elemento';
    }

    function descrizione(elemento, valore) {
        return elemento ? elemento + ': ' + valore : valore;
    }

    function creaVoce(tipo, elemento, valore) {
        const vuoto = lista.querySelector('.segnale-vuoto');
        if (vuoto) {
            vuoto.remove();
        }

        const voce = document.createElement('li');
        voce.className = 'segnale segnale-' + tipo;

        const titolo = document.createElement('strong');
        titolo.className = 'segnale-tipo';
        titolo.textContent = etichette[tipo] || tipo;

        const dettaglio = document.createElement('span');
        dettaglio.className = 'segnale-valore';
        dettaglio.textContent = descrizione(elemento, valore);

        const esito = document.createElement('span');
        esito.className = 'segnale-esito';
        esito.textContent = 'Salvataggio in corso…';

        voce.append(titolo, dettaglio, esito);
        lista.appendChild(voce);

        return { voce, esito };
    }

    async function inviaSegnale(tipo, elemento, valore, dettaglio) {
        try {
            const risposta = await fetch('api/segnale.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sessione_id: sessioneId,
                    tipo,
                    elemento,
                    valore,
                    dettaglio,
                }),
            });
            const risultato = await risposta.json();
            return risposta.ok && risultato.ok === true;
        } catch (errore) {
            console.error('Segnale non inviato:', errore);
            return false;
        }
    }

    function emetti(tipo, elemento, valore, dettaglio, chiave) {
        const identificatore = chiave || tipo + '|' + (elemento || '');
        if (emessi.has(identificatore)) {
            return;
        }
        emessi.add(identificatore);

        const voce = creaVoce(tipo, elemento, valore);
        stato.textContent = 'Segnale rilevato: ' + (etichette[tipo] || tipo) + '.';

        inviaSegnale(tipo, elemento, valore, dettaglio).then((salvato) => {
            if (salvato) {
                voce.esito.textContent = 'Salvato nel report.';
                voce.voce.classList.add('segnale-salvato');
                stato.textContent = 'Segnale salvato nel report.';
                return;
            }

            voce.esito.textContent = 'Non salvato. Riprova.';
            voce.voce.classList.add('segnale-errore');
            stato.textContent = 'Segnale non salvato. Controlla il collegamento e riprova.';
        });
    }

    function fermaPermanenza() {
        if (timerPermanenza !== null) {
            window.clearTimeout(timerPermanenza);
        }
        timerPermanenza = null;
        elementoPermanenza = null;
    }

    function avviaPermanenza(elemento) {
        if (elemento === elementoPermanenza) {
            return;
        }

        fermaPermanenza();
        elementoPermanenza = elemento;
        const inizio = performance.now();

        timerPermanenza = window.setTimeout(() => {
            const durata = performance.now() - inizio;
            const zona = elemento.closest('.zona[data-zona]');
            const nomeZona = zona ? zona.dataset.zona || '' : '';
            const etichetta = etichettaElemento(elemento);

            emetti(
                'permanenza',
                etichetta,
                formattaDurata(durata),
                'Permanenza di ' + formattaDurata(durata) + ' su ' + etichetta + '.',
                'permanenza|' + etichetta + '|' + nomeZona
            );
            timerPermanenza = null;
        }, sogliaPermanenza);
    }

    function contaVisitaZona(zona) {
        if (!zona || zona === zonaCorrente) {
            return;
        }

        zonaCorrente = zona;
        const nome = zona.dataset.zona || 'Zona';
        const visite = (visiteZone.get(nome) || 0) + 1;
        visiteZone.set(nome, visite);

        if (visite >= visiteRitorno) {
            emetti(
                'ritorni',
                nome,
                visite + ' visite',
                'Ritorni ripetuti in ' + nome + ': ' + visite + ' visite.',
                'ritorni|' + nome
            );
        }
    }

    function lasciaZona(zona) {
        if (zonaCorrente === zona) {
            zonaCorrente = null;
        }
    }

    function controllaCaricamento() {
        try {
            const finestra = iframe.contentWindow;
            const navigazione = finestra.performance.getEntriesByType('navigation')[0];
            const durata = navigazione && navigazione.duration > 0
                ? navigazione.duration
                : finestra.performance.now();

            if (durata >= sogliaCaricamento) {
                emetti(
                    'caricamento_lento',
                    'Pagina',
                    formattaDurata(durata),
                    'La pagina ha impiegato ' + formattaDurata(durata) + ' a caricarsi.',
                    'caricamento_lento'
                );
            }
        } catch (errore) {
            console.warn('Tempi di caricamento non disponibili:', errore);
        }
    }

    function osservaLayout(finestra) {
        if (osservatoreLayout) {
            osservatoreLayout.disconnect();
            osservatoreLayout = null;
        }
        if (timerOsservatoreLayout !== null) {
            window.clearTimeout(timerOsservatoreLayout);
            timerOsservatoreLayout = null;
        }
        if (!finestra.PerformanceObserver) {
            return;
        }

        try {
            osservatoreLayout = new finestra.PerformanceObserver((listaVoci) => {
                listaVoci.getEntries().forEach((voce) => {
                    if (voce.hadRecentInput || voce.startTime < 600) {
                        return;
                    }

                    let spostamento = 0;
                    if (Array.isArray(voce.sources)) {
                        voce.sources.forEach((fonte) => {
                            const primaX = fonte.previousRect ? fonte.previousRect.x : 0;
                            const primaY = fonte.previousRect ? fonte.previousRect.y : 0;
                            const dopoX = fonte.currentRect ? fonte.currentRect.x : 0;
                            const dopoY = fonte.currentRect ? fonte.currentRect.y : 0;
                            spostamento = Math.max(
                                spostamento,
                                Math.abs(dopoX - primaX),
                                Math.abs(dopoY - primaY)
                            );
                        });
                    }

                    let valore = '';
                    if (spostamento >= sogliaLayout) {
                        valore = Math.round(spostamento) + ' px';
                    } else if (spostamento === 0 && voce.value >= sogliaLayoutCls) {
                        valore = 'Indice ' + formattaNumero(voce.value);
                    }

                    if (valore === '') {
                        return;
                    }

                    emetti(
                        'layout_instabile',
                        'Contenuto della pagina',
                        valore,
                        'Spostamento del layout rilevato: ' + valore + '.',
                        'layout_instabile'
                    );
                });
            });
            osservatoreLayout.observe({ type: 'layout-shift', buffered: true });
            timerOsservatoreLayout = window.setTimeout(() => {
                if (osservatoreLayout) {
                    osservatoreLayout.disconnect();
                    osservatoreLayout = null;
                }
            }, 10000);
        } catch (errore) {
            console.warn('Instabilità del layout non disponibile:', errore);
        }
    }

    function collegaEventi(documento) {
        documento.addEventListener('pointerover', (evento) => {
            const elemento = evento.target.closest('a, button, [role="button"]');
            if (elemento) {
                avviaPermanenza(elemento);
            }
            contaVisitaZona(evento.target.closest('.zona[data-zona]'));
        });

        documento.addEventListener('pointerout', (evento) => {
            const elemento = evento.target.closest('a, button, [role="button"]');
            if (elemento && !elemento.contains(evento.relatedTarget)) {
                fermaPermanenza();
            }

            const zona = evento.target.closest('.zona[data-zona]');
            if (zona && !zona.contains(evento.relatedTarget)) {
                lasciaZona(zona);
            }
        });

        documento.addEventListener('pointerdown', (evento) => {
            contaVisitaZona(evento.target.closest('.zona[data-zona]'));
        });

        documento.addEventListener('focusin', (evento) => {
            const elemento = evento.target.closest('a, button, [role="button"]');
            if (elemento) {
                avviaPermanenza(elemento);
            }
            contaVisitaZona(evento.target.closest('.zona[data-zona]'));
        });

        documento.addEventListener('focusout', (evento) => {
            const elemento = evento.target.closest('a, button, [role="button"]');
            if (elemento) {
                fermaPermanenza();
            }
        });
    }

    function inizializza() {
        const documento = iframe.contentDocument;
        if (!documento || !documento.documentElement) {
            return;
        }
        if (documentoCollegato === documento) {
            return;
        }

        documentoCollegato = documento;
        fermaPermanenza();
        zonaCorrente = null;
        visiteZone.clear();
        emessi.clear();

        collegaEventi(documento);
        controllaCaricamento();
        osservaLayout(iframe.contentWindow);
        stato.textContent = 'In ascolto della pagina.';
    }

    iframe.addEventListener('load', inizializza);

    try {
        if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete') {
            inizializza();
        }
    } catch (errore) {
        console.warn('Pagina non accessibile per i segnali:', errore);
    }
});
