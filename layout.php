<?php

function render_header($title, $user = null)
{
    ?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#111827">
  <title><?= e($title) ?> · Jukebox</title>
  <link rel="stylesheet" href="assets/app.css">
  <script src="assets/app.js" defer></script>
</head>
<body>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="index.php">Jukebox</a>
    <nav class="account-nav" aria-label="Compte">
      <?php if ($user): ?>
        <span class="account-name"><?= e($user['display_name']) ?></span>
        <form method="post" action="logout.php">
          <?= csrf_field() ?>
          <button class="button button-quiet" type="submit">Déconnexion</button>
        </form>
      <?php else: ?>
        <a href="login.php">Connexion</a>
        <a class="button button-small" href="register.php">Créer un compte</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="container">
    <?php $flash = get_flash(); ?>
    <?php if ($flash): ?>
      <div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php
}

function render_footer()
{
    ?>
</main>
</body>
</html>
    <?php
}
