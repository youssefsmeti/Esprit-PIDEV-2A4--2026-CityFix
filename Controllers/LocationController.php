<?php
declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/LocationModel.php';

class LocationController extends Controller
{
    private const DISPONIBILITES = ['disponible', 'occupe'];

    public function index(): void
    {
        $this->requireMarketPermission();
        $filters = [
            'id_marche' => $this->intParam('id_marche', $_GET),
            'disponibilite' => (string) ($_GET['disponibilite'] ?? ''),
        ];
        if (!in_array($filters['disponibilite'], self::DISPONIBILITES, true)) {
            $filters['disponibilite'] = '';
        }

        $where = [];
        $params = [];
        if ($filters['id_marche'] > 0) {
            $where[] = 'l.id_marche = :id_marche';
            $params['id_marche'] = $filters['id_marche'];
        } else {
            $filters['id_marche'] = 0;
        }
        if ($filters['disponibilite'] !== '') {
            $where[] = 'l.disponibilite = :disponibilite';
            $params['disponibilite'] = $filters['disponibilite'];
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $stmt = $this->db->prepare(
            "SELECT l.*, m.nom AS nom_marche
               FROM market_locations l
               JOIN markets m ON m.id = l.id_marche
               $whereSql
           ORDER BY m.nom, l.numero"
        );
        $stmt->execute($params);

        $this->render('admin/locations/index', [
            'title' => 'Gestion des emplacements — ' . APP_NAME,
            'currentPage' => 'locations',
            'locations' => array_map([LocationModel::class, 'fromArray'], $stmt->fetchAll()),
            'markets' => $this->markets(),
            'filters' => $filters,
        ], 'layout_admin');
    }

    public function show(): void
    {
        $this->requireMarketPermission();
        $location = $this->findLocation($this->intParam('id', $_GET));
        if ($location === null) {
            Controller::renderError(404);
        }

        $this->render('admin/locations/show', [
            'title' => 'Emplacement ' . $location['numero'] . ' — ' . APP_NAME,
            'currentPage' => 'locations',
            'location' => LocationModel::fromArray($location),
        ], 'layout_admin');
    }

    public function create(array $errors = [], array $old = []): void
    {
        $this->requireMarketPermission();
        if ($old === []) {
            $old['id_marche'] = $this->intParam('id_marche', $_GET);
        }
        $this->renderLocationForm(null, $errors, $old, false);
    }

    public function store(): void
    {
        $this->requirePost();
        $this->requireMarketPermission();
        $this->checkCsrfOrRedirect('admin_location_create');

        [$data, $errors] = $this->validateLocation($_POST);
        if ($errors !== []) {
            $this->create($errors, $data);
            return;
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO market_locations (numero, superficie, prix, disponibilite, id_marche)
                 VALUES (:numero, :superficie, :prix, :disponibilite, :id_marche)'
            );
            $stmt->execute($data);
        } catch (PDOException $e) {
            if ($this->isDuplicateNumber($e)) {
                $errors['numero'] = 'Ce numéro existe déjà dans ce marché.';
                $this->create($errors, $data);
                return;
            }
            throw $e;
        }

        $this->flash('success', 'Emplacement créé avec succès.');
        $this->redirect('admin_locations', ['id_marche' => $data['id_marche']]);
    }

    public function edit(array $errors = [], array $old = []): void
    {
        $this->requireMarketPermission();
        $id = $this->intParam('id', $old ?: $_GET);
        $location = $this->findLocation($id);
        if ($location === null) {
            Controller::renderError(404);
        }
        $this->renderLocationForm($location, $errors, $old ?: $location, true);
    }

