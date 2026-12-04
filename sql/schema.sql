-- Schema del database dell'analizzatore di usabilità.
-- Da importare in phpMyAdmin con XAMPP attivo.

CREATE DATABASE IF NOT EXISTS analisi_siti_web
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE analisi_siti_web;

CREATE TABLE IF NOT EXISTS sessioni (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pseudonimo VARCHAR(50) NOT NULL,
    url VARCHAR(2048) NOT NULL,
    creato_il DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS azioni (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sessione_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    elemento VARCHAR(255) NOT NULL,
    valore_prima TEXT NULL,
    valore_dopo TEXT NULL,
    dettaglio TEXT NULL,
    ora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_azioni_sessione (sessione_id),
    CONSTRAINT fk_azioni_sessione
        FOREIGN KEY (sessione_id) REFERENCES sessioni (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS segnali (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sessione_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    elemento VARCHAR(255) NULL,
    valore VARCHAR(255) NULL,
    dettaglio TEXT NULL,
    ora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_segnali_sessione (sessione_id),
    CONSTRAINT fk_segnali_sessione
        FOREIGN KEY (sessione_id) REFERENCES sessioni (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
