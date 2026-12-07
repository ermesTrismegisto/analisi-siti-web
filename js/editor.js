// Selezione visuale degli elementi dentro l'anteprima locale.
const iframe = document.querySelector('#anteprima-pagina');
const areaEditor = document.querySelector('#editor');
const avvisoOrigine = document.querySelector('#avviso-origine');
const selezioneVuota = document.querySelector('#selezione-vuota');
const selezioneDettaglio = document.querySelector('#selezione-dettaglio');
const selezioneTipo = document.querySelector('#selezione-tipo');
const selezioneTesto = document.querySelector('#selezione-testo');
const pulsanteDeseleziona = document.querySelector('#deseleziona');

const SELEZIONI_BLOCCO = [
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'img', 'svg', 'button', 'a',
    'ul', 'ol', 'li', 'video', 'audio', 'iframe', 'table', 'form', 'input',
    'textarea', 'select', 'label', 'figure', 'figcaption', 'blockquote', 'pre',
    'code', 'section', 'article', 'header', 'footer', 'nav', 'div'
].join(',');

const ELEMENTI_DA_IGNORARE = 'script,style,head,meta,link,title';

let documentoAnteprima = null;
let documentoCollegato = null;
let elementoSelezionato = null;
let elementoHover = null;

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

    return nomi[elemento.tagName.toLowerCase()] || elemento.tagName.toUpperCase();
}

function testoBreve(testo, massimo = 80) {
    const pulito = (testo || '').replace(/\s+/g, ' ').trim();
    if (pulito === '') {
        return '';
    }

    return pulito.length > massimo ? pulito.slice(0, massimo - 3) + '...' : pulito;
}

function descrizione(elemento) {
    const tag = elemento.tagName.toLowerCase();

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

function mostraVuoto() {
    if (selezioneVuota) {
        selezioneVuota.hidden = false;
    }
    if (selezioneDettaglio) {
        selezioneDettaglio.hidden = true;
    }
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

if (iframe && areaEditor && selezioneVuota && selezioneDettaglio) {
    iframe.addEventListener('load', preparaAnteprima);

    if (pulsanteDeseleziona) {
        pulsanteDeseleziona.addEventListener('click', deseleziona);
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
