<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <a href="<?= e(url('admin_markets')) ?>">Marchés</a> › <span aria-current="page">Détail</span></nav>
        <h1><?= e($market->getNom()) ?></h1>
        <p class="cf-text-muted cf-mb-0"><?= e($market->getAdresse()) ?></p>
    </div>
    <div class="cf-row">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_markets')) ?>">Retour à la liste</a>
        <a class="cf-btn cf-btn--primary" href="<?= e(url('admin_market_edit', ['id' => $market->getId()])) ?>"><?= icon('edit', 'cf-icon cf-icon--sm') ?> Modifier</a>
    </div>
</div>

<section class="cf-card">
    <div class="cf-dl">
        <div><dt>Statut</dt><dd><span class="cf-badge <?= $market->isActif() ? 'cf-badge--success' : 'cf-badge--neutral' ?>"><?= $market->isActif() ? 'Actif' : 'Inactif' ?></span></dd></div>
        <div><dt>Créé le</dt><dd><?= e(fr_date($market->getCreatedAt(), true)) ?></dd></div>
        <div><dt>Emplacements</dt><dd><?= $market->getNbEmplacements() ?></dd></div>
        <div><dt>Disponibilité</dt><dd><?= $market->getNbDisponibles() ?> disponible(s), <?= $market->getNbOccupes() ?> occupé(s)</dd></div>
    </div>
    <h2 class="cf-card__title cf-mt-6">Description</h2>
    <p><?= nl2br(e($market->getDescription())) ?></p>
    <div class="cf-detail-actions">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_location_create', ['id_marche' => $market->getId()])) ?>">Ajouter un emplacement</a>
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_locations', ['id_marche' => $market->getId()])) ?>">Voir les emplacements</a>
        <?php if ($market->getNbEmplacements() === 0): ?>
            <form method="post" action="<?= e(url('admin_market_delete')) ?>" data-confirm="Supprimer définitivement ce marché ?">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $market->getId() ?>">
                <button type="submit" class="cf-btn cf-btn--danger-outline"><?= icon('trash', 'cf-icon cf-icon--sm') ?> Supprimer</button>
            </form>
        <?php else: ?>
            <span class="cf-text-sm cf-text-muted">Supprimez ou réaffectez les emplacements avant de supprimer ce marché.</span>
        <?php endif; ?>
    </div>
</section>

<section class="cf-card cf-card--flush">
    <div class="cf-card__header cf-card__header--padded">
        <h2 class="cf-card__title">Emplacements du marché</h2>
    </div>
    <div class="cf-table-wrap">
        <table class="cf-table">
            <thead><tr><th scope="col">Numéro</th><th scope="col">Superficie</th><th scope="col">Prix</th><th scope="col">Disponibilité</th><th scope="col">Action</th></tr></thead>
            <tbody>
                <?php if ($locations === []): ?><tr><td colspan="5" class="cf-table__empty">Aucun emplacement.</td></tr><?php endif; ?>
                <?php foreach ($locations as $location): ?>
                    <tr>
                        <td><strong><?= e($location->getNumero()) ?></strong></td>
                        <td><?= e($location->getSuperficie()) ?> m²</td>
                        <td><?= e(number_format((float) $location->getPrix(), 2, ',', ' ')) ?> TND</td>
                        <td><span class="cf-badge <?= $location->isDisponible() ? 'cf-badge--success' : 'cf-badge--warning' ?>"><?= $location->isDisponible() ? 'Disponible' : 'Occupé' ?></span></td>
                        <td><a class="cf-btn cf-btn--ghost cf-btn--sm" href="<?= e(url('admin_location_show', ['id' => $location->getId()])) ?>">Détail</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
