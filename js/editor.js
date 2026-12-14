// Selezione e modifiche visuali dentro l'anteprima locale.
import { salvaEvento, salvaPagina } from './api.js';
import { creaGestoreGeometria, LIMITI_GEOMETRIA } from './dragdrop.js';
import { serializzaPagina, dimensioneInByte, DIMENSIONE_MASSIMA_PAGINA } from './salva-pagina.js';
import { creaGestoreVersioni } from './versioni-pagina.js';

const iframe = document.querySelector('#anteprima-pagina');
const areaEditor = document.querySelector('#editor');
const avvisoOrigine = document.querySelector('#avviso-origine');
const selezioneVuota = document.querySelector('#selezione-vuota');
const selezioneDettaglio = document.querySelector('#selezione-dettaglio');
const selezioneTipo = document.querySelector('#selezione-tipo');
const selezioneTesto = document.querySelector('#selezione-testo');
const pulsanteDeseleziona = document.querySelector('#deseleziona');
const notaElemento = document.querySelector('#nota-elemento');
const strumentiModifica = document.querySelector('#strumenti-modifica');
const gruppoTesto = document.querySelector('#gruppo-testo');
const notaTesto = document.querySelector('#nota-testo');
const controlloTesto = document.querySelector('#controllo-testo');
const gruppoFont = document.querySelector('#gruppo-font');
const controlloFont = document.querySelector('#controllo-font');
const gruppoDimensione = document.querySelector('#gruppo-dimensione');
const controlloDimensione = document.querySelector('#controllo-dimensione');
const valoreDimensione = document.querySelector('#valore-dimensione');
const gruppoColori = document.querySelector('#gruppo-colori');
const controlloColoreTesto = document.querySelector('#controllo-colore-testo');
const controlloColoreSfondo = document.querySelector('#controllo-colore-sfondo');
const gruppoDimensioneBottone = document.querySelector('#gruppo-dimensione-bottone');
const controlloDimensioneBottone = document.querySelector('#controllo-dimensione-bottone');
const valoreDimensioneBottone = document.querySelector('#valore-dimensione-bottone');
const controlloLarghezza = document.querySelector('#controllo-larghezza');
const valoreLarghezza = document.querySelector('#valore-larghezza');
const controlloAltezza = document.querySelector('#controllo-altezza');
const valoreAltezza = document.querySelector('#valore-altezza');
const posizioneElemento = document.querySelector('#posizione-elemento');
const dimensioniElemento = document.querySelector('#dimensioni-elemento');
const pulsanteSpostaSu = document.querySelector('#sposta-su');
const pulsanteSpostaGiu = document.querySelector('#sposta-giu');
const pulsanteSpostaSinistra = document.querySelector('#sposta-sinistra');
const pulsanteSpostaDestra = document.querySelector('#sposta-destra');
const pulsanteRipristinaGeometria = document.querySelector('#ripristina-geometria');
const avvisiAccessibilita = document.querySelector('#avvisi-accessibilita');
const avvisoContrasto = document.querySelector('#avviso-contrasto');
const avvisoTarget = document.querySelector('#avviso-target');
const statoSalvataggio = document.querySelector('#stato-salvataggio');
const pulsanteSalvaPagina = document.querySelector('#salva-pagina');
const statoPagina = document.querySelector('#stato-pagina');
const nomeVersioneAttiva = document.querySelector('#nome-versione-attiva');
const linkPaginaSalvata = document.querySelector('#apri-pagina-salvata');
const elencoVersioni = document.querySelector('#elenco-versioni');
const avvisoNessunaVersione = document.querySelector('#nessuna-versione');

const SELEZIONI_BLOCCO = [
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'img', 'svg', 'button', 'a',
    'ul', 'ol', 'li', 'video', 'audio', 'iframe', 'table', 'form', 'input',
    'textarea', 'select', 'label', 'figure', 'figcaption', 'blockquote', 'pre',
    'code', 'section', 'article', 'header', 'footer', 'nav', 'div'
].join(',');

const ELEMENTI_DA_IGNORARE = 'script,style,head,meta,link,title';
const ELEMENTI_SENZA_TESTO = ['img', 'svg', 'video', 'audio', 'iframe'];
const ELEMENTI_TESTO_SEMPLICE = [
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'a', 'button', 'li', 'label',
    'span', 'figcaption', 'blockquote', 'pre', 'code', 'td', 'th', 'div', 'section'
];
const FONT_STACK = {
    'Arial': 'Arial, sans-serif',
    'Verdana': 'Verdana, sans-serif',
    'Georgia': 'Georgia, serif',
    'Courier New': '"Courier New", monospace',
    'Times New Roman': '"Times New Roman", serif'
};
const LIMITI = {
    testo: { minimo: 12, massimo: 48 },
    bottone: { minimo: 44, massimo: 96 }
};

let documentoAnteprima = null;
let documentoCollegato = null;
let elementoSelezionato = null;
let elementoHover = null;
let gestoreGeometria = null;
let gestoreDocumento = null;
let generazioneAnteprima = 0;
let geometriaPrimaControlli = null;
const promesseInteract = new WeakMap();
let avvisiCorrenti = [];
let testoIniziale = '';
let timerStato = null;
let modificheNonSalvate = false;
// Con frecce o rotellina un cursore cambia molte volte: si registra un solo evento a fine regolazione.
const RITARDO_REGOLAZIONE = 800;
let regolazioneInAttesa = null;

const idSessione = areaEditor ? Number(areaEditor.dataset.sessione) : 0;

function tagDi(elemento) {
    return elemento.tagName.toLowerCase();
}

function nomeTipo(elemento) {
    const nomi = {
        h1: 'Titolo principale',
        h2: 'Titolo',
        h3: 'Sottotitolo',
        h4: 'Titolo',
        h5: 'Titolo',
        h6: 'Titolo',
        p: 'Testo',
        img: 'Immagine',
        svg: 'Immagine',
        button: 'Bottone',
        a: 'Collegamento',
        ul: 'Elenco',
        ol: 'Elenco numerato',
        li: 'Voce di elenco',
        video: 'Video',
        audio: 'Audio',
        iframe: 'Contenuto incorporato',
        table: 'Tabella',
        form: 'Modulo',
        input: 'Campo',
        textarea: 'Area di testo',
        select: 'Menu a tendina',
        label: 'Etichetta',
        figure: 'Figura',
        figcaption: 'Didascalia',
        blockquote: 'Citazione',
        pre: 'Blocco di codice',
        code: 'Codice',
        section: 'Sezione',
        article: 'Articolo',
        header: 'Intestazione',
        footer: 'Piè di pagina',
        nav: 'Menu di navigazione',
        div: 'Blocco'
    };

    return nomi[tagDi(elemento)] || elemento.tagName.toUpperCase();
}

