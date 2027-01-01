<?php

// Import d’une playlist Spotify : lit ses titres, puis trouve chaque vidéo sur YouTube.
// Aucun de ces deux services n’offre d’API publique pour cela : si Spotify ou
// YouTube Music change de format, les fonctions spotify_parse_playlist() et
// youtube_music_candidates() sont à adapter.

/** Nombre maximal de titres que Spotify affiche dans sa page d’intégration. */
const SPOTIFY_MAX_TRACKS = 100;

/** Variantes à écarter quand le titre Spotify ne les mentionne pas. */
const MUSIC_VARIANTS = ['remix', 'live', 'acoustic', 'cover', 'karaoke', 'instrumental', 'slowed', 'reverb', 'nightcore', '8d', 'sped', 'concert', 'acapella', 'reaction', 'mashup', 'tribute', 'demo'];

/** Identifiant tiré d’un lien open.spotify.com/playlist/… ou d’une URI spotify:playlist:… */
function spotify_playlist_id($url)
{
    $pattern = '~^(?:spotify:playlist:|(?:https?://)?open\.spotify\.com/(?:intl-[a-z-]+/)?(?:embed/)?(?:user/[^/?#]+/)?playlist/)([A-Za-z0-9]{22})(?:[/?#]|$)~i';
    return is_string($url) && preg_match($pattern, trim($url), $matches) ? $matches[1] : null;
}

/** Requête HTTPS ; renvoie null si le service ne répond pas. */
function https_request($url, $headers = [], $body = null)
{
    $http = [
        'method' => $body === null ? 'GET' : 'POST',
        'timeout' => 10,
        'header' => implode("\r\n", array_merge(['User-Agent: Mozilla/5.0', 'Accept-Language: en'], $headers)),
    ];
    if ($body !== null) {
        $http['content'] = $body;
    }
    $response = @file_get_contents($url, false, stream_context_create(['http' => $http]));
    return $response === false ? null : $response;
}

/** @return array{name: string, tracks: array} */
function spotify_playlist($id)
{
    $html = https_request('https://open.spotify.com/embed/playlist/' . rawurlencode($id));
    if ($html === null) {
        throw new RuntimeException('Spotify ne répond pas.');
    }
    return spotify_parse_playlist($html);
}

function spotify_parse_playlist($html)
{
    $data = preg_match('~<script id="__NEXT_DATA__"[^>]*>(.*?)</script>~s', $html, $matches) ? json_decode($matches[1], true) : null;
    $page = isset($data['props']['pageProps']) ? $data['props']['pageProps'] : null;
    if (isset($page['status']) && (int) $page['status'] === 404) {
        throw new RuntimeException('Playlist Spotify introuvable. Vérifie qu’elle est publique.');
    }
    if (!isset($page['state']['data']['entity']['trackList']) || !is_array($page['state']['data']['entity']['trackList'])) {
        throw new RuntimeException('Réponse Spotify invalide.');
    }

    $entity = $page['state']['data']['entity'];
    $tracks = [];
    foreach ($entity['trackList'] as $item) {
        // Les podcasts n’ont pas d’équivalent sur YouTube Music.
        if (isset($item['entityType']) && $item['entityType'] !== 'track') {
            continue;
        }
        $title = isset($item['title']) ? trim((string) $item['title']) : '';
        // Spotify sépare les artistes par une virgule et une espace insécable :
        // un nom comme « Tyler, The Creator » contient une espace ordinaire.
        $artists = isset($item['subtitle']) ? array_values(array_filter(array_map('trim', explode(",\u{a0}", (string) $item['subtitle'])))) : [];
        if ($title === '' || !$artists) {
            continue;
        }
        $tracks[] = [
            'title' => $title,
            'artists' => $artists,
            'duration' => isset($item['duration']) ? (int) round($item['duration'] / 1000) : 0,
        ];
    }
    return [
        'name' => isset($entity['name']) ? trim((string) $entity['name']) : '',
        'tracks' => $tracks,
        'truncated' => count($entity['trackList']) >= SPOTIFY_MAX_TRACKS,
    ];
}

