'use strict';

// Sposta il contenuto dopo il caricamento per simulare un layout instabile.
window.addEventListener('load', () => {
    window.setTimeout(() => {
        const spazio = document.querySelector('.spazio-instabile');
        if (spazio) {
            spazio.classList.add('attivo');
        }
    }, 900);
});
