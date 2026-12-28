```php
<?php

$navLinks = [
    'home'      => ['label' => 'Accueil',   'url' => url('home')],
    'about'     => ['label' => 'À propos',  'url' => url('about')],
    'documents' => ['label' => 'Documents', 'url' => url('documents')],
    'markets'   => ['label' => 'Marchés',   'url' => url('markets')],
];

?>
<header class="cf-nav">
    <div class="cf-container cf-nav__inner">
        <a class="cf-logo" href="<?= e(url('home')) ?>" aria-label="CITYFIX — accueil">
            <span class="cf-logo__mark"><?= icon('logo') ?></span>
            <span>City<span class="cf-logo__accent">Fix</span></span>
        </a>

        <button class="cf-btn cf-btn--ghost cf-btn--icon cf-nav__toggle"
                type="button"
                aria-controls="cf-nav-menu"
                aria-expanded="false"
                aria-label="Ouvrir le menu"
                data-nav-toggle>
            <?= icon('menu') ?>
        </button>

        <div class="cf-nav__menu" id="cf-nav-menu">
            <nav aria-label="Navigation principale">
                <ul class="cf-nav__links">
                    <?php foreach ($navLinks as $key => $link): ?>
                        <li>
                            <a href="<?= e($link['url']) ?>"
                               class="cf-nav__link<?= $currentPage === $key ? ' is-active' : '' ?>"
                               <?= $currentPage === $key ? 'aria-current="page"' : '' ?>>
                                <?= e($link['label']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <div class="cf-nav__actions">
                <button class="cf-btn cf-btn--outline cf-theme-toggle"
                        type="button"
                        data-theme-toggle
                        aria-label="Activer le mode sombre"
                        title="Activer le mode sombre"
                        aria-pressed="false">
                    <span data-theme-icon="moon" aria-hidden="true">
                        <?= icon('moon', 'cf-icon cf-icon--sm') ?>
                    </span>
                    <span data-theme-icon="sun" aria-hidden="true" hidden>
                        <?= icon('sun', 'cf-icon cf-icon--sm') ?>
                    </span>
                    <span data-theme-label>Mode sombre</span>
                </button>

                <?php if ($authUser !== null): ?>

                    <?php if (
                        $authUser->getRoleNom() === 'admin'
                        && in_array('backoffice.access', $permissions, true)
                    ): ?>
                        <a class="cf-btn cf-btn--outline"
                           href="<?= e(url('dashboard')) ?>">
                            <?= icon('grid', 'cf-icon cf-icon--sm') ?>
                            Back Office
                        </a>
                    <?php endif; ?>

                    <details class="cf-nav__profile">
                        <summary class="cf-nav__profile-trigger">
                            <span class="cf-avatar cf-avatar--soft" aria-hidden="true">
                                <?= e($authUser->getInitiales()) ?>
                            </span>
                            <span class="cf-nav__username">
                                <?= e($authUser->getPrenom()) ?>
                            </span>
                            <span class="cf-nav__chevron" aria-hidden="true"></span>
                        </summary>

                        <div class="cf-nav__profile-menu">

                            <?php if (in_array('profile.manage', $permissions, true)): ?>
                                <a href="<?= e(url('profile')) ?>"
                                   <?= $currentPage === 'profile' ? 'aria-current="page"' : '' ?>>
                                    Mon profil
                                </a>
                            <?php endif; ?>

                            <?php if ($authUser->getRoleNom() === 'citoyen'): ?>
                                <a href="<?= e(url('my_requests')) ?>"
                                   <?= $currentPage === 'my_requests' ? 'aria-current="page"' : '' ?>>
                                    Mes demandes
                                </a>

                                <a href="<?= e(url('market_requests')) ?>"
                                   <?= $currentPage === 'market_requests' ? 'aria-current="page"' : '' ?>>
                                    Mes réservations
                                </a>

                            <?php elseif ($authUser->getRoleNom() === 'agent'): ?>

                                <a href="<?= e(url('agent_requests')) ?>"
                                   <?= $currentPage === 'agent_requests' ? 'aria-current="page"' : '' ?>>
                                    Espace agent
                                </a>

                                <?php if (in_array('markets.requests.manage', $permissions, true)): ?>
                                    <a href="<?= e(url('admin_market_requests')) ?>"
                                       <?= $currentPage === 'admin_market_requests' ? 'aria-current="page"' : '' ?>>
                                        Demandes de réservation
                                    </a>
                                <?php endif; ?>

                            <?php endif; ?>

                        </div>
                    </details>

                    <form method="post"
                          action="<?= e(url('logout')) ?>"
                          class="cf-inline-form">
                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($csrfToken) ?>">

                        <button type="submit"
                                class="cf-btn cf-btn--outline cf-btn--icon"
                                aria-label="Se déconnecter"
                                title="Se déconnecter">
                            <?= icon('logout', 'cf-icon cf-icon--sm') ?>
                        </button>
                    </form>

                <?php else: ?>

                    <a class="cf-btn cf-btn--ghost<?= $currentPage === 'login' ? ' is-active' : '' ?>"
                       href="<?= e(url('login')) ?>">
                        Connexion
                    </a>

                    <a class="cf-btn cf-btn--primary"
                       href="<?= e(url('register')) ?>">
                        Créer un compte
                    </a>

                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
```