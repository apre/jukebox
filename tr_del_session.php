<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
$db = db();
$transaction = false;

try {
    $db->beginTransaction();
    $transaction = true;
    $playlist_id = (int) $playlist['id'];

    if (!lock_playlist($playlist_id, (int) $user['id'])) {
        throw new RuntimeException('Playlist introuvable.');
    }

    db_query('DELETE FROM playlist WHERE fk_session = ?', [$playlist_id]);
    db_query('DELETE FROM sessions WHERE id = ?', [$playlist_id]);
    $db->commit();
    $transaction = false;
    set_flash('success', 'Playlist supprimée.');
} catch (Throwable $exception) {
    if ($transaction) {
        $db->rollBack();
    }
    error_log($exception->getMessage());
    set_flash('error', 'La playlist n’a pas pu être supprimée.');
    redirect('index.php?session=' . rawurlencode($hash));
}
redirect('index.php');
