<?php
/**
 * Views/admin/dashboard.php — tableau de bord du Back Office.
 * Variables : $total, $byRole, $inactifs, $latest (UserModel[]).
 */
$canView   = in_array('users.view', $permissions, true);
$canCreate = in_array('users.create', $permissions, true);
$maxRole = max(1, $total);
?>
<div class="cf-dashboard">
    <header class="cf-dashboard__intro">
        <div class="cf-dashboard__intro-copy">
            <span class="cf-dashboard__eyebrow"><?= icon('grid', 'cf-icon cf-icon--sm') ?> BACK OFFICE · VUE D’ENSEMBLE</span>
            <h1>Tableau de bord</h1>
            <p>Bonjour <?= e($authUser->getPrenom()) ?>, voici l’activité des comptes CITYFIX.</p>
        </div>
        <?php if ($canCreate): ?>
            <a class="cf-btn cf-btn--light cf-dashboard__create" href="<?= e(url('user_create')) ?>"><?= icon('plus', 'cf-icon cf-icon--sm') ?> Ajouter un utilisateur</a>
        <?php endif; ?>
    </header>

    <section class="cf-dashboard__stats" aria-label="Indicateurs des comptes">
        <article class="cf-card cf-dashboard__stat cf-dashboard__stat--users">
            <div class="cf-dashboard__stat-top">
                <div><span class="cf-dashboard__stat-kicker">ENSEMBLE</span><span class="cf-dashboard__stat-label">Utilisateurs</span></div>
                <span class="cf-icon-box cf-icon-box--navy"><?= icon('users') ?></span>
            </div>
            <strong class="cf-dashboard__stat-value"><?= (int) $total ?></strong>
            <span class="cf-dashboard__stat-note">Tous les profils de la plateforme</span>
        </article>
        <article class="cf-card cf-dashboard__stat cf-dashboard__stat--citizens">
            <div class="cf-dashboard__stat-top">
                <div><span class="cf-dashboard__stat-kicker">CITOYENS</span><span class="cf-dashboard__stat-label">Comptes citoyens</span></div>
                <span class="cf-icon-box cf-icon-box--green"><?= icon('user') ?></span>
            </div>
            <strong class="cf-dashboard__stat-value"><?= (int) $byRole['citoyen'] ?></strong>
            <span class="cf-dashboard__stat-note">Profil citoyen</span>
        </article>
        <article class="cf-card cf-dashboard__stat cf-dashboard__stat--agents">
            <div class="cf-dashboard__stat-top">
                <div><span class="cf-dashboard__stat-kicker">ÉQUIPE MUNICIPALE</span><span class="cf-dashboard__stat-label">Agents</span></div>
                <span class="cf-icon-box cf-icon-box--blue"><?= icon('wrench') ?></span>
            </div>
            <strong class="cf-dashboard__stat-value"><?= (int) $byRole['agent'] ?></strong>
            <span class="cf-dashboard__stat-note">Profil agent municipal</span>
        </article>
        <article class="cf-card cf-dashboard__stat cf-dashboard__stat--inactive">
            <div class="cf-dashboard__stat-top">
                <div><span class="cf-dashboard__stat-kicker">STATUT</span><span class="cf-dashboard__stat-label">Comptes inactifs</span></div>
                <span class="cf-icon-box cf-icon-box--red"><?= icon('ban') ?></span>
            </div>
            <strong class="cf-dashboard__stat-value"><?= (int) $inactifs ?></strong>
            <span class="cf-dashboard__stat-note">Statut inactif</span>
        </article>
    </section>

    <div class="cf-dashboard__content">
        <section class="cf-card cf-dashboard__roles" aria-labelledby="repartition-title">
            <div class="cf-dashboard__section-head">
                <div>
                    <span class="cf-dashboard__section-kicker">STRUCTURE DES COMPTES</span>
                    <h2 id="repartition-title">Répartition par rôle</h2>
                </div>
                <span class="cf-icon-box cf-icon-box--navy"><?= icon('chart') ?></span>
            </div>
            <div class="cf-bar cf-dashboard__bar" role="img" aria-label="Citoyens : <?= (int) $byRole['citoyen'] ?>, agents : <?= (int) $byRole['agent'] ?>, administrateurs : <?= (int) $byRole['admin'] ?>">
                <span class="cf-bar__seg cf-bar__seg--citoyen" style="flex-grow: <?= (int) $byRole['citoyen'] ?>"></span>
                <span class="cf-bar__seg cf-bar__seg--agent" style="flex-grow: <?= (int) $byRole['agent'] ?>"></span>
                <span class="cf-bar__seg cf-bar__seg--admin" style="flex-grow: <?= (int) $byRole['admin'] ?>"></span>
            </div>
            <ul class="cf-legend cf-dashboard__legend">
                <li><span class="cf-legend__dot cf-bar__seg--citoyen"></span>Citoyens<strong><?= (int) $byRole['citoyen'] ?></strong></li>
                <li><span class="cf-legend__dot cf-bar__seg--agent"></span>Agents municipaux<strong><?= (int) $byRole['agent'] ?></strong></li>
                <li><span class="cf-legend__dot cf-bar__seg--admin"></span>Administrateurs<strong><?= (int) $byRole['admin'] ?></strong></li>
            </ul>
        </section>

        <section class="cf-card cf-dashboard__latest" aria-labelledby="latest-title">
            <div class="cf-card__header cf-dashboard__section-head">
                <div>
                    <span class="cf-dashboard__section-kicker">ACTIVITÉ RÉCENTE</span>
                    <h2 id="latest-title">Derniers inscrits</h2>
                </div>
                <?php if ($canView): ?><a class="cf-dashboard__view-all" href="<?= e(url('users')) ?>">Voir tous les utilisateurs <span aria-hidden="true">→</span></a><?php endif; ?>
            </div>
            <?php if (!$canView): ?>
                <p class="cf-text-muted cf-mb-0">Vous n'avez pas la permission de consulter la liste des utilisateurs.</p>
            <?php elseif ($latest === []): ?>
                <p class="cf-dashboard__empty cf-text-muted cf-mb-0">Aucun utilisateur.</p>
            <?php else: ?>
                <div class="cf-table-wrap">
                    <table class="cf-table cf-table--compact cf-dashboard__table">
                        <thead><tr><th scope="col">Utilisateur</th><th scope="col">Rôle</th><th scope="col">Statut</th><th scope="col">Inscription</th></tr></thead>
                        <tbody>
                        <?php foreach ($latest as $u): ?>
                            <tr>
                                <td><a class="cf-user-link" href="<?= e(url('user_show', ['id' => $u->getId()])) ?>"><strong><?= e($u->getNomComplet()) ?></strong><span><?= e($u->getEmail()) ?></span></a></td>
                                <td><span class="cf-badge <?= e(role_badge_class($u->getRoleNom())) ?>"><?= e($u->getRoleLibelle()) ?></span></td>
                                <td><span class="cf-status cf-status--<?= e($u->getStatut()) ?>"><?= $u->isActif() ? 'Actif' : 'Inactif' ?></span></td>
                                <td class="cf-text-muted"><?= e(fr_date($u->getCreatedAt())) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
