<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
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

    $stmt = $mysqli->prepare('DELETE FROM playlist WHERE fk_session = ?');
    $stmt->bind_param('i', $playlist_id);
    $stmt->execute();
    $stmt = $mysqli->prepare('DELETE FROM sessions WHERE id = ?');
    $stmt->bind_param('i', $playlist_id);
    $stmt->execute();
    $mysqli->commit();
    $transaction = false;
    set_flash('success', 'Playlist supprimée.');
} catch (Throwable $exception) {
    if ($transaction) {
        $mysqli->rollback();
    }
    error_log($exception->getMessage());
    set_flash('error', 'La playlist n’a pas pu être supprimée.');
    redirect('index.php?session=' . rawurlencode($hash));
}
redirect('index.php');
