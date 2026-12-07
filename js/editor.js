// Selezione e modifiche visuali dentro l'anteprima locale.
import { salvaEvento } from './api.js';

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
const avvisiAccessibilita = document.querySelector('#avvisi-accessibilita');
const avvisoContrasto = document.querySelector('#avviso-contrasto');
const avvisoTarget = document.querySelector('#avviso-target');
const statoSalvataggio = document.querySelector('#stato-salvataggio');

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
let avvisiCorrenti = [];
let testoIniziale = '';
let timerStato = null;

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
    const colore = parseColore(valore);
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
    if (documentoAnteprima) {
        documentoAnteprima.querySelectorAll('[data-editor-selezionato="true"]').forEach((elemento) => {
            elemento.removeAttribute('data-editor-selezionato');
        });
    }
    elementoSelezionato = null;
    testoIniziale = '';
    pulisciHover();
}

function deseleziona() {
    pulisciSelezione();
    mostraVuoto();
}

function seleziona(elemento) {
    pulisciSelezione();
    elemento.setAttribute('data-editor-selezionato', 'true');
    elementoSelezionato = elemento;
    mostraDettaglio(elemento);
    popolaControlli(elemento);
    aggiornaAvvisiAccessibilita();
}

function trovaBlocco(target) {
    if (!target || target.nodeType !== 1 || !target.closest) {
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
        }

        .editor-v2-hover {
            outline: 2px dashed #1d4ed8 !important;
            outline-offset: 2px !important;
            cursor: pointer !important;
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
        strumentiModifica.hidden = senzaTesto;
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
    } catch (errore) {
        // Il messaggio di validazione è già visibile: evitiamo un secondo avviso.
    }
}

async function registraModifica(tipo, dettagli) {
    if (!idSessione || !elementoSelezionato) {
        return;
    }

    const selettore = creaSelettore(elementoSelezionato);
    const avvisi = aggiornaAvvisiAccessibilita();
    const esito = avvisi.length > 0 ? 'parziale' : 'ok';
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
        mostraStatoSalvataggio(
            esito === 'ok'
                ? 'Modifica salvata.'
                : 'Modifica salvata con un avviso di accessibilità.'
        );
    } catch (errore) {
        mostraStatoSalvataggio('Modifica applicata, ma non salvata: ' + errore.message, true);
    }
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
        documentoCollegato = documento;
    }

    deseleziona();
}

if (iframe && areaEditor) {
    iframe.addEventListener('load', preparaAnteprima);

    if (pulsanteDeseleziona) {
        pulsanteDeseleziona.addEventListener('click', deseleziona);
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
                registraModifica('modifica_dimensione', { proprieta: 'testo', dimensione: valore });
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
                registraModifica('modifica_dimensione', { proprieta: 'bottone', dimensione: valore });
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
