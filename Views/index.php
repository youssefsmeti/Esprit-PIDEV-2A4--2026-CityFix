<?php
/**
 * Views/index.php — page d'accueil publique (Front Office). Affichage uniquement.
 */
?>
<!-- HERO -->
<section class="cf-hero cf-home-hero">
    <div class="cf-container cf-home-hero__inner">
        <div class="cf-home-hero__copy">
            <span class="cf-home-hero__eyebrow"><span class="cf-home-hero__dot"></span>Services numériques de proximité</span>
            <h1 class="cf-home-hero__title">Les démarches de votre ville,<br><span>plus simples et plus claires.</span></h1>
            <p class="cf-home-hero__lead">CITYFIX rassemble les services citoyens et les démarches administratives dans un espace accessible, avec un suivi clair de chaque demande.</p>
            <div class="cf-home-hero__actions">
                <?php if ($authUser === null): ?>
                    <a class="cf-btn cf-btn--light cf-btn--lg" href="<?= e(url('register')) ?>">Créer mon espace citoyen</a>
                <?php else: ?>
                    <a class="cf-btn cf-btn--light cf-btn--lg" href="<?= e(url('profile')) ?>">Accéder à mon espace</a>
                <?php endif; ?>
                <a class="cf-btn cf-btn--on-dark cf-btn--lg" href="<?= e(url('documents')) ?>">Voir les démarches disponibles</a>
            </div>
            <div class="cf-home-hero__assurance">
                <span><?= icon('check-circle', 'cf-icon cf-icon--sm') ?> Catalogue des documents</span>
                <span><?= icon('check-circle', 'cf-icon cf-icon--sm') ?> Suivi depuis votre espace</span>
            </div>
        </div>

        <aside class="cf-home-workflow" aria-label="Le parcours d'une démarche">
            <div class="cf-home-workflow__head">
                <span class="cf-icon-box cf-icon-box--green"><?= icon('file') ?></span>
                <div>
                    <span class="cf-home-workflow__eyebrow">ESPACE CITOYEN</span>
                    <h2>De la démarche au suivi</h2>
                </div>
                <span class="cf-home-workflow__brand">CF</span>
            </div>
            <ol class="cf-home-workflow__steps">
                <li><span class="cf-home-workflow__number">01</span><div><strong>Choisir</strong><span>Parcourir les documents disponibles</span></div></li>
                <li><span class="cf-home-workflow__number">02</span><div><strong>Préparer</strong><span>Consulter les justificatifs requis</span></div></li>
                <li><span class="cf-home-workflow__number">03</span><div><strong>Suivre</strong><span>Retrouver l’état de votre demande</span></div></li>
            </ol>
            <p class="cf-home-workflow__footer"><?= icon('shield-check', 'cf-icon cf-icon--sm') ?> Vos démarches, réunies dans un même espace.</p>
        </aside>
    </div>
</section>

<!-- CONCEPT SMART CITY -->
<section class="cf-section cf-section--white cf-home-concept" id="concept">
    <div class="cf-container">
        <div class="cf-section__head">
            <span class="cf-eyebrow">Le concept</span>
            <h2>Une ville plus intelligente, construite avec ses habitants</h2>
            <p class="cf-text-muted">CITYFIX facilite l’accès aux démarches municipales en ligne. Les citoyens consultent les services disponibles et suivent leurs demandes, tandis que les équipes habilitées les traitent depuis leur espace professionnel.</p>
        </div>
        <div class="cf-grid">
            <article class="cf-feature cf-card--hover">
                <span class="cf-icon-box cf-icon-box--lg cf-icon-box--dark"><?= icon('users', 'cf-icon cf-icon--lg') ?></span>
                <h3>Participation citoyenne</h3>
                <p>Les futurs outils de signalement rapprocheront les habitants et les services municipaux.</p>
            </article>
            <article class="cf-feature cf-card--hover">
                <span class="cf-icon-box cf-icon-box--lg cf-icon-box--dark"><?= icon('chart', 'cf-icon cf-icon--lg') ?></span>
                <h3>Décisions éclairées</h3>
                <p>Les équipes disposent d’un espace centralisé pour les demandes administratives disponibles.</p>
            </article>
            <article class="cf-feature cf-card--hover">
                <span class="cf-icon-box cf-icon-box--lg cf-icon-box--dark"><?= icon('shield-check', 'cf-icon cf-icon--lg') ?></span>
                <h3>Transparence</h3>
                <p>Chaque citoyen peut consulter l’état de ses démarches dans son espace.</p>
            </article>
        </div>
    </div>
</section>

