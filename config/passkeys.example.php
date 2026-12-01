<?php
/**
 * Copier ce fichier vers config/passkeys.local.php puis adapter les valeurs.
 * rp_id est le nom d’hôte du site, sans schéma, port ni chemin.
 * allowed_origins doit contenir l’origine exacte (schéma, hôte et port éventuel).
 * En production, utiliser exclusivement HTTPS.
 */

return [
    'rp_id' => 'localhost',
    'rp_name' => 'CITYFIX',
    'allowed_origins' => [
        'http://localhost',
    ],
];
