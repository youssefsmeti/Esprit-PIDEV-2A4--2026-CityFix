<?php
/**
 * index.php — Point d'entrée unique de CITYFIX (workshop « Sessions et Sécurité », Partie 3.3).
 * Chaque requête passe par ce fichier : index.php?action=xxx
 *   1. configuration sécurisée de la session ;
 *   2. en-têtes HTTP de sécurité ;
 *   3. expiration de la session après inactivité ;
 *   4. routage vers le contrôleur correspondant.
 */

declare(strict_types=1);

// ---------------------------------------------------------------------
// 1. SESSION SÉCURISÉE — les ini_set() doivent précéder session_start()
// ---------------------------------------------------------------------
ini_set('session.use_strict_mode', '1');     // refuse les identifiants de session inventés
ini_set('session.use_only_cookies', '1');    // identifiant jamais transmis dans l'URL
ini_set('session.cookie_httponly', '1');     // cookie inaccessible au JavaScript (XSS)
ini_set('session.cookie_samesite', 'Lax');   // cookie non envoyé depuis un site tiers (CSRF)
session_start();

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/Models/UserModel.php';
require_once __DIR__ . '/Models/RoleModel.php';
require_once __DIR__ . '/Models/PermissionModel.php';
require_once __DIR__ . '/Models/MarketModel.php';
require_once __DIR__ . '/Models/LocationModel.php';
require_once __DIR__ . '/Models/MarketRequestModel.php';
require_once __DIR__ . '/Controllers/Controller.php';
require_once __DIR__ . '/Controllers/AuthController.php';
require_once __DIR__ . '/Controllers/HomeController.php';
require_once __DIR__ . '/Controllers/UserController.php';
require_once __DIR__ . '/Controllers/RoleController.php';
require_once __DIR__ . '/Controllers/DashboardController.php';
require_once __DIR__ . '/Controllers/MarketController.php';
require_once __DIR__ . '/Controllers/LocationController.php';
require_once __DIR__ . '/Controllers/MarketRequestController.php';
require_once __DIR__ . '/Controllers/DocumentController.php';

// ---------------------------------------------------------------------
// 2. EN-TÊTES HTTP DE SÉCURITÉ (workshop, Partie 7.5)
// ---------------------------------------------------------------------
header('X-Frame-Options: DENY');                                  // anti clickjacking
header('X-Content-Type-Options: nosniff');                        // pas de « MIME sniffing »
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

// ---------------------------------------------------------------------
// 3. EXPIRATION PAR INACTIVITÉ (30 min, ou 10 s si SESSION_TEST_MODE = true)
// ---------------------------------------------------------------------
if (isset($_SESSION['user_id'], $_SESSION['last_activity'])
    && (time() - (int) $_SESSION['last_activity'] > SESSION_LIFETIME)) {
    AuthController::destroySession();
    session_start();
    $_SESSION['flash'][] = ['type' => 'info', 'message' => 'Votre session a expiré après une période d’inactivité. Veuillez vous reconnecter.'];
}
$_SESSION['last_activity'] = time();

// ---------------------------------------------------------------------
// 4. ROUTAGE
// ---------------------------------------------------------------------
$action = (string) ($_GET['action'] ?? 'home');

