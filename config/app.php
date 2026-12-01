<?php
/**
 * config/app.php
 * Constantes générales de l'application et petites fonctions d'aide pour l'affichage.
 */

declare(strict_types=1);


const APP_NAME = 'CITYFIX';
const APP_ENV  = 'local';          // 'local' (développement) ou 'production'

// ---------------------------------------------------------------------
//   Normal : 30 minutes. Pour tester l'expiration, passer SESSION_TEST_MODE à true
//   (10 secondes), puis remettre à false après le test.
// ---------------------------------------------------------------------
const SESSION_TEST_MODE = false;
const SESSION_LIFETIME  = SESSION_TEST_MODE ? 10 : 1800;

// ---------------------------------------------------------------------
// Envoi des e-mails (lien de réinitialisation et code de vérification 2FA)
//   MAIL_MODE = 'log'  : mode test LOCAL -> aucun e-mail réel ; le message est écrit dans
//                        storage/logs/mail.log. Autorisé UNIQUEMENT si APP_ENV = 'local'.
//   MAIL_MODE = 'smtp' : envoi réel avec PHPMailer (paramètres dans config/mail.local.php).
// En production (APP_ENV = 'production'), le mode 'log' est refusé : aucun lien ni aucun
// code n'est jamais écrit dans un fichier journal.
// ---------------------------------------------------------------------
const MAIL_MODE            = 'log';
const RESET_TOKEN_LIFETIME = 1800;  // 30 minutes
const MAIL_LOG_FILE        = __DIR__ . '/../storage/logs/mail.log';

// ---------------------------------------------------------------------
// Vérification en deux étapes (U09) : code à 6 chiffres envoyé par e-mail
// ---------------------------------------------------------------------
const TWO_FACTOR_LIFETIME     = 300;  // 5 minutes
const TWO_FACTOR_MAX_ATTEMPTS = 5;    // essais avant blocage
const TWO_FACTOR_LOCK_SECONDS = 60;   // durée du blocage

/** Vrai seulement en développement local avec MAIL_MODE = 'log'. */
function mailLogAllowed(): bool
{
    return APP_ENV === 'local' && MAIL_MODE === 'log';
}

// ---------------------------------------------------------------------
// Pagination du Back Office
// ---------------------------------------------------------------------
const USERS_PER_PAGE = 10;

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Construit une URL interne : url('login') -> index.php?action=login */
function url(string $action, array $params = []): string
{
    $query = array_merge(['action' => $action], $params);
    return 'index.php?' . http_build_query($query);
}

/** Chemin d'une ressource publique (CSS, JS, images). */
function asset(string $path): string
{
    return 'public/assets/' . ltrim($path, '/');
}
