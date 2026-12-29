<?php
declare(strict_types=1);

require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/../Models/MarketModel.php';
require_once __DIR__ . '/../Models/LocationModel.php';

class MarketController extends Controller
{
    private const STATUTS = ['actif', 'inactif'];

    public function frontIndex(): void
    {
        $markets = array_map(
            [MarketModel::class, 'fromArray'],
            $this->fetchMarkets(true)
        );

        $this->render('markets', [
            'title' => 'Marchés municipaux — ' . APP_NAME,
            'currentPage' => 'markets',
            'markets' => $markets,
        ]);
    }

    public function frontShow(): void
    {
        $market = $this->findMarket($this->intParam('id', $_GET), true);
        if ($market === null) {
            Controller::renderError(404);
        }

        $stmt = $this->db->prepare(
            'SELECT * FROM market_locations WHERE id_marche = :id ORDER BY numero'
        );
        $stmt->execute(['id' => (int) $market['id']]);
        $periodStmt = $this->db->prepare(
            "SELECT r.location_id, r.start_date, r.end_date
               FROM market_requests r
               JOIN market_locations l ON l.id = r.location_id
              WHERE l.id_marche = :id
                AND r.statut = 'acceptee'
           ORDER BY r.location_id, r.start_date, r.end_date, r.id"
        );
        $periodStmt->execute(['id' => (int) $market['id']]);

        $reservationPeriods = [];
        foreach ($periodStmt->fetchAll() as $period) {
            $reservationPeriods[(int) $period['location_id']][] = [
                'start_date' => $period['start_date'] === null ? null : (string) $period['start_date'],
                'end_date' => $period['end_date'] === null ? null : (string) $period['end_date'],
            ];
        }

        $this->render('market', [
            'title' => $market['nom'] . ' — ' . APP_NAME,
            'currentPage' => 'markets',
            'market' => MarketModel::fromArray($market),
            'locations' => array_map([LocationModel::class, 'fromArray'], $stmt->fetchAll()),
            'reservationPeriods' => $reservationPeriods,
        ]);
    }

    public function index(): void
    {
        $this->requireMarketPermission();
        $markets = array_map(
            [MarketModel::class, 'fromArray'],
            $this->fetchMarkets(false)
        );

        $this->render('admin/markets/index', [
            'title' => 'Gestion des marchés — ' . APP_NAME,
            'currentPage' => 'markets',
            'markets' => $markets,
        ], 'layout_admin');
    }

    public function show(): void
    {
        $this->requireMarketPermission();
        $market = $this->findMarket($this->intParam('id', $_GET), false);
        if ($market === null) {
            Controller::renderError(404);
        }

        $stmt = $this->db->prepare(
            'SELECT * FROM market_locations WHERE id_marche = :id ORDER BY numero'
        );
        $stmt->execute(['id' => (int) $market['id']]);

        $this->render('admin/markets/show', [
            'title' => $market['nom'] . ' — Back Office ' . APP_NAME,
            'currentPage' => 'markets',
            'market' => MarketModel::fromArray($market),
            'locations' => array_map([LocationModel::class, 'fromArray'], $stmt->fetchAll()),
        ], 'layout_admin');
    }

    public function create(array $errors = [], array $old = []): void
    {
        $this->requireMarketPermission();
        $this->render('admin/markets/form', [
            'title' => 'Nouveau marché — ' . APP_NAME,
            'currentPage' => 'markets',
            'market' => new MarketModel(),
            'errors' => $errors,
            'old' => $old + ['statut' => 'actif'],
            'isEdit' => false,
        ], 'layout_admin');
    }

    public function store(): void
    {
        $this->requirePost();
        $this->requireMarketPermission();
        $this->checkCsrfOrRedirect('admin_market_create');

        [$data, $errors] = $this->validateMarket($_POST);
        if ($errors !== []) {
            $this->create($errors, $data);
            return;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO markets (nom, adresse, description, statut)
             VALUES (:nom, :adresse, :description, :statut)'
        );
        $stmt->execute($data);

        $this->flash('success', 'Marché créé avec succès.');
        $this->redirect('admin_markets');
    }

    public function edit(array $errors = [], array $old = []): void
    {
        $this->requireMarketPermission();
        $id = $this->intParam('id', $old ?: $_GET);
        $market = $this->findMarket($id, false);
        if ($market === null) {
            Controller::renderError(404);
        }

        $this->render('admin/markets/form', [
            'title' => 'Modifier un marché — ' . APP_NAME,
            'currentPage' => 'markets',
            'market' => MarketModel::fromArray($market),
            'errors' => $errors,
            'old' => $old ?: $market,
            'isEdit' => true,
        ], 'layout_admin');
    }

