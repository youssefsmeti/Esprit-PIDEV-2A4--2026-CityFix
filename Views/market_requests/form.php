<?php
$message = (string) ($old['message'] ?? ($isEdit ? $request->getMessage() : ''));
$selectedLocation = (int) ($old['location_id'] ?? ($isEdit ? $request->getLocationId() : $location['id']));
$startDate = (string) ($old['start_date'] ?? ($isEdit ? ($request->getStartDate() ?? '') : ''));
$endDate = (string) ($old['end_date'] ?? ($isEdit ? ($request->getEndDate() ?? '') : ''));
?>
<section class="cf-section">
    <div class="cf-container cf-container--narrow">
        <div class="cf-page-head">
            <div>
                <a class="cf-text-sm" href="<?= e(url($isEdit ? 'market_request_show' : 'market_show', $isEdit ? ['id' => $requestId] : ['id' => $location['id_marche']])) ?>">← Retour</a>
                <h1 class="cf-page-title"><?= $isEdit ? 'Modifier ma demande' : 'Demander un emplacement' ?></h1>
                <p class="cf-page-subtitle">Indiquez la période souhaitée et votre message ; un agent municipal examinera votre demande.</p>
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
            <div class="cf-field">
                <label class="cf-label" for="start_date">Date de début <span class="cf-required">*</span></label>
                <input class="cf-input<?= invalid_class($errors, 'start_date') ?>" id="start_date" name="start_date" type="date" required value="<?= e($startDate) ?>" <?= aria_error($errors, 'start_date', 'start_date') ?>>
                <?= field_error($errors, 'start_date', 'start_date') ?>
            </div>
            <div class="cf-field">
                <label class="cf-label" for="end_date">Date de fin (incluse) <span class="cf-required">*</span></label>
                <input class="cf-input<?= invalid_class($errors, 'end_date') ?>" id="end_date" name="end_date" type="date" required value="<?= e($endDate) ?>" <?= aria_error($errors, 'end_date', 'end_date') ?>>
                <?= field_error($errors, 'end_date', 'end_date') ?>
            </div>
            <?php if ($conflicts !== []): ?>
                <div class="cf-alert cf-alert--warning" role="status">
                    Cette période recoupe une ou plusieurs demandes existantes. Une réservation acceptée peut empêcher l’acceptation ; une demande en attente est un conflit potentiel. Votre demande peut être envoyée et l’agent conserve la décision finale.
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
            <div class="cf-form-actions">
                <a class="cf-btn cf-btn--outline" href="<?= e(url($isEdit ? 'market_request_show' : 'market_show', $isEdit ? ['id' => $requestId] : ['id' => $location['id_marche']])) ?>">Annuler</a>
                <button type="submit" class="cf-btn cf-btn--primary"><?= $isEdit ? 'Enregistrer la demande' : 'Envoyer la demande' ?></button>
            </div>
        </form>
    </div>
</section>
