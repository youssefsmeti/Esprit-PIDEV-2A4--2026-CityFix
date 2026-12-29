<?php

declare(strict_types=1);

class DocumentTypeModel
{
    private int $id = 0;
    private string $name = '';
    private string $description = '';
    private string $requiredDocuments = '';
    private int $processingDelay = 0;
    private bool $active = true;
    private int $requestCount = 0;
    private string $createdAt = '';
    private string $updatedAt = '';

    public function getId(): int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getDescription(): string { return $this->description; }
    public function getRequiredDocuments(): string { return $this->requiredDocuments; }
    public function getProcessingDelay(): int { return $this->processingDelay; }
    public function isActive(): bool { return $this->active; }
    public function getRequestCount(): int { return $this->requestCount; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }

    public static function fromArray(array $row): self
    {
        $type = new self();
        $type->id = (int) ($row['id'] ?? 0);
        $type->name = (string) ($row['name'] ?? '');
        $type->description = (string) ($row['description'] ?? '');
        $type->requiredDocuments = (string) ($row['required_documents'] ?? '');
        $type->processingDelay = (int) ($row['processing_delay'] ?? 0);
        $type->active = (bool) ($row['is_active'] ?? false);
        $type->requestCount = (int) ($row['request_count'] ?? 0);
        $type->createdAt = (string) ($row['created_at'] ?? '');
        $type->updatedAt = (string) ($row['updated_at'] ?? '');
        return $type;
    }
}
