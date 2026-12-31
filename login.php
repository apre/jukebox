<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

if (current_user()) {
    redirect('index.php');
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim(isset($_POST['email']) ? (string) $_POST['email'] : ''));
    $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        redirect('index.php');
    }
    $error = 'Adresse e-mail ou mot de passe incorrect.';
}

render_header('Connexion');
?>
<section class="auth-card">
  <p class="eyebrow">Heureux de te revoir</p>
  <h1>Connexion</h1>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form class="stack-form" method="post" action="login.php">
    <?= csrf_field() ?>
    <label>Adresse e-mail
      <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="username" required autofocus>
    </label>
    <label>Mot de passe
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="button" type="submit">Se connecter</button>
  </form>
  <p class="auth-switch">Pas encore de compte ? <a href="register.php">Inscris-toi</a>.</p>
</section>
<?php render_footer(); ?>
