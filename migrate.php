<?php

/**
 * Liste et lance les migrations depuis le navigateur, pour un hébergement sans ligne
 * de commande. Ne passe pas par bootstrap.php, qui répond 503 tant qu’il en reste, ni
 * par layout.php, qui lit la base : la page doit s’ouvrir même sur une base vide.
 * Accès : ADMIN_EMAIL et ADMIN_PASSWORD de config.php, et rien d’autre.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/connect_inc.php';
require_once __DIR__ . '/app.php';

$config = config_file_values();
$admin_email = strtolower(trim(isset($config['ADMIN_EMAIL']) ? (string) $config['ADMIN_EMAIL'] : ''));
$admin_password = isset($config['ADMIN_PASSWORD']) ? (string) $config['ADMIN_PASSWORD'] : '';
$enabled = $admin_email !== '' && strlen($admin_password) >= PASSWORD_MIN_LENGTH;

$con = null;
$error = null;
try {
    $con = connect_database();
} catch (Throwable $exception) {
    error_log('migrate.php : ' . $exception->getMessage());
    http_response_code(503);
    $error = 'Base de données inaccessible : vérifie les réglages DB_* de config.php.';
}

// La session garde un hachage des identifiants : les changer dans config.php la ferme.
$credentials = hash('sha256', $admin_email . "\0" . $admin_password);
$is_open = $enabled && isset($_SESSION['migrate_access']) && password_verify($credentials, $_SESSION['migrate_access']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $con) {
    verify_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'login' && $enabled) {
        $email = strtolower(trim(isset($_POST['email']) && is_string($_POST['email']) ? $_POST['email'] : ''));
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $ip = client_ip_key($_SERVER['REMOTE_ADDR']);
        // Sur une base vide, la table n’existe pas encore : rien n’est limité, ni à protéger.
        $limited = table_exists($con, 'login_attempts');

        if ($limited && !register_login_attempt($email, $ip)) {
            http_response_code(429);
            header('Retry-After: ' . LOGIN_WINDOW);
            $error = 'Trop de tentatives. Réessaie dans ' . (LOGIN_WINDOW / 60) . ' minutes.';
        } elseif (hash_equals($credentials, hash('sha256', $email . "\0" . $password))) {
            if ($limited) {
                clear_login_attempts($email, $ip);
            }
            session_regenerate_id(true);
            $_SESSION['migrate_access'] = password_hash($credentials, PASSWORD_DEFAULT);
            redirect('migrate.php');
        } else {
            $error = 'Identifiants incorrects.';
        }
    } elseif ($action === 'logout') {
        unset($_SESSION['migrate_access']);
        redirect('migrate.php');
    } elseif ($action === 'migrate' && $is_open) {
        // Fermer l’onglet ou dépasser le délai de PHP ne doit pas couper une migration en deux.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        try {
            $done = migrate_database($con);
            set_flash('success', $done ? 'Migrations appliquées : ' . implode(', ', $done) . '.' : 'La base était déjà à jour.');
        } catch (Throwable $exception) {
            error_log('migrate.php : ' . $exception->getMessage());
            set_flash('error', 'Échec de la migration. ' . $exception->getMessage());
        }
        redirect('migrate.php');
    } else {
        http_response_code(403);
        $error = 'Action refusée : connecte-toi.';
    }
}

$rows = [];
$pending = 0;
if ($is_open && $con) {
    try {
        $applied = applied_migrations($con);
        // Une migration appliquée dont le fichier a disparu reste affichée.
        $names = array_unique(array_merge(array_keys(migration_files(migration_driver($con))), array_keys($applied)));
        sort($names, SORT_STRING);
        foreach ($names as $name) {
            $rows[$name] = isset($applied[$name]) ? $applied[$name] : null;
        }
        $pending = count(array_keys($rows, null, true));
    } catch (Throwable $exception) {
        error_log('migrate.php : ' . $exception->getMessage());
        http_response_code(500);
        $error = $exception->getMessage();
    }
}
$flash = $is_open ? get_flash() : null;
?>
<!doctype html>
<html lang="fr" data-theme="auto">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Migrations · Jukebox</title>
  <link rel="stylesheet" href="assets/app.css?v=<?= (int) @filemtime(__DIR__ . '/assets/app.css') ?>">
  <link rel="stylesheet" href="assets/themes.css?v=<?= (int) @filemtime(__DIR__ . '/assets/themes.css') ?>">
</head>
<body>
<main class="container">
  <section class="auth-card">
    <p class="eyebrow">Base de données</p>
    <h1>Migrations</h1>
    <?php if ($flash): ?><div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$enabled): ?>
      <p>Page fermée : définis <code>ADMIN_EMAIL</code> et <code>ADMIN_PASSWORD</code> (<?= PASSWORD_MIN_LENGTH ?> caractères au moins) dans <code>config.php</code>.</p>
    <?php elseif (!$con): ?>
    <?php elseif (!$is_open): ?>
      <form class="stack-form" method="post" action="migrate.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="login">
        <label>Adresse e-mail
          <input type="email" name="email" autocomplete="username" required autofocus>
        </label>
        <label>Mot de passe
          <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="button" type="submit">Se connecter</button>
      </form>
    <?php else: ?>
      <?php if ($rows): ?>
        <ul class="migration-list">
          <?php foreach ($rows as $name => $date): ?>
            <li><code><?= e($name) ?></code> <?php if ($date === null): ?><strong>en attente</strong><?php else: ?><span class="muted">appliquée le <?= e($date) ?> UTC</span><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($pending): ?>
          <p>Sauvegarde la base avant de continuer.</p>
          <form class="stack-form" method="post" action="migrate.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="migrate">
            <button class="button" type="submit">Lancer les migrations en attente (<?= $pending ?>)</button>
          </form>
        <?php else: ?>
          <p>La base est à jour. <a href="index.php">Ouvrir le site</a></p>
        <?php endif; ?>
      <?php endif; ?>
      <form method="post" action="migrate.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button class="button button-secondary button-small" type="submit">Déconnexion</button>
      </form>
    <?php endif; ?>
  </section>
</main>
</body>
</html>
