<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

if (current_user()) {
    redirect('index.php');
}

$error = null;
$email = '';
$remember = isset($_POST['remember']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim(isset($_POST['email']) ? (string) $_POST['email'] : ''));
    $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
    $ip = client_ip_key($_SERVER['REMOTE_ADDR']);

    if (!register_login_attempt($email, $ip)) {
        http_response_code(429);
        header('Retry-After: ' . LOGIN_WINDOW);
        $error = 'Trop de tentatives. Réessaie dans ' . (LOGIN_WINDOW / 60) . ' minutes.';
    } else {
        seed_admin_quietly();
        $user = db_query('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1', [$email])->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            clear_login_attempts($email, $ip);
            // Seul moment où le mot de passe est connu : suit l’algorithme et le coût par défaut de PHP.
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                db_query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            if (!is_user_disabled($user['id'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                forget_device();
                if ($remember) {
                    remember_device((int) $user['id']);
                }
                redirect('index.php');
            }
            // Affiché seulement avec le bon mot de passe : ne révèle rien à un tiers.
            $error = 'Ce compte est désactivé.';
        } else {
            $error = 'Adresse e-mail ou mot de passe incorrect.';
        }
        if (!$user) {
            // Hachage factice, aussi long qu’une vérification : le délai de réponse
            // ne doit pas révéler qu’aucun compte n’utilise cette adresse.
            password_hash('factice', PASSWORD_DEFAULT);
        }
    }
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
    <label class="checkbox-label"><input type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>> Rester connecté sur cet appareil</label>
    <button class="button" type="submit">Se connecter</button>
  </form>
  <?php if (is_registration_open()): ?>
    <p class="auth-switch">Pas encore de compte ? <a href="register.php">Inscris-toi</a>.</p>
  <?php else: ?>
    <p class="auth-switch">Les inscriptions sont fermées : demande un compte à l’administration.</p>
  <?php endif; ?>
</section>
<?php render_footer(); ?>
