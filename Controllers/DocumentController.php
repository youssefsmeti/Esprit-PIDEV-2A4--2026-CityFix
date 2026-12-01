<?php

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/DocumentTypeModel.php';
require_once __DIR__ . '/../Models/DocumentRequestModel.php';

class DocumentController extends Controller
{
    /** Permissions du module (table permissions, migration_documents_permissions.sql). */
    private const PERM_TYPES   = 'documents.types.manage';      // gérer les types de documents
    private const PERM_PROCESS = 'documents.requests.process';  // consulter et traiter les demandes

    private const REQUEST_STATUSES = [
        'en_attente',
        'en_cours',
        'complement_requis',
        'acceptee',
        'rejetee',
        'annulee',
        'terminee',
    ];

    /**
     * Règles de transition des statuts (D6) : SEULE source de vérité, utilisée par
     * processRequest() pour contrôler et par la vue pour afficher les boutons.
     * statut actuel => [statut cible => libellé du bouton]
     * Les statuts rejetee, annulee et terminee sont définitifs (aucune transition).
     */
    private const TRANSITIONS = [
        'en_attente' => [
            'en_cours'          => 'Prendre en charge',
            'acceptee'          => 'Accepter',
            'rejetee'           => 'Rejeter',
            'complement_requis' => 'Demander un complément',
        ],
        'en_cours' => [
            'acceptee'          => 'Accepter',
            'rejetee'           => 'Rejeter',
            'complement_requis' => 'Demander un complément',
        ],
        'complement_requis' => [
            'en_cours'          => 'Reprendre le traitement',
            'acceptee'          => 'Accepter',
            'rejetee'           => 'Rejeter',
            'complement_requis' => 'Redemander un complément',
        ],
        'acceptee' => [
            'terminee'          => 'Marquer comme terminée',
        ],
    ];

    /** Transitions qui exigent un motif écrit (refus, complément). */
    private const REASON_REQUIRED = ['rejetee', 'complement_requis'];

    /** Actions du citoyen sur SA demande selon le statut. */
    private const OWNER_EDITABLE    = ['en_attente'];
    private const OWNER_CANCELLABLE = ['en_attente', 'complement_requis'];

    /** Filtre « attribution » de la liste du Back Office. */
    private const ASSIGNMENT_FILTERS = ['me', 'none'];

    private const PAGE_SIZE = 20;

    // =================================================================
    // PARTIE PUBLIQUE : catalogue et fiche d'un type
    // =================================================================

    public function catalog(): void
    {
        $this->requireModuleInstalled('layout');
        $stmt = $this->db->query(
            'SELECT * FROM document_types WHERE is_active = 1 ORDER BY name, id'
        );
        $types = array_map([DocumentTypeModel::class, 'fromArray'], $stmt->fetchAll());

        $this->render('documents/catalog', [
            'title' => 'Documents administratifs — ' . APP_NAME,
            'currentPage' => 'documents',
            'types' => $types,
        ]);
    }

    public function showType(): void
    {
        $this->requireModuleInstalled('layout');
        $type = $this->findType($this->intParam('id', $_GET), true);
        if ($type === null) {
            Controller::renderError(404);
        }

        $this->render('documents/type', [
            'title' => $type->getName() . ' — ' . APP_NAME,
            'currentPage' => 'documents',
            'type' => $type,
        ]);
    }

    // =================================================================
    // ESPACE CITOYEN : uniquement SES demandes (user_id = utilisateur connecté)
    // =================================================================

    public function myRequests(): void
    {
        $user = $this->requireCitizen();
        $status = $this->statusFilter();
        [$requests, $total, $pages, $offset, $page] = $this->loadRequests($user->getId(), $status, '', null, $this->pageParam());

        $this->render('documents/requests/index', [
            'title' => 'Mes demandes — ' . APP_NAME,
            'currentPage' => 'my_requests',
            'requests' => $requests,
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
            'assigned' => '',
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'offset' => $offset,
            'staffView' => false,
        ]);
    }

