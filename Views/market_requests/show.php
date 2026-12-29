<?php
$statusLabels = ['en_attente' => 'En attente', 'acceptee' => 'Acceptée', 'rejetee' => 'Rejetée', 'annulee' => 'Annulée'];
$statusClasses = ['en_attente' => 'cf-badge--warning', 'acceptee' => 'cf-badge--success', 'rejetee' => 'cf-badge--danger', 'annulee' => 'cf-badge--neutral'];
?>
<section class="cf-section">
    <div class="cf-container cf-container--narrow">
        <div class="cf-page-head">
            <div>
                <a class="cf-text-sm" href="<?= e(url('market_requests')) ?>">← Mes demandes</a>
                <h1 class="cf-page-title">Demande #<?= $request->getId() ?></h1>
                <p class="cf-page-subtitle"><?= e($request->getMarketName()) ?> — emplacement <?= e($request->getLocationNumber()) ?></p>
            </div>
            <span class="cf-badge <?= $statusClasses[$request->getStatut()] ?? 'cf-badge--neutral' ?>"><?= e($statusLabels[$request->getStatut()] ?? $request->getStatut()) ?></span>
        </div>

        <section class="cf-card">
            <h2 class="cf-card__title">Détails de la demande</h2>
            <dl class="cf-dl">
                <div><dt>Emplacement</dt><dd><?= e($request->getMarketName()) ?> · <?= e($request->getLocationNumber()) ?></dd></div>
                <div><dt>Superficie</dt><dd><?= e($request->getLocationArea()) ?> m²</dd></div>
                <div><dt>Tarif</dt><dd><?= e(number_format((float) $request->getLocationPrice(), 2, ',', ' ')) ?> TND</dd></div>
                <div><dt>Période demandée</dt><dd>
                    <?php if ($request->getStartDate() !== null && $request->getEndDate() !== null): ?>
                        Du <?= e(fr_date($request->getStartDate())) ?> au <?= e(fr_date($request->getEndDate())) ?> inclus
                    <?php else: ?>
                        Non renseignée (ancienne demande)
                    <?php endif; ?>
                </dd></div>
                <div><dt>Créée le</dt><dd><?= e(fr_date($request->getCreatedAt(), true)) ?></dd></div>
                <div><dt>Message</dt><dd><?= nl2br(e($request->getMessage())) ?></dd></div>
                <?php if ($request->getMotifRejet() !== null): ?><div><dt>Motif du rejet</dt><dd><?= nl2br(e($request->getMotifRejet())) ?></dd></div><?php endif; ?>
                <?php if ($request->getProcessedAt() !== null): ?>
                    <div><dt>Traitée le</dt><dd><?= e(fr_date($request->getProcessedAt(), true)) ?></dd></div>
                    <div><dt>Traitée par</dt><dd><?= e($request->getProcessorName() !== '' ? $request->getProcessorName() : 'Compte indisponible') ?></dd></div>
                <?php endif; ?>
            </dl>
            <?php if ($conflicts !== []): ?>
                <div class="cf-alert cf-alert--warning" role="status">
                    Des demandes couvrent une période qui recoupe celle-ci. Les demandes en attente sont signalées comme potentiellement conflictuelles ; la décision appartient à l’agent.
                </div>
            <?php endif; ?>
            <?php if ($request->isPending()): ?>
                <div class="cf-detail-actions">
                    <a class="cf-btn cf-btn--outline" href="<?= e(url('market_request_edit', ['id' => $request->getId()])) ?>">Modifier</a>
                    <form method="post" action="<?= e(url('market_request_cancel')) ?>" data-confirm="Annuler cette demande de réservation ?">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $request->getId() ?>">
                        <button type="submit" class="cf-btn cf-btn--danger-outline">Annuler la demande</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <section class="cf-card">
            <h2 class="cf-card__title">Historique du statut</h2>
            <?php if ($history === []): ?>
                <p class="cf-text-muted cf-mb-0">Aucun événement d’historique.</p>
            <?php else: ?>
                <ol class="cf-request-history">
                    <?php foreach ($history as $event): ?>
                        <?php $labels = ['en_attente' => 'Demande envoyée', 'acceptee' => 'Demande acceptée', 'rejetee' => 'Demande rejetée', 'annulee' => 'Demande annulée']; ?>
                        <li>
                            <strong><?= e($labels[$event['statut']] ?? $event['statut']) ?></strong>
                            <span><?= e(fr_date((string) $event['created_at'], true)) ?></span>
                            <span><?= e(trim((string) ($event['actor_first_name'] ?? '') . ' ' . (string) ($event['actor_last_name'] ?? '')) ?: 'Compte indisponible') ?></span>
                            <?php if (!empty($event['motif'])): ?><p><?= nl2br(e($event['motif'])) ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>
</section>
