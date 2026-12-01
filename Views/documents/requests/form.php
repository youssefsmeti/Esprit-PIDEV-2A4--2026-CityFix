<section class="cf-section cf-section--tight">
    <div class="cf-container cf-stack">
        <div class="cf-page-head">
            <div>
                <nav class="cf-breadcrumb" aria-label="Fil d’Ariane"><a href="<?= e(url('documents')) ?>">Documents</a> › <a href="<?= e(url('my_requests')) ?>">Mes demandes</a> › <span aria-current="page"><?= $editing ? 'Modifier' : 'Nouvelle demande' ?></span></nav>
                <h1><?= $editing ? 'Modifier ma demande' : 'Nouvelle demande de document' ?></h1>
                <p class="cf-text-muted cf-mb-0">Choisissez le document souhaité et consultez les justificatifs requis avant l’envoi.</p>
            </div>
        </div>

        <?php if ($types === []): ?>
            <div class="cf-card cf-empty-state" role="status">
                <span class="cf-icon-box cf-icon-box--navy"><?= icon('info') ?></span>
                <div class="cf-empty-state__content">
                    <h2>Aucun document disponible pour le moment</h2>
                    <p>Vous pourrez créer une demande lorsqu’un type de document sera publié.</p>
                </div>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url($editing ? 'request_update' : 'request_store')) ?>" class="cf-card cf-form cf-request-form" data-validate novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) ($old['id'] ?? 0) ?>"><?php endif; ?>
                <div class="cf-request-form__intro">
                    <span class="cf-icon-box cf-icon-box--blue"><?= icon('info') ?></span>
                    <div>
                        <h2 class="cf-card__title">Avant d’envoyer votre demande</h2>
                        <p class="cf-text-sm cf-text-muted cf-mb-0">Consultez les justificatifs du document choisi. Le dépôt de fichiers n’est pas encore disponible.</p>
                    </div>
                </div>
                <div class="cf-field">
                    <label class="cf-label" for="document_type_id">Type de document <span class="cf-required">*</span></label>
                    <select class="cf-select<?= invalid_class($errors, 'document_type_id') ?>" id="document_type_id" name="document_type_id" required aria-describedby="document_type_id-error">
                        <option value="">Choisir un document</option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= (int) $type->getId() ?>" <?= (int) ($old['document_type_id'] ?? 0) === $type->getId() ? 'selected' : '' ?>>
                                <?= e($type->getName()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'document_type_id', 'document_type_id') ?>
                </div>
                <p class="cf-text-sm cf-text-muted">Les pièces indiquées dans le catalogue sont à préparer pour le traitement de votre demande.</p>
                <div class="cf-form-actions">
                    <a class="cf-btn cf-btn--outline" href="<?= e(url($editing ? 'request_show' : 'documents', $editing ? ['id' => (int) ($old['id'] ?? 0)] : [])) ?>">Annuler</a>
                    <button class="cf-btn cf-btn--primary" type="submit"><?= $editing ? 'Enregistrer' : 'Envoyer la demande' ?></button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>
