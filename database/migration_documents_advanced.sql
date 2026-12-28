-- =====================================================================
--  CITYFIX — Migration additive Module 2 (Gestion des documents avancée)
--
--  Fonctionnalités couvertes :
--    1. Priorisation des demandes (colonne `priority` sur `document_requests`)
--    2. Attestations numériques avec QR Code (table `document_attestations`)
--    3. Pièces justificatives et contrôle automatisé (table `document_attachments`)
--
--  Compatible MariaDB 10.4+ (XAMPP 8.2).
--  À exécuter MANUELLEMENT dans phpMyAdmin, APRÈS une sauvegarde de la base,
--  et APRÈS `database/module_documents.sql` et
--  `database/migration_documents_permissions.sql`.
--  Cette migration est purement additive : aucune table existante n'est
--  recréée et aucune donnée existante n'est supprimée ou réinitialisée.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Priorisation des demandes
--    Trois niveaux : urgente, normale (défaut), faible.
-- ---------------------------------------------------------------------
ALTER TABLE document_requests
    ADD COLUMN IF NOT EXISTS priority ENUM('urgente', 'normale', 'faible')
        NOT NULL DEFAULT 'normale'
        AFTER status;

ALTER TABLE document_requests
    ADD INDEX IF NOT EXISTS idx_requests_priority (priority, created_at, id);

-- ---------------------------------------------------------------------
-- 2. Attestations numériques PDF avec QR Code
--    Une attestation unique par demande (UNIQUE sur request_id).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS document_attestations (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id         INT UNSIGNED NOT NULL,
    reference          VARCHAR(40)  NOT NULL,
    verification_token CHAR(64)     NOT NULL,
    file_path          VARCHAR(255) NOT NULL,
    file_hash          CHAR(64)     NOT NULL,
    generated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_attestations_request (request_id),
    UNIQUE KEY uq_attestations_reference (reference),
    UNIQUE KEY uq_attestations_token (verification_token),

    CONSTRAINT fk_attestations_request
        FOREIGN KEY (request_id)
        REFERENCES document_requests(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Pièces justificatives et résultats du contrôle automatisé
--    Fichiers stockés hors du répertoire public (storage/attachments/).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS document_attachments (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id        INT UNSIGNED NOT NULL,
    uploaded_by       INT UNSIGNED NOT NULL,
    requirement_label VARCHAR(255) NOT NULL,
    original_name     VARCHAR(255) NOT NULL,
    stored_name       VARCHAR(255) NOT NULL,
    mime_type         VARCHAR(100) NOT NULL,
    extension         VARCHAR(16)  NOT NULL,
    file_size         INT UNSIGNED NOT NULL,
    file_hash         CHAR(64)     NOT NULL,
    check_status      ENUM(
        'valide_technique',
        'incomplet',
        'invalide',
        'verification_humaine'
    ) NOT NULL DEFAULT 'verification_humaine',
    check_summary     VARCHAR(500) NOT NULL,
    check_details     TEXT         NULL,
    checked_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_attachments_request (request_id),
    INDEX idx_attachments_status (check_status),

    CONSTRAINT fk_attachments_request
        FOREIGN KEY (request_id)
        REFERENCES document_requests(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT fk_attachments_uploader
        FOREIGN KEY (uploaded_by)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
