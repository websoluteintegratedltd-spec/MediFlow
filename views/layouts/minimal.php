<!doctype html>
<html lang="en">
<head><?php MediFlow\Core\View::partial('head', ['pageTitle' => $pageTitle ?? ($title ?? 'MediFlow')]); ?></head>
<body>
<main id="main" class="auth-panel" style="min-height:100vh">
  <div class="auth-card"><?= $content ?></div>
</main>
</body>
</html>
