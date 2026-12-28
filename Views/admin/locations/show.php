<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <a href="<?= e(url('admin_locations')) ?>">Emplacements</a> › <span aria-current="page">Détail</span></nav>
        <h1>Emplacement <?= e($location->getNumero()) ?></h1>
        <p class="cf-text-muted cf-mb-0"><?= e($location->getNomMarche()) ?></p>
    </div>
    <div class="cf-row">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_locations', ['id_marche' => $location->getIdMarche()])) ?>">Retour à la liste</a>
        <a class="cf-btn cf-btn--primary" href="<?= e(url('admin_location_edit', ['id' => $location->getId()])) ?>"><?= icon('edit', 'cf-icon cf-icon--sm') ?> Modifier</a>
    </div>
</div>

<section class="cf-card">
    <h2 class="cf-card__title">Informations de l’emplacement</h2>
    <dl class="cf-dl">
        <div><dt>Numéro</dt><dd><?= e($location->getNumero()) ?></dd></div>
        <div><dt>Marché</dt><dd><a href="<?= e(url('admin_market_show', ['id' => $location->getIdMarche()])) ?>"><?= e($location->getNomMarche()) ?></a></dd></div>
        <div><dt>Superficie</dt><dd><?= e($location->getSuperficie()) ?> m²</dd></div>
        <div><dt>Prix</dt><dd><?= e(number_format((float) $location->getPrix(), 2, ',', ' ')) ?> TND</dd></div>
        <div><dt>Disponibilité</dt><dd><span class="cf-badge <?= $location->isDisponible() ? 'cf-badge--success' : 'cf-badge--warning' ?>"><?= $location->isDisponible() ? 'Disponible' : 'Occupé' ?></span></dd></div>
    </dl>
    <div class="cf-detail-actions">
        <form method="post" action="<?= e(url('admin_location_delete')) ?>" data-confirm="Supprimer définitivement cet emplacement ?">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= $location->getId() ?>">
            <button type="submit" class="cf-btn cf-btn--danger-outline"><?= icon('trash', 'cf-icon cf-icon--sm') ?> Supprimer</button>
        </form>
    </div>
</section>