function testoBreve(testo, massimo = 80) {
    const pulito = (testo || '').replace(/\s+/g, ' ').trim();
    if (pulito === '') {
        return '';
    }

    return pulito.length > massimo ? pulito.slice(0, massimo - 3) + '...' : pulito;
}

function descrizione(elemento) {
    const tag = tagDi(elemento);

    if (tag === 'img') {
        const alt = testoBreve(elemento.getAttribute('alt') || '');
        if (alt !== '') {
            return alt;
        }
        const src = elemento.getAttribute('src') || '';
        const nomeFile = src.split('/').pop() || '';
        return nomeFile !== '' ? 'Immagine: ' + nomeFile : 'Immagine senza descrizione';
    }

    if (tag === 'svg') {
        return testoBreve(elemento.getAttribute('aria-label') || '') || 'Immagine vettoriale';
    }

    if (tag === 'video' || tag === 'audio') {
        return testoBreve(elemento.getAttribute('aria-label') || elemento.getAttribute('title') || '')
            || 'Contenuto multimediale';
    }

    if (tag === 'input' || tag === 'textarea' || tag === 'select') {
        return testoBreve(
            elemento.getAttribute('placeholder')
            || elemento.getAttribute('aria-label')
            || elemento.value
            || ''
        ) || 'Campo senza etichetta';
    }

    if (tag === 'iframe') {
        return testoBreve(elemento.getAttribute('title') || '') || 'Contenuto incorporato';
    }

    return testoBreve(elemento.textContent || '') || 'Elemento senza testo';
}

function creaSelettore(elemento) {
    if (!elemento || !documentoAnteprima) {
        return '';
    }

    const parti = [];
    let nodo = elemento;

    while (nodo && nodo.nodeType === 1 && nodo !== documentoAnteprima.body && nodo !== documentoAnteprima.documentElement) {
        let parte = tagDi(nodo);

        if (nodo.id) {
            parte = '#' + nodo.id.replace(/([^\w-])/g, '\\$1');
            parti.unshift(parte);
            break;
        }

        const genitore = nodo.parentElement;
        if (genitore) {
            const fratelli = Array.from(genitore.children).filter((figlio) => figlio.tagName === nodo.tagName);
            if (fratelli.length > 1) {
                parte += ':nth-of-type(' + (fratelli.indexOf(nodo) + 1) + ')';
            }
        }

        parti.unshift(parte);
        nodo = nodo.parentElement;
    }

    let selettore = parti.join(' > ');
    if (selettore === '') {
        selettore = tagDi(elemento);
    }

    return selettore.length > 255 ? selettore.slice(-255) : selettore;
}

function elementoTestoModificabile(elemento) {
    return ELEMENTI_TESTO_SEMPLICE.includes(tagDi(elemento)) && elemento.children.length === 0;
}

function elementoConDimensioneBottone(elemento) {
    return tagDi(elemento) === 'button' || tagDi(elemento) === 'a';
}

function elementoInterattivo(elemento) {
    return ['button', 'a', 'input', 'select', 'textarea'].includes(tagDi(elemento));
}

function limita(valore, minimo, massimo) {
    return Math.min(massimo, Math.max(minimo, valore));
}

function arrotondaCanale(valore) {
    return limita(Math.round(valore), 0, 255);
}

function parseColore(valore) {
    if (!valore) {
        return null;
    }

    const esadecimale = String(valore).trim().match(/^#([0-9a-f]{6})$/i);
    if (esadecimale) {
        return [
            parseInt(esadecimale[1].slice(0, 2), 16),
            parseInt(esadecimale[1].slice(2, 4), 16),
            parseInt(esadecimale[1].slice(4, 6), 16),
            1
        ];
    }

    const rgb = String(valore).match(/^rgba?\(([^)]+)\)$/i);
    if (!rgb) {
        return null;
    }

    const parti = rgb[1].split(',').map((parte) => Number(parte.trim()));
    if (parti.length < 3 || parti.some((parte) => !Number.isFinite(parte))) {
        return null;
    }

    return [
        arrotondaCanale(parti[0]),
        arrotondaCanale(parti[1]),
        arrotondaCanale(parti[2]),
        parti.length > 3 ? limita(parti[3], 0, 1) : 1
    ];
}

function mescolaConSfondo(colore, sfondo) {
    const alpha = colore[3] === undefined ? 1 : colore[3];
    if (alpha >= 1) {
        return [colore[0], colore[1], colore[2]];
    }

    return [
        Math.round(colore[0] * alpha + sfondo[0] * (1 - alpha)),
        Math.round(colore[1] * alpha + sfondo[1] * (1 - alpha)),
        Math.round(colore[2] * alpha + sfondo[2] * (1 - alpha))
    ];
}

function coloreSfondoEffettivo(elemento) {
    const finestra = documentoAnteprima ? documentoAnteprima.defaultView : null;
    if (!finestra) {
        return [255, 255, 255];
    }

    let nodo = elemento;
    while (nodo && nodo.nodeType === 1) {
        const colore = parseColore(finestra.getComputedStyle(nodo).backgroundColor);
        if (colore && colore[3] > 0) {
            return mescolaConSfondo(colore, [255, 255, 255]);
        }
        nodo = nodo.parentElement;
    }

    return [255, 255, 255];
}

function coloreInHex(valore) {
    // Accetta sia una stringa CSS sia un colore già calcolato [r, g, b].
    const colore = Array.isArray(valore) ? [...valore.slice(0, 3), 1] : parseColore(valore);
    if (!colore) {
        return '#000000';
    }

    const rgb = mescolaConSfondo(colore, [255, 255, 255]);
    return '#' + rgb.map((canale) => canale.toString(16).padStart(2, '0')).join('');
}