/** Score en dessous duquel une vidéo n’est pas retenue (voir music_match_score). */
const MUSIC_MIN_SCORE = 0.7;

/** « Artiste, Artiste - Titre » : le titre YouTube seul ne cite pas toujours l’artiste. */
function spotify_track_label($track)
{
    return truncate_text(implode(', ', $track['artists']) . ' - ' . $track['title'], 255);
}

/**
 * Résultats de YouTube Music, sans clé ni quota : search.list de l’API officielle
 * coûte 100 unités par titre, soit tout le quota quotidien pour une seule playlist.
 */
function youtube_music_search($query, $type)
{
    $filters = ['songs' => 'EgWKAQIIAWoKEAkQBRAKEAMQBA==', 'videos' => 'EgWKAQIQAWoKEAkQBRAKEAMQBA=='];
    $response = https_request(
        'https://music.youtube.com/youtubei/v1/search?prettyPrint=false',
        ['Content-Type: application/json', 'Origin: https://music.youtube.com'],
        json_encode([
            'context' => ['client' => ['clientName' => 'WEB_REMIX', 'clientVersion' => '1.' . gmdate('Ymd') . '.01.00', 'hl' => 'en']],
            'query' => $query,
            'params' => $filters[$type],
        ])
    );
    $data = $response === null ? null : json_decode($response, true);
    if (!is_array($data)) {
        throw new RuntimeException('YouTube Music ne répond pas.');
    }
    return youtube_music_candidates($data);
}

/** Extrait les vidéos d’une réponse, où qu’elles soient dans l’arborescence. */
function youtube_music_candidates($node)
{
    if (!is_array($node)) {
        return [];
    }
    if (!isset($node['musicResponsiveListItemRenderer'])) {
        $found = [];
        foreach ($node as $child) {
            $found = array_merge($found, youtube_music_candidates($child));
        }
        return $found;
    }

    $item = $node['musicResponsiveListItemRenderer'];
    $id = isset($item['playlistItemData']['videoId']) ? $item['playlistItemData']['videoId'] : null;
    $columns = [];
    foreach (array_slice(isset($item['flexColumns']) ? $item['flexColumns'] : [], 0, 2) as $column) {
        $runs = isset($column['musicResponsiveListItemFlexColumnRenderer']['text']['runs']) ? $column['musicResponsiveListItemFlexColumnRenderer']['text']['runs'] : [];
        $columns[] = implode('', array_column($runs, 'text'));
    }
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) || count($columns) < 2) {
        return [];
    }

    // Seconde colonne : « Artiste • Album • 4:39 » ou « Chaîne • 10M views • 4:39 ».
    $details = explode(' • ', $columns[1]);
    $duration = null;
    if (preg_match('/^(?:(\d+):)?(\d+):(\d\d)$/D', end($details), $time)) {
        $duration = (int) $time[1] * 3600 + (int) $time[2] * 60 + (int) $time[3];
    }
    return [['id' => $id, 'title' => $columns[0], 'artist' => $details[0], 'duration' => $duration]];
}

/** Minuscules, sans accents latins ni ponctuation. Les autres alphabets sont conservés. */
function music_normalize($text)
{
    $text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
    $accents = [
        'a' => 'àáâãäåāÀÁÂÃÄÅ', 'c' => 'çćčÇ', 'e' => 'èéêëēęěÈÉÊË', 'i' => 'ìíîïīÌÍÎÏ', 'n' => 'ñńňÑ', 'o' => 'òóôõöøōÒÓÔÕÖØ',
        's' => 'śšşŠ', 'u' => 'ùúûüūÙÚÛÜ', 'y' => 'ýÿ', 'z' => 'źżžŽ', 'l' => 'ł', 'ae' => 'æÆ', 'oe' => 'œŒ', 'ss' => 'ß',
    ];
    foreach ($accents as $plain => $letters) {
        $text = preg_replace('/[' . $letters . ']/u', $plain, $text);
    }
    $text = preg_replace("/['’]/u", '', $text);
    return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $text));
}

