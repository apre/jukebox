<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
$return_to = 'index.php?session=' . rawurlencode($hash);

// Un lien collé (url), ou les résultats de recherche cochés (videos[]).
if (isset($_POST['videos'])) {
    $video_ids = is_array($_POST['videos']) ? array_values($_POST['videos']) : [];
    foreach ($video_ids as $id) {
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
            $video_ids = [];
            break;
        }
    }
    $video_ids = array_values(array_unique($video_ids));
    $invalid = 'Coche entre 1 et ' . YOUTUBE_MAX_IDS . ' vidéos à ajouter.';
} else {
    $video_id = youtube_video_id(isset($_POST['url']) && is_string($_POST['url']) ? $_POST['url'] : '');
    $video_ids = $video_id ? [$video_id] : [];
    $invalid = 'Ce lien YouTube n’est pas valide.';
}
if (!$video_ids || count($video_ids) > YOUTUBE_MAX_IDS) {
    set_flash('error', $invalid);
    redirect($return_to);
}

try {
    $videos = youtube_metadata_list($video_ids);
    if (!$videos) {
        throw new RuntimeException(count($video_ids) > 1 ? 'Ces vidéos YouTube sont introuvables.' : 'Vidéo YouTube introuvable.');
    }
} catch (RuntimeException $exception) {
    set_flash('error', $exception->getMessage());
    redirect($return_to);
}

$db = db();
$transaction = false;
try {
    $db->beginTransaction();
    $transaction = true;
    $playlist_id = (int) $playlist['id'];

    if (!lock_playlist($playlist_id, (int) $user['id'])) {
        throw new RuntimeException('Playlist introuvable.');
    }

    // Les derniers ajouts passent en tête, dans l’ordre de la sélection.
    db_query('UPDATE playlist SET `position` = `position` + ? WHERE fk_session = ?', [count($videos), $playlist_id]);
    $position = 1;
    foreach ($videos as $id => $video) {
        db_query(
            'INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)',
            [$video['title'], (string) $id, $video['duration'], $playlist_id, $position++]
        );
    }
    // Vidéo choisie à la main pour un titre Spotify introuvable : il n’est plus à chercher.
    $spotify_track = positive_int(isset($_POST['spotify_track']) ? $_POST['spotify_track'] : '');
    if ($spotify_track) {
        db_query('DELETE FROM spotify_tracks WHERE id = ? AND fk_session = ?', [$spotify_track, $playlist_id]);
    }
    $db->commit();
    $transaction = false;
    $added = count($videos);
    $missing = count($video_ids) - $added;
    $message = $added > 1 ? $added . ' vidéos ajoutées en haut de la playlist.' : 'Vidéo ajoutée en haut de la playlist.';
    if ($missing > 0) {
        $message .= ' ' . $missing . ($missing > 1 ? ' autres n’ont pas été trouvées' : ' autre n’a pas été trouvée') . ' sur YouTube.';
    }
    set_flash('success', $message);
} catch (Throwable $exception) {
    if ($transaction) {
        $db->rollBack();
    }
    error_log($exception->getMessage());
    set_flash('error', count($videos) > 1 ? 'Les vidéos n’ont pas pu être ajoutées.' : 'La vidéo n’a pas pu être ajoutée.');
}
redirect($return_to);
