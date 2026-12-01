<section class="cf-section">
    <div class="cf-container cf-stack">
        <nav class="cf-breadcrumb" aria-label="Fil d’Ariane">
            <a href="<?= e(url('documents')) ?>">Documents</a> › <span aria-current="page"><?= e($type->getName()) ?></span>
        </nav>
        <div class="cf-card cf-stack cf-document-detail">
            <div class="cf-page-head">
                <div>
                    <span class="cf-eyebrow">Document administratif</span>
                    <h1><?= e($type->getName()) ?></h1>
                </div>
                <span class="cf-badge cf-badge--neutral">
                    <?= $type->getProcessingDelay() > 0
                        ? 'Délai indicatif : ' . e($type->getProcessingDelay()) . ' jour(s)'
                        : 'Délai non précisé' ?>
                </span>
            </div>
            <?php if ($type->getDescription() !== ''): ?>
                <p><?= nl2br(e($type->getDescription())) ?></p>
            <?php endif; ?>
            <div>
                <h2 class="cf-card__title">Pièces justificatives à préparer</h2>
                <ul class="cf-document-detail__requirements">
                    <?php foreach (preg_split('/\R/u', $type->getRequiredDocuments(), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $document): ?>
                        <li><span class="cf-icon-box cf-icon-box--green"><?= icon('check', 'cf-icon cf-icon--sm') ?></span><span><?= e(trim($document)) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="cf-row cf-document-detail__actions">
                <?php if ($authUser !== null && $authUser->getRoleNom() === 'citoyen'): ?>
                    <a class="cf-btn cf-btn--primary" href="<?= e(url('request_create', ['type_id' => $type->getId()])) ?>">Créer une demande</a>
                <?php elseif ($authUser === null): ?>
                    <a class="cf-btn cf-btn--primary" href="<?= e(url('login')) ?>">Connectez-vous pour demander ce document</a>
                <?php endif; ?>
                <a class="cf-btn cf-btn--outline" href="<?= e(url('documents')) ?>">Retour au catalogue</a>
            </div>
        </div>
    </div>
</section>