function music_similarity($a, $b)
{
    if ($a === '' || $b === '') {
        return 0.0;
    }
    similar_text(substr($a, 0, 200), substr($b, 0, 200), $percent);
    return $percent / 100;
}

/** Titre sans « (feat. X) », « [Official Video] » ni, sur Spotify, « - Remastered 2011 ». */
function music_core_title($title, $strip_suffix)
{
    $core = preg_replace($strip_suffix ? '/[(\[].*?[)\]]|\s+-\s+.*$/u' : '/[(\[].*?[)\]]/u', ' ', $title);
    $core = music_normalize($core);
    return $core !== '' ? $core : music_normalize($title);
}

/** Ressemblance entre un titre Spotify et une vidéo, de 0 à 1. */
function music_match_score($track, $candidate)
{
    $wanted_title = music_normalize($track['title']);
    $wanted_core = music_core_title($track['title'], true);
    $found_title = music_normalize($candidate['title']);
    $found_artist = music_normalize($candidate['artist']);
    $padded_title = ' ' . $found_title . ' ';

    $name = music_similarity($wanted_core, music_core_title($candidate['title'], false));
    // Une vidéo s’intitule souvent « Artiste - Titre (Official Video) ».
    if ($wanted_core !== '' && strpos($padded_title, ' ' . $wanted_core . ' ') !== false) {
        $name = max($name, 0.8);
    }
    if ($name < 0.6) {
        return 0.0;
    }
    $same_title = $name > 0.95;
    // À titre égal, une mention en plus (« Piano Demo ») départage les versions.
    $name = 0.7 * $name + 0.3 * max(music_similarity($wanted_title, $found_title), music_similarity($wanted_core, $found_title));
    $close = $candidate['duration'] !== null && abs($candidate['duration'] - $track['duration']) <= 3;

    $artist = 0.0;
    foreach ($track['artists'] as $name_of_artist) {
        $wanted = music_normalize($name_of_artist);
        if ($wanted === '') {
            continue;
        }
        if (strpos(' ' . $found_artist . ' ', ' ' . $wanted . ' ') !== false) {
            $artist = 1.0;
            break;
        }
        // Cité dans le titre seulement : vidéo mise en ligne par quelqu’un d’autre.
        if (strpos($padded_title, ' ' . $wanted . ' ') !== false) {
            $artist = max($artist, 0.85);
        }
        // YouTube romanise des noms que Spotify garde dans leur alphabet (米津玄師, Kenshi Yonezu).
        if ($close && $same_title && preg_match('/[a-z]/', $wanted) !== preg_match('/[a-z]/', $found_artist)) {
            $artist = max($artist, 0.8);
        }
        $artist = max($artist, music_similarity($wanted, $found_artist));
    }
    // Le bon titre par un autre artiste n’est pas une correspondance.
    if ($artist < 0.7) {
        return 0.0;
    }

    $time = 0.5;
    if ($candidate['duration'] !== null && $track['duration'] > 0) {
        $time = exp(-0.05 * abs($candidate['duration'] - $track['duration']));
    }
    $score = 0.45 * $name + 0.3 * $artist + 0.25 * $time;

    $wanted_words = explode(' ', $wanted_title);
    foreach (array_diff(MUSIC_VARIANTS, $wanted_words) as $variant) {
        if (strpos($padded_title, ' ' . $variant . ' ') !== false) {
            $score -= 0.3;
            break;
        }
    }
    return max(0.0, $score);
}

