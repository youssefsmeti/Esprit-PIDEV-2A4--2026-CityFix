<?php

?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="CITYFIX simplifie les démarches administratives en ligne et le suivi des demandes citoyennes.">
<title><?= e(($currentPage ?? '') === 'home' ? APP_NAME . ' — Services numériques de proximité' : ($title ?? APP_NAME)) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js') . '?v=' . filemtime(__DIR__ . '/../../public/assets/js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/base.css') . '?v=' . filemtime(__DIR__ . '/../../public/assets/css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/components.css') . '?v=' . filemtime(__DIR__ . '/../../public/assets/css/components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/front.css') . '?v=' . filemtime(__DIR__ . '/../../public/assets/css/front.css')) ?>">
