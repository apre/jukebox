<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
$id = positive_int(isset($_POST['id']) ? $_POST['id'] : null);
if (!$id) {
    set_flash('error', 'Vidéo invalide.');
    redirect('index.php?session=' . rawurlencode($hash));
}

$stmt = db()->prepare('DELETE p FROM playlist p INNER JOIN sessions s ON s.id = p.fk_session WHERE p.id = ? AND s.id = ? AND s.fk_user = ?');
$stmt->bind_param('iii', $id, $playlist['id'], $user['id']);
$stmt->execute();

set_flash('success', $stmt->affected_rows === 1 ? 'Vidéo supprimée.' : 'Vidéo introuvable.');
redirect('index.php?session=' . rawurlencode($hash));
