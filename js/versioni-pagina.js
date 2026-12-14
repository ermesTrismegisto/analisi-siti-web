// Pulsanti "Originale / Versione N": riaprono nell'editor la versione scelta.
export function creaGestoreVersioni({
    elenco,
    nomeAttiva,
    linkNuovaScheda,
    avvisoNessuna,
    iframe,
    primaDiCambiare = () => true,
    dopoCambio = () => {}
}) {
    if (!elenco || !iframe) {
        return null;
    }

    function pulsanti() {
        return Array.from(elenco.querySelectorAll('button[data-versione]'));
    }

    function numeroDi(pulsante) {
        return Number(pulsante.dataset.versione) || 0;
    }

    function segnaAttiva(pulsante) {
        pulsanti().forEach((altro) => {
            altro.setAttribute('aria-pressed', altro === pulsante ? 'true' : 'false');
        });

        if (nomeAttiva) {
            nomeAttiva.textContent = pulsante.dataset.descrizione || pulsante.textContent.trim();
        }

        const versione = numeroDi(pulsante);
        if (linkNuovaScheda) {
            linkNuovaScheda.hidden = versione === 0;
            if (versione > 0) {
                linkNuovaScheda.href = pulsante.dataset.url;
            }
        }

        // Ricaricando l'editor si riapre la stessa versione.
        const indirizzo = new URL(window.location.href);
        indirizzo.searchParams.set('versione', versione === 0 ? 'originale' : String(versione));
        window.history.replaceState(null, '', indirizzo);
    }

    function mostra(pulsante) {
        segnaAttiva(pulsante);
        iframe.src = pulsante.dataset.url;
    }

    function apri(pulsante) {
        if (pulsante.getAttribute('aria-pressed') === 'true' || !primaDiCambiare()) {
            return;
        }

        mostra(pulsante);
        dopoCambio(numeroDi(pulsante));
    }

    function aggiungi(versione) {
        const voce = document.createElement('li');
        const pulsante = document.createElement('button');
        const data = document.createElement('span');

        pulsante.type = 'button';
        pulsante.className = 'pulsante-versione';
        pulsante.dataset.versione = String(versione.numero);
        pulsante.dataset.url = versione.url;
        pulsante.dataset.descrizione = versione.descrizione;
        pulsante.setAttribute('aria-pressed', 'false');
        pulsante.textContent = versione.etichetta + ' ';
        data.className = 'data-versione';
        data.textContent = versione.data_breve;
        pulsante.appendChild(data);
        voce.appendChild(pulsante);
        elenco.appendChild(voce);

        if (avvisoNessuna) {
            avvisoNessuna.hidden = true;
        }

        return pulsante;
    }

    elenco.addEventListener('click', (evento) => {
        const pulsante = evento.target.closest('button[data-versione]');
        if (pulsante && elenco.contains(pulsante)) {
            apri(pulsante);
        }
    });

    return {
        // Dopo un salvataggio: aggiunge la nuova versione e la apre senza chiedere conferma.
        mostraNuovaVersione(versione) {
            mostra(aggiungi(versione));
        }
    };
}
