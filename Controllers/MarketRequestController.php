<?php
declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/MarketRequestModel.php';
require_once __DIR__ . '/../Models/RequestPriority.php';
require_once __DIR__ . '/../Models/ReservationPeriod.php';

class MarketRequestController extends Controller
{
    private const STATUSES = ['en_attente', 'acceptee', 'rejetee', 'annulee'];
    private const MAX_MESSAGE_LENGTH = 2000;

    public function citizenIndex(): void
    {
        $citizen = $this->requireCitizen();
        $stmt = $this->db->prepare($this->requestSelect() . '
            WHERE r.user_id = :user_id
            ORDER BY r.created_at DESC, r.id DESC');
        $stmt->execute(['user_id' => $citizen->getId()]);

        $this->render('market_requests/index', [
            'title' => 'Mes demandes de réservation — ' . APP_NAME,
            'currentPage' => 'market_requests',
            'requests' => array_map([MarketRequestModel::class, 'fromArray'], $stmt->fetchAll()),
        ]);
    }

    public function citizenShow(): void
    {
        $citizen = $this->requireCitizen();
        $request = $this->findRequest($this->intParam('id', $_GET), $citizen->getId());
        if ($request === null) {
            Controller::renderError(404);
        }

        $this->render('market_requests/show', [
            'title' => 'Demande #' . $request->getId() . ' — ' . APP_NAME,
            'currentPage' => 'market_requests',
            'request' => $request,
            'history' => $this->requestHistory($request->getId()),
            'conflicts' => $this->findPeriodConflicts(
                $request->getLocationId(),
                $request->getStartDate(),
                $request->getEndDate(),
                $request->getId()
            ),
        ]);
    }

    public function create(array $errors = [], array $old = []): void
    {
        $this->requireCitizen();
        $locationId = isset($old['location_id'])
            ? $this->intParam('location_id', $old)
            : $this->intParam('id', $_GET);
        $location = $this->findRequestableLocation($locationId);
        if ($location === null) {
            Controller::renderError(404);
        }

        $this->render('market_requests/form', [
            'title' => 'Demander un emplacement — ' . APP_NAME,
            'currentPage' => 'markets',
            'location' => $location,
            'requestId' => 0,
            'errors' => $errors,
            'old' => $old,
            'conflicts' => $this->formPeriodConflicts(
                $locationId,
                $old['start_date'] ?? null,
                $old['end_date'] ?? null
            ),
            'isEdit' => false,
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        $citizen = $this->requireCitizen();
        $locationId = $this->intParam('location_id', $_POST);
        $this->checkCsrfOrRedirect('market_request_create', ['id' => $locationId]);

        [$data, $errors] = $this->validateRequest($_POST);
        if ($errors !== []) {
            $this->create($errors, $data);
            return;
        }

        $this->db->beginTransaction();
        try {
            $location = $this->lockLocation($data['location_id']);
            if ($location === null || $location['statut_marche'] !== 'actif'
                || $location['disponibilite'] !== 'disponible') {
                $this->db->rollBack();
                $this->flash('error', 'Cet emplacement n’est plus disponible.');
                $this->redirect('markets');
            }

            $stmt = $this->db->prepare(
                'INSERT INTO market_requests (user_id, location_id, start_date, end_date, message)
                 VALUES (:user_id, :location_id, :start_date, :end_date, :message)'
            );
            $stmt->execute([
                'user_id' => $citizen->getId(),
                'location_id' => $data['location_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'message' => $data['message'],
            ]);
            $requestId = (int) $this->db->lastInsertId();
            $this->recordHistory($requestId, 'en_attente', $citizen->getId());
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->flash('success', 'Votre demande a été envoyée.');
        $this->redirect('market_request_show', ['id' => $requestId]);
    }

    public function citizenEdit(array $errors = [], array $old = []): void
    {
        $citizen = $this->requireCitizen();
        $id = $this->intParam('id', $old ?: $_GET);
        $request = $this->findRequest($id, $citizen->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!$request->isPending()) {
            Controller::renderError(403);
        }

        $this->render('market_requests/form', [
            'title' => 'Modifier ma demande — ' . APP_NAME,
            'currentPage' => 'market_requests',
            'location' => null,
            'locations' => $this->requestableLocations($request->getLocationId()),
            'requestId' => $request->getId(),
            'request' => $request,
            'errors' => $errors,
            'old' => $old ?: [
                'location_id' => $request->getLocationId(),
                'start_date' => $request->getStartDate() ?? '',
                'end_date' => $request->getEndDate() ?? '',
                'message' => $request->getMessage(),
            ],
            'conflicts' => $this->formPeriodConflicts(
                $this->intParam('location_id', $old ?: ['location_id' => $request->getLocationId()]),
                ($old['start_date'] ?? $request->getStartDate()),
                ($old['end_date'] ?? $request->getEndDate()),
                $request->getId()
            ),
            'isEdit' => true,
        ]);
    }

    public function citizenUpdate(): void
    {
        $this->requirePost();
        $citizen = $this->requireCitizen();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('market_request_edit', ['id' => $id]);
        $request = $this->findRequest($id, $citizen->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!$request->isPending()) {
            Controller::renderError(403);
        }

        [$data, $errors] = $this->validateRequest($_POST);
        if ($errors !== []) {
            $this->citizenEdit($errors, $data + ['id' => $id]);
            return;
        }

        if (!$this->savePendingRequest($request, $data, $citizen->getId())) {
            $this->flash('error', 'La demande a été traitée ou l’emplacement choisi n’est plus disponible.');
            $this->redirect('market_request_show', ['id' => $id]);
        }

        $this->flash('success', 'Votre demande a été mise à jour.');
        $this->redirect('market_request_show', ['id' => $id]);
    }

    public function cancel(): void
    {
        $this->requirePost();
        $citizen = $this->requireCitizen();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('market_request_show', ['id' => $id]);

        $this->db->beginTransaction();
        try {
            $request = $this->lockRequest($id, $citizen->getId());
            if ($request === null || $request['statut'] !== 'en_attente') {
                $this->db->rollBack();
                $this->flash('error', 'Seule une demande en attente peut être annulée.');
                $this->redirect('market_requests');
            }

            $stmt = $this->db->prepare(
                "UPDATE market_requests SET statut = 'annulee'
                  WHERE id = :id AND user_id = :user_id AND statut = 'en_attente'"
            );
            $stmt->execute(['id' => $id, 'user_id' => $citizen->getId()]);
            $this->recordHistory($id, 'annulee', $citizen->getId());
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->flash('success', 'Votre demande a été annulée.');
        $this->redirect('market_request_show', ['id' => $id]);
    }

    public function adminIndex(): void
    {
        $this->requireRequestManager();
        $filters = $this->readFilters();
        $conditions = [];
        $params = [];

        if ($filters['statut'] !== '') {
            $conditions[] = 'r.statut = :statut';
            $params['statut'] = $filters['statut'];
        }
        if ($filters['market_id'] > 0) {
            $conditions[] = 'l.id_marche = :market_id';
            $params['market_id'] = $filters['market_id'];
        }
        if ($filters['date'] !== '') {
            $date = new DateTimeImmutable($filters['date']);
            $conditions[] = 'r.created_at >= :date_start AND r.created_at < :date_end';
            $params['date_start'] = $date->format('Y-m-d 00:00:00');
            $params['date_end'] = $date->modify('+1 day')->format('Y-m-d 00:00:00');
        }
        if ($filters['q'] !== '') {
            $term = '%' . $filters['q'] . '%';
            $conditions[] = '(CONCAT(c.prenom, " ", c.nom) LIKE :q_name
                OR CONCAT(c.nom, " ", c.prenom) LIKE :q_reverse
                OR l.numero LIKE :q_number)';
            $params['q_name'] = $term;
            $params['q_reverse'] = $term;
            $params['q_number'] = $term;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $stmt = $this->db->prepare($this->requestSelect() . $where . '
            ORDER BY r.created_at DESC, r.id DESC');
        $stmt->execute($params);
        $now = new DateTimeImmutable();
        $requests = array_map([MarketRequestModel::class, 'fromArray'], $stmt->fetchAll());
        $requests = RequestPriority::sortPending($requests, $now);
        $priorities = [];
        foreach ($requests as $request) {
            if ($request->isPending()) {
                $priorities[$request->getId()] = RequestPriority::details($request->getCreatedAt(), $now);
            }
        }

        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($this->db->query('SELECT statut, COUNT(*) AS total FROM market_requests GROUP BY statut')->fetchAll() as $row) {
            $counts[$row['statut']] = (int) $row['total'];
        }

        $this->render('admin/market_requests/index', [
            'title' => 'Demandes de réservation — Back Office ' . APP_NAME,
            'currentPage' => 'market_requests',
            'requests' => $requests,
            'priorities' => $priorities,
            'filters' => $filters,
            'counts' => $counts,
            'markets' => $this->db->query('SELECT id, nom FROM markets ORDER BY nom')->fetchAll(),
        ], 'layout_admin');
    }

    public function adminShow(array $errors = [], array $old = []): void
    {
        $this->requireRequestManager();
        $id = $this->intParam('id', $errors === [] ? $_GET : $_POST);
        $request = $this->findRequest($id);
        if ($request === null) {
            Controller::renderError(404);
        }

        $this->render('admin/market_requests/show', [
            'title' => 'Demande #' . $request->getId() . ' — Back Office ' . APP_NAME,
            'currentPage' => 'market_requests',
            'request' => $request,
            'history' => $this->requestHistory($request->getId()),
            'errors' => $errors,
            'old' => $old,
            'conflicts' => $this->findPeriodConflicts(
                $request->getLocationId(),
                $request->getStartDate(),
                $request->getEndDate(),
                $request->getId()
            ),
        ], 'layout_admin');
    }

    public function adminEdit(array $errors = [], array $old = []): void
    {
        $this->requireRequestManager();
        $id = $this->intParam('id', $old ?: $_GET);
        $request = $this->findRequest($id);
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!$request->isPending()) {
            Controller::renderError(403);
        }

        $this->render('admin/market_requests/form', [
            'title' => 'Corriger une demande — Back Office ' . APP_NAME,
            'currentPage' => 'market_requests',
            'request' => $request,
            'locations' => $this->requestableLocations($request->getLocationId()),
            'errors' => $errors,
            'old' => $old ?: [
                'location_id' => $request->getLocationId(),
                'start_date' => $request->getStartDate() ?? '',
                'end_date' => $request->getEndDate() ?? '',
                'message' => $request->getMessage(),
            ],
            'conflicts' => $this->formPeriodConflicts(
                $this->intParam('location_id', $old ?: ['location_id' => $request->getLocationId()]),
                ($old['start_date'] ?? $request->getStartDate()),
                ($old['end_date'] ?? $request->getEndDate()),
                $request->getId()
            ),
        ], 'layout_admin');
    }

    public function adminUpdate(): void
    {
        $this->requirePost();
        $this->requireRequestManager();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_market_request_edit', ['id' => $id]);
        $request = $this->findRequest($id);
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!$request->isPending()) {
            Controller::renderError(403);
        }

        [$data, $errors] = $this->validateRequest($_POST);
        if ($errors !== []) {
            $this->adminEdit($errors, $data + ['id' => $id]);
            return;
        }
        if (!$this->savePendingRequest($request, $data, null)) {
            $this->flash('error', 'La demande a été traitée ou l’emplacement choisi n’est plus disponible.');
            $this->redirect('admin_market_request_show', ['id' => $id]);
        }

        $this->flash('success', 'La demande a été mise à jour.');
        $this->redirect('admin_market_request_show', ['id' => $id]);
    }

    public function accept(): void
    {
        $this->requirePost();
        $agent = $this->requireRequestManager();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_market_request_show', ['id' => $id]);

        $initial = $this->findRequest($id);
        if ($initial === null) {
            Controller::renderError(404);
        }

        $this->db->beginTransaction();
        try {
            $location = $this->lockLocation($initial->getLocationId());
            $request = $this->lockRequest($id);
            if ($location === null || $request === null || $request['statut'] !== 'en_attente'
                || (int) $request['location_id'] !== $initial->getLocationId()) {
                $this->db->rollBack();
                $this->flash('error', 'Cette demande n’est plus en attente.');
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }
            if ($location['statut_marche'] !== 'actif') {
                $this->db->rollBack();
                $this->flash('error', 'Le marché de cet emplacement n’est plus actif.');
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }

            $conflicts = $this->findPeriodConflicts(
                $initial->getLocationId(),
                isset($request['start_date']) ? (string) $request['start_date'] : null,
                isset($request['end_date']) ? (string) $request['end_date'] : null,
                $id,
                true
            );
            $acceptedConflicts = array_filter(
                $conflicts,
                static function (array $conflict): bool {
                    return $conflict['statut'] === 'acceptee';
                }
            );
            if ($acceptedConflicts !== []) {
                $this->db->rollBack();
                $hasUndatedAcceptedConflict = false;
                foreach ($acceptedConflicts as $conflict) {
                    if ($conflict['start_date'] === null || $conflict['end_date'] === null) {
                        $hasUndatedAcceptedConflict = true;
                        break;
                    }
                }
                $this->flash(
                    'error',
                    $hasUndatedAcceptedConflict
                        ? 'Une ancienne demande acceptée sans période bloque cet emplacement.'
                        : 'La période demandée chevauche une réservation déjà acceptée. La demande reste en attente.'
                );
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }
            if ($location['disponibilite'] !== 'disponible') {
                $this->db->rollBack();
                $this->flash('error', 'Cet emplacement est indisponible.');
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }

            if ($request['start_date'] === null || $request['end_date'] === null) {
                $updateLocation = $this->db->prepare(
                    "UPDATE market_locations SET disponibilite = 'occupe'
                      WHERE id = :id AND disponibilite = 'disponible'"
                );
                $updateLocation->execute(['id' => $initial->getLocationId()]);
                if ($updateLocation->rowCount() !== 1) {
                    $this->db->rollBack();
                    $this->flash('error', 'Cet emplacement vient d’être attribué à une autre demande.');
                    $this->redirect('admin_market_request_show', ['id' => $id]);
                }
            }

            $updateRequest = $this->db->prepare(
                "UPDATE market_requests
                    SET statut = 'acceptee', motif_rejet = NULL,
                        processed_by = :agent, processed_at = CURRENT_TIMESTAMP
                  WHERE id = :id AND statut = 'en_attente'"
            );
            $updateRequest->execute(['agent' => $agent->getId(), 'id' => $id]);
            if ($updateRequest->rowCount() !== 1) {
                $this->db->rollBack();
                $this->flash('error', 'Cette demande a déjà été traitée.');
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }
            $this->recordHistory($id, 'acceptee', $agent->getId());
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->flash(
            'success',
            $request['start_date'] === null || $request['end_date'] === null
                ? 'La demande historique a été acceptée et l’emplacement reste bloqué sans échéance.'
                : 'La demande a été acceptée pour la période indiquée.'
        );
        $this->redirect('admin_market_request_show', ['id' => $id]);
    }

    public function reject(): void
    {
        $this->requirePost();
        $agent = $this->requireRequestManager();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_market_request_show', ['id' => $id]);
        $rawMotif = $_POST['motif_rejet'] ?? '';
        $motif = is_string($rawMotif) ? trim($rawMotif) : '';
        if (!is_string($rawMotif) || $motif === '' || mb_strlen($motif, 'UTF-8') > self::MAX_MESSAGE_LENGTH) {
            $this->adminShow([
                'motif_rejet' => !is_string($rawMotif)
                    ? 'Le motif de rejet est invalide.'
                    : ($motif === ''
                    ? 'Le motif de rejet est obligatoire.'
                    : 'Le motif ne peut dépasser 2 000 caractères.'),
            ], ['motif_rejet' => $motif]);
            return;
        }

        $this->db->beginTransaction();
        try {
            $request = $this->lockRequest($id);
            if ($request === null || $request['statut'] !== 'en_attente') {
                $this->db->rollBack();
                $this->flash('error', 'Seule une demande en attente peut être rejetée.');
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }

            $stmt = $this->db->prepare(
                "UPDATE market_requests
                    SET statut = 'rejetee', motif_rejet = :motif,
                        processed_by = :agent, processed_at = CURRENT_TIMESTAMP
                  WHERE id = :id AND statut = 'en_attente'"
            );
            $stmt->execute(['motif' => $motif, 'agent' => $agent->getId(), 'id' => $id]);
            if ($stmt->rowCount() !== 1) {
                $this->db->rollBack();
                $this->flash('error', 'Cette demande a déjà été traitée.');
                $this->redirect('admin_market_request_show', ['id' => $id]);
            }
            $this->recordHistory($id, 'rejetee', $agent->getId(), $motif);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->flash('success', 'La demande a été rejetée.');
        $this->redirect('admin_market_request_show', ['id' => $id]);
    }

    private function requireCitizen(): UserModel
    {
        AuthController::requireAuth();
        $user = AuthController::currentUser();
        if ($user === null || $user->getRoleNom() !== 'citoyen') {
            Controller::renderError(403);
        }
        return $user;
    }

    private function requireRequestManager(): UserModel
    {
        AuthController::requirePermission('backoffice.access', 'markets.requests.manage');
        $user = AuthController::currentUser();
        if ($user === null || !in_array($user->getRoleNom(), ['agent', 'admin'], true)) {
            Controller::renderError(403);
        }
        return $user;
    }

    private function validateRequest(array $post): array
    {
        $rawMessage = $post['message'] ?? '';
        $rawStartDate = $post['start_date'] ?? '';
        $rawEndDate = $post['end_date'] ?? '';
        $data = [
            'location_id' => $this->intParam('location_id', $post),
            'message' => is_string($rawMessage) ? trim($rawMessage) : '',
            'start_date' => is_string($rawStartDate) ? trim($rawStartDate) : '',
            'end_date' => is_string($rawEndDate) ? trim($rawEndDate) : '',
        ];
        $errors = [];
        if ($data['location_id'] < 1) {
            $errors['location_id'] = 'Sélectionnez un emplacement valide.';
        }
        if (!is_string($rawMessage)) {
            $errors['message'] = 'Le message est invalide.';
        } elseif ($data['message'] === '') {
            $errors['message'] = 'Le message est obligatoire.';
        } elseif (mb_strlen($data['message'], 'UTF-8') > self::MAX_MESSAGE_LENGTH) {
            $errors['message'] = 'Le message ne peut dépasser 2 000 caractères.';
        }
        if (!is_string($rawStartDate) || !$this->isValidDate($data['start_date'])) {
            $errors['start_date'] = 'Saisissez une date de début valide.';
        }
        if (!is_string($rawEndDate) || !$this->isValidDate($data['end_date'])) {
            $errors['end_date'] = 'Saisissez une date de fin valide.';
        }
        if (!isset($errors['start_date']) && !isset($errors['end_date'])
            && $data['start_date'] > $data['end_date']) {
            $errors['end_date'] = 'La date de fin doit être égale ou postérieure à la date de début.';
        }
        return [$data, $errors];
    }

    private function savePendingRequest(MarketRequestModel $initial, array $data, ?int $ownerId): bool
    {
        $this->db->beginTransaction();
        try {
            $location = $this->lockLocation($data['location_id']);
            $request = $this->lockRequest($initial->getId(), $ownerId);
            if ($location === null || $request === null
                || $request['statut'] !== 'en_attente'
                || (int) $request['location_id'] !== $initial->getLocationId()) {
                $this->db->rollBack();
                return false;
            }
            if ((int) $request['location_id'] !== $data['location_id']
                && ($location['statut_marche'] !== 'actif'
                    || $location['disponibilite'] !== 'disponible')) {
                $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare(
                "UPDATE market_requests
                    SET location_id = :location_id, start_date = :start_date,
                        end_date = :end_date, message = :message
                  WHERE id = :id AND statut = 'en_attente'"
                  . ($ownerId === null ? '' : ' AND user_id = :user_id')
            );
            $params = [
                'location_id' => $data['location_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'message' => $data['message'],
                'id' => $initial->getId(),
            ];
            if ($ownerId !== null) {
                $params['user_id'] = $ownerId;
            }
            $stmt->execute($params);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function findRequestableLocation(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT l.id, l.numero, l.superficie, l.prix, l.id_marche,
                    m.nom AS nom_marche
               FROM market_locations l
               JOIN markets m ON m.id = l.id_marche
              WHERE l.id = :id AND l.disponibilite = 'disponible'
                AND m.statut = 'actif'"
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    private function requestableLocations(int $currentLocationId = 0): array
    {
        $stmt = $this->db->prepare(
            "SELECT l.id, l.numero, l.id_marche, l.disponibilite, m.nom AS nom_marche
               FROM market_locations l
               JOIN markets m ON m.id = l.id_marche
              WHERE (l.disponibilite = 'disponible' AND m.statut = 'actif')
                 OR l.id = :current_id
           ORDER BY m.nom, l.numero"
        );
        $stmt->execute(['current_id' => $currentLocationId]);
        return $stmt->fetchAll();
    }

    private function lockLocation(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT l.id, l.id_marche, l.disponibilite, m.statut AS statut_marche
               FROM market_locations l
               JOIN markets m ON m.id = l.id_marche
              WHERE l.id = :id
              FOR UPDATE'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    private function lockRequest(int $id, ?int $ownerId = null): ?array
    {
        $sql = 'SELECT id, user_id, location_id, statut, start_date, end_date
                  FROM market_requests
                 WHERE id = :id';
        $params = ['id' => $id];
        if ($ownerId !== null) {
            $sql .= ' AND user_id = :user_id';
            $params['user_id'] = $ownerId;
        }
        $stmt = $this->db->prepare($sql . ' FOR UPDATE');
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    private function findRequest(int $id, ?int $ownerId = null): ?MarketRequestModel
    {
        if ($id < 1) {
            return null;
        }
        $sql = $this->requestSelect() . ' WHERE r.id = :id';
        $params = ['id' => $id];
        if ($ownerId !== null) {
            $sql .= ' AND r.user_id = :user_id';
            $params['user_id'] = $ownerId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ? MarketRequestModel::fromArray($row) : null;
    }

    private function requestSelect(): string
    {
        return 'SELECT r.*, l.id_marche AS market_id, l.numero AS location_number,
                       l.disponibilite AS location_availability, l.superficie AS location_area,
                       l.prix AS location_price, m.nom AS market_name,
                       c.prenom AS citizen_first_name, c.nom AS citizen_last_name,
                       c.email AS citizen_email,
                       p.prenom AS processor_first_name, p.nom AS processor_last_name
                  FROM market_requests r
                  JOIN users c ON c.id = r.user_id
                  JOIN market_locations l ON l.id = r.location_id
                  JOIN markets m ON m.id = l.id_marche
             LEFT JOIN users p ON p.id = r.processed_by';
    }

    private function requestHistory(int $requestId): array
    {
        $stmt = $this->db->prepare(
            'SELECT h.statut, h.motif, h.created_at,
                    u.prenom AS actor_first_name, u.nom AS actor_last_name
               FROM market_request_history h
          LEFT JOIN users u ON u.id = h.changed_by
              WHERE h.request_id = :id
           ORDER BY h.created_at DESC, h.id DESC'
        );
        $stmt->execute(['id' => $requestId]);
        return $stmt->fetchAll();
    }

    private function recordHistory(int $requestId, string $status, ?int $actorId, ?string $motif = null): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO market_request_history (request_id, statut, changed_by, motif)
             VALUES (:request_id, :statut, :changed_by, :motif)'
        );
        $stmt->execute([
            'request_id' => $requestId,
            'statut' => $status,
            'changed_by' => $actorId,
            'motif' => $motif,
        ]);
    }

    private function formPeriodConflicts(
        int $locationId,
        mixed $startDate,
        mixed $endDate,
        int $excludeRequestId = 0
    ): array {
        if (!is_string($startDate) || !is_string($endDate)
            || !$this->isValidDate($startDate) || !$this->isValidDate($endDate)
            || $startDate > $endDate) {
            return [];
        }
        return $this->findPeriodConflicts($locationId, $startDate, $endDate, $excludeRequestId);
    }

    private function isValidDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return false;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function findPeriodConflicts(
        int $locationId,
        ?string $startDate,
        ?string $endDate,
        int $excludeRequestId = 0,
        bool $lockRows = false
    ): array {
        if ($locationId < 1) {
            return [];
        }

        $sql = "SELECT id, statut, start_date, end_date
                  FROM market_requests
                 WHERE location_id = :location_id
                   AND statut IN ('en_attente', 'acceptee')";
        $params = ['location_id' => $locationId];
        if ($excludeRequestId > 0) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeRequestId;
        }
        $sql .= ' ORDER BY id';
        if ($lockRows) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $conflicts = [];
        foreach ($stmt->fetchAll() as $request) {
            if ($request['statut'] === 'en_attente'
                && ($request['start_date'] === null || $request['end_date'] === null)) {
                continue;
            }
            if (ReservationPeriod::overlaps(
                $startDate,
                $endDate,
                $request['start_date'] === null ? null : (string) $request['start_date'],
                $request['end_date'] === null ? null : (string) $request['end_date']
            )) {
                $conflicts[] = $request;
            }
        }
        return $conflicts;
    }

    private function readFilters(): array
    {
        $rawStatus = $_GET['statut'] ?? '';
        $rawDate = $_GET['date'] ?? '';
        $rawQuery = $_GET['q'] ?? '';
        $status = is_string($rawStatus) ? $rawStatus : '';
        $date = is_string($rawDate) ? trim($rawDate) : '';
        if (!in_array($status, self::STATUSES, true)) {
            $status = '';
        }
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($date !== '' && (!$parsedDate || $parsedDate->format('Y-m-d') !== $date)) {
            $date = '';
        }
        return [
            'statut' => $status,
            'market_id' => $this->intParam('market_id', $_GET),
            'date' => $date,
            'q' => is_string($rawQuery) ? mb_substr(trim($rawQuery), 0, 100, 'UTF-8') : '',
        ];
    }
}
