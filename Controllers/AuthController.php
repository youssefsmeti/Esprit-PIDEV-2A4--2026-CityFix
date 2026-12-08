<?php


declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/UserModel.php';

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;     // tentatives avant blocage temporaire
    private const LOGIN_LOCK_SECONDS = 60;
    private const ADMIN_ONLY_PERMISSIONS = [
        'backoffice.access',
        'users.view',
        'users.create',
        'users.edit',
        'users.toggle',
        'users.delete',
        'roles.manage',
        'documents.types.manage',
    ];
    private const AGENT_ONLY_PERMISSIONS = ['documents.requests.process'];

    /** Utilisateur connecté, rechargé depuis la base une fois par requête. */
    private static ?UserModel $currentUser = null;
    private static bool $currentUserLoaded = false;
    /** @var string[]|null clés des permissions de l'utilisateur connecté */
    private static ?array $currentPermissions = null;

    // INSCRIPTION

    public function register(): void
    {
        if (self::isAuthenticated()) {
            $this->redirectAfterLogin();
        }

        $errors = [];
        $old = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!self::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $errors['global'] = 'Jeton de sécurité invalide. Veuillez réessayer.';
            } else {
                $old = $this->cleanUserInput($_POST);
                $password = (string) ($_POST['password'] ?? '');
                $confirm  = (string) ($_POST['password_confirm'] ?? '');

                $errors = $this->validateIdentity($old)
                        + $this->validatePassword($password, $confirm);

                if ($errors === []) {
                    // Le rôle est imposé par le serveur (citoyen) : jamais lu dans le formulaire.
                    $roleId = $this->findRoleIdByNom('citoyen');

                    try {
                        $stmt = $this->db->prepare(
                            'INSERT INTO users (role_id, nom, prenom, email, telephone, password, statut)
                             VALUES (:role_id, :nom, :prenom, :email, :telephone, :password, :statut)'
                        );
                        $stmt->execute([
                            'role_id'   => $roleId,
                            'nom'       => $old['nom'],
                            'prenom'    => $old['prenom'],
                            'email'     => $old['email'],
                            'telephone' => $old['telephone'] !== '' ? $old['telephone'] : null,
                            'password'  => password_hash($password, PASSWORD_DEFAULT),   // hachage bcrypt
                            'statut'    => 'actif',
                        ]);
                    } catch (PDOException $e) {
                        if ($this->isEmailUniqueViolation($e)) {
                            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
                        } else {
                            error_log('CITYFIX — inscription impossible : ' . $e->getMessage());
                            $errors['global'] = 'Une erreur est survenue pendant la création du compte. Veuillez réessayer.';
                        }
                    }

                    if ($errors === []) {
                        $this->flash('success', 'Compte créé avec succès. Vous pouvez maintenant vous connecter.');
                        $this->redirect('login');
                    }
                }
            }
        }

        $this->render('register', [
            'title'       => 'Inscription — ' . APP_NAME,
            'currentPage' => 'register',
            'errors'      => $errors,
            'old'         => $old,
        ]);
    }

    // CONNEXION

    public function login(): void
    {
        if (self::isAuthenticated()) {
            $this->redirectAfterLogin();
        }

        $error = null;
        $oldEmail = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $oldEmail = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
            $password = (string) ($_POST['password'] ?? '');

            if (!self::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Jeton de sécurité invalide. Veuillez réessayer.';
            } elseif (self::isLoginLocked()) {
                $error = 'Trop de tentatives. Patientez une minute avant de réessayer.';
            } elseif ($oldEmail === '' || $password === '') {
                $error = 'Veuillez saisir votre e-mail et votre mot de passe.';
            } else {
                $stmt = $this->db->prepare(
                    'SELECT u.*, r.nom AS role_nom, r.libelle AS role_libelle
                       FROM users u JOIN roles r ON r.id = u.role_id
                      WHERE u.email = :email LIMIT 1'
                );
                $stmt->execute(['email' => $oldEmail]);
                $row = $stmt->fetch();
                $user = $row ? UserModel::fromArray($row) : null;

                // password_verify() recalcule le hachage et compare (jamais de comparaison sur le préfixe)
                if ($user === null || !password_verify($password, $user->getPassword())) {
                    self::registerFailedLogin();
                    $error = 'E-mail ou mot de passe incorrect.';
                } elseif (!$user->isActif()) {
                    $error = 'Votre compte est désactivé. Contactez l’administration de la plateforme.';
                } else {
                    // Mise à jour du hachage si l'algorithme par défaut de PHP a évolué
                    if (password_needs_rehash($user->getPassword(), PASSWORD_DEFAULT)) {
                        $upd = $this->db->prepare('UPDATE users SET password = :p WHERE id = :id');
                        $upd->execute(['p' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user->getId()]);
                    }

                    // U09 : le mot de passe ne suffit pas, un code e-mail est exigé avant l'ouverture de la session
                    $result = $this->startTwoFactorChallenge($user);
                    if ($result === 'sent') {
                        $this->redirect('two_factor');
                    }
                    $error = $result === 'locked'
                        ? 'Trop de codes de vérification incorrects. Patientez une minute avant de vous reconnecter.'
                        : 'La vérification par e-mail est indisponible. Aucun accès n’a été ouvert. Réessayez plus tard ou utilisez une Passkey enregistrée.';
                }
            }
        }

        $this->render('login', [
            'title'       => 'Connexion — ' . APP_NAME,
            'currentPage' => 'login',
            'error'       => $error,
            'oldEmail'    => $oldEmail,
        ]);
    }

    public function twoFactor(): void
    {
        $pending = $_SESSION['pending_two_factor'] ?? null;
        if (!is_array($pending) || (int) ($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_two_factor']);
            $this->flash('error', 'La vérification a expiré. Veuillez vous reconnecter.');
            $this->redirect('login');
        }

        $this->render('two_factor', [
            'title'       => 'Vérification — ' . APP_NAME,
            'currentPage' => 'login',
            'error'       => null,
            'localMode'   => mailLogAllowed(),
        ]);
    }

    public function verifyTwoFactor(): void
    {
        $this->requirePost();
        if (!self::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $this->flash('error', 'Jeton de sécurité invalide. Veuillez réessayer.');
            $this->redirect('two_factor');
        }

        $pending = $_SESSION['pending_two_factor'] ?? null;
        if (!is_array($pending) || (int) ($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_two_factor']);
            $this->flash('error', 'La vérification a expiré. Veuillez vous reconnecter.');
            $this->redirect('login');
        }

        $submittedCode = $_POST['code'] ?? null;
        $code = is_string($submittedCode) ? $submittedCode : '';
        if (!isset($pending['user_id'])
            || !isset($pending['challenge_token'])
            || !is_string($pending['challenge_token'])) {
            unset($_SESSION['pending_two_factor']);
            $this->flash('error', 'La vérification a expiré. Veuillez vous reconnecter.');
            $this->redirect('login');
        }

        $userId = (int) $pending['user_id'];
        $challengeHash = hash('sha256', $pending['challenge_token'], true);
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                'SELECT challenge_hash, code_hash, attempts, consumed_at,
                        (expires_at > NOW()) AS is_unexpired,
                        (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked
                   FROM user_two_factor_challenges
                  WHERE user_id = :user_id
                  LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['user_id' => $userId]);
            $challenge = $stmt->fetch();
            if (!$challenge
                || !hash_equals((string) $challenge['challenge_hash'], $challengeHash)
                || !empty($challenge['consumed_at'])
                || (int) $challenge['is_unexpired'] !== 1) {
                $this->db->rollBack();
                unset($_SESSION['pending_two_factor']);
                $this->flash('error', 'La vérification a expiré. Veuillez vous reconnecter.');
                $this->redirect('login');
            }
            if ((int) $challenge['is_locked'] === 1) {
                $this->db->rollBack();
                unset($_SESSION['pending_two_factor']);
                $this->flash('error', 'Nombre maximal de tentatives atteint. Veuillez patienter avant de vous reconnecter.');
                $this->redirect('login');
            }

            $validCode = preg_match('/^[0-9]{6}$/', $code) === 1
                && password_verify($code, (string) $challenge['code_hash']);
            if (!$validCode) {
                $attempts = (int) $challenge['attempts'] + 1;
                $locked = $attempts >= TWO_FACTOR_MAX_ATTEMPTS;
                // Après le dernier essai : code invalidé (consommé) et compte bloqué temporairement
                $update = $this->db->prepare(
                    'UPDATE user_two_factor_challenges
                        SET attempts = :attempts,
                            locked_until = CASE WHEN :is_locked = 1 THEN DATE_ADD(NOW(), INTERVAL :lock_seconds SECOND) ELSE locked_until END,
                            consumed_at = CASE WHEN :is_consumed = 1 THEN NOW() ELSE consumed_at END
                      WHERE user_id = :user_id'
                );
                $update->bindValue(':attempts', min($attempts, 255), PDO::PARAM_INT);
                $update->bindValue(':is_locked', $locked ? 1 : 0, PDO::PARAM_INT);
                $update->bindValue(':lock_seconds', TWO_FACTOR_LOCK_SECONDS, PDO::PARAM_INT);
                $update->bindValue(':is_consumed', $locked ? 1 : 0, PDO::PARAM_INT);
                $update->bindValue(':user_id', $userId, PDO::PARAM_INT);
                $update->execute();
                $this->db->commit();
                if ($locked) {
                    unset($_SESSION['pending_two_factor']);
                    $this->flash('error', 'Nombre maximal de tentatives atteint. Veuillez patienter avant de vous reconnecter.');
                    $this->redirect('login');
                }
                $remaining = TWO_FACTOR_MAX_ATTEMPTS - $attempts;
                $this->render('two_factor', [
                    'title'       => 'Vérification — ' . APP_NAME,
                    'currentPage' => 'login',
                    'error'       => 'Le code est invalide. Il vous reste ' . $remaining . ' essai' . ($remaining > 1 ? 's' : '') . '.',
                    'localMode'   => mailLogAllowed(),
                ]);
                return;
            }

            $update = $this->db->prepare(
                'UPDATE user_two_factor_challenges
                    SET consumed_at = NOW(), attempts = 0, locked_until = NULL
                  WHERE user_id = :user_id AND challenge_hash = :challenge_hash'
            );
            $update->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $update->bindValue(':challenge_hash', $challengeHash, PDO::PARAM_STR);
            $update->execute();
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('CITYFIX — validation du code de vérification indisponible.');
            unset($_SESSION['pending_two_factor']);
            $this->flash('error', 'La vérification est temporairement indisponible. Aucun accès n’a été ouvert.');
            $this->redirect('login');
        }

        unset($_SESSION['pending_two_factor']);
        $this->completeLoginById($userId);
    }

    // =================================================================
    // DÉCONNEXION (Partie 5) — en POST avec jeton CSRF
    // =================================================================
    public function logout(): void
    {
        $this->requirePost();
        if (!self::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $this->redirect('home');
        }
        self::destroySession();

        // Nouvelle session vide uniquement pour afficher le message de confirmation
        session_start();
        $this->flash('success', 'Vous êtes déconnecté.');
        $this->redirect('login');
    }

    /** Vide $_SESSION, supprime le cookie de session et détruit la session côté serveur. */
    public static function destroySession(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        self::$currentUser = null;
        self::$currentUserLoaded = true;
        self::$currentPermissions = [];
    }

    // =================================================================
    // MOT DE PASSE OUBLIÉ / RÉINITIALISATION
    // =================================================================
    public function forgotPassword(): void
    {
        $error = null;
        $sent = false;
        $testLink = null;   // affiché uniquement en mode test local

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');

            if (!self::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Jeton de sécurité invalide. Veuillez réessayer.';
            } elseif ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $error = "Veuillez saisir une adresse e-mail valide.";
            } else {
                $stmt = $this->db->prepare("SELECT id, prenom, nom, email FROM users WHERE email = :email AND statut = 'actif' LIMIT 1");
                $stmt->execute(['email' => $email]);
                $row = $stmt->fetch();

                if ($row) {
                    // Jeton aléatoire (64 caractères hexadécimaux) ; seul son SHA-256 est stocké en base
                    $token = bin2hex(random_bytes(32));
                    // Expiration calculée par MySQL (même horloge que le contrôle « > NOW() »),
                    // pour ne pas dépendre d'un fuseau horaire différent entre PHP et MySQL
                    $upd = $this->db->prepare(
                        'UPDATE users
                            SET reset_token_hash = :h, reset_expires_at = DATE_ADD(NOW(), INTERVAL :lifetime SECOND)
                          WHERE id = :id'
                    );
                    $upd->bindValue(':h', hash('sha256', $token), PDO::PARAM_STR);
                    $upd->bindValue(':lifetime', RESET_TOKEN_LIFETIME, PDO::PARAM_INT);
                    $upd->bindValue(':id', (int) $row['id'], PDO::PARAM_INT);
                    $upd->execute();

                    $link = $this->absoluteUrl(url('reset_password', ['token' => $token]));
                    $sent = $this->sendResetLink((string) $row['email'], trim($row['prenom'] . ' ' . $row['nom']), $link);

                    // Mode test local uniquement : le lien est aussi affiché à l'écran
                    if ($sent && mailLogAllowed()) {
                        $testLink = $link;
                    }
                }
                // Même message que l'e-mail existe ou non : on ne révèle pas les comptes existants
                $sent = true;
            }
        }

        $this->render('forgot_password', [
            'title'       => 'Mot de passe oublié — ' . APP_NAME,
            'currentPage' => 'login',
            'error'       => $error,
            'sent'        => $sent,
            'testLink'    => $testLink,
        ]);
    }

    public function resetPassword(): void
    {
        $token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
        $user = $this->findUserByResetToken($token);
        $errors = [];

        if ($user !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!self::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $errors['global'] = 'Jeton de sécurité invalide. Veuillez réessayer.';
            } else {
                $password = (string) ($_POST['password'] ?? '');
                $errors = $this->validatePassword($password, (string) ($_POST['password_confirm'] ?? ''));

                if ($errors === []) {
                    // Nouveau mot de passe + jeton invalidé (usage unique)
                    $stmt = $this->db->prepare(
                        'UPDATE users SET password = :p, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = :id'
                    );
                    $stmt->execute(['p' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user->getId()]);

                    $this->flash('success', 'Mot de passe modifié. Vous pouvez vous connecter.');
                    $this->redirect('login');
                }
            }
        }

        $this->render('reset_password', [
            'title'       => 'Nouveau mot de passe — ' . APP_NAME,
            'currentPage' => 'login',
            'token'       => $token,
            'validToken'  => $user !== null,
            'errors'      => $errors,
        ]);
    }

    private function findUserByResetToken(string $token): ?UserModel
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT u.*, r.nom AS role_nom, r.libelle AS role_libelle
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.reset_token_hash = :h AND u.reset_expires_at > NOW() AND u.statut = 'actif'
              LIMIT 1"
        );
        $stmt->execute(['h' => hash('sha256', $token)]);
        $row = $stmt->fetch();
        return $row ? UserModel::fromArray($row) : null;
    }

    /** Envoie le lien de réinitialisation (SMTP, ou journal en mode test local). */
    private function sendResetLink(string $email, string $name, string $link): bool
    {
        $minutes = intdiv(RESET_TOKEN_LIFETIME, 60);
        $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $html = '<p>Bonjour ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
              . '<p>Pour choisir un nouveau mot de passe, cliquez sur ce lien (valable ' . $minutes . ' minutes) :</p>'
              . '<p><a href="' . $safeLink . '">' . $safeLink . '</a></p>'
              . '<p>Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.</p>';
        $text = "Bonjour $name,\nLien de réinitialisation (valable $minutes min) : $link";

        return $this->sendMail($email, $name, 'CITYFIX — Réinitialisation de votre mot de passe', $html, $text);
    }

    /**
     * Point d'envoi unique des e-mails de l'application.
     *  - MAIL_MODE = 'smtp' : envoi réel avec PHPMailer (config/mail.local.php) ;
     *  - mode test local (APP_ENV = 'local' et MAIL_MODE = 'log') : écriture dans storage/logs/mail.log ;
     *  - toute autre combinaison (ex. production sans SMTP) : refus, rien n'est écrit dans un journal.
     * Le contenu du message (lien, code) n'est jamais transmis à error_log().
     */
    private function sendMail(string $email, string $name, string $subject, string $html, string $text): bool
    {
        if (MAIL_MODE === 'smtp') {
            return $this->sendSmtpMail($email, $name, $subject, $html, $text);
        }
        if (!mailLogAllowed()) {
            error_log('CITYFIX — envoi d’e-mail refusé : configurez MAIL_MODE = \'smtp\' hors développement local.');
            return false;
        }

        $directory = dirname(MAIL_LOG_FILE);
        if (!is_dir($directory) || !is_writable($directory)) {
            error_log('CITYFIX — dossier storage/logs introuvable ou non accessible en écriture : e-mail de test non écrit.');
            return false;
        }
        $entry = sprintf("[%s] À : %s <%s>\nObjet : %s\n%s\n\n", date('Y-m-d H:i:s'), $name, $email, $subject, $text);
        return file_put_contents(MAIL_LOG_FILE, $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    /** Lit et vérifie config/mail.local.php ; null si absent ou incomplet. */
    private function loadMailConfig(): ?array
    {
        $configFile = __DIR__ . '/../config/mail.local.php';
        if (!is_file($configFile)) {
            error_log('CITYFIX — config/mail.local.php manquant : e-mail non envoyé.');
            return null;
        }
        try {
            $cfg = require $configFile;
        } catch (\Throwable $e) {
            error_log('CITYFIX — config/mail.local.php illisible : e-mail non envoyé.');
            return null;
        }
        if (!is_array($cfg)) {
            return null;
        }
        foreach (['host', 'port', 'encryption', 'username', 'password', 'from_email', 'from_name'] as $key) {
            if (!isset($cfg[$key]) || !is_scalar($cfg[$key]) || (string) $cfg[$key] === '') {
                error_log('CITYFIX — config/mail.local.php incomplet (' . $key . ') : e-mail non envoyé.');
                return null;
            }
        }
        if (!filter_var((string) $cfg['from_email'], FILTER_VALIDATE_EMAIL)
            || !in_array($cfg['encryption'], ['tls', 'ssl'], true)
            || filter_var($cfg['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
            error_log('CITYFIX — config/mail.local.php invalide : e-mail non envoyé.');
            return null;
        }
        return $cfg;
    }

    private function sendSmtpMail(string $email, string $name, string $subject, string $html, string $text): bool
    {
        $cfg = $this->loadMailConfig();
        if ($cfg === null) {
            return false;
        }

        // PHPMailer est chargé par l'autoloader Composer (vendor/autoload.php, inclus dans index.php)
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = (string) $cfg['host'];
            $mail->Port       = (int) $cfg['port'];
            $mail->SMTPAuth   = true;
            $mail->Username   = (string) $cfg['username'];
            $mail->Password   = (string) $cfg['password'];
            $mail->SMTPSecure = $cfg['encryption'] === 'ssl'
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->CharSet = 'UTF-8';
            $mail->setFrom((string) $cfg['from_email'], (string) $cfg['from_name']);
            $mail->addAddress($email, $name);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text;
            $mail->send();
            return true;
        } catch (\Throwable $e) {
            // ErrorInfo décrit la panne SMTP, jamais le contenu du message
            error_log('CITYFIX — envoi e-mail impossible : ' . $mail->ErrorInfo);
            return false;
        }
    }

    private function absoluteUrl(string $relative): string
    {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . $relative;
    }

    // =================================================================
    // SESSION ET CONTRÔLE D'ACCÈS
    // =================================================================

    public static function isAuthenticated(): bool
    {
        return isset($_SESSION['user_id']) && self::currentUser() !== null;
    }

    /**
     * Utilisateur connecté, RELU EN BASE à chaque requête : un compte supprimé,
     * désactivé ou dont le rôle a changé perd immédiatement ses anciens droits.
     */
    public static function currentUser(): ?UserModel
    {
        if (self::$currentUserLoaded) {
            return self::$currentUser;
        }
        self::$currentUserLoaded = true;
        self::$currentUser = null;

        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $stmt = Database::getConnexion()->prepare(
            'SELECT u.*, r.nom AS role_nom, r.libelle AS role_libelle
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => (int) $_SESSION['user_id']]);
        $row = $stmt->fetch();

        if (!$row || $row['statut'] !== 'actif') {
            // Compte supprimé ou désactivé pendant la session : on déconnecte
            $_SESSION = [];
            $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Votre session a été fermée : compte indisponible ou désactivé.'];
            return null;
        }

        self::$currentUser = UserModel::fromArray($row);
        $_SESSION['role'] = self::$currentUser->getRoleNom();   // rôle toujours synchronisé avec la base
        return self::$currentUser;
    }

    /** @return string[] clés des permissions de l'utilisateur connecté */
    public static function permissions(): array
    {
        if (self::$currentPermissions !== null) {
            return self::$currentPermissions;
        }
        $user = self::currentUser();
        if ($user === null) {
            return self::$currentPermissions = [];
        }

        $db = Database::getConnexion();
        if ($user->getRoleNom() === 'admin') {
            // L'administrateur possède toujours toutes les permissions (verrouillé)
            $stmt = $db->query('SELECT cle FROM permissions');
        } else {
            $stmt = $db->prepare(
                'SELECT p.cle FROM permissions p
                   JOIN role_permission rp ON rp.permission_id = p.id
                  WHERE rp.role_id = :role AND p.reserve_admin = 0'
            );
            $stmt->execute(['role' => $user->getRoleId()]);
        }
        $permissions = array_column($stmt->fetchAll(), 'cle');
        if ($user->getRoleNom() !== 'admin') {
            $permissions = array_values(array_diff($permissions, self::ADMIN_ONLY_PERMISSIONS));
        }
        if ($user->getRoleNom() !== 'agent') {
            $permissions = array_values(array_diff($permissions, self::AGENT_ONLY_PERMISSIONS));
        }
        return self::$currentPermissions = $permissions;
    }

    public static function hasPermission(string $permission): bool
    {
        $user = self::currentUser();
        if ($user === null
            || ($user->getRoleNom() !== 'admin' && in_array($permission, self::ADMIN_ONLY_PERMISSIONS, true))
            || ($user->getRoleNom() !== 'agent' && in_array($permission, self::AGENT_ONLY_PERMISSIONS, true))) {
            return false;
        }
        return in_array($permission, self::permissions(), true);
    }

    /** Permissions réservées au rôle administrateur, indépendamment de la matrice en base. */
    public static function adminOnlyPermissions(): array
    {
        return self::ADMIN_ONLY_PERMISSIONS;
    }

    /** Permissions métier réservées au rôle agent. */
    public static function agentOnlyPermissions(): array
    {
        return self::AGENT_ONLY_PERMISSIONS;
    }

    /** Redirige vers la connexion si l'utilisateur n'est pas authentifié (workshop 5.3). */
    public static function requireAuth(): void
    {
        if (!self::isAuthenticated()) {
            if (empty($_SESSION['flash'])) {
                $_SESSION['flash'][] = ['type' => 'info', 'message' => 'Veuillez vous connecter pour accéder à cette page.'];
            }
            header('Location: ' . url('login'));
            exit;
        }
    }

    /** Exige une ou plusieurs permissions ; sinon page 403. À appeler AVANT toute opération sensible. */
    public static function requirePermission(string ...$permissions): void
    {
        self::requireAuth();
        foreach ($permissions as $permission) {
            if (!self::hasPermission($permission)) {
                Controller::renderError(403);
            }
        }
    }

    /** Méthodes du workshop (Partie 6.1), conservées pour la compatibilité. */
    public static function hasRole(string $role): bool
    {
        return self::isAuthenticated() && ($_SESSION['role'] ?? null) === $role;
    }

    public static function requireRole(string $role): void
    {
        self::requireAuth();
        if (($_SESSION['role'] ?? null) !== $role) {
            Controller::renderError(403);
        }
    }

    /** Redirige chaque rôle vers son espace dédié après connexion. */
    protected function redirectAfterLogin(): never
    {
        $user = self::currentUser();
        if ($user !== null && $user->getRoleNom() === 'admin') {
            $this->redirect('dashboard');
        }
        if ($user !== null && $user->getRoleNom() === 'agent') {
            $this->redirect('agent_requests');
        }
        $this->redirect('profile');
    }

    // =================================================================
    // MÉTHODES PARTAGÉES AVEC PasskeyController
    // (statiques comme currentUser() ou requireAuth() : appelées avec AuthController::...)
    // =================================================================

    /** Limitation des tentatives de connexion (par session) : vrai pendant le blocage. */
    public static function isLoginLocked(): bool
    {
        return isset($_SESSION['login_locked_until']) && time() < (int) $_SESSION['login_locked_until'];
    }

    /** Compte un échec (mot de passe ou Passkey) ; bloque 60 s après 5 échecs. */
    public static function registerFailedLogin(): void
    {
        $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
        if ($_SESSION['login_attempts'] >= self::MAX_LOGIN_ATTEMPTS) {
            $_SESSION['login_locked_until'] = time() + self::LOGIN_LOCK_SECONDS;
            $_SESSION['login_attempts'] = 0;
        }
    }

    /**
     * Ouvre la session d'un utilisateur ACTIF après une authentification réussie
     * (mot de passe + code 2FA, ou Passkey). Retourne null si le compte est introuvable ou inactif (U04).
     */
    public static function establishLoginSessionById(int $userId): ?UserModel
    {
        $stmt = Database::getConnexion()->prepare(
            "SELECT u.*, r.nom AS role_nom, r.libelle AS role_libelle
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id AND u.statut = 'actif' LIMIT 1"
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $user = UserModel::fromArray($row);
        session_regenerate_id(true);   // protection contre la fixation de session
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until'], $_SESSION['pending_two_factor']);
        $_SESSION['user_id']       = $user->getId();
        $_SESSION['role']          = $user->getRoleNom();
        $_SESSION['username']      = $user->getNomComplet();
        $_SESSION['last_activity'] = time();
        self::$currentUserLoaded = false;
        self::$currentPermissions = null;
        return $user;
    }

    protected function completeLoginById(int $userId): never
    {
        $user = self::establishLoginSessionById($userId);
        if ($user === null) {
            $this->flash('error', 'Ce compte est indisponible. Veuillez contacter l’administration.');
            $this->redirect('login');
        }

        $this->flash('success', 'Bienvenue, ' . $user->getPrenom() . ' !');
        $this->redirectAfterLogin();
    }

    // =================================================================
    // VÉRIFICATION EN DEUX ÉTAPES (U09)
    // Table user_two_factor_challenges (database/migration_user_two_factor.sql) :
    // une ligne par utilisateur, code haché, expiration, tentatives, blocage.
    // La session ne contient qu'un jeton aléatoire ; le code n'y est jamais stocké.
    // =================================================================

    /** @return string 'sent' (code envoyé), 'locked' (blocage en cours) ou 'unavailable' */
    private function startTwoFactorChallenge(UserModel $user): string
    {
        if (MAIL_MODE !== 'smtp' && !mailLogAllowed()) {
            error_log('CITYFIX — 2FA indisponible : aucun moyen d’envoi autorisé dans cet environnement.');
            return 'unavailable';
        }

        $userId = $user->getId();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $token = bin2hex(random_bytes(32));
        $params = [
            ':user_id'        => $userId,
            ':challenge_hash' => hash('sha256', $token, true),
            ':code_hash'      => password_hash($code, PASSWORD_DEFAULT),
        ];

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                'SELECT attempts, consumed_at,
                        (expires_at > NOW()) AS is_unexpired,
                        (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked
                   FROM user_two_factor_challenges
                  WHERE user_id = :user_id
                  LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['user_id' => $userId]);
            $previous = $stmt->fetch();

            if ($previous && (int) $previous['is_locked'] === 1) {
                $this->db->rollBack();
                return 'locked';
            }

            // Se reconnecter ne remet pas le compteur à zéro tant que le code précédent est encore valable
            $attempts = ($previous && empty($previous['consumed_at']) && (int) $previous['is_unexpired'] === 1)
                ? (int) $previous['attempts']
                : 0;

            $sql = $previous
                ? 'UPDATE user_two_factor_challenges
                      SET challenge_hash = :challenge_hash, code_hash = :code_hash, attempts = :attempts,
                          expires_at = DATE_ADD(NOW(), INTERVAL :lifetime SECOND),
                          locked_until = NULL, consumed_at = NULL, created_at = NOW()
                    WHERE user_id = :user_id'
                : 'INSERT INTO user_two_factor_challenges
                          (user_id, challenge_hash, code_hash, attempts, expires_at)
                   VALUES (:user_id, :challenge_hash, :code_hash, :attempts, DATE_ADD(NOW(), INTERVAL :lifetime SECOND))';
            $save = $this->db->prepare($sql);
            $save->bindValue(':user_id', $params[':user_id'], PDO::PARAM_INT);
            $save->bindValue(':challenge_hash', $params[':challenge_hash'], PDO::PARAM_STR);
            $save->bindValue(':code_hash', $params[':code_hash'], PDO::PARAM_STR);
            $save->bindValue(':attempts', $attempts, PDO::PARAM_INT);
            $save->bindValue(':lifetime', TWO_FACTOR_LIFETIME, PDO::PARAM_INT);
            $save->execute();
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('CITYFIX — 2FA indisponible : table user_two_factor_challenges absente ou inaccessible (migration à appliquer).');
            return 'unavailable';
        }

        if (!$this->sendTwoFactorCode($user->getEmail(), $user->getPrenom(), $code)) {
            // Code non reçu : on l'invalide pour qu'il ne puisse jamais servir
            $cancel = $this->db->prepare('UPDATE user_two_factor_challenges SET consumed_at = NOW() WHERE user_id = :user_id');
            $cancel->execute(['user_id' => $userId]);
            return 'unavailable';
        }

        $_SESSION['pending_two_factor'] = [
            'user_id'         => $userId,
            'challenge_token' => $token,
            'expires_at'      => time() + TWO_FACTOR_LIFETIME,
        ];
        return 'sent';
    }

    private function sendTwoFactorCode(string $email, string $firstName, string $code): bool
    {
        $minutes = intdiv(TWO_FACTOR_LIFETIME, 60);
        $text = "Bonjour $firstName,\nCode de vérification CITYFIX : $code\n"
              . "Il expire dans $minutes minutes et ne peut être utilisé qu’une seule fois.";
        $html = '<p>Bonjour ' . htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') . ',</p>'
              . '<p>Votre code de vérification CITYFIX est : <strong>' . $code . '</strong></p>'
              . '<p>Il expire dans ' . $minutes . ' minutes et ne peut être utilisé qu’une seule fois.</p>';

        return $this->sendMail($email, $firstName, 'CITYFIX — Code de vérification', $html, $text);
    }

    private function findRoleIdByNom(string $nom): int
    {
        $stmt = $this->db->prepare('SELECT id FROM roles WHERE nom = :nom LIMIT 1');
        $stmt->execute(['nom' => $nom]);
        return (int) $stmt->fetchColumn();
    }

    // =================================================================
    // CSRF (Partie 7.4)
    // =================================================================
    public static function getCsrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(mixed $token): bool
    {
        if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
