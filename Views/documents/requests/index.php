<?php
/**
 * Views/documents/requests/index.php — listes des demandes citoyennes, agent ou Back Office.
 * Variables : listes de demandes, filtres et paramètres de navigation préparés par DocumentController.
 */
?>
<section class="cf-section cf-section--tight">
    <div class="cf-container cf-stack<?= !empty($agentView) ? ' cf-agent-dashboard' : '' ?><?= !$staffView && empty($agentView) ? ' cf-document-request-list' : '' ?>">
        <?php if (!empty($agentView)): ?>
            <header class="cf-agent-hero">
                <div>
                    <span class="cf-eyebrow">ESPACE PROFESSIONNEL · AGENT MUNICIPAL</span>
                    <h1>Espace agent</h1>
                    <p class="cf-text-muted cf-mb-0">Consultez la file commune, prenez une demande en charge et suivez vos dossiers attribués.</p>
                </div>
                <span class="cf-icon-box cf-icon-box--dark cf-icon-box--lg"><?= icon('building', 'cf-icon cf-icon--lg') ?></span>
            </header>
        <?php else: ?>
        <div class="cf-page-head">
            <div>
                <?php if (!$staffView): ?><p class="cf-eyebrow cf-document-request-list__eyebrow">Espace citoyen · suivi des dossiers</p><?php endif; ?>
                <h1><?= !empty($agentView) ? 'Espace agent' : (!$staffView ? 'Mes demandes' : 'Demandes de documents') ?></h1>
                <p class="cf-text-muted cf-mb-0"><?= !empty($agentView) ? 'Prenez en charge une demande disponible ou poursuivez le traitement de vos demandes.' : (!$staffView ? 'Suivez le statut de vos démarches administratives.' : 'Consultez et filtrez les demandes reçues.') ?></p>
            </div>
            <?php if (!$staffView): ?>
                <a class="cf-btn cf-btn--primary" href="<?= e(url('request_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Nouvelle demande</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <form class="cf-card cf-filters<?= !$staffView && empty($agentView) ? ' cf-document-request-list__filters' : '' ?>" method="get" action="index.php" aria-label="Filtrer les demandes">
            <input type="hidden" name="action" value="<?= e($requestListAction) ?>">
            <div class="cf-filters__field">
                <label class="cf-label" for="request-status">Statut</label>
                <select class="cf-select" id="request-status" name="status">
                    <option value="">Tous les statuts</option>
                    <?php foreach ($statusLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!empty($priorityLabels)): ?>
                <div class="cf-filters__field">
                    <label class="cf-label" for="request-priority">Priorité</label>
                    <select class="cf-select" id="request-priority" name="priority">
                        <option value="">Toutes les priorités</option>
                        <?php foreach ($priorityLabels as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($priority ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?php if ($showAssignmentFilter ?? $staffView): ?>
                <div class="cf-filters__field">
                    <label class="cf-label" for="request-assigned">Attribution</label>
                    <select class="cf-select" id="request-assigned" name="assigned">
                        <option value="">Toutes les demandes</option>
                        <option value="none" <?= $assigned === 'none' ? 'selected' : '' ?>>À traiter (non attribuées)</option>
                    </select>
                </div>
            <?php endif; ?>
            <button type="submit" class="cf-btn cf-btn--secondary">Filtrer</button>
            <a class="cf-btn cf-btn--ghost" href="<?= e(url($requestListAction)) ?>">Réinitialiser</a>
        </form>

        <?php if (!empty($agentView)): ?>
            <section class="cf-agent-stats" aria-label="Statistiques des demandes">
                <article class="cf-card cf-agent-stat cf-agent-stat--queue">
                    <span class="cf-icon-box cf-icon-box--green" aria-hidden="true"><?= icon('file') ?></span>
                    <div class="cf-agent-stat__copy">
                        <span class="cf-agent-stat__label">Nouvelles demandes disponibles</span>
                        <span class="cf-text-sm cf-text-muted">dans la file commune</span>
                    </div>
                    <strong><?= (int) $agentLists[0]['total'] ?></strong>
                </article>
                <article class="cf-card cf-agent-stat cf-agent-stat--assigned">
                    <span class="cf-icon-box cf-icon-box--blue" aria-hidden="true"><?= icon('user') ?></span>
                    <div class="cf-agent-stat__copy">
                        <span class="cf-agent-stat__label">Mes demandes</span>
                        <span class="cf-text-sm cf-text-muted">attribuées à votre compte</span>
                    </div>
                    <strong><?= (int) $agentLists[1]['total'] ?></strong>
                </article>
            </section>
            <div class="cf-stack">
                <?php foreach ($agentLists as $list): ?>
                    <section class="cf-card cf-card--flush cf-agent-list" aria-labelledby="agent-list-<?= $list['isQueue'] ? 'queue' : 'mine' ?>">
                        <div class="cf-card__header cf-card__header--padded cf-agent-list__header">
                            <div>
                                <span class="cf-eyebrow"><?= $list['isQueue'] ? 'FILE COMMUNE' : 'SUIVI PERSONNEL' ?></span>
                                <h2 class="cf-card__title" id="agent-list-<?= $list['isQueue'] ? 'queue' : 'mine' ?>"><?= e($list['title']) ?></h2>
                                <p class="cf-text-sm cf-text-muted cf-mb-0"><?= e($list['description']) ?></p>
                            </div>
                            <span class="cf-agent-list__count"><?= (int) $list['total'] ?> <?= $list['total'] === 1 ? 'demande' : 'demandes' ?></span>
                        </div>
                        <div class="cf-table-wrap">
                            <table class="cf-table cf-agent-table">
                                <caption class="cf-sr-only"><?= e($list['title']) ?></caption>
                                <thead>
                                    <tr>
                                        <th scope="col">N°</th>
                                        <th scope="col">Citoyen</th>
                                        <th scope="col">Document</th>
                                        <th scope="col">Priorité</th>
                                        <th scope="col">Créée le</th>
                                        <th scope="col">Statut</th>
                                        <th scope="col">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if ($list['requests'] === []): ?>
                                    <tr><td colspan="7" class="cf-table__empty"><?= $list['isQueue'] ? 'Aucune nouvelle demande disponible.' : 'Aucune demande ne vous est attribuée.' ?></td></tr>
                                <?php endif; ?>
                                <?php foreach ($list['requests'] as $request): ?>
                                    <tr>
                                        <td>#<?= (int) $request->getId() ?></td>
                                        <td><?= e($request->getUserName()) ?></td>
                                        <td><?= e($request->getDocumentTypeName()) ?></td>
                                        <td><span class="cf-badge <?= e($request->getPriorityClass()) ?>"><?= e($request->getPriorityLabel()) ?></span></td>
                                        <td><?= e(fr_date($request->getCreatedAt(), true)) ?></td>
                                        <td><span class="cf-badge <?= e($request->getStatusClass()) ?> cf-badge--request-<?= e($request->getStatus()) ?>"><?= e($request->getStatusLabel()) ?></span></td>
                                        <td>
                                            <?php if ($list['isQueue']): ?>
                                                <?php if ($request->getUserId() === $currentAgentId): ?>
                                                    <span class="cf-badge cf-badge--neutral">Votre demande</span>
                                                <?php else: ?>
                                                    <form method="post" action="<?= e(url('agent_request_claim')) ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                        <input type="hidden" name="id" value="<?= (int) $request->getId() ?>">
                                                        <button class="cf-btn cf-btn--primary" type="submit"><?= icon('check-circle', 'cf-icon cf-icon--sm') ?> Prendre en charge</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <a class="cf-btn cf-btn--outline" href="<?= e(url('agent_request_show', ['id' => $request->getId()])) ?>">Détails</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="cf-table-footer">
                            <span class="cf-text-sm cf-text-muted">
                                <?= $list['total'] > 0 ? 'Affichage de ' . ($list['offset'] + 1) . ' à ' . ($list['offset'] + count($list['requests'])) . ' sur ' . $list['total'] : '0 demande' ?>
                            </span>
                            <?php if ($list['pages'] > 1): ?>
                                <nav class="cf-pagination" aria-label="Pagination">
                                    <?php for ($p = 1; $p <= $list['pages']; $p++): ?>
                                        <?php if ($p === $list['page']): ?>
                                            <span aria-current="page"><?= $p ?></span>
                                        <?php else: ?>
                                            <a href="<?= e(url('agent_requests', array_filter(['status' => $status, 'priority' => $priority ?? '', 'page' => $p], static fn ($value) => $value !== '' && $value !== 1))) ?>"><?= $p ?></a>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                </nav>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
        <?php if (!$staffView && $requests === []): ?>
            <section class="cf-card cf-document-request-list__empty" role="status" aria-labelledby="document-request-empty-title">
                <span class="cf-icon-box cf-icon-box--navy cf-icon-box--lg"><?= icon($status !== '' || (($priority ?? '') !== '') ? 'search' : 'file', 'cf-icon cf-icon--lg') ?></span>
                <div>
                    <h2 id="document-request-empty-title"><?= $status !== '' || (($priority ?? '') !== '') ? 'Aucun résultat pour ces filtres' : 'Aucune demande pour le moment' ?></h2>
                    <p class="cf-text-muted"><?= $status !== '' || (($priority ?? '') !== '') ? 'Aucune demande ne correspond aux filtres sélectionnés.' : 'Vos demandes de documents apparaîtront ici après leur envoi.' ?></p>
                    <?php if ($status !== '' || (($priority ?? '') !== '')): ?>
                        <a class="cf-btn cf-btn--outline" href="<?= e(url($requestListAction)) ?>"><?= icon('arrow-left', 'cf-icon cf-icon--sm') ?> Réinitialiser les filtres</a>
                    <?php else: ?>
                        <a class="cf-btn cf-btn--primary" href="<?= e(url('request_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Nouvelle demande</a>
                    <?php endif; ?>
                </div>
            </section>
        <?php else: ?>
        <div class="cf-card cf-card--flush<?= !$staffView ? ' cf-document-request-list__card' : '' ?>">
            <div class="cf-table-wrap">
                <table class="cf-table<?= !$staffView ? ' cf-document-request-list__table' : '' ?>">
                    <caption class="cf-sr-only"><?= $staffView ? 'Liste des demandes' : 'Mes demandes' ?></caption>
                    <thead>
                        <tr>
                            <th scope="col">N°</th>
                            <?php if ($staffView): ?><th scope="col">Citoyen</th><?php endif; ?>
                            <th scope="col">Document</th>
                            <?php if (!$staffView): ?><th scope="col">Référence</th><?php endif; ?>
                            <th scope="col">Priorité</th>
                            <th scope="col">Statut</th>
                            <?php if ($staffView): ?><th scope="col">Agent responsable</th><?php endif; ?>
                            <th scope="col">Créée le</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($requests === []): ?>
                        <tr><td colspan="<?= $staffView ? 8 : 7 ?>" class="cf-table__empty">Aucune demande à afficher.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($requests as $request): ?>
                        <tr>
                            <td>#<?= (int) $request->getId() ?></td>
                            <?php if ($staffView): ?><td><?= e($request->getUserName()) ?><br><span class="cf-text-sm cf-text-muted"><?= e($request->getUserEmail()) ?></span></td><?php endif; ?>
                            <td><?= e($request->getDocumentTypeName()) ?></td>
                            <?php if (!$staffView): ?>
                                <td><?= $request->getAttestationReference() !== null ? '<code>' . e($request->getAttestationReference()) . '</code>' : '<span class="cf-text-muted">—</span>' ?></td>
                            <?php endif; ?>
                            <td><span class="cf-badge <?= e($request->getPriorityClass()) ?>"><?= e($request->getPriorityLabel()) ?></span></td>
                            <td><span class="cf-badge <?= e($request->getStatusClass()) ?> cf-badge--request-<?= e($request->getStatus()) ?>"><?= e($request->getStatusLabel()) ?></span></td>
                            <?php if ($staffView): ?><td><?= $request->getAgentName() !== '' ? e($request->getAgentName()) : '<span class="cf-text-muted">Non attribuée</span>' ?></td><?php endif; ?>
                            <td><?= e(fr_date($request->getCreatedAt(), true)) ?></td>
                            <td>
                                <div class="cf-row cf-document-request-list__actions">
                                    <a class="cf-btn cf-btn--outline" href="<?= e(url($requestDetailAction, ['id' => $request->getId()])) ?>">Détails</a>
                                    <?php if (!$staffView): ?>
                                        <a class="cf-btn cf-btn--ghost" href="<?= e(url('attestation_download', ['id' => $request->getId(), 'mode' => 'download'])) ?>" title="Télécharger l’attestation PDF">Attestation PDF</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="cf-table-footer">
                <span class="cf-text-sm cf-text-muted">
                    <?= $total > 0 ? 'Affichage de ' . ($offset + 1) . ' à ' . ($offset + count($requests)) . ' sur ' . $total : '0 demande' ?>
                </span>
                <?php if ($pages > 1): ?>
                    <nav class="cf-pagination" aria-label="Pagination">
                        <?php for ($p = 1; $p <= $pages; $p++): ?>
                            <?php if ($p === $page): ?>
                                <span aria-current="page"><?= $p ?></span>
                            <?php else: ?>
                                <a href="<?= e(url($requestListAction, array_filter(['status' => $status, 'priority' => $priority ?? '', 'assigned' => ($showAssignmentFilter ?? $staffView) ? $assigned : '', 'page' => $p], static fn ($value) => $value !== '' && $value !== 1))) ?>"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
