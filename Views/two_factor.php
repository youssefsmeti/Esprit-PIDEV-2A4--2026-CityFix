<?php
/**
 * Vérification du second facteur après contrôle du mot de passe.
 * Variables : $error, $csrfToken, $localMode (vrai en mode test local des e-mails).
 */
?>
<section class="cf-auth">
    <div class="cf-container cf-auth__inner">
        <?php require __DIR__ . '/includes/auth_aside.php'; ?>

        <div class="cf-auth__card">
            <div class="cf-stack">
                <h1 class="cf-auth__title">Vérification de connexion</h1>
                <p class="cf-text-muted cf-mb-0">Saisissez le code à six chiffres envoyé à l’adresse e-mail de votre compte. Le code expire dans cinq minutes.</p>
            </div>

            <?php if ($error): ?>
                <div class="cf-alert cf-alert--error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if (!empty($localMode)): ?>
                <div class="cf-alert cf-alert--info" role="status">
                    Mode test local : aucun e-mail réel n’est envoyé. Le code est écrit dans <code>storage/logs/mail.log</code>.
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('two_factor_verify')) ?>" class="cf-form" data-validate novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <div class="cf-field">
                    <label class="cf-label" for="code">Code de vérification</label>
                    <input class="cf-input" type="text" id="code" name="code" required minlength="6" maxlength="6"
                           inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code">
                </div>
                <button type="submit" class="cf-btn cf-btn--primary cf-btn--lg cf-btn--block">Vérifier et continuer</button>
            </form>

            <p class="cf-text-sm cf-text-center cf-mb-0"><a href="<?= e(url('login')) ?>">Recommencer la connexion</a></p>
        </div>
    </div>
</section>
