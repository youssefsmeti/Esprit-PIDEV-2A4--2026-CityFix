<?php
$statusLabels = ['en_attente' => 'En attente', 'acceptee' => 'Acceptées', 'rejetee' => 'Rejetées', 'annulee' => 'Annulées'];
$statusClasses = ['en_attente' => 'cf-badge--warning', 'acceptee' => 'cf-badge--success', 'rejetee' => 'cf-badge--danger', 'annulee' => 'cf-badge--neutral'];
$priorityLabels = ['faible' => 'Faible', 'moyenne' => 'Moyenne', 'elevee' => 'Élevée'];
$priorityClasses = ['faible' => 'cf-badge--success', 'moyenne' => 'cf-badge--warning', 'elevee' => 'cf-badge--danger'];
?>
<div class="cf-page-head">
    <div>
        <nav class="cf-breadcrumb" aria-label="Fil d'Ariane"><a href="<?= e(url('dashboard')) ?>">Back Office</a> › <span aria-current="page">Demandes de réservation</span></nav>
        <h1>Demandes de réservation</h1>
        <p class="cf-text-muted cf-mb-0">Consultez et traitez les demandes d’emplacements commerciaux.</p>
        <p class="cf-text-muted cf-mb-0">Le score augmente de 5 points par tranche complète de 2 heures d’attente, avec un maximum de 100. Priorités : faible (0–30), moyenne (35–65), élevée (70–100). La décision finale revient à l’agent municipal.</p>
    </div>
</div>

<div class="cf-stats cf-stats--3">
    <?php foreach (['en_attente' => 'En attente', 'acceptee' => 'Acceptées', 'rejetee' => 'Rejetées'] as $status => $label): ?>
        <article class="cf-card cf-stat">
            <span class="cf-stat__label"><?= e($label) ?></span>
            <strong class="cf-stat__value"><?= (int) ($counts[$status] ?? 0) ?></strong>
        </article>
    <?php endforeach; ?>
</div>

<form class="cf-card cf-filters" method="get" action="index.php" aria-label="Filtrer les demandes">
    <input type="hidden" name="action" value="admin_market_requests">
    <label class="cf-sr-only" for="f-statut">Statut</label>
    <select class="cf-select" id="f-statut" name="statut">
        <option value="">Tous les statuts</option>
        <?php foreach ($statusLabels as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $filters['statut'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="cf-sr-only" for="f-market">Marché</label>
    <select class="cf-select" id="f-market" name="market_id">
        <option value="">Tous les marchés</option>
        <?php foreach ($markets as $market): ?>
            <option value="<?= (int) $market['id'] ?>" <?= $filters['market_id'] === (int) $market['id'] ? 'selected' : '' ?>><?= e($market['nom']) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="cf-sr-only" for="f-date">Date de création</label>
    <input class="cf-input" id="f-date" name="date" type="date" value="<?= e($filters['date']) ?>">
    <label class="cf-sr-only" for="f-q">Citoyen ou emplacement</label>
    <input class="cf-input" id="f-q" name="q" type="search" maxlength="100" placeholder="Nom du citoyen ou numéro" value="<?= e($filters['q']) ?>">
    <button type="submit" class="cf-btn cf-btn--secondary">Filtrer</button>
    <a class="cf-btn cf-btn--ghost" href="<?= e(url('admin_market_requests')) ?>">Réinitialiser</a>
</form>

<div class="cf-card cf-card--flush">
    <div class="cf-table-wrap">
        <table class="cf-table">
            <thead>
                <tr><th scope="col">N°</th><th scope="col">Citoyen</th><th scope="col">Marché</th><th scope="col">Emplacement</th><th scope="col">Période</th><th scope="col">Créée le</th><th scope="col">Priorité</th><th scope="col">Statut</th><th scope="col">Action</th></tr>
            </thead>
            <tbody>
                <?php if ($requests === []): ?><tr><td colspan="9" class="cf-table__empty">Aucune demande ne correspond aux critères.</td></tr><?php endif; ?>
                <?php foreach ($requests as $request): ?>
                    <tr>
                        <td><strong>#<?= $request->getId() ?></strong></td>
                        <td><?= e($request->getCitizenName()) ?></td>
                        <td><?= e($request->getMarketName()) ?></td>
                        <td><?= e($request->getLocationNumber()) ?></td>
                        <td>
                            <?php if ($request->getStartDate() !== null && $request->getEndDate() !== null): ?>
                                <?= e(fr_date($request->getStartDate())) ?> – <?= e(fr_date($request->getEndDate())) ?>
                            <?php else: ?>
                                Non renseignée
                            <?php endif; ?>
                        </td>
                        <td><?= e(fr_date($request->getCreatedAt(), true)) ?></td>
                        <td>
                            <?php if ($request->isPending() && isset($priorities[$request->getId()])): ?>
                                <?php
                                $priority = $priorities[$request->getId()];
                                $hourLabel = $priority['hours'] === 1 ? 'heure' : 'heures';
                                ?>
                                <span class="cf-badge <?= e($priorityClasses[$priority['level']]) ?>">
                                    <?= e($priorityLabels[$priority['level']]) ?> · <?= (int) $priority['score'] ?> points
                                </span>
                                <br><small class="cf-text-muted">
                                    En attente depuis <?= (int) $priority['hours'] ?> <?= e($hourLabel) ?> : <?= (int) $priority['score'] ?> points
                                </small>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td><span class="cf-badge <?= $statusClasses[$request->getStatut()] ?? 'cf-badge--neutral' ?>"><?= e($statusLabels[$request->getStatut()] ?? $request->getStatut()) ?></span></td>
                        <td><a class="cf-btn cf-btn--ghost cf-btn--sm" href="<?= e(url('admin_market_request_show', ['id' => $request->getId()])) ?>">Traiter</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
