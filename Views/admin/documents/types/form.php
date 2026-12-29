<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d’Ariane"><a href="<?= e(url('admin_document_types')) ?>">Types de documents</a> › <span aria-current="page"><?= e($formTitle) ?></span></nav>
        <h1><?= e($formTitle) ?></h1>
    </div>
</div>

<?php if ($errors !== []): ?><div class="cf-alert cf-alert--error" role="alert">Veuillez corriger les champs signalés.</div><?php endif; ?>

<form method="post" action="<?= e(url($formAction)) ?>" class="cf-card cf-form cf-form--admin" data-validate novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) ($old['id'] ?? 0) ?>"><?php endif; ?>
    <div class="cf-field">
        <label class="cf-label" for="name">Nom <span class="cf-required">*</span></label>
        <input class="cf-input<?= invalid_class($errors, 'name') ?>" type="text" id="name" name="name" value="<?= e($old['name'] ?? '') ?>" required minlength="2" maxlength="150" aria-describedby="name-error">
        <?= field_error($errors, 'name', 'name') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="description">Description</label>
        <textarea class="cf-textarea<?= invalid_class($errors, 'description') ?>" id="description" name="description" maxlength="10000" aria-describedby="description-error"><?= e($old['description'] ?? '') ?></textarea>
        <?= field_error($errors, 'description', 'description') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="required_documents">Pièces justificatives (une par ligne) <span class="cf-required">*</span></label>
        <textarea class="cf-textarea<?= invalid_class($errors, 'required_documents') ?>" id="required_documents" name="required_documents" required maxlength="10000" aria-describedby="required_documents-error"><?= e($old['required_documents'] ?? '') ?></textarea>
        <?= field_error($errors, 'required_documents', 'required_documents') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="processing_delay">Délai indicatif (jours)</label>
        <input class="cf-input<?= invalid_class($errors, 'processing_delay') ?>" type="number" id="processing_delay" name="processing_delay" value="<?= e($old['processing_delay'] ?? '0') ?>" min="0" max="3650" step="1" required aria-describedby="processing_delay-error">
        <?= field_error($errors, 'processing_delay', 'processing_delay') ?>
    </div>
    <div class="cf-form-actions">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_document_types')) ?>">Annuler</a>
        <button class="cf-btn cf-btn--primary" type="submit"><?= $editing ? 'Enregistrer' : 'Créer le type' ?></button>
    </div>
</form>
