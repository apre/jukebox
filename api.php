<?php

/**
 * API de bin/jb, l’outil avec lequel un utilisateur envoie ses propres fichiers audio,
 * déjà chiffrés. Pas de session ni de CSRF : un jeton par ordinateur, obtenu avec login.
 */

ini_set('display_errors', '0');
define('JUKEBOX_NO_SESSION', true);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/audio_files.php';

const API_TOKEN_LIFETIME = 90 * 86400; // secondes, à partir de la dernière utilisation

function api_response($status, $message = '')
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

function api_text($source, $name)
{
    return isset($source[$name]) && is_string($source[$name]) ? $source[$name] : '';
}

/** Compte auquel appartient le jeton reçu ; prolonge ce jeton. */
function api_user()
{
    $hash = hash('sha256', api_text($_SERVER, 'HTTP_X_JUKEBOX_TOKEN'));
    $user = db_query(
        'SELECT u.id, u.email, u.offline_audio, u.audio_key_id FROM api_tokens t JOIN users u ON u.id = t.fk_user WHERE t.token_hash = ? AND t.expires_at > ?',
        [$hash, time()]
    )->fetch();
    if (!$user || is_user_disabled($user['id'])) {
        api_response(401, 'Connexion expirée : lance « jb login ».');
    }
    db_query('UPDATE api_tokens SET expires_at = ? WHERE token_hash = ?', [time() + API_TOKEN_LIFETIME, $hash]);
    $user['id'] = (int) $user['id'];
    return $user;
}

function api_login()
{
    $result = authenticate_user(api_text($_POST, 'email'), api_text($_POST, 'password'));
    if ($result['error'] !== null) {
        api_response($result['status'] === 200 ? 401 : $result['status'], $result['error']);
    }
    $token = bin2hex(random_bytes(32));
    db_query('DELETE FROM api_tokens WHERE expires_at <= ?', [time()]);
    db_query('INSERT INTO api_tokens (token_hash, fk_user, expires_at) VALUES (?, ?, ?)', [hash('sha256', $token), $result['user_id'], time() + API_TOKEN_LIFETIME]);
    json_response(200, ['token' => $token, 'user_id' => $result['user_id']]);
}

/** Vidéo de la piste donnée par « track » ; false si elle n’est pas dans les playlists du compte. */
function api_track_code($user)
{
    return db_query(
        'SELECT p.yt_code FROM playlist p JOIN sessions s ON s.id = p.fk_session WHERE p.id = ? AND s.fk_user = ?',
        [(int) positive_int(api_text($_GET, 'track')), $user['id']]
    )->fetchColumn();
}

/**
 * Reçoit un fichier chiffré en corps brut et l’associe à une piste. Renvoie [code, message],
 * sans exit : il sauterait le bloc finally, qui fait le ménage.
 */
function receive_audio_file($user)
{
    $id = api_text($_GET, 'id');
    if (!preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id)) {
        return [400, 'Identifiant invalide.'];
    }
    // Le fichier est lié à cette vidéo par son chiffrement : elle doit être celle de la piste.
    $code = api_track_code($user);
    if (!is_string($code) || $code !== api_text($_GET, 'code') || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $code)) {
        return [404, 'Titre introuvable dans tes playlists.'];
    }
    $expected = (int) api_text($_SERVER, 'CONTENT_LENGTH');
    if ($expected > AUDIO_MAX_SIZE) {
        return [413, 'Fichier trop lourd : 50 Mo au plus.'];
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
            return [413, 'Fichier refusé par PHP : l’administration doit augmenter post_max_size.'];
        }
        if ($size > AUDIO_MAX_SIZE) {
            return [413, 'Fichier trop lourd : 50 Mo au plus.'];
        }
        clearstatcache(true, $temporary);
        if ($size !== $expected || $size < AUDIO_MIN_SIZE || filesize($temporary) !== $size
            || file_get_contents($temporary, false, null, 0, strlen(AUDIO_MAGIC)) !== AUDIO_MAGIC) {
            return [400, 'Fichier incomplet ou non chiffré.'];
        }
        return publish_audio_file($user['id'], $id, $code, $temporary, $size, api_text($_GET, 'replace') === '1');
    } finally {
        @unlink($temporary); // déjà renommé si tout va bien
    }
}

if (!is_audio_enabled()) {
    api_response(404, 'L’audio hors connexion n’est pas ouvert sur ce site.');
}
require_post();
$action = api_text($_GET, 'action');
if ($action === 'login') {
    api_login();
}

$user = api_user();
if ($action === 'logout') {
    db_query('DELETE FROM api_tokens WHERE token_hash = ?', [hash('sha256', api_text($_SERVER, 'HTTP_X_JUKEBOX_TOKEN'))]);
    api_response(204);
}
if ((int) $user['offline_audio'] !== 1) {
    api_response(403, 'L’audio hors connexion n’est pas activé pour ton compte : demande à l’administration.');
}

if (in_array($action, ['upload', 'device'], true)) {
    $key_id = api_text($_SERVER, 'HTTP_X_JUKEBOX_KEY_ID');
    if (!preg_match('/^[0-9a-f]{64}$/D', $key_id)) {
        api_response(400, 'Empreinte du secret absente ou invalide.');
    }
    if (!accept_audio_key($user['id'], $key_id)) {
        api_response(409, 'Tes fichiers sont chiffrés avec un autre secret.');
    }
}

switch ($action) {
    case 'account':
        json_response(200, ['email' => $user['email'], 'key_id' => $user['audio_key_id'], 'used' => audio_used($user['id']), 'quota' => audio_quota()]);

    case 'tracks':
        clean_audio_files();
        json_response(200, audio_tracks($user['id'], api_text($_GET, 'all') === '1'));

    case 'upload':
        clean_audio_files();
        list($status, $message) = receive_audio_file($user);
        api_response($status, $message);

    case 'delete':
        $code = api_track_code($user);
        if (!is_string($code)) {
            api_response(404, 'Titre introuvable dans tes playlists.');
        }
        delete_track_audio($user['id'], $code) ? api_response(204) : api_response(404, 'Ce titre n’a pas de fichier.');

    case 'devices':
        json_response(200, db_query('SELECT id, public_key, created_at FROM audio_devices WHERE fk_user = ? AND wrapped_key IS NULL ORDER BY created_at, id', [$user['id']])->fetchAll());

    case 'device':
        $wrapped = api_text($_POST, 'wrapped_key');
        // RSA 3072 bits : toujours 384 octets, soit 512 caractères en base64.
        if (!preg_match('~^[A-Za-z0-9+/]{512}$~D', $wrapped)) {
            api_response(400, 'Clé invalide.');
        }
        $updated = db_query('UPDATE audio_devices SET wrapped_key = ? WHERE id = ? AND fk_user = ? AND wrapped_key IS NULL', [$wrapped, api_text($_GET, 'id'), $user['id']])->rowCount();
        $updated === 1 ? api_response(204) : api_response(404, 'Téléphone introuvable ou déjà autorisé.');

    case 'reset':
        reset_audio($user['id']);
        api_response(204);

    default:
        api_response(400, 'Action inconnue.');
}
