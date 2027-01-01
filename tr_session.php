<?php

require_once __DIR__ . '/bootstrap.php';

require_post();
$user = require_user();
verify_csrf();

$name = trim(isset($_POST['nom']) ? (string) $_POST['nom'] : '');
$public = isset($_POST['public']) && $_POST['public'] === '1' ? 1 : 0;
if ($name === '' || string_length($name) > 255) {
    set_flash('error', 'Le nom de la playlist doit contenir entre 1 et 255 caractères.');
    redirect('index.php');
}

$hash = bin2hex(random_bytes(16));
try {
    $stmt = db()->prepare('INSERT INTO sessions (nom, hash, `public`, fk_user) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('ssii', $name, $hash, $public, $user['id']);
    $stmt->execute();
} catch (mysqli_sql_exception $exception) {
    error_log($exception->getMessage());
    set_flash('error', 'La playlist n’a pas pu être créée.');
    redirect('index.php');
}

set_flash('success', 'Playlist créée.');
redirect('index.php?session=' . rawurlencode($hash));