function canaleLuminanza(canale) {
    const normalizzato = canale / 255;
    return normalizzato <= 0.03928
        ? normalizzato / 12.92
        : Math.pow((normalizzato + 0.055) / 1.055, 2.4);
}

function luminanza(colore) {
    return 0.2126 * canaleLuminanza(colore[0])
        + 0.7152 * canaleLuminanza(colore[1])
        + 0.0722 * canaleLuminanza(colore[2]);
}

function rapportoContrasto(coloreTesto, coloreSfondo) {
    const luminanzaTesto = luminanza(coloreTesto);
    const luminanzaSfondo = luminanza(coloreSfondo);

    return (Math.max(luminanzaTesto, luminanzaSfondo) + 0.05)
        / (Math.min(luminanzaTesto, luminanzaSfondo) + 0.05);
}

function controllaContrasto(elemento) {
    if (!documentoAnteprima || ELEMENTI_SENZA_TESTO.includes(tagDi(elemento))) {
        return null;
    }

    const tag = tagDi(elemento);
    if (elemento.textContent.trim() === '' && !['input', 'textarea', 'select'].includes(tag)) {
        return null;
    }

    const stile = documentoAnteprima.defaultView.getComputedStyle(elemento);
    const coloreTesto = parseColore(stile.color);
    if (!coloreTesto) {
        return null;
    }

    const coloreSfondo = coloreSfondoEffettivo(elemento);
    const testoVisibile = mescolaConSfondo(coloreTesto, coloreSfondo);
    const rapporto = rapportoContrasto(testoVisibile, coloreSfondo);
    const dimensione = parseFloat(stile.fontSize) || 16;
    const peso = parseInt(stile.fontWeight, 10) || 400;
    const testoGrande = dimensione >= 24 || (dimensione >= 18.66 && peso >= 700);
    const soglia = testoGrande ? 3 : 4.5;

    if (rapporto < soglia) {
        return 'Contrasto insufficiente (' + rapporto.toFixed(1) + ':1): serve almeno '
            + soglia.toFixed(1) + ':1.';
    }

    return null;
}

function controllaTarget(elemento) {
    if (!elementoInterattivo(elemento)) {
        return null;
    }

    const rettangolo = elemento.getBoundingClientRect();
    if (rettangolo.width === 0 && rettangolo.height === 0) {
        return null;
    }

    if (rettangolo.width < 44 || rettangolo.height < 44) {
        return 'Controllo troppo piccolo (' + Math.round(rettangolo.width) + '×'
            + Math.round(rettangolo.height) + ' px): servono almeno 44×44 px.';
    }

    return null;
}

function mostraVuoto() {
    if (selezioneVuota) {
        selezioneVuota.hidden = false;
    }
    if (selezioneDettaglio) {
        selezioneDettaglio.hidden = true;
    }
    if (avvisiAccessibilita) {
        avvisiAccessibilita.hidden = true;
    }
    if (statoSalvataggio) {
        statoSalvataggio.textContent = '';
        statoSalvataggio.classList.remove('stato-errore');
    }
    avvisiCorrenti = [];
}

function mostraDettaglio(elemento) {
    if (selezioneTipo) {
        selezioneTipo.textContent = nomeTipo(elemento);
    }
    if (selezioneTesto) {
        selezioneTesto.textContent = descrizione(elemento);
    }
    if (selezioneVuota) {
        selezioneVuota.hidden = true;
    }
    if (selezioneDettaglio) {
        selezioneDettaglio.hidden = false;
    }
}

function mostraAvvisoOrigine() {
    if (avvisoOrigine) {
        avvisoOrigine.hidden = false;
    }
    if (selezioneVuota) {
        selezioneVuota.hidden = true;
    }
    if (selezioneDettaglio) {
        selezioneDettaglio.hidden = true;
    }
    if (avvisiAccessibilita) {
        avvisiAccessibilita.hidden = true;
    }
    avvisiCorrenti = [];
}

function nascondiAvvisoOrigine() {
    if (avvisoOrigine) {
        avvisoOrigine.hidden = true;
    }
    mostraVuoto();
}

function pulisciHover() {
    if (elementoHover) {
        elementoHover.classList.remove('editor-v2-hover');
        elementoHover = null;
    }
}

function pulisciSelezione() {
    registraRegolazioneInAttesa();
    if (gestoreGeometria) {
        gestoreGeometria.deseleziona();
    }
    if (documentoAnteprima) {
        documentoAnteprima.querySelectorAll('[data-editor-selezionato="true"]').forEach((elemento) => {
            elemento.removeAttribute('data-editor-selezionato');
        });
    }
    elementoSelezionato = null;
    geometriaPrimaControlli = null;
    testoIniziale = '';
    pulisciHover();
}

function deseleziona() {
    pulisciSelezione();
    mostraVuoto();
}

function seleziona(elemento) {
    if (elemento === elementoSelezionato) {
        return;
    }

    pulisciSelezione();
    elemento.setAttribute('data-editor-selezionato', 'true');
    elementoSelezionato = elemento;
    if (gestoreGeometria) {
        gestoreGeometria.seleziona(elemento);
    }
    mostraDettaglio(elemento);
    popolaControlli(elemento);
    aggiornaAvvisiAccessibilita();
}

function trovaBlocco(target) {
    if (!target || target.nodeType !== 1 || !target.closest) {
        return null;
    }

    if (target.closest('[data-editor-maniglia]')) {
        return null;
    }

    const blocco = target.closest(SELEZIONI_BLOCCO);
    if (!blocco || blocco === documentoAnteprima.body || blocco === documentoAnteprima.documentElement) {
        return null;
    }

    if (blocco.closest(ELEMENTI_DA_IGNORARE)) {
        return null;
    }

    return blocco;
}

function gestisciClick(evento) {
    evento.preventDefault();
    evento.stopPropagation();

    if (evento.target && evento.target.closest && evento.target.closest('[data-editor-maniglia]')) {
        return;
    }

    const blocco = trovaBlocco(evento.target);
    if (blocco) {
        seleziona(blocco);
    } else {
        deseleziona();
    }
}

function gestisciMouseOver(evento) {
    const blocco = trovaBlocco(evento.target);
    if (!blocco || blocco === elementoSelezionato) {
        pulisciHover();
        return;
    }

    if (elementoHover === blocco) {
        return;
    }

    pulisciHover();
    elementoHover = blocco;
    elementoHover.classList.add('editor-v2-hover');
}

