<?php

// Import en plusieurs requêtes, car une playlist demande une centaine de recherches.
// url : lit la playlist Spotify et met ses titres dans la file ; import : en traite
// quelques-uns, à répéter jusqu’à ce que « remaining » vaille 0. La file est en base :
// un import interrompu reprend où il en était, même depuis un autre appareil.
// retry : remet les introuvables dans la file ; forget : retire un titre (id) ou « all ».

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/spotify.php';

const SPOTIFY_BATCH = 4;

/** Titres du prochain lot, pour annoncer ce qui est en cours. */
function spotify_next_labels($playlist_id)
{
    return array_map('spotify_track_label', spotify_stored_tracks($playlist_id, 'pending', SPOTIFY_BATCH));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(405, ['error' => 'Méthode non autorisée.']);
}
$user = current_user();
if (!$user) {
    json_response(401, ['error' => 'Connexion requise.']);
}
if (!csrf_is_valid()) {
    json_response(419, ['error' => 'La session a expiré.']);
}

$hash = isset($_POST['session']) && is_string($_POST['session']) ? $_POST['session'] : '';
$playlist = find_playlist($hash);
if (!$playlist || !is_playlist_owner($playlist, $user)) {
    json_response(404, ['error' => 'Playlist introuvable.']);
}

$playlist_id = (int) $playlist['id'];
// Les recherches durent plusieurs secondes : les autres pages ne doivent pas attendre.
session_write_close();

if (isset($_POST['forget'])) {
    if ($_POST['forget'] === 'all') {
        db_query('DELETE FROM spotify_tracks WHERE fk_session = ?', [$playlist_id]);
    } else {
        db_query('DELETE FROM spotify_tracks WHERE fk_session = ? AND id = ?', [$playlist_id, positive_int($_POST['forget'])]);
    }
    json_response(200, ['remaining' => spotify_pending_count($playlist_id)]);
}

if (isset($_POST['retry'])) {
    db_query("UPDATE spotify_tracks SET status = 'pending' WHERE fk_session = ?", [$playlist_id]);
    json_response(200, ['remaining' => spotify_pending_count($playlist_id), 'next' => spotify_next_labels($playlist_id)]);
}

if (!isset($_POST['import'])) {
    $spotify_id = spotify_playlist_id(isset($_POST['url']) ? $_POST['url'] : '');
    if ($spotify_id === null) {
        json_response(422, ['error' => 'Ce lien de playlist Spotify n’est pas valide.']);
    }
    try {
        $source = spotify_playlist($spotify_id);
    } catch (RuntimeException $exception) {
        json_response(502, ['error' => $exception->getMessage()]);
    }
    if (!$source['tracks']) {
        json_response(422, ['error' => 'Cette playlist Spotify ne contient aucun titre.']);
    }
    $db = db();
    $db->beginTransaction();
    try {
        if (!lock_playlist($playlist_id, (int) $user['id'])) {
            throw new RuntimeException('Playlist introuvable.');
        }
        spotify_queue_tracks($playlist_id, $source['tracks']);
        $db->commit();
    } catch (Throwable $exception) {
        $db->rollBack();
        error_log($exception->getMessage());
        json_response(500, ['error' => 'L’import n’a pas pu être enregistré.']);
    }
    json_response(200, [
        'name' => $source['name'],
        'remaining' => spotify_pending_count($playlist_id),
        'truncated' => $source['truncated'],
        'next' => spotify_next_labels($playlist_id),
    ]);
}

$batch = spotify_stored_tracks($playlist_id, 'pending', SPOTIFY_BATCH);
try {
    $videos = spotify_resolve_tracks($batch);
} catch (RuntimeException $exception) {
    json_response(502, ['error' => $exception->getMessage()]);
}

$db = db();
$added = 0;
$existing = 0;
$missing = [];
$results = []; // journal affiché pendant l’import
$db->beginTransaction();
try {
    if (!lock_playlist($playlist_id, (int) $user['id'])) {
        throw new RuntimeException('Playlist introuvable.');
    }
    // Relancer un import ne crée pas de doublons.
    $known = array_flip(db_query('SELECT yt_code FROM playlist WHERE fk_session = ? AND yt_code IS NOT NULL', [$playlist_id])->fetchAll(PDO::FETCH_COLUMN));
    $position = (int) db_query('SELECT COALESCE(MAX(`position`), 0) FROM playlist WHERE fk_session = ?', [$playlist_id])->fetchColumn();
    foreach ($batch as $index => $track) {
        $video = $videos[$index];
        $result = ['label' => spotify_track_label($track), 'status' => 'added', 'video' => $video === null ? '' : $video['title']];
        if ($video === null) {
            $missing[] = $result['label'];
            $results[] = ['status' => 'missing'] + $result;
            db_query("UPDATE spotify_tracks SET status = 'missing' WHERE id = ?", [$track['id']]);
            continue;
        }
        if (isset($known[$video['id']])) {
            $existing++;
            $result['status'] = 'existing';
        } else {
            db_query(
                'INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)',
                [spotify_track_label($track), $video['id'], $video['duration'], $playlist_id, ++$position]
            );
            $known[$video['id']] = true;
            $added++;
        }
        db_query('DELETE FROM spotify_tracks WHERE id = ?', [$track['id']]);
        $results[] = $result;
    }
    $db->commit();
} catch (Throwable $exception) {
    $db->rollBack();
    error_log($exception->getMessage());
    json_response(500, ['error' => 'Les titres n’ont pas pu être ajoutés.']);
}

json_response(200, [
    'remaining' => spotify_pending_count($playlist_id),
    'added' => $added,
    'existing' => $existing,
    'missing' => $missing,
    'results' => $results,
    'next' => spotify_next_labels($playlist_id),
]);
