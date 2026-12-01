
-- =====================================================
-- CITYFIX - Module 4 : Demandes de documents administratifs
-- Création des deux premières entités liées
-- Base : cityfix
-- =====================================================

-- 1. Types de documents administratifs
CREATE TABLE IF NOT EXISTS document_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    required_documents TEXT NOT NULL,
    processing_delay INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- 2. Demandes de documents administratifs
CREATE TABLE IF NOT EXISTS document_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    document_type_id INT UNSIGNED NOT NULL,
    agent_id INT UNSIGNED NULL,
    status ENUM(
        'en_attente',
        'en_cours',
        'complement_requis',
        'acceptee',
        'rejetee',
        'annulee',
        'terminee'
    ) NOT NULL DEFAULT 'en_attente',
    rejection_reason TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_requests_user (user_id),
    INDEX idx_requests_type (document_type_id),
    INDEX idx_requests_agent (agent_id),
    INDEX idx_requests_status (status),

    CONSTRAINT fk_requests_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_requests_document_type
        FOREIGN KEY (document_type_id)
        REFERENCES document_types(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_requests_agent
        FOREIGN KEY (agent_id)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
