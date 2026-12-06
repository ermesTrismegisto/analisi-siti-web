'use strict';

// Blocca il caricamento per simulare un server lento nella pagina di prova.
(() => {
    const fine = Date.now() + 2200;
    while (Date.now() < fine) {
        // Attesa attiva voluta.
    }
})();
