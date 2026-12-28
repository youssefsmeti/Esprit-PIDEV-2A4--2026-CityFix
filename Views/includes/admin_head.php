<?php
/**
 * Views/includes/admin_head.php — contenu de <head> du Back Office (atelier, Partie 2 — étape 3).
 */
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title ?? 'Back Office — ' . APP_NAME) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js') . '?v=' . filemtime(__DIR__ . '/../../public/assets/js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/base.css') . '?v=' . filemtime(__DIR__ . '/../../public/assets/css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/components.css') . '?v=' . filemtime(__DIR__ . '/../../public/assets/css/components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/admin.css') . '?v=' . filemtime(__DIR__ . '/../../public/assets/css/admin.css')) ?>">
