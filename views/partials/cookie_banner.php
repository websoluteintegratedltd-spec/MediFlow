<?php
/** Shown until the visitor makes a choice. Works without JavaScript (plain form posts). */
if (!\MediFlow\Core\Config::isInstalled() || \MediFlow\Privacy\CookieConsent::preferences() !== null) {
    return;
}
try {
    $cookiePolicy = isset(\MediFlow\Privacy\LegalPages::published()['cookies']);
} catch (\Throwable) {
    $cookiePolicy = false; // e.g. on the error page when the database is unavailable
}
?>
<section class="cookie-banner" role="region" aria-labelledby="cookie-banner-title">
  <div class="cookie-banner-text">
    <h2 id="cookie-banner-title">Cookies on this system</h2>
    <p>We use one essential cookie to keep you signed in and secure, and one to remember this choice. With your permission we also remember display preferences (such as dark mode) on this device. We do not use advertising or tracking cookies.
      <?php if ($cookiePolicy): ?><a href="<?= e(url('/legal/cookies')) ?>">Cookie policy</a><?php endif; ?></p>
  </div>
  <form method="post" action="<?= e(url('/consent')) ?>" class="cookie-banner-actions">
    <?= csrf_field() ?>
    <button class="btn btn-primary" type="submit" name="choice" value="all">Accept all</button>
    <button class="btn btn-ghost" type="submit" name="choice" value="reject">Reject non-essential</button>
    <a class="btn btn-ghost" href="<?= e(url('/cookie-settings')) ?>">Customise</a>
  </form>
</section>
