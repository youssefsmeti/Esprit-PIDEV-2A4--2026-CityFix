<?php
/**
 * Views/includes/admin_footer.php — pied de page du Back Office (atelier, Partie 2 — étape 6).
 */
?>
<footer class="cf-admin-footer">
    <span>© <?= date('Y') ?> CITYFIX — Back Office</span>
    <span><?= in_array($currentPage, ['documents', 'document_requests'], true) ? 'Démarches administratives' : 'Gestion des comptes et des accès' ?></span>
</footer>
