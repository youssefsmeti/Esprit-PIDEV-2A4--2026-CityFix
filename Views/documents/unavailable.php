<?php
/**
 * Views/documents/unavailable.php — module Documents pas encore installé (D3).
 * Variables : $missingMigration (fichier SQL à appliquer), $staffView (Back Office ou site public).
 * Le nom du fichier n'est montré qu'au personnel ; le public voit un message simple.
 */
?>
<section class="<?= $staffView ? '' : 'cf-section' ?>">
    <div class="<?= $staffView ? 'cf-stack' : 'cf-container cf-stack' ?>">
        <div class="cf-card cf-stack">
            <h1>Documents administratifs indisponibles</h1>
            <p class="cf-mb-0">Le service de demandes de documents n’est pas encore activé sur cette installation. Veuillez réessayer plus tard.</p>
            <?php if ($staffView): ?>
                <div class="cf-alert cf-alert--info" role="status">
                    Pour l’activer, un administrateur doit appliquer la migration
                    <code><?= e($missingMigration) ?></code> dans phpMyAdmin (voir le README, section « Base de données »).
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
