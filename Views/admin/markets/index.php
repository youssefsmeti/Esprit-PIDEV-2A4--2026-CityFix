<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <span aria-current="page">Marchés</span></nav>
        <h1>Gestion des marchés</h1>
        <p class="cf-text-muted cf-mb-0">Gérez les marchés municipaux et suivez leurs emplacements.</p>
    </div>
    <div class="cf-row">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_locations')) ?>">Gérer les emplacements</a>
        <a class="cf-btn cf-btn--primary" href="<?= e(url('admin_market_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Nouveau marché</a>
    </div>
</div>

<div class="cf-card cf-card--flush">
    <div class="cf-table-wrap">
        <table class="cf-table">
            <thead>
                <tr>
                    <th scope="col">Marché</th>
                    <th scope="col">Adresse</th>
                    <th scope="col">Emplacements</th>
                    <th scope="col">Disponibilités</th>
                    <th scope="col">Statut</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($markets === []): ?>
                    <tr><td colspan="6" class="cf-table__empty">Aucun marché enregistré.</td></tr>
                <?php endif; ?>
                <?php foreach ($markets as $market): ?>
                    <tr>
                        <td><strong><?= e($market->getNom()) ?></strong></td>
                        <td><?= e($market->getAdresse()) ?></td>
                        <td><?= $market->getNbEmplacements() ?></td>
                        <td><?= $market->getNbDisponibles() ?> disponible(s) · <?= $market->getNbOccupes() ?> occupé(s)</td>
                        <td><span class="cf-badge <?= $market->isActif() ? 'cf-badge--success' : 'cf-badge--neutral' ?>"><?= $market->isActif() ? 'Actif' : 'Inactif' ?></span></td>
                        <td>
                            <div class="cf-table__actions">
                                <a class="cf-btn cf-btn--ghost cf-btn--icon" href="<?= e(url('admin_market_show', ['id' => $market->getId()])) ?>" aria-label="Voir <?= e($market->getNom()) ?>" title="Voir"><?= icon('eye', 'cf-icon cf-icon--sm') ?></a>
                                <a class="cf-btn cf-btn--ghost cf-btn--icon" href="<?= e(url('admin_market_edit', ['id' => $market->getId()])) ?>" aria-label="Modifier <?= e($market->getNom()) ?>" title="Modifier"><?= icon('edit', 'cf-icon cf-icon--sm') ?></a>
                                <form method="post" action="<?= e(url('admin_market_delete')) ?>" class="cf-inline-form" data-confirm="Supprimer ce marché ? La suppression est impossible s’il contient encore des emplacements.">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $market->getId() ?>">
                                    <button type="submit" class="cf-btn cf-btn--ghost cf-btn--icon cf-action--delete" aria-label="Supprimer <?= e($market->getNom()) ?>" title="Supprimer"><?= icon('trash', 'cf-icon cf-icon--sm') ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
