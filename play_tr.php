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

$db = db();
$transaction = false;
try {
    $db->beginTransaction();
    $transaction = true;
    $playlist_id = (int) $playlist['id'];

    if (!lock_playlist($playlist_id, (int) $user['id'])) {
        throw new RuntimeException('Playlist introuvable.');
    }

    $position = (int) db_query('SELECT COALESCE(MAX(`position`), 0) + 1 FROM playlist WHERE fk_session = ?', [$playlist_id])->fetchColumn();
    db_query(
        'INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)',
        [$metadata['title'], $video_id, $metadata['duration'], $playlist_id, $position]
    );
    $db->commit();
    $transaction = false;
    set_flash('success', 'Vidéo ajoutée à la fin de la playlist.');
} catch (Throwable $exception) {
    if ($transaction) {
        $db->rollBack();
    }
    error_log($exception->getMessage());
    set_flash('error', 'La vidéo n’a pas pu être ajoutée.');
}
redirect($return_to);