    public function createRequest(array $errors = [], array $old = []): void
    {
        $this->requireCitizen();
        if ($old === []) {
            $old = ['document_type_id' => $this->intParam('type_id', $_GET)];
        }
        $this->render('documents/requests/form', [
            'title' => 'Nouvelle demande — ' . APP_NAME,
            'currentPage' => 'my_requests',
            'types' => $this->findActiveTypes(),
            'errors' => $errors,
            'old' => $old,
            'editing' => false,
        ]);
    }

    public function storeRequest(): void
    {
        $this->requirePost();
        $user = $this->requireCitizen();
        $this->checkCsrfOrRedirect('request_create');

        $typeId = $this->intParam('document_type_id', $_POST);
        if ($typeId < 1 || $this->findType($typeId, true) === null) {
            $this->createRequest(['document_type_id' => 'Veuillez choisir un type de document actif.'], ['document_type_id' => $typeId]);
            return;
        }

        // Le demandeur est toujours l'utilisateur connecté (jamais lu dans le formulaire)
        $stmt = $this->db->prepare(
            "INSERT INTO document_requests (user_id, document_type_id, status)
             VALUES (:user_id, :type_id, 'en_attente')"
        );
        $stmt->execute(['user_id' => $user->getId(), 'type_id' => $typeId]);

        $id = (int) $this->db->lastInsertId();
        $this->flash('success', 'Votre demande a été créée.');
        $this->redirect('request_show', ['id' => $id]);
    }

    public function showRequest(): void
    {
        $user = $this->requireCitizen();
        $request = $this->findRequest($this->intParam('id', $_GET), $user->getId());
        if ($request === null) {
            Controller::renderError(404);   // demande inexistante OU appartenant à un autre citoyen
        }

        $this->render('documents/requests/show', $this->showData($request, false, null) + [
            'title' => 'Demande #' . $request->getId() . ' — ' . APP_NAME,
            'currentPage' => 'my_requests',
        ]);
    }

    public function editRequest(array $errors = [], array $old = []): void
    {
        $user = $this->requireCitizen();
        $id = $this->intParam('id', $old !== [] ? $old : $_GET);
        $request = $this->findRequest($id, $user->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!in_array($request->getStatus(), self::OWNER_EDITABLE, true)) {
            $this->flash('error', 'Cette demande ne peut plus être modifiée.');
            $this->redirect('request_show', ['id' => $id]);
        }

        $this->render('documents/requests/form', [
            'title' => 'Modifier la demande #' . $id . ' — ' . APP_NAME,
            'currentPage' => 'my_requests',
            'types' => $this->findActiveTypes(),
            'errors' => $errors,
            'old' => $old !== [] ? $old : ['id' => $id, 'document_type_id' => $request->getDocumentTypeId()],
            'editing' => true,
        ]);
    }

    public function updateRequest(): void
    {
        $this->requirePost();
        $user = $this->requireCitizen();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('request_edit', ['id' => $id]);

        $request = $this->findRequest($id, $user->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!in_array($request->getStatus(), self::OWNER_EDITABLE, true)) {
            $this->flash('error', 'Cette demande ne peut plus être modifiée.');
            $this->redirect('request_show', ['id' => $id]);
        }

        $typeId = $this->intParam('document_type_id', $_POST);
        if ($typeId < 1 || $this->findType($typeId, true) === null) {
            $this->editRequest(['document_type_id' => 'Veuillez choisir un type de document actif.'], [
                'id' => $id,
                'document_type_id' => $typeId,
            ]);
            return;
        }

        if ($typeId !== $request->getDocumentTypeId()) {
            // Condition sur le statut dans la requête : protège contre un traitement simultané par un agent
            $stmt = $this->db->prepare(
                "UPDATE document_requests
                    SET document_type_id = :type_id
                  WHERE id = :id AND user_id = :user_id AND status = 'en_attente'"
            );
            $stmt->execute(['type_id' => $typeId, 'id' => $id, 'user_id' => $user->getId()]);
            if ($stmt->rowCount() !== 1) {
                $this->flash('error', 'La demande a changé et ne peut plus être modifiée.');
                $this->redirect('request_show', ['id' => $id]);
            }
        }

        $this->flash('success', 'Votre demande a été mise à jour.');
        $this->redirect('request_show', ['id' => $id]);
    }