function gestisciMouseOut(evento) {
    if (!elementoHover) {
        return;
    }

    const relativo = evento.relatedTarget;
    if (relativo && (relativo === elementoHover || elementoHover.contains(relativo))) {
        return;
    }

    pulisciHover();
}

function iniettaStile(documento) {
    let stile = documento.getElementById('stile-editor-v2');
    if (!stile) {
        stile = documento.createElement('style');
        stile.id = 'stile-editor-v2';
    }

    stile.textContent = `
        [data-editor-selezionato="true"] {
            outline: 3px solid #f59e0b !important;
            outline-offset: 3px !important;
            box-shadow: 0 0 0 6px rgba(245, 158, 11, 0.18) !important;
            cursor: move !important;
            user-select: none !important;
            -webkit-user-select: none !important;
            touch-action: none !important;
        }

        .editor-v2-hover {
            outline: 2px dashed #1d4ed8 !important;
            outline-offset: 2px !important;
            cursor: pointer !important;
        }

        .editor-v2-maniglia {
            position: fixed !important;
            z-index: 2147483647 !important;
            width: 44px !important;
            height: 44px !important;
            margin: 0 !important;
            padding: 0 !important;
            background: transparent !important;
            border: 0 !important;
            cursor: nwse-resize !important;
            touch-action: none !important;
        }

        .editor-v2-maniglia::after {
            content: "" !important;
            position: absolute !important;
            top: 50% !important;
            left: 50% !important;
            width: 16px !important;
            height: 16px !important;
            margin: -8px 0 0 -8px !important;
            background: #f59e0b !important;
            border: 2px solid #ffffff !important;
            border-radius: 4px !important;
            box-shadow: 0 0 0 2px rgba(31, 41, 55, 0.45) !important;
        }
    `;

    (documento.head || documento.documentElement).appendChild(stile);
}

function fontCorrente(fontFamily) {
    const valore = (fontFamily || '').toLowerCase();
    for (const nome of Object.keys(FONT_STACK)) {
        if (valore.includes(nome.toLowerCase())) {
            return nome;
        }
    }
    return '';
}

function aggiornaAvvisiAccessibilita() {
    avvisiCorrenti = [];

    if (!elementoSelezionato || !documentoAnteprima) {
        if (avvisiAccessibilita) {
            avvisiAccessibilita.hidden = true;
        }
        if (avvisoContrasto) {
            avvisoContrasto.hidden = true;
        }
        if (avvisoTarget) {
            avvisoTarget.hidden = true;
        }
        return avvisiCorrenti;
    }

    const messaggioContrasto = controllaContrasto(elementoSelezionato);
    const messaggioTarget = controllaTarget(elementoSelezionato);

    if (avvisoContrasto) {
        avvisoContrasto.textContent = messaggioContrasto || '';
        avvisoContrasto.hidden = messaggioContrasto === null;
    }
    if (avvisoTarget) {
        avvisoTarget.textContent = messaggioTarget || '';
        avvisoTarget.hidden = messaggioTarget === null;
    }

    if (messaggioContrasto !== null) {
        avvisiCorrenti.push('contrasto');
    }
    if (messaggioTarget !== null) {
        avvisiCorrenti.push('target');
    }

    if (avvisiAccessibilita) {
        avvisiAccessibilita.hidden = avvisiCorrenti.length === 0;
    }

    aggiornaControlliGeometria();
    if (gestoreGeometria) {
        gestoreGeometria.aggiornaManiglia();
    }

    return avvisiCorrenti;
}

function popolaControlli(elemento) {
    if (!elemento || !documentoAnteprima) {
        return;
    }

    const stile = documentoAnteprima.defaultView.getComputedStyle(elemento);
    const tag = tagDi(elemento);
    const senzaTesto = ELEMENTI_SENZA_TESTO.includes(tag);
    const testoModificabile = elementoTestoModificabile(elemento);

    if (strumentiModifica) {
        strumentiModifica.hidden = false;
    }
    if (notaElemento) {
        notaElemento.hidden = !senzaTesto;
    }

    if (senzaTesto) {
        if (gruppoTesto) {
            gruppoTesto.hidden = true;
        }
        if (notaTesto) {
            notaTesto.hidden = true;
        }
        if (gruppoFont) {
            gruppoFont.hidden = true;
        }
        if (gruppoDimensione) {
            gruppoDimensione.hidden = true;
        }
        if (gruppoColori) {
            gruppoColori.hidden = true;
        }
        if (gruppoDimensioneBottone) {
            gruppoDimensioneBottone.hidden = true;
        }
        if (controlloTesto) {
            controlloTesto.disabled = true;
            controlloTesto.value = '';
        }
        testoIniziale = '';
        aggiornaControlliGeometria();
        aggiornaAvvisiAccessibilita();
        return;
    }

    if (gruppoTesto) {
        gruppoTesto.hidden = !testoModificabile;
    }
    if (notaTesto) {
        notaTesto.hidden = testoModificabile;
    }
    if (controlloTesto) {
        controlloTesto.disabled = !testoModificabile;
        controlloTesto.value = testoModificabile ? elemento.textContent.trim() : '';
    }
    testoIniziale = testoModificabile ? elemento.textContent.trim() : '';

    if (gruppoFont) {
        gruppoFont.hidden = false;
    }
    if (gruppoDimensione) {
        gruppoDimensione.hidden = false;
    }
    if (gruppoColori) {
        gruppoColori.hidden = false;
    }

    if (controlloFont) {
        controlloFont.value = fontCorrente(stile.fontFamily);
    }

    if (controlloDimensione && valoreDimensione) {
        const dimensione = limita(Math.round(parseFloat(stile.fontSize) || 16), LIMITI.testo.minimo, LIMITI.testo.massimo);
        controlloDimensione.value = String(dimensione);
        valoreDimensione.textContent = dimensione + ' px';
    }

    if (controlloColoreTesto) {
        controlloColoreTesto.value = coloreInHex(stile.color);
    }
    if (controlloColoreSfondo) {
        controlloColoreSfondo.value = coloreInHex(coloreSfondoEffettivo(elemento));
    }

    const conDimensioneBottone = elementoConDimensioneBottone(elemento);
    if (gruppoDimensioneBottone) {
        gruppoDimensioneBottone.hidden = !conDimensioneBottone;
    }
    if (conDimensioneBottone && controlloDimensioneBottone && valoreDimensioneBottone) {
        const altezza = Math.round(elemento.getBoundingClientRect().height);
        const dimensione = limita(altezza || LIMITI.bottone.minimo, LIMITI.bottone.minimo, LIMITI.bottone.massimo);
        controlloDimensioneBottone.value = String(dimensione);
        valoreDimensioneBottone.textContent = dimensione + ' px';
    }

    aggiornaAvvisiAccessibilita();
}

