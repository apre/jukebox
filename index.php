<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$user = current_user();
$hash = isset($_GET['session']) && is_string($_GET['session']) ? trim($_GET['session']) : '';
$playlist = null;
$tracks = [];
$playlists = [];
$is_owner = false;

if ($hash !== '') {
    $playlist = load_playlist_or_exit($hash);
    $is_owner = is_playlist_owner($playlist, $user);
    $tracks = playlist_tracks((int) $playlist['id']);
} elseif ($user) {
    $user_id = (int) $user['id'];
    $stmt = db()->prepare('SELECT s.*, u.display_name AS owner_name, (s.fk_user = ?) AS is_owner, (SELECT COUNT(*) FROM playlist p WHERE p.fk_session = s.id) AS track_count FROM sessions s LEFT JOIN users u ON u.id = s.fk_user WHERE s.fk_user = ? OR s.`public` = 1 ORDER BY is_owner DESC, s.nom ASC');
    $stmt->bind_param('ii', $user_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $playlists[] = $row;
    }
} else {
    $result = db()->query('SELECT s.*, u.display_name AS owner_name, 0 AS is_owner, (SELECT COUNT(*) FROM playlist p WHERE p.fk_session = s.id) AS track_count FROM sessions s LEFT JOIN users u ON u.id = s.fk_user WHERE s.`public` = 1 ORDER BY s.nom ASC');
    while ($row = $result->fetch_assoc()) {
        $playlists[] = $row;
    }
}

