<?php

declare(strict_types=1);

class DocumentRequestModel
{
    private const STATUS_LABELS = [
        'en_attente' => 'En attente',
        'en_cours' => 'En cours',
        'complement_requis' => 'Complément requis',
        'acceptee' => 'Acceptée',
        'rejetee' => 'Rejetée',
        'annulee' => 'Annulée',
        'terminee' => 'Terminée',
    ];

    /** Niveaux de priorité autorisés (urgente affichée en premier dans la file). */
    private const PRIORITY_LABELS = [
        'urgente' => 'Urgente',
        'normale' => 'Normale',
        'faible'  => 'Faible',
    ];

    private int $id = 0;
    private int $userId = 0;
    private int $documentTypeId = 0;
    private ?int $agentId = null;
    private string $status = 'en_attente';
    private string $priority = 'normale';
    private ?string $rejectionReason = null;
    private string $createdAt = '';
    private string $updatedAt = '';
    private string $documentTypeName = '';
    private string $requiredDocuments = '';
    private string $userName = '';
    private string $userEmail = '';
    private string $agentName = '';
    private ?string $attestationReference = null;

    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getDocumentTypeId(): int { return $this->documentTypeId; }
    public function getAgentId(): ?int { return $this->agentId; }
    public function getStatus(): string { return $this->status; }
    public function getPriority(): string { return $this->priority; }
    public function getRejectionReason(): ?string { return $this->rejectionReason; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }
    public function getDocumentTypeName(): string { return $this->documentTypeName; }
    public function getRequiredDocuments(): string { return $this->requiredDocuments; }
    public function getUserName(): string { return $this->userName; }
    public function getUserEmail(): string { return $this->userEmail; }
    public function getAgentName(): string { return $this->agentName; }
    public function getAttestationReference(): ?string { return $this->attestationReference; }

    /** @return array<string,string> statut => libellé affiché */
    public static function statusLabels(): array
    {
        return self::STATUS_LABELS;
    }

    /** @return array<string,string> priorité => libellé affiché */
    public static function priorityLabels(): array
    {
        return self::PRIORITY_LABELS;
    }

    public function getPriorityLabel(): string
    {
        return self::PRIORITY_LABELS[$this->priority] ?? 'Normale';
    }

    public function getPriorityClass(): string
    {
        return [
            'urgente' => 'cf-badge--priority-urgente',
            'normale' => 'cf-badge--priority-normale',
            'faible'  => 'cf-badge--priority-faible',
        ][$this->priority] ?? 'cf-badge--priority-normale';
    }

    public function getStatusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? 'Inconnu';
    }

    public function getStatusClass(): string
    {
        return [
            'en_attente' => 'cf-badge--neutral',
            'en_cours' => 'cf-badge--agent',
            'complement_requis' => 'cf-badge--admin',
            'acceptee' => 'cf-badge--citoyen',
            'rejetee' => 'cf-badge--neutral',
            'annulee' => 'cf-badge--neutral',
            'terminee' => 'cf-badge--citoyen',
        ][$this->status] ?? 'cf-badge--neutral';
    }

    public static function fromArray(array $row): self
    {
        $request = new self();
        $request->id = (int) ($row['id'] ?? 0);
        $request->userId = (int) ($row['user_id'] ?? 0);
        $request->documentTypeId = (int) ($row['document_type_id'] ?? 0);
        $request->agentId = isset($row['agent_id']) ? (int) $row['agent_id'] : null;
        $request->status = (string) ($row['status'] ?? 'en_attente');
        $rawPriority = (string) ($row['priority'] ?? 'normale');
        $request->priority = array_key_exists($rawPriority, self::PRIORITY_LABELS) ? $rawPriority : 'normale';
        $request->rejectionReason = isset($row['rejection_reason']) && $row['rejection_reason'] !== ''
            ? (string) $row['rejection_reason']
            : null;
        $request->createdAt = (string) ($row['created_at'] ?? '');
        $request->updatedAt = (string) ($row['updated_at'] ?? '');
        $request->documentTypeName = (string) ($row['document_type_name'] ?? '');
        $request->requiredDocuments = (string) ($row['required_documents'] ?? '');
        $request->userName = trim((string) ($row['user_prenom'] ?? '') . ' ' . (string) ($row['user_nom'] ?? ''));
        $request->userEmail = (string) ($row['user_email'] ?? '');
        $request->agentName = trim((string) ($row['agent_prenom'] ?? '') . ' ' . (string) ($row['agent_nom'] ?? ''));
        $request->attestationReference = isset($row['attestation_reference']) && $row['attestation_reference'] !== ''
            ? (string) $row['attestation_reference']
            : null;
        return $request;
    }
}
