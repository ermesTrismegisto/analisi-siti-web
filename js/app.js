// Punto di ingresso JavaScript v2. I moduli dell'editor verranno aggiunti nei prossimi passi.
export function avviaApp() {
    const editor = document.querySelector('#editor');
    if (editor) {
        editor.dataset.appPronta = 'true';
    }
}

document.addEventListener('DOMContentLoaded', avviaApp);
