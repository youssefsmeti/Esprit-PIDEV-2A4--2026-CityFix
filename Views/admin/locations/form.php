<?php
$numero = (string) ($old['numero'] ?? ($location->getNumero() ?? ''));
$superficie = (string) ($old['superficie'] ?? ($location->getSuperficie() ?? ''));
$prix = (string) ($old['prix'] ?? ($location->getPrix() ?? '0.00'));
$disponibilite = (string) ($old['disponibilite'] ?? ($location->getDisponibilite() ?? 'disponible'));
$selectedMarket = (int) ($old['id_marche'] ?? ($location->getIdMarche() ?? 0));
?>
<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <a href="<?= e(url('admin_locations')) ?>">Emplacements</a> › <span aria-current="page"><?= $isEdit ? 'Modifier' : 'Nouveau' ?></span></nav>
        <h1><?= $isEdit ? 'Modifier un emplacement' : 'Nouvel emplacement' ?></h1>
    </div>
    <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_locations')) ?>">Retour à la liste</a>
</div>

<?php if ($errors !== []): ?>
    <div class="cf-alert cf-alert--error" role="alert">Veuillez corriger les erreurs indiquées dans le formulaire.</div>
<?php endif; ?>

<form method="post" action="<?= e(url($isEdit ? 'admin_location_update' : 'admin_location_store')) ?>" class="cf-card cf-form cf-form--admin" data-validate novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $location->getId() ?>"><?php endif; ?>

    <div class="cf-field">
        <label class="cf-label" for="id_marche">Marché <span class="cf-required">*</span></label>
        <select class="cf-select<?= invalid_class($errors, 'id_marche') ?>" id="id_marche" name="id_marche" required <?= aria_error($errors, 'id_marche', 'id_marche') ?>>
            <option value="">Sélectionner un marché</option>
            <?php foreach ($markets as $market): ?>
                <option value="<?= (int) $market['id'] ?>" <?= $selectedMarket === (int) $market['id'] ? 'selected' : '' ?>><?= e($market['nom']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'id_marche', 'id_marche') ?>
    </div>
    <div class="cf-form-row">
        <div class="cf-field">
            <label class="cf-label" for="numero">Numéro <span class="cf-required">*</span></label>
            <input class="cf-input<?= invalid_class($errors, 'numero') ?>" id="numero" name="numero" type="text" required maxlength="30" data-rule="location-number" value="<?= e($numero) ?>" <?= aria_error($errors, 'numero', 'numero') ?>>
            <?= field_error($errors, 'numero', 'numero') ?>
        </div>
        <div class="cf-field">
            <label class="cf-label" for="superficie">Superficie (m²) <span class="cf-required">*</span></label>
            <input class="cf-input<?= invalid_class($errors, 'superficie') ?>" id="superficie" name="superficie" type="number" required min="0.01" max="999999.99" step="0.01" data-rule="positive-decimal" value="<?= e($superficie) ?>" <?= aria_error($errors, 'superficie', 'superficie') ?>>
            <?= field_error($errors, 'superficie', 'superficie') ?>
        </div>
    </div>
    <div class="cf-form-row">
        <div class="cf-field">
            <label class="cf-label" for="prix">Prix (TND) <span class="cf-required">*</span></label>
            <input class="cf-input<?= invalid_class($errors, 'prix') ?>" id="prix" name="prix" type="number" required min="0" max="99999999.99" step="0.01" data-rule="nonnegative-decimal" value="<?= e($prix) ?>" <?= aria_error($errors, 'prix', 'prix') ?>>
            <?= field_error($errors, 'prix', 'prix') ?>
        </div>
        <div class="cf-field">
            <label class="cf-label" for="disponibilite">Disponibilité <span class="cf-required">*</span></label>
            <select class="cf-select<?= invalid_class($errors, 'disponibilite') ?>" id="disponibilite" name="disponibilite" required>
                <option value="disponible" <?= $disponibilite === 'disponible' ? 'selected' : '' ?>>Disponible</option>
                <option value="occupe" <?= $disponibilite === 'occupe' ? 'selected' : '' ?>>Occupé</option>
            </select>
            <?= field_error($errors, 'disponibilite', 'disponibilite') ?>
        </div>
    </div>
    <div class="cf-form-actions">
        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_locations')) ?>">Annuler</a>
        <button type="submit" class="cf-btn cf-btn--primary"><?= $isEdit ? 'Enregistrer les modifications' : 'Créer l’emplacement' ?></button>
    </div>
</form>
