<section class="cf-section cf-section--tight">
    <div class="cf-container cf-stack cf-document-request-page">
        <header class="cf-page-head cf-document-request-page__head">
            <div>
                <nav class="cf-breadcrumb" aria-label="Fil d’Ariane">
                    <a href="<?= e(url('documents')) ?>">Documents</a>
                    <span aria-hidden="true">›</span>
                    <a href="<?= e(url('my_requests')) ?>">Mes demandes</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page"><?= $editing ? 'Modifier' : 'Nouvelle demande' ?></span>
                </nav>
                <p class="cf-eyebrow"><?= $editing ? 'Mise à jour du dossier' : 'Démarche en ligne' ?></p>
                <h1><?= $editing ? 'Modifier ma demande' : 'Nouvelle demande de document' ?></h1>
                <p class="cf-text-muted cf-mb-0">Choisissez le document souhaité et consultez les justificatifs requis avant l’envoi.</p>
            </div>
        </header>

        <?php if ($types === []): ?>
            <div class="cf-card cf-empty-state" role="status">
                <span class="cf-icon-box cf-icon-box--navy"><?= icon('info') ?></span>
                <div class="cf-empty-state__content">
                    <h2>Aucun document disponible pour le moment</h2>
                    <p>Vous pourrez créer une demande lorsqu’un type de document sera publié.</p>
                </div>
            </div>
        <?php else: ?>
            <?php if (!$editing): ?>
                <ol class="cf-document-request-steps" aria-label="Étapes de la demande">
                    <li><span class="cf-document-request-steps__number">1</span><span>Type du document</span></li>
                    <li><span class="cf-document-request-steps__number">2</span><span>Pièces justificatives</span></li>
                    <li><span class="cf-document-request-steps__number">3</span><span>Envoi</span></li>
                </ol>
            <?php endif; ?>

            <form method="post" action="<?= e(url($editing ? 'request_update' : 'request_store')) ?>" class="cf-card cf-form cf-request-form cf-document-request-form" <?= $editing ? '' : 'enctype="multipart/form-data"' ?> data-validate novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) ($old['id'] ?? 0) ?>"><?php endif; ?>

                <div class="cf-request-form__intro">
                    <span class="cf-icon-box cf-icon-box--blue"><?= icon('info') ?></span>
                    <div>
                        <h2 class="cf-card__title"><?= $editing ? 'Modification de la demande' : 'Préparez votre dossier' ?></h2>
                        <p class="cf-text-sm cf-text-muted cf-mb-0">
                            <?= $editing
                                ? 'Vous pouvez modifier le type de document demandé. Les pièces justificatives se gèrent ensuite depuis la fiche du dossier.'
                                : 'Joignez les pièces justificatives au format PDF, JPG ou PNG (5 Mo maximum par fichier). Un contrôle automatique vous indiquera les éventuelles pièces manquantes.' ?>
                        </p>
                    </div>
                </div>

                <div class="cf-field">
                    <label class="cf-label" for="document_type_id">Type de document <span class="cf-required">*</span></label>
                    <?php $selectedTypeId = (int) ($old['document_type_id'] ?? 0); ?>
                    <select class="cf-select<?= invalid_class($errors, 'document_type_id') ?>"
                            id="document_type_id"
                            name="document_type_id"
                            required
                            aria-describedby="document_type_id-error"
                            <?php if (!$editing && !empty($requiredMap)): ?>data-required-map="<?= e(json_encode($requiredMap, JSON_UNESCAPED_UNICODE)) ?>"<?php endif; ?>>
                        <option value="">Choisir un document</option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= (int) $type->getId() ?>" <?= $selectedTypeId === $type->getId() ? 'selected' : '' ?>>
                                <?= e($type->getName()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'document_type_id', 'document_type_id') ?>
                </div>

                <?php if (!$editing): ?>
                    <?php $preselectedReqs = $requiredMap[$selectedTypeId] ?? []; ?>
                    <section class="cf-document-request-attachments" id="cf-request-attachments-box" aria-labelledby="cf-request-attachments-title">
                        <div class="cf-document-request-attachments__heading">
                            <div>
                                <span class="cf-eyebrow">Étape 2</span>
                                <h2 class="cf-card__title" id="cf-request-attachments-title">Pièces justificatives</h2>
                            </div>
                            <span class="cf-icon-box cf-icon-box--green"><?= icon('file') ?></span>
                        </div>
                        <p class="cf-field-hint cf-mb-0">Formats acceptés : PDF, JPG, JPEG et PNG. Taille maximale : 5 Mo par fichier.</p>
                        <div class="cf-document-request-attachments__list" id="cf-request-attachments-list">
                            <?php if ($preselectedReqs !== []): ?>
                                <?php foreach ($preselectedReqs as $idx => $reqLabel): ?>
                                    <div class="cf-field cf-upload-slot">
                                        <label class="cf-label" for="attachment-slot-<?= (int) $idx ?>"><?= e($reqLabel) ?></label>
                                        <label class="cf-upload-dropzone" for="attachment-slot-<?= (int) $idx ?>" data-file-dropzone>
                                            <span class="cf-upload-dropzone__icon" aria-hidden="true"></span>
                                            <span class="cf-upload-dropzone__copy"><strong>Glissez-déposez un fichier</strong><span>ou cliquez pour le sélectionner</span></span>
                                            <span class="cf-upload-dropzone__meta" aria-live="polite">
                                                <span data-file-name>Aucun fichier sélectionné</span>
                                                <span data-file-size>PDF, JPG ou PNG · 5 Mo maximum</span>
                                            </span>
                                            <input class="cf-upload-input" type="file" id="attachment-slot-<?= (int) $idx ?>" name="attachments[<?= (int) $idx ?>]" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-file-input>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="cf-text-sm cf-text-muted cf-mb-0">Sélectionnez un type de document pour afficher les justificatifs associés. Vous pourrez aussi joindre une pièce complémentaire facultative.</p>
                            <?php endif; ?>
                        </div>
                        <div class="cf-field cf-upload-slot">
                            <label class="cf-label" for="attachment-slot-extra">Pièce complémentaire <span class="cf-label__optional">(facultatif)</span></label>
                            <label class="cf-upload-dropzone" for="attachment-slot-extra" data-file-dropzone>
                                <span class="cf-upload-dropzone__icon" aria-hidden="true"></span>
                                <span class="cf-upload-dropzone__copy"><strong>Glissez-déposez un fichier</strong><span>ou cliquez pour le sélectionner</span></span>
                                <span class="cf-upload-dropzone__meta" aria-live="polite">
                                    <span data-file-name>Aucun fichier sélectionné</span>
                                    <span data-file-size>PDF, JPG ou PNG · 5 Mo maximum</span>
                                </span>
                                <input class="cf-upload-input" type="file" id="attachment-slot-extra" name="attachments[extra]" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-file-input>
                            </label>
                        </div>
                    </section>
                <?php endif; ?>

                <div class="cf-form-actions">
                    <a class="cf-btn cf-btn--outline" href="<?= e(url($editing ? 'request_show' : 'documents', $editing ? ['id' => (int) ($old['id'] ?? 0)] : [])) ?>">Annuler</a>
                    <button class="cf-btn cf-btn--primary" type="submit"><?= $editing ? 'Enregistrer' : 'Envoyer la demande' ?></button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>
