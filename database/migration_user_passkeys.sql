-- Migration additive U07 : credentials WebAuthn.
-- À exécuter manuellement après sauvegarde de la base CITYFIX.
-- Ne pas importer database/cityfix.sql pour appliquer cette migration.

CREATE TABLE IF NOT EXISTS user_passkeys (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id             INT UNSIGNED NOT NULL,
    credential_id_hash  BINARY(32) NOT NULL,
    credential_id       VARBINARY(1023) NOT NULL,
    user_handle         VARBINARY(64) NOT NULL,
    credential_record   LONGTEXT NOT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at        TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_passkeys_credential_hash (credential_id_hash),
    KEY idx_user_passkeys_user (user_id),
    CONSTRAINT fk_user_passkeys_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
