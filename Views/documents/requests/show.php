<?php
/**
 * Views/documents/requests/show.php — détail d'une demande (citoyen ou Back Office).
 * Variables préparées par DocumentController::showData() :
 *   $request, $staffView, $canEdit, $canCancel,
 *   $transitions (statut cible => libellé, déjà filtrées selon les règles du contrôleur),
 *   $reasonRequired (statuts qui exigent un motif), $processingBlockReason (null ou explication).
 * La vue n'applique aucune règle métier : elle affiche uniquement ce qu'elle reçoit.
 */
$requirements = preg_split('/\R/u', $request->getRequiredDocuments(), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$requestStatus = $request->getStatus();
$statusTone = [
    'en_attente' => 'pending',
    'en_cours' => 'progress',
    'complement_requis' => 'complement',
    'acceptee' => 'success',
    'rejetee' => 'rejected',
    'annulee' => 'cancelled',
    'terminee' => 'success',
][$requestStatus] ?? 'neutral';

if ($requestStatus === 'rejetee') {
    $progressSteps = [
        ['label' => 'Demande reçue', 'state' => 'is-complete'],
        ['label' => 'Demande rejetée', 'state' => 'is-current'],
    ];
} elseif ($requestStatus === 'annulee') {
    $progressSteps = [
        ['label' => 'Demande reçue', 'state' => 'is-complete'],
        ['label' => 'Demande annulée', 'state' => 'is-current'],
    ];
} else {
    $stepLabels = [
        'Demande reçue',
        $requestStatus === 'complement_requis' ? 'Complément requis' : 'Instruction',
        in_array($requestStatus, ['acceptee', 'terminee'], true) ? 'Acceptée' : 'Décision',
        'Terminée',
    ];
    $currentStep = [
        'en_attente' => 0,
        'en_cours' => 1,
        'complement_requis' => 1,
        'acceptee' => 2,
        'terminee' => 3,
    ][$requestStatus] ?? 0;
    $progressSteps = [];
    foreach ($stepLabels as $index => $label) {
        $progressSteps[] = [
            'label' => $label,
            'state' => $index < $currentStep ? 'is-complete' : ($index === $currentStep ? 'is-current' : 'is-upcoming'),
        ];
    }
}
?>
<section class="<?= $staffView ? '' : 'cf-section cf-section--tight' ?>">
    <div class="<?= $staffView ? 'cf-stack cf-request' : 'cf-container cf-stack cf-request' ?>">
        <header class="cf-page-head cf-request__header">
            <div class="cf-request__heading">
                <nav class="cf-breadcrumb" aria-label="Fil d’Ariane">
                    <a href="<?= e(url($staffView ? 'admin_document_requests' : 'my_requests')) ?>"><?= $staffView ? 'Demandes' : 'Mes demandes' ?></a>
                    <span class="cf-request__breadcrumb-separator" aria-hidden="true">/</span>
                    <span aria-current="page">Demande #<?= (int) $request->getId() ?></span>
                </nav>
                <p class="cf-eyebrow cf-request__eyebrow"><?= $staffView ? 'Suivi administratif' : 'Suivi de votre dossier' ?></p>
                <h1>Demande #<?= (int) $request->getId() ?></h1>
            </div>
            <span class="cf-badge <?= e($request->getStatusClass()) ?> cf-request__status cf-request__status--<?= e($statusTone) ?>">
                <span class="cf-request__status-dot" aria-hidden="true"></span>
                <?= e($request->getStatusLabel()) ?>
            </span>
        </header>

        <div class="cf-request__layout">
            <div class="cf-stack cf-request__main">
                <section class="cf-card cf-request__card" aria-labelledby="request-information-title">
                    <div class="cf-card__header">
                        <div>
                            <p class="cf-eyebrow cf-request__card-eyebrow">Votre dossier</p>
                            <h2 class="cf-card__title" id="request-information-title">Informations générales</h2>
                        </div>
                        <span class="cf-icon-box cf-icon-box--navy"><?= icon('file') ?></span>
                    </div>
                    <dl class="cf-request__facts">
                        <?php if ($staffView): ?>
                            <div class="cf-request__fact">
                                <span class="cf-icon-box cf-icon-box--blue"><?= icon('user') ?></span>
                                <div><dt>Citoyen</dt><dd><?= e($request->getUserName()) ?></dd><dd class="cf-request__fact-detail"><?= e($request->getUserEmail()) ?></dd></div>
                            </div>
                        <?php endif; ?>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--navy"><?= icon('file') ?></span>
                            <div><dt>Document demandé</dt><dd><?= e($request->getDocumentTypeName()) ?></dd></div>
                        </div>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--blue"><?= icon('clock') ?></span>
                            <div><dt>Créée le</dt><dd><?= e(fr_date($request->getCreatedAt(), true)) ?></dd></div>
                        </div>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box cf-icon-box--blue"><?= icon('clock') ?></span>
                            <div><dt>Dernière mise à jour</dt><dd><?= e(fr_date($request->getUpdatedAt(), true)) ?></dd></div>
                        </div>
                        <?php if ($request->getAgentName() !== ''): ?>
                            <div class="cf-request__fact">
                                <span class="cf-icon-box cf-icon-box--green"><?= icon('wrench') ?></span>
                                <div><dt>Agent responsable</dt><dd><?= e($request->getAgentName()) ?></dd></div>
                            </div>
                        <?php endif; ?>
                    </dl>
                </section>

                <section class="cf-card cf-request__card" aria-labelledby="request-documents-title">
                    <div class="cf-card__header">
                        <div>
                            <p class="cf-eyebrow cf-request__card-eyebrow">À préparer</p>
                            <h2 class="cf-card__title" id="request-documents-title">Pièces justificatives requises</h2>
                        </div>
                        <span class="cf-icon-box cf-icon-box--amber"><?= icon('file') ?></span>
                    </div>
                    <?php if ($requirements !== []): ?>
                        <ul class="cf-request__requirements">
                            <?php foreach ($requirements as $item): ?>
                                <li><span class="cf-icon-box cf-icon-box--blue"><?= icon('file', 'cf-icon cf-icon--sm') ?></span><span><?= e(trim($item)) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="cf-text-sm cf-text-muted">Aucune pièce justificative n’est renseignée pour cette demande.</p>
                    <?php endif; ?>
                    <p class="cf-request__upload-note">
                        <?= icon('info', 'cf-icon cf-icon--sm') ?>
                        Le dépôt de fichiers n’est pas encore disponible dans le schéma actuel.
                    </p>
                </section>

                <?php if ($request->getRejectionReason() !== null): ?>
                    <?php $isRejected = $requestStatus === 'rejetee'; ?>
                    <section class="cf-alert <?= $isRejected ? 'cf-alert--error' : 'cf-alert--warning' ?> cf-request__note" role="status" aria-labelledby="request-note-title">
                        <span class="cf-icon-box <?= $isRejected ? 'cf-icon-box--red' : 'cf-icon-box--amber' ?>">
                            <?= icon($isRejected ? 'ban' : 'info') ?>
                        </span>
                        <div>
                            <h2 id="request-note-title"><?= $isRejected ? 'Motif du rejet' : 'Complément demandé par l’agent' ?></h2>
                            <p><?= nl2br(e($request->getRejectionReason())) ?></p>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if ($canEdit || $canCancel || $staffView || $requestStatus === 'complement_requis'): ?>
                    <section class="cf-card cf-request__card cf-request__actions-card" aria-labelledby="request-actions-title">
                        <div class="cf-card__header">
                            <div>
                                <p class="cf-eyebrow cf-request__card-eyebrow"><?= $staffView ? 'Gestion du dossier' : 'Gérer votre demande' ?></p>
                                <h2 class="cf-card__title" id="request-actions-title">Actions disponibles</h2>
                            </div>
                        </div>
                        <?php if (!$staffView && $requestStatus === 'complement_requis'): ?>
                            <p class="cf-text-sm cf-mb-0">
                                L’agent a besoin des pièces indiquées ci-dessus dans « Complément demandé par l’agent ».
                                Transmettez-les à la municipalité selon ses indications : l’agent reprendra ensuite le traitement
                                de votre demande. Si vous ne souhaitez plus ce document, vous pouvez annuler la demande.
                            </p>
                        <?php endif; ?>
                        <div class="cf-request__actions">
                            <?php if ($canEdit): ?>
                                <a class="cf-btn cf-btn--outline" href="<?= e(url('request_edit', ['id' => $request->getId()])) ?>"><?= icon('edit', 'cf-icon cf-icon--sm') ?> Modifier</a>
                            <?php endif; ?>
                            <?php if ($canCancel): ?>
                                <form method="post" action="<?= e(url('request_cancel')) ?>" data-confirm="Annuler cette demande ?">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                    <button class="cf-btn cf-btn--danger-outline" type="submit"><?= icon('ban', 'cf-icon cf-icon--sm') ?> Annuler la demande</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($staffView): ?>
                                <?php if ($processingBlockReason !== null): ?>
                                    <p class="cf-alert cf-alert--info cf-mb-0" role="status"><?= e($processingBlockReason) ?></p>
                                <?php elseif ($transitions === []): ?>
                                    <p class="cf-text-sm cf-text-muted cf-mb-0">Cette demande est clôturée : aucune action n’est possible.</p>
                                <?php endif; ?>
                                <?php foreach ($transitions as $target => $label): ?>
                                    <?php if (in_array($target, $reasonRequired, true)): ?>
                                        <form method="post" action="<?= e(url('admin_document_request_process')) ?>" class="cf-form cf-request__reason-form">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                            <input type="hidden" name="status" value="<?= e($target) ?>">
                                            <label class="cf-label" for="reason-<?= e($target) ?>"><?= $target === 'rejetee' ? 'Motif obligatoire' : 'Pièces complémentaires à fournir' ?></label>
                                            <textarea class="cf-textarea" id="reason-<?= e($target) ?>" name="rejection_reason" maxlength="10000" required></textarea>
                                            <button class="cf-btn <?= $target === 'rejetee' ? 'cf-btn--danger' : 'cf-btn--secondary' ?>" type="submit"><?= e($label) ?></button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" action="<?= e(url('admin_document_request_process')) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                            <input type="hidden" name="status" value="<?= e($target) ?>">
                                            <button class="cf-btn <?= $target === 'acceptee' ? 'cf-btn--primary' : 'cf-btn--secondary' ?>" type="submit"><?= icon($target === 'acceptee' || $target === 'terminee' ? 'check-circle' : 'wrench', 'cf-icon cf-icon--sm') ?> <?= e($label) ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>

            <aside class="cf-stack cf-request__sidebar" aria-label="Progression de la demande">
                <section class="cf-card cf-request__card" aria-labelledby="request-progress-title">
                    <div class="cf-card__header">
                        <div>
                            <p class="cf-eyebrow cf-request__card-eyebrow">État du traitement</p>
                            <h2 class="cf-card__title" id="request-progress-title">Progression</h2>
                        </div>
                        <span class="cf-icon-box cf-icon-box--green"><?= icon('chart') ?></span>
                    </div>
                    <ol class="cf-request__timeline">
                        <?php foreach ($progressSteps as $index => $step): ?>
                            <li class="<?= e($step['state']) ?>" <?= $step['state'] === 'is-current' ? 'aria-current="step"' : '' ?>>
                                <span class="cf-request__timeline-marker">
                                    <?= $step['state'] === 'is-complete' ? icon('check', 'cf-icon cf-icon--sm') : (int) ($index + 1) ?>
                                </span>
                                <span class="cf-request__timeline-label"><?= e($step['label']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php if ($requestStatus === 'rejetee'): ?>
                        <p class="cf-request__timeline-note cf-request__timeline-note--rejected">Cette demande a été rejetée ; elle ne suit pas le parcours d’acceptation et de clôture.</p>
                    <?php elseif ($requestStatus === 'annulee'): ?>
                        <p class="cf-request__timeline-note">Cette demande a été annulée par le demandeur.</p>
                    <?php elseif ($requestStatus === 'complement_requis'): ?>
                        <p class="cf-request__timeline-note">Le traitement reprendra après la prise en compte du complément demandé.</p>
                    <?php elseif ($requestStatus === 'terminee'): ?>
                        <p class="cf-request__timeline-note">La demande a été acceptée puis marquée comme terminée.</p>
                    <?php endif; ?>
                </section>
            </aside>
        </div>
    </div>
</section>
