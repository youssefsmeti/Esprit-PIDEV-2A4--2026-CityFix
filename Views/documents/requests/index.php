<?php
/**
 * Views/documents/requests/index.php — liste des demandes (espace citoyen ou Back Office).
 * Variables : $requests, $status, $statusLabels, $assigned, $total, $page, $pages, $offset, $staffView.
 */
?>
<section class="<?= $staffView ? '' : 'cf-section' ?>">
    <div class="<?= $staffView ? 'cf-stack' : 'cf-container cf-stack' ?>">
        <div class="cf-page-head">
            <div>
                <h1><?= $staffView ? 'Demandes de documents' : 'Mes demandes' ?></h1>
                <p class="cf-text-muted cf-mb-0"><?= $staffView ? 'Consultez et filtrez les demandes reçues.' : 'Suivez le statut de vos démarches administratives.' ?></p>
            </div>
            <?php if (!$staffView): ?>
                <a class="cf-btn cf-btn--primary" href="<?= e(url('request_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Nouvelle demande</a>
            <?php endif; ?>
        </div>

        <form class="cf-card cf-filters" method="get" action="index.php" aria-label="Filtrer les demandes">
            <input type="hidden" name="action" value="<?= $staffView ? 'admin_document_requests' : 'my_requests' ?>">
            <label class="cf-label" for="request-status">Statut</label>
            <select class="cf-select" id="request-status" name="status">
                <option value="">Tous les statuts</option>
                <?php foreach ($statusLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($staffView): ?>
                <label class="cf-label" for="request-assigned">Attribution</label>
                <select class="cf-select" id="request-assigned" name="assigned">
                    <option value="">Toutes les demandes</option>
                    <option value="none" <?= $assigned === 'none' ? 'selected' : '' ?>>À traiter (non attribuées)</option>
                    <option value="me" <?= $assigned === 'me' ? 'selected' : '' ?>>Qui me sont attribuées</option>
                </select>
            <?php endif; ?>
            <button type="submit" class="cf-btn cf-btn--secondary">Filtrer</button>
            <a class="cf-btn cf-btn--ghost" href="<?= e(url($staffView ? 'admin_document_requests' : 'my_requests')) ?>">Réinitialiser</a>
        </form>

        <div class="cf-card cf-card--flush">
            <div class="cf-table-wrap">
                <table class="cf-table">
                    <caption class="cf-sr-only"><?= $staffView ? 'Liste des demandes' : 'Mes demandes' ?></caption>
                    <thead>
                        <tr>
                            <th scope="col">N°</th>
                            <?php if ($staffView): ?><th scope="col">Citoyen</th><?php endif; ?>
                            <th scope="col">Document</th>
                            <th scope="col">Statut</th>
                            <?php if ($staffView): ?><th scope="col">Agent responsable</th><?php endif; ?>
                            <th scope="col">Créée le</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($requests === []): ?>
                        <tr><td colspan="<?= $staffView ? 7 : 5 ?>" class="cf-table__empty">Aucune demande à afficher.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($requests as $request): ?>
                        <tr>
                            <td>#<?= (int) $request->getId() ?></td>
                            <?php if ($staffView): ?><td><?= e($request->getUserName()) ?><br><span class="cf-text-sm cf-text-muted"><?= e($request->getUserEmail()) ?></span></td><?php endif; ?>
                            <td><?= e($request->getDocumentTypeName()) ?></td>
                            <td><span class="cf-badge <?= e($request->getStatusClass()) ?> cf-badge--request-<?= e($request->getStatus()) ?>"><?= e($request->getStatusLabel()) ?></span></td>
                            <?php if ($staffView): ?><td><?= $request->getAgentName() !== '' ? e($request->getAgentName()) : '<span class="cf-text-muted">Non attribuée</span>' ?></td><?php endif; ?>
                            <td><?= e(fr_date($request->getCreatedAt(), true)) ?></td>
                            <td><a class="cf-btn cf-btn--outline" href="<?= e(url($staffView ? 'admin_document_request_show' : 'request_show', ['id' => $request->getId()])) ?>">Détails</a></td>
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
                                <a href="<?= e(url($staffView ? 'admin_document_requests' : 'my_requests', array_filter(['status' => $status, 'assigned' => $assigned, 'page' => $p], static fn ($value) => $value !== '' && $value !== 1))) ?>"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
