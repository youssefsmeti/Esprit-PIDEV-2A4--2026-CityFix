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
                    <a href="<?= e(url($requestListAction)) ?>"><?= $staffView ? 'Demandes' : 'Mes demandes' ?></a>
                    <span class="cf-request__breadcrumb-separator" aria-hidden="true">/</span>
                    <span aria-current="page">Demande #<?= (int) $request->getId() ?></span>
                </nav>
                <p class="cf-eyebrow cf-request__eyebrow"><?= $staffView ? 'Suivi administratif' : 'Suivi de votre dossier' ?></p>
                <h1>Demande #<?= (int) $request->getId() ?></h1>
            </div>
            <div class="cf-request__header-badges">
                <span class="cf-badge <?= e($request->getPriorityClass()) ?>">
                    Priorité : <?= e($request->getPriorityLabel()) ?>
                </span>
                <span class="cf-badge <?= e($request->getStatusClass()) ?> cf-request__status cf-request__status--<?= e($statusTone) ?>">
                    <span class="cf-request__status-dot" aria-hidden="true"></span>
                    <?= e($request->getStatusLabel()) ?>
                </span>
            </div>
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
                        <?php if (!empty($attestation)): ?>
                            <div class="cf-request__fact">
                                <span class="cf-icon-box cf-icon-box--green"><?= icon('receipt') ?></span>
                                <div><dt>Référence unique</dt><dd><?= e($attestation->getReference()) ?></dd></div>
                            </div>
                        <?php endif; ?>
                        <div class="cf-request__fact">
                            <span class="cf-icon-box <?= $request->getPriority() === 'urgente' ? 'cf-icon-box--red' : ($request->getPriority() === 'normale' ? 'cf-icon-box--blue' : 'cf-icon-box--navy') ?>"><?= icon('alert') ?></span>
                            <div>
                                <dt>Priorité</dt>
                                <dd><span class="cf-badge <?= e($request->getPriorityClass()) ?>"><?= e($request->getPriorityLabel()) ?></span></dd>
                            </div>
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
                            <p class="cf-eyebrow cf-request__card-eyebrow">Pièces et contrôle automatisé</p>
                            <h2 class="cf-card__title" id="request-documents-title">Pièces justificatives du dossier</h2>
                        </div>
                        <?php if (!empty($dossierSummary)): ?>
                            <span class="cf-badge <?= e($dossierSummary['overall_badge_class']) ?>">
                                <?= e($dossierSummary['overall_label']) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($dossierSummary)): ?>
                        <div class="cf-alert <?= in_array($dossierSummary['overall_status'], ['invalid', 'missing', 'incomplete'], true) ? 'cf-alert--warning' : 'cf-alert--info' ?> cf-mb-4" role="status">
                            <strong>Bilan automatique :</strong> <?= e($dossierSummary['summary_message']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($requiredList)): ?>
                        <h3 class="cf-text-sm" style="margin-bottom:0.5rem;">Pièces obligatoires attendues</h3>
                        <ul class="cf-request__requirements">
                            <?php
                            $providedMap = [];
                            foreach (($dossierSummary['provided'] ?? []) as $prov) {
                                $providedMap[$prov] = true;
                            }
                            ?>
                            <?php foreach ($requiredList as $item): ?>
                                <?php $isProvided = isset($providedMap[$item]); ?>
                                <li>
                                    <span class="cf-icon-box <?= $isProvided ? 'cf-icon-box--green' : 'cf-icon-box--amber' ?>">
                                        <?= icon($isProvided ? 'check' : 'alert', 'cf-icon cf-icon--sm') ?>
                                    </span>
                                    <span style="flex:1;"><?= e($item) ?></span>
                                    <span class="cf-badge <?= $isProvided ? 'cf-badge--citoyen' : 'cf-badge--request-complement_requis' ?>">
                                        <?= $isProvided ? 'Fournie' : 'Manquante' ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="cf-text-sm cf-text-muted">Aucune pièce justificative obligatoire n’est renseignée pour ce type.</p>
                    <?php endif; ?>

                    <?php if (!empty($attachments)): ?>
                        <div class="cf-stack" style="margin-top:1.25rem;">
                            <h3 class="cf-text-sm cf-mb-0">Fichiers déposés et résultats du contrôle technique</h3>
                            <?php foreach ($attachments as $att): ?>
                                <article class="cf-attachment-item">
                                    <div class="cf-attachment-item__head">
                                        <div>
                                            <strong><?= e($att->getRequirementLabel()) ?></strong>
                                            <div class="cf-text-xs cf-text-muted">
                                                <?= e($att->getOriginalName()) ?> · <?= e(strtoupper($att->getExtension())) ?> · <?= e($att->getFormattedSize()) ?>
                                            </div>
                                        </div>
                                        <span class="cf-badge <?= e($att->getCheckStatusClass()) ?>">
                                            <?= e($att->getCheckStatusLabel()) ?>
                                        </span>
                                    </div>
                                    <p class="cf-text-sm cf-mb-0"><?= e($att->getCheckSummary()) ?></p>
                                    <?php if ($att->getCheckDetails() !== ''): ?>
                                        <p class="cf-text-xs cf-text-muted cf-mb-0"><?= e($att->getCheckDetails()) ?></p>
                                    <?php endif; ?>
                                    <div class="cf-attachment-item__actions">
                                        <a class="cf-btn cf-btn--outline" href="<?= e(url('request_attachment_download', ['id' => $att->getId()])) ?>">
                                            <?= icon('file', 'cf-icon cf-icon--sm') ?> Télécharger la pièce
                                        </a>
                                        <?php if (!empty($canUploadAttachments)): ?>
                                            <form method="post" action="<?= e(url('request_attachment_delete')) ?>" data-confirm="Supprimer cette pièce justificative ?">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="id" value="<?= (int) $att->getId() ?>">
                                                <input type="hidden" name="request_id" value="<?= (int) $request->getId() ?>">
                                                <button class="cf-btn cf-btn--danger-outline" type="submit"><?= icon('trash', 'cf-icon cf-icon--sm') ?> Supprimer</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($canUploadAttachments)): ?>
                        <form method="post" action="<?= e(url('request_attachment_store')) ?>" enctype="multipart/form-data" class="cf-form cf-attachment-upload-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                            <h3 class="cf-text-sm cf-mb-0">Ajouter ou remplacer une pièce justificative</h3>
                            <div class="cf-form-row">
                                <div class="cf-field">
                                    <label class="cf-label" for="attachment-req-label">Pièce concernée</label>
                                    <select class="cf-select" id="attachment-req-label" name="requirement_label">
                                        <?php foreach (($requiredList ?? []) as $reqLabel): ?>
                                            <option value="<?= e($reqLabel) ?>"><?= e($reqLabel) ?></option>
                                        <?php endforeach; ?>
                                        <option value="Pièce complémentaire">Pièce complémentaire</option>
                                    </select>
                                </div>
                                <div class="cf-field">
                                    <label class="cf-label" for="attachment-file">Fichier (PDF, JPG, PNG · 5 Mo max)</label>
                                    <input class="cf-input" type="file" id="attachment-file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                                </div>
                            </div>
                            <div>
                                <button class="cf-btn cf-btn--secondary" type="submit"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Déposer et analyser le fichier</button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <p class="cf-request__upload-note">
                        <?= icon('shield-check', 'cf-icon cf-icon--sm') ?>
                        Aide à la décision uniquement : les contrôles automatisés vérifient le format, la complétude et les informations détectables, mais ne déclarent jamais un document authentique et ne remplacent pas la décision de l’agent municipal.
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
                                        <form method="post" action="<?= e(url($requestProcessAction)) ?>" class="cf-form cf-request__reason-form">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                            <input type="hidden" name="status" value="<?= e($target) ?>">
                                            <label class="cf-label" for="reason-<?= e($target) ?>"><?= $target === 'rejetee' ? 'Motif obligatoire' : 'Pièces complémentaires à fournir' ?></label>
                                            <textarea class="cf-textarea" id="reason-<?= e($target) ?>" name="rejection_reason" maxlength="10000" required></textarea>
                                            <button class="cf-btn <?= $target === 'rejetee' ? 'cf-btn--danger' : 'cf-btn--secondary' ?>" type="submit"><?= e($label) ?></button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" action="<?= e(url($requestProcessAction)) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                            <input type="hidden" name="status" value="<?= e($target) ?>">
                                            <button class="cf-btn <?= $target === 'acceptee' ? 'cf-btn--primary' : 'cf-btn--secondary' ?>" type="submit"><?= icon($target === 'acceptee' || $target === 'terminee' ? 'check-circle' : 'wrench', 'cf-icon cf-icon--sm') ?> <?= e($label) ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if (!empty($canChangePriority)): ?>
                                    <form method="post" action="<?= e(url('agent_request_priority')) ?>" class="cf-form cf-request__reason-form cf-request__priority-form">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                        <div class="cf-request__priority-row">
                                            <div class="cf-field">
                                                <label class="cf-label" for="request-priority-select">Niveau de priorité</label>
                                                <select class="cf-select" id="request-priority-select" name="priority">
                                                    <?php foreach (($priorityLabels ?? []) as $value => $label): ?>
                                                        <option value="<?= e($value) ?>" <?= $request->getPriority() === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <button class="cf-btn cf-btn--outline" type="submit">Mettre à jour la priorité</button>
                                        </div>
                                        <p class="cf-field-hint cf-mb-0">La priorité classe l’ordre de traitement sans modifier le statut du dossier.</p>
                                    </form>
                                <?php endif; ?>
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

                <?php if (!$staffView && !empty($attestation)): ?>
                    <section class="cf-card cf-request__card cf-attestation-box" aria-labelledby="request-attestation-title">
                        <div class="cf-card__header">
                            <div>
                                <p class="cf-eyebrow cf-request__card-eyebrow">Justificatif officiel</p>
                                <h2 class="cf-card__title" id="request-attestation-title">Attestation numérique</h2>
                            </div>
                            <span class="cf-icon-box cf-icon-box--green"><?= icon('certificate') ?></span>
                        </div>
                        <p class="cf-text-sm cf-text-muted">
                            Référence : <strong><?= e($attestation->getReference()) ?></strong><br>
                            Émise le <?= e(fr_date($attestation->getGeneratedAt(), true)) ?>
                        </p>
                        <?php if (!empty($attestationQrSvg)): ?>
                            <div class="cf-attestation-qr">
                                <?= $attestationQrSvg ?>
                                <p class="cf-text-xs cf-text-muted cf-mb-0">QR Code de vérification d’authenticité</p>
                            </div>
                        <?php endif; ?>
                        <div class="cf-attestation-actions">
                            <a class="cf-btn cf-btn--primary" href="<?= e(url('attestation_download', ['id' => $request->getId(), 'mode' => 'download'])) ?>">
                                <?= icon('receipt', 'cf-icon cf-icon--sm') ?> Télécharger le PDF
                            </a>
                            <a class="cf-btn cf-btn--outline" href="<?= e(url('attestation_download', ['id' => $request->getId(), 'mode' => 'inline'])) ?>" target="_blank" rel="noopener">
                                <?= icon('eye', 'cf-icon cf-icon--sm') ?> Consulter
                            </a>
                            <?php if (!empty($attestationVerifyUrl)): ?>
                                <a class="cf-btn cf-btn--ghost" href="<?= e($attestationVerifyUrl) ?>" target="_blank" rel="noopener">
                                    <?= icon('shield-check', 'cf-icon cf-icon--sm') ?> Page de vérification
                                </a>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</section>
