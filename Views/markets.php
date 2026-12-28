<section class="cf-section">
    <div class="cf-container">
        <div class="cf-page-head">
            <div>
                <h1 class="cf-page-title">Marchés municipaux</h1>
                <p class="cf-page-subtitle">Découvrez les marchés et les emplacements commerciaux de votre commune.</p>
            </div>
        </div>

        <?php if ($markets === []): ?>
            <div class="cf-card">
                <p class="cf-card__title">Aucun marché disponible</p>
                <p class="cf-text-muted cf-mb-0">Les informations seront publiées ici prochainement.</p>
            </div>
        <?php else: ?>
            <div class="cf-grid">
                <?php foreach ($markets as $market): ?>
                    <article class="cf-card cf-card--hover" style="display:flex; flex-direction:column; gap:1rem;">
                        <div>
                            <div class="cf-card__header">
                                <h2 class="cf-card__title"><?= e($market->getNom()) ?></h2>
                                <?php if ($market->getNbEmplacements() === 0): ?>
                                    <span class="cf-badge cf-badge--neutral">Aucun emplacement</span>
                                <?php elseif ($market->isComplet()): ?>
                                    <span class="cf-badge cf-badge--warning">Complet</span>
                                <?php else: ?>
                                    <span class="cf-badge cf-badge--success">Disponible</span>
                                <?php endif; ?>
                            </div>
                            <p class="cf-text-muted"><strong>Adresse :</strong> <?= e($market->getAdresse()) ?></p>
                            <p><?= nl2br(e($market->getDescription())) ?></p>
                            <p class="cf-text-muted">
                                <?= $market->getNbEmplacements() ?> emplacement(s) ·
                                <?= $market->getNbDisponibles() ?> disponible(s) ·
                                <?= $market->getNbOccupes() ?> occupé(s)
                            </p>
                        </div>
                        <a class="cf-btn cf-btn--primary" href="<?= e(url('market_show', ['id' => $market->getId()])) ?>">
                            Consulter le marché
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
