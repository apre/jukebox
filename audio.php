<?php

/**
 * Envoie un fichier chiffré à son propriétaire, et à lui seul : audio.php?id=<uuid>.
 * Tous les refus se ressemblent, pour ne pas révéler qu’un fichier existe.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/audio_files.php';

$user = current_user();
$id = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
$file = false;
if (is_audio_allowed($user)) {
    $found = db_query("SELECT 1 FROM audio_files WHERE id = ? AND fk_user = ? AND status = 'ready'", [$id, $user['id']])->fetchColumn();
    // Chemin formé seulement avec un id présent en base. Absent : supprimé entre-temps.
    $file = $found === false ? false : @fopen(audio_path($id), 'rb');
}
// L’envoi peut durer : ne bloque pas les autres pages de la même session.
session_write_close();
header('Cache-Control: no-store');
if (!$file) {
    http_response_code(404);
    exit('Introuvable.');
}

header('Content-Type: application/octet-stream');
header('Content-Length: ' . fstat($file)['size']);
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
while (ob_get_level()) {
    ob_end_clean(); // sinon tout le fichier passe en mémoire
}
fpassthru($file);
