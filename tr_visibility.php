<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
$public = isset($_POST['public']) && $_POST['public'] === '1' ? 1 : 0;
$stmt = db()->prepare('UPDATE sessions SET `public` = ? WHERE id = ? AND fk_user = ?');
$stmt->bind_param('iii', $public, $playlist['id'], $user['id']);
$stmt->execute();

set_flash('success', $public ? 'La playlist est maintenant publique.' : 'La playlist est maintenant privée.');
redirect('index.php?session=' . rawurlencode($hash));
