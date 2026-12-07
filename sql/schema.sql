-- Schema database v2 — analisi usabilità web
-- Importare in phpMyAdmin con XAMPP attivo.

CREATE DATABASE IF NOT EXISTS analisi_siti_web
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE analisi_siti_web;

CREATE TABLE IF NOT EXISTS sessioni (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pseudonimo VARCHAR(50) NOT NULL,
    url VARCHAR(2048) NOT NULL,
    creato_il DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sessioni_pseudonimo (pseudonimo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eventi (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sessione_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    target VARCHAR(255) NOT NULL,
    valore TEXT NULL,
    esito ENUM('ok','errore','parziale','annullato') NOT NULL DEFAULT 'ok',
    ora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_eventi_sessione (sessione_id),
    KEY idx_eventi_tipo (tipo),
    CONSTRAINT fk_eventi_sessione
        FOREIGN KEY (sessione_id) REFERENCES sessioni (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
