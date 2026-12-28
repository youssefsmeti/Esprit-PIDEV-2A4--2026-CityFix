<?php
/**
 * Controllers/RoleController.php
 * Rôles et permissions (réservé à l'administrateur).
 * Les trois rôles sont prédéfinis : pas de création ni de suppression de rôle.
 * L'administrateur attribue les permissions des rôles « citoyen » et « agent ».
 * Les permissions réservées à un rôle restent verrouillées par le serveur.
 */

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/RoleModel.php';
require_once __DIR__ . '/../Models/PermissionModel.php';

class RoleController extends Controller
{
    private const CITIZEN_FORBIDDEN = ['markets.requests.manage'];

    public function index(): void
    {
        AuthController::requirePermission('backoffice.access', 'roles.manage');

        $permissions = array_map(
            [PermissionModel::class, 'fromArray'],
            $this->db->query('SELECT * FROM permissions ORDER BY id')->fetchAll()
        );

        // Matrice : [role_id => [permission_id, ...]]
        $matrix = [];
        foreach ($this->db->query('SELECT role_id, permission_id FROM role_permission')->fetchAll() as $row) {
            $matrix[(int) $row['role_id']][] = (int) $row['permission_id'];
        }
        $roles = $this->findAllRoles();
        $agentOnlyPermissions = AuthController::agentOnlyPermissions();
        $agentOnlyIds = [];
        foreach ($permissions as $permission) {
            if (in_array($permission->getCle(), $agentOnlyPermissions, true)) {
                $agentOnlyIds[] = $permission->getId();
            }
        }
        foreach ($roles as $role) {
            if ($role->getNom() === 'admin') {
                $matrix[$role->getId()] = array_values(array_diff($matrix[$role->getId()] ?? [], $agentOnlyIds));
            }
        }

        $this->render('admin/roles/index', [
            'title'       => 'Rôles et permissions — Back Office ' . APP_NAME,
            'currentPage' => 'roles',
            'roles'       => $roles,
            'permissionList' => $permissions,   // ($permissions est réservé aux droits de l'utilisateur connecté)
            'matrix'      => $matrix,
            'adminOnlyPermissions' => AuthController::adminOnlyPermissions(),
            'agentOnlyPermissions' => $agentOnlyPermissions,
        ], 'layout_admin');
    }

    public function update(): void
    {
        $this->requirePost();
        AuthController::requirePermission('backoffice.access', 'roles.manage');
        $this->checkCsrfOrRedirect('roles');

        // Permissions attribuables (hors permissions réservées à l'admin), indexées par clé
        $assignable = [];
        foreach ($this->db->query('SELECT id, cle FROM permissions WHERE reserve_admin = 0')->fetchAll() as $row) {
            if (in_array($row['cle'], AuthController::adminOnlyPermissions(), true)) {
                continue;
            }
            $assignable[$row['cle']] = (int) $row['id'];
        }
        $posted = $_POST['perms'] ?? [];
        if (!is_array($posted)) {
            $posted = [];
        }

        $this->db->beginTransaction();
        try {
            foreach ($this->findAllRoles() as $role) {
                if ($role->getNom() === 'admin') {
                    continue;   // rôle administrateur verrouillé
                }

                $selectedKeys = [];
                foreach ((array) ($posted[$role->getId()] ?? []) as $key) {
                    if (is_string($key)
                        && isset($assignable[$key])
                        && ($role->getNom() === 'agent' || !in_array($key, AuthController::agentOnlyPermissions(), true))
                        && !($role->getNom() === 'citoyen' && in_array($key, self::CITIZEN_FORBIDDEN, true))) {
                        $selectedKeys[] = $key;
                    }
                }
                $selectedKeys = array_unique($selectedKeys);

                $del = $this->db->prepare('DELETE FROM role_permission WHERE role_id = :r');
                $del->execute(['r' => $role->getId()]);

                $ins = $this->db->prepare('INSERT INTO role_permission (role_id, permission_id) VALUES (:r, :p)');
                foreach ($selectedKeys as $key) {
                    $ins->execute(['r' => $role->getId(), 'p' => $assignable[$key]]);
                }
            }
            $this->db->commit();
            $this->flash('success', 'Permissions enregistrées.');
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log('CITYFIX — mise à jour des permissions : ' . $e->getMessage());
            $this->flash('error', 'Erreur lors de l’enregistrement des permissions.');
        }

        $this->redirect('roles');
    }
}
