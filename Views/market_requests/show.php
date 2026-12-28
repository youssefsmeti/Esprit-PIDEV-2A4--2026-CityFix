<?php
$statusLabels = ['en_attente' => 'En attente', 'acceptee' => 'Acceptée', 'rejetee' => 'Rejetée', 'annulee' => 'Annulée'];
$statusClasses = ['en_attente' => 'cf-badge--warning', 'acceptee' => 'cf-badge--success', 'rejetee' => 'cf-badge--danger', 'annulee' => 'cf-badge--neutral'];
$historyLabels = ['en_attente' => 'Demande envoyée', 'acceptee' => 'Demande acceptée', 'rejetee' => 'Demande rejetée', 'annulee' => 'Demande annulée'];
?>
<section class="cf-section cf-section--tight">
    <div class="cf-container cf-request">
        <header class="cf-page-head cf-request__header cf-market-request-detail__header">
            <div class="cf-request__heading">
                <nav class="cf-breadcrumb" aria-label="Fil d’Ariane">
                    <a href="<?= e(url('market_requests')) ?>">Mes demandes</a>
                    <span class="cf-request__breadcrumb-separator" aria-hidden="true">/</span>
                    <span aria-current="page">Demande #<?= (int) $request->getId() ?></span>
                </nav>
                <p class="cf-eyebrow cf-request__eyebrow">Suivi de votre demande</p>
                <h1>Demande #<?= (int) $request->getId() ?></h1>
                <p class="cf-page-subtitle"><?= e($request->getMarketName()) ?> — emplacement <?= e($request->getLocationNumber()) ?></p>
            </div>
            <span class="cf-badge <?= $statusClasses[$request->getStatut()] ?? 'cf-badge--neutral' ?> cf-request__status">
                <span class="cf-request__status-dot" aria-hidden="true"></span>
                <?= e($statusLabels[$request->getStatut()] ?? $request->getStatut()) ?>
            </span>
        </header>

        <div class="cf-request__layout cf-market-request-detail__layout">
            <div class="cf-stack cf-request__main">
                <section class="cf-card cf-request__card" aria-labelledby="market-request-details-title">
                    <div class="cf-card__header">
                        <div>
                            <p class="cf-eyebrow cf-request__card-eyebrow">Votre réservation</p>
                            <h2 class="cf-card__title" id="market-request-details-title">Détails de la demande</h2>
                        </div>
                        <span class="cf-icon-box cf-icon-box--navy"><?= icon('file') ?></span>
                    </div>

                    <dl class="cf-request__facts cf-market-request-detail__facts">
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--navy"><?= icon('building') ?></span>
                            <div><dt>Marché</dt><dd><?= e($request->getMarketName()) ?></dd></div>
                        </div>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--blue"><?= icon('pin') ?></span>
                            <div><dt>Emplacement</dt><dd><?= e($request->getLocationNumber()) ?></dd></div>
                        </div>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--green"><?= icon('chart') ?></span>
                            <div><dt>Superficie</dt><dd><?= e(number_format((float) $request->getLocationArea(), 2, ',', ' ')) ?> m²</dd></div>
                        </div>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--blue"><?= icon('receipt') ?></span>
                            <div><dt>Tarif</dt><dd><?= e(number_format((float) $request->getLocationPrice(), 2, ',', ' ')) ?> TND</dd></div>
                        </div>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--blue"><?= icon('clock') ?></span>
                            <div><dt>Créée le</dt><dd><?= e(fr_date($request->getCreatedAt(), true)) ?></dd></div>
                        </div>
                        <?php if ($request->getProcessedAt() !== null): ?>
                            <div class="cf-request__fact">
                                <span class="cf-icon-box cf-icon-box--green"><?= icon('check-circle') ?></span>
                                <div><dt>Traitée le</dt><dd><?= e(fr_date($request->getProcessedAt(), true)) ?></dd></div>
                            </div>
                            <div class="cf-request__fact">
                                <span class="cf-icon-box cf-icon-box--blue"><?= icon('user') ?></span>
                                <div><dt>Traitée par</dt><dd><?= e($request->getProcessorName() !== '' ? $request->getProcessorName() : 'Compte indisponible') ?></dd></div>
                            </div>
                        <?php endif; ?>
                        <div class="cf-request__fact cf-market-request-detail__fact--wide">
                            <span class="cf-icon-box cf-icon-box--navy"><?= icon('mail') ?></span>
                            <div><dt>Message</dt><dd class="cf-market-request-detail__message"><?= nl2br(e($request->getMessage())) ?></dd></div>
                        </div>
                        <?php if ($request->getMotifRejet() !== null): ?>
                            <div class="cf-request__fact cf-market-request-detail__fact--wide cf-market-request-detail__fact--rejected">
                                <span class="cf-icon-box cf-icon-box--red"><?= icon('alert') ?></span>
                                <div><dt>Motif du rejet</dt><dd class="cf-market-request-detail__message"><?= nl2br(e($request->getMotifRejet())) ?></dd></div>
                            </div>
                        <?php endif; ?>
                    </dl>

                    <?php if ($request->isPending()): ?>
                        <div class="cf-market-request-detail__actions">
                            <a class="cf-btn cf-btn--outline" href="<?= e(url('market_request_edit', ['id' => $request->getId()])) ?>"><?= icon('edit', 'cf-icon cf-icon--sm') ?> Modifier</a>
                            <form method="post" action="<?= e(url('market_request_cancel')) ?>" data-confirm="Annuler cette demande de réservation ?">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= $request->getId() ?>">
                                <button type="submit" class="cf-btn cf-btn--danger-outline"><?= icon('ban', 'cf-icon cf-icon--sm') ?> Annuler la demande</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <aside class="cf-stack cf-request__sidebar">
                <section class="cf-card cf-request__card" aria-labelledby="market-request-history-title">
                    <div class="cf-card__header">
                        <div>
                            <p class="cf-eyebrow cf-request__card-eyebrow">Évolution du dossier</p>
                            <h2 class="cf-card__title" id="market-request-history-title">Historique du statut</h2>
                        </div>
                        <span class="cf-icon-box cf-icon-box--green"><?= icon('clock') ?></span>
                    </div>

                    <?php if ($history === []): ?>
                        <div class="cf-market-request-detail__empty">
                            <span class="cf-icon-box cf-icon-box--blue"><?= icon('info') ?></span>
                            <p>Aucun événement d’historique.</p>
                        </div>
                    <?php else: ?>
                        <ol class="cf-market-request-timeline">
                            <?php foreach ($history as $event): ?>
                                <?php
                                $actorName = trim((string) ($event['actor_first_name'] ?? '') . ' ' . (string) ($event['actor_last_name'] ?? ''));
                                ?>
                                <li class="cf-market-request-timeline__item" data-status="<?= e($event['statut']) ?>">
                                    <span class="cf-market-request-timeline__marker" aria-hidden="true"></span>
                                    <div class="cf-market-request-timeline__content">
                                        <div class="cf-market-request-timeline__heading">
                                            <strong><?= e($historyLabels[$event['statut']] ?? $event['statut']) ?></strong>
                                            <span><?= e(fr_date((string) $event['created_at'], true)) ?></span>
                                        </div>
                                        <p class="cf-market-request-timeline__actor"><?= icon('user', 'cf-icon cf-icon--sm') ?> <?= e($actorName !== '' ? $actorName : 'Compte indisponible') ?></p>
                                        <?php if (!empty($event['motif'])): ?>
                                            <p class="cf-market-request-timeline__reason"><?= nl2br(e($event['motif'])) ?></p>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>
            </aside>
        </div>
    </div>
</section>
