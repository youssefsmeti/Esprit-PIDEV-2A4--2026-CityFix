<?php

?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="CITYFIX — plateforme intelligente de signalement citoyen pour améliorer la gestion des problèmes urbains.">
<title><?= e(($currentPage ?? '') === 'home' ? APP_NAME . ' — Services numériques de proximité' : ($title ?? APP_NAME)) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/front.css')) ?>">
