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

    async function salvaAzione(controllo, prima, dopo) {
        if (stato) {
            stato.textContent = 'Salvataggio in corso…';
        }

        try {
            const risposta = await fetch('api/azione.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sessione_id: sessioneId,
                    tipo: controllo.tipo,
                    elemento: controllo.elemento,
                    valore_prima: prima,
                    valore_dopo: dopo,
                }),
            });
            const dati = await risposta.json();

            if (!risposta.ok || !dati.ok) {
                throw new Error(dati.errore || 'Errore durante il salvataggio.');
            }

            if (stato) {
                stato.textContent = 'Modifica salvata.';
            }
        } catch (errore) {
            if (stato) {
                stato.textContent = 'Non è stato possibile salvare la modifica. Riprova.';
            }
            console.error('Salvataggio azione non riuscito:', errore);
        }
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
