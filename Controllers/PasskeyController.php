<?php

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/AuthController.php';

use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Counter\CounterChecker;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\Exception\CounterException;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

final class CityFixPasskeyCounterChecker implements CounterChecker
{
    public function check(CredentialRecord $credentialRecord, int $currentCounter): void
    {
        // Authenticators without a counter legitimately report zero for both values.
        if ($credentialRecord->counter === 0 && $currentCounter === 0) {
            return;
        }
        if ($currentCounter <= $credentialRecord->counter) {
            throw CounterException::create($currentCounter, $credentialRecord->counter, 'Invalid counter.');
        }
    }
}

class PasskeyController extends Controller
{
    private const CHALLENGE_LIFETIME = 300;
    private const MAX_REQUEST_BYTES = 262144;

    public function registrationOptions(): never
    {
        $this->requirePost();
        $this->requireJsonProfilePermission();
        $input = $this->readJsonBody();
        if (!AuthController::verifyCsrfToken($input['csrf_token'] ?? null)) {
            $this->jsonResponse(403, ['error' => 'Jeton de sécurité invalide. Rechargez la page.']);
        }

        try {
            $config = $this->passkeyConfiguration();
            $user = AuthController::currentUser();
            $userId = $user->getId();
            $userHandle = $this->getOrCreateUserHandle($userId);
            $serializer = $this->serializer();
            $excludedCredentials = [];

            $stmt = $this->db->prepare('SELECT credential_record FROM user_passkeys WHERE user_id = :user_id');
            $stmt->execute(['user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $recordJson) {
                $record = $serializer->deserialize((string) $recordJson, CredentialRecord::class, 'json');
                $excludedCredentials[] = $record->getPublicKeyCredentialDescriptor();
            }

            $options = PublicKeyCredentialCreationOptions::create(
                PublicKeyCredentialRpEntity::create($config['rp_name'], $config['rp_id']),
                PublicKeyCredentialUserEntity::create(
                    $user->getEmail(),
                    $userHandle,
                    $user->getNomComplet()
                ),
                random_bytes(32),
                [
                    PublicKeyCredentialParameters::create('public-key', -7),
                    PublicKeyCredentialParameters::create('public-key', -257),
                ],
                AuthenticatorSelectionCriteria::create(
                    null,
                    AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                    AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED
                ),
                PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
                $excludedCredentials,
                60000
            );

            $optionsJson = $serializer->serialize($options, 'json');
            $_SESSION['passkey_registration'] = [
                'user_id'     => $userId,
                'user_handle' => $userHandle,
                'options'     => $optionsJson,
                'expires_at'  => time() + self::CHALLENGE_LIFETIME,
            ];
            $this->jsonResponse(200, ['publicKey' => json_decode($optionsJson, true, 512, JSON_THROW_ON_ERROR)]);
        } catch (PDOException $e) {
            error_log('CITYFIX — stockage des Passkeys indisponible.');
            $this->jsonResponse(503, ['error' => 'La gestion des Passkeys est indisponible. Vérifiez la migration de la base de données.']);
        } catch (Throwable $e) {
            error_log('CITYFIX — préparation de l’enregistrement Passkey impossible.');
            $this->jsonResponse(503, ['error' => 'La configuration Passkey est absente ou invalide.']);
        }
    }

    public function registrationVerify(): never
    {
        $this->requirePost();
        $this->requireJsonProfilePermission();
        $input = $this->readJsonBody();
        if (!AuthController::verifyCsrfToken($input['csrf_token'] ?? null)) {
            $this->jsonResponse(403, ['error' => 'Jeton de sécurité invalide. Rechargez la page.']);
        }

        $pending = $_SESSION['passkey_registration'] ?? null;
        unset($_SESSION['passkey_registration']);
        $user = AuthController::currentUser();
        if (!is_array($pending)
            || (int) ($pending['user_id'] ?? 0) !== $user->getId()
            || (int) ($pending['expires_at'] ?? 0) < time()
            || !isset($input['credential']) || !is_array($input['credential'])) {
            $this->jsonResponse(400, ['error' => 'La demande d’enregistrement a expiré. Recommencez.']);
        }

        try {
            $config = $this->passkeyConfiguration();
            $serializer = $this->serializer();
            $options = $serializer->deserialize(
                (string) $pending['options'],
                PublicKeyCredentialCreationOptions::class,
                'json'
            );
            $credential = $serializer->deserialize(
                json_encode($input['credential'], JSON_THROW_ON_ERROR),
                PublicKeyCredential::class,
                'json'
            );
            if ($credential->type !== 'public-key'
                || !$credential->response instanceof AuthenticatorAttestationResponse
                || strlen($credential->rawId) < 1
                || strlen($credential->rawId) > 1023) {
                $this->jsonResponse(400, ['error' => 'Réponse Passkey invalide. Recommencez l’enregistrement.']);
            }

            $record = AuthenticatorAttestationResponseValidator::create(
                $this->ceremonyFactory($config)->creationCeremony()
            )->check($credential->response, $options, $config['rp_id']);

            if (!hash_equals((string) $pending['user_handle'], $record->userHandle)
                || !hash_equals($credential->rawId, $record->publicKeyCredentialId)) {
                $this->jsonResponse(400, ['error' => 'La vérification de la Passkey a échoué.']);
            }

            $recordJson = $serializer->serialize($record, 'json');
            $stmt = $this->db->prepare(
                'INSERT INTO user_passkeys (user_id, credential_id_hash, credential_id, user_handle, credential_record)
                 VALUES (:user_id, :credential_id_hash, :credential_id, :user_handle, :credential_record)'
            );
            $stmt->bindValue(':user_id', $user->getId(), PDO::PARAM_INT);
            $stmt->bindValue(':credential_id_hash', hash('sha256', $credential->rawId, true), PDO::PARAM_STR);
            $stmt->bindValue(':credential_id', $credential->rawId, PDO::PARAM_STR);
            $stmt->bindValue(':user_handle', $record->userHandle, PDO::PARAM_STR);
            $stmt->bindValue(':credential_record', $recordJson, PDO::PARAM_STR);
            $stmt->execute();

            $this->jsonResponse(200, ['message' => 'Passkey enregistrée.']);
        } catch (PDOException $e) {
            if ($this->isUniqueViolation($e)) {
                $this->jsonResponse(409, ['error' => 'Cette Passkey est déjà enregistrée.']);
            }
            error_log('CITYFIX — enregistrement de Passkey impossible.');
            $this->jsonResponse(503, ['error' => 'La Passkey n’a pas pu être enregistrée. Réessayez plus tard.']);
        } catch (Throwable $e) {
            $this->jsonResponse(400, ['error' => 'La vérification de la Passkey a échoué. Recommencez.']);
        }
    }

    public function loginOptions(): never
    {
        $this->requirePost();
        $input = $this->readJsonBody();
        if (!AuthController::verifyCsrfToken($input['csrf_token'] ?? null)) {
            $this->jsonResponse(403, ['error' => 'Jeton de sécurité invalide. Rechargez la page.']);
        }
        if (AuthController::isLoginLocked()) {
            $this->jsonResponse(429, ['error' => 'Trop de tentatives. Patientez une minute avant de réessayer.']);
        }

        try {
            $config = $this->passkeyConfiguration();
            $serializer = $this->serializer();
            $options = PublicKeyCredentialRequestOptions::create(
                random_bytes(32),
                $config['rp_id'],
                [],
                PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                60000
            );
            $optionsJson = $serializer->serialize($options, 'json');
            $_SESSION['passkey_login'] = [
                'options'    => $optionsJson,
                'expires_at' => time() + self::CHALLENGE_LIFETIME,
            ];
            $this->jsonResponse(200, ['publicKey' => json_decode($optionsJson, true, 512, JSON_THROW_ON_ERROR)]);
        } catch (Throwable $e) {
            error_log('CITYFIX — préparation de l’authentification Passkey impossible.');
            $this->jsonResponse(503, ['error' => 'La configuration Passkey est absente ou invalide.']);
        }
    }

    public function loginVerify(): never
    {
        $this->requirePost();
        $input = $this->readJsonBody();
        if (!AuthController::verifyCsrfToken($input['csrf_token'] ?? null)) {
            $this->jsonResponse(403, ['error' => 'Jeton de sécurité invalide. Rechargez la page.']);
        }
        if (AuthController::isLoginLocked()) {
            $this->jsonResponse(429, ['error' => 'Trop de tentatives. Patientez une minute avant de réessayer.']);
        }

        $pending = $_SESSION['passkey_login'] ?? null;
        unset($_SESSION['passkey_login']);
        if (!is_array($pending)
            || (int) ($pending['expires_at'] ?? 0) < time()
            || !isset($input['credential']) || !is_array($input['credential'])) {
            $this->jsonResponse(400, ['error' => 'La demande de connexion a expiré. Recommencez.']);
        }

        $transactionStarted = false;
        try {
            $config = $this->passkeyConfiguration();
            $serializer = $this->serializer();
            $options = $serializer->deserialize(
                (string) $pending['options'],
                PublicKeyCredentialRequestOptions::class,
                'json'
            );
            $credential = $serializer->deserialize(
                json_encode($input['credential'], JSON_THROW_ON_ERROR),
                PublicKeyCredential::class,
                'json'
            );
            if ($credential->type !== 'public-key'
                || !$credential->response instanceof AuthenticatorAssertionResponse
                || strlen($credential->rawId) < 1
                || strlen($credential->rawId) > 1023) {
                AuthController::registerFailedLogin();
                $this->jsonResponse(400, ['error' => 'La vérification Passkey a échoué. Recommencez.']);
            }

            $this->db->beginTransaction();
            $transactionStarted = true;
            $stmt = $this->db->prepare(
                'SELECT id, user_id, credential_id, user_handle, credential_record
                   FROM user_passkeys WHERE credential_id_hash = :credential_id_hash LIMIT 1 FOR UPDATE'
            );
            $stmt->bindValue(':credential_id_hash', hash('sha256', $credential->rawId, true), PDO::PARAM_STR);
            $stmt->execute();
            $row = $stmt->fetch();
            if (!$row || !hash_equals((string) $row['credential_id'], $credential->rawId)) {
                $this->db->rollBack();
                $transactionStarted = false;
                AuthController::registerFailedLogin();
                $this->jsonResponse(401, ['error' => 'La vérification Passkey a échoué. Recommencez.']);
            }

            $record = $serializer->deserialize((string) $row['credential_record'], CredentialRecord::class, 'json');
            if (!hash_equals((string) $row['user_handle'], $record->userHandle)) {
                $this->db->rollBack();
                $transactionStarted = false;
                AuthController::registerFailedLogin();
                $this->jsonResponse(401, ['error' => 'La vérification Passkey a échoué. Recommencez.']);
            }

            $updatedRecord = AuthenticatorAssertionResponseValidator::create(
                $this->ceremonyFactory($config)->requestCeremony()
            )->check(
                $record,
                $credential->response,
                $options,
                $config['rp_id'],
                (string) $row['user_handle']
            );

            $update = $this->db->prepare(
                'UPDATE user_passkeys
                    SET credential_record = :record, last_used_at = CURRENT_TIMESTAMP
                  WHERE id = :id AND user_id = :user_id'
            );
            $update->execute([
                'record'  => $serializer->serialize($updatedRecord, 'json'),
                'id'      => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
            ]);
            $this->db->commit();
            $transactionStarted = false;

            $user = AuthController::establishLoginSessionById((int) $row['user_id']);
            if ($user === null) {
                $this->jsonResponse(401, ['error' => 'Ce compte est indisponible.']);
            }
            $this->flash('success', 'Bienvenue, ' . $user->getPrenom() . ' !');
            $this->jsonResponse(200, ['message' => 'Connexion réussie.']);
        } catch (PDOException $e) {
            if ($transactionStarted && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('CITYFIX — authentification Passkey indisponible.');
            $this->jsonResponse(503, ['error' => 'La connexion Passkey est indisponible.']);
        } catch (Throwable $e) {
            if ($transactionStarted && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            AuthController::registerFailedLogin();
            $this->jsonResponse(401, ['error' => 'La vérification Passkey a échoué. Recommencez.']);
        }
    }

    public function remove(): never
    {
        $this->requirePost();
        AuthController::requirePermission('profile.manage');
        $this->checkCsrfOrRedirect('profile');

        $credentialId = filter_var($_POST['credential_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($credentialId === false) {
            $this->flash('error', 'Passkey invalide.');
            $this->redirect('profile');
        }

        try {
            $stmt = $this->db->prepare('DELETE FROM user_passkeys WHERE id = :id AND user_id = :user_id');
            $stmt->execute([
                'id'      => (int) $credentialId,
                'user_id' => AuthController::currentUser()->getId(),
            ]);
            $this->flash(
                $stmt->rowCount() === 1 ? 'success' : 'error',
                $stmt->rowCount() === 1 ? 'Passkey supprimée.' : 'Cette Passkey est introuvable.'
            );
        } catch (PDOException $e) {
            error_log('CITYFIX — suppression de Passkey impossible.');
            $this->flash('error', 'La Passkey n’a pas pu être supprimée. Réessayez plus tard.');
        }
        $this->redirect('profile');
    }

    /**
     * Version JSON de requirePermission('profile.manage') pour les appels fetch() de passkeys.js :
     * même contrôle côté serveur, mais réponse JSON (401/403) au lieu d'une redirection HTML.
     */
    private function requireJsonProfilePermission(): void
    {
        if (!AuthController::isAuthenticated()) {
            $this->jsonResponse(401, ['error' => 'Veuillez vous reconnecter.']);
        }
        if (!AuthController::hasPermission('profile.manage')) {
            $this->jsonResponse(403, ['error' => 'Accès refusé.']);
        }
    }

    private function getOrCreateUserHandle(int $userId): string
    {
        return hash('sha256', "CITYFIX WebAuthn user handle\0" . $userId, true);
    }

    private function passkeyConfiguration(): array
    {
        $configFile = __DIR__ . '/../config/passkeys.local.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Passkey configuration is missing.');
        }
        $config = require $configFile;
        if (!is_array($config)
            || !isset($config['rp_id'], $config['rp_name'], $config['allowed_origins'])
            || !is_string($config['rp_id'])
            || !is_string($config['rp_name'])
            || !is_array($config['allowed_origins'])
            || $config['allowed_origins'] === []) {
            throw new RuntimeException('Invalid Passkey configuration.');
        }

        $rpId = strtolower(trim($config['rp_id']));
        if (filter_var($rpId, FILTER_VALIDATE_IP)
            || !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/', $rpId)) {
            throw new RuntimeException('Invalid relying party ID.');
        }

        $origins = [];
        foreach ($config['allowed_origins'] as $origin) {
            if (!is_string($origin)) {
                throw new RuntimeException('Invalid allowed origin.');
            }
            $parts = parse_url($origin);
            if (!is_array($parts)
                || !isset($parts['scheme'], $parts['host'])
                || array_key_exists('user', $parts)
                || array_key_exists('pass', $parts)
                || array_key_exists('path', $parts)
                || array_key_exists('query', $parts)
                || array_key_exists('fragment', $parts)
                || !in_array(strtolower($parts['scheme']), ['https', 'http'], true)
                || (strtolower($parts['scheme']) !== 'https' && strtolower($parts['host']) !== 'localhost')
                || !self::originMatchesRpId(strtolower($parts['host']), $rpId)
                || (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535))) {
                throw new RuntimeException('Invalid allowed origin.');
            }
            $origins[] = strtolower($origin);
        }

        return [
            'rp_id'           => $rpId,
            'rp_name'         => trim($config['rp_name']),
            'allowed_origins' => array_values(array_unique($origins)),
        ];
    }

    private static function originMatchesRpId(string $host, string $rpId): bool
    {
        return $host === $rpId || str_ends_with($host, '.' . $rpId);
    }

    private function serializer(): SerializerInterface
    {
        return (new WebauthnSerializerFactory(new AttestationStatementSupportManager()))->create();
    }

    private function ceremonyFactory(array $config): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();
        $factory->setAllowedOrigins($config['allowed_origins']);
        $factory->setCounterChecker(new CityFixPasskeyCounterChecker());
        return $factory;
    }

    private function readJsonBody(): array
    {
        $body = file_get_contents('php://input');
        if ($body === false || strlen($body) > self::MAX_REQUEST_BYTES) {
            $this->jsonResponse(413, ['error' => 'Requête trop volumineuse.']);
        }
        try {
            $input = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->jsonResponse(400, ['error' => 'Requête invalide.']);
        }
        if (!is_array($input)) {
            $this->jsonResponse(400, ['error' => 'Requête invalide.']);
        }
        return $input;
    }

    private function jsonResponse(int $status, array $data): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function isUniqueViolation(PDOException $e): bool
    {
        return isset($e->errorInfo[0], $e->errorInfo[1])
            && $e->errorInfo[0] === '23000'
            && in_array((int) $e->errorInfo[1], [1062, 1022], true);
    }
}
