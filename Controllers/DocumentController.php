<?php

declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/DocumentTypeModel.php';
require_once __DIR__ . '/../Models/DocumentRequestModel.php';
require_once __DIR__ . '/../Models/DocumentAttestationModel.php';
require_once __DIR__ . '/../Models/DocumentAttachmentModel.php';
require_once __DIR__ . '/../Services/PdfGenerator.php';
require_once __DIR__ . '/../Services/AttachmentAnalyzer.php';

class DocumentController extends Controller
{
    private const PERM_TYPES   = 'documents.types.manage';      // gérer les types de documents
    private const PERM_PROCESS = 'documents.requests.process';  // file et traitement réservés aux agents

    private const REQUEST_STATUSES = [
        'en_attente',
        'en_cours',
        'complement_requis',
        'acceptee',
        'rejetee',
        'annulee',
        'terminee',
    ];

    /** Niveaux de priorité des demandes (l'ordre définit aussi le tri urgent-en-premier). */
    private const REQUEST_PRIORITIES = [
        'urgente',
        'normale',
        'faible',
    ];

    /** Statuts définitifs : la priorité et le statut ne peuvent plus changer. */
    private const CLOSED_STATUSES = ['rejetee', 'annulee', 'terminee'];

    /**
     * Règles de transition des statuts (D6) : SEULE source de vérité, utilisée par
     * processAssignedRequest() pour contrôler et par la vue pour afficher les boutons.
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
    private const OWNER_UPLOADABLE  = ['en_attente', 'complement_requis'];

    private const PAGE_SIZE = 20;
    private const MAX_REQUEST_ATTACHMENT_SIZE = 20 * 1024 * 1024;

    /** Dossiers hors racine publique pour stocker attestations et pièces justificatives. */
    private const ATTESTATION_DIR = __DIR__ . '/../storage/attestations';
    private const ATTACHMENT_DIR  = __DIR__ . '/../storage/attachments';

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
        $priority = $this->priorityFilter();
        [$requests, $total, $pages, $offset, $page] = $this->loadRequests($user->getId(), $status, '', null, $this->pageParam(), false, $priority);

