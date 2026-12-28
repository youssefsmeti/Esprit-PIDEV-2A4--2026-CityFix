<?php
$message = (string) ($old['message'] ?? ($isEdit ? $request->getMessage() : ''));
$selectedLocation = (int) ($old['location_id'] ?? ($isEdit ? $request->getLocationId() : $location['id']));
$selectedLocationData = null;
if ($isEdit) {
    foreach ($locations as $option) {
        if ((int) $option['id'] === $selectedLocation) {
            $selectedLocationData = $option;
            break;
        }
    }
    if ($selectedLocationData === null && $locations !== []) {
        $selectedLocationData = $locations[0];
    }
}
?>
<section class="cf-section">
    <div class="cf-container cf-market-request-page">
        <div class="cf-page-head cf-market-request-page__head">
            <div>
                <a class="cf-text-sm cf-market-back" href="<?= e(url($isEdit ? 'market_request_show' : 'market_show', $isEdit ? ['id' => $requestId] : ['id' => $location['id_marche']])) ?>"><?= icon('arrow-left', 'cf-icon cf-icon--sm') ?> Retour</a>
                <span class="cf-eyebrow">MARCHÉS MUNICIPAUX · RÉSERVATION</span>
                <h1 class="cf-page-title"><?= $isEdit ? 'Modifier ma demande' : 'Demander un emplacement' ?></h1>
                <p class="cf-page-subtitle">Renseignez votre message ; votre demande sera examinée par un agent municipal.</p>
            </div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="cf-alert cf-alert--error" role="alert">Veuillez corriger les erreurs indiquées dans le formulaire.</div>
        <?php endif; ?>

        <div class="cf-market-request-layout">
            <form method="post" action="<?= e(url($isEdit ? 'market_request_update' : 'market_request_store')) ?>" class="cf-card cf-form cf-market-request-form" data-validate novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= $requestId ?>">
                    <div class="cf-field">
                        <label class="cf-label" for="location_id">Emplacement demandé <span class="cf-required">*</span></label>
                        <select class="cf-select<?= invalid_class($errors, 'location_id') ?>" id="location_id" name="location_id" required <?= aria_error($errors, 'location_id', 'location_id') ?>>
                            <?php foreach ($locations as $option): ?>
                                <option value="<?= (int) $option['id'] ?>"
                                        data-market="<?= e($option['nom_marche']) ?>"
                                        data-location="<?= e($option['numero']) ?>"
                                        data-availability="<?= e($option['disponibilite']) ?>"
                                        <?= $selectedLocation === (int) $option['id'] ? 'selected' : '' ?>>
                                    <?= e($option['nom_marche']) ?> — <?= e($option['numero']) ?><?= $option['disponibilite'] !== 'disponible' ? ' (indisponible)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'location_id', 'location_id') ?>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="location_id" value="<?= (int) $location['id'] ?>">
                <?php endif; ?>

                <div class="cf-field">
                    <label class="cf-label" for="message">Votre message <span class="cf-required">*</span></label>
                    <textarea class="cf-textarea<?= invalid_class($errors, 'message') ?>" id="message" name="message" rows="7" required maxlength="2000" aria-describedby="message-error message-counter" <?= isset($errors['message']) ? 'aria-invalid="true"' : '' ?>><?= e($message) ?></textarea>
                    <div class="cf-market-request-form__meta">
                        <?= field_error($errors, 'message', 'message') ?>
                        <span id="message-counter" class="cf-field-hint cf-market-request-counter" data-character-counter><?= mb_strlen($message, 'UTF-8') ?> / 2000 caractères</span>
                    </div>
                </div>
                <div class="cf-market-request-form__note">
                    <?= icon('info', 'cf-icon cf-icon--sm') ?>
                    <p>Un agent municipal examinera votre demande et vous informera de son évolution dans votre espace.</p>
                </div>
                <div class="cf-form-actions">
                    <a class="cf-btn cf-btn--outline" href="<?= e(url($isEdit ? 'market_request_show' : 'market_show', $isEdit ? ['id' => $requestId] : ['id' => $location['id_marche']])) ?>">Annuler</a>
                    <button type="submit" class="cf-btn cf-btn--primary"><?= $isEdit ? 'Enregistrer la demande' : 'Envoyer la demande' ?></button>
                </div>
            </form>

            <aside class="cf-card cf-market-request-summary" aria-labelledby="market-request-summary-title">
                <div class="cf-market-request-summary__heading">
                    <span class="cf-icon-box cf-icon-box--green" aria-hidden="true"><?= icon('pin') ?></span>
                    <div>
                        <span class="cf-eyebrow">RÉCAPITULATIF</span>
                        <h2 id="market-request-summary-title">Emplacement sélectionné</h2>
                    </div>
                </div>
                <?php if ($isEdit): ?>
                    <?php if ($selectedLocationData !== null): ?>
                        <?php $summaryAvailable = $selectedLocationData['disponibilite'] === 'disponible'; ?>
                        <span class="cf-market-request-summary__market" data-summary-market><?= e($selectedLocationData['nom_marche']) ?></span>
                        <strong class="cf-market-request-summary__location" data-summary-location><?= e($selectedLocationData['numero']) ?></strong>
                        <span class="cf-badge <?= $summaryAvailable ? 'cf-badge--success' : 'cf-badge--warning' ?>" data-summary-status><?= $summaryAvailable ? 'Disponible' : 'Indisponible' ?></span>
                    <?php else: ?>
                        <p class="cf-text-muted cf-mb-0">Les informations de l’emplacement sélectionné ne sont pas disponibles.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="cf-market-request-summary__market"><?= e($location['nom_marche']) ?></span>
                    <strong class="cf-market-request-summary__location"><?= e($location['numero']) ?></strong>
                    <span class="cf-badge cf-badge--success">Disponible</span>
                    <dl class="cf-market-request-summary__facts">
                        <div><dt>Superficie</dt><dd><?= e(number_format((float) $location['superficie'], 2, ',', ' ')) ?> m²</dd></div>
                        <div><dt>Tarif affiché</dt><dd><?= e(number_format((float) $location['prix'], 2, ',', ' ')) ?> TND</dd></div>
                    </dl>
                <?php endif; ?>
                <p class="cf-market-request-summary__hint">La demande porte sur cet emplacement. Son attribution reste soumise à l’examen de votre dossier.</p>
            </aside>
        </div>
    </div>
</section>
