<?php
$message = (string) ($old['message'] ?? $request->getMessage());
$selectedLocation = (int) ($old['location_id'] ?? $request->getLocationId());
$startDate = (string) ($old['start_date'] ?? ($request->getStartDate() ?? ''));
$endDate = (string) ($old['end_date'] ?? ($request->getEndDate() ?? ''));
?>
<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <a href="<?= e(url('admin_market_request_show', ['id' => $request->getId()])) ?>">Demande #<?= $request->getId() ?></a> › <span aria-current="page">Modifier</span></nav>
        <h1>Corriger la demande #<?= $request->getId() ?></h1>
        <p class="cf-text-muted cf-mb-0">Seuls le message et l’emplacement demandé peuvent être corrigés tant que la demande est en attente.</p>
    </div>
</div>

<?php if ($errors !== []): ?><div class="cf-alert cf-alert--error" role="alert">Veuillez corriger les erreurs indiquées dans le formulaire.</div><?php endif; ?>

<form method="post" action="<?= e(url('admin_market_request_update')) ?>" class="cf-card cf-form cf-form--admin" data-validate novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="id" value="<?= $request->getId() ?>">
    <div class="cf-field">
        <label class="cf-label" for="location_id">Emplacement demandé <span class="cf-required">*</span></label>
        <select class="cf-select<?= invalid_class($errors, 'location_id') ?>" id="location_id" name="location_id" required <?= aria_error($errors, 'location_id', 'location_id') ?>>
            <?php foreach ($locations as $location): ?>
                <option value="<?= (int) $location['id'] ?>" <?= $selectedLocation === (int) $location['id'] ? 'selected' : '' ?>>
                    <?= e($location['nom_marche']) ?> — <?= e($location['numero']) ?><?= $location['disponibilite'] !== 'disponible' ? ' (indisponible)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'location_id', 'location_id') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="message">Message <span class="cf-required">*</span></label>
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
            Cette période recoupe une ou plusieurs demandes existantes. Une réservation acceptée peut empêcher l’acceptation ; une demande en attente est un conflit potentiel. L’agent conserve la décision finale.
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
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_market_request_show', ['id' => $request->getId()])) ?>">Annuler</a>
        <button type="submit" class="cf-btn cf-btn--primary">Enregistrer les corrections</button>
    </div>
</form>
