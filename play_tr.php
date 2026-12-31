<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
$return_to = 'index.php?session=' . rawurlencode($hash);
$video_id = youtube_video_id(isset($_POST['url']) ? $_POST['url'] : '');
if (!$video_id) {
    set_flash('error', 'Ce lien YouTube n’est pas valide.');
    redirect($return_to);
}

try {
    $metadata = youtube_metadata($video_id);
} catch (RuntimeException $exception) {
    set_flash('error', $exception->getMessage());
    redirect($return_to);
}

$mysqli = db();
$transaction = false;
try {
    $mysqli->begin_transaction();
    $transaction = true;
    $playlist_id = (int) $playlist['id'];
    $user_id = (int) $user['id'];

    $stmt = $mysqli->prepare('SELECT id FROM sessions WHERE id = ? AND fk_user = ? FOR UPDATE');
    $stmt->bind_param('ii', $playlist_id, $user_id);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) {
        throw new RuntimeException('Playlist introuvable.');
    }

    $stmt = $mysqli->prepare('SELECT COALESCE(MAX(`position`), 0) + 1 AS next_position FROM playlist WHERE fk_session = ?');
    $stmt->bind_param('i', $playlist_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $position = (int) $row['next_position'];

    $stmt = $mysqli->prepare('INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('ssiii', $metadata['title'], $video_id, $metadata['duration'], $playlist_id, $position);
    $stmt->execute();
    $mysqli->commit();
    $transaction = false;
    set_flash('success', 'Vidéo ajoutée à la fin de la playlist.');
} catch (Throwable $exception) {
    if ($transaction) {
        $mysqli->rollback();
    }
    error_log($exception->getMessage());
    set_flash('error', 'La vidéo n’a pas pu être ajoutée.');
}
redirect($return_to);
