<?php /** Shared <head>. Expects $pageTitle. */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?= e(($pageTitle ?? 'MediFlow') . ' · ' . (\MediFlow\Core\Config::isInstalled() ? hospital_name() : 'MediFlow')) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script nonce="<?= e(nonce()) ?>">
  (function () {
    var t = null;
    if (!/(?:^|;\s*)mf_consent=v1\.prefs\.0/.test(document.cookie)) { try { t = localStorage.getItem('mf-theme'); } catch (e) {} }
    if (!t) t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', t);
  })();
</script>
