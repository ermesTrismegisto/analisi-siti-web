'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const editor = document.querySelector('.editor');
    const iframe = document.querySelector('#pagina-analizzata');
    if (!editor || !iframe) {
        return;
    }

    const sessioneId = Number(editor.dataset.sessioneId);
    if (!Number.isInteger(sessioneId) || sessioneId <= 0) {
        return;
    }

    const stato = editor.querySelector('.stato-editor');
    const controlli = [
        {
            id: 'controllo-font',
            proprieta: '--font-size',
            tipo: 'font',
            elemento: 'testo',
            unita: 'px',
        },
        {
            id: 'controllo-bottone',
            proprieta: '--button-size',
            tipo: 'bottone',
            elemento: 'bottone',
            unita: 'px',
        },
        {
            id: 'colore-testo',
            proprieta: '--colore-testo',
            tipo: 'colore',
            elemento: 'testo',
            unita: '',
        },
        {
            id: 'colore-sfondo',
            proprieta: '--colore-sfondo',
            tipo: 'colore',
            elemento: 'sfondo',
            unita: '',
        },
        {
            id: 'colore-elemento',
            proprieta: '--colore-elemento',
            tipo: 'colore',
            elemento: 'elemento',
            unita: '',
        },
    ];

    const comandi = {
        copia: document.getElementById('comando-copia'),
        taglia: document.getElementById('comando-taglia'),
        incolla: document.getElementById('comando-incolla'),
        cancella: document.getElementById('comando-cancella'),
    };
    const selezioneComandi = document.querySelector('.comandi-selezione');
    const appuntiComandi = document.querySelector('.comandi-appunti');
    const attivoComandi = document.querySelector('.comandi-attivo');
    const risultatoComandi = document.querySelector('.comandi-risultato');
    const selettoreZona = document.getElementById('zona-incolla');
    const statoAppunti = 'Appunti';
    const statoCancellato = 'Cancellato';
    let ultimoErrore = '';

    let inizializzato = false;

    function inizia() {
        if (inizializzato) {
            return;
        }

        const documento = iframe.contentDocument;
        if (!documento || !documento.documentElement) {
            if (stato) {
                stato.textContent = 'Non è possibile modificare questa pagina. Apri l\'analizzatore dallo stesso indirizzo della pagina di prova.';
            }
            return;
        }

        inizializzato = true;
        configura(documento.documentElement);
        configuraPagina(documento);
    }

    function valoreCorrente(proprieta, radice) {
        return getComputedStyle(radice).getPropertyValue(proprieta).trim();
    }

    function normalizza(valore, unita) {
        if (unita === 'px' && !valore.endsWith('px')) {
            return valore + 'px';
        }
        if (unita === '') {
            return valore.toLowerCase();
        }
        return valore;
    }

    function applica(controllo, radice, valore) {
        radice.style.setProperty(controllo.proprieta, valore + controllo.unita);
    }

    async function inviaAzione(dati, messaggioSuccesso) {
        ultimoErrore = '';
        if (stato) {
            stato.textContent = 'Salvataggio in corso…';
        }

        try {
            const risposta = await fetch('api/azione.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(dati),
            });
            const risultato = await risposta.json();

            if (!risposta.ok || !risultato.ok) {
                throw new Error(risultato.errore || 'Errore durante il salvataggio.');
            }

            if (stato) {
                stato.textContent = messaggioSuccesso;
            }

            return true;
        } catch (errore) {
            ultimoErrore = errore instanceof Error && errore.message !== ''
                ? errore.message
                : 'Errore durante il salvataggio.';
            if (stato) {
                stato.textContent = 'Non è stato possibile salvare la modifica. ' + ultimoErrore;
            }
            console.error('Salvataggio azione non riuscito:', errore);
            return false;
        }
    }

    function salvaAzione(controllo, prima, dopo) {
        return inviaAzione({
            sessione_id: sessioneId,
            tipo: controllo.tipo,
            elemento: controllo.elemento,
            valore_prima: prima,
            valore_dopo: dopo,
        }, 'Modifica salvata.');
    }

    function salvaSpostamento(elemento, zonaPartenza, zonaArrivo) {
        return inviaAzione({
            sessione_id: sessioneId,
            tipo: 'sposta',
            elemento: elemento.dataset.elemento,
            valore_prima: zonaPartenza,
            valore_dopo: zonaArrivo,
        }, 'Spostamento salvato.');
    }

    function salvaOperazione(tipo, elemento, prima, dopo, messaggio) {
        return inviaAzione({
            sessione_id: sessioneId,
            tipo: tipo,
            elemento: elemento,
            valore_prima: prima,
            valore_dopo: dopo,
        }, messaggio);
    }

    function configura(radice) {
        controlli.forEach((controllo) => {
            const input = document.getElementById(controllo.id);
            const output = document.getElementById(controllo.id + '-valore');
            if (!input) {
                return;
            }

            let valorePrima = null;

            input.addEventListener('input', () => {
                if (valorePrima === null) {
                    valorePrima = normalizza(valoreCorrente(controllo.proprieta, radice), controllo.unita);
                }
                applica(controllo, radice, input.value);
                if (output) {
                    output.textContent = input.value + (controllo.unita === 'px' ? ' px' : '');
                }
            });

            input.addEventListener('change', () => {
                if (valorePrima === null) {
                    valorePrima = normalizza(valoreCorrente(controllo.proprieta, radice), controllo.unita);
                }

                const prima = valorePrima;
                const dopo = normalizza(input.value, controllo.unita);
                valorePrima = null;

                if (prima !== dopo) {
                    salvaAzione(controllo, prima, dopo);
                }
            });
        });
    }

    function configuraPagina(documento) {
        const zone = Array.from(documento.querySelectorAll('.zona[data-zona]'));
        const statoMovimento = documento.querySelector('.stato-movimento');
        let selezionato = null;
        let trascinato = null;
        let zonaSopra = null;
        let toccoAttivo = false;
        let ignoraClick = false;
        let timerClick = null;
        let appunti = null;
        let comandoAttivo = '';
        let occupato = false;
        const oggettiPronti = new WeakSet();

        function oggettiPagina() {
            return Array.from(documento.querySelectorAll('.oggetto[data-elemento]'));
        }

        function annuncia(testo) {
            if (statoMovimento) {
                statoMovimento.textContent = testo;
            }
        }

        function annunciaComandi(testo) {
            if (risultatoComandi) {
                risultatoComandi.textContent = testo;
            }
            annuncia(testo);
        }

        function aggiornaRiepilogo() {
            if (selezioneComandi) {
                selezioneComandi.textContent = selezionato
                    ? 'Selezionato: ' + etichetta(selezionato) + '.'
                    : 'Nessun oggetto selezionato.';
            }

            if (attivoComandi) {
                attivoComandi.textContent = comandoAttivo === ''
                    ? 'Comando attivo: nessuno.'
                    : 'Comando attivo: ' + comandoAttivo + '.';
            }

            if (appuntiComandi) {
                appuntiComandi.textContent = appunti
                    ? 'Appunti: ' + appunti.etichetta + ' (' + appunti.operazione + ').'
                    : 'Appunti vuoti.';
            }
        }

        function zonaDi(elemento) {
            return elemento.closest('.zona[data-zona]');
        }

        function nomeZona(zona) {
            return zona ? (zona.dataset.zona || '') : '';
        }

        function etichetta(elemento) {
            return elemento.dataset.etichetta || elemento.dataset.elemento || 'Oggetto';
        }

        function aggiornaInterfaccia() {
            oggettiPagina().forEach((oggetto) => {
                oggetto.classList.toggle('selezionato', oggetto === selezionato);
            });

            zone.forEach((zona) => {
                const destinazione = Boolean(selezionato) && zona !== zonaDi(selezionato);
                zona.classList.toggle('zona-destinazione', destinazione);

                const pulsante = zona.querySelector('.metti-qui');
                if (pulsante) {
                    pulsante.disabled = !destinazione;
                }
            });

            aggiornaRiepilogo();
        }

        function seleziona(oggetto) {
            selezionato = selezionato === oggetto ? null : oggetto;
            comandoAttivo = '';
            aggiornaInterfaccia();

            if (!selezionato) {
                annunciaComandi('Nessun oggetto selezionato.');
                return;
            }

            annunciaComandi(etichetta(selezionato) + ' selezionato. Scegli un comando.');
        }

        function pulisciTrascinamento() {
            oggettiPagina().forEach((oggetto) => oggetto.classList.remove('trascinato'));
            zone.forEach((zona) => zona.classList.remove('zona-sopra'));
            trascinato = null;
            zonaSopra = null;
        }

        function evidenziaZona(zona) {
            if (zonaSopra === zona) {
                return;
            }

            zone.forEach((item) => item.classList.toggle('zona-sopra', item === zona));
            zonaSopra = zona;
        }

        function zonaDaPunto(x, y) {
            const sotto = documento.elementFromPoint(x, y);
            return sotto ? sotto.closest('.zona[data-zona]') : null;
        }

        function ignoraProssimoClick() {
            ignoraClick = true;
            window.clearTimeout(timerClick);
            timerClick = window.setTimeout(() => {
                ignoraClick = false;
            }, 300);
        }

        async function sposta(oggetto, destinazione) {
            const origine = zonaDi(oggetto);
            const contenitoreOrigine = origine ? origine.querySelector('.oggetti-zona') : null;
            const contenitoreDestinazione = destinazione ? destinazione.querySelector('.oggetti-zona') : null;

            if (!origine || !contenitoreOrigine || !contenitoreDestinazione) {
                annunciaComandi('Scegli una zona valida.');
                return;
            }

            const partenza = nomeZona(origine);
            const arrivo = nomeZona(destinazione);
            if (partenza === arrivo) {
                annunciaComandi('Scegli una zona diversa da quella di partenza.');
                return;
            }

            contenitoreDestinazione.appendChild(oggetto);
            selezionato = null;
            aggiornaInterfaccia();
            annunciaComandi('Spostamento in corso…');
            oggetto.focus();

            const salvato = await salvaSpostamento(oggetto, partenza, arrivo);
            if (salvato) {
                annunciaComandi('Spostamento completato: ' + etichetta(oggetto) + ' in ' + arrivo + '.');
                return;
            }

            contenitoreOrigine.appendChild(oggetto);
            annunciaComandi('Spostamento non salvato. L\'oggetto è tornato in ' + partenza + '.');
        }

        function dettaglioErrore() {
            return ultimoErrore === '' ? '' : ' ' + ultimoErrore;
        }

        function preparaSelettoreZone() {
            if (!selettoreZona) {
                return;
            }

            const valori = new Set(Array.from(selettoreZona.options).map((opzione) => opzione.value));
            zone.forEach((zona) => {
                const nome = nomeZona(zona);
                if (nome !== '' && !valori.has(nome)) {
                    selettoreZona.add(new Option(nome, nome));
                    valori.add(nome);
                }
            });
        }

        function zonaDestinazioneScelta() {
            if (!selettoreZona || selettoreZona.value === '') {
                return null;
            }

            return zone.find((zona) => nomeZona(zona) === selettoreZona.value) || null;
        }

        async function eseguiCopia() {
            if (occupato) {
                return;
            }

            if (!selezionato) {
                comandoAttivo = 'Copia';
                aggiornaRiepilogo();
                annunciaComandi('Prima seleziona un oggetto da copiare.');
                return;
            }

            const origine = zonaDi(selezionato);
            if (!origine) {
                annunciaComandi('Scegli un oggetto dentro una zona valida.');
                return;
            }

            const oggetto = selezionato;
            const nuovoAppunti = {
                nodo: oggetto.cloneNode(true),
                elemento: oggetto.dataset.elemento,
                etichetta: etichetta(oggetto),
                operazione: 'copia',
                zonaOrigine: nomeZona(origine),
            };

            occupato = true;
            comandoAttivo = 'Copia';
            aggiornaRiepilogo();
            const salvato = await salvaOperazione(
                'copia',
                nuovoAppunti.elemento,
                nuovoAppunti.zonaOrigine,
                statoAppunti,
                'Copia salvata.'
            );
            occupato = false;

            if (!salvato) {
                annunciaComandi('Copia non salvata.' + dettaglioErrore());
                return;
            }

            appunti = nuovoAppunti;
            aggiornaRiepilogo();
            annunciaComandi(nuovoAppunti.etichetta + ' copiato negli appunti. Scegli una zona e premi Incolla.');
        }

        async function eseguiTaglia() {
            if (occupato) {
                return;
            }

            if (!selezionato) {
                comandoAttivo = 'Taglia';
                aggiornaRiepilogo();
                annunciaComandi('Prima seleziona un oggetto da tagliare.');
                return;
            }

            const oggetto = selezionato;
            const origine = zonaDi(oggetto);
            const contenitore = origine ? origine.querySelector('.oggetti-zona') : null;
            if (!origine || !contenitore) {
                annunciaComandi('Scegli un oggetto dentro una zona valida.');
                return;
            }

            const appuntiPrecedenti = appunti;
            const riferimento = oggetto.nextSibling;
            const nuovoAppunti = {
                nodo: oggetto,
                elemento: oggetto.dataset.elemento,
                etichetta: etichetta(oggetto),
                operazione: 'taglia',
                zonaOrigine: nomeZona(origine),
            };

            occupato = true;
            comandoAttivo = 'Taglia';
            contenitore.removeChild(oggetto);
            selezionato = null;
            appunti = nuovoAppunti;
            aggiornaInterfaccia();
            annunciaComandi('Taglio in corso…');

            const salvato = await salvaOperazione(
                'taglia',
                nuovoAppunti.elemento,
                nuovoAppunti.zonaOrigine,
                statoAppunti,
                'Taglio salvato.'
            );
            occupato = false;

            if (!salvato) {
                appunti = appuntiPrecedenti;
                if (!contenitore.contains(oggetto)) {
                    contenitore.insertBefore(oggetto, riferimento);
                }
                aggiornaInterfaccia();
                annunciaComandi('Taglio non salvato. L\'oggetto è tornato in ' + nuovoAppunti.zonaOrigine + '.' + dettaglioErrore());
                return;
            }

            annunciaComandi(nuovoAppunti.etichetta + ' tagliato. Scegli una zona e premi Incolla.');
        }

        async function eseguiIncolla() {
            if (occupato) {
                return;
            }

            comandoAttivo = 'Incolla';
            aggiornaRiepilogo();

            if (!appunti) {
                annunciaComandi('Non c\'è nulla da incollare. Prima copia o taglia un oggetto.');
                return;
            }

            const destinazione = zonaDestinazioneScelta();
            if (!destinazione) {
                annunciaComandi('Scegli una zona di destinazione prima di incollare.');
                return;
            }

            const contenitore = destinazione.querySelector('.oggetti-zona');
            if (!contenitore) {
                annunciaComandi('La zona scelta non può ricevere l\'oggetto.');
                return;
            }

            occupato = true;
            const nuovo = appunti.nodo.cloneNode(true);
            nuovo.classList.remove('selezionato', 'trascinato');
            predisponiOggetto(nuovo);
            contenitore.appendChild(nuovo);
            selezionato = null;
            aggiornaInterfaccia();
            annunciaComandi('Incolla in corso…');

            const destinazioneNome = nomeZona(destinazione);
            const salvato = await salvaOperazione(
                'incolla',
                appunti.elemento,
                statoAppunti,
                destinazioneNome,
                'Incolla salvato.'
            );
            occupato = false;

            if (!salvato) {
                contenitore.removeChild(nuovo);
                aggiornaInterfaccia();
                annunciaComandi('Incolla non salvato: l\'oggetto non è stato aggiunto.' + dettaglioErrore());
                return;
            }

            const etichettaIncollata = appunti.etichetta;
            if (appunti.operazione === 'taglia') {
                appunti = null;
                aggiornaRiepilogo();
            }

            annunciaComandi(etichettaIncollata + ' incollato in ' + destinazioneNome + '.');
            nuovo.focus();
        }

        async function eseguiCancella() {
            if (occupato) {
                return;
            }

            if (!selezionato) {
                comandoAttivo = 'Cancella';
                aggiornaRiepilogo();
                annunciaComandi('Prima seleziona un oggetto da cancellare.');
                return;
            }

            const oggetto = selezionato;
            const origine = zonaDi(oggetto);
            const contenitore = origine ? origine.querySelector('.oggetti-zona') : null;
            if (!origine || !contenitore) {
                annunciaComandi('Scegli un oggetto dentro una zona valida.');
                return;
            }

            const riferimento = oggetto.nextSibling;
            const elemento = oggetto.dataset.elemento;
            const etichettaOggetto = etichetta(oggetto);
            const zonaOrigine = nomeZona(origine);

            occupato = true;
            comandoAttivo = 'Cancella';
            contenitore.removeChild(oggetto);
            selezionato = null;
            aggiornaInterfaccia();
            annunciaComandi('Cancellazione in corso…');

            const salvato = await salvaOperazione(
                'cancella',
                elemento,
                zonaOrigine,
                statoCancellato,
                'Cancellazione salvata.'
            );
            occupato = false;

            if (!salvato) {
                if (!contenitore.contains(oggetto)) {
                    contenitore.insertBefore(oggetto, riferimento);
                }
                aggiornaInterfaccia();
                annunciaComandi('Cancellazione non salvata. L\'oggetto è tornato al suo posto.' + dettaglioErrore());
                return;
            }

            annunciaComandi(etichettaOggetto + ' cancellato.');
        }

        function avviaTocco(evento, oggetto) {
            if (evento.pointerType !== 'touch' || toccoAttivo) {
                return;
            }

            evento.preventDefault();
            toccoAttivo = true;
            const id = evento.pointerId;
            const partenzaX = evento.clientX;
            const partenzaY = evento.clientY;
            let attivo = false;

            const muovi = (movimento) => {
                if (movimento.pointerId !== id) {
                    return;
                }

                const distanza = Math.abs(movimento.clientX - partenzaX)
                    + Math.abs(movimento.clientY - partenzaY);
                if (!attivo && distanza < 12) {
                    return;
                }

                attivo = true;
                movimento.preventDefault();
                oggetto.classList.add('trascinato');
                const zona = zonaDaPunto(movimento.clientX, movimento.clientY);
                evidenziaZona(zona && zona !== zonaDi(oggetto) ? zona : null);
            };

            const fine = (uscita) => {
                if (uscita.pointerId !== id) {
                    return;
                }

                documento.removeEventListener('pointermove', muovi);
                documento.removeEventListener('pointerup', fine);
                documento.removeEventListener('pointercancel', fine);
                toccoAttivo = false;
                oggetto.classList.remove('trascinato');
                evidenziaZona(null);

                const zona = zonaDaPunto(uscita.clientX, uscita.clientY);
                ignoraProssimoClick();

                if (!attivo) {
                    seleziona(oggetto);
                    return;
                }

                if (zona && zona !== zonaDi(oggetto)) {
                    sposta(oggetto, zona);
                    return;
                }

                annuncia('Trascina l\'oggetto in un\'altra zona oppure usa "Metti qui".');
            };

            documento.addEventListener('pointermove', muovi, { passive: false });
            documento.addEventListener('pointerup', fine);
            documento.addEventListener('pointercancel', fine);
        }

        function predisponiOggetto(oggetto) {
            if (oggettiPronti.has(oggetto)) {
                return;
            }

            oggettiPronti.add(oggetto);

            oggetto.addEventListener('dragstart', (evento) => {
                trascinato = oggetto;
                oggetto.classList.add('trascinato');
                if (evento.dataTransfer) {
                    evento.dataTransfer.effectAllowed = 'move';
                    evento.dataTransfer.setData('text/plain', oggetto.dataset.elemento || 'oggetto');
                }
            });

            oggetto.addEventListener('dragend', () => {
                pulisciTrascinamento();
                ignoraProssimoClick();
            });

            oggetto.addEventListener('click', () => {
                if (ignoraClick) {
                    ignoraClick = false;
                    return;
                }
                seleziona(oggetto);
            });

            oggetto.addEventListener('keydown', (evento) => {
                if (evento.key !== 'Enter' && evento.key !== ' ') {
                    return;
                }
                evento.preventDefault();
                seleziona(oggetto);
            });

            oggetto.addEventListener(
                'pointerdown',
                (evento) => avviaTocco(evento, oggetto),
                { passive: false }
            );
        }

        oggettiPagina().forEach(predisponiOggetto);

        zone.forEach((zona) => {
            zona.addEventListener('dragover', (evento) => {
                if (!trascinato || zona === zonaDi(trascinato)) {
                    return;
                }
                evento.preventDefault();
                if (evento.dataTransfer) {
                    evento.dataTransfer.dropEffect = 'move';
                }
                evidenziaZona(zona);
            });

            zona.addEventListener('dragleave', (evento) => {
                if (!evento.relatedTarget || !zona.contains(evento.relatedTarget)) {
                    evidenziaZona(null);
                }
            });

            zona.addEventListener('drop', (evento) => {
                if (!trascinato) {
                    return;
                }
                evento.preventDefault();
                const oggetto = trascinato;
                const origine = zonaDi(oggetto);
                pulisciTrascinamento();

                if (origine !== zona) {
                    sposta(oggetto, zona);
                }
            });

            const pulsante = zona.querySelector('.metti-qui');
            if (pulsante) {
                pulsante.addEventListener('click', () => {
                    if (!selezionato) {
                        annuncia('Prima seleziona un oggetto.');
                        return;
                    }
                    sposta(selezionato, zona);
                });
            }
        });

        [
            [comandi.copia, eseguiCopia],
            [comandi.taglia, eseguiTaglia],
            [comandi.incolla, eseguiIncolla],
            [comandi.cancella, eseguiCancella],
        ].forEach(([pulsante, azione]) => {
            if (pulsante) {
                pulsante.addEventListener('click', azione);
            }
        });

        if (selettoreZona) {
            selettoreZona.addEventListener('change', () => {
                const destinazione = zonaDestinazioneScelta();
                if (!destinazione) {
                    annunciaComandi('Nessuna zona di destinazione scelta.');
                    return;
                }
                annunciaComandi('Zona di destinazione: ' + nomeZona(destinazione) + '. Premi Incolla.');
            });
        }

        preparaSelettoreZone();
        aggiornaInterfaccia();
    }

    const documentoIniziale = iframe.contentDocument;
    const giaCaricato = documentoIniziale
        && documentoIniziale.readyState === 'complete'
        && documentoIniziale.URL !== 'about:blank';

    if (giaCaricato) {
        inizia();
    } else {
        iframe.addEventListener('load', inizia, { once: true });
    }
});
