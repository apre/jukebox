<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/audio_files.php';

const USERS_PER_PAGE = 25;

$admin = require_admin();
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$filters = [
    'all' => ['Tous', '1 = 1'],
    'admin' => ['Administration', "u.role = 'admin'"],
    'disabled' => ['Désactivés', 'd.fk_user IS NOT NULL'],
    'audio' => ['Stockage audio, du plus gros au plus petit', "EXISTS (SELECT 1 FROM audio_files a WHERE a.fk_user = u.id AND a.status = 'ready')"],
];
$filter = isset($_GET['filter']) && is_string($_GET['filter']) && isset($filters[$_GET['filter']]) ? $_GET['filter'] : 'all';

$where = $filters[$filter][1];
$params = [];
if ($search !== '') {
    $where .= " AND (u.email LIKE ? ESCAPE '!' OR u.display_name LIKE ? ESCAPE '!')";
    $params = [like_pattern($search), like_pattern($search)];
}
$found = (int) db_query('SELECT COUNT(*) FROM users u LEFT JOIN disabled_users d ON d.fk_user = u.id WHERE ' . $where, $params)->fetchColumn();
$pages = max(1, (int) ceil($found / USERS_PER_PAGE));
$page = min($pages, positive_int(isset($_GET['page']) ? $_GET['page'] : 1) ?: 1);
$users = fetch_users($where, $params, sprintf('ORDER BY %su.id DESC LIMIT %d OFFSET %d', $filter === 'audio' ? 'audio_size DESC, ' : '', USERS_PER_PAGE, ($page - 1) * USERS_PER_PAGE));

$counts = db_query(
    "SELECT (SELECT COUNT(*) FROM users) AS users, (SELECT COUNT(*) FROM disabled_users) AS disabled,
        (SELECT COUNT(*) FROM sessions) AS playlists, (SELECT COUNT(*) FROM playlist) AS tracks"
)->fetch();
$migrations = applied_migrations(db());
$audio = audio_totals();
$open = is_registration_open();
$can_mail = mail_sender() !== '';

$view = function ($changes = []) use ($search, $filter, $page) {
    $query = array_filter(array_merge(['q' => $search, 'filter' => $filter === 'all' ? '' : $filter, 'page' => $page > 1 ? $page : ''], $changes), 'strlen');
    return 'admin.php' . ($query ? '?' . http_build_query($query) : '');
};
/** Champs communs à toutes les actions : jeton, action, compte visé et vue où revenir. */
$fields = function ($action, $user_id = null) use ($search, $filter, $page) {
    $html = csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach (['id' => $user_id, 'q' => $search, 'filter' => $filter, 'page' => $page] as $name => $value) {
        $html .= $value === null ? '' : '<input type="hidden" name="' . $name . '" value="' . e($value) . '">';
    }
    return $html;
};

render_header('Administration', $admin);
?>
<div class="page-heading">
  <div>
    <p class="eyebrow">Console</p>
    <h1>Administration</h1>
  </div>
</div>

<dl class="stat-grid">
  <?php foreach (['users' => 'Comptes', 'disabled' => 'Désactivés', 'playlists' => 'Playlists', 'tracks' => 'Pistes'] as $key => $label): ?>
    <div class="stat"><dt><?= e($label) ?></dt><dd><?= (int) $counts[$key] ?></dd></div>
  <?php endforeach; ?>
</dl>

<div class="admin-columns">
  <section class="panel" aria-labelledby="create-title">
    <h2 id="create-title">Créer un compte</h2>
    <form class="stack-form" method="post" action="tr_admin.php">
      <?= $fields('create') ?>
      <label>Nom
        <input type="text" name="display_name" maxlength="100" autocomplete="off" required>
      </label>
      <label>Adresse e-mail
        <input type="email" name="email" maxlength="190" autocomplete="off" required>
      </label>
      <label>Rôle
        <select name="role">
          <option value="user">Utilisateur</option>
          <option value="admin">Administration</option>
        </select>
      </label>
      <button class="button" type="submit">Créer le compte</button>
      <p class="muted">Un mot de passe est généré et affiché une seule fois.</p>
    </form>
  </section>

  <section class="panel" aria-labelledby="site-title">
    <h2 id="site-title">Site</h2>
    <p>Inscriptions : <strong><?= $open ? 'ouvertes à tous' : 'fermées, comptes créés ici uniquement' ?></strong></p>
    <form method="post" action="tr_admin.php">
      <?= $fields('registration') ?>
      <input type="hidden" name="open" value="<?= $open ? '0' : '1' ?>">
      <button class="button button-secondary button-small" type="submit"><?= $open ? 'Fermer les inscriptions' : 'Ouvrir les inscriptions' ?></button>
    </form>
    <h3 class="panel-subtitle">E-mails</h3>
    <p><?php if ($can_mail): ?>Envoyés depuis <strong><?= e(mail_sender()) ?></strong><?php else: ?>Désactivés : définis <code>MAIL_FROM</code> dans <code>config.php</code> pour envoyer les nouveaux mots de passe.<?php endif; ?></p>
    <h3 class="panel-subtitle">Stockage audio</h3>
    <?php if ($audio['files'] > 0): ?>
      <p><strong><?= e(format_size($audio['size'])) ?></strong> : <?= $audio['files'] ?> fichier<?= $audio['files'] > 1 ? 's' : '' ?>, <?= $audio['users'] ?> compte<?= $audio['users'] > 1 ? 's' : '' ?>. <a href="admin.php?filter=audio">Voir par compte</a></p>
    <?php else: ?>
      <p>Aucun fichier.</p>
    <?php endif; ?>
    <p class="muted"><?= is_audio_enabled() ? 'Limite par compte : ' . e(format_size(audio_quota())) : 'Fonction fermée sur ce site' ?><?= $audio['free'] === null ? '' : ' · libre sur le disque : ' . e(format_size($audio['free'])) ?></p>
    <h3 class="panel-subtitle">Base de données</h3>
    <ul class="migration-list">
      <?php foreach ($migrations as $name => $date): ?>
        <li><code><?= e($name) ?></code> <span class="muted"><?= e($date) ?> UTC</span></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>

