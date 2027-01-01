<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$hash = isset($_POST['session']) ? (string) $_POST['session'] : '';
$playlist = load_playlist_or_exit($hash, true);
$public = isset($_POST['public']) && $_POST['public'] === '1' ? 1 : 0;
db_query('UPDATE sessions SET `public` = ? WHERE id = ? AND fk_user = ?', [$public, $playlist['id'], $user['id']]);

set_flash('success', $public ? 'La playlist est maintenant publique.' : 'La playlist est maintenant privée.');
redirect('index.php?session=' . rawurlencode($hash));
