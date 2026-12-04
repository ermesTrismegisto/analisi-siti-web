'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const anteprima = document.querySelector('#pagina-analizzata');
    const stato = document.querySelector('.stato-anteprima');
    if (anteprima && stato) {
        anteprima.addEventListener('load', () => {
            stato.textContent = 'Pagina pronta.';
        });
    }

    const modulo = document.querySelector('.modulo');
    if (!modulo) {
        return;
    }

    modulo.addEventListener('submit', () => {
        const pulsante = modulo.querySelector('button[type="submit"]');
        modulo.dataset.inviato = 'true';
        modulo.setAttribute('aria-busy', 'true');

        if (pulsante) {
            pulsante.textContent = 'Salvataggio in corso…';
        }
    });
});
