<?php
$hasDatedReservations = false;
$hasUndatedReservations = false;
foreach ($reservationPeriods as $periods) {
    foreach ($periods as $period) {
        if ($period['start_date'] !== null && $period['end_date'] !== null) {
            $hasDatedReservations = true;
        } else {
            $hasUndatedReservations = true;
        }
    }
}
?>
<section class="cf-section">
    <div class="cf-container">
        <div class="cf-page-head">
            <div>
                <a class="cf-text-sm" href="<?= e(url('markets')) ?>">← Tous les marchés</a>
                <h1 class="cf-page-title"><?= e($market->getNom()) ?></h1>
                <p class="cf-page-subtitle"><?= e($market->getAdresse()) ?></p>
            </div>
            <?php if ($market->getNbEmplacements() === 0): ?>
                <span class="cf-badge cf-badge--neutral">Aucun emplacement</span>
            <?php elseif ($market->isComplet()): ?>
                <span class="cf-badge cf-badge--warning">Complet</span>
            <?php elseif ($hasUndatedReservations): ?>
                <span class="cf-badge cf-badge--warning">Disponibilité à vérifier</span>
            <?php elseif ($hasDatedReservations): ?>
                <span class="cf-badge cf-badge--warning">Disponibilité selon période</span>
            <?php else: ?>
                <span class="cf-badge cf-badge--success">Disponible</span>
            <?php endif; ?>
        </div>

        <div class="cf-card">
            <p><?= nl2br(e($market->getDescription())) ?></p>
            <p class="cf-text-muted">
                <?= $market->getNbEmplacements() ?> emplacement(s) ·
                <?= $market->getNbDisponibles() ?> disponible(s) selon disponibilité générale ·
                <?= $market->getNbOccupes() ?> occupé(s)
            </p>
            <p class="cf-text-muted cf-mb-0">La disponibilité définitive dépend de la période demandée et de la décision de l’agent municipal.</p>
        </div>

        <h2 style="margin-top:1.5rem;">Emplacements commerciaux</h2>
        <?php if ($locations === []): ?>
            <div class="cf-card"><p class="cf-mb-0">Aucun emplacement n’est enregistré pour ce marché.</p></div>
        <?php else: ?>
            <div class="cf-card cf-card--flush">
                <div class="cf-table-wrap">
                    <table class="cf-table">
                        <thead>
                            <tr>
                                <th scope="col">Numéro</th>
                                <th scope="col">Superficie</th>
                                <th scope="col">Prix</th>
                                <th scope="col">Disponibilité</th>
                                <?php if ($authUser !== null && $authUser->getRoleNom() === 'citoyen'): ?><th scope="col">Demande</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($locations as $location): ?>
                                <?php $periods = $reservationPeriods[$location->getId()] ?? []; ?>
                                <?php
                                $hasUndatedReservation = false;
                                foreach ($periods as $period) {
                                    if ($period['start_date'] === null || $period['end_date'] === null) {
                                        $hasUndatedReservation = true;
                                        break;
                                    }
                                }
                                ?>
                                <tr>
                                    <td><strong><?= e($location->getNumero()) ?></strong></td>
                                    <td><?= e($location->getSuperficie()) ?> m²</td>
                                    <td><?= e(number_format((float) $location->getPrix(), 2, ',', ' ')) ?> TND</td>
                                    <td>
                                        <span class="cf-badge <?= $location->isDisponible() && $periods === [] ? 'cf-badge--success' : 'cf-badge--warning' ?>">
                                            <?php if (!$location->isDisponible()): ?>
                                                Occupé
                                            <?php elseif ($hasUndatedReservation): ?>
                                                Disponibilité à vérifier
                                            <?php elseif ($periods !== []): ?>
                                                Réservable selon période
                                            <?php else: ?>
                                                Disponible — période à confirmer
                                            <?php endif; ?>
                                        </span>
                                        <?php if ($periods !== []): ?>
                                            <ul class="cf-text-muted">
                                                <?php foreach ($periods as $period): ?>
                                                    <li>
                                                        <?php if ($period['start_date'] === null || $period['end_date'] === null): ?>
                                                            Ancienne réservation acceptée, période non renseignée
                                                        <?php else: ?>
                                                            Réservé du <?= e(fr_date($period['start_date'])) ?> au <?= e(fr_date($period['end_date'])) ?> inclus
                                                        <?php endif; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php elseif ($location->isDisponible()): ?>
                                            <p class="cf-text-muted cf-mb-0">La période sera vérifiée avant acceptation.</p>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($authUser !== null && $authUser->getRoleNom() === 'citoyen'): ?>
                                        <td>
                                            <?php if ($location->isDisponible()): ?>
                                                <a class="cf-btn cf-btn--primary cf-btn--sm" href="<?= e(url('market_request_create', ['id' => $location->getId()])) ?>">Demander pour une période</a>
                                            <?php else: ?>
                                                <span class="cf-text-muted">Indisponible</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
