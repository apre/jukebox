<?php

// Console d’administration : les playlists de tous les comptes, privées comprises.

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/administration.php';

const PLAYLISTS_PER_PAGE = 25;

$admin = require_admin();
$text = function ($name) {
    return isset($_GET[$name]) && is_string($_GET[$name]) ? trim($_GET[$name]) : '';
};
$filters = [
    'all' => ['Toutes', '1 = 1'],
    'public' => ['Publiques', 's.`public` = 1'],
    'private' => ['Privées', 's.`public` = 0'],
];
$search = $text('q');
$filter = isset($filters[$text('filter')]) ? $text('filter') : 'all';
$user_id = positive_int($text('user'));
$shown_id = positive_int($text('playlist')); // une seule playlist, avec ses pistes

$where = $filters[$filter][1];
$params = [];
if ($search !== '') {
    $where .= " AND (s.nom LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR u.display_name LIKE ? ESCAPE '!')";
    $params = array_fill(0, 3, like_pattern($search));
}
if ($user_id !== null) {
    $where .= ' AND s.fk_user = ?';
    $params[] = $user_id;
}
if ($shown_id !== null) {
    $where = 's.id = ?';
    $params = [$shown_id];
}
$found = (int) db_query('SELECT COUNT(*) FROM sessions s LEFT JOIN users u ON u.id = s.fk_user WHERE ' . $where, $params)->fetchColumn();
$pages = max(1, (int) ceil($found / PLAYLISTS_PER_PAGE));
$page = min($pages, positive_int($text('page')) ?: 1);
$playlists = fetch_playlists($where, $params, sprintf('ORDER BY s.id DESC LIMIT %d OFFSET %d', PLAYLISTS_PER_PAGE, ($page - 1) * PLAYLISTS_PER_PAGE));
$tracks = $shown_id !== null && $playlists ? playlist_tracks($shown_id) : [];
$owner = $user_id !== null ? fetch_users('u.id = ?', [$user_id]) : [];

$state = ['q' => $search, 'filter' => $filter === 'all' ? '' : $filter, 'user' => (string) $user_id, 'playlist' => (string) $shown_id, 'page' => $page > 1 ? (string) $page : ''];
$view = function ($changes = []) use ($state) {
    $query = array_filter(array_merge($state, $changes), 'strlen');
    return 'admin_playlists.php' . ($query ? '?' . http_build_query($query) : '');
};
/** Champs communs à toutes les actions : jeton, action, playlist visée et vue où revenir. */
$fields = function ($action, $id) use ($state) {
    $html = csrf_field();
    foreach (['action' => $action, 'id' => $id] + $state as $name => $value) {
        $html .= '<input type="hidden" name="' . $name . '" value="' . e($value) . '">';
    }
    return $html;
};

render_header('Playlists · Administration', $admin);
?>
<div class="page-heading">
  <div>
    <p class="eyebrow"><a href="admin.php">Console</a></p>
    <h1>Playlists</h1>
  </div>
</div>

<section class="panel" aria-label="Playlists de tous les comptes">
  <?php if ($shown_id !== null): ?>
    <p><a href="admin_playlists.php">← Toutes les playlists</a></p>
  <?php else: ?>
    <form class="admin-filters" method="get" action="admin_playlists.php">
      <?php if ($user_id !== null): ?><input type="hidden" name="user" value="<?= $user_id ?>"><?php endif; ?>
      <label class="sr-only" for="playlist-search">Chercher une playlist ou son propriétaire</label>
      <input id="playlist-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Playlist ou propriétaire…">
      <label class="sr-only" for="playlist-filter">Afficher</label>
      <select id="playlist-filter" name="filter">
        <?php foreach ($filters as $key => $item): ?>
          <option value="<?= e($key) ?>"<?= $key === $filter ? ' selected' : '' ?>><?= e($item[0]) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="button button-small" type="submit">Chercher</button>
    </form>
    <?php if ($user_id !== null): ?>
      <p>Seulement celles de <strong><?= e($owner ? $owner[0]['email'] : 'ce compte, qui n’existe plus') ?></strong>. <a href="admin_playlists.php">Voir toutes les playlists</a></p>
    <?php endif; ?>
  <?php endif; ?>

  <?php if (!$playlists): ?>
    <p class="empty-state">Aucune playlist ne correspond.</p>
  <?php endif; ?>
  <ul class="user-list">
    <?php foreach ($playlists as $item): ?>
      <li class="user-row">
        <div class="user-main">
          <strong><?= e($item['name']) ?></strong>
          <span class="visibility <?= $item['public'] ? 'visibility-public' : 'visibility-private' ?>"><?= $item['public'] ? 'Publique' : 'Privée' ?></span>
          <p class="muted"><?= $item['user_email'] === null ? 'Sans propriétaire' : e($item['user_name'] . ' (' . $item['user_email'] . ')') ?></p>
          <p class="muted"><?= $item['tracks'] ?> piste<?= $item['tracks'] > 1 ? 's' : '' ?> · <?= e(format_duration($item['seconds'])) ?> · créée le <?= e(substr($item['created_at'], 0, 10)) ?></p>
        </div>
        <details class="user-actions"<?= $shown_id !== null ? ' open' : '' ?>>
          <summary class="button button-secondary button-small" aria-label="Gérer <?= e($item['name']) ?>">Gérer</summary>
          <div class="user-actions-body">
            <?php if ($shown_id === null): ?>
              <a class="button button-secondary button-small" href="admin_playlists.php?playlist=<?= $item['id'] ?>">Voir les pistes</a>
            <?php endif; ?>
            <form method="post" action="tr_admin.php">
              <?= $fields($item['public'] ? 'playlist_private' : 'playlist_public', $item['id']) ?>
              <button class="button button-secondary button-small" type="submit"><?= $item['public'] ? 'Rendre privée' : 'Rendre publique' ?></button>
            </form>
            <form method="post" action="tr_admin.php" data-confirm="Supprimer définitivement « <?= e($item['name']) ?> » et ses pistes ?">
              <?= $fields('playlist_delete', $item['id']) ?>
              <button class="button button-danger button-small" type="submit">Supprimer</button>
            </form>
            <form class="user-delete" method="post" action="tr_admin.php" data-confirm="Donner « <?= e($item['name']) ?> » à cet autre compte ?">
              <?= $fields('playlist_transfer', $item['id']) ?>
              <label>Donner à un autre compte
                <input type="email" name="email" placeholder="Adresse e-mail" autocomplete="off" required>
              </label>
              <button class="button button-secondary button-small" type="submit">Transférer</button>
            </form>
          </div>
        </details>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($shown_id !== null && $playlists): ?>
    <h2>Pistes</h2>
    <?php if (!$tracks): ?><p>Aucune piste.</p><?php endif; ?>
    <ol>
      <?php foreach ($tracks as $track): ?>
        <li><?= e($track['title']) ?> <span class="muted"><?= $track['duree'] === null ? '' : e(format_duration($track['duree'])) ?></span></li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Pages">
      <?php if ($page > 1): ?><a href="<?= e($view(['page' => (string) ($page - 1)])) ?>">← Précédente</a><?php endif; ?>
      <span>Page <?= $page ?> sur <?= $pages ?></span>
      <?php if ($page < $pages): ?><a href="<?= e($view(['page' => (string) ($page + 1)])) ?>">Suivante →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
<?php render_footer(); ?>
