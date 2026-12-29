<?php
declare(strict_types=1);

class MarketRequestModel
{
    private int $id = 0;
    private int $userId = 0;
    private int $locationId = 0;
    private int $marketId = 0;
    private ?string $startDate = null;
    private ?string $endDate = null;
    private string $message = '';
    private string $statut = 'en_attente';
    private ?string $motifRejet = null;
    private ?int $processedBy = null;
    private ?string $processedAt = null;
    private string $createdAt = '';
    private string $updatedAt = '';
    private string $citizenName = '';
    private string $citizenEmail = '';
    private string $processorName = '';
    private string $marketName = '';
    private string $locationNumber = '';
    private string $locationAvailability = '';
    private string $locationArea = '';
    private string $locationPrice = '';

    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getLocationId(): int { return $this->locationId; }
    public function getMarketId(): int { return $this->marketId; }
    public function getStartDate(): ?string { return $this->startDate; }
    public function getEndDate(): ?string { return $this->endDate; }
    public function getMessage(): string { return $this->message; }
    public function getStatut(): string { return $this->statut; }
    public function getMotifRejet(): ?string { return $this->motifRejet; }
    public function getProcessedBy(): ?int { return $this->processedBy; }
    public function getProcessedAt(): ?string { return $this->processedAt; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }
    public function getCitizenName(): string { return $this->citizenName; }
    public function getCitizenEmail(): string { return $this->citizenEmail; }
    public function getProcessorName(): string { return $this->processorName; }
    public function getMarketName(): string { return $this->marketName; }
    public function getLocationNumber(): string { return $this->locationNumber; }
    public function getLocationAvailability(): string { return $this->locationAvailability; }
    public function getLocationArea(): string { return $this->locationArea; }
    public function getLocationPrice(): string { return $this->locationPrice; }
    public function isPending(): bool { return $this->statut === 'en_attente'; }

    public static function fromArray(array $row): self
    {
        $request = new self();
        $request->id = (int) ($row['id'] ?? 0);
        $request->userId = (int) ($row['user_id'] ?? 0);
        $request->locationId = (int) ($row['location_id'] ?? 0);
        $request->marketId = (int) ($row['market_id'] ?? 0);
        $request->startDate = isset($row['start_date']) ? (string) $row['start_date'] : null;
        $request->endDate = isset($row['end_date']) ? (string) $row['end_date'] : null;
        $request->message = (string) ($row['message'] ?? '');
        $request->statut = (string) ($row['statut'] ?? 'en_attente');
        $request->motifRejet = isset($row['motif_rejet']) ? (string) $row['motif_rejet'] : null;
        $request->processedBy = isset($row['processed_by']) ? (int) $row['processed_by'] : null;
        $request->processedAt = isset($row['processed_at']) ? (string) $row['processed_at'] : null;
        $request->createdAt = (string) ($row['created_at'] ?? '');
        $request->updatedAt = (string) ($row['updated_at'] ?? '');
        $request->citizenName = trim((string) ($row['citizen_first_name'] ?? '') . ' ' . (string) ($row['citizen_last_name'] ?? ''));
        $request->citizenEmail = (string) ($row['citizen_email'] ?? '');
        $request->processorName = trim((string) ($row['processor_first_name'] ?? '') . ' ' . (string) ($row['processor_last_name'] ?? ''));
        $request->marketName = (string) ($row['market_name'] ?? '');
        $request->locationNumber = (string) ($row['location_number'] ?? '');
        $request->locationAvailability = (string) ($row['location_availability'] ?? '');
        $request->locationArea = (string) ($row['location_area'] ?? '');
        $request->locationPrice = (string) ($row['location_price'] ?? '');
        return $request;
    }
}
