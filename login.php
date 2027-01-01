<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/audio_files.php';

// Seule page où revenir après la connexion : une adresse libre servirait à tromper l’utilisateur.
$pairing = (isset($_REQUEST['next']) ? $_REQUEST['next'] : '') === 'pair';
$next = $pairing ? 'pair.php' : 'index.php';
if (current_user()) {
    redirect($next);
}

$error = null;
$email = '';
$remember = isset($_POST['remember']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim(isset($_POST['email']) ? (string) $_POST['email'] : ''));
    $result = authenticate_user($email, isset($_POST['password']) ? (string) $_POST['password'] : '');
    $error = $result['error'];
    if ($error === null) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $result['user_id'];
        forget_device();
        if ($remember) {
            remember_device($result['user_id']);
        }
        redirect($next);
    }
    http_response_code($result['status']);
}

render_header('Connexion');
?>
<section class="auth-card">
  <p class="eyebrow">Heureux de te revoir</p>
  <h1>Connexion</h1>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form class="stack-form" method="post" action="login.php"<?php if (is_audio_enabled()): ?> data-audio-password="login" data-module="<?= e(asset('assets/storage.js')) ?>"<?php endif; ?>>
    <?= csrf_field() ?>
    <?php if ($pairing): ?><input type="hidden" name="next" value="pair"><?php endif; ?>
    <label>Adresse e-mail
      <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="username" required autofocus>
    </label>
    <label>Mot de passe
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <label class="checkbox-label"><input type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>> Rester connecté sur cet appareil</label>
    <button class="button" type="submit">Se connecter</button>
  </form>
  <?php if (is_registration_open()): ?>
    <p class="auth-switch">Pas encore de compte ? <a href="register.php">Inscris-toi</a>.</p>
  <?php else: ?>
    <p class="auth-switch">Les inscriptions sont fermées : demande un compte à l’administration.</p>
  <?php endif; ?>
</section>
<?php if (is_audio_enabled()): ?><script type="module" src="<?= e(asset('assets/password.js')) ?>"></script><?php endif; ?>
<?php render_footer(); ?>
