<?php

declare(strict_types=1);

class DocumentAttestationModel
{
    private int $id = 0;
    private int $requestId = 0;
    private string $reference = '';
    private string $verificationToken = '';
    private string $filePath = '';
    private string $fileHash = '';
    private string $generatedAt = '';
    private string $documentTypeName = '';
    private string $requestStatus = '';
    private string $requestCreatedAt = '';

    public function getId(): int { return $this->id; }
    public function getRequestId(): int { return $this->requestId; }
    public function getReference(): string { return $this->reference; }
    public function getVerificationToken(): string { return $this->verificationToken; }
    public function getFilePath(): string { return $this->filePath; }
    public function getFileHash(): string { return $this->fileHash; }
    public function getGeneratedAt(): string { return $this->generatedAt; }
    public function getDocumentTypeName(): string { return $this->documentTypeName; }
    public function getRequestStatus(): string { return $this->requestStatus; }
    public function getRequestCreatedAt(): string { return $this->requestCreatedAt; }

    public static function fromArray(array $row): self
    {
        $att = new self();
        $att->id = (int) ($row['id'] ?? 0);
        $att->requestId = (int) ($row['request_id'] ?? 0);
        $att->reference = (string) ($row['reference'] ?? '');
        $att->verificationToken = (string) ($row['verification_token'] ?? '');
        $att->filePath = (string) ($row['file_path'] ?? '');
        $att->fileHash = (string) ($row['file_hash'] ?? '');
        $att->generatedAt = (string) ($row['generated_at'] ?? '');
        $att->documentTypeName = (string) ($row['document_type_name'] ?? '');
        $att->requestStatus = (string) ($row['request_status'] ?? '');
        $att->requestCreatedAt = (string) ($row['request_created_at'] ?? '');
        return $att;
    }
}