    public function cancelRequest(): void
    {
        $this->requirePost();
        $user = $this->requireCitizen();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('my_requests');

        $stmt = $this->db->prepare(
            "UPDATE document_requests
                SET status = 'annulee'
              WHERE id = :id AND user_id = :user_id
                AND status IN ('en_attente', 'complement_requis')"
        );
        $stmt->execute(['id' => $id, 'user_id' => $user->getId()]);
        if ($stmt->rowCount() !== 1) {
            $this->flash('error', 'Demande introuvable ou son statut ne permet pas l’annulation.');
        } else {
            $this->flash('success', 'La demande a été annulée.');
        }
        $this->redirect('my_requests');
    }

    // =================================================================
    // BACK OFFICE : types de documents (permission documents.types.manage)
    // =================================================================

    public function adminTypes(): void
    {
        $this->requireStaff(self::PERM_TYPES);
        $stmt = $this->db->query(
            'SELECT dt.*, COUNT(dr.id) AS request_count
               FROM document_types dt
          LEFT JOIN document_requests dr ON dr.document_type_id = dt.id
           GROUP BY dt.id
           ORDER BY dt.name, dt.id'
        );
        $types = array_map([DocumentTypeModel::class, 'fromArray'], $stmt->fetchAll());

        $this->render('admin/documents/types/index', [
            'title' => 'Types de documents — Back Office ' . APP_NAME,
            'currentPage' => 'documents',
            'types' => $types,
        ], 'layout_admin');
    }

    public function createType(array $errors = [], array $old = []): void
    {
        $this->requireStaff(self::PERM_TYPES);
        $this->renderTypeForm('Nouveau type de document', 'admin_document_type_store', $errors, $old);
    }

    public function storeType(): void
    {
        $this->requirePost();
        $this->requireStaff(self::PERM_TYPES);
        $this->checkCsrfOrRedirect('admin_document_type_create');
        $data = $this->readTypeInput($_POST);
        $errors = $this->validateType($data);
        if ($errors !== []) {
            $this->createType($errors, $data);
            return;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO document_types (name, description, required_documents, processing_delay, is_active)
             VALUES (:name, :description, :required_documents, :processing_delay, 1)'
        );
        $stmt->execute([
            'name' => $data['name'],
            'description' => $data['description'] !== '' ? $data['description'] : null,
            'required_documents' => $data['required_documents'],
            'processing_delay' => (int) $data['processing_delay'],
        ]);

        $this->flash('success', 'Type de document créé.');
        $this->redirect('admin_document_types');
    }

    public function editType(array $errors = [], array $old = []): void
    {
        $this->requireStaff(self::PERM_TYPES);
        $id = $this->intParam('id', $old !== [] ? $old : $_GET);
        $type = $this->findType($id);
        if ($type === null) {
            Controller::renderError(404);
        }

        $data = $old !== [] ? $old : [
            'id' => $type->getId(),
            'name' => $type->getName(),
            'description' => $type->getDescription(),
            'required_documents' => $type->getRequiredDocuments(),
            'processing_delay' => (string) $type->getProcessingDelay(),
        ];
        $this->renderTypeForm('Modifier « ' . $type->getName() . ' »', 'admin_document_type_update', $errors, $data);
    }

