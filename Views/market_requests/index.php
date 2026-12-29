<section class="cf-section">
    <div class="cf-container">
        <div class="cf-page-head">
            <div>
                <h1 class="cf-page-title">Mes demandes</h1>
                <p class="cf-page-subtitle">Suivez l’état de vos demandes de réservation d’emplacements.</p>
            </div>
            <a class="cf-btn cf-btn--primary" href="<?= e(url('markets')) ?>">Découvrir les marchés</a>
        </div>

        <?php if ($requests === []): ?>
            <div class="cf-card">
                <p class="cf-card__title">Aucune demande pour le moment</p>
                <p class="cf-text-muted cf-mb-0">Consultez les emplacements disponibles et envoyez votre première demande.</p>
            </div>
        <?php else: ?>
            <div class="cf-card cf-card--flush">
                <div class="cf-table-wrap">
                    <table class="cf-table">
                        <thead>
                            <tr><th scope="col">Demande</th><th scope="col">Marché</th><th scope="col">Emplacement</th><th scope="col">Période</th><th scope="col">Créée le</th><th scope="col">Statut</th><th scope="col">Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $request): ?>
                                <?php
                                $statusLabels = ['en_attente' => 'En attente', 'acceptee' => 'Acceptée', 'rejetee' => 'Rejetée', 'annulee' => 'Annulée'];
                                $statusClasses = ['en_attente' => 'cf-badge--warning', 'acceptee' => 'cf-badge--success', 'rejetee' => 'cf-badge--danger', 'annulee' => 'cf-badge--neutral'];
                                ?>
                                <tr>
                                    <td><strong>#<?= $request->getId() ?></strong></td>
                                    <td><?= e($request->getMarketName()) ?></td>
                                    <td><?= e($request->getLocationNumber()) ?></td>
                                    <td>
                                        <?php if ($request->getStartDate() !== null && $request->getEndDate() !== null): ?>
                                            <?= e(fr_date($request->getStartDate())) ?> – <?= e(fr_date($request->getEndDate())) ?>
                                        <?php else: ?>
                                            Non renseignée
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e(fr_date($request->getCreatedAt(), true)) ?></td>
                                    <td><span class="cf-badge <?= $statusClasses[$request->getStatut()] ?? 'cf-badge--neutral' ?>"><?= e($statusLabels[$request->getStatut()] ?? $request->getStatut()) ?></span></td>
                                    <td><a class="cf-btn cf-btn--ghost cf-btn--sm" href="<?= e(url('market_request_show', ['id' => $request->getId()])) ?>">Consulter</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
