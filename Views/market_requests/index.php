<?php
$statusLabels = ['en_attente' => 'En attente', 'acceptee' => 'Acceptée', 'rejetee' => 'Rejetée', 'annulee' => 'Annulée'];
$statusClasses = ['en_attente' => 'cf-badge--warning', 'acceptee' => 'cf-badge--success', 'rejetee' => 'cf-badge--danger', 'annulee' => 'cf-badge--neutral'];
?>
<section class="cf-section cf-section--tight">
    <div class="cf-container cf-stack cf-market-request-list">
        <header class="cf-page-head cf-market-request-list__header">
            <div>
                <p class="cf-eyebrow">Espace citoyen · marchés municipaux</p>
                <h1 class="cf-page-title">Mes demandes de réservation</h1>
                <p class="cf-page-subtitle">Suivez l’état de vos demandes d’emplacements dans les marchés municipaux.</p>
            </div>
            <?php if ($requests !== []): ?>
                <a class="cf-btn cf-btn--primary" href="<?= e(url('markets')) ?>"><?= icon('pin', 'cf-icon cf-icon--sm') ?> Découvrir les marchés</a>
            <?php endif; ?>
        </header>

        <?php if ($requests === []): ?>
            <section class="cf-card cf-market-request-list__empty" role="status" aria-labelledby="market-request-list-empty-title">
                <span class="cf-icon-box cf-icon-box--navy cf-icon-box--lg"><?= icon('file', 'cf-icon cf-icon--lg') ?></span>
                <div>
                    <h2 id="market-request-list-empty-title">Aucune demande pour le moment</h2>
                    <p class="cf-text-muted">Consultez les emplacements disponibles et envoyez votre première demande.</p>
                    <a class="cf-btn cf-btn--primary" href="<?= e(url('markets')) ?>"><?= icon('pin', 'cf-icon cf-icon--sm') ?> Découvrir les marchés</a>
                </div>
            </section>
        <?php else: ?>
            <div class="cf-card cf-card--flush cf-market-request-list__card">
                <div class="cf-table-wrap">
                    <table class="cf-table cf-market-request-list__table">
                        <caption class="cf-sr-only">Mes demandes de réservation de marchés</caption>
                        <thead>
                            <tr>
                                <th scope="col">Demande</th>
                                <th scope="col">Marché</th>
                                <th scope="col">Emplacement</th>
                                <th scope="col">Créée le</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td><strong>#<?= (int) $request->getId() ?></strong></td>
                                    <td><?= e($request->getMarketName()) ?></td>
                                    <td><?= e($request->getLocationNumber()) ?></td>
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
