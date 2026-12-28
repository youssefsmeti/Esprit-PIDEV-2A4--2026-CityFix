<?php
declare(strict_types=1);

class LocationModel
{
    private int $id = 0;
    private string $numero = '';
    private string $superficie = '0.00';
    private string $prix = '0.00';
    private string $disponibilite = 'disponible';
    private int $idMarche = 0;
    private string $nomMarche = '';

    public function getId(): int { return $this->id; }
    public function getNumero(): string { return $this->numero; }
    public function getSuperficie(): string { return $this->superficie; }
    public function getPrix(): string { return $this->prix; }
    public function getDisponibilite(): string { return $this->disponibilite; }
    public function getIdMarche(): int { return $this->idMarche; }
    public function getNomMarche(): string { return $this->nomMarche; }
    public function isDisponible(): bool { return $this->disponibilite === 'disponible'; }

    public function setId(int $id): void { $this->id = $id; }
    public function setNumero(string $numero): void { $this->numero = $numero; }
    public function setSuperficie(string $superficie): void { $this->superficie = $superficie; }
    public function setPrix(string $prix): void { $this->prix = $prix; }
    public function setDisponibilite(string $disponibilite): void { $this->disponibilite = $disponibilite; }
    public function setIdMarche(int $idMarche): void { $this->idMarche = $idMarche; }
    public function setNomMarche(string $nomMarche): void { $this->nomMarche = $nomMarche; }

    public static function fromArray(array $row): self
    {
        $location = new self();
        $location->setId((int) ($row['id'] ?? 0));
        $location->setNumero((string) ($row['numero'] ?? ''));
        $location->setSuperficie((string) ($row['superficie'] ?? '0.00'));
        $location->setPrix((string) ($row['prix'] ?? '0.00'));
        $location->setDisponibilite((string) ($row['disponibilite'] ?? 'disponible'));
        $location->setIdMarche((int) ($row['id_marche'] ?? 0));
        $location->setNomMarche((string) ($row['nom_marche'] ?? ''));
        return $location;
    }
}
