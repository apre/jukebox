<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

if (current_user()) {
    redirect('index.php');
}

$error = null;
$display_name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $display_name = trim(isset($_POST['display_name']) ? (string) $_POST['display_name'] : '');
    $email = strtolower(trim(isset($_POST['email']) ? (string) $_POST['email'] : ''));
    $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
    $confirmation = isset($_POST['password_confirmation']) ? (string) $_POST['password_confirmation'] : '';

    if ($display_name === '' || string_length($display_name) > 100) {
        $error = 'Indique un nom de 1 à 100 caractères.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || string_length($email) > 190) {
        $error = 'Indique une adresse e-mail valide.';
    } elseif (strlen($password) < 12) {
        $error = 'Le mot de passe doit contenir au moins 12 caractères.';
    } elseif ($password !== $confirmation) {
        $error = 'Les mots de passe ne correspondent pas.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            db_query('INSERT INTO users (email, password_hash, display_name) VALUES (?, ?, ?)', [$email, $hash, $display_name]);
            $user_id = (int) db()->lastInsertId();
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user_id;
            redirect('index.php');
        } catch (PDOException $exception) {
            // 23000 : contrainte violée, ici l’unicité de l’adresse.
            if ((string) $exception->getCode() === '23000') {
                $error = 'Un compte existe déjà avec cette adresse e-mail.';
            } else {
                throw $exception;
            }
        }
    }
}

render_header('Créer un compte');
?>
<section class="auth-card">
  <p class="eyebrow">Bienvenue</p>
  <h1>Crée ton compte</h1>
  <p class="muted">Tes playlists privées restent accessibles uniquement depuis ton compte.</p>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form class="stack-form" method="post" action="register.php">
    <?= csrf_field() ?>
    <label>Nom
      <input type="text" name="display_name" value="<?= e($display_name) ?>" maxlength="100" autocomplete="name" required autofocus>
    </label>
    <label>Adresse e-mail
      <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="email" required>
    </label>
    <label>Mot de passe
      <input type="password" name="password" minlength="12" autocomplete="new-password" required>
    </label>
    <label>Confirmation du mot de passe
      <input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required>
    </label>
    <button class="button" type="submit">Créer mon compte</button>
  </form>
  <p class="auth-switch">Déjà inscrit ? <a href="login.php">Connecte-toi</a>.</p>
</section>
<?php render_footer(); ?>
