// Spostamento e ridimensionamento degli elementi nell'anteprima.
// Usa interact.js per mouse, dito e penna; i controlli nel pannello sono l'alternativa accessibile.
export const LIMITI_GEOMETRIA = Object.freeze({
    minimo: 44,
    massimo: 1000,
    passo: 10
});

function numero(valore) {
    const convertito = Number.parseFloat(valore);
    return Number.isFinite(convertito) ? convertito : 0;
}

function limita(valore, minimo, massimo) {
    return Math.min(massimo, Math.max(minimo, valore));
}

// Contenitori in cui si può rilasciare un elemento trascinato.
const CONTENITORI = [
    'div', 'section', 'article', 'main', 'aside', 'header', 'footer', 'nav',
    'figure', 'form', 'li', 'td', 'th', 'blockquote', 'fieldset', 'body'
];

const IGNORATI_NEL_RILASCIO = ['script', 'style', 'template'];

function eContenitore(nodo) {
    return Boolean(nodo) && nodo.nodeType === 1 && CONTENITORI.includes(nodo.tagName.toLowerCase());
}

function stileGeometria(elemento) {
    return {
        position: elemento.style.position,
        left: elemento.style.left,
        top: elemento.style.top,
        width: elemento.style.width,
        height: elemento.style.height,
        boxSizing: elemento.style.boxSizing,
        display: elemento.style.display
    };
}

function ripristinaStile(elemento, originale) {
    elemento.style.position = originale.position;
    elemento.style.left = originale.left;
    elemento.style.top = originale.top;
    elemento.style.width = originale.width;
    elemento.style.height = originale.height;
    elemento.style.boxSizing = originale.boxSizing;
    elemento.style.display = originale.display;
}

function gestoreVuoto() {
    return {
        seleziona() {},
        deseleziona() {},
        sposta() {
            return null;
        },
        impostaDimensioni() {
            return null;
        },
        ripristina() {
            return null;
        },
        geometria() {
            return {
                posizione: { left: 0, top: 0 },
                dimensione: { larghezza: 0, altezza: 0 }
            };
        },
        aggiornaManiglia() {},
        distruggi() {}
    };
}

