<?php
$nom = (string) ($old['nom'] ?? ($market->getNom() ?? ''));
$adresse = (string) ($old['adresse'] ?? ($market->getAdresse() ?? ''));
$description = (string) ($old['description'] ?? ($market->getDescription() ?? ''));
$statut = (string) ($old['statut'] ?? ($market->getStatut() ?? 'actif'));
?>
<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <a href="<?= e(url('admin_markets')) ?>">Marchés</a> › <span aria-current="page"><?= $isEdit ? 'Modifier' : 'Nouveau' ?></span></nav>
        <h1><?= $isEdit ? 'Modifier un marché' : 'Nouveau marché' ?></h1>
    </div>
    <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_markets')) ?>">Retour à la liste</a>
</div>

<?php if ($errors !== []): ?>
    <div class="cf-alert cf-alert--error" role="alert">Veuillez corriger les erreurs indiquées dans le formulaire.</div>
<?php endif; ?>

<form method="post" action="<?= e(url($isEdit ? 'admin_market_update' : 'admin_market_store')) ?>" class="cf-card cf-form cf-form--admin" data-validate novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $market->getId() ?>"><?php endif; ?>

    <div class="cf-field">
        <label class="cf-label" for="nom">Nom du marché <span class="cf-required">*</span></label>
        <input class="cf-input<?= invalid_class($errors, 'nom') ?>" id="nom" name="nom" type="text" required minlength="2" maxlength="100" data-rule="market-name" value="<?= e($nom) ?>" <?= aria_error($errors, 'nom', 'nom') ?>>
        <?= field_error($errors, 'nom', 'nom') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="adresse">Adresse <span class="cf-required">*</span></label>
        <input class="cf-input<?= invalid_class($errors, 'adresse') ?>" id="adresse" name="adresse" type="text" required maxlength="255" value="<?= e($adresse) ?>" <?= aria_error($errors, 'adresse', 'adresse') ?>>
        <?= field_error($errors, 'adresse', 'adresse') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="description">Description <span class="cf-required">*</span></label>
        <textarea class="cf-textarea<?= invalid_class($errors, 'description') ?>" id="description" name="description" required maxlength="60000" rows="5" <?= aria_error($errors, 'description', 'description') ?>><?= e($description) ?></textarea>
        <?= field_error($errors, 'description', 'description') ?>
    </div>
    <div class="cf-field">
        <label class="cf-label" for="statut">Statut</label>
        <select class="cf-select<?= invalid_class($errors, 'statut') ?>" id="statut" name="statut" required>
            <option value="actif" <?= $statut === 'actif' ? 'selected' : '' ?>>Actif — visible publiquement</option>
            <option value="inactif" <?= $statut === 'inactif' ? 'selected' : '' ?>>Inactif — masqué du public</option>
        </select>
        <?= field_error($errors, 'statut', 'statut') ?>
    </div>
    <div class="cf-form-actions">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_markets')) ?>">Annuler</a>
        <button type="submit" class="cf-btn cf-btn--primary"><?= $isEdit ? 'Enregistrer les modifications' : 'Créer le marché' ?></button>
    </div>
</form>
