<?php
declare(strict_types=1);

class MarketModel
{
    private int $id = 0;
    private string $nom = '';
    private string $adresse = '';
    private string $description = '';
    private string $createdAt = '';
    private string $statut = 'actif';
    private int $nbEmplacements = 0;
    private int $nbDisponibles = 0;
    private int $nbOccupes = 0;

    public function getId(): int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function getAdresse(): string { return $this->adresse; }
    public function getDescription(): string { return $this->description; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getStatut(): string { return $this->statut; }
    public function getNbEmplacements(): int { return $this->nbEmplacements; }
    public function getNbDisponibles(): int { return $this->nbDisponibles; }
    public function getNbOccupes(): int { return $this->nbOccupes; }
    public function isActif(): bool { return $this->statut === 'actif'; }
    public function isComplet(): bool { return $this->nbEmplacements > 0 && $this->nbDisponibles === 0; }

    public function setId(int $id): void { $this->id = $id; }
    public function setNom(string $nom): void { $this->nom = $nom; }
    public function setAdresse(string $adresse): void { $this->adresse = $adresse; }
    public function setDescription(string $description): void { $this->description = $description; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setStatut(string $statut): void { $this->statut = $statut; }
    public function setNbEmplacements(int $count): void { $this->nbEmplacements = $count; }
    public function setNbDisponibles(int $count): void { $this->nbDisponibles = $count; }
    public function setNbOccupes(int $count): void { $this->nbOccupes = $count; }

    public static function fromArray(array $row): self
    {
        $market = new self();
        $market->setId((int) ($row['id'] ?? 0));
        $market->setNom((string) ($row['nom'] ?? ''));
        $market->setAdresse((string) ($row['adresse'] ?? ''));
        $market->setDescription((string) ($row['description'] ?? ''));
        $market->setCreatedAt((string) ($row['created_at'] ?? ''));
        $market->setStatut((string) ($row['statut'] ?? 'actif'));
        $market->setNbEmplacements((int) ($row['nb_emplacements'] ?? 0));
        $market->setNbDisponibles((int) ($row['nb_disponibles'] ?? 0));
        $market->setNbOccupes((int) ($row['nb_occupes'] ?? 0));
        return $market;
    }
}
