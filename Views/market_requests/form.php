<?php
$message = (string) ($old['message'] ?? ($isEdit ? $request->getMessage() : ''));
$selectedLocation = (int) ($old['location_id'] ?? ($isEdit ? $request->getLocationId() : $location['id']));
?>
<section class="cf-section">
    <div class="cf-container cf-container--narrow">
        <div class="cf-page-head">
            <div>
                <a class="cf-text-sm" href="<?= e(url($isEdit ? 'market_request_show' : 'market_show', $isEdit ? ['id' => $requestId] : ['id' => $location['id_marche']])) ?>">← Retour</a>
                <h1 class="cf-page-title"><?= $isEdit ? 'Modifier ma demande' : 'Demander un emplacement' ?></h1>
                <p class="cf-page-subtitle">Renseignez votre message ; votre demande sera examinée par un agent municipal.</p>
            </div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="cf-alert cf-alert--error" role="alert">Veuillez corriger les erreurs indiquées dans le formulaire.</div>
        <?php endif; ?>

        <?php if (!$isEdit): ?>
            <div class="cf-card">
                <h2 class="cf-card__title"><?= e($location['nom_marche']) ?> — emplacement <?= e($location['numero']) ?></h2>
                <p class="cf-text-muted cf-mb-0"><?= e($location['superficie']) ?> m² · <?= e(number_format((float) $location['prix'], 2, ',', ' ')) ?> TND</p>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url($isEdit ? 'market_request_update' : 'market_request_store')) ?>" class="cf-card cf-form" data-validate novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $requestId ?>">
                <div class="cf-field">
                    <label class="cf-label" for="location_id">Emplacement demandé <span class="cf-required">*</span></label>
                    <select class="cf-select<?= invalid_class($errors, 'location_id') ?>" id="location_id" name="location_id" required <?= aria_error($errors, 'location_id', 'location_id') ?>>
                        <?php foreach ($locations as $option): ?>
                            <option value="<?= (int) $option['id'] ?>" <?= $selectedLocation === (int) $option['id'] ? 'selected' : '' ?>>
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
                <textarea class="cf-textarea<?= invalid_class($errors, 'message') ?>" id="message" name="message" rows="6" required maxlength="2000" <?= aria_error($errors, 'message', 'message') ?>><?= e($message) ?></textarea>
                <?= field_error($errors, 'message', 'message') ?>
            </div>
            <div class="cf-form-actions">
                <a class="cf-btn cf-btn--outline" href="<?= e(url($isEdit ? 'market_request_show' : 'market_show', $isEdit ? ['id' => $requestId] : ['id' => $location['id_marche']])) ?>">Annuler</a>
                <button type="submit" class="cf-btn cf-btn--primary"><?= $isEdit ? 'Enregistrer la demande' : 'Envoyer la demande' ?></button>
            </div>
        </form>
    </div>
</section>
