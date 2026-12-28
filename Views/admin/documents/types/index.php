<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d’Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <span aria-current="page">Types de documents</span></nav>
        <h1>Types de documents</h1>
        <p class="cf-text-muted cf-mb-0">Gérez le catalogue visible par les citoyens.</p>
    </div>
    <a class="cf-btn cf-btn--primary" href="<?= e(url('admin_document_type_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Ajouter un type</a>
</div>

<div class="cf-card cf-card--flush">
    <div class="cf-table-wrap">
        <table class="cf-table">
            <caption class="cf-sr-only">Types de documents administratifs</caption>
            <thead><tr><th scope="col">Nom</th><th scope="col">Délai</th><th scope="col">Demandes liées</th><th scope="col">État</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            <?php if ($types === []): ?><tr><td colspan="5" class="cf-table__empty">Aucun type de document.</td></tr><?php endif; ?>
            <?php foreach ($types as $type): ?>
                <tr>
                    <td><strong><?= e($type->getName()) ?></strong><br><span class="cf-text-sm cf-text-muted"><?= e($type->getDescription()) ?></span></td>
                    <td><?= $type->getProcessingDelay() > 0 ? e($type->getProcessingDelay()) . ' jour(s)' : 'Non précisé' ?></td>
                    <td><?= (int) $type->getRequestCount() ?></td>
                    <td><span class="cf-status cf-status--<?= $type->isActive() ? 'actif' : 'inactif' ?>"><?= $type->isActive() ? 'Actif' : 'Inactif' ?></span></td>
                    <td><div class="cf-table__actions">
                        <a class="cf-btn cf-btn--outline" href="<?= e(url('admin_document_type_edit', ['id' => $type->getId()])) ?>">Modifier</a>
                        <form method="post" action="<?= e(url('admin_document_type_toggle')) ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= (int) $type->getId() ?>">
                            <button class="cf-btn cf-btn--ghost" type="submit"><?= $type->isActive() ? 'Désactiver' : 'Activer' ?></button>
                        </form>
                        <?php if ($type->getRequestCount() === 0): ?>
                            <form method="post" action="<?= e(url('admin_document_type_delete')) ?>" data-confirm="Supprimer définitivement ce type de document ?">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= (int) $type->getId() ?>">
                                <button class="cf-btn cf-btn--danger-outline" type="submit">Supprimer</button>
                            </form>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
