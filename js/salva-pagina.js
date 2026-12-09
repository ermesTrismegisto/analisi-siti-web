// Prepara la pagina modificata per il salvataggio, senza le parti aggiunte dall'editor.
export const DIMENSIONE_MASSIMA_PAGINA = 2 * 1024 * 1024;

const PARTI_EDITOR = [
    '#stile-editor-v2',
    '[data-editor-maniglia]',
    'script[data-editor-interact]'
].join(',');

function togliClassiEditor(elemento) {
    const classi = Array.from(elemento.classList).filter((classe) => classe.startsWith('editor-v2-'));
    classi.forEach((classe) => elemento.classList.remove(classe));

    if (elemento.classList.length === 0) {
        elemento.removeAttribute('class');
    }
}

export function serializzaPagina(documento) {
    if (!documento || !documento.documentElement) {
        throw new Error('L\'anteprima non è ancora pronta.');
    }

    const copia = documento.documentElement.cloneNode(true);

    copia.querySelectorAll(PARTI_EDITOR).forEach((nodo) => nodo.remove());
    copia.querySelectorAll('[data-editor-selezionato]').forEach((nodo) => {
        nodo.removeAttribute('data-editor-selezionato');
    });
    copia.querySelectorAll('[class*="editor-v2-"]').forEach(togliClassiEditor);
    // Gli spostamenti annullati possono lasciare attributi style vuoti.
    [copia, ...copia.querySelectorAll('[style=""]')]
        .filter((nodo) => nodo.getAttribute('style') === '')
        .forEach((nodo) => nodo.removeAttribute('style'));

    return '<!DOCTYPE html>\n' + copia.outerHTML;
}

export function dimensioneInByte(testo) {
    return new Blob([testo]).size;
}
