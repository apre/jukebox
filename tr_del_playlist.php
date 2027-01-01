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

$stmt = db_query(
    'DELETE FROM playlist WHERE id = ? AND fk_session IN (SELECT id FROM sessions WHERE id = ? AND fk_user = ?)',
    [$id, $playlist['id'], $user['id']]
);

set_flash('success', $stmt->rowCount() === 1 ? 'Vidéo supprimée.' : 'Vidéo introuvable.');
redirect('index.php?session=' . rawurlencode($hash));