<!-- SERVICES -->
<section class="cf-section cf-home-services" id="services">
    <div class="cf-container">
        <div class="cf-section__head">
            <span class="cf-eyebrow">Nos services</span>
            <h2>Commencez par les services disponibles</h2>
            <p class="cf-text-muted">Retrouvez les démarches administratives et votre espace personnel au même endroit.</p>
        </div>
        <div class="cf-home-services__available">
            <article class="cf-home-service-card cf-home-service-card--documents">
                <div class="cf-home-service-card__top">
                    <span class="cf-icon-box cf-icon-box--lg cf-icon-box--green"><?= icon('file', 'cf-icon cf-icon--lg') ?></span>
                    <span class="cf-badge cf-badge--citoyen">Disponible</span>
                </div>
                <div class="cf-home-service-card__body">
                    <span class="cf-home-service-card__eyebrow">DÉMARCHES</span>
                    <h3>Documents administratifs</h3>
                    <p>Consultez les pièces requises, envoyez une demande et suivez son traitement.</p>
                </div>
                <a class="cf-home-service-card__link" href="<?= e(url('documents')) ?>">Consulter le catalogue <?= icon('arrow-left', 'cf-icon cf-icon--sm') ?></a>
            </article>
            <article class="cf-home-service-card cf-home-service-card--account">
                <div class="cf-home-service-card__top">
                    <span class="cf-icon-box cf-icon-box--lg cf-icon-box--navy"><?= icon('user', 'cf-icon cf-icon--lg') ?></span>
                    <span class="cf-badge cf-badge--citoyen">Disponible</span>
                </div>
                <div class="cf-home-service-card__body">
                    <span class="cf-home-service-card__eyebrow">VOTRE ESPACE</span>
                    <h3>Espace citoyen</h3>
                    <p>Gérez vos informations et retrouvez vos démarches administratives.</p>
                </div>
                <a class="cf-home-service-card__link" href="<?= e(url($authUser === null ? 'login' : 'profile')) ?>"><?= $authUser === null ? 'Se connecter' : 'Mon espace' ?> <?= icon('arrow-left', 'cf-icon cf-icon--sm') ?></a>
            </article>
        </div>
        <div class="cf-home-upcoming">
            <div class="cf-home-upcoming__heading">
                <span class="cf-eyebrow">À venir</span>
                <p>De nouveaux modules pourront compléter la plateforme.</p>
            </div>
            <div class="cf-home-upcoming__list">
                <div class="cf-home-upcoming__item">
                    <span class="cf-icon-box cf-icon-box--green"><?= icon('pin') ?></span>
                    <div><strong>Signalements</strong><span>Module en préparation</span></div>
                    <span class="cf-badge cf-badge--neutral">Bientôt</span>
                </div>
                <div class="cf-home-upcoming__item">
                    <span class="cf-icon-box cf-icon-box--blue"><?= icon('wrench') ?></span>
                    <div><strong>Interventions</strong><span>Module en préparation</span></div>
                    <span class="cf-badge cf-badge--neutral">Bientôt</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ÉTAPES -->
<section class="cf-section cf-section--white cf-home-process">
    <div class="cf-container">
        <div class="cf-home-process__heading">
            <span class="cf-eyebrow">Votre parcours</span>
            <h2>Une démarche simple, du début au suivi</h2>
            <p>Les étapes essentielles sont réunies dans votre espace CITYFIX.</p>
        </div>
        <ol class="cf-steps cf-home-process__steps">
            <li class="cf-step"><span class="cf-step__num">1</span><h3>Choisissez un document</h3><p>Consultez le catalogue et les pièces à préparer.</p></li>
            <li class="cf-step"><span class="cf-step__num">2</span><h3>Envoyez votre demande</h3><p>Créez votre demande depuis votre espace citoyen.</p></li>
            <li class="cf-step"><span class="cf-step__num cf-step__num--green">3</span><h3>Suivez son traitement</h3><p>Retrouvez son statut et les instructions de l’équipe.</p></li>
        </ol>
    </div>
</section>

<!-- APPEL À L'ACTION -->
<?php if ($authUser === null): ?>
<section class="cf-section cf-section--white cf-cta-wrap">
    <div class="cf-container">
        <div class="cf-cta">
            <div>
                <h2>Vos démarches, plus faciles à suivre.</h2>
                <p>Créez votre espace CITYFIX pour retrouver vos informations et suivre vos demandes.</p>
            </div>
            <a class="cf-btn cf-btn--light cf-btn--lg" href="<?= e(url('register')) ?>">Créer mon compte</a>
        </div>
    </div>
</section>
<?php endif; ?>
