<section class="cf-section cf-catalog-page">
    <div class="cf-container cf-catalog__container">
        <nav class="cf-breadcrumb cf-catalog__breadcrumb" aria-label="Fil d’Ariane">
            <a href="<?= e(url('home')) ?>">Accueil</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Documents administratifs</span>
        </nav>

        <header class="cf-catalog-hero">
            <div class="cf-catalog-hero__copy">
                <span class="cf-catalog-hero__eyebrow">ESPACE CITOYEN · DÉMARCHES</span>
                <h1>Documents administratifs</h1>
                <p>Retrouvez les démarches disponibles, les justificatifs à préparer et le délai indicatif avant de faire votre demande.</p>
            </div>
            <div class="cf-catalog-hero__count" aria-label="<?= (int) count($types) ?> démarches disponibles">
                <span class="cf-catalog-hero__count-icon"><?= icon('file', 'cf-icon cf-icon--lg') ?></span>
                <strong><?= (int) count($types) ?></strong>
                <span><?= count($types) === 1 ? 'démarche disponible' : 'démarches disponibles' ?></span>
            </div>
        </header>

        <div class="cf-catalog-toolbar">
            <div>
                <span class="cf-eyebrow">LE CATALOGUE</span>
                <h2>Choisissez votre démarche</h2>
            </div>
            <p>Chaque fiche détaille les pièces demandées et les conditions du service.</p>
        </div>

        <?php if ($types === []): ?>
            <div class="cf-card cf-catalog-empty" role="status">
                <span class="cf-icon-box cf-icon-box--navy"><?= icon('file') ?></span>
                <div>
                    <h2>Aucun document disponible pour le moment</h2>
                    <p>Les nouvelles démarches apparaîtront ici lorsqu’elles seront publiées.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="cf-catalog-grid">
                <?php foreach ($types as $type): ?>
                    <article class="cf-catalog-card">
                        <div class="cf-catalog-card__head">
                            <span class="cf-catalog-card__icon"><?= document_type_icon($type->getName(), 'cf-icon cf-icon--lg') ?></span>
                            <span class="cf-catalog-card__category">DÉMARCHE ADMINISTRATIVE</span>
                        </div>
                        <div class="cf-catalog-card__body">
                            <h3><?= e($type->getName()) ?></h3>
                            <p><?= e($type->getDescription()) ?></p>
                        </div>
                        <div class="cf-catalog-card__meta">
                            <span class="cf-catalog-card__meta-icon"><?= icon('clock', 'cf-icon cf-icon--sm') ?></span>
                            <span class="cf-catalog-card__meta-copy">
                                <span>DÉLAI INDICATIF</span>
                                <strong><?= $type->getProcessingDelay() > 0
                                    ? e($type->getProcessingDelay()) . ' jour(s)'
                                    : 'Non précisé' ?></strong>
                            </span>
                        </div>
                        <a class="cf-btn cf-btn--secondary cf-catalog-card__action" href="<?= e(url('document_type', ['id' => $type->getId()])) ?>">
                            Consulter la démarche <?= icon('arrow-left', 'cf-icon cf-icon--sm') ?>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
