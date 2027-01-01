<?php

require_once __DIR__ . '/accounts.php';

// api.php n’a pas de session : chaque appel en laisserait une nouvelle sur le disque.
if (session_status() === PHP_SESSION_NONE && !defined('JUKEBOX_NO_SESSION')) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function db()
{
    global $con;
    return $con;
}

/** Exécute une requête préparée et renvoie son PDOStatement. */
function db_query($sql, $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/**
 * Réserve la playlist jusqu’à la fin de la transaction en cours ; renvoie false
 * si elle n’appartient pas à l’utilisateur. L’UPDATE ne change rien mais pose le
 * verrou d’écriture, car SQLite ne connaît pas SELECT ... FOR UPDATE.
 */
function lock_playlist($playlist_id, $user_id)
{
    db_query('UPDATE sessions SET fk_user = fk_user WHERE id = ? AND fk_user = ?', [$playlist_id, $user_id]);
    return db_query('SELECT id FROM sessions WHERE id = ? AND fk_user = ?', [$playlist_id, $user_id])->fetchColumn() !== false;
}

function redirect($location)
{
    header('Location: ' . $location);
    exit;
}

function require_post()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Méthode non autorisée.');
    }
}

function set_flash($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash()
{
    $flash = isset($_SESSION['flash']) ? $_SESSION['flash'] : null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function csrf_token()
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid()
{
    $expected = isset($_SESSION['csrf']) ? $_SESSION['csrf'] : '';
    $provided = isset($_POST['csrf']) ? $_POST['csrf'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');
    return is_string($expected) && $expected !== '' && is_string($provided) && hash_equals($expected, $provided);
}

function verify_csrf()
{
    if (!csrf_is_valid()) {
        http_response_code(419);
        exit('La session a expiré. Recharge la page puis réessaie.');
    }
}

const LOGIN_WINDOW = 900; // secondes
const LOGIN_MAX_PER_ACCOUNT = 5; // échecs par adresse e-mail et par IP
const LOGIN_MAX_PER_IP = 20; // échecs par IP, toutes adresses confondues

/** IP du client. Une IPv6 est réduite à son /64, qu’un seul abonné contrôle en entier. */
function client_ip_key($ip)
{
    $bytes = @inet_pton((string) $ip);
    if ($bytes === false) {
        return '';
    }
    if (strlen($bytes) === 16) {
        $bytes = strpos($bytes, str_repeat("\0", 10) . "\xff\xff") === 0
            ? substr($bytes, 12)
            : substr($bytes, 0, 8) . str_repeat("\0", 8);
    }
    return inet_ntop($bytes);
}

/**
 * Enregistre une tentative de connexion ; renvoie false si la limite est atteinte.
 * La tentative est comptée avant la vérification du mot de passe, pour que des
 * requêtes simultanées ne contournent pas la limite. Un refus n’est pas compté :
 * insister ne prolonge pas le blocage.
 */
function register_login_attempt($email, $ip)
{
    $now = time();
    $email_hash = hash('sha256', $email);
    db_query('DELETE FROM login_attempts WHERE attempted_at <= ?', [$now - LOGIN_WINDOW]);
    db_query('INSERT INTO login_attempts (ip, email_hash, attempted_at) VALUES (?, ?, ?)', [$ip, $email_hash, $now]);
    $id = (int) db()->lastInsertId();

    $for_ip = (int) db_query('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [$ip])->fetchColumn();
    $for_account = (int) db_query('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email_hash = ?', [$ip, $email_hash])->fetchColumn();
    if ($for_ip <= LOGIN_MAX_PER_IP && $for_account <= LOGIN_MAX_PER_ACCOUNT) {
        return true;
    }
    db_query('DELETE FROM login_attempts WHERE id = ?', [$id]);
    return false;
}

function clear_login_attempts($email, $ip)
{
    db_query('DELETE FROM login_attempts WHERE ip = ? AND email_hash = ?', [$ip, hash('sha256', $email)]);
}

/**
 * Vérifie une adresse et un mot de passe, pour login.php et api.php. Renvoie
 * [status, error, user_id] : error vaut null si la connexion est permise.
 */
function authenticate_user($email, $password)
{
    $refuse = function ($error, $status = 200) {
        return ['status' => $status, 'error' => $error, 'user_id' => null];
    };
    $email = strtolower(trim($email));
    $ip = client_ip_key($_SERVER['REMOTE_ADDR']);
    if (!register_login_attempt($email, $ip)) {
        header('Retry-After: ' . LOGIN_WINDOW);
        return $refuse('Trop de tentatives. Réessaie dans ' . (LOGIN_WINDOW / 60) . ' minutes.', 429);
    }
    seed_admin_quietly();
    $user = db_query('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1', [$email])->fetch();
    if (!$user) {
        // Hachage factice, aussi long qu’une vérification : le délai de réponse
        // ne doit pas révéler qu’aucun compte n’utilise cette adresse.
        password_hash('factice', PASSWORD_DEFAULT);
    }
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return $refuse('Adresse e-mail ou mot de passe incorrect.');
    }
    clear_login_attempts($email, $ip);
    // Seul moment où le mot de passe est connu : suit l’algorithme et le coût par défaut de PHP.
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    if (is_user_disabled($user['id'])) {
        // Affiché seulement avec le bon mot de passe : ne révèle rien à un tiers.
        return $refuse('Ce compte est désactivé.');
    }
    return ['status' => 200, 'error' => null, 'user_id' => (int) $user['id']];
}

/** Un compte désactivé (bin/admin) ne peut plus se connecter et perd sa session en cours. */
function is_user_disabled($user_id)
{
    return db_query('SELECT 1 FROM disabled_users WHERE fk_user = ?', [$user_id])->fetchColumn() !== false;
}

const REMEMBER_COOKIE = 'jukebox_remember';
const REMEMBER_LIFETIME = 90 * 86400; // secondes, à partir de la dernière reconnexion

function set_remember_cookie($token, $expires)
{
    setcookie(REMEMBER_COOKIE, $token, [
        'expires' => $expires,
        'path' => '/',
        'secure' => session_get_cookie_params()['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Empreinte du jeton envoyé par cet appareil, ou ''. La base ne contient que l’empreinte. */
function remember_token_hash()
{
    $token = isset($_COOKIE[REMEMBER_COOKIE]) ? $_COOKIE[REMEMBER_COOKIE] : '';
    return is_string($token) && $token !== '' ? hash('sha256', $token) : '';
}

/** « Rester connecté » : reconnaît cet appareil après la fin de la session. */
function remember_device($user_id)
{
    $token = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_LIFETIME;
    db_query('DELETE FROM remember_tokens WHERE expires_at <= ?', [time()]);
    db_query('INSERT INTO remember_tokens (token_hash, fk_user, expires_at) VALUES (?, ?, ?)', [hash('sha256', $token), $user_id, $expires]);
    set_remember_cookie($token, $expires);
}

function forget_device()
{
    $hash = remember_token_hash();
    if ($hash !== '') {
        db_query('DELETE FROM remember_tokens WHERE token_hash = ?', [$hash]);
        set_remember_cookie('', time() - 42000);
    }
}

/** Compte reconnu grâce au cookie « Rester connecté », ou 0. */
function remembered_user_id()
{
    $hash = remember_token_hash();
    return $hash === '' ? 0 : (int) db_query('SELECT fk_user FROM remember_tokens WHERE token_hash = ? AND expires_at > ?', [$hash, time()])->fetchColumn();
}

/** Rouvre une session pour un appareil reconnu, et prolonge sa durée. */
function restore_remembered_session()
{
    if (remember_token_hash() === '') {
        return;
    }
    $user_id = remembered_user_id();
    if (!$user_id || is_user_disabled($user_id)) {
        forget_device();
        return;
    }
    $expires = time() + REMEMBER_LIFETIME;
    db_query('UPDATE remember_tokens SET expires_at = ? WHERE token_hash = ?', [$expires, remember_token_hash()]);
    set_remember_cookie($_COOKIE[REMEMBER_COOKIE], $expires);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user_id;
}

function current_user()
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    if (empty($_SESSION['user_id'])) {
        restore_remembered_session();
    }
    if (empty($_SESSION['user_id']) || !is_numeric($_SESSION['user_id'])) {
        return null;
    }

    $id = (int) $_SESSION['user_id'];
    $user = db_query('SELECT id, email, display_name, role FROM users WHERE id = ? LIMIT 1', [$id])->fetch() ?: null;
    if ($user && is_user_disabled($id)) {
        $user = null;
    }

    if (!$user) {
        unset($_SESSION['user_id']);
    }
    return $user;
}

function require_user()
{
    $user = current_user();
    if (!$user) {
        set_flash('error', 'Connecte-toi pour gérer tes playlists.');
        redirect('login.php');
    }
    return $user;
}

function find_playlist($hash)
{
    if (!is_string($hash) || $hash === '') {
        return null;
    }
    return db_query('SELECT s.*, u.display_name AS owner_name FROM sessions s LEFT JOIN users u ON u.id = s.fk_user WHERE s.hash = ? LIMIT 1', [$hash])->fetch() ?: null;
}

function is_playlist_owner($playlist, $user)
{
    return $user && isset($playlist['fk_user']) && (int) $playlist['fk_user'] === (int) $user['id'];
}

function can_view_playlist($playlist, $user)
{
    return (int) $playlist['public'] === 1 || is_playlist_owner($playlist, $user);
}

function load_playlist_or_exit($hash, $owner_only = false)
{
    $playlist = find_playlist($hash);
    if (!$playlist) {
        http_response_code(404);
        exit('Playlist introuvable.');
    }

    $user = current_user();
    $allowed = $owner_only ? is_playlist_owner($playlist, $user) : can_view_playlist($playlist, $user);
    if (!$allowed) {
        http_response_code(403);
        exit('Tu n’as pas accès à cette playlist.');
    }
    return $playlist;
}

function playlist_tracks($playlist_id)
{
    return db_query('SELECT id, title, yt_code, duree, `position` FROM playlist WHERE fk_session = ? ORDER BY `position` ASC, id ASC', [$playlist_id])->fetchAll();
}

function json_response($status, $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function string_length($value)
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function truncate_text($value, $limit = 40)
{
    $value = (string) $value;
    $limit = max(1, (int) $limit);
    $count = preg_match_all('/./us', $value, $matches);
    if ($count === false || $count <= $limit) {
        return $value;
    }
    return rtrim(implode('', array_slice($matches[0], 0, $limit - 1))) . '…';
}

function format_duration($seconds)
{
    $seconds = max(0, (int) $seconds);
    $minutes = floor($seconds / 60);
    return sprintf('%d:%02d', $minutes, $seconds % 60);
}

function positive_int($value)
{
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (is_string($value) && preg_match('/^\d+$/D', $value)) {
        $number = (int) $value;
        return $number > 0 ? $number : null;
    }
    return null;
}

function youtube_video_id($url)
{
    $url = trim((string) $url);
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
        return $url;
    }
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }

    $parts = parse_url($url);
    if ($parts === false || empty($parts['host'])) {
        return null;
    }

    $host = strtolower($parts['host']);
    if (strpos($host, 'www.') === 0) {
        $host = substr($host, 4);
    }
    $path = isset($parts['path']) ? $parts['path'] : '';
    $id = null;

    if ($host === 'youtu.be') {
        if (preg_match('~^/([A-Za-z0-9_-]{11})(?:/|$)~', $path, $matches)) {
            $id = $matches[1];
        }
    } elseif ($host === 'youtube.com' || substr($host, -12) === '.youtube.com') {
        if ($path === '/watch') {
            parse_str(isset($parts['query']) ? $parts['query'] : '', $query);
            $id = isset($query['v']) && is_string($query['v']) ? $query['v'] : null;
        } elseif (preg_match('~^/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})(?:/|$)~', $path, $matches)) {
            $id = $matches[1];
        }
    } elseif ($host === 'youtube-nocookie.com' && preg_match('~^/embed/([A-Za-z0-9_-]{11})(?:/|$)~', $path, $matches)) {
        $id = $matches[1];
    }

    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}

function youtube_duration_to_seconds($duration)
{
    if (!is_string($duration) || !preg_match('/^PT(?=\d)(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $duration, $matches)) {
        return null;
    }
    $hours = isset($matches[1]) && $matches[1] !== '' ? (int) $matches[1] : 0;
    $minutes = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 0;
    $seconds = isset($matches[3]) && $matches[3] !== '' ? (int) $matches[3] : 0;
    return ($hours * 3600) + ($minutes * 60) + $seconds;
}

function youtube_api_get($path, $params)
{
    if (!in_array($path, ['search', 'videos'], true)) {
        throw new InvalidArgumentException('Endpoint YouTube invalide.');
    }
    $api_key = config_value('YOUTUBE_API_KEY');
    if ($api_key === '') {
        throw new RuntimeException('YOUTUBE_API_KEY doit être défini, dans l’environnement ou dans config.php.');
    }

    $params['key'] = $api_key;
    $url = 'https://www.googleapis.com/youtube/v3/' . $path . '?' . http_build_query($params);
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'header' => "Accept: application/json\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $response = @file_get_contents($url, false, $context);
    if ($response === false) {
        throw new RuntimeException('YouTube ne répond pas.');
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        throw new RuntimeException('Réponse YouTube invalide.');
    }
    if (isset($data['error'])) {
        $code = isset($data['error']['code']) ? (int) $data['error']['code'] : 0;
        error_log('YouTube API error ' . $code);
        throw new RuntimeException('YouTube a refusé la requête. Vérifie la clé API et son quota.');
    }
    return $data;
}

const YOUTUBE_MAX_IDS = 50; // limite de videos.list

/**
 * Titre et durée de YOUTUBE_MAX_IDS vidéos au plus, en un seul appel à YouTube.
 * Renvoie id => [title, duration], dans l’ordre demandé ; une vidéo introuvable
 * ou incomplète est absente du résultat.
 */
function youtube_metadata_list($video_ids, $fetcher = null)
{
    if ($fetcher === null) {
        $fetcher = 'youtube_api_get';
    }
    if (!is_callable($fetcher)) {
        throw new InvalidArgumentException('Fetch YouTube invalide.');
    }
    $data = call_user_func($fetcher, 'videos', [
        'id' => implode(',', $video_ids),
        'part' => 'snippet,contentDetails',
    ]);
    $found = [];
    foreach (isset($data['items']) && is_array($data['items']) ? $data['items'] : [] as $item) {
        $title = isset($item['snippet']['title']) ? trim((string) $item['snippet']['title']) : '';
        $duration = isset($item['contentDetails']['duration']) ? youtube_duration_to_seconds($item['contentDetails']['duration']) : null;
        if (isset($item['id']) && is_string($item['id']) && $title !== '' && $duration !== null) {
            $found[$item['id']] = ['title' => $title, 'duration' => $duration];
        }
    }
    $videos = [];
    foreach ($video_ids as $id) {
        if (isset($found[$id])) {
            $videos[$id] = $found[$id];
        }
    }
    return $videos;
}

function youtube_search_videos($query, $fetcher = null)
{
    $query = trim((string) $query);
    if ($query === '') {
        return [];
    }
    if ($fetcher === null) {
        $fetcher = 'youtube_api_get';
    }
    if (!is_callable($fetcher)) {
        throw new InvalidArgumentException('Fetch YouTube invalide.');
    }

    $search = call_user_func($fetcher, 'search', [
        'part' => 'snippet',
        'type' => 'video',
        'videoEmbeddable' => 'true',
        'safeSearch' => 'none',
        'maxResults' => 10,
        'q' => $query,
    ]);
    $items = isset($search['items']) && is_array($search['items']) ? $search['items'] : [];
    $ids = [];
    $snippets = [];
    foreach ($items as $item) {
        $id = isset($item['id']['videoId']) && is_string($item['id']['videoId']) ? $item['id']['videoId'] : null;
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/', $id) || isset($snippets[$id])) {
            continue;
        }
        $ids[] = $id;
        $snippets[$id] = isset($item['snippet']) && is_array($item['snippet']) ? $item['snippet'] : [];
        if (count($ids) >= 10) {
            break;
        }
    }
    if (!$ids) {
        return [];
    }

    return array_values(youtube_playable_videos($ids, $fetcher, $snippets));
}

/** Détails des vidéos publiques et intégrables parmi 50 identifiants au plus, indexés par identifiant. */
function youtube_playable_videos($ids, $fetcher = null, $snippets = [])
{
    if ($fetcher === null) {
        $fetcher = 'youtube_api_get';
    }
    $details = call_user_func($fetcher, 'videos', [
        'id' => implode(',', $ids),
        'part' => 'contentDetails,status,snippet',
    ]);
    $detail_items = isset($details['items']) && is_array($details['items']) ? $details['items'] : [];
    $videos = [];
    foreach ($detail_items as $item) {
        if (isset($item['id']) && is_string($item['id'])) {
            $videos[$item['id']] = $item;
        }
    }

    $results = [];
    foreach ($ids as $id) {
        if (!isset($videos[$id])) {
            continue;
        }
        $video = $videos[$id];
        $status = isset($video['status']) && is_array($video['status']) ? $video['status'] : [];
        if (isset($status['embeddable']) && !$status['embeddable']) {
            continue;
        }
        if (isset($status['privacyStatus']) && $status['privacyStatus'] !== 'public') {
            continue;
        }

        $snippet = isset($video['snippet']) && is_array($video['snippet']) ? $video['snippet'] : (isset($snippets[$id]) ? $snippets[$id] : []);
        $title = isset($snippet['title']) ? trim(html_entity_decode((string) $snippet['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        if ($title === '') {
            continue;
        }
        $channel = isset($snippet['channelTitle']) ? trim(html_entity_decode((string) $snippet['channelTitle'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        $duration = isset($video['contentDetails']['duration']) ? youtube_duration_to_seconds($video['contentDetails']['duration']) : null;
        $results[$id] = [
            'id' => $id,
            'title' => $title,
            'channel' => $channel,
            'duration' => $duration,
        ];
    }
    return $results;
}
