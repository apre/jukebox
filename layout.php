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
        <details class="new-playlist-menu">
          <summary class="button button-small" aria-label="Nouvelle playlist">
            <svg class="button-icon" width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            <span class="new-playlist-label">Nouvelle playlist</span>
          </summary>
          <div class="new-playlist-popover">
            <form class="new-playlist-form" method="post" action="tr_session.php">
              <?= csrf_field() ?>
              <label for="playlist-name">Nom de la playlist</label>
              <input id="playlist-name" type="text" name="nom" maxlength="255" placeholder="Nom de la playlist" required>
              <label class="checkbox-label"><input type="checkbox" name="public" value="1"> Publique</label>
              <button class="button button-small" type="submit">Créer</button>
            </form>
          </div>
        </details>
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