switch ($action) {
    // ---------------- Pages publiques (Front Office) ----------------
    case 'home':
        (new HomeController())->home();
        break;
    case 'about':
        (new HomeController())->about();
        break;
    // ---------------- Documents publics ----------------
    case 'documents':
        (new DocumentController())->catalog();
        break;
    case 'document_type':
        (new DocumentController())->showType();
        break;
    case 'attestation_verify':
        (new DocumentController())->verifyAttestation();
        break;

    // ---------------- Authentification ----------------
    case 'register':
        (new AuthController())->register();
        break;
    case 'login':
        (new AuthController())->login();
        break;
    case 'logout':
        (new AuthController())->logout();
        break;
    case 'forgot_password':
        (new AuthController())->forgotPassword();
        break;
    case 'reset_password':
        (new AuthController())->resetPassword();
        break;

    // ---------------- Espace citoyen (profil) ----------------
    case 'profile':
        (new UserController())->profile();
        break;
    case 'profile_update':
        (new UserController())->updateProfile();
        break;
    case 'password_update':
        (new UserController())->updatePassword();
        break;
    // ---------------- Demandes de documents (citoyen) ----------------
    case 'my_requests':
        (new DocumentController())->myRequests();
        break;
    case 'request_create':
        (new DocumentController())->createRequest();
        break;
    case 'request_store':
        (new DocumentController())->storeRequest();
        break;
    case 'request_show':
        (new DocumentController())->showRequest();
        break;
    case 'request_edit':
        (new DocumentController())->editRequest();
        break;
    case 'request_update':
        (new DocumentController())->updateRequest();
        break;
    case 'request_cancel':
        (new DocumentController())->cancelRequest();
        break;
    case 'attestation_download':
        (new DocumentController())->downloadAttestation();
        break;
    case 'request_attachment_store':
        (new DocumentController())->storeAttachments();
        break;
    case 'request_attachment_delete':
        (new DocumentController())->deleteAttachment();
        break;
    case 'request_attachment_download':
        (new DocumentController())->downloadAttachment();
        break;
    // ---------------- Demandes de documents (agent) ----------------
    case 'agent_requests':
        (new DocumentController())->agentRequests();
        break;
    case 'agent_request_show':
        (new DocumentController())->agentRequestShow();
        break;
    case 'agent_request_claim':
        (new DocumentController())->claimRequest();
        break;
    case 'agent_request_process':
        (new DocumentController())->processAssignedRequest();
        break;
    case 'agent_request_priority':
        (new DocumentController())->updateRequestPriority();
        break;

    // ---------------- Back Office ----------------
    case 'dashboard':
        (new DashboardController())->index();
        break;
    case 'users':
        (new UserController())->index();
        break;
    case 'user_show':
        (new UserController())->show();
        break;
    case 'user_create':
        (new UserController())->create();
        break;
    case 'user_store':
        (new UserController())->store();
        break;
    case 'user_edit':
        (new UserController())->edit();
        break;
    case 'user_update':
        (new UserController())->update();
        break;
    case 'user_toggle':
        (new UserController())->toggle();
        break;
    case 'user_delete':
        (new UserController())->delete();
        break;
    case 'roles':
        (new RoleController())->index();
        break;
    case 'roles_update':
        (new RoleController())->update();
        break;
    // ---------------- Types de documents (Back Office) ----------------
    case 'admin_document_types':
        (new DocumentController())->adminTypes();
        break;
    case 'admin_document_type_create':
        (new DocumentController())->createType();
        break;
    case 'admin_document_type_store':
        (new DocumentController())->storeType();
        break;
    case 'admin_document_type_edit':
        (new DocumentController())->editType();
        break;
    case 'admin_document_type_update':
        (new DocumentController())->updateType();
        break;
    case 'admin_document_type_toggle':
        (new DocumentController())->toggleType();
        break;
    case 'admin_document_type_delete':
        (new DocumentController())->deleteType();
        break;
    // ---------------- Marchés municipaux (Module 6) ----------------
    case 'markets':
        (new MarketController())->frontIndex();
        break;
    case 'market_show':
        (new MarketController())->frontShow();
        break;
    case 'admin_markets':
        (new MarketController())->index();
        break;
    case 'admin_market_show':
        (new MarketController())->show();
        break;
    case 'admin_market_create':
        (new MarketController())->create();
        break;
    case 'admin_market_store':
        (new MarketController())->store();
        break;
    case 'admin_market_edit':
        (new MarketController())->edit();
        break;
    case 'admin_market_update':
        (new MarketController())->update();
        break;
    case 'admin_market_delete':
        (new MarketController())->delete();
        break;
    case 'admin_locations':
        (new LocationController())->index();
        break;
    case 'admin_location_show':
        (new LocationController())->show();
        break;
    case 'admin_location_create':
        (new LocationController())->create();
        break;
    case 'admin_location_store':
        (new LocationController())->store();
        break;
    case 'admin_location_edit':
        (new LocationController())->edit();
        break;
    case 'admin_location_update':
        (new LocationController())->update();
        break;
    case 'admin_location_delete':
        (new LocationController())->delete();
        break;
    case 'market_requests':
        (new MarketRequestController())->citizenIndex();
        break;
    case 'market_request_show':
        (new MarketRequestController())->citizenShow();
        break;
    case 'market_request_create':
        (new MarketRequestController())->create();
        break;
    case 'market_request_store':
        (new MarketRequestController())->store();
        break;
    case 'market_request_edit':
        (new MarketRequestController())->citizenEdit();
        break;
    case 'market_request_update':
        (new MarketRequestController())->citizenUpdate();
        break;
    case 'market_request_cancel':
        (new MarketRequestController())->cancel();
        break;
    case 'admin_market_requests':
        (new MarketRequestController())->adminIndex();
        break;
    case 'admin_market_request_show':
        (new MarketRequestController())->adminShow();
        break;
    case 'admin_market_request_edit':
        (new MarketRequestController())->adminEdit();
        break;
    case 'admin_market_request_update':
        (new MarketRequestController())->adminUpdate();
        break;
    case 'admin_market_request_accept':
        (new MarketRequestController())->accept();
        break;
    case 'admin_market_request_reject':
        (new MarketRequestController())->reject();
        break;
    // ---------------- Page introuvable ----------------
    default:
        Controller::renderError(404);
}
