// Client JSON condiviso dall'editor: gli errori arrivano già in italiano dal backend.
async function inviaJson(percorso, dati) {
    let risposta;

    try {
        risposta = await fetch(percorso, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify(dati)
        });
    } catch (errore) {
        throw new Error('Server non raggiungibile. Controlla che XAMPP sia avviato.');
    }

    let risultato;
    try {
        risultato = await risposta.json();
    } catch (errore) {
        throw new Error('Il server ha restituito una risposta non valida.');
    }

    if (!risposta.ok || risultato.ok !== true) {
        throw new Error(risultato.errore || 'Operazione non riuscita.');
    }

    return risultato;
}

export async function creaSessione(pseudonimo, url) {
    return inviaJson('api/sessione.php', { pseudonimo, url });
}

export async function salvaEvento(evento) {
    return inviaJson('api/evento.php', evento);
}

export async function salvaPagina(sessioneId, html) {
    return inviaJson('api/salva-pagina.php', { sessione_id: sessioneId, html });
}
