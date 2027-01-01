<?php

// Import en plusieurs requêtes, car une playlist demande une centaine de recherches.
// La première (url) lit la playlist Spotify ; les suivantes (import) traitent
// chacune quelques titres, jusqu’à ce que « remaining » vaille 0.

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/spotify.php';

const SPOTIFY_BATCH = 4;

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
    $import = bin2hex(random_bytes(8));
    $_SESSION['spotify_import'] = ['id' => $import, 'playlist' => (int) $playlist['id'], 'tracks' => $source['tracks']];
    json_response(200, [
        'import' => $import,
        'name' => $source['name'],
        'remaining' => count($source['tracks']),
        'truncated' => $source['truncated'],
    ]);
}

$state = isset($_SESSION['spotify_import']) ? $_SESSION['spotify_import'] : null;
if (!is_array($state) || $state['id'] !== $_POST['import'] || $state['playlist'] !== (int) $playlist['id']) {
    json_response(409, ['error' => 'Cet import est terminé ou a été remplacé par un autre.']);
}

$batch = array_slice($state['tracks'], 0, SPOTIFY_BATCH);
try {
    $videos = spotify_resolve_tracks($batch);
} catch (RuntimeException $exception) {
    json_response(502, ['error' => $exception->getMessage()]);
}

$db = db();
$playlist_id = (int) $playlist['id'];
$added = 0;
$existing = 0;
$missing = [];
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
        if ($video === null) {
            $missing[] = spotify_track_label($track);
        } elseif (isset($known[$video['id']])) {
            $existing++;
        } else {
            db_query(
                'INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)',
                [spotify_track_label($track), $video['id'], $video['duration'], $playlist_id, ++$position]
            );
            $known[$video['id']] = true;
            $added++;
        }
    }
    $db->commit();
} catch (Throwable $exception) {
    $db->rollBack();
    error_log($exception->getMessage());
    json_response(500, ['error' => 'Les titres n’ont pas pu être ajoutés.']);
}

$state['tracks'] = array_slice($state['tracks'], SPOTIFY_BATCH);
if ($state['tracks']) {
    $_SESSION['spotify_import'] = $state;
} else {
    unset($_SESSION['spotify_import']);
}
json_response(200, [
    'remaining' => count($state['tracks']),
    'added' => $added,
    'existing' => $existing,
    'missing' => $missing,
]);