function aggiornaControlliGeometria() {
    if (!elementoSelezionato || !gestoreGeometria) {
        return;
    }

    const geometria = gestoreGeometria.geometria();
    const larghezza = limita(
        geometria.dimensione.larghezza,
        LIMITI_GEOMETRIA.minimo,
        LIMITI_GEOMETRIA.massimo
    );
    const altezza = limita(
        geometria.dimensione.altezza,
        LIMITI_GEOMETRIA.minimo,
        LIMITI_GEOMETRIA.massimo
    );

    if (controlloLarghezza) {
        controlloLarghezza.value = String(larghezza);
    }
    if (valoreLarghezza) {
        valoreLarghezza.textContent = larghezza + ' px';
    }
    if (controlloAltezza) {
        controlloAltezza.value = String(altezza);
    }
    if (valoreAltezza) {
        valoreAltezza.textContent = altezza + ' px';
    }
    if (posizioneElemento) {
        posizioneElemento.textContent = 'Posizione: '
            + geometria.posizione.left + ', ' + geometria.posizione.top + ' px';
    }
    if (dimensioniElemento) {
        dimensioniElemento.textContent = 'Dimensione: '
            + geometria.dimensione.larghezza + ' × ' + geometria.dimensione.altezza + ' px';
    }

    if (controlloDimensioneBottone && valoreDimensioneBottone && elementoConDimensioneBottone(elementoSelezionato)) {
        const dimensione = limita(
            geometria.dimensione.altezza,
            LIMITI.bottone.minimo,
            LIMITI.bottone.massimo
        );
        controlloDimensioneBottone.value = String(dimensione);
        valoreDimensioneBottone.textContent = dimensione + ' px';
    }
}

function spostaConPulsanti(dx, dy) {
    if (!elementoSelezionato || !gestoreGeometria) {
        return;
    }

    const risultato = gestoreGeometria.sposta(dx, dy, 'pulsanti');
    if (!risultato) {
        return;
    }
    if (risultato.bloccato) {
        mostraStatoSalvataggio('L\'elemento è già al bordo della pagina: non può andare oltre.');
        return;
    }

    aggiornaControlliGeometria();
    registraModifica('drag', risultato);
}

function applicaDimensioniControlli(salva) {
    if (!elementoSelezionato || !gestoreGeometria || !controlloLarghezza || !controlloAltezza) {
        return null;
    }

    const larghezza = Number(controlloLarghezza.value);
    const altezza = Number(controlloAltezza.value);
    const valida = Number.isInteger(larghezza)
        && Number.isInteger(altezza)
        && larghezza >= LIMITI_GEOMETRIA.minimo
        && larghezza <= LIMITI_GEOMETRIA.massimo
        && altezza >= LIMITI_GEOMETRIA.minimo
        && altezza <= LIMITI_GEOMETRIA.massimo;

    if (!valida) {
        if (salva) {
            erroreControllo(
                'Larghezza e altezza devono essere tra 44 e 1000 px.',
                'resize',
                { larghezza, altezza }
            );
        }
        return null;
    }

    if (geometriaPrimaControlli === null) {
        geometriaPrimaControlli = gestoreGeometria.geometria();
    }

    const risultato = gestoreGeometria.impostaDimensioni(larghezza, altezza, 'controlli');
    if (!risultato) {
        return null;
    }

    if (salva) {
        const precedente = geometriaPrimaControlli
            ? geometriaPrimaControlli.dimensione
            : risultato.precedente;
        programmaRegolazione('resize', () => {
            geometriaPrimaControlli = null;
            registraModifica('resize', {
                precedente,
                dimensione: gestoreGeometria ? gestoreGeometria.geometria().dimensione : risultato.dimensione,
                metodo: 'controlli'
            });
        });
    }

    return risultato.dimensione;
}

function nomeContenitore(contenitore) {
    if (!contenitore || tagDi(contenitore) === 'body') {
        return 'pagina';
    }

    // Il nome viene dall'etichetta o dal titolo del contenitore, o di uno dei suoi genitori vicini.
    let nodo = contenitore;
    for (let livello = 0; livello < 3 && nodo && tagDi(nodo) !== 'body'; livello++) {
        const titolo = nodo.querySelector(':scope > h1, :scope > h2, :scope > h3, :scope > h4, :scope > legend, :scope > figcaption');
        const nome = testoBreve(nodo.getAttribute('aria-label') || (titolo ? titolo.textContent : ''), 40);
        if (nome !== '') {
            return nome;
        }
        nodo = nodo.parentElement;
    }

    return nomeTipo(contenitore);
}

function registraModificaGeometria(tipo, risultato, spostamento = null) {
    if (!spostamento) {
        registraModifica(tipo, risultato);
        return;
    }

    // L'elemento è stato messo in un altro contenitore: il selettore cambia, quindi si aggiorna il pannello.
    if (elementoSelezionato) {
        mostraDettaglio(elementoSelezionato);
    }
    registraModifica(tipo, {
        ...risultato,
        contenitore_precedente: creaSelettore(spostamento.precedente),
        contenitore: creaSelettore(spostamento.nuovo)
    }, {
        messaggio: 'Elemento spostato in: ' + nomeContenitore(spostamento.nuovo) + '.'
    });
}

function ripristinaGeometria() {
    if (!elementoSelezionato || !gestoreGeometria) {
        return;
    }

    const risultato = gestoreGeometria.ripristina();
    if (!risultato) {
        return;
    }

    geometriaPrimaControlli = null;
    aggiornaControlliGeometria();
    registraModifica('drag', {
        ...risultato,
        ripristino: true
    }, {
        esito: 'annullato',
        messaggio: 'Posizione e dimensione ripristinate.'
    });
}

