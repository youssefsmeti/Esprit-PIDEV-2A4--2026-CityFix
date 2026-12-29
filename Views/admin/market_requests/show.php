<?php
$statusLabels = ['en_attente' => 'En attente', 'acceptee' => 'Acceptée', 'rejetee' => 'Rejetée', 'annulee' => 'Annulée'];
$statusClasses = ['en_attente' => 'cf-badge--warning', 'acceptee' => 'cf-badge--success', 'rejetee' => 'cf-badge--danger', 'annulee' => 'cf-badge--neutral'];
?>
<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <a href="<?= e(url('admin_market_requests')) ?>">Demandes</a> › <span aria-current="page">#<?= $request->getId() ?></span></nav>
        <h1>Demande #<?= $request->getId() ?></h1>
        <p class="cf-text-muted cf-mb-0"><?= e($request->getCitizenName()) ?> · <?= e($request->getCitizenEmail()) ?></p>
    </div>
    <span class="cf-badge <?= $statusClasses[$request->getStatut()] ?? 'cf-badge--neutral' ?>"><?= e($statusLabels[$request->getStatut()] ?? $request->getStatut()) ?></span>
</div>

<section class="cf-card">
    <h2 class="cf-card__title">Informations de la demande</h2>
    <dl class="cf-dl">
        <div><dt>Marché</dt><dd><?= e($request->getMarketName()) ?></dd></div>
        <div><dt>Emplacement</dt><dd><?= e($request->getLocationNumber()) ?></dd></div>
        <div><dt>Superficie</dt><dd><?= e($request->getLocationArea()) ?> m²</dd></div>
        <div><dt>Prix</dt><dd><?= e(number_format((float) $request->getLocationPrice(), 2, ',', ' ')) ?> TND</dd></div>
        <div><dt>Disponibilité générale</dt><dd><?= $request->getLocationAvailability() === 'disponible' ? 'Disponible' : 'Occupé' ?></dd></div>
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

    <?php if ($request->isPending() && ($request->getStartDate() === null || $request->getEndDate() === null)): ?>
        <div class="cf-alert cf-alert--warning" role="status">
            Cette ancienne demande n’a pas de période. Si elle est acceptée sans correction, l’emplacement restera bloqué sans échéance. Modifiez la demande pour renseigner ses dates avant la décision.
        </div>
    <?php endif; ?>

    <?php if ($conflicts !== []): ?>
        <div class="cf-alert cf-alert--warning" role="status">
            <strong>Chevauchement détecté.</strong>
            Les réservations acceptées empêchent une nouvelle acceptation sur la même période. Les demandes en attente sont seulement signalées comme potentiellement conflictuelles.
            <ul>
                <?php foreach ($conflicts as $conflict): ?>
                    <li>
                        Demande #<?= (int) $conflict['id'] ?> —
                        <?= $conflict['statut'] === 'acceptee' ? 'acceptée' : 'en attente' ?> :
                        <?php if ($conflict['start_date'] === null || $conflict['end_date'] === null): ?>
                            ancienne réservation sans période définie
                        <?php else: ?>
                            du <?= e(fr_date((string) $conflict['start_date'])) ?> au <?= e(fr_date((string) $conflict['end_date'])) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($request->isPending()): ?>
        <?php if ($errors !== []): ?><div class="cf-alert cf-alert--error" role="alert"><?= e($errors['motif_rejet'] ?? 'Veuillez corriger le formulaire.') ?></div><?php endif; ?>
        <div class="cf-detail-actions">
            <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_market_request_edit', ['id' => $request->getId()])) ?>">Modifier</a>
            <form method="post" action="<?= e(url('admin_market_request_accept')) ?>" data-confirm="Accepter cette demande pour la période indiquée ?">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $request->getId() ?>">
                <button type="submit" class="cf-btn cf-btn--primary">Accepter</button>
            </form>
        </div>
        <form method="post" action="<?= e(url('admin_market_request_reject')) ?>" class="cf-form cf-mt-6" data-validate novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= $request->getId() ?>">
            <div class="cf-field">
                <label class="cf-label" for="motif_rejet">Motif du rejet <span class="cf-required">*</span></label>
                <textarea class="cf-textarea<?= invalid_class($errors, 'motif_rejet') ?>" id="motif_rejet" name="motif_rejet" rows="4" required maxlength="2000" <?= aria_error($errors, 'motif_rejet', 'motif_rejet') ?>><?= e((string) ($old['motif_rejet'] ?? '')) ?></textarea>
                <?= field_error($errors, 'motif_rejet', 'motif_rejet') ?>
            </div>
            <button type="submit" class="cf-btn cf-btn--danger">Rejeter la demande</button>
        </form>
    <?php endif; ?>
</section>

<section class="cf-card">
    <h2 class="cf-card__title">Historique du statut</h2>
    <?php if ($history === []): ?>
        <p class="cf-text-muted cf-mb-0">Aucun événement d’historique.</p>
    <?php else: ?>
        <ol class="cf-request-history">
            <?php foreach ($history as $event): ?>
                <?php $labels = ['en_attente' => 'Demande créée', 'acceptee' => 'Demande acceptée', 'rejetee' => 'Demande rejetée', 'annulee' => 'Demande annulée']; ?>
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
