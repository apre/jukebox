<?php

/**
 * Autorise ce navigateur avec le lien ou le code de « jb pair ». La clé est après le # de
 * l’adresse : le navigateur ne l’envoie jamais au site. Voir assets/pair.js.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/audio_files.php';

$user = current_user();
$is_allowed = is_audio_allowed($user);
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

render_header('Autoriser ce navigateur', $user);
?>
<section id="pair" class="auth-card"<?php if ($is_allowed): ?> data-account="<?= (int) $user['id'] ?>" data-csrf="<?= e(csrf_token()) ?>" data-module="<?= e(asset('assets/storage.js')) ?>"<?php endif; ?>>
  <p class="eyebrow">Fichiers audio</p>
  <h1>Autoriser ce navigateur</h1>
  <?php if (!$user): ?>
    <p>Connecte-toi d’abord : le code reste dans cet onglet en attendant.</p>
    <a class="button" href="login.php?next=pair">Se connecter</a>
  <?php elseif (!$is_allowed): ?>
    <p>La lecture de fichiers audio n’est pas ouverte pour ton compte.</p>
  <?php else: ?>
    <p>Il pourra lire les fichiers audio de <strong><?= e($user['email']) ?></strong>. N’autorise qu’un navigateur qui est à toi.</p>
    <form id="pair-form" class="stack-form">
      <label>Code affiché par <code>bin/jb pair</code>
        <input id="pair-code" type="password" autocomplete="off" spellcheck="false" required>
      </label>
      <button class="button" type="submit">Autoriser ce navigateur</button>
    </form>
    <p id="pair-status" role="status"></p>
    <a id="pair-done" class="button" href="index.php" hidden>Voir mes playlists</a>
  <?php endif; ?>
</section>
<script type="module" src="<?= e(asset('assets/pair.js')) ?>"></script>
<?php render_footer(); ?>