function mostraStatoSalvataggio(messaggio, errore = false) {
    if (!statoSalvataggio) {
        return;
    }

    statoSalvataggio.textContent = messaggio;
    statoSalvataggio.classList.toggle('stato-errore', errore);

    if (timerStato !== null) {
        clearTimeout(timerStato);
        timerStato = null;
    }

    if (messaggio !== '') {
        timerStato = setTimeout(() => {
            if (statoSalvataggio) {
                statoSalvataggio.textContent = '';
                statoSalvataggio.classList.remove('stato-errore');
            }
        }, 5000);
    }
}

function notificaEventoSalvato() {
    document.dispatchEvent(new CustomEvent('analisi:evento-salvato'));
}

async function registraErroreModifica(tipoModifica, dettagli, messaggio) {
    if (!idSessione || !elementoSelezionato) {
        return;
    }

    const selettore = creaSelettore(elementoSelezionato);

    try {
        await salvaEvento({
            sessione_id: idSessione,
            tipo: 'errore',
            target: selettore,
            valore: JSON.stringify({
                tipo_modifica: tipoModifica,
                messaggio,
                ...dettagli
            }),
            esito: 'errore'
        });
        notificaEventoSalvato();
    } catch (errore) {
        // Il messaggio di validazione è già visibile: evitiamo un secondo avviso.
    }
}

async function registraModifica(tipo, dettagli, opzioni = {}) {
    if (!idSessione || !elementoSelezionato) {
        return;
    }

    // Una regolazione ancora in attesa va registrata prima, per mantenere l'ordine delle azioni.
    registraRegolazioneInAttesa();

    segnaModificheNonSalvate();

    const selettore = creaSelettore(elementoSelezionato);
    const avvisi = aggiornaAvvisiAccessibilita();
    const esito = opzioni.esito || (avvisi.length > 0 ? 'parziale' : 'ok');
    const valore = JSON.stringify({
        elemento: nomeTipo(elementoSelezionato),
        selettore,
        ...dettagli,
        avvisi
    });

    mostraStatoSalvataggio('Salvataggio...');

    try {
        await salvaEvento({
            sessione_id: idSessione,
            tipo,
            target: selettore,
            valore,
            esito
        });
        notificaEventoSalvato();
        mostraStatoSalvataggio(
            opzioni.messaggio
            || (esito === 'ok'
                ? 'Modifica salvata.'
                : 'Modifica salvata con un avviso di accessibilità.')
        );
    } catch (errore) {
        mostraStatoSalvataggio('Modifica applicata, ma non salvata: ' + errore.message, true);
    }
}

function mostraStatoPagina(messaggio, errore = false) {
    if (!statoPagina) {
        return;
    }

    statoPagina.textContent = messaggio;
    statoPagina.classList.toggle('stato-errore', errore);
}

function segnaModificheNonSalvate() {
    modificheNonSalvate = true;
    mostraStatoPagina('Ci sono modifiche non ancora salvate nella pagina.');
}

function oraBreve(data) {
    return data.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' });
}

// Prima di aprire un'altra versione: le modifiche non salvate andrebbero perse.
function confermaCambioVersione() {
    registraRegolazioneInAttesa();
    if (modificheNonSalvate && !window.confirm(
        'Ci sono modifiche non salvate: se apri un\'altra versione le perdi. Vuoi continuare?'
    )) {
        return false;
    }

    deseleziona();
    modificheNonSalvate = false;
    mostraStatoPagina('');
    return true;
}

async function registraAperturaVersione(numero) {
    if (!idSessione) {
        return;
    }

    try {
        await salvaEvento({
            sessione_id: idSessione,
            tipo: 'apri_versione',
            target: 'pagina',
            valore: JSON.stringify({ versione: numero === 0 ? 'originale' : numero }),
            esito: 'ok'
        });
        notificaEventoSalvato();
    } catch (errore) {
        // La versione è comunque aperta: l'evento mancante non blocca lo studente.
    }
}

const gestoreVersioni = creaGestoreVersioni({
    elenco: elencoVersioni,
    nomeAttiva: nomeVersioneAttiva,
    linkNuovaScheda: linkPaginaSalvata,
    avvisoNessuna: avvisoNessunaVersione,
    iframe,
    primaDiCambiare: confermaCambioVersione,
    dopoCambio: registraAperturaVersione
});

async function salvaPaginaCorrente() {
    if (!idSessione || !documentoAnteprima) {
        mostraStatoPagina('L\'anteprima non è pronta: attendi il caricamento della pagina.', true);
        return;
    }

    deseleziona();

    let html;
    try {
        html = serializzaPagina(documentoAnteprima);
    } catch (errore) {
        mostraStatoPagina('Pagina non salvata: ' + errore.message, true);
        return;
    }

    if (dimensioneInByte(html) > DIMENSIONE_MASSIMA_PAGINA) {
        mostraStatoPagina('Pagina non salvata: è troppo grande (massimo 2 MB).', true);
        return;
    }

    if (pulsanteSalvaPagina) {
        pulsanteSalvaPagina.disabled = true;
    }
    mostraStatoPagina('Salvataggio della pagina...');

    try {
        const risultato = await salvaPagina(idSessione, html);
        modificheNonSalvate = false;
        notificaEventoSalvato();
        const versione = risultato.versione_salvata;
        mostraStatoPagina(versione.etichetta + ' salvata alle ' + oraBreve(new Date()) + '. Nell\'anteprima vedi la versione salvata.');
        if (gestoreVersioni) {
            gestoreVersioni.mostraNuovaVersione(versione);
        } else {
            iframe.src = versione.url;
        }
    } catch (errore) {
        mostraStatoPagina('Pagina non salvata: ' + errore.message, true);
    } finally {
        if (pulsanteSalvaPagina) {
            pulsanteSalvaPagina.disabled = false;
        }
    }
}

function programmaRegolazione(chiave, registra) {
    if (!elementoSelezionato) {
        return;
    }

    if (regolazioneInAttesa && regolazioneInAttesa.chiave !== chiave) {
        registraRegolazioneInAttesa();
    }
    if (regolazioneInAttesa) {
        clearTimeout(regolazioneInAttesa.timer);
    }

    segnaModificheNonSalvate();
    regolazioneInAttesa = {
        chiave,
        registra,
        timer: setTimeout(registraRegolazioneInAttesa, RITARDO_REGOLAZIONE)
    };
}