/** Identifiants des meilleures vidéos pour un titre, de la plus à la moins ressemblante. */
function youtube_music_match($track, $searcher = 'youtube_music_search')
{
    $query = $track['artists'][0] . ' - ' . $track['title'];
    $scores = [];
    // Les morceaux officiels d’abord ; les clips et reprises de chaînes ensuite.
    foreach (['songs', 'videos'] as $type) {
        foreach (call_user_func($searcher, $query, $type) as $candidate) {
            $score = music_match_score($track, $candidate);
            if ($score >= MUSIC_MIN_SCORE) {
                $scores[$candidate['id']] = max($score, isset($scores[$candidate['id']]) ? $scores[$candidate['id']] : 0);
            }
        }
        if ($scores && max($scores) >= 0.8) {
            break;
        }
    }
    arsort($scores);
    return array_map('strval', array_slice(array_keys($scores), 0, 4));
}

/**
 * Associe une vidéo lisible à chaque titre, ou null. Les vidéos sont vérifiées
 * ensemble par l’API officielle : une unité de quota par appel.
 */
function spotify_resolve_tracks($tracks, $searcher = 'youtube_music_search', $fetcher = null)
{
    $matches = [];
    $seen = 0;
    $counting_searcher = function ($query, $type) use ($searcher, &$seen) {
        $candidates = call_user_func($searcher, $query, $type);
        $seen += count($candidates);
        return $candidates;
    };
    foreach ($tracks as $index => $track) {
        $matches[$index] = youtube_music_match($track, $counting_searcher);
    }
    // YouTube Music propose toujours des vidéos, même sans rapport. Aucune pour plusieurs
    // titres : sa réponse a changé de format, ces titres ne sont pas introuvables.
    if ($seen === 0 && count($tracks) > 1) {
        throw new RuntimeException('Réponse YouTube Music illisible.');
    }
    $ids = array_values(array_unique(array_merge([], ...$matches)));
    $videos = $ids ? youtube_playable_videos($ids, $fetcher) : [];

    $resolved = [];
    foreach ($matches as $index => $candidates) {
        $resolved[$index] = null;
        foreach ($candidates as $id) {
            if (isset($videos[$id]) && $videos[$id]['duration'] !== null) {
                $resolved[$index] = $videos[$id];
                break;
            }
        }
    }
    return $resolved;
}

// --- Titres en attente ou introuvables, gardés avec la playlist (table spotify_tracks) ---

/** Met des titres dans la file. Un titre déjà connu, même introuvable, est cherché de nouveau. */
function spotify_queue_tracks($playlist_id, $tracks)
{
    foreach ($tracks as $track) {
        $artists = json_encode($track['artists'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $key = [$playlist_id, hash('sha256', $artists . "\n" . $track['title'])];
        if (db_query('SELECT 1 FROM spotify_tracks WHERE fk_session = ? AND track_hash = ?', $key)->fetchColumn()) {
            db_query("UPDATE spotify_tracks SET status = 'pending' WHERE fk_session = ? AND track_hash = ?", $key);
        } else {
            db_query('INSERT INTO spotify_tracks (fk_session, track_hash, title, artists, duration) VALUES (?, ?, ?, ?, ?)', array_merge($key, [$track['title'], $artists, $track['duration']]));
        }
    }
}

/** @param string $status « pending » ou « missing » */
function spotify_stored_tracks($playlist_id, $status, $limit = 1000)
{
    $rows = db_query('SELECT id, title, artists, duration FROM spotify_tracks WHERE fk_session = ? AND status = ? ORDER BY id LIMIT ' . (int) $limit, [$playlist_id, $status])->fetchAll();
    return array_map(function ($row) {
        return ['id' => (int) $row['id'], 'title' => $row['title'], 'artists' => json_decode($row['artists'], true), 'duration' => (int) $row['duration']];
    }, $rows);
}

function spotify_pending_count($playlist_id)
{
    return (int) db_query("SELECT COUNT(*) FROM spotify_tracks WHERE fk_session = ? AND status = 'pending'", [$playlist_id])->fetchColumn();
}