        $this->render('documents/requests/index', [
            'title' => 'Mes demandes — ' . APP_NAME,
            'currentPage' => 'my_requests',
            'requests' => $requests,
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
            'priority' => $priority,
            'priorityLabels' => $this->priorityLabels(),
            'assigned' => '',
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'offset' => $offset,
            'staffView' => false,
            'requestListAction' => 'my_requests',
            'requestDetailAction' => 'request_show',
        ]);
    }

    public function agentRequests(): void
    {
        $agent = $this->requireAgent();
        $status = $this->statusFilter();
        $priority = $this->priorityFilter();
        $page = $this->pageParam();
        $available = $this->loadRequests(
            null,
            $status,
            'none',
            null,
            $page,
            true,
            $priority
        );
        $assignedToAgent = $this->loadRequests(null, $status, 'me', $agent->getId(), $page, false, $priority);

        $this->render('documents/requests/index', [
            'title' => 'Espace agent — ' . APP_NAME,
            'currentPage' => 'agent_requests',
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
            'priority' => $priority,
            'priorityLabels' => $this->priorityLabels(),
            'staffView' => true,
            'agentView' => true,
            'requestListAction' => 'agent_requests',
            'showAssignmentFilter' => false,
            'currentAgentId' => $agent->getId(),
            'agentLists' => [
                [
                    'title' => 'Nouvelles demandes disponibles',
                    'description' => 'Prenez en charge une demande encore disponible dans la file commune.',
                    'isQueue' => true,
                    'requests' => $available[0],
                    'total' => $available[1],
                    'pages' => $available[2],
                    'offset' => $available[3],
                    'page' => $available[4],
                ],
                [
                    'title' => 'Mes demandes',
                    'description' => 'Demandes dont vous êtes responsable.',
                    'isQueue' => false,
                    'requests' => $assignedToAgent[0],
                    'total' => $assignedToAgent[1],
                    'pages' => $assignedToAgent[2],
                    'offset' => $assignedToAgent[3],
                    'page' => $assignedToAgent[4],
                ],
            ],
        ]);
    }

    public function claimRequest(): void
    {
        $agent = $this->requireAgent();
        $this->requirePost();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('agent_requests');

        // La condition agent_id IS NULL garantit qu'un seul agent peut gagner la prise en charge.
        $stmt = $this->db->prepare(
            "UPDATE document_requests
                SET agent_id = :assigned_agent_id,
                    status = CASE WHEN status = 'en_attente' THEN 'en_cours' ELSE status END
              WHERE id = :id
                AND agent_id IS NULL
                AND user_id <> :claimant_id
                AND status IN ('en_attente', 'en_cours', 'complement_requis', 'acceptee')"
        );
        $stmt->execute([
            'assigned_agent_id' => $agent->getId(),
            'id' => $id,
            'claimant_id' => $agent->getId(),
        ]);

        if ($stmt->rowCount() === 1) {
            $this->flash('success', 'La demande a été prise en charge et ajoutée à vos demandes.');
        } else {
            $this->flash('error', 'Cette demande n’est plus disponible : un autre agent l’a peut-être déjà prise en charge, ou elle vous appartient.');
        }
        $this->redirect('agent_requests');
    }

    public function agentRequestShow(): void
    {
        $agent = $this->requireAgent();
        $request = $this->findRequest($this->intParam('id', $_GET), null, $agent->getId());
        if ($request === null) {
            Controller::renderError(404);
        }

        $this->render('documents/requests/show', $this->showData($request, true, $agent) + [
            'title' => 'Demande #' . $request->getId() . ' — ' . APP_NAME,
            'currentPage' => 'agent_requests',
            'requestListAction' => 'agent_requests',
            'requestProcessAction' => 'agent_request_process',
        ]);
    }

    public function createRequest(array $errors = [], array $old = []): void
    {
        $this->requireCitizen();
        $types = $this->findActiveTypes();
        if ($old === []) {
            $old = ['document_type_id' => $this->intParam('type_id', $_GET)];
        }
        $requiredMap = [];
        foreach ($types as $type) {
            $requiredMap[$type->getId()] = AttachmentAnalyzer::parseRequirements($type->getRequiredDocuments());
        }
        $this->render('documents/requests/form', [
            'title' => 'Nouvelle demande — ' . APP_NAME,
            'currentPage' => 'my_requests',
            'types' => $types,
            'requiredMap' => $requiredMap,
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

        // Le demandeur est toujours l'utilisateur connecté ; la priorité initiale est toujours « normale ».
        $stmt = $this->db->prepare(
            "INSERT INTO document_requests (user_id, document_type_id, status, priority, agent_id)
             VALUES (:user_id, :type_id, 'en_attente', 'normale', NULL)"
        );
        $stmt->execute(['user_id' => $user->getId(), 'type_id' => $typeId]);

        $id = (int) $this->db->lastInsertId();
        $createdRequest = $this->findRequest($id, $user->getId());
        $uploadReport = ['saved' => 0, 'errors' => []];
        if ($createdRequest !== null) {
            $this->ensureAttestationForRequest($createdRequest);
            $uploadReport = $this->processUploadedAttachments($createdRequest, $user);
        }

        $this->flash('success', 'Votre demande a été créée et votre attestation numérique avec QR Code est prête.');
        if ($uploadReport['saved'] > 0) {
            $this->flash('info', $uploadReport['saved'] . ' pièce(s) justificative(s) enregistrée(s) et soumise(s) au contrôle automatisé.');
        }
        foreach ($uploadReport['errors'] as $uploadErr) {
            $this->flash('error', $uploadErr);
        }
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
            'requestListAction' => 'my_requests',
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
            // Met à jour le PDF existant sans changer la référence unique ni le jeton.
            $updatedRequest = $this->findRequest($id, $user->getId());
            if ($updatedRequest !== null) {
                $this->refreshAttestationPdfIfPresent($updatedRequest);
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

    /**
     * Téléchargement / consultation de l'attestation PDF par son propriétaire uniquement.
     */
    public function downloadAttestation(): void
    {
        $user = $this->requireCitizen();
        $request = $this->findRequest($this->intParam('id', $_GET), $user->getId());
        if ($request === null) {
            Controller::renderError(404);
        }

        $attestation = $this->ensureAttestationForRequest($request);
        $fullPath = $this->resolveAttestationPath($attestation->getFilePath());
        if ($fullPath === null || !is_file($fullPath)) {
            $this->refreshAttestationPdfIfPresent($request);
            $attestation = $this->findAttestationByRequestId($request->getId());
            $fullPath = $attestation !== null ? $this->resolveAttestationPath($attestation->getFilePath()) : null;
        }
        if ($fullPath === null || !is_file($fullPath)) {
            Controller::renderError(404);
        }

        $inline = ($_GET['mode'] ?? '') === 'inline';
        $safeRef = preg_replace('/[^A-Za-z0-9\-_]/', '', $attestation->getReference()) ?: ('demande-' . $request->getId());
        $filename = 'attestation-' . $safeRef . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
        header('Content-Length: ' . (string) filesize($fullPath));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($fullPath);
        exit;
    }

    /**
     * Page publique de vérification via QR Code : n'expose aucune donnée personnelle sensible.
     */
    public function verifyAttestation(): void
    {
        $this->requireModuleInstalled('layout');
        $ref = $this->stringInput($_GET, 'ref');
        $token = $this->stringInput($_GET, 'token');

        $attestation = null;
        $verified = false;
        $statusLabel = '';

        if ($ref !== '' && $token !== '' && preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
            $stmt = $this->db->prepare(
                'SELECT da.*, dt.name AS document_type_name,
                        dr.status AS request_status, dr.created_at AS request_created_at
                   FROM document_attestations da
                   JOIN document_requests dr ON dr.id = da.request_id
                   JOIN document_types dt ON dt.id = dr.document_type_id
                  WHERE da.reference = :reference
                  LIMIT 1'
            );
            $stmt->execute(['reference' => $ref]);
            $row = $stmt->fetch();
            if ($row && hash_equals((string) $row['verification_token'], $token)) {
                $attestation = DocumentAttestationModel::fromArray($row);
                $verified = true;
                $statusLabel = DocumentRequestModel::statusLabels()[$attestation->getRequestStatus()] ?? 'Inconnu';
            }
        }

        $this->render('documents/attestation_verify', [
            'title' => 'Vérification d’attestation — ' . APP_NAME,
            'currentPage' => 'documents',
            'verified' => $verified,
            'attestation' => $attestation,
            'statusLabel' => $statusLabel,
        ]);
    }

    /**
     * Dépôt de pièces justificatives sur une demande du citoyen (en attente ou complément requis).
     */
    public function storeAttachments(): void
    {
        $this->requirePost();
        $user = $this->requireCitizen();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('request_show', ['id' => $id]);

        $request = $this->findRequest($id, $user->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        if (!in_array($request->getStatus(), self::OWNER_UPLOADABLE, true)) {
            $this->flash('error', 'L’ajout de pièces justificatives n’est plus autorisé pour ce statut.');
            $this->redirect('request_show', ['id' => $id]);
        }

        $report = $this->processUploadedAttachments($request, $user);
        if ($report['saved'] === 0 && $report['errors'] === []) {
            $this->flash('error', 'Veuillez sélectionner au moins un fichier valide à téléverser.');
        } elseif ($report['saved'] > 0) {
            $this->flash('success', $report['saved'] . ' pièce(s) justificative(s) enregistrée(s) et analysée(s).');
        }
        foreach ($report['errors'] as $err) {
            $this->flash('error', $err);
        }
        $this->redirect('request_show', ['id' => $id]);
    }

    /**
     * Suppression d'une pièce justificative par son propriétaire (en attente ou complément requis).
     */
    public function deleteAttachment(): void
    {
        $this->requirePost();
        $user = $this->requireCitizen();
        $attachmentId = $this->intParam('id', $_POST);
        $requestId = $this->intParam('request_id', $_POST);
        $this->checkCsrfOrRedirect('request_show', ['id' => $requestId]);

        $stmt = $this->db->prepare(
            'SELECT da.*, dr.user_id AS request_owner_id, dr.status AS request_status
               FROM document_attachments da
               JOIN document_requests dr ON dr.id = da.request_id
              WHERE da.id = :id AND dr.user_id = :owner_id
              LIMIT 1'
        );
        $stmt->execute(['id' => $attachmentId, 'owner_id' => $user->getId()]);
        $row = $stmt->fetch();
        if (!$row) {
            Controller::renderError(404);
        }

        $targetReqId = (int) $row['request_id'];
        if (!in_array((string) $row['request_status'], self::OWNER_UPLOADABLE, true)) {
            $this->flash('error', 'La suppression des pièces n’est plus autorisée pour ce statut.');
            $this->redirect('request_show', ['id' => $targetReqId]);
        }

        $del = $this->db->prepare('DELETE FROM document_attachments WHERE id = :id AND request_id = :request_id');
        $del->execute(['id' => $attachmentId, 'request_id' => $targetReqId]);

        $fullPath = $this->resolveAttachmentPath($targetReqId, (string) $row['stored_name']);
        if ($fullPath !== null && is_file($fullPath)) {
            @unlink($fullPath);
        }

        $this->flash('success', 'La pièce justificative a été supprimée.');
        $this->redirect('request_show', ['id' => $targetReqId]);
    }

    /**
     * Téléchargement protégé d'une pièce justificative :
     * - citoyen : uniquement ses propres demandes ;
     * - agent autorisé : uniquement les demandes dont il est responsable (hors ses propres demandes).
     */
    public function downloadAttachment(): void
    {
        AuthController::requireAuth();
        $this->requireModuleInstalled('layout');
        $user = AuthController::currentUser();
        $role = $user->getRoleNom();
        if (!in_array($role, ['citoyen', 'agent'], true)) {
            Controller::renderError(403);
        }
        if ($role === 'agent') {
            AuthController::requirePermission(self::PERM_PROCESS);
        }

        $attachmentId = $this->intParam('id', $_GET);
        if ($attachmentId < 1) {
            Controller::renderError(404);
        }

        if ($role === 'citoyen') {
            $stmt = $this->db->prepare(
                'SELECT da.*
                   FROM document_attachments da
                   JOIN document_requests dr ON dr.id = da.request_id
                  WHERE da.id = :id AND dr.user_id = :owner_id
                  LIMIT 1'
            );
            $stmt->execute(['id' => $attachmentId, 'owner_id' => $user->getId()]);
        } else {
            $stmt = $this->db->prepare(
                'SELECT da.*
                   FROM document_attachments da
                   JOIN document_requests dr ON dr.id = da.request_id
                  WHERE da.id = :id AND dr.agent_id = :agent_id AND dr.user_id <> :self_id
                  LIMIT 1'
            );
            $stmt->execute([
                'id' => $attachmentId,
                'agent_id' => $user->getId(),
                'self_id' => $user->getId(),
            ]);
        }

        $row = $stmt->fetch();
        if (!$row) {
            Controller::renderError(404);
        }

        $attachment = DocumentAttachmentModel::fromArray($row);
        $fullPath = $this->resolveAttachmentPath($attachment->getRequestId(), $attachment->getStoredName());
        if ($fullPath === null || !is_file($fullPath)) {
            Controller::renderError(404);
        }

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._\-]/', '_', $attachment->getOriginalName()) ?: ('piece-' . $attachment->getId() . '.' . $attachment->getExtension());
        header('Content-Type: ' . $attachment->getMimeType());
        header('Content-Disposition: attachment; filename="' . $safeDownloadName . '"');
        header('Content-Length: ' . (string) filesize($fullPath));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($fullPath);
        exit;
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
    public function processAssignedRequest(): void
    {
        $agent = $this->requireAgent();
        $this->requirePost();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('agent_request_show', ['id' => $id]);
        $this->processRequestForAgent($agent, $id);
    }

    /**
     * Permet à l'agent responsable de modifier la priorité d'une demande ouverte
     * sans altérer son statut ni contourner la prise en charge.
     */
    public function updateRequestPriority(): void
    {
        $agent = $this->requireAgent();
        $this->requirePost();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('agent_request_show', ['id' => $id]);

        $request = $this->findRequest($id, null, $agent->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        if ($this->processingBlockReason($request, $agent) !== null) {
            Controller::renderError(403);
        }
        if (in_array($request->getStatus(), self::CLOSED_STATUSES, true)) {
            $this->flash('error', 'La priorité d’une demande clôturée ne peut plus être modifiée.');
            $this->redirect('agent_request_show', ['id' => $id]);
        }

        $priorityValue = $_POST['priority'] ?? '';
        $priority = is_string($priorityValue) ? $priorityValue : '';
        if (!in_array($priority, self::REQUEST_PRIORITIES, true)) {
            $this->flash('error', 'Niveau de priorité invalide.');
            $this->redirect('agent_request_show', ['id' => $id]);
        }

        if ($priority === $request->getPriority()) {
            $this->flash('info', 'La demande possède déjà cette priorité.');
            $this->redirect('agent_request_show', ['id' => $id]);
        }

        $stmt = $this->db->prepare(
            "UPDATE document_requests
                SET priority = :priority
              WHERE id = :id
                AND agent_id = :assigned_agent_id
                AND user_id <> :agent_user_id
                AND status NOT IN ('rejetee', 'annulee', 'terminee')"
        );
        $stmt->execute([
            'priority' => $priority,
            'id' => $id,
            'assigned_agent_id' => $agent->getId(),
            'agent_user_id' => $agent->getId(),
        ]);

        if ($stmt->rowCount() !== 1) {
            $this->flash('error', 'La priorité n’a pas pu être modifiée. Rechargez la page.');
        } else {
            $this->flash('success', 'La priorité de la demande a été mise à jour.');
        }
        $this->redirect('agent_request_show', ['id' => $id]);
    }

    private function processRequestForAgent(UserModel $agent, int $id): void
    {
        $request = $this->findRequest($id, null, $agent->getId());
        if ($request === null) {
            Controller::renderError(404);
        }
        // Un agent ne traite ni sa propre demande, ni celle attribuée à un collègue.
        if ($this->processingBlockReason($request, $agent) !== null) {
            Controller::renderError(403);
        }

        $targetValue = $_POST['status'] ?? '';
        $target = is_string($targetValue) ? $targetValue : '';
        if (!array_key_exists($target, self::TRANSITIONS[$request->getStatus()] ?? [])) {
            $this->flash('error', 'Cette transition de statut n’est pas autorisée.');
            $this->redirect('agent_request_show', ['id' => $id]);
        }

        $noteValue = $_POST['rejection_reason'] ?? '';
        $note = is_string($noteValue) ? trim($noteValue) : '';
        $needsReason = in_array($target, self::REASON_REQUIRED, true);
        if ($needsReason && $note === '') {
            $this->flash('error', $target === 'rejetee'
                ? 'Un motif est obligatoire pour rejeter une demande.'
                : 'Précisez les pièces complémentaires attendues.');
            $this->redirect('agent_request_show', ['id' => $id]);
        }
        if (mb_strlen($note, 'UTF-8') > 10000) {
            $this->flash('error', 'Le motif ne peut pas dépasser 10 000 caractères.');
            $this->redirect('agent_request_show', ['id' => $id]);
        }

        $sql = 'UPDATE document_requests
                SET status = :status,
                    rejection_reason = :reason
              WHERE id = :id AND status = :current_status';
        $params = [
            'status' => $target,
            'reason' => $needsReason ? $note : null,
            'id' => $id,
            'current_status' => $request->getStatus(),
            'assigned_agent_id' => $agent->getId(),
        ];
        $sql .= ' AND agent_id = :assigned_agent_id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() !== 1) {
            $this->flash('error', 'La demande a été modifiée entre-temps. Rechargez la page.');
        } else {
            $this->flash('success', 'Le statut de la demande a été mis à jour.');
        }
        $this->redirect('agent_request_show', ['id' => $id]);
    }

    // =================================================================
    // OUTILS
    // =================================================================

    /** Données communes de la vue détail (citoyen ou agent). */
    private function showData(DocumentRequestModel $request, bool $staffView, ?UserModel $staff): array
    {
        $blockReason = $staffView ? $this->processingBlockReason($request, $staff) : null;
        $attestation = $staffView
            ? $this->findAttestationByRequestId($request->getId())
            : $this->ensureAttestationForRequest($request);
        $verifyUrl = $attestation !== null ? $this->attestationVerifyUrl($attestation) : '';
        $qrSvg = (!$staffView && $verifyUrl !== '') ? QrCodeGenerator::toSvg($verifyUrl, 4, 3) : '';
        $attachments = $this->findAttachmentsByRequestId($request->getId());
        $requiredList = AttachmentAnalyzer::parseRequirements($request->getRequiredDocuments());
        $dossierSummary = AttachmentAnalyzer::summarizeRequestDossier($requiredList, $attachments);

        return [
            'request' => $request,
            'staffView' => $staffView,
            'canEdit' => !$staffView && in_array($request->getStatus(), self::OWNER_EDITABLE, true),
            'canCancel' => !$staffView && in_array($request->getStatus(), self::OWNER_CANCELLABLE, true),
            'canUploadAttachments' => !$staffView && in_array($request->getStatus(), self::OWNER_UPLOADABLE, true),
            'transitions' => $staffView && $blockReason === null ? (self::TRANSITIONS[$request->getStatus()] ?? []) : [],
            'reasonRequired' => self::REASON_REQUIRED,
            'processingBlockReason' => $blockReason,
            'priorityLabels' => $this->priorityLabels(),
            'canChangePriority' => $staffView
                && $blockReason === null
                && !in_array($request->getStatus(), self::CLOSED_STATUSES, true),
            'attestation' => $attestation,
            'attestationVerifyUrl' => $verifyUrl,
            'attestationQrSvg' => $qrSvg,
            'attachments' => $attachments,
            'requiredList' => $requiredList,
            'dossierSummary' => $dossierSummary,
        ];
    }

    /** null si le membre du personnel peut traiter la demande, sinon l'explication du refus. */
    private function processingBlockReason(DocumentRequestModel $request, UserModel $staff): ?string
    {
        if ($request->getUserId() === $staff->getId()) {
            return 'Vous êtes l’auteur de cette demande : un autre membre du personnel doit la traiter.';
        }
        if ($request->getAgentId() !== $staff->getId()) {
            return 'Cette demande est attribuée à un autre agent. Seul l’agent responsable peut la traiter.';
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

    /** Jointures demandes -> types, demandeur, agent responsable et attestation unique. */
    private const REQUEST_SELECT =
        'SELECT dr.*, dt.name AS document_type_name, dt.required_documents,
                u.nom AS user_nom, u.prenom AS user_prenom, u.email AS user_email,
                agent.nom AS agent_nom, agent.prenom AS agent_prenom,
                da.reference AS attestation_reference
           FROM document_requests dr
           JOIN document_types dt ON dt.id = dr.document_type_id
           JOIN users u ON u.id = dr.user_id
      LEFT JOIN users agent ON agent.id = dr.agent_id
      LEFT JOIN document_attestations da ON da.request_id = dr.id';

    private function findRequest(int $id, ?int $ownerId = null, ?int $agentId = null): ?DocumentRequestModel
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
        if ($agentId !== null) {
            $sql .= ' AND dr.agent_id = :agent_id';
            $params['agent_id'] = $agentId;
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
     * @param bool   $availableOnly limite aux demandes ouvertes de la file commune
     * @return array{0: DocumentRequestModel[], 1: int, 2: int, 3: int, 4: int}
     */
    private function loadRequests(
        ?int $ownerId,
        string $status,
        string $assigned,
        ?int $staffId,
        int $page,
        bool $availableOnly = false,
        string $priority = ''
    ): array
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
        if ($priority !== '') {
            $where[] = 'dr.priority = :priority';
            $params['priority'] = $priority;
        }
        if ($assigned === 'me' && $staffId !== null) {
            $where[] = 'dr.agent_id = :staff_id';
            $params['staff_id'] = $staffId;
        } elseif ($assigned === 'none') {
            $where[] = 'dr.agent_id IS NULL';
        }
        if ($availableOnly) {
            $where[] = "dr.status IN ('en_attente', 'en_cours', 'complement_requis', 'acceptee')";
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $count = $this->db->prepare('SELECT COUNT(*) FROM document_requests dr' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);   // page corrigée, renvoyée à la vue
        $offset = ($page - 1) * self::PAGE_SIZE;

        // Les demandes urgentes remontent toujours en tête, puis normales, puis faibles.
        $stmt = $this->db->prepare(
            self::REQUEST_SELECT . $whereSql .
            " ORDER BY FIELD(dr.priority, 'urgente', 'normale', 'faible') ASC, dr.created_at DESC, dr.id DESC
               LIMIT " . self::PAGE_SIZE . ' OFFSET ' . $offset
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

    private function priorityFilter(): string
    {
        $priority = $_GET['priority'] ?? '';
        return is_string($priority) && in_array($priority, self::REQUEST_PRIORITIES, true) ? $priority : '';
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

    /** Libellés des priorités (définis une seule fois dans le modèle). */
    private function priorityLabels(): array
    {
        return DocumentRequestModel::priorityLabels();
    }

    /** Espace citoyen : rôle citoyen exigé (comme requireRole() du workshop). */
    private function requireCitizen(): UserModel
    {
        AuthController::requireRole('citoyen');
        $this->requireModuleInstalled('layout');
        return AuthController::currentUser();
    }

    /** Espace agent : rôle agent et permission métier, sans accès Back Office. */
    private function requireAgent(): UserModel
    {
        AuthController::requireRole('agent');
        $this->requireModuleInstalled('layout');
        AuthController::requirePermission(self::PERM_PROCESS);
        return AuthController::currentUser();
    }

    /** Back Office : rôle administrateur obligatoire, plus la permission précise du module. */
    private function requireStaff(string $permission): UserModel
    {
        AuthController::requireRole('admin');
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
        if ($missing === null) {
            try {
                $this->db->query('SELECT priority FROM document_requests LIMIT 1');
                $this->db->query('SELECT 1 FROM document_attestations LIMIT 1');
                $this->db->query('SELECT 1 FROM document_attachments LIMIT 1');
            } catch (PDOException $e) {
                $missing = 'database/migration_documents_advanced.sql';
            }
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

    // =================================================================
    // ATTESTATIONS NUMÉRIQUES & QR CODE
    // =================================================================

    private function findAttestationByRequestId(int $requestId): ?DocumentAttestationModel
    {
        if ($requestId < 1) {
            return null;
        }
        $stmt = $this->db->prepare(
            'SELECT * FROM document_attestations WHERE request_id = :request_id LIMIT 1'
        );
        $stmt->execute(['request_id' => $requestId]);
        $row = $stmt->fetch();
        return $row ? DocumentAttestationModel::fromArray($row) : null;
    }

    /**
     * Crée au plus une attestation unique pour la demande donnée, ou retourne celle existante.
     */
    private function ensureAttestationForRequest(DocumentRequestModel $request): DocumentAttestationModel
    {
        $existing = $this->findAttestationByRequestId($request->getId());
        if ($existing !== null) {
            return $existing;
        }

        $reference = $this->generateUniqueReference();
        $token = bin2hex(random_bytes(32));
        $filename = 'attestation-' . $request->getId() . '-' . bin2hex(random_bytes(6)) . '.pdf';
        $generatedAt = date('Y-m-d H:i:s');

        $verifyUrl = $this->absoluteUrl(url('attestation_verify', [
            'ref' => $reference,
            'token' => $token,
        ]));
        $pdfBytes = $this->renderAttestationPdfBytes($request, $reference, $verifyUrl, $generatedAt);
        $hash = hash('sha256', $pdfBytes);
        $this->writeAttestationPdfFile($filename, $pdfBytes);

        // INSERT IGNORE + relecture garantit une seule attestation même en cas d'appels concurrents.
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO document_attestations
                (request_id, reference, verification_token, file_path, file_hash, generated_at)
             VALUES (:request_id, :reference, :token, :file_path, :file_hash, :generated_at)'
        );
        $stmt->execute([
            'request_id' => $request->getId(),
            'reference' => $reference,
            'token' => $token,
            'file_path' => $filename,
            'file_hash' => $hash,
            'generated_at' => $generatedAt,
        ]);

        $saved = $this->findAttestationByRequestId($request->getId());
        if ($saved === null) {
            $this->removeAttestationPdfFile($filename);
            throw new RuntimeException('L’attestation PDF a été créée, mais son enregistrement a échoué.');
        }
        if ($saved->getFilePath() !== $filename) {
            $this->removeAttestationPdfFile($filename);
        }
        return $saved;
    }

    private function refreshAttestationPdfIfPresent(DocumentRequestModel $request): void
    {
        $attestation = $this->findAttestationByRequestId($request->getId());
        if ($attestation === null) {
            return;
        }
        $verifyUrl = $this->attestationVerifyUrl($attestation);
        $pdfBytes = $this->renderAttestationPdfBytes(
            $request,
            $attestation->getReference(),
            $verifyUrl,
            $attestation->getGeneratedAt()
        );
        $this->writeAttestationPdfFile($attestation->getFilePath(), $pdfBytes);

        $stmt = $this->db->prepare(
            'UPDATE document_attestations SET file_hash = :file_hash WHERE id = :id'
        );
        $stmt->execute([
            'file_hash' => hash('sha256', $pdfBytes),
            'id' => $attestation->getId(),
        ]);
    }

    private function renderAttestationPdfBytes(
        DocumentRequestModel $request,
        string $reference,
        string $verifyUrl,
        string $generatedAt
    ): string
    {
        return PdfGenerator::buildAttestationPdf([
            'reference' => $reference,
            'citizen_name' => $request->getUserName() !== '' ? $request->getUserName() : 'Citoyen #' . $request->getUserId(),
            'document_type' => $request->getDocumentTypeName(),
            'submitted_at' => fr_date($request->getCreatedAt(), true) ?: $request->getCreatedAt(),
            'generated_at' => fr_date($generatedAt, true) ?: $generatedAt,
            'verify_url' => $verifyUrl,
        ]);
    }

    private function writeAttestationPdfFile(string $relativeName, string $pdfBytes): void
    {
        $safeName = basename($relativeName);
        if ($safeName === '' || $safeName !== $relativeName) {
            throw new RuntimeException('Le nom du fichier d’attestation est invalide.');
        }

        if (!is_dir(self::ATTESTATION_DIR)
            && !mkdir(self::ATTESTATION_DIR, 0750, true)
            && !is_dir(self::ATTESTATION_DIR)
        ) {
            throw new RuntimeException('Impossible de créer le dossier sécurisé des attestations.');
        }

        $dest = self::ATTESTATION_DIR . DIRECTORY_SEPARATOR . $safeName;
        $tmp = $dest . '.tmp.' . bin2hex(random_bytes(4));
        $written = file_put_contents($tmp, $pdfBytes, LOCK_EX);
        if ($written !== strlen($pdfBytes)) {
            $this->removeTemporaryPdfFile($tmp);
            throw new RuntimeException('Impossible d’écrire complètement le fichier PDF d’attestation.');
        }
        if (!rename($tmp, $dest)) {
            $this->removeTemporaryPdfFile($tmp);
            throw new RuntimeException('Impossible de finaliser le fichier PDF d’attestation.');
        }
    }

    private function removeTemporaryPdfFile(string $path): void
    {
        if (is_file($path) && !unlink($path)) {
            error_log('CITYFIX — impossible de supprimer un fichier PDF temporaire : ' . $path);
        }
    }

    private function removeAttestationPdfFile(string $relativeName): void
    {
        $path = $this->resolveAttestationPath($relativeName);
        if ($path !== null && is_file($path) && !unlink($path)) {
            error_log('CITYFIX — impossible de supprimer un PDF d’attestation non référencé : ' . $path);
        }
    }

    private function resolveAttestationPath(string $relativeName): ?string
    {
        $baseDir = realpath(self::ATTESTATION_DIR);
        if ($baseDir === false) {
            return null;
        }
        $safeName = basename($relativeName);
        if ($safeName === '' || $safeName !== $relativeName) {
            return null;
        }
        $candidate = $baseDir . DIRECTORY_SEPARATOR . $safeName;
        if (!str_starts_with($candidate, $baseDir . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $candidate;
    }

    private function generateUniqueReference(): string
    {
        $year = date('Y');
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = 'CF-' . $year . '-' . strtoupper(bin2hex(random_bytes(6)));
            $stmt = $this->db->prepare('SELECT 1 FROM document_attestations WHERE reference = :ref LIMIT 1');
            $stmt->execute(['ref' => $candidate]);
            if (!$stmt->fetch()) {
                return $candidate;
            }
        }
        return 'CF-' . $year . '-' . strtoupper(bin2hex(random_bytes(8)));
    }

    private function attestationVerifyUrl(DocumentAttestationModel $attestation): string
    {
        return $this->absoluteUrl(url('attestation_verify', [
            'ref' => $attestation->getReference(),
            'token' => $attestation->getVerificationToken(),
        ]));
    }

    private function absoluteUrl(string $relative): string
    {
        $parts = parse_url(APP_BASE_URL);
        if ($parts === false
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new RuntimeException('APP_BASE_URL doit être une URL de base HTTP(S) configurée dans config/app.php.');
        }

        return rtrim(APP_BASE_URL, '/') . '/' . ltrim($relative, '/');
    }

    // =================================================================
    // PIÈCES JUSTIFICATIVES & CONTRÔLE AUTOMATISÉ
    // =================================================================

    /** @return DocumentAttachmentModel[] */
    private function findAttachmentsByRequestId(int $requestId): array
    {
        if ($requestId < 1) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT * FROM document_attachments WHERE request_id = :request_id ORDER BY id ASC'
        );
        $stmt->execute(['request_id' => $requestId]);
        return array_map([DocumentAttachmentModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /**
     * Traite les fichiers téléversés depuis le formulaire de création (attachments[idx])
     * ou depuis la fiche détail (attachment + requirement_label, ou attachments[idx]).
     *
     * @return array{saved: int, errors: string[]}
     */
    private function processUploadedAttachments(DocumentRequestModel $request, UserModel $user): array
    {
        $requiredList = AttachmentAnalyzer::parseRequirements($request->getRequiredDocuments());
        $uploads = $this->collectUploadItems($requiredList);
        if ($uploads === []) {
            return ['saved' => 0, 'errors' => []];
        }

        $saved = 0;
        $errors = [];
        $totalSizeStmt = $this->db->prepare(
            'SELECT COALESCE(SUM(file_size), 0)
               FROM document_attachments
              WHERE request_id = :request_id'
        );
        $totalSizeStmt->execute(['request_id' => $request->getId()]);
        $totalStoredBytes = (int) $totalSizeStmt->fetchColumn();
        $quotaMessageReported = false;

        foreach ($uploads as $item) {
            $check = AttachmentAnalyzer::validateUpload($item['file']);
            if (!$check['ok']) {
                $errors[] = $check['error'] ?? 'Fichier refusé.';
                continue;
            }
            if ($check['size'] > self::MAX_REQUEST_ATTACHMENT_SIZE - $totalStoredBytes) {
                if (!$quotaMessageReported) {
                    $errors[] = 'Cette pièce dépasserait la limite cumulée de 20 Mio par demande. Supprimez une pièce existante ou choisissez un fichier plus petit.';
                    $quotaMessageReported = true;
                }
                continue;
            }

            $storedName = bin2hex(random_bytes(16)) . '.' . $check['extension'];
            $reqDir = self::ATTACHMENT_DIR . DIRECTORY_SEPARATOR . 'req_' . $request->getId();
            if (!is_dir($reqDir) && !mkdir($reqDir, 0750, true) && !is_dir($reqDir)) {
                $errors[] = 'Impossible de créer le dossier sécurisé de stockage des pièces justificatives.';
                continue;
            }
            $destPath = $reqDir . DIRECTORY_SEPARATOR . $storedName;

            $moved = is_uploaded_file($check['tmp_name'])
                ? move_uploaded_file($check['tmp_name'], $destPath)
                : @rename($check['tmp_name'], $destPath);
            if (!$moved || !is_file($destPath)) {
                $errors[] = 'Impossible d’enregistrer le fichier « ' . $check['original_name'] . ' » sur le serveur.';
                continue;
            }

            $fileHash = hash_file('sha256', $destPath) ?: '';
            $analysis = AttachmentAnalyzer::analyzeStoredFile(
                $destPath,
                $check['extension'],
                $item['label'],
                $request->getUserName()
            );

            $stmt = $this->db->prepare(
                'INSERT INTO document_attachments
                    (request_id, uploaded_by, requirement_label, original_name, stored_name,
                     mime_type, extension, file_size, file_hash, check_status, check_summary, check_details)
                 VALUES
                    (:request_id, :uploaded_by, :requirement_label, :original_name, :stored_name,
                     :mime_type, :extension, :file_size, :file_hash, :check_status, :check_summary, :check_details)'
            );
            $stmt->execute([
                'request_id' => $request->getId(),
                'uploaded_by' => $user->getId(),
                'requirement_label' => mb_substr($item['label'], 0, 255, 'UTF-8'),
                'original_name' => mb_substr($check['original_name'], 0, 255, 'UTF-8'),
                'stored_name' => $storedName,
                'mime_type' => $check['mime_type'],
                'extension' => $check['extension'],
                'file_size' => $check['size'],
                'file_hash' => $fileHash,
                'check_status' => $analysis['check_status'],
                'check_summary' => mb_substr($analysis['check_summary'], 0, 500, 'UTF-8'),
                'check_details' => $analysis['check_details'],
            ]);
            $saved++;
            $totalStoredBytes += $check['size'];
        }

        return ['saved' => $saved, 'errors' => $errors];
    }

    /**
     * Normalise les entrées $_FILES (tableau attachments[] ou fichier unique attachment).
     * @param string[] $requiredList
     * @return array<int, array{label: string, file: array}>
     */
    private function collectUploadItems(array $requiredList): array
    {
        $items = [];

        if (isset($_FILES['attachments']) && is_array($_FILES['attachments']['name'] ?? null)) {
            $names = $_FILES['attachments']['name'];
            foreach ($names as $key => $name) {
                $err = (int) ($_FILES['attachments']['error'][$key] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE && (!is_string($name) || $name === '')) {
                    continue;
                }
                $label = 'Pièce complémentaire';
                if (is_int($key) && isset($requiredList[$key])) {
                    $label = $requiredList[$key];
                } elseif (is_string($key) && ctype_digit($key) && isset($requiredList[(int) $key])) {
                    $label = $requiredList[(int) $key];
                }
                $items[] = [
                    'label' => $label,
                    'file' => [
                        'name' => $_FILES['attachments']['name'][$key] ?? '',
                        'type' => $_FILES['attachments']['type'][$key] ?? '',
                        'tmp_name' => $_FILES['attachments']['tmp_name'][$key] ?? '',
                        'error' => $err,
                        'size' => $_FILES['attachments']['size'][$key] ?? 0,
                    ],
                ];
            }
        }

        if (isset($_FILES['attachment']) && is_array($_FILES['attachment'])) {
            $err = (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE);
            $name = $_FILES['attachment']['name'] ?? '';
            if ($err !== UPLOAD_ERR_NO_FILE || (is_string($name) && $name !== '')) {
                $chosenLabel = $this->stringInput($_POST, 'requirement_label');
                $allowedLabels = $requiredList;
                $allowedLabels[] = 'Pièce complémentaire';
                if ($chosenLabel === '' || !in_array($chosenLabel, $allowedLabels, true)) {
                    $chosenLabel = $requiredList[0] ?? 'Pièce complémentaire';
                }
                $items[] = [
                    'label' => $chosenLabel,
                    'file' => $_FILES['attachment'],
                ];
            }
        }

        return $items;
    }

    private function resolveAttachmentPath(int $requestId, string $storedName): ?string
    {
        $baseDir = realpath(self::ATTACHMENT_DIR);
        if ($baseDir === false || $requestId < 1) {
            return null;
        }
        $safeName = basename($storedName);
        if ($safeName === '' || $safeName !== $storedName) {
            return null;
        }
        $reqDir = $baseDir . DIRECTORY_SEPARATOR . 'req_' . $requestId;
        $candidate = $reqDir . DIRECTORY_SEPARATOR . $safeName;
        if (!str_starts_with($candidate, $baseDir . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $candidate;
    }
}