function registraRegolazioneInAttesa() {
    if (!regolazioneInAttesa) {
        return;
    }

    const { registra, timer } = regolazioneInAttesa;
    clearTimeout(timer);
    regolazioneInAttesa = null;
    registra();
}

function avvisaUscitaSenzaSalvare(evento) {
    registraRegolazioneInAttesa();
    if (!modificheNonSalvate) {
        return;
    }

    evento.preventDefault();
    evento.returnValue = '';
}

function testoValido(valore) {
    return typeof valore === 'string' && valore.trim().length > 0 && valore.length <= 500;
}

function coloreValido(valore) {
    return /^#[0-9a-f]{6}$/i.test(String(valore));
}

function fontValido(valore) {
    return valore === '' || Object.prototype.hasOwnProperty.call(FONT_STACK, valore);
}

function dimensioneValida(valore, proprieta) {
    const limiti = LIMITI[proprieta];
    const numero = Number(valore);

    return Number.isInteger(numero)
        && numero >= limiti.minimo
        && numero <= limiti.massimo;
}

function erroreControllo(messaggio, tipoModifica, dettagli) {
    mostraStatoSalvataggio(messaggio, true);
    registraErroreModifica(tipoModifica, dettagli, messaggio);

    if (elementoSelezionato) {
        popolaControlli(elementoSelezionato);
    }
}

function applicaTesto(salva) {
    if (!elementoSelezionato || !controlloTesto) {
        return;
    }

    const valore = controlloTesto.value;
    if (!testoValido(valore)) {
        if (salva) {
            erroreControllo('Il testo deve contenere da 1 a 500 caratteri.', 'modifica_testo', { testo: valore });
        }
        return;
    }

    const precedente = testoIniziale;
    elementoSelezionato.textContent = valore;
    mostraDettaglio(elementoSelezionato);
    aggiornaAvvisiAccessibilita();

    if (salva) {
        testoIniziale = valore;
        registraModifica('modifica_testo', { testo: valore, precedente });
    }
}

function applicaFont() {
    if (!elementoSelezionato || !controlloFont) {
        return false;
    }

    const valore = controlloFont.value;
    if (!fontValido(valore)) {
        erroreControllo('Il carattere scelto non è previsto.', 'modifica_font', { font: valore });
        return false;
    }

    elementoSelezionato.style.fontFamily = valore === '' ? '' : FONT_STACK[valore];
    aggiornaAvvisiAccessibilita();
    registraModifica('modifica_font', { font: valore === '' ? 'Predefinito' : valore });
    return true;
}

function applicaDimensioneTesto() {
    if (!elementoSelezionato || !controlloDimensione || !valoreDimensione) {
        return null;
    }

    const valore = Number(controlloDimensione.value);
    if (!dimensioneValida(valore, 'testo')) {
        erroreControllo('La dimensione del testo deve essere tra 12 e 48 px.', 'modifica_dimensione', {
            proprieta: 'testo',
            dimensione: controlloDimensione.value
        });
        return null;
    }

    elementoSelezionato.style.fontSize = valore + 'px';
    valoreDimensione.textContent = valore + ' px';
    aggiornaAvvisiAccessibilita();
    return valore;
}

function applicaDimensioneBottone() {
    if (!elementoSelezionato || !controlloDimensioneBottone || !valoreDimensioneBottone) {
        return null;
    }

    const valore = Number(controlloDimensioneBottone.value);
    if (!dimensioneValida(valore, 'bottone')) {
        erroreControllo('La dimensione del bottone deve essere tra 44 e 96 px.', 'modifica_dimensione', {
            proprieta: 'bottone',
            dimensione: controlloDimensioneBottone.value
        });
        return null;
    }

    const verticale = Math.max(6, Math.round((valore - 20) / 2));
    const orizzontale = Math.max(14, Math.round(valore * 0.45));

    elementoSelezionato.style.minHeight = valore + 'px';
    elementoSelezionato.style.padding = verticale + 'px ' + orizzontale + 'px';
    elementoSelezionato.style.display = 'inline-flex';
    elementoSelezionato.style.alignItems = 'center';
    elementoSelezionato.style.justifyContent = 'center';
    valoreDimensioneBottone.textContent = valore + ' px';
    aggiornaAvvisiAccessibilita();
    return valore;
}

function applicaColore(proprieta, input) {
    if (!elementoSelezionato || !input) {
        return null;
    }

    const valore = input.value;
    if (!coloreValido(valore)) {
        erroreControllo('Il colore deve essere nel formato #RRGGBB.', 'modifica_colore', {
            proprieta,
            colore: valore
        });
        return null;
    }

    if (proprieta === 'testo') {
        elementoSelezionato.style.color = valore;
    } else {
        elementoSelezionato.style.backgroundColor = valore;
    }

    aggiornaAvvisiAccessibilita();
    return valore;
}

function impedisciTrascinamentoNativo(evento) {
    evento.preventDefault();
}

function assicuraInteract(documento) {
    const finestra = documento.defaultView;
    if (!finestra) {
        return Promise.reject(new Error('Finestra di anteprima non disponibile.'));
    }

    if (typeof finestra.interact === 'function') {
        return Promise.resolve(finestra.interact);
    }

    if (promesseInteract.has(documento)) {
        return promesseInteract.get(documento);
    }

    const promessa = new Promise((resolve, reject) => {
        const script = documento.createElement('script');
        const destinazione = documento.head || documento.body || documento.documentElement;
        if (!destinazione) {
            reject(new Error('Pagina di anteprima non pronta.'));
            return;
        }

        script.src = new URL('vendor/interact.min.js', window.location.href).href;
        script.setAttribute('data-editor-interact', 'true');
        script.addEventListener('load', () => {
            if (typeof finestra.interact === 'function') {
                resolve(finestra.interact);
            } else {
                reject(new Error('Libreria per spostare gli elementi non caricata.'));
            }
        }, { once: true });
        script.addEventListener('error', () => {
            reject(new Error('Libreria per spostare gli elementi non disponibile.'));
        }, { once: true });

        destinazione.appendChild(script);
    });

    promesseInteract.set(documento, promessa);
    return promessa;
}

