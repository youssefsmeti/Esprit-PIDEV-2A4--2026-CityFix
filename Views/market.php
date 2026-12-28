<section class="cf-section cf-market-detail">
    <div class="cf-container cf-market-detail__container">
        <div class="cf-page-head cf-market-detail__head">
            <div>
                <a class="cf-text-sm cf-market-back" href="<?= e(url('markets')) ?>"><?= icon('arrow-left', 'cf-icon cf-icon--sm') ?> Tous les marchés</a>
                <div class="cf-market-detail__title">
                    <h1 class="cf-page-title"><?= e($market->getNom()) ?></h1>
                    <?php if ($market->getNbEmplacements() === 0): ?>
                        <span class="cf-badge cf-badge--neutral">Aucun emplacement</span>
                    <?php elseif ($market->isComplet()): ?>
                        <span class="cf-badge cf-badge--warning">Complet</span>
                    <?php else: ?>
                        <span class="cf-badge cf-badge--success">Disponible</span>
                    <?php endif; ?>
                </div>
                <p class="cf-page-subtitle"><?= e($market->getAdresse()) ?></p>
            </div>
        </div>

        <div class="cf-card cf-market-description">
            <span class="cf-eyebrow">À propos du marché</span>
            <p class="cf-mb-0"><?= nl2br(e($market->getDescription())) ?></p>
        </div>

        <div class="cf-market-stats" aria-label="Disponibilité des emplacements">
            <article class="cf-card cf-market-stat cf-market-stat--total">
                <span class="cf-icon-box cf-icon-box--navy" aria-hidden="true"><?= icon('grid') ?></span>
                <div><span class="cf-market-stat__label">Emplacements au total</span><strong><?= $market->getNbEmplacements() ?></strong></div>
            </article>
            <article class="cf-card cf-market-stat cf-market-stat--available">
                <span class="cf-icon-box cf-icon-box--green" aria-hidden="true"><?= icon('check-circle') ?></span>
                <div><span class="cf-market-stat__label">Disponibles</span><strong><?= $market->getNbDisponibles() ?></strong></div>
            </article>
            <article class="cf-card cf-market-stat cf-market-stat--occupied">
                <span class="cf-icon-box cf-icon-box--amber" aria-hidden="true"><?= icon('pin') ?></span>
                <div><span class="cf-market-stat__label">Occupés</span><strong><?= $market->getNbOccupes() ?></strong></div>
            </article>
        </div>

        <div class="cf-market-section-heading">
            <div>
                <span class="cf-eyebrow">Offre commerciale</span>
                <h2>Emplacements commerciaux</h2>
            </div>
            <span class="cf-market-section-heading__count"><?= $market->getNbEmplacements() ?> emplacement(s)</span>
        </div>
        <?php if ($locations === []): ?>
            <div class="cf-card cf-empty-state cf-market-empty" role="status">
                <span class="cf-icon-box cf-icon-box--navy" aria-hidden="true"><?= icon('info') ?></span>
                <div class="cf-empty-state__content">
                    <h2>Aucun emplacement pour le moment</h2>
                    <p>Les emplacements de ce marché seront affichés ici lorsqu’ils seront publiés.</p>
                    <a class="cf-btn cf-btn--outline cf-market-empty__action" href="<?= e(url('markets')) ?>">Retour aux marchés</a>
                </div>
            </div>
        <?php else: ?>
            <div class="cf-card cf-card--flush cf-market-table-card">
                <div class="cf-table-wrap">
                    <table class="cf-table">
                        <caption class="cf-sr-only">Emplacements commerciaux de <?= e($market->getNom()) ?></caption>
                        <thead>
                            <tr>
                                <th scope="col">Numéro</th>
                                <th scope="col">Superficie</th>
                                <th scope="col">Prix</th>
                                <th scope="col">Disponibilité</th>
                                <?php if ($authUser !== null && $authUser->getRoleNom() === 'citoyen'): ?><th scope="col">Demande</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($locations as $location): ?>
                                <tr>
                                    <td><strong><?= e($location->getNumero()) ?></strong></td>
                                    <td><?= e(number_format((float) $location->getSuperficie(), 2, ',', ' ')) ?> m²</td>
                                    <td><?= e(number_format((float) $location->getPrix(), 2, ',', ' ')) ?> TND</td>
                                    <td>
                                        <span class="cf-badge <?= $location->isDisponible() ? 'cf-badge--success' : 'cf-badge--warning' ?>">
                                            <?= $location->isDisponible() ? 'Disponible' : 'Occupé' ?>
                                        </span>
                                    </td>
                                    <?php if ($authUser !== null && $authUser->getRoleNom() === 'citoyen'): ?>
                                        <td>
                                            <?php if ($location->isDisponible()): ?>
                                                <a class="cf-btn cf-btn--primary cf-btn--sm" href="<?= e(url('market_request_create', ['id' => $location->getId()])) ?>">Demander cet emplacement</a>
                                            <?php else: ?>
                                                <span class="cf-text-muted">Indisponible</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
