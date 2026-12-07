<section class="cf-section">
    <div class="cf-container">
        <div class="cf-page-head">
            <div>
                <a class="cf-text-sm" href="<?= e(url('markets')) ?>">← Tous les marchés</a>
                <h1 class="cf-page-title"><?= e($market->getNom()) ?></h1>
                <p class="cf-page-subtitle"><?= e($market->getAdresse()) ?></p>
            </div>
            <?php if ($market->getNbEmplacements() === 0): ?>
                <span class="cf-badge cf-badge--neutral">Aucun emplacement</span>
            <?php elseif ($market->isComplet()): ?>
                <span class="cf-badge cf-badge--warning">Complet</span>
            <?php else: ?>
                <span class="cf-badge cf-badge--success">Disponible</span>
            <?php endif; ?>
        </div>

        <div class="cf-card">
            <p><?= nl2br(e($market->getDescription())) ?></p>
            <p class="cf-text-muted">
                <?= $market->getNbEmplacements() ?> emplacement(s) ·
                <?= $market->getNbDisponibles() ?> disponible(s) ·
                <?= $market->getNbOccupes() ?> occupé(s)
            </p>
        </div>

        <h2 style="margin-top:1.5rem;">Emplacements commerciaux</h2>
        <?php if ($locations === []): ?>
            <div class="cf-card"><p class="cf-mb-0">Aucun emplacement n’est enregistré pour ce marché.</p></div>
        <?php else: ?>
            <div class="cf-card cf-card--flush">
                <div class="cf-table-wrap">
                    <table class="cf-table">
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
                                    <td><?= e($location->getSuperficie()) ?> m²</td>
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