    public function updateType(): void
    {
        $this->requirePost();
        $this->requireStaff(self::PERM_TYPES);
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_document_type_edit', ['id' => $id]);
        $type = $this->findType($id);
        if ($type === null) {
            Controller::renderError(404);
        }

        $data = $this->readTypeInput($_POST);
        $data['id'] = $id;
        $errors = $this->validateType($data, $id);
        if ($errors !== []) {
            $this->editType($errors, $data);
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE document_types
                SET name = :name, description = :description,
                    required_documents = :required_documents, processing_delay = :processing_delay
              WHERE id = :id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'description' => $data['description'] !== '' ? $data['description'] : null,
            'required_documents' => $data['required_documents'],
            'processing_delay' => (int) $data['processing_delay'],
            'id' => $id,
        ]);

        $this->flash('success', 'Type de document mis à jour.');
        $this->redirect('admin_document_types');
    }

    public function toggleType(): void
    {
        $this->requirePost();
        $this->requireStaff(self::PERM_TYPES);
        $this->checkCsrfOrRedirect('admin_document_types');
        $id = $this->intParam('id', $_POST);
        $type = $this->findType($id);
        if ($type === null) {
            Controller::renderError(404);
        }

        // Désactiver un type le retire du catalogue ; les demandes existantes restent intactes
        $stmt = $this->db->prepare('UPDATE document_types SET is_active = :active WHERE id = :id');
        $stmt->execute(['active' => $type->isActive() ? 0 : 1, 'id' => $id]);
        $this->flash('success', $type->isActive() ? 'Type désactivé.' : 'Type activé.');
        $this->redirect('admin_document_types');
    }

    public function deleteType(): void
    {
        $this->requirePost();
        $this->requireStaff(self::PERM_TYPES);
        $this->checkCsrfOrRedirect('admin_document_types');
        $id = $this->intParam('id', $_POST);

        try {
            $this->db->beginTransaction();
            $lock = $this->db->prepare('SELECT id FROM document_types WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if (!$lock->fetch()) {
                $this->db->rollBack();
                Controller::renderError(404);
            }

            // Règle métier : un type déjà utilisé par des demandes ne peut pas être supprimé
            $count = $this->db->prepare('SELECT COUNT(*) FROM document_requests WHERE document_type_id = :id');
            $count->execute(['id' => $id]);
            if ((int) $count->fetchColumn() > 0) {
                $this->db->rollBack();
                $this->flash('error', 'Ce type ne peut pas être supprimé : des demandes y sont déjà liées. Vous pouvez le désactiver.');
                $this->redirect('admin_document_types');
            }

            $delete = $this->db->prepare('DELETE FROM document_types WHERE id = :id');
            $delete->execute(['id' => $id]);
            $this->db->commit();
            $this->flash('success', 'Type de document supprimé.');
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('CITYFIX — suppression du type de document : ' . $e->getMessage());
            $this->flash('error', 'Le type n’a pas pu être supprimé. Vérifiez qu’aucune demande ne le référence.');
        }
        $this->redirect('admin_document_types');
    }

    // =================================================================
    // BACK OFFICE : demandes (permission documents.requests.process)
    // =================================================================

    public function adminRequests(): void
    {
        $staff = $this->requireStaff(self::PERM_PROCESS);
        $status = $this->statusFilter();
        $assignedValue = $_GET['assigned'] ?? '';
        $assigned = is_string($assignedValue) && in_array($assignedValue, self::ASSIGNMENT_FILTERS, true) ? $assignedValue : '';
        [$requests, $total, $pages, $offset, $page] = $this->loadRequests(null, $status, $assigned, $staff->getId(), $this->pageParam());

        $this->render('admin/documents/requests/index', [
            'title' => 'Demandes de documents — Back Office ' . APP_NAME,
            'currentPage' => 'document_requests',
            'requests' => $requests,
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
            'assigned' => $assigned,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'offset' => $offset,
        ], 'layout_admin');
    }

    public function adminRequestShow(): void
    {
        $staff = $this->requireStaff(self::PERM_PROCESS);
        $request = $this->findRequest($this->intParam('id', $_GET));
        if ($request === null) {
            Controller::renderError(404);
        }

        $this->render('documents/requests/show', $this->showData($request, true, $staff) + [
            'title' => 'Demande #' . $request->getId() . ' — Back Office ' . APP_NAME,
            'currentPage' => 'document_requests',
        ], 'layout_admin');
    }

    public function processRequest(): void
    {
        $this->requirePost();
        $staff = $this->requireStaff(self::PERM_PROCESS);
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_document_request_show', ['id' => $id]);

        $request = $this->findRequest($id);
        if ($request === null) {
            Controller::renderError(404);
        }
        // D2 + attribution : un agent ne traite ni sa propre demande, ni celle attribuée à un autre agent
        if ($this->processingBlockReason($request, $staff) !== null) {
            Controller::renderError(403);
        }

        $targetValue = $_POST['status'] ?? '';
        $target = is_string($targetValue) ? $targetValue : '';
        if (!array_key_exists($target, self::TRANSITIONS[$request->getStatus()] ?? [])) {
            $this->flash('error', 'Cette transition de statut n’est pas autorisée.');
            $this->redirect('admin_document_request_show', ['id' => $id]);
        }

        $noteValue = $_POST['rejection_reason'] ?? '';
        $note = is_string($noteValue) ? trim($noteValue) : '';
        $needsReason = in_array($target, self::REASON_REQUIRED, true);
        if ($needsReason && $note === '') {
            $this->flash('error', $target === 'rejetee'
                ? 'Un motif est obligatoire pour rejeter une demande.'
                : 'Précisez les pièces complémentaires attendues.');
            $this->redirect('admin_document_request_show', ['id' => $id]);
        }
        if (mb_strlen($note, 'UTF-8') > 10000) {
            $this->flash('error', 'Le motif ne peut pas dépasser 10 000 caractères.');
            $this->redirect('admin_document_request_show', ['id' => $id]);
        }

        // Attribution automatique : le premier membre du personnel qui traite devient responsable.
        // La condition « status = statut lu » refuse la mise à jour si quelqu'un a agi entre-temps.
        $stmt = $this->db->prepare(
            'UPDATE document_requests
                SET status = :status,
                    rejection_reason = :reason,
                    agent_id = COALESCE(agent_id, :agent_id)
              WHERE id = :id AND status = :current_status'
        );
        $stmt->execute([
            'status' => $target,
            'reason' => $needsReason ? $note : null,
            'agent_id' => $staff->getId(),
            'id' => $id,
            'current_status' => $request->getStatus(),
        ]);
        if ($stmt->rowCount() !== 1) {
            $this->flash('error', 'La demande a été modifiée entre-temps. Rechargez la page.');
        } else {
            $this->flash('success', 'Le statut de la demande a été mis à jour.');
        }
        $this->redirect('admin_document_request_show', ['id' => $id]);
    }

    // =================================================================
    // OUTILS
    // =================================================================

    /** Données communes de la vue détail (citoyen ou Back Office). */
    private function showData(DocumentRequestModel $request, bool $staffView, ?UserModel $staff): array
    {
        $blockReason = $staffView ? $this->processingBlockReason($request, $staff) : null;
        return [
            'request' => $request,
            'staffView' => $staffView,
            'canEdit' => !$staffView && in_array($request->getStatus(), self::OWNER_EDITABLE, true),
            'canCancel' => !$staffView && in_array($request->getStatus(), self::OWNER_CANCELLABLE, true),
            'transitions' => $staffView && $blockReason === null ? (self::TRANSITIONS[$request->getStatus()] ?? []) : [],
            'reasonRequired' => self::REASON_REQUIRED,
            'processingBlockReason' => $blockReason,
        ];
    }

    /** null si le membre du personnel peut traiter la demande, sinon l'explication du refus. */
    private function processingBlockReason(DocumentRequestModel $request, UserModel $staff): ?string
    {
        if ($request->getUserId() === $staff->getId()) {
            return 'Vous êtes l’auteur de cette demande : un autre membre du personnel doit la traiter.';
        }
        if ($request->getAgentId() !== null
            && $request->getAgentId() !== $staff->getId()
            && $staff->getRoleNom() !== 'admin') {
            return 'Cette demande est attribuée à un autre agent. Seuls cet agent et un administrateur peuvent la traiter.';
        }
        return null;
    }

    private function renderTypeForm(string $title, string $action, array $errors, array $old): void
    {
        $this->render('admin/documents/types/form', [
            'title' => $title . ' — Back Office ' . APP_NAME,
            'currentPage' => 'documents',
            'formTitle' => $title,
            'formAction' => $action,
            'errors' => $errors,
            'old' => $old,
            'editing' => $action === 'admin_document_type_update',
        ], 'layout_admin');
    }

    private function readTypeInput(array $input): array
    {
        return [
            'name' => $this->stringInput($input, 'name'),
            'description' => $this->stringInput($input, 'description'),
            'required_documents' => $this->stringInput($input, 'required_documents'),
            'processing_delay' => $this->stringInput($input, 'processing_delay'),
        ];
    }

    private function stringInput(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }

    private function validateType(array $data, ?int $ignoreId = null): array
    {
        $errors = [];
        $nameLength = mb_strlen($data['name'], 'UTF-8');
        if ($nameLength < 2 || $nameLength > 150) {
            $errors['name'] = 'Le nom doit contenir entre 2 et 150 caractères.';
        } else {
            $stmt = $this->db->prepare(
                'SELECT id FROM document_types WHERE name = :name AND id <> :id LIMIT 1'
            );
            $stmt->execute(['name' => $data['name'], 'id' => $ignoreId ?? 0]);
            if ($stmt->fetch()) {
                $errors['name'] = 'Un type de document porte déjà ce nom.';
            }
        }
        if (mb_strlen($data['description'], 'UTF-8') > 10000) {
            $errors['description'] = 'La description ne peut pas dépasser 10 000 caractères.';
        }
        if ($data['required_documents'] === '') {
            $errors['required_documents'] = 'Indiquez les pièces justificatives requises.';
        } elseif (mb_strlen($data['required_documents'], 'UTF-8') > 10000) {
            $errors['required_documents'] = 'La liste ne peut pas dépasser 10 000 caractères.';
        }

        if (filter_var($data['processing_delay'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3650]]) === false) {
            $errors['processing_delay'] = 'Le délai doit être un nombre entier entre 0 et 3650 jours.';
        }
        return $errors;
    }

    private function findType(int $id, bool $activeOnly = false): ?DocumentTypeModel
    {
        if ($id < 1) {
            return null;
        }
        $sql = 'SELECT * FROM document_types WHERE id = :id';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? DocumentTypeModel::fromArray($row) : null;
    }

    /** @return DocumentTypeModel[] */
    private function findActiveTypes(): array
    {
        $stmt = $this->db->query('SELECT * FROM document_types WHERE is_active = 1 ORDER BY name, id');
        return array_map([DocumentTypeModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Jointures demandes -> types, demandeur et agent responsable. */
    private const REQUEST_SELECT =
        'SELECT dr.*, dt.name AS document_type_name, dt.required_documents,
                u.nom AS user_nom, u.prenom AS user_prenom, u.email AS user_email,
                agent.nom AS agent_nom, agent.prenom AS agent_prenom
           FROM document_requests dr
           JOIN document_types dt ON dt.id = dr.document_type_id
           JOIN users u ON u.id = dr.user_id
      LEFT JOIN users agent ON agent.id = dr.agent_id';

    private function findRequest(int $id, ?int $ownerId = null): ?DocumentRequestModel
    {
        if ($id < 1) {
            return null;
        }
        $sql = self::REQUEST_SELECT . ' WHERE dr.id = :id';
        $params = ['id' => $id];
        if ($ownerId !== null) {
            $sql .= ' AND dr.user_id = :owner_id';
            $params['owner_id'] = $ownerId;
        }
        $stmt = $this->db->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ? DocumentRequestModel::fromArray($row) : null;
    }

    /**
     * Liste paginée des demandes.
     * @param ?int   $ownerId  limite aux demandes de ce citoyen (espace citoyen)
     * @param string $assigned '' (toutes), 'me' (attribuées à $staffId) ou 'none' (non attribuées)
     * @return array{0: DocumentRequestModel[], 1: int, 2: int, 3: int, 4: int}
     */
    private function loadRequests(?int $ownerId, string $status, string $assigned, ?int $staffId, int $page): array
    {
        $where = [];
        $params = [];
        if ($ownerId !== null) {
            $where[] = 'dr.user_id = :owner_id';
            $params['owner_id'] = $ownerId;
        }
        if ($status !== '') {
            $where[] = 'dr.status = :status';
            $params['status'] = $status;
        }
        if ($assigned === 'me' && $staffId !== null) {
            $where[] = 'dr.agent_id = :staff_id';
            $params['staff_id'] = $staffId;
        } elseif ($assigned === 'none') {
            $where[] = 'dr.agent_id IS NULL';
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $count = $this->db->prepare('SELECT COUNT(*) FROM document_requests dr' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);   // page corrigée, renvoyée à la vue
        $offset = ($page - 1) * self::PAGE_SIZE;

        $stmt = $this->db->prepare(
            self::REQUEST_SELECT . $whereSql .
            ' ORDER BY dr.created_at DESC, dr.id DESC
               LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . $offset
        );
        $stmt->execute($params);
        $requests = array_map([DocumentRequestModel::class, 'fromArray'], $stmt->fetchAll());
        return [$requests, $total, $pages, $offset, $page];
    }

    private function statusFilter(): string
    {
        $status = $_GET['status'] ?? '';
        return is_string($status) && in_array($status, self::REQUEST_STATUSES, true) ? $status : '';
    }

    private function pageParam(): int
    {
        return max(1, $this->intParam('page', $_GET));
    }

    /** Libellés des statuts pour le filtre (définis une seule fois dans le modèle). */
    private function statusLabels(): array
    {
        return DocumentRequestModel::statusLabels();
    }

    /** Espace citoyen : rôle citoyen exigé (comme requireRole() du workshop). */
    private function requireCitizen(): UserModel
    {
        AuthController::requireRole('citoyen');
        $this->requireModuleInstalled('layout');
        return AuthController::currentUser();
    }

    /** Back Office : accès au Back Office + permission précise du module (D1). */
    private function requireStaff(string $permission): UserModel
    {
        AuthController::requirePermission('backoffice.access');
        $this->requireModuleInstalled('layout_admin');
        AuthController::requirePermission($permission);
        return AuthController::currentUser();
    }

    /**
     * D3 : si les migrations du module n'ont pas été appliquées, affiche un message explicite
     * (code 503) au lieu d'une erreur 500. Vérifie les deux tables et les deux permissions.
     */
    private function requireModuleInstalled(string $layout): void
    {
        $missing = null;
        try {
            $this->db->query('SELECT 1 FROM document_types LIMIT 1');
            $this->db->query('SELECT 1 FROM document_requests LIMIT 1');
        } catch (PDOException $e) {
            $missing = 'database/module_documents.sql';
        }
        if ($missing === null && $layout === 'layout_admin') {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM permissions WHERE cle IN (:types, :process)');
            $stmt->execute(['types' => self::PERM_TYPES, 'process' => self::PERM_PROCESS]);
            if ((int) $stmt->fetchColumn() < 2) {
                $missing = 'database/migration_documents_permissions.sql';
            }
        }
        if ($missing === null) {
            return;
        }

        error_log('CITYFIX — module Documents non installé : appliquer ' . $missing);
        http_response_code(503);
        $this->render('documents/unavailable', [
            'title' => 'Documents indisponibles — ' . APP_NAME,
            'currentPage' => $layout === 'layout_admin' ? 'document_requests' : 'documents',
            'missingMigration' => $missing,
            'staffView' => $layout === 'layout_admin',
        ], $layout);
        exit;
    }
}
