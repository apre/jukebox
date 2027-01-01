<?php

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(405, ['error' => 'Méthode non autorisée.']);
}
$user = current_user();
if (!$user) {
    json_response(401, ['error' => 'Connexion requise.']);
}
if (!csrf_is_valid()) {
    json_response(419, ['error' => 'La session a expiré.']);
}

$hash = isset($_POST['session']) && is_string($_POST['session']) ? $_POST['session'] : '';
$query = isset($_POST['q']) && is_string($_POST['q']) ? trim($_POST['q']) : '';
$playlist = find_playlist($hash);
if (!$playlist || !is_playlist_owner($playlist, $user)) {
    json_response(404, ['error' => 'Playlist introuvable.']);
}

$length = string_length($query);
if ($length < 2 || $length > 100) {
    json_response(422, ['error' => 'La recherche doit contenir entre 2 et 100 caractères.']);
}

$cache_key = hash('sha256', $hash . "\n" . $query);
$cache = isset($_SESSION['youtube_search_cache']) && is_array($_SESSION['youtube_search_cache']) ? $_SESSION['youtube_search_cache'] : [];
if (isset($cache[$cache_key]['time'], $cache[$cache_key]['results']) && is_array($cache[$cache_key]['results']) && time() - (int) $cache[$cache_key]['time'] < 600) {
    json_response(200, ['results' => $cache[$cache_key]['results'], 'cached' => true]);
}

try {
    $results = youtube_search_videos($query);
} catch (RuntimeException $exception) {
    json_response(502, ['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    json_response(500, ['error' => 'La recherche YouTube a échoué.']);
}

$cache[$cache_key] = ['time' => time(), 'results' => $results];
if (count($cache) > 20) {
    array_shift($cache);
}
$_SESSION['youtube_search_cache'] = $cache;
json_response(200, ['results' => $results]);
