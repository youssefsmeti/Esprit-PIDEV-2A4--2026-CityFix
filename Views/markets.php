<section class="cf-section cf-section--tight">
    <div class="cf-container cf-market-catalog">
        <header class="cf-page-head cf-market-catalog__header">
            <div>
                <p class="cf-eyebrow">Vie locale · emplacements commerciaux</p>
                <h1 class="cf-page-title">Marchés municipaux</h1>
                <p class="cf-page-subtitle">Découvrez les marchés et les emplacements commerciaux de votre commune.</p>
            </div>
        </header>

        <?php if ($markets === []): ?>
            <section class="cf-card cf-market-catalog__empty" role="status" aria-labelledby="market-catalog-empty-title">
                <span class="cf-icon-box cf-icon-box--navy cf-icon-box--lg"><?= icon('building', 'cf-icon cf-icon--lg') ?></span>
                <div>
                    <h2 id="market-catalog-empty-title">Aucun marché actif disponible</h2>
                    <p class="cf-text-muted">Les informations des marchés actifs apparaîtront ici lorsqu’elles seront publiées.</p>
                    <a class="cf-btn cf-btn--outline" href="<?= e(url('home')) ?>"><?= icon('home', 'cf-icon cf-icon--sm') ?> Retour à l’accueil</a>
                </div>
            </section>
        <?php else: ?>
            <div class="cf-grid cf-market-catalog__grid">
                <?php foreach ($markets as $market): ?>
                    <?php $locationCount = $market->getNbEmplacements(); ?>
                    <article class="cf-card cf-card--hover cf-market-card">
                        <div class="cf-market-card__head">
                            <span class="cf-icon-box cf-icon-box--navy"><?= icon('building') ?></span>
                            <?php if ($locationCount === 0): ?>
                                <span class="cf-badge cf-badge--neutral">Aucun emplacement</span>
                            <?php elseif ($market->isComplet()): ?>
                                <span class="cf-badge cf-badge--warning">Complet</span>
                            <?php else: ?>
                                <span class="cf-badge cf-badge--success">Disponible</span>
                            <?php endif; ?>
                        </div>
                        <div class="cf-market-card__body">
                            <h2><?= e($market->getNom()) ?></h2>
                            <p class="cf-market-card__address"><?= icon('pin', 'cf-icon cf-icon--sm') ?> <span><?= e($market->getAdresse()) ?></span></p>
                            <?php if ($market->getDescription() !== ''): ?>
                                <p class="cf-market-card__description"><?= nl2br(e($market->getDescription())) ?></p>
                            <?php endif; ?>
                        </div>
                        <dl class="cf-market-card__stats" aria-label="Emplacements du marché">
                            <div><dt>Total</dt><dd><?= (int) $market->getNbEmplacements() ?></dd></div>
                            <div><dt>Disponibles</dt><dd><?= (int) $market->getNbDisponibles() ?></dd></div>
                            <div><dt>Occupés</dt><dd><?= (int) $market->getNbOccupes() ?></dd></div>
                        </dl>
                        <a class="cf-btn cf-btn--primary cf-market-card__action" href="<?= e(url('market_show', ['id' => $market->getId()])) ?>" aria-label="Consulter le marché <?= e($market->getNom()) ?>">
                            Consulter le marché
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
