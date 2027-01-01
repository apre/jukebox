<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

if (current_user()) {
    redirect('index.php');
}

if (!is_registration_open()) {
    http_response_code(403);
    render_header('Inscriptions fermées');
    ?>
<section class="auth-card">
  <p class="eyebrow">Accès sur invitation</p>
  <h1>Les inscriptions sont fermées</h1>
  <p class="muted">Demande un compte à l’administration du site.</p>
  <a class="button" href="login.php">Se connecter</a>
</section>
    <?php
    render_footer();
    exit;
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

    if ($password !== $confirmation) {
        $error = 'Les mots de passe ne correspondent pas.';
    } else {
        // D’abord l’administrateur configuré : personne ne doit prendre son adresse.
        seed_admin_quietly();
        try {
            $user_id = create_user($email, $display_name, $password);
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user_id;
            redirect('index.php');
        } catch (AccountError $exception) {
            $error = $exception->getMessage();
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
