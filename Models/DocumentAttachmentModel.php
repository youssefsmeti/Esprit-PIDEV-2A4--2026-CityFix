<?php

declare(strict_types=1);

class DocumentAttachmentModel
{
    private const CHECK_STATUS_LABELS = [
        'valide_technique'     => 'Contrôle technique conforme (à vérifier)',
        'verification_humaine' => 'Vérification humaine requise',
        'incomplet'            => 'Informations incomplètes',
        'invalide'             => 'Fichier invalide',
    ];

    private const CHECK_STATUS_CLASSES = [
        'valide_technique'     => 'cf-badge--citoyen',
        'verification_humaine' => 'cf-badge--agent',
        'incomplet'            => 'cf-badge--request-complement_requis',
        'invalide'             => 'cf-badge--request-rejetee',
    ];

    private int $id = 0;
    private int $requestId = 0;
    private int $uploadedBy = 0;
    private string $requirementLabel = '';
    private string $originalName = '';
    private string $storedName = '';
    private string $mimeType = '';
    private string $extension = '';
    private int $fileSize = 0;
    private string $fileHash = '';
    private string $checkStatus = 'verification_humaine';
    private string $checkSummary = '';
    private string $checkDetails = '';
    private string $checkedAt = '';
    private string $createdAt = '';

    public function getId(): int { return $this->id; }
    public function getRequestId(): int { return $this->requestId; }
    public function getUploadedBy(): int { return $this->uploadedBy; }
    public function getRequirementLabel(): string { return $this->requirementLabel; }
    public function getOriginalName(): string { return $this->originalName; }
    public function getStoredName(): string { return $this->storedName; }
    public function getMimeType(): string { return $this->mimeType; }
    public function getExtension(): string { return $this->extension; }
    public function getFileSize(): int { return $this->fileSize; }
    public function getFileHash(): string { return $this->fileHash; }
    public function getCheckStatus(): string { return $this->checkStatus; }
    public function getCheckSummary(): string { return $this->checkSummary; }
    public function getCheckDetails(): string { return $this->checkDetails; }
    public function getCheckedAt(): string { return $this->checkedAt; }
    public function getCreatedAt(): string { return $this->createdAt; }

    public function getCheckStatusLabel(): string
    {
        return self::CHECK_STATUS_LABELS[$this->checkStatus] ?? 'Vérification humaine requise';
    }

    public function getCheckStatusClass(): string
    {
        return self::CHECK_STATUS_CLASSES[$this->checkStatus] ?? 'cf-badge--neutral';
    }

    public function getFormattedSize(): string
    {
        if ($this->fileSize >= 1048576) {
            return number_format($this->fileSize / 1048576, 2, ',', ' ') . ' Mo';
        }
        if ($this->fileSize >= 1024) {
            return number_format($this->fileSize / 1024, 1, ',', ' ') . ' Ko';
        }
        return $this->fileSize . ' o';
    }

    public static function fromArray(array $row): self
    {
        $att = new self();
        $att->id = (int) ($row['id'] ?? 0);
        $att->requestId = (int) ($row['request_id'] ?? 0);
        $att->uploadedBy = (int) ($row['uploaded_by'] ?? 0);
        $att->requirementLabel = (string) ($row['requirement_label'] ?? '');
        $att->originalName = (string) ($row['original_name'] ?? '');
        $att->storedName = (string) ($row['stored_name'] ?? '');
        $att->mimeType = (string) ($row['mime_type'] ?? '');
        $att->extension = (string) ($row['extension'] ?? '');
        $att->fileSize = (int) ($row['file_size'] ?? 0);
        $att->fileHash = (string) ($row['file_hash'] ?? '');
        $rawStatus = (string) ($row['check_status'] ?? 'verification_humaine');
        $att->checkStatus = array_key_exists($rawStatus, self::CHECK_STATUS_LABELS) ? $rawStatus : 'verification_humaine';
        $att->checkSummary = (string) ($row['check_summary'] ?? '');
        $att->checkDetails = (string) ($row['check_details'] ?? '');
        $att->checkedAt = (string) ($row['checked_at'] ?? '');
        $att->createdAt = (string) ($row['created_at'] ?? '');
        return $att;
    }
}
