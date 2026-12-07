-- CITYFIX — Module 6 : gestion des marchés municipaux
-- À exécuter après database/cityfix.sql. Ne supprime aucune table ou donnée.

CREATE TABLE IF NOT EXISTS markets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(100) NOT NULL,
    adresse VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    statut ENUM('actif', 'inactif') NOT NULL DEFAULT 'actif',
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS market_locations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    numero VARCHAR(30) NOT NULL,
    superficie DECIMAL(8,2) NOT NULL,
    prix DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    disponibilite ENUM('disponible', 'occupe') NOT NULL DEFAULT 'disponible',
    id_marche INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_market_location_number (id_marche, numero),
    CONSTRAINT fk_market_location_market
        FOREIGN KEY (id_marche) REFERENCES markets(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (cle, libelle, reserve_admin)
VALUES ('markets.manage', 'Gérer les marchés municipaux', 1)
ON DUPLICATE KEY UPDATE
    libelle = VALUES(libelle),
    reserve_admin = VALUES(reserve_admin);