function preparaAnteprima() {
    let documento = null;
    try {
        documento = iframe ? iframe.contentDocument : null;
    } catch (errore) {
        documento = null;
    }

    if (!documento) {
        mostraAvvisoOrigine();
        return;
    }

    documentoAnteprima = documento;
    nascondiAvvisoOrigine();
    iniettaStile(documento);

    if (documentoCollegato !== documento) {
        documento.addEventListener('click', gestisciClick, true);
        documento.addEventListener('mouseover', gestisciMouseOver, true);
        documento.addEventListener('mouseout', gestisciMouseOut, true);
        documento.addEventListener('dragstart', impedisciTrascinamentoNativo, true);
        documentoCollegato = documento;
    }

    if (gestoreDocumento === documento && gestoreGeometria) {
        return;
    }

    const generazione = ++generazioneAnteprima;

    if (gestoreGeometria) {
        gestoreGeometria.distruggi();
        gestoreGeometria = null;
    }
    gestoreDocumento = null;

    deseleziona();

    assicuraInteract(documento)
        .then((interactApi) => {
            if (generazione !== generazioneAnteprima || documentoAnteprima !== documento) {
                return;
            }

            gestoreGeometria = creaGestoreGeometria({
                documento,
                interactApi,
                onCambiamento: () => aggiornaAvvisiAccessibilita(),
                onFine: (tipo, risultato, spostamento) => registraModificaGeometria(tipo, risultato, spostamento),
                onErrore: (messaggio) => mostraStatoSalvataggio(messaggio, true)
            });
            gestoreDocumento = documento;
            // Se lo studente ha già selezionato un elemento durante il caricamento, la selezione resta.
            if (elementoSelezionato && elementoSelezionato.isConnected) {
                gestoreGeometria.seleziona(elementoSelezionato);
                aggiornaControlliGeometria();
            } else {
                deseleziona();
            }
        })
        .catch((errore) => {
            if (generazione === generazioneAnteprima) {
                mostraStatoSalvataggio(
                    'Spostamento e ridimensionamento non disponibili: ' + errore.message,
                    true
                );
            }
        });
}

if (iframe && areaEditor) {
    iframe.addEventListener('load', preparaAnteprima);

    if (pulsanteDeseleziona) {
        pulsanteDeseleziona.addEventListener('click', deseleziona);
    }

    if (pulsanteSalvaPagina) {
        pulsanteSalvaPagina.addEventListener('click', salvaPaginaCorrente);
    }
    window.addEventListener('beforeunload', avvisaUscitaSenzaSalvare);

    if (pulsanteSpostaSu) {
        pulsanteSpostaSu.addEventListener('click', () => spostaConPulsanti(0, -LIMITI_GEOMETRIA.passo));
    }
    if (pulsanteSpostaGiu) {
        pulsanteSpostaGiu.addEventListener('click', () => spostaConPulsanti(0, LIMITI_GEOMETRIA.passo));
    }
    if (pulsanteSpostaSinistra) {
        pulsanteSpostaSinistra.addEventListener('click', () => spostaConPulsanti(-LIMITI_GEOMETRIA.passo, 0));
    }
    if (pulsanteSpostaDestra) {
        pulsanteSpostaDestra.addEventListener('click', () => spostaConPulsanti(LIMITI_GEOMETRIA.passo, 0));
    }
    if (pulsanteRipristinaGeometria) {
        pulsanteRipristinaGeometria.addEventListener('click', ripristinaGeometria);
    }

    if (controlloLarghezza) {
        controlloLarghezza.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaDimensioniControlli(false);
            }
        });
        controlloLarghezza.addEventListener('change', () => {
            if (elementoSelezionato) {
                applicaDimensioniControlli(true);
            }
        });
    }
    if (controlloAltezza) {
        controlloAltezza.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaDimensioniControlli(false);
            }
        });
        controlloAltezza.addEventListener('change', () => {
            if (elementoSelezionato) {
                applicaDimensioniControlli(true);
            }
        });
    }

    if (controlloTesto) {
        controlloTesto.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaTesto(false);
            }
        });
        controlloTesto.addEventListener('change', () => {
            if (elementoSelezionato) {
                applicaTesto(true);
            }
        });
    }

    if (controlloFont) {
        controlloFont.addEventListener('change', () => {
            if (elementoSelezionato) {
                applicaFont();
            }
        });
    }

    if (controlloDimensione) {
        controlloDimensione.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaDimensioneTesto();
            }
        });
        controlloDimensione.addEventListener('change', () => {
            if (!elementoSelezionato) {
                return;
            }
            const valore = applicaDimensioneTesto();
            if (valore !== null) {
                programmaRegolazione('dimensione-testo', () => {
                    registraModifica('modifica_dimensione', {
                        proprieta: 'testo',
                        dimensione: Number(controlloDimensione.value)
                    });
                });
            }
        });
    }

    if (controlloColoreTesto) {
        controlloColoreTesto.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaColore('testo', controlloColoreTesto);
            }
        });
        controlloColoreTesto.addEventListener('change', () => {
            if (!elementoSelezionato) {
                return;
            }
            const valore = applicaColore('testo', controlloColoreTesto);
            if (valore !== null) {
                registraModifica('modifica_colore', { proprieta: 'testo', colore: valore });
            }
        });
    }

    if (controlloColoreSfondo) {
        controlloColoreSfondo.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaColore('sfondo', controlloColoreSfondo);
            }
        });
        controlloColoreSfondo.addEventListener('change', () => {
            if (!elementoSelezionato) {
                return;
            }
            const valore = applicaColore('sfondo', controlloColoreSfondo);
            if (valore !== null) {
                registraModifica('modifica_colore', { proprieta: 'sfondo', colore: valore });
            }
        });
    }

    if (controlloDimensioneBottone) {
        controlloDimensioneBottone.addEventListener('input', () => {
            if (elementoSelezionato) {
                applicaDimensioneBottone();
            }
        });
        controlloDimensioneBottone.addEventListener('change', () => {
            if (!elementoSelezionato) {
                return;
            }
            const valore = applicaDimensioneBottone();
            if (valore !== null) {
                programmaRegolazione('dimensione-bottone', () => {
                    registraModifica('modifica_dimensione', {
                        proprieta: 'bottone',
                        dimensione: Number(controlloDimensioneBottone.value)
                    });
                });
            }
        });
    }

    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape') {
            deseleziona();
        }
    });

    if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete') {
        preparaAnteprima();
    }
}