<section class="panel" aria-labelledby="users-title">
  <h2 id="users-title">Comptes</h2>
  <form class="admin-filters" method="get" action="admin.php">
    <label class="sr-only" for="admin-search">Chercher un nom ou une adresse</label>
    <input id="admin-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Nom ou adresse e-mail…">
    <label class="sr-only" for="admin-filter">Afficher</label>
    <select id="admin-filter" name="filter">
      <?php foreach ($filters as $key => $item): ?>
        <option value="<?= e($key) ?>"<?= $key === $filter ? ' selected' : '' ?>><?= e($item[0]) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="button button-small" type="submit">Chercher</button>
  </form>

  <?php if (!$users): ?>
    <p class="empty-state">Aucun compte ne correspond.</p>
  <?php endif; ?>
  <ul class="user-list">
    <?php foreach ($users as $item): ?>
      <?php $self = $item['id'] === (int) $admin['id']; ?>
      <li class="user-row">
        <div class="user-main">
          <strong><?= e($item['display_name']) ?></strong>
          <?php if ($item['role'] === 'admin'): ?><span class="visibility visibility-public">Admin</span><?php endif; ?>
          <?php if ($item['disabled_at'] !== null): ?><span class="visibility visibility-private">Désactivé</span><?php endif; ?>
          <p class="muted"><?= e($item['email']) ?></p>
          <p class="muted"><?= $item['playlists'] ?> playlist<?= $item['playlists'] > 1 ? 's' : '' ?> · <?= $item['tracks'] ?> piste<?= $item['tracks'] > 1 ? 's' : '' ?> · inscrit le <?= e(substr($item['created_at'], 0, 10)) ?></p>
          <?php if ($item['audio_files'] > 0 || $item['offline_audio']): ?>
            <p class="muted">Audio : <?= $item['audio_files'] ?> fichier<?= $item['audio_files'] > 1 ? 's' : '' ?> · <?= e(format_audio_usage($item['audio_size'])) ?><?= $item['offline_audio'] ? '' : ' · non autorisé' ?></p>
          <?php endif; ?>
        </div>
        <?php if ($self): ?>
          <a class="button button-secondary button-small" href="settings.php">Ton compte</a>
        <?php else: ?>
          <details class="user-actions">
            <summary class="button button-secondary button-small" aria-label="Gérer <?= e($item['display_name']) ?>">Gérer</summary>
            <div class="user-actions-body">
              <form method="post" action="tr_admin.php" data-confirm="Remplacer le mot de passe de <?= e($item['email']) ?> ?">
                <?= $fields('password', $item['id']) ?>
                <button class="button button-secondary button-small" type="submit">Afficher un nouveau mot de passe</button>
              </form>
              <?php if ($can_mail): ?>
                <form method="post" action="tr_admin.php" data-confirm="Remplacer le mot de passe de <?= e($item['email']) ?> et lui envoyer le nouveau par e-mail ?">
                  <?= $fields('password_email', $item['id']) ?>
                  <button class="button button-secondary button-small" type="submit">Envoyer un nouveau mot de passe</button>
                </form>
              <?php endif; ?>
              <form method="post" action="tr_admin.php">
                <?= $fields($item['disabled_at'] === null ? 'disable' : 'enable', $item['id']) ?>
                <button class="button button-secondary button-small" type="submit"><?= $item['disabled_at'] === null ? 'Désactiver' : 'Réactiver' ?></button>
              </form>
              <form method="post" action="tr_admin.php">
                <?= $fields($item['role'] === 'admin' ? 'demote' : 'promote', $item['id']) ?>
                <button class="button button-secondary button-small" type="submit"><?= $item['role'] === 'admin' ? 'Retirer l’administration' : 'Rendre admin' ?></button>
              </form>
              <form class="user-delete" method="post" action="tr_admin.php">
                <?= $fields('delete', $item['id']) ?>
                <label>Pour supprimer le compte et ses playlists, retape son adresse
                  <input type="text" name="confirm_email" placeholder="<?= e($item['email']) ?>" autocomplete="off" required>
                </label>
                <button class="button button-danger button-small" type="submit">Supprimer définitivement</button>
              </form>
            </div>
          </details>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Pages">
      <?php if ($page > 1): ?><a href="<?= e($view(['page' => $page - 1])) ?>">← Précédente</a><?php endif; ?>
      <span>Page <?= $page ?> sur <?= $pages ?></span>
      <?php if ($page < $pages): ?><a href="<?= e($view(['page' => $page + 1])) ?>">Suivante →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
<?php render_footer(); ?>
