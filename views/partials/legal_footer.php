<?php
/** Links to the hospital's PUBLISHED legal pages plus cookie settings. Safe before installation / without a DB. */
$legalLinks = [];
if (\MediFlow\Core\Config::isInstalled()) {
    try {
        $legalLinks = \MediFlow\Privacy\LegalPages::published();
    } catch (\Throwable) {
        $legalLinks = [];
    }
}
?>
<nav class="legal-links" aria-label="Legal and privacy">
  <?php foreach ($legalLinks as $slug => $title): ?><a href="<?= e(url('/legal/' . $slug)) ?>"><?= e($title) ?></a><?php endforeach; ?>
  <a href="<?= e(url('/cookie-settings')) ?>">Cookie settings</a>
</nav>
