-- CITYFIX - Module 6 : demandes de réservation des emplacements
-- À exécuter après cityfix.sql et markets.sql. Ce script est additif.

CREATE TABLE IF NOT EXISTS market_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    location_id INT UNSIGNED NOT NULL,
    message TEXT NOT NULL,
    statut ENUM('en_attente', 'acceptee', 'rejetee', 'annulee') NOT NULL DEFAULT 'en_attente',
    motif_rejet TEXT NULL,
    processed_by INT UNSIGNED NULL,
    processed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_market_requests_user_status (user_id, statut, created_at),
    KEY idx_market_requests_location_status (location_id, statut),
    KEY idx_market_requests_status_created (statut, created_at),
    KEY idx_market_requests_processed_by (processed_by),
    CONSTRAINT fk_market_requests_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_market_requests_location
        FOREIGN KEY (location_id) REFERENCES market_locations(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_market_requests_processor
        FOREIGN KEY (processed_by) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS market_request_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    statut ENUM('en_attente', 'acceptee', 'rejetee', 'annulee') NOT NULL,
    changed_by INT UNSIGNED NULL,
    motif TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_market_request_history_request (request_id, created_at),
    KEY idx_market_request_history_actor (changed_by),
    CONSTRAINT fk_market_request_history_request
        FOREIGN KEY (request_id) REFERENCES market_requests(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_market_request_history_actor
        FOREIGN KEY (changed_by) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (cle, libelle, reserve_admin)
VALUES ('markets.requests.manage', 'Traiter les demandes de réservation', 0)
ON DUPLICATE KEY UPDATE
    libelle = VALUES(libelle),
    reserve_admin = 0;

INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r
  JOIN permissions p ON p.cle = 'markets.requests.manage'
 WHERE r.nom IN ('agent', 'admin');
