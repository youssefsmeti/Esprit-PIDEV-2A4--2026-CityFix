<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <span aria-current="page">Emplacements</span></nav>
        <h1>Gestion des emplacements</h1>
        <p class="cf-text-muted cf-mb-0">Consultez et gérez les emplacements commerciaux.</p>
    </div>
    <a class="cf-btn cf-btn--primary" href="<?= e(url('admin_location_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Nouvel emplacement</a>
</div>

<form class="cf-card cf-filters" method="get" action="index.php" aria-label="Filtrer les emplacements">
    <input type="hidden" name="action" value="admin_locations">
    <label class="cf-sr-only" for="f-marche">Filtrer par marché</label>
    <select class="cf-select" id="f-marche" name="id_marche">
        <option value="">Tous les marchés</option>
        <?php foreach ($markets as $market): ?>
            <option value="<?= (int) $market['id'] ?>" <?= $filters['id_marche'] === (int) $market['id'] ? 'selected' : '' ?>><?= e($market['nom']) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="cf-sr-only" for="f-disponibilite">Filtrer par disponibilité</label>
    <select class="cf-select" id="f-disponibilite" name="disponibilite">
        <option value="">Toutes les disponibilités</option>
        <option value="disponible" <?= $filters['disponibilite'] === 'disponible' ? 'selected' : '' ?>>Disponible</option>
        <option value="occupe" <?= $filters['disponibilite'] === 'occupe' ? 'selected' : '' ?>>Occupé</option>
    </select>
    <button type="submit" class="cf-btn cf-btn--secondary">Filtrer</button>
    <a class="cf-btn cf-btn--ghost" href="<?= e(url('admin_locations')) ?>">Réinitialiser</a>
</form>

<div class="cf-card cf-card--flush">
    <div class="cf-table-wrap">
        <table class="cf-table">
            <thead><tr><th scope="col">Numéro</th><th scope="col">Marché</th><th scope="col">Superficie</th><th scope="col">Prix</th><th scope="col">Disponibilité</th><th scope="col">Actions</th></tr></thead>
            <tbody>
                <?php if ($locations === []): ?><tr><td colspan="6" class="cf-table__empty">Aucun emplacement ne correspond à ces critères.</td></tr><?php endif; ?>
                <?php foreach ($locations as $location): ?>
                    <tr>
                        <td><strong><?= e($location->getNumero()) ?></strong></td>
                        <td><?= e($location->getNomMarche()) ?></td>
                        <td><?= e($location->getSuperficie()) ?> m²</td>
                        <td><?= e(number_format((float) $location->getPrix(), 2, ',', ' ')) ?> TND</td>
                        <td><span class="cf-badge <?= $location->isDisponible() ? 'cf-badge--success' : 'cf-badge--warning' ?>"><?= $location->isDisponible() ? 'Disponible' : 'Occupé' ?></span></td>
                        <td>
                            <div class="cf-table__actions">
                                <a class="cf-btn cf-btn--ghost cf-btn--icon" href="<?= e(url('admin_location_show', ['id' => $location->getId()])) ?>" aria-label="Voir l’emplacement <?= e($location->getNumero()) ?>" title="Voir"><?= icon('eye', 'cf-icon cf-icon--sm') ?></a>
                                <a class="cf-btn cf-btn--ghost cf-btn--icon" href="<?= e(url('admin_location_edit', ['id' => $location->getId()])) ?>" aria-label="Modifier l’emplacement <?= e($location->getNumero()) ?>" title="Modifier"><?= icon('edit', 'cf-icon cf-icon--sm') ?></a>
                                <form method="post" action="<?= e(url('admin_location_delete')) ?>" class="cf-inline-form" data-confirm="Supprimer cet emplacement ?">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $location->getId() ?>">
                                    <button type="submit" class="cf-btn cf-btn--ghost cf-btn--icon cf-action--delete" aria-label="Supprimer l’emplacement <?= e($location->getNumero()) ?>" title="Supprimer"><?= icon('trash', 'cf-icon cf-icon--sm') ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