render_header($playlist ? $playlist['nom'] : ($user ? 'Tes playlists' : 'Playlists publiques'), $user);
?>
<?php if ($playlist): ?>
  <div class="page-heading">
    <div>
      <a class="back-link" href="index.php">← Toutes les playlists</a>
      <h1><?= e($playlist['nom']) ?></h1>
      <p class="muted">Par <?= e($playlist['owner_name'] ?: 'Compte historique') ?> · <?= count($tracks) ?> titre<?= count($tracks) > 1 ? 's' : '' ?></p>
    </div>
    <span class="visibility <?= (int) $playlist['public'] === 1 ? 'visibility-public' : 'visibility-private' ?>"><?= (int) $playlist['public'] === 1 ? 'Publique' : 'Privée' ?></span>
  </div>

  <?php if ($is_owner): ?>
    <section class="management-bar" aria-label="Gestion de la playlist">
      <form method="post" action="tr_visibility.php">
        <?= csrf_field() ?>
        <input type="hidden" name="session" value="<?= e($hash) ?>">
        <input type="hidden" name="public" value="<?= (int) $playlist['public'] === 1 ? '0' : '1' ?>">
        <button class="button button-secondary" type="submit"><?= (int) $playlist['public'] === 1 ? 'Rendre privée' : 'Rendre publique' ?></button>
      </form>
      <form method="post" action="tr_del_session.php" data-confirm="Supprimer définitivement cette playlist et toutes ses vidéos ?">
        <?= csrf_field() ?>
        <input type="hidden" name="session" value="<?= e($hash) ?>">
        <button class="button button-danger" type="submit">Supprimer la playlist</button>
      </form>
    </section>

    <?php if ((int) $playlist['public'] === 1): ?>
      <section class="share-box">
        <label for="share-url">Lien public à partager</label>
        <div class="share-controls">
          <input id="share-url" type="text" readonly value="index.php?session=<?= e(rawurlencode($hash)) ?>" data-hash="<?= e($hash) ?>">
          <button id="copy-share" class="button button-secondary" type="button">Copier le lien</button>
        </div>
      </section>
    <?php endif; ?>

  <?php endif; ?>

  <section class="player-section" aria-label="Lecteur vidéo">
    <?php if ($tracks): ?>
      <div class="player-frame"><div id="youtube-player"></div></div>
    <?php else: ?>
      <div class="player-frame player-empty">Ajoute une vidéo pour lancer la lecture.</div>
    <?php endif; ?>
    <div class="player-toolbar">
      <button id="play-toggle" class="button" type="button" <?= $tracks ? '' : 'disabled' ?>>Lecture / pause</button>
      <button id="next-track" class="button button-secondary" type="button" <?= $tracks ? '' : 'disabled' ?>>Vidéo suivante</button>
      <div class="mode-switch" role="group" aria-label="Mode de lecture">
        <button class="mode-button active" type="button" data-mode="sequential" aria-pressed="true" <?= $tracks ? '' : 'disabled' ?>>Dans l’ordre</button>
        <button class="mode-button" type="button" data-mode="random" aria-pressed="false" <?= $tracks ? '' : 'disabled' ?>>Aléatoire</button>
      </div>
    </div>
    <p id="now-playing" class="now-playing" aria-live="polite"><?= $tracks ? 'Appuie sur Lecture / pause pour commencer.' : 'La playlist est vide.' ?></p>
  </section>

  <?php if ($is_owner): ?>
    <section class="add-track-compact" aria-label="Ajouter une vidéo YouTube">
      <form class="add-track-form" method="post" action="play_tr.php">
        <?= csrf_field() ?>
        <input type="hidden" name="session" value="<?= e($hash) ?>">
        <label class="sr-only" for="youtube-url">Ajouter une vidéo YouTube</label>
        <input id="youtube-url" type="text" name="url" placeholder="Ajouter une vidéo YouTube (URL)…" required>
        <button class="button button-small" type="submit">Ajouter</button>
      </form>
    </section>

    <section class="youtube-discovery" aria-labelledby="youtube-discovery-title">
      <h2 id="youtube-discovery-title">Rechercher sur YouTube</h2>
      <form id="youtube-search-form" class="add-track-form youtube-search-form" method="post" action="youtube_search.php">
        <?= csrf_field() ?>
        <input type="hidden" name="session" value="<?= e($hash) ?>">
        <label class="sr-only" for="youtube-search-query">Rechercher un titre ou un artiste sur YouTube</label>
        <input id="youtube-search-query" type="search" name="q" minlength="2" maxlength="100" placeholder="Titre, artiste, mots-clés…" autocomplete="off" required>
        <button id="youtube-search-submit" class="button button-small" type="submit">Rechercher</button>
      </form>
      <p id="youtube-search-status" class="muted" aria-live="polite"></p>
      <div id="youtube-search-results" class="youtube-search-results"></div>
      <section id="direct-player" class="direct-player" aria-label="Lecture directe" hidden>
        <div class="direct-player-heading">
          <h2 id="direct-player-title" class="title-scroll" data-full-title="" title=""><span class="title-scroll-text"></span></h2>
          <button id="direct-player-close" class="button button-small button-quiet" type="button">Fermer</button>
        </div>
        <div class="player-frame">
          <iframe id="direct-player-frame" title="Lecture directe YouTube" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
        </div>
      </section>
    </section>
  <?php endif; ?>

  <section class="tracks-section">
    <div class="section-heading">
      <div>
        <h2>Pistes</h2>
        <?php if ($is_owner && $tracks): ?><p class="muted">Glisse la poignée ↕ ou utilise les boutons ↑ ↓ pour changer l’ordre.</p><?php endif; ?>
      </div>
    </div>
    <?php if ($tracks): ?>
      <div class="track-search">
        <label for="track-search-input">Rechercher dans cette playlist</label>
        <div class="track-search-controls">
          <input type="search" id="track-search-input" placeholder="Titre ou artiste…" autocomplete="off" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false" aria-controls="track-search-results">
          <button type="button" id="track-search-clear" class="button button-quiet">Effacer</button>
          <div id="track-search-results" class="track-search-results" role="listbox" hidden></div>
        </div>
        <p id="track-search-count" class="muted" aria-live="polite"></p>
      </div>
    <?php endif; ?>
    <p id="reorder-status" class="muted" aria-live="polite"></p>
    <?php if ($tracks): ?>
      <ol id="track-list" class="track-list">
        <?php foreach ($tracks as $index => $track): ?>
          <li class="track-item" data-id="<?= (int) $track['id'] ?>">
            <?php if ($is_owner): ?>
              <div class="reorder-controls">
                <span class="drag-handle" title="Glisser pour réordonner" aria-hidden="true">↕</span>
                <div class="move-buttons">
                  <button class="move-track" type="button" data-direction="up" aria-label="Monter <?= e($track['title']) ?>" title="Monter">↑</button>
                  <button class="move-track" type="button" data-direction="down" aria-label="Descendre <?= e($track['title']) ?>" title="Descendre">↓</button>
                </div>
              </div>
            <?php endif; ?>
            <span class="track-position"><?= $index + 1 ?></span>
            <button class="track-play" type="button" data-track-id="<?= (int) $track['id'] ?>" aria-label="Lire <?= e($track['title']) ?>">
              <span class="track-title title-scroll" title="<?= e($track['title']) ?>" data-full-title="<?= e($track['title']) ?>"><span class="title-scroll-text"><?= e(truncate_text($track['title'], 40)) ?></span></span>
              <span class="track-duration"><?= e(format_duration($track['duree'])) ?></span>
            </button>
            <?php if ($is_owner): ?>
              <form method="post" action="tr_del_playlist.php" data-confirm="Supprimer cette vidéo de la playlist ?">
                <?= csrf_field() ?>
                <input type="hidden" name="session" value="<?= e($hash) ?>">
                <input type="hidden" name="id" value="<?= (int) $track['id'] ?>">
                <button class="button button-quiet delete-button" type="submit">Supprimer</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php else: ?>
      <div class="empty-state">Cette playlist ne contient encore aucune vidéo.</div>
    <?php endif; ?>
  </section>

  <?php
  $client_tracks = array_map(function ($track) {
      return [
          'id' => (int) $track['id'],
          'title' => (string) $track['title'],
          'videoId' => (string) $track['yt_code'],
          'duration' => (int) $track['duree'],
      ];
  }, $tracks);
  ?>
  <script>
    window.JUKEBOX = <?= json_encode([
        'playlistHash' => $hash,
        'playlistName' => (string) $playlist['nom'],
        'ownerName' => (string) ($playlist['owner_name'] ?: 'Jukebox'),
        'tracks' => $client_tracks,
        'isOwner' => $is_owner,
        'csrf' => $is_owner ? csrf_token() : '',
        'reorderUrl' => 'tr_reorder.php',
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  </script>
<?php else: ?>
  <section class="hero">
    <p class="eyebrow">Ton jukebox YouTube</p>
    <h1><?= $user ? 'Tes playlists, dans le bon ordre.' : 'Écoute les playlists publiques.' ?></h1>
    <p><?= $user ? 'Crée, organise et partage ta sélection. Choisis une lecture dans l’ordre ou aléatoire.' : 'Connecte-toi pour créer tes propres playlists et gérer leur visibilité.' ?></p>
    <?php if (!$user): ?><a class="button" href="register.php">Créer gratuitement un compte</a><?php endif; ?>
  </section>

  <?php if ($user): ?>
    <section class="panel">
      <h2>Nouvelle playlist</h2>
      <form class="inline-form playlist-create-form" method="post" action="tr_session.php">
        <?= csrf_field() ?>
        <label class="sr-only" for="playlist-name">Nom de la playlist</label>
        <input id="playlist-name" type="text" name="nom" maxlength="255" placeholder="Nom de la playlist" required>
        <label class="checkbox-label"><input type="checkbox" name="public" value="1"> Publique</label>
        <button class="button" type="submit">Créer</button>
      </form>
    </section>
  <?php endif; ?>

  <section class="playlist-section">
    <div class="section-heading"><h2><?= $user ? 'Playlists accessibles' : 'Playlists publiques' ?></h2></div>
    <?php if ($playlists): ?>
      <div class="playlist-grid">
        <?php foreach ($playlists as $item): ?>
          <article class="playlist-card">
            <span class="visibility <?= (int) $item['public'] === 1 ? 'visibility-public' : 'visibility-private' ?>"><?= (int) $item['public'] === 1 ? 'Publique' : 'Privée' ?></span>
            <h3><a href="index.php?session=<?= e(rawurlencode($item['hash'])) ?>"><?= e($item['nom']) ?></a></h3>
            <p class="muted">Par <?= e($item['owner_name'] ?: 'Compte historique') ?> · <?= (int) $item['track_count'] ?> titre<?= (int) $item['track_count'] > 1 ? 's' : '' ?></p>
            <a class="card-link" href="index.php?session=<?= e(rawurlencode($item['hash'])) ?>">Ouvrir la playlist →</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state"><?= $user ? 'Crée ta première playlist avec le formulaire ci-dessus.' : 'Aucune playlist publique pour le moment.' ?></div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php render_footer(); ?>