export function creaGestoreGeometria({
    documento,
    interactApi = null,
    onCambiamento = () => {},
    onFine = () => {},
    onErrore = () => {}
}) {
    const finestra = documento ? documento.defaultView : null;
    const apiInteract = interactApi
        || (finestra && finestra.interact)
        || window.interact;

    if (!documento || !finestra || typeof apiInteract !== 'function') {
        onErrore('La libreria per spostare gli elementi non è disponibile.');
        return gestoreVuoto();
    }

    let elemento = null;
    let maniglia = null;
    let originale = null;
    let interagibile = null;
    let manigliaInteragibile = null;
    let trascinamento = null;
    let ridimensionamento = null;
    let posizione = { left: 0, top: 0 };
    let luogoOriginale = null;

    function geometria() {
        if (!elemento || !elemento.isConnected) {
            return {
                posizione: { left: 0, top: 0 },
                dimensione: { larghezza: 0, altezza: 0 }
            };
        }

        const rettangolo = elemento.getBoundingClientRect();

        return {
            posizione: {
                left: Math.round(posizione.left),
                top: Math.round(posizione.top)
            },
            dimensione: {
                larghezza: Math.round(rettangolo.width),
                altezza: Math.round(rettangolo.height)
            }
        };
    }

    function aggiornaManiglia() {
        if (!maniglia) {
            return;
        }

        if (!elemento || !elemento.isConnected) {
            maniglia.hidden = true;
            return;
        }

        const rettangolo = elemento.getBoundingClientRect();
        if (rettangolo.width === 0 && rettangolo.height === 0) {
            maniglia.hidden = true;
            return;
        }

        // La maniglia resta sempre dentro l'area visibile, anche se l'elemento è largo quanto la pagina.
        const larghezzaVista = documento.documentElement.clientWidth || finestra.innerWidth;
        const altezzaVista = documento.documentElement.clientHeight || finestra.innerHeight;
        maniglia.hidden = false;
        maniglia.style.left = Math.round(limita(rettangolo.right - 22, 0, Math.max(0, larghezzaVista - 44))) + 'px';
        maniglia.style.top = Math.round(limita(rettangolo.bottom - 22, 0, Math.max(0, altezzaVista - 44))) + 'px';
    }

    // Impedisce di portare l'elemento oltre i bordi della pagina (niente scorrimento orizzontale).
    function limitaPosizione(nuovaPosizione) {
        const rettangolo = elemento.getBoundingClientRect();
        const attuale = posizioneDaStile();
        const larghezzaPagina = documento.documentElement.clientWidth || finestra.innerWidth;
        const sinistraPagina = rettangolo.left - attuale.left;
        const altoPagina = rettangolo.top + finestra.scrollY - attuale.top;

        let left = nuovaPosizione.left;
        const minimoLeft = -sinistraPagina;
        const massimoLeft = larghezzaPagina - rettangolo.width - sinistraPagina;
        left = massimoLeft < minimoLeft ? attuale.left : limita(left, minimoLeft, massimoLeft);

        const top = Math.max(nuovaPosizione.top, -altoPagina);

        return { left: Math.round(left), top: Math.round(top) };
    }

    function posizioneDaStile() {
        return {
            left: numero(elemento.style.left),
            top: numero(elemento.style.top)
        };
    }

    function impostaPosizione(nuovaPosizione) {
        if (!elemento) {
            return;
        }

        const stile = finestra.getComputedStyle(elemento);
        if (stile.position === 'static') {
            elemento.style.position = 'relative';
        }

        posizione = limitaPosizione(nuovaPosizione);

        elemento.style.left = posizione.left + 'px';
        elemento.style.top = posizione.top + 'px';
        aggiornaManiglia();
    }

    function applicaDimensione(larghezza, altezza) {
        if (!elemento) {
            return null;
        }

        const larghezzaValida = limita(
            Math.round(larghezza),
            LIMITI_GEOMETRIA.minimo,
            LIMITI_GEOMETRIA.massimo
        );
        const altezzaValida = limita(
            Math.round(altezza),
            LIMITI_GEOMETRIA.minimo,
            LIMITI_GEOMETRIA.massimo
        );

        const stile = finestra.getComputedStyle(elemento);
        if (stile.display === 'inline') {
            elemento.style.display = 'inline-block';
        }

        elemento.style.boxSizing = 'border-box';
        elemento.style.width = larghezzaValida + 'px';
        elemento.style.height = altezzaValida + 'px';
        aggiornaManiglia();

        return {
            larghezza: larghezzaValida,
            altezza: altezzaValida
        };
    }

    function avviaTrascinamento(evento) {
        if (!elemento) {
            return;
        }

        const posizioneAttuale = posizioneDaStile();
        const tipoPuntatore = evento && (
            evento.pointerType
            || (evento.interaction && evento.interaction.pointerType)
        );
        trascinamento = {
            left: posizioneAttuale.left,
            top: posizioneAttuale.top,
            precedente: { ...posizioneAttuale },
            metodo: tipoPuntatore === 'touch' ? 'dito' : 'mouse',
            cambiato: false
        };

        const stile = finestra.getComputedStyle(elemento);
        if (stile.position === 'static') {
            elemento.style.position = 'relative';
        }
    }

    function muoviTrascinamento(evento) {
        if (!trascinamento || !elemento) {
            return;
        }

        const dx = Number(evento.dx) || 0;
        const dy = Number(evento.dy) || 0;

        if (Math.abs(dx) > 0 || Math.abs(dy) > 0) {
            trascinamento.cambiato = true;
        }

        trascinamento.left += dx;
        trascinamento.top += dy;
        impostaPosizione({ left: trascinamento.left, top: trascinamento.top });
        if (Number.isFinite(evento.clientX) && Number.isFinite(evento.clientY)) {
            trascinamento.puntatore = { x: evento.clientX, y: evento.clientY };
        }
        onCambiamento(geometria());
    }

    // Primo figlio del contenitore che sta sotto il punto di rilascio: l'elemento va prima di lui.
    function primoFiglioSotto(contenitore, y) {
        for (const figlio of contenitore.children) {
            if (figlio === elemento || figlio === maniglia || IGNORATI_NEL_RILASCIO.includes(figlio.tagName.toLowerCase())) {
                continue;
            }
            const rettangolo = figlio.getBoundingClientRect();
            if (rettangolo.top + rettangolo.height / 2 > y) {
                return figlio;
            }
        }
        return null;
    }

    // Trova dove inserire l'elemento rilasciato nel punto (x, y) dell'anteprima.
    function destinazioneNelPunto(x, y) {
        const visibilita = elemento.style.visibility;
        const manigliaNascosta = maniglia ? maniglia.hidden : true;
        elemento.style.visibility = 'hidden';
        if (maniglia) {
            maniglia.hidden = true;
        }
        const sotto = documento.elementFromPoint(x, y);
        elemento.style.visibility = visibilita;
        if (maniglia) {
            maniglia.hidden = manigliaNascosta;
        }

        if (!sotto || sotto === elemento || elemento.contains(sotto) || sotto === documento.documentElement) {
            return null;
        }

        if (eContenitore(sotto)) {
            return { contenitore: sotto, prima: primoFiglioSotto(sotto, y) };
        }

        // Sopra un elemento non contenitore: si inserisce prima o dopo di lui.
        let riferimento = sotto;
        while (riferimento.parentElement && !eContenitore(riferimento.parentElement)) {
            riferimento = riferimento.parentElement;
        }
        const contenitore = riferimento.parentElement;
        if (!contenitore || riferimento === elemento || riferimento.contains(elemento)) {
            return null;
        }

        const rettangolo = riferimento.getBoundingClientRect();
        const dopo = y > rettangolo.top + rettangolo.height / 2;
        return { contenitore, prima: dopo ? riferimento.nextElementSibling : riferimento };
    }

    // Se l'elemento è rilasciato in un altro contenitore lo sposta davvero lì:
    // così la pagina salvata resta corretta a qualunque larghezza dello schermo.
    function spostaInContenitore(puntatore) {
        if (!puntatore) {
            return null;
        }

        const destinazione = destinazioneNelPunto(puntatore.x, puntatore.y);
        const contenitorePrecedente = elemento.parentElement;
        if (!destinazione || elemento.contains(destinazione.contenitore)) {
            return null;
        }

        let prima = destinazione.prima === elemento ? elemento.nextElementSibling : destinazione.prima;
        while (prima && (prima === maniglia || IGNORATI_NEL_RILASCIO.includes(prima.tagName.toLowerCase()))) {
            prima = prima.nextElementSibling;
        }
        let successivo = elemento.nextElementSibling;
        while (successivo && (successivo === maniglia || IGNORATI_NEL_RILASCIO.includes(successivo.tagName.toLowerCase()))) {
            successivo = successivo.nextElementSibling;
        }
        // Rilasciato nello stesso punto: resta solo lo spostamento libero in pixel.
        if (destinazione.contenitore === contenitorePrecedente && prima === successivo) {
            return null;
        }

        destinazione.contenitore.insertBefore(elemento, prima);
        elemento.style.left = '';
        elemento.style.top = '';
        if (elemento.style.position === 'relative' && originale && originale.position === '') {
            elemento.style.position = '';
        }
        posizione = { left: 0, top: 0 };
        aggiornaManiglia();

        return { precedente: contenitorePrecedente, nuovo: destinazione.contenitore };
    }

    function fineTrascinamento(evento) {
        if (!trascinamento) {
            return;
        }

        const puntatore = evento && Number.isFinite(evento.clientX) && Number.isFinite(evento.clientY)
            ? { x: evento.clientX, y: evento.clientY }
            : trascinamento.puntatore;
        const cambiato = trascinamento.cambiato;
        const spostamento = cambiato ? spostaInContenitore(puntatore) : null;

        const risultato = {
            precedente: trascinamento.precedente,
            posizione: { ...posizione },
            metodo: trascinamento.metodo
        };
        trascinamento = null;

        if (cambiato) {
            if (spostamento) {
                onCambiamento(geometria());
            }
            onFine('drag', risultato, spostamento);
        }
    }

    function avviaRidimensionamento() {
        if (!elemento) {
            return;
        }

        const rettangolo = elemento.getBoundingClientRect();
        ridimensionamento = {
            larghezza: rettangolo.width,
            altezza: rettangolo.height,
            precedente: {
                larghezza: Math.round(rettangolo.width),
                altezza: Math.round(rettangolo.height)
            },
            metodo: 'maniglia',
            cambiato: false
        };
    }

    function muoviRidimensionamento(evento) {
        if (!ridimensionamento || !elemento) {
            return;
        }

        const dx = Number(evento.dx) || 0;
        const dy = Number(evento.dy) || 0;

        if (Math.abs(dx) > 0 || Math.abs(dy) > 0) {
            ridimensionamento.cambiato = true;
        }

        ridimensionamento.larghezza = limita(
            ridimensionamento.larghezza + dx,
            LIMITI_GEOMETRIA.minimo,
            LIMITI_GEOMETRIA.massimo
        );
        ridimensionamento.altezza = limita(
            ridimensionamento.altezza + dy,
            LIMITI_GEOMETRIA.minimo,
            LIMITI_GEOMETRIA.massimo
        );

        applicaDimensione(ridimensionamento.larghezza, ridimensionamento.altezza);
        onCambiamento(geometria());
    }

    function fineRidimensionamento() {
        if (!ridimensionamento) {
            return;
        }

        const risultato = {
            precedente: ridimensionamento.precedente,
            dimensione: geometria().dimensione,
            metodo: ridimensionamento.metodo
        };
        const cambiato = ridimensionamento.cambiato;
        ridimensionamento = null;

        if (cambiato) {
            onFine('resize', risultato);
        }
    }

    function creaManiglia() {
        maniglia = documento.createElement('div');
        maniglia.className = 'editor-v2-maniglia';
        maniglia.setAttribute('data-editor-maniglia', 'true');
        maniglia.setAttribute('aria-hidden', 'true');
        maniglia.hidden = true;
        documento.body.appendChild(maniglia);

        // La maniglia è un bersaglio dedicato da 44 px: il trascinamento
        // parte da qualsiasi punto del suo interno, non solo dal bordo.
        manigliaInteragibile = apiInteract(maniglia).draggable({
            inertia: false,
            listeners: {
                start: avviaRidimensionamento,
                move: muoviRidimensionamento,
                end: fineRidimensionamento
            }
        });
    }

    function seleziona(nuovoElemento) {
        if (!nuovoElemento || nuovoElemento === elemento) {
            aggiornaManiglia();
            return;
        }

        deseleziona();
        elemento = nuovoElemento;
        originale = stileGeometria(elemento);
        luogoOriginale = { contenitore: elemento.parentElement, successivo: elemento.nextSibling };
        posizione = posizioneDaStile();

        interagibile = apiInteract(elemento).draggable({
            inertia: false,
            listeners: {
                start: avviaTrascinamento,
                move: muoviTrascinamento,
                end: fineTrascinamento
            }
        });

        aggiornaManiglia();
    }

    function deseleziona() {
        if (interagibile) {
            interagibile.unset();
            interagibile = null;
        }

        elemento = null;
        originale = null;
        luogoOriginale = null;
        posizione = { left: 0, top: 0 };
        trascinamento = null;
        ridimensionamento = null;

        if (maniglia) {
            maniglia.hidden = true;
        }
    }

    function sposta(dx, dy, metodo = 'pulsanti') {
        if (!elemento) {
            return null;
        }

        const precedente = posizioneDaStile();
        const nuovaPosizione = {
            left: precedente.left + dx,
            top: precedente.top + dy
        };

        impostaPosizione(nuovaPosizione);
        onCambiamento(geometria());

        if (posizione.left === precedente.left && posizione.top === precedente.top) {
            return { bloccato: true };
        }

        return {
            precedente,
            posizione: { ...posizione },
            metodo
        };
    }

    function impostaDimensioni(larghezza, altezza, metodo = 'controlli') {
        if (!elemento) {
            return null;
        }

        const precedente = geometria().dimensione;
        const dimensione = applicaDimensione(larghezza, altezza);
        onCambiamento(geometria());

        return {
            precedente,
            dimensione,
            metodo
        };
    }

    function ripristina() {
        if (!elemento || !originale) {
            return null;
        }

        const precedente = geometria();
        // Se era stato rilasciato in un altro punto della pagina, torna dov'era.
        if (luogoOriginale && luogoOriginale.contenitore && luogoOriginale.contenitore.isConnected) {
            const successivo = luogoOriginale.successivo && luogoOriginale.successivo.parentNode === luogoOriginale.contenitore
                ? luogoOriginale.successivo
                : null;
            if (elemento.parentElement !== luogoOriginale.contenitore || elemento.nextSibling !== successivo) {
                luogoOriginale.contenitore.insertBefore(elemento, successivo);
            }
        }
        ripristinaStile(elemento, originale);
        posizione = posizioneDaStile();
        aggiornaManiglia();
        onCambiamento(geometria());

        return {
            precedente,
            ripristinato: geometria(),
            metodo: 'pulsante'
        };
    }

    const aggiornaSuEvento = () => aggiornaManiglia();
    finestra.addEventListener('scroll', aggiornaSuEvento, true);
    finestra.addEventListener('resize', aggiornaSuEvento);

    creaManiglia();

    return {
        seleziona,
        deseleziona,
        sposta,
        impostaDimensioni,
        ripristina,
        geometria,
        aggiornaManiglia,
        distruggi() {
            deseleziona();
            if (manigliaInteragibile) {
                manigliaInteragibile.unset();
                manigliaInteragibile = null;
            }
            if (maniglia && maniglia.parentNode) {
                maniglia.parentNode.removeChild(maniglia);
            }
            maniglia = null;
            finestra.removeEventListener('scroll', aggiornaSuEvento, true);
            finestra.removeEventListener('resize', aggiornaSuEvento);
        }
    };
}