    public function update(): void
    {
        $this->requirePost();
        $this->requireMarketPermission();
        $id = $this->intParam('id', $_POST);
        $this->checkCsrfOrRedirect('admin_market_edit', ['id' => $id]);

        if ($this->findMarket($id, false) === null) {
            Controller::renderError(404);
        }
        [$data, $errors] = $this->validateMarket($_POST);
        if ($errors !== []) {
            $this->edit($errors, $data + ['id' => $id]);
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE markets SET nom = :nom, adresse = :adresse,
                    description = :description, statut = :statut
              WHERE id = :id'
        );
        $stmt->execute($data + ['id' => $id]);

        $this->flash('success', 'Marché mis à jour avec succès.');
        $this->redirect('admin_market_show', ['id' => $id]);
    }

    public function delete(): void
    {
        $this->requirePost();
        $this->requireMarketPermission();
        $this->checkCsrfOrRedirect('admin_markets');

        $id = $this->intParam('id', $_POST);
        if ($this->findMarket($id, false) === null) {
            Controller::renderError(404);
        }

        $count = $this->db->prepare(
            'SELECT COUNT(*) FROM market_locations WHERE id_marche = :id'
        );
        $count->execute(['id' => $id]);
        if ((int) $count->fetchColumn() > 0) {
            $this->flash('error', 'Ce marché ne peut pas être supprimé tant qu’il contient des emplacements.');
            $this->redirect('admin_market_show', ['id' => $id]);
        }

        try {
            $stmt = $this->db->prepare('DELETE FROM markets WHERE id = :id');
            $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1451) {
                $this->flash('error', 'Ce marché ne peut pas être supprimé tant qu’il contient des emplacements.');
                $this->redirect('admin_market_show', ['id' => $id]);
            }
            throw $e;
        }

        $this->flash('success', 'Marché supprimé.');
        $this->redirect('admin_markets');
    }

    private function requireMarketPermission(): void
    {
        AuthController::requirePermission('backoffice.access', 'markets.manage');
    }

    private function fetchMarkets(bool $activeOnly): array
    {
        $where = $activeOnly ? "WHERE m.statut = 'actif'" : '';
        return $this->db->query(
            "SELECT m.*,
                    COUNT(l.id) AS nb_emplacements,
                    COALESCE(SUM(l.disponibilite = 'disponible'), 0) AS nb_disponibles,
                    COALESCE(SUM(l.disponibilite = 'occupe'), 0) AS nb_occupes
               FROM markets m
          LEFT JOIN market_locations l ON l.id_marche = m.id
                    $where
           GROUP BY m.id
           ORDER BY m.nom"
        )->fetchAll();
    }

    private function findMarket(int $id, bool $activeOnly): ?array
    {
        if ($id < 1) {
            return null;
        }
        $activeClause = $activeOnly ? " AND m.statut = 'actif'" : '';
        $stmt = $this->db->prepare(
            "SELECT m.*,
                    COUNT(l.id) AS nb_emplacements,
                    COALESCE(SUM(l.disponibilite = 'disponible'), 0) AS nb_disponibles,
                    COALESCE(SUM(l.disponibilite = 'occupe'), 0) AS nb_occupes
               FROM markets m
          LEFT JOIN market_locations l ON l.id_marche = m.id
              WHERE m.id = :id $activeClause
           GROUP BY m.id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function validateMarket(array $post): array
    {
        $data = [
            'nom' => trim((string) ($post['nom'] ?? '')),
            'adresse' => trim((string) ($post['adresse'] ?? '')),
            'description' => trim((string) ($post['description'] ?? '')),
            'statut' => (string) ($post['statut'] ?? ''),
        ];
        $errors = [];

        if (mb_strlen($data['nom'], 'UTF-8') < 2 || mb_strlen($data['nom'], 'UTF-8') > 100
            || !preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N}\\s'’.,()&-]*$/u", $data['nom'])) {
            $errors['nom'] = 'Saisissez un nom valide de 2 à 100 caractères.';
        }
        if ($data['adresse'] === '' || mb_strlen($data['adresse'], 'UTF-8') > 255) {
            $errors['adresse'] = 'L’adresse est obligatoire et ne peut dépasser 255 caractères.';
        }
        if ($data['description'] === '') {
            $errors['description'] = 'La description est obligatoire.';
        } elseif (strlen($data['description']) > 60000) {
            $errors['description'] = 'La description est trop longue.';
        }
        if (!in_array($data['statut'], self::STATUTS, true)) {
            $errors['statut'] = 'Le statut sélectionné est invalide.';
        }

        return [$data, $errors];
    }
}
