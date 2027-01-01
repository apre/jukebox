<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/audio_files.php';

$user = require_user();
$settings = user_settings($user);

$choices = [
    'play_mode' => ['Lecture par défaut', ['sequential' => 'Dans l’ordre', 'random' => 'Aléatoire']],
    'shortcuts' => ['Raccourcis clavier', ['on' => 'Activés', 'off' => 'Désactivés']],
    'crt' => ['Effet écran cathodique des thèmes terminal', ['on' => 'Activé', 'off' => 'Désactivé']],
];

render_header('Réglages', $user);
?>
<div class="page-heading">
  <div>
    <p class="eyebrow"><?= e($user['email']) ?></p>
    <h1>Réglages</h1>
  </div>
</div>

<section class="panel" aria-labelledby="preferences-title">
  <h2 id="preferences-title">Préférences</h2>
  <p class="muted">Enregistrées dans ton compte : tu les retrouves sur tous tes appareils.</p>
  <form id="settings-form" class="stack-form" method="post" action="tr_settings.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="preferences">
    <fieldset class="theme-picker">
      <legend>Thème</legend>
      <?php foreach (THEMES as $key => $theme): ?>
        <label class="theme-card<?= $theme[2] ? ' theme-card-ascii' : '' ?>" data-theme="<?= e($key) ?>">
          <input type="radio" name="theme" value="<?= e($key) ?>" data-ascii="<?= $theme[2] ? '1' : '0' ?>"<?= $settings['theme'] === $key ? ' checked' : '' ?>>
          <span class="theme-name"><?= e($theme[0]) ?></span>
          <span class="theme-swatches" aria-hidden="true"><i></i><i></i><i></i></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <?php foreach ($choices as $name => $choice): ?>
      <label><?= e($choice[0]) ?>
        <select name="<?= e($name) ?>">
          <?php foreach ($choice[1] as $value => $label): ?>
            <option value="<?= e($value) ?>"<?= $settings[$name] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endforeach; ?>
    <input type="hidden" name="autoplay" value="off">
    <label class="checkbox-label setting-checkbox">
      <input type="checkbox" name="autoplay" value="on"<?= $settings['autoplay'] === 'on' ? ' checked' : '' ?>>
      <span>Lecture automatique à l’ouverture d’une playlist</span>
    </label>
    <?php if (is_audio_allowed($user)): ?>
      <div>
        <?php // Une case décochée n’est pas envoyée : ce champ porte alors la réponse. ?>
        <input type="hidden" name="audio_source" value="youtube">
        <label class="checkbox-label setting-checkbox"><input type="checkbox" name="audio_source" value="storage"<?= $settings['audio_source'] === 'storage' ? ' checked' : '' ?>> Lire mes fichiers audio plutôt que YouTube, quand il y en a un</label>
      </div>
    <?php endif; ?>
    <button class="button" type="submit">Enregistrer</button>
  </form>
</section>

<?php if (is_audio_allowed($user)): ?>
  <section id="device-audio" class="panel" aria-labelledby="device-title" data-account="<?= (int) $user['id'] ?>" data-csrf="<?= e(csrf_token()) ?>" data-module="<?= e(asset('assets/storage.js')) ?>">
    <h2 id="device-title">Fichiers audio sur cet appareil</h2>
    <p class="muted">Les titres écoutés sont gardés ici, chiffrés, pour ne pas être téléchargés de nouveau. Chaque navigateur a les siens.</p>
    <dl class="key-list device-list">
      <div><dt>Navigateur</dt><dd><span id="device-access">…</span> <a id="device-pair" href="pair.php" hidden>L’autoriser</a></dd></div>
      <div><dt>Fichiers gardés</dt><dd id="device-files">…</dd></div>
      <div><dt>Place disponible</dt><dd id="device-free">…</dd></div>
    </dl>
    <button id="device-clear" class="button button-secondary button-small" type="button" hidden>Vider le cache</button>
  </section>
  <script type="module" src="<?= e(asset('assets/device.js')) ?>"></script>
<?php endif; ?>

<section class="panel install-panel" aria-labelledby="install-title">
  <h2 id="install-title">Application</h2>
  <p class="muted">Installe Jukebox sur ton téléphone ou ton ordinateur : il s’ouvre en plein écran, depuis sa propre icône.</p>
  <button id="install-app" class="button" type="button" hidden>Installer Jukebox</button>
  <ul>
    <li><strong>Android :</strong> menu ⋮ de Chrome, puis « Installer l’application » ou « Ajouter à l’écran d’accueil ».</li>
    <li><strong>iPhone, iPad :</strong> bouton Partager de Safari, puis « Sur l’écran d’accueil ».</li>
  </ul>
</section>

<section class="panel" aria-labelledby="keys-title">
  <h2 id="keys-title">Clavier</h2>
  <dl class="key-list">
    <?php foreach (['Espace' => 'Lecture ou pause', 'n / p' => 'Piste suivante ou précédente', 'j / k' => 'Descendre ou monter dans la liste, Entrée pour lire', 'r' => 'Aléatoire ou dans l’ordre', '/' => 'Chercher dans la playlist', ':' => 'Ouvrir la console', '?' => 'Aide de la console'] as $key => $label): ?>
      <div><dt><kbd><?= e($key) ?></kbd></dt><dd><?= e($label) ?></dd></div>
    <?php endforeach; ?>
  </dl>
</section>

<section class="panel" aria-labelledby="password-title">
  <h2 id="password-title">Mot de passe</h2>
  <?php $audio_key = is_audio_allowed($user) ? audio_password_key($user['id']) : null; ?>
  <?php if ($audio_key !== null): ?>
    <form class="stack-form" method="post" action="tr_settings.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="forget_audio_key">
      <p>Ton mot de passe ouvre aussi tes fichiers audio : un nouveau navigateur est autorisé dès la connexion.</p>
      <button class="button button-secondary button-small" type="submit">Ne plus l’utiliser pour mes fichiers</button>
    </form>
  <?php endif; ?>
  <form class="stack-form" method="post" action="tr_settings.php"<?php if ($audio_key !== null): ?> data-audio-password="change" data-account="<?= (int) $user['id'] ?>" data-email="<?= e($user['email']) ?>" data-key="<?= e($audio_key) ?>" data-module="<?= e(asset('assets/storage.js')) ?>"<?php endif; ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <?php if ($audio_key !== null): ?><input type="hidden" name="audio_key" value=""><?php endif; ?>
    <input class="sr-only" type="text" name="username" value="<?= e($user['email']) ?>" autocomplete="username" tabindex="-1" aria-hidden="true" readonly>
    <label>Mot de passe actuel
      <input type="password" name="current_password" autocomplete="current-password" required>
    </label>
    <label>Nouveau mot de passe
      <input type="password" name="password" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
    </label>
    <label>Confirmation
      <input type="password" name="password_confirmation" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
    </label>
    <button class="button" type="submit">Changer le mot de passe</button>
  </form>
</section>
<?php if ($audio_key !== null): ?><script type="module" src="<?= e(asset('assets/password.js')) ?>"></script><?php endif; ?>
<?php render_footer(); ?>
