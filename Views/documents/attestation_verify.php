<?php
/**
 * Views/documents/attestation_verify.php — Page publique de vérification d'une attestation.
 * N'expose aucune donnée personnelle sensible (ni nom, ni e-mail, ni téléphone, ni pièces).
 */
?>
<section class="cf-section cf-section--tight">
    <div class="cf-container cf-content-width cf-stack">
        <header class="cf-page-head">
            <div>
                <p class="cf-eyebrow">VÉRIFICATION OFFICIELLE · CITYFIX</p>
                <h1>Vérification d’attestation numérique</h1>
                <p class="cf-text-muted cf-mb-0">Contrôle public d’authenticité via référence et jeton QR Code, sans exposition de données personnelles.</p>
            </div>
        </header>

        <?php if ($verified && $attestation !== null): ?>
            <article class="cf-card cf-stack cf-verify-card cf-verify-card--valid" aria-live="polite">
                <div class="cf-card__header">
                    <div class="cf-row">
                        <span class="cf-icon-box cf-icon-box--green cf-icon-box--lg"><?= icon('shield-check', 'cf-icon cf-icon--lg') ?></span>
                        <div>
                            <span class="cf-badge cf-badge--citoyen">Attestation authentique</span>
                            <h2 class="cf-card__title" style="margin-top:0.35rem;">Enregistrement confirmé</h2>
                        </div>
                    </div>
                </div>
                <p class="cf-text-sm cf-text-muted cf-mb-0">
                    Cette attestation correspond à un dépôt officiellement enregistré dans la plateforme CITYFIX.
                </p>
                <dl class="cf-request__facts">
                    <div class="cf-request__fact">
                        <span class="cf-icon-box cf-icon-box--navy"><?= icon('receipt') ?></span>
                        <div><dt>Référence unique</dt><dd><?= e($attestation->getReference()) ?></dd></div>
                    </div>
                    <div class="cf-request__fact">
                        <span class="cf-icon-box cf-icon-box--blue"><?= icon('file') ?></span>
                        <div><dt>Type de document</dt><dd><?= e($attestation->getDocumentTypeName()) ?></dd></div>
                    </div>
                    <div class="cf-request__fact">
                        <span class="cf-icon-box cf-icon-box--blue"><?= icon('clock') ?></span>
                        <div><dt>Date de dépôt</dt><dd><?= e(fr_date($attestation->getRequestCreatedAt(), true)) ?></dd></div>
                    </div>
                    <div class="cf-request__fact">
                        <span class="cf-icon-box cf-icon-box--green"><?= icon('check-circle') ?></span>
                        <div><dt>Statut actuel du dossier</dt><dd><?= e($statusLabel) ?></dd></div>
                    </div>
                </dl>
                <p class="cf-text-xs cf-text-muted cf-mb-0">
                    Attestation émise le <?= e(fr_date($attestation->getGeneratedAt(), true)) ?>. Aucune donnée personnelle sensible n’est affichée sur cette page publique.
                </p>
            </article>
        <?php else: ?>
            <article class="cf-card cf-stack cf-verify-card cf-verify-card--invalid" role="alert">
                <div class="cf-row">
                    <span class="cf-icon-box cf-icon-box--red cf-icon-box--lg"><?= icon('ban', 'cf-icon cf-icon--lg') ?></span>
                    <div>
                        <span class="cf-badge cf-badge--request-rejetee">Vérification échouée</span>
                        <h2 class="cf-card__title" style="margin-top:0.35rem;">Attestation introuvable ou lien invalide</h2>
                    </div>
                </div>
                <p class="cf-text-sm cf-text-muted cf-mb-0">
                    Le code de vérification fourni ne correspond à aucune attestation active dans CITYFIX, ou le lien a été altéré.
                    Veuillez scanner directement le QR Code présent sur l’attestation PDF officielle.
                </p>
            </article>
        <?php endif; ?>

        <div>
            <a class="cf-btn cf-btn--outline" href="<?= e(url('home')) ?>"><?= icon('arrow-left', 'cf-icon cf-icon--sm') ?> Retour à l’accueil</a>
        </div>
    </div>
</section>
