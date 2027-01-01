<?php

/** Adresse qui change avec le fichier : le navigateur ne garde pas une ancienne version. */
function asset($path)
{
    return $path . '?v=' . (int) @filemtime(__DIR__ . '/' . $path);
}

function render_header($title, $user = null, $settings = null)
{
    $settings = $settings ?? user_settings($user);
    list(, $color, $ascii) = THEMES[$settings['theme']];
    ?>
<!doctype html>
<html lang="fr" data-theme="<?= e($settings['theme']) ?>" data-play-mode="<?= e($settings['play_mode']) ?>" data-autoplay="<?= e($settings['autoplay']) ?>" data-shortcuts="<?= e($settings['shortcuts']) ?>" data-crt="<?= e($settings['crt']) ?>"<?= $ascii ? ' class="ascii"' : '' ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="<?= e($color) ?>">
  <title><?= e($title) ?> · Jukebox</title>
  <link rel="manifest" href="manifest.webmanifest">
  <link rel="icon" href="<?= e(asset('assets/icons/icon.svg')) ?>" type="image/svg+xml">
  <link rel="apple-touch-icon" href="<?= e(asset('assets/icons/apple-touch-icon.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('assets/themes.css')) ?>">
  <script src="<?= e(asset('assets/app.js')) ?>" defer></script>
  <script src="<?= e(asset('assets/terminal.js')) ?>" defer></script>
  <script src="<?= e(asset('assets/pwa.js')) ?>" defer></script>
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
        <?php if (is_admin($user)): ?><a href="admin.php">Admin</a><?php endif; ?>
        <a href="settings.php">Réglages</a>
        <span class="account-name"><?= e($user['display_name']) ?></span>
        <form method="post" action="logout.php">
          <?= csrf_field() ?>
          <button class="button button-quiet" type="submit">Déconnexion</button>
        </form>
      <?php else: ?>
        <a href="login.php">Connexion</a>
        <?php if (is_registration_open()): ?><a class="button button-small" href="register.php">Créer un compte</a><?php endif; ?>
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