    public function update(): void
    {
        $this->requirePost();
        $this->requireMarketPermission();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_location_edit', ['id' => $id]);

        $location = $this->findLocation($id);
        if ($location === null) {
            Controller::renderError(404);
        }
        [$data, $errors] = $this->validateLocation($_POST, $id);
        if ($errors !== []) {
            $this->edit($errors, $data + ['id' => $id]);
            return;
        }

        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id FROM market_locations WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if (!$lock->fetch()) {
                $this->db->rollBack();
                Controller::renderError(404);
            }

            if ($data['disponibilite'] === 'disponible' && $this->hasLegacyAcceptedRequest($id)) {
                $this->db->rollBack();
                $errors['disponibilite'] = 'Une ancienne demande acceptée sans période bloque cet emplacement.';
                $this->edit($errors, $data + ['id' => $id]);
                return;
            }

            $stmt = $this->db->prepare(
                'UPDATE market_locations
                    SET numero = :numero, superficie = :superficie, prix = :prix,
                        disponibilite = :disponibilite, id_marche = :id_marche
                  WHERE id = :id'
            );
            $stmt->execute($data + ['id' => $id]);
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($this->isDuplicateNumber($e)) {
                $errors['numero'] = 'Ce numéro existe déjà dans ce marché.';
                $this->edit($errors, $data + ['id' => $id]);
                return;
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->flash('success', 'Emplacement mis à jour avec succès.');
        $this->redirect('admin_location_show', ['id' => $id]);
    }

    public function delete(): void
    {
        $this->requirePost();
        $this->requireMarketPermission();
        $this->checkCsrfOrRedirect('admin_locations');

        $id = $this->intParam('id', $_POST);
        if ($this->findLocation($id) === null) {
            Controller::renderError(404);
        }
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id FROM market_locations WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if (!$lock->fetch()) {
                $this->db->rollBack();
                Controller::renderError(404);
            }
            $requests = $this->db->prepare('SELECT COUNT(*) FROM market_requests WHERE location_id = :id');
            $requests->execute(['id' => $id]);
            if ((int) $requests->fetchColumn() > 0) {
                $this->db->rollBack();
                $this->flash('error', 'Cet emplacement ne peut pas être supprimé car il possède un historique de demandes.');
                $this->redirect('admin_location_show', ['id' => $id]);
            }
            $stmt = $this->db->prepare('DELETE FROM market_locations WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1451) {
                $this->flash('error', 'Cet emplacement possède un historique de demandes et ne peut pas être supprimé.');
                $this->redirect('admin_location_show', ['id' => $id]);
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->flash('success', 'Emplacement supprimé.');
        $this->redirect('admin_locations');
    }

    private function requireMarketPermission(): void
    {
        AuthController::requirePermission('backoffice.access', 'markets.manage');
    }

    private function renderLocationForm(?array $location, array $errors, array $old, bool $isEdit): void
    {
        if ($this->markets() === []) {
            $this->flash('error', 'Créez d’abord un marché avant d’ajouter un emplacement.');
            $this->redirect('admin_markets');
        }

        $this->render('admin/locations/form', [
            'title' => $isEdit ? 'Modifier un emplacement — ' . APP_NAME : 'Nouvel emplacement — ' . APP_NAME,
            'currentPage' => 'locations',
            'location' => $location ? LocationModel::fromArray($location) : new LocationModel(),
            'markets' => $this->markets(),
            'errors' => $errors,
            'old' => $old,
            'isEdit' => $isEdit,
        ], 'layout_admin');
    }

    private function markets(): array
    {
        return $this->db->query('SELECT id, nom FROM markets ORDER BY nom')->fetchAll();
    }

    private function hasLegacyAcceptedRequest(int $locationId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM market_requests
              WHERE location_id = :id
                AND statut = 'acceptee'
                AND (start_date IS NULL OR end_date IS NULL)
              LIMIT 1"
        );
        $stmt->execute(['id' => $locationId]);
        return (bool) $stmt->fetch();
    }

    private function findLocation(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $stmt = $this->db->prepare(
            'SELECT l.*, m.nom AS nom_marche
               FROM market_locations l
               JOIN markets m ON m.id = l.id_marche
              WHERE l.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function validateLocation(array $post, int $ignoreId = 0): array
    {
        $data = [
            'numero' => trim((string) ($post['numero'] ?? '')),
            'superficie' => trim((string) ($post['superficie'] ?? '')),
            'prix' => trim((string) ($post['prix'] ?? '')),
            'disponibilite' => (string) ($post['disponibilite'] ?? ''),
            'id_marche' => $this->intParam('id_marche', $post),
        ];
        $errors = [];

        if (mb_strlen($data['numero'], 'UTF-8') < 1 || mb_strlen($data['numero'], 'UTF-8') > 30
            || !preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N}\\s._-]*$/u", $data['numero'])) {
            $errors['numero'] = 'Saisissez un numéro valide de 1 à 30 caractères.';
        }
        if (!$this->validDecimal($data['superficie'], 6, true)) {
            $errors['superficie'] = 'La superficie doit être un nombre positif (maximum 6 chiffres avant la virgule).';
        }
        if (!$this->validDecimal($data['prix'], 8, false)) {
            $errors['prix'] = 'Le prix doit être un nombre positif ou nul (en TND).';
        }
        if (!in_array($data['disponibilite'], self::DISPONIBILITES, true)) {
            $errors['disponibilite'] = 'La disponibilité sélectionnée est invalide.';
        }

        $marketStmt = $this->db->prepare('SELECT id FROM markets WHERE id = :id');
        $marketStmt->execute(['id' => $data['id_marche']]);
        if ($data['id_marche'] < 1 || !$marketStmt->fetch()) {
            $errors['id_marche'] = 'Sélectionnez un marché existant.';
        }

        if (!isset($errors['numero']) && !isset($errors['id_marche'])) {
            $duplicate = $this->db->prepare(
                'SELECT id FROM market_locations
                  WHERE id_marche = :market AND numero = :numero AND id <> :id
                  LIMIT 1'
            );
            $duplicate->execute([
                'market' => $data['id_marche'],
                'numero' => $data['numero'],
                'id' => $ignoreId,
            ]);
            if ($duplicate->fetch()) {
                $errors['numero'] = 'Ce numéro existe déjà dans ce marché.';
            }
        }

        return [$data, $errors];
    }

    private function validDecimal(string $value, int $maxIntegerDigits, bool $strictlyPositive): bool
    {
        if (!preg_match('/^(?:\d+|\d*\.\d{1,2})$/D', $value)) {
            return false;
        }
        $integer = explode('.', $value, 2)[0];
        $integerDigits = strlen(ltrim($integer, '0'));
        if ($integerDigits > $maxIntegerDigits) {
            return false;
        }
        $number = (float) $value;
        return is_finite($number) && ($strictlyPositive ? $number > 0 : $number >= 0);
    }

    private function isDuplicateNumber(PDOException $e): bool
    {
        return $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
