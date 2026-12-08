<section class="cf-section">
    <div class="cf-container cf-stack">
        <nav class="cf-breadcrumb" aria-label="Fil d’Ariane">
            <a href="<?= e(url('documents')) ?>">Documents</a> › <span aria-current="page"><?= e($type->getName()) ?></span>
        </nav>
        <article class="cf-card cf-stack cf-document-detail">
            <header class="cf-document-detail__header">
                <span class="cf-document-detail__icon"><?= document_type_icon($type->getName(), 'cf-icon cf-icon--lg') ?></span>
                <div class="cf-document-detail__heading">
                    <span class="cf-eyebrow">Document administratif</span>
                    <h1><?= e($type->getName()) ?></h1>
                    <p class="cf-text-muted cf-mb-0">Les informations et justificatifs disponibles pour cette démarche.</p>
                </div>
                <span class="cf-badge cf-badge--neutral cf-document-detail__delay">
                    <?= $type->getProcessingDelay() > 0
                        ? 'Délai indicatif : ' . e($type->getProcessingDelay()) . ' jour(s)'
                        : 'Délai non précisé' ?>
                </span>
            </header>
            <section class="cf-document-detail__conditions" aria-labelledby="document-conditions-title">
                <h2 class="cf-card__title" id="document-conditions-title">Description et conditions</h2>
                <?php if ($type->getDescription() !== ''): ?>
                    <p><?= nl2br(e($type->getDescription())) ?></p>
                <?php else: ?>
                    <p class="cf-text-muted cf-mb-0">Aucune description ni condition particulière n’est renseignée.</p>
                <?php endif; ?>
            </section>
            <section aria-labelledby="document-requirements-title">
                <h2 class="cf-card__title" id="document-requirements-title">Pièces justificatives à préparer</h2>
                <ul class="cf-document-detail__requirements">
                    <?php foreach (preg_split('/\R/u', $type->getRequiredDocuments(), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $document): ?>
                        <li><span class="cf-icon-box cf-icon-box--green"><?= icon('check', 'cf-icon cf-icon--sm') ?></span><span><?= e(trim($document)) ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (trim($type->getRequiredDocuments()) === ''): ?>
                    <p class="cf-text-sm cf-text-muted">Aucune pièce justificative n’est renseignée.</p>
                <?php endif; ?>
            </section>
            <div class="cf-row cf-document-detail__actions">
                <?php if ($authUser !== null && $authUser->getRoleNom() === 'citoyen'): ?>
                    <a class="cf-btn cf-btn--primary" href="<?= e(url('request_create', ['type_id' => $type->getId()])) ?>">Créer une demande</a>
                <?php elseif ($authUser === null): ?>
                    <a class="cf-btn cf-btn--primary" href="<?= e(url('login')) ?>">Connectez-vous pour demander ce document</a>
                <?php endif; ?>
                <a class="cf-btn cf-btn--outline" href="<?= e(url('documents')) ?>">Retour au catalogue</a>
            </div>
        </article>
    </div>
</section>
