-- =====================================================================
--  CITYFIX — Migration additive U09 : vérification en deux étapes (code e-mail)
--
--  À exécuter MANUELLEMENT (phpMyAdmin > base cityfix > onglet SQL ou Importer),
--  APRÈS une sauvegarde de la base. Cette migration :
--    - ne supprime rien, ne modifie aucune table existante ;
--    - peut être relancée sans risque (CREATE TABLE IF NOT EXISTS).
--  Elle n'est jamais exécutée par l'application.
--
--  Une ligne par utilisateur (le dernier code demandé) :
--    challenge_hash : SHA-256 du jeton aléatoire gardé dans la session
--    code_hash      : hachage password_hash() du code à 6 chiffres (jamais le code en clair)
--    attempts       : nombre d'essais incorrects (5 maximum)
--    expires_at     : fin de validité du code (5 minutes)
--    locked_until   : fin du blocage temporaire après 5 erreurs (60 secondes)
--    consumed_at    : date d'utilisation (code à usage unique)
-- =====================================================================

CREATE TABLE IF NOT EXISTS user_two_factor_challenges (
    user_id         INT UNSIGNED     NOT NULL,
    challenge_hash  BINARY(32)       NOT NULL,
    code_hash       VARCHAR(255)     NOT NULL,
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at      DATETIME         NOT NULL,
    locked_until    DATETIME         NULL DEFAULT NULL,
    consumed_at     DATETIME         NULL DEFAULT NULL,
    created_at      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_two_factor_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
