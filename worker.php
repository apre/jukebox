<?php

/**
 * API du conteneur qui prépare l’audio hors connexion (worker/worker.mjs). C’est toujours
 * lui qui appelle. Pas de session ni de CSRF : le jeton AUDIO_WORKER_TOKEN fait foi.
 */

ini_set('display_errors', '0');
define('JUKEBOX_NO_SESSION', true);

require_once __DIR__ . '/connect_inc.php';

// Vérifié avant d’ouvrir la base. Sans jeton configuré, la page n’existe pas.
$token = config_value('AUDIO_WORKER_TOKEN');
if ($token === '' || !hash_equals($token, isset($_SERVER['HTTP_X_WORKER_TOKEN']) ? $_SERVER['HTTP_X_WORKER_TOKEN'] : '')) {
    http_response_code(404);
    exit('Introuvable.');
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/audio_files.php';

function worker_response($status, $message = '')
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

/**
 * Reçoit le fichier chiffré envoyé en corps brut. Seul un fichier complet est mis en place.
 * Renvoie [code, message], sans exit : il sauterait le bloc finally, qui fait le ménage.
 */
function receive_audio_file($id)
{
    $expected = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($expected > AUDIO_MAX_SIZE) {
        return [413, 'Fichier trop lourd.'];
    }
    if (!is_audio_file_working($id)) {
        return [409, 'Ce titre n’est plus réservé.'];
    }

    $temporary = audio_temporary_path($id);
    try {
        $input = fopen('php://input', 'rb');
        $output = fopen($temporary, 'xb');
        if (!$input || !$output) {
            throw new RuntimeException('Fichier audio impossible à écrire.');
        }
        $size = stream_copy_to_stream($input, $output, AUDIO_MAX_SIZE + 1);
        // fclose() vide le tampon : un disque plein peut n’apparaître qu’ici.
        if (!fclose($output) || $size === false) {
            throw new RuntimeException('Fichier audio impossible à écrire.');
        }
        if ($size === 0 && $expected > 0) {
            // PHP vide le corps d’une requête qui dépasse post_max_size.
            return [413, 'Fichier refusé par PHP : augmente post_max_size.'];
        }
        if ($size > AUDIO_MAX_SIZE) {
            return [413, 'Fichier trop lourd.'];
        }
        clearstatcache(true, $temporary);
        if ($size !== $expected || $size < AUDIO_MIN_SIZE || filesize($temporary) !== $size
            || file_get_contents($temporary, false, null, 0, strlen(AUDIO_MAGIC)) !== AUDIO_MAGIC) {
            return [400, 'Fichier incomplet ou invalide.'];
        }
        if (!publish_audio_file($id, $temporary, $size)) {
            return [409, 'Ce titre n’est plus réservé.'];
        }
        return [204, ''];
    } finally {
        @unlink($temporary); // déjà renommé si tout va bien
    }
}

require_post();

$key_id = isset($_SERVER['HTTP_X_WORKER_KEY_ID']) ? $_SERVER['HTTP_X_WORKER_KEY_ID'] : '';
if (!preg_match('/^[0-9a-f]{64}$/D', $key_id)) {
    worker_response(400, 'En-tête X-Worker-Key-Id absent ou invalide.');
}
if (!accept_audio_key($key_id)) {
    worker_response(409, 'Le secret du conteneur a changé. Restaure l’ancien, ou lance bin/admin audio:reset.');
}

$action = isset($_GET['action']) && is_string($_GET['action']) ? $_GET['action'] : '';
$id = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
if (in_array($action, ['device', 'upload', 'fail'], true) && !preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id)) {
    worker_response(400, 'Identifiant invalide.');
}

switch ($action) {
    case 'devices':
        json_response(200, array_map(function ($device) {
            return ['id' => $device['id'], 'user_id' => (int) $device['fk_user'], 'public_key' => $device['public_key']];
        }, db_query('SELECT id, fk_user, public_key FROM audio_devices WHERE wrapped_key IS NULL ORDER BY created_at, id')->fetchAll()));

    case 'device':
        $wrapped = isset($_POST['wrapped_key']) && is_string($_POST['wrapped_key']) ? $_POST['wrapped_key'] : '';
        // RSA 3072 bits : toujours 384 octets, soit 512 caractères en base64.
        if (!preg_match('~^[A-Za-z0-9+/]{512}$~D', $wrapped)) {
            worker_response(400, 'Clé invalide.');
        }
        $updated = db_query('UPDATE audio_devices SET wrapped_key = ? WHERE id = ? AND wrapped_key IS NULL', [$wrapped, $id])->rowCount();
        worker_response($updated === 1 ? 204 : 409);

    case 'claim':
        clean_audio_files();
        $file = claim_audio_file();
        $file ? json_response(200, $file) : worker_response(204);

    case 'upload':
        list($status, $message) = receive_audio_file($id);
        worker_response($status, $message);

    case 'fail':
        $error = isset($_POST['error']) && is_string($_POST['error']) ? $_POST['error'] : '';
        $retry = isset($_POST['retry']) && $_POST['retry'] === '1';
        fail_audio_file($id, $error, $retry) ? worker_response(204) : worker_response(409, 'Ce titre n’est plus réservé.');

    default:
        worker_response(400, 'Action inconnue.');
}
