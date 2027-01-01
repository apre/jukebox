<?php

// Administration en ligne de commande. Lance bin/admin, qui choisit la version de PHP.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// app.php ouvre une session PHP, inutile ici.
ini_set('session.cache_limiter', '');
ini_set('display_errors', 'stderr');

// bin/admin change de dossier : les chemins relatifs restent ceux de l’appelant.
if (getenv('JUKEBOX_CALLER_DIR')) {
    chdir(getenv('JUKEBOX_CALLER_DIR'));
}

/** Erreur à montrer telle quelle. Code 1 : échec ; code 2 : commande mal écrite. */
final class AdminError extends RuntimeException
{
}

/** nom => [arguments, description, options acceptées] ; la fonction est cmd_<nom>, « : » devenant « _ ». */
const COMMANDS = [
    'users' => ['', 'Liste les comptes', ['search', 'disabled', 'json']],
    'user' => ['<compte>', 'Détaille un compte et ses playlists', ['json']],
    'user:create' => ['<e-mail> <nom>', 'Crée un compte, avec un mot de passe généré, saisi ou lu sur l’entrée standard', ['prompt', 'stdin']],
    'user:password' => ['<compte>', 'Remplace le mot de passe (généré, saisi ou lu sur l’entrée standard)', ['prompt', 'stdin', 'yes']],
    'user:disable' => ['<compte>', 'Désactive un compte : déconnexion immédiate, données conservées', []],
    'user:enable' => ['<compte>', 'Réactive un compte', []],
    'user:promote' => ['<compte>', 'Donne les droits d’administration, pour la console web', []],
    'user:demote' => ['<compte>', 'Retire les droits d’administration', []],
    'user:delete' => ['<compte>', 'Supprime un compte, ses playlists et leurs pistes', ['yes']],
    'playlists' => ['', 'Liste les playlists et leur propriétaire', ['search', 'user', 'public', 'json']],
    'playlist' => ['<playlist>', 'Détaille une playlist et ses pistes', ['json']],
    'playlist:public' => ['<playlist>', 'Rend une playlist publique', []],
    'playlist:private' => ['<playlist>', 'Rend une playlist privée', []],
    'playlist:transfer' => ['<playlist> <compte>', 'Donne une playlist à un autre compte', ['yes']],
    'playlist:delete' => ['<playlist>', 'Supprime une playlist et ses pistes', ['yes']],
    'registration:open' => ['', 'Ouvre les inscriptions à tous', []],
    'registration:close' => ['', 'Ferme les inscriptions : seule l’administration crée des comptes', []],
    'migrate' => ['', 'Met le schéma de la base à jour', []],
    'migrate:status' => ['', 'Liste les migrations appliquées et en attente, sans rien modifier', ['json']],
    'seed' => ['', 'Crée l’administrateur décrit par ADMIN_EMAIL et ADMIN_PASSWORD, s’il n’y en a aucun', []],
    'stats' => ['', 'Statistiques de la base', ['json']],
    'logins' => ['', 'Échecs de connexion récents et blocages en cours', ['json']],
    'logins:clear' => ['[<e-mail ou IP>]', 'Lève les blocages de connexion, tous par défaut', ['yes']],
    'audio:allow' => ['<compte>', 'Autorise un compte à envoyer ses fichiers audio (bin/jb)', []],
    'audio:deny' => ['<compte>', 'Retire ce droit ; les fichiers déjà envoyés sont conservés', []],
    'check' => ['', 'Cherche les incohérences dans la base, sans rien modifier', ['json']],
    'backup' => ['[<fichier>]', 'Copie la base SQLite, même pendant que le site tourne', []],
];

const OPTIONS = [
    'search' => '--search=TEXTE   Filtre par texte',
    'user' => '--user=COMPTE    Seulement les playlists de ce compte',
    'disabled' => '--disabled       Seulement les comptes désactivés',
    'public' => '--public         Seulement les playlists publiques',
    'prompt' => '--prompt         Demande le mot de passe à choisir, sans l’afficher',
    'stdin' => '--stdin          Lit le mot de passe sur l’entrée standard',
    'json' => '--json           Sortie JSON, pour les scripts',
    'yes' => '--yes            Ne demande pas de confirmation',
];

// --- Affichage ---

/** Les noms viennent des utilisateurs : retire de quoi piloter le terminal ou fausser l’affichage. */
function clean($value)
{
    $text = preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', (string) $value);
    return $text === null ? '(texte illisible)' : $text;
}

function text_width($text)
{
    return function_exists('mb_strwidth') ? mb_strwidth($text, 'UTF-8') : (int) preg_match_all('/./us', $text);
}

function say($text)
{
    echo clean($text), "\n";
}

/** @param array $columns clé de la ligne => titre de la colonne */
function print_table($rows, $columns)
{
    if (!$rows) {
        say('Aucun résultat.');
        return;
    }
    $lines = [array_values($columns)];
    foreach ($rows as $row) {
        $line = [];
        foreach ($columns as $key => $title) {
            $line[] = truncate_text(clean($row[$key]), 50);
        }
        $lines[] = $line;
    }
    $widths = [];
    foreach ($lines as $line) {
        foreach ($line as $i => $cell) {
            $widths[$i] = max(isset($widths[$i]) ? $widths[$i] : 0, text_width($cell));
        }
    }
    array_splice($lines, 1, 0, [array_map(function ($width) {
        return str_repeat('-', $width);
    }, $widths)]);
    foreach ($lines as $line) {
        $out = '';
        foreach ($line as $i => $cell) {
            $out .= $cell . str_repeat(' ', $widths[$i] - text_width($cell) + 2);
        }
        echo rtrim($out), "\n";
    }
}

function print_json($data)
{
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
}

function human_duration($seconds)
{
    $seconds = (int) $seconds;
    return sprintf('%d h %02d min', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
}

function yes_no($value)
{
    return $value ? 'oui' : 'non';
}

function confirm($question, $options)
{
    if (isset($options['yes'])) {
        return;
    }
    if (!stream_isatty(STDIN)) {
        throw new AdminError('Confirmation impossible sans terminal : ajoute --yes.');
    }
    echo clean($question), ' Tape « oui » pour confirmer : ';
    if (strtolower(trim((string) fgets(STDIN))) !== 'oui') {
        throw new AdminError('Annulé, rien n’a été modifié.');
    }
}

// --- Accès aux données ---

function is_sqlite()
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function in_transaction($callback)
{
    db()->beginTransaction();
    try {
        $callback();
        db()->commit();
    } catch (Throwable $exception) {
        db()->rollBack();
        throw $exception;
    }
}

/** Un compte se désigne par son id ou son adresse e-mail. */
function find_user($reference)
{
    $id = positive_int($reference);
    $users = $id !== null ? fetch_users('u.id = ?', [$id]) : fetch_users('u.email = ?', [strtolower(trim($reference))]);
    if (!$users) {
        throw new AdminError('Compte introuvable : ' . $reference);
    }
    return $users[0];
}

function fetch_playlists($where = '1 = 1', $params = [])
{
    $playlists = db_query(
        'SELECT s.id, s.nom AS name, s.hash, s.`public`, s.created_at, s.fk_user AS user_id, u.email AS user_email, u.display_name AS user_name,
            (SELECT COUNT(*) FROM playlist p WHERE p.fk_session = s.id) AS tracks,
            (SELECT COALESCE(SUM(p.duree), 0) FROM playlist p WHERE p.fk_session = s.id) AS seconds
        FROM sessions s LEFT JOIN users u ON u.id = s.fk_user
        WHERE ' . $where . ' ORDER BY s.id',
        $params
    )->fetchAll();
    foreach ($playlists as &$playlist) {
        foreach (['id', 'tracks', 'seconds'] as $key) {
            $playlist[$key] = (int) $playlist[$key];
        }
        $playlist['user_id'] = $playlist['user_id'] === null ? null : (int) $playlist['user_id'];
        $playlist['public'] = (bool) $playlist['public'];
    }
    return $playlists;
}

/** Une playlist se désigne par son id ou par le code de son lien de partage. */
function get_playlist($reference)
{
    $is_hash = (bool) preg_match('/^[0-9a-f]{32}$/D', $reference);
    $playlists = fetch_playlists($is_hash ? 's.hash = ?' : 's.id = ?', [$is_hash ? $reference : (int) positive_int($reference)]);
    if (!$playlists) {
        throw new AdminError('Playlist introuvable : ' . $reference);
    }
    return $playlists[0];
}

function print_playlists($playlists)
{
    print_table(array_map(function ($playlist) {
        $playlist['owner'] = $playlist['user_email'] === null ? '(aucun)' : $playlist['user_name'] . ' (' . $playlist['user_email'] . ')';
        $playlist['public'] = yes_no($playlist['public']);
        $playlist['duration'] = human_duration($playlist['seconds']);
        return $playlist;
    }, $playlists), ['id' => 'ID', 'name' => 'Playlist', 'owner' => 'Propriétaire', 'public' => 'Publique', 'tracks' => 'Pistes', 'duration' => 'Durée', 'created_at' => 'Créée le (UTC)']);
}

/** Saisie masquée. Bash rétablit l’affichage du terminal même après Ctrl-C. */
function ask_hidden($question)
{
    echo $question;
    $answer = (string) shell_exec("bash -c 'IFS= read -rs answer && printf %s \"\$answer\"'");
    echo "\n";
    return $answer;
}

/** Renvoie [mot de passe, généré ?]. Jamais en argument : il resterait dans l’historique du shell. */
function new_password($options)
{
    if (isset($options['prompt'])) {
        if (isset($options['stdin'])) {
            throw new AdminError('Choisis entre --prompt et --stdin.', 2);
        }
        if (!stream_isatty(STDIN)) {
            throw new AdminError('Saisie impossible sans terminal : utilise --stdin.');
        }
        $password = ask_hidden('Nouveau mot de passe : ');
        check_password($password);
        if (ask_hidden('Encore une fois : ') !== $password) {
            throw new AdminError('Les deux saisies diffèrent, rien n’a été modifié.');
        }
        return [$password, false];
    }
    if (!isset($options['stdin'])) {
        return [generate_password(), true];
    }
    $password = rtrim((string) fgets(STDIN), "\r\n");
    check_password($password);
    return [$password, false];
}

function print_password($password, $generated)
{
    if ($generated) {
        say('Mot de passe, affiché une seule fois : ' . $password);
    }
}

// --- Comptes ---

function cmd_users($args, $options)
{
    $where = ['1 = 1'];
    $params = [];
    if (isset($options['search'])) {
        $where[] = "(u.email LIKE ? ESCAPE '!' OR u.display_name LIKE ? ESCAPE '!')";
        $params = [like_pattern($options['search']), like_pattern($options['search'])];
    }
    if (isset($options['disabled'])) {
        $where[] = 'd.fk_user IS NOT NULL';
    }
    $users = fetch_users(implode(' AND ', $where), $params);
    if (isset($options['json'])) {
        print_json($users);
        return;
    }
    print_table(array_map(function ($user) {
        $user['role'] = $user['role'] === 'admin' ? 'admin' : '';
        $user['state'] = $user['disabled_at'] === null ? 'actif' : 'désactivé';
        $user['audio'] = $user['audio_files'] > 0 ? format_size($user['audio_size']) : '';
        return $user;
    }, $users), ['id' => 'ID', 'email' => 'E-mail', 'display_name' => 'Nom', 'role' => 'Rôle', 'state' => 'État', 'playlists' => 'Playlists', 'tracks' => 'Pistes', 'audio' => 'Audio', 'created_at' => 'Inscrit le (UTC)']);
}

function cmd_user($args, $options)
{
    $user = find_user($args[0]);
    $playlists = fetch_playlists('s.fk_user = ?', [$user['id']]);
    if (isset($options['json'])) {
        print_json(['user' => $user, 'playlists' => $playlists]);
        return;
    }
    say('Compte n° ' . $user['id'] . ' : ' . $user['display_name'] . ' (' . $user['email'] . ')');
    say('Rôle       : ' . ($user['role'] === 'admin' ? 'administration' : 'utilisateur'));
    say('Audio      : ' . ($user['offline_audio'] ? 'autorisé' : 'non autorisé') . ', ' . $user['audio_files'] . ' fichier(s), ' . format_audio_usage($user['audio_size']));
    say('Inscrit le : ' . $user['created_at'] . ' UTC');
    say('État       : ' . ($user['disabled_at'] === null ? 'actif' : 'désactivé le ' . $user['disabled_at'] . ' UTC'));
    echo "\n";
    print_playlists($playlists);
}

function cmd_user_create($args, $options)
{
    list($password, $generated) = new_password($options);
    $id = create_user($args[0], $args[1], $password);
    say('Compte n° ' . $id . ' créé : ' . strtolower(trim($args[0])));
    print_password($password, $generated);
}

function cmd_user_password($args, $options)
{
    $user = find_user($args[0]);
    // Avec --stdin, l’entrée standard porte le mot de passe ; avec --prompt, la double saisie confirme.
    if (!isset($options['stdin']) && !isset($options['prompt'])) {
        confirm('Remplacer le mot de passe de ' . $user['email'] . ' ?', $options);
    }
    list($password, $generated) = new_password($options);
    set_user_password($user, $password);
    say('Mot de passe remplacé pour ' . $user['email'] . '. Ses sessions déjà ouvertes le restent.');
    print_password($password, $generated);
}

function cmd_user_disable($args, $options)
{
    $user = find_user($args[0]);
    if ($user['disabled_at'] !== null) {
        say($user['email'] . ' est déjà désactivé.');
        return;
    }
    set_user_disabled($user['id'], true);
    say($user['email'] . ' est désactivé.');
    $public = count(fetch_playlists('s.fk_user = ? AND s.`public` = 1', [$user['id']]));
    if ($public > 0) {
        say('Playlists publiques toujours visibles : ' . $public . '. Pour en masquer une : playlist:private <id>.');
    }
}

function cmd_user_enable($args, $options)
{
    $user = find_user($args[0]);
    set_user_disabled($user['id'], false);
    say($user['email'] . ($user['disabled_at'] === null ? ' est déjà actif.' : ' est réactivé.'));
}

function cmd_user_promote($args, $options)
{
    $user = find_user($args[0]);
    set_user_role($user['id'], 'admin');
    say($user['email'] . ' administre maintenant le site.');
}

function cmd_user_demote($args, $options)
{
    $user = find_user($args[0]);
    set_user_role($user['id'], 'user');
    say($user['email'] . ' n’a plus les droits d’administration.');
    if (db_query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() === false) {
        say('Le site n’a plus aucun administrateur : bin/admin user:promote <compte>.');
    }
}

function cmd_user_delete($args, $options)
{
    $user = find_user($args[0]);
    confirm(sprintf('Supprimer définitivement %s (%s), %d playlist(s) et %d piste(s) ?', $user['display_name'], $user['email'], $user['playlists'], $user['tracks']), $options);
    delete_user($user);
    say($user['email'] . ' est supprimé.');
}

// --- Playlists ---

function cmd_playlists($args, $options)
{
    $where = ['1 = 1'];
    $params = [];
    if (isset($options['search'])) {
        $where[] = "s.nom LIKE ? ESCAPE '!'";
        $params[] = like_pattern($options['search']);
    }
    if (isset($options['user'])) {
        $where[] = 's.fk_user = ?';
        $params[] = find_user($options['user'])['id'];
    }
    if (isset($options['public'])) {
        $where[] = 's.`public` = 1';
    }
    $playlists = fetch_playlists(implode(' AND ', $where), $params);
    isset($options['json']) ? print_json($playlists) : print_playlists($playlists);
}

function cmd_playlist($args, $options)
{
    $playlist = get_playlist($args[0]);
    $tracks = playlist_tracks($playlist['id']);
    if (isset($options['json'])) {
        print_json(['playlist' => $playlist, 'tracks' => $tracks]);
        return;
    }
    print_playlists([$playlist]);
    say('Lien : index.php?session=' . $playlist['hash']);
    echo "\n";
    print_table(array_map(function ($track) {
        $track['duree'] = $track['duree'] === null ? '?' : format_duration($track['duree']);
        return $track;
    }, $tracks), ['position' => 'N°', 'title' => 'Titre', 'duree' => 'Durée', 'yt_code' => 'YouTube']);
}

function set_visibility($reference, $public)
{
    $playlist = get_playlist($reference);
    db_query('UPDATE sessions SET `public` = ? WHERE id = ?', [$public, $playlist['id']]);
    say('« ' . $playlist['name'] . ' » est ' . ($public ? 'publique.' : 'privée.'));
}

function cmd_playlist_public($args, $options)
{
    set_visibility($args[0], 1);
}

function cmd_playlist_private($args, $options)
{
    set_visibility($args[0], 0);
}

function cmd_playlist_transfer($args, $options)
{
    $playlist = get_playlist($args[0]);
    $user = find_user($args[1]);
    confirm(sprintf('Transférer « %s » de %s à %s ?', $playlist['name'], $playlist['user_email'] === null ? '(aucun)' : $playlist['user_email'], $user['email']), $options);
    db_query('UPDATE sessions SET fk_user = ? WHERE id = ?', [$user['id'], $playlist['id']]);
    say('« ' . $playlist['name'] . ' » appartient à ' . $user['email'] . '.');
}

function cmd_playlist_delete($args, $options)
{
    $playlist = get_playlist($args[0]);
    confirm(sprintf('Supprimer définitivement « %s » et ses %d piste(s) ?', $playlist['name'], $playlist['tracks']), $options);
    in_transaction(function () use ($playlist) {
        db_query('DELETE FROM playlist WHERE fk_session = ?', [$playlist['id']]);
        db_query('DELETE FROM sessions WHERE id = ?', [$playlist['id']]);
    });
    say('« ' . $playlist['name'] . ' » est supprimée.');
}

// --- Base ---

function cmd_registration_open($args, $options)
{
    set_registration_open(true);
    say('Inscriptions ouvertes.');
}

function cmd_registration_close($args, $options)
{
    set_registration_open(false);
    say('Inscriptions fermées.');
}

function cmd_migrate($args, $options)
{
    $done = migrate_database(db());
    foreach ($done as $name) {
        say('Appliquée : ' . $name);
    }
    say($done ? 'Base à jour.' : 'Base déjà à jour.');
}

/** Code de sortie 1 s’il reste des migrations, pour un script de déploiement. */
function cmd_migrate_status($args, $options)
{
    $applied = applied_migrations(db());
    $rows = [];
    foreach (array_keys(migration_files(migration_driver(db()))) as $name) {
        $rows[] = ['name' => $name, 'applied_at' => isset($applied[$name]) ? $applied[$name] : null];
    }
    if (isset($options['json'])) {
        print_json($rows);
    } else {
        print_table(array_map(function ($row) {
            $row['applied_at'] = $row['applied_at'] === null ? 'en attente' : $row['applied_at'];
            return $row;
        }, $rows), ['name' => 'Migration', 'applied_at' => 'Appliquée le (UTC)']);
    }
    return in_array(null, array_column($rows, 'applied_at'), true) ? 1 : 0;
}

function cmd_seed($args, $options)
{
    $message = seed_admin();
    if ($message === null) {
        $message = config_value('ADMIN_EMAIL') === ''
            ? 'Rien à faire : ADMIN_EMAIL n’est pas défini.'
            : 'Rien à faire : le site a déjà un administrateur.';
    }
    say($message);
}

function cmd_stats($args, $options)
{
    $number = function ($sql, $params = []) {
        return (int) db_query($sql, $params)->fetchColumn();
    };
    $since = function ($days) {
        return gmdate('Y-m-d H:i:s', time() - $days * 86400);
    };
    if (is_sqlite()) {
        $database = db_query('PRAGMA database_list')->fetch()['file'];
        $size = $number('PRAGMA page_count') * $number('PRAGMA page_size');
    } else {
        $database = db_query('SELECT DATABASE()')->fetchColumn();
        $size = $number('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()');
    }
    $stats = [
        'database' => $database,
        'driver' => is_sqlite() ? 'sqlite' : 'mysql',
        'size_bytes' => $size,
        'rows' => [],
        'users_admin' => $number("SELECT COUNT(*) FROM users WHERE role = 'admin'"),
        'registration_open' => is_registration_open(),
        'users_disabled' => $number('SELECT COUNT(*) FROM disabled_users'),
        'users_without_playlist' => $number('SELECT COUNT(*) FROM users WHERE id NOT IN (SELECT fk_user FROM sessions WHERE fk_user IS NOT NULL)'),
        'users_last_7_days' => $number('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$since(7)]),
        'users_last_30_days' => $number('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$since(30)]),
        'playlists_public' => $number('SELECT COUNT(*) FROM sessions WHERE `public` = 1'),
        'playlists_empty' => $number('SELECT COUNT(*) FROM sessions WHERE id NOT IN (SELECT fk_session FROM playlist)'),
        'playlists_last_30_days' => $number('SELECT COUNT(*) FROM sessions WHERE created_at >= ?', [$since(30)]),
        'videos_distinct' => $number('SELECT COUNT(DISTINCT yt_code) FROM playlist'),
        'total_seconds' => $number('SELECT COALESCE(SUM(duree), 0) FROM playlist'),
    ];
    foreach (['users', 'sessions', 'playlist', 'login_attempts', 'disabled_users'] as $table) {
        $stats['rows'][$table] = $number('SELECT COUNT(*) FROM ' . $table);
    }
    $stats['audio'] = audio_totals() + ['quota_per_user' => audio_quota()];
    $stats['top_audio'] = array_map(function ($user) {
        return ['email' => $user['email'], 'files' => $user['audio_files'], 'size' => $user['audio_size']];
    }, fetch_users('EXISTS (SELECT 1 FROM audio_files a WHERE a.fk_user = u.id AND a.status = ?)', ['ready'], 'ORDER BY audio_size DESC, u.id LIMIT 5'));
    $stats['top_users'] = db_query('SELECT u.email, COUNT(*) AS tracks FROM playlist p JOIN sessions s ON s.id = p.fk_session JOIN users u ON u.id = s.fk_user GROUP BY u.id, u.email ORDER BY tracks DESC, u.email LIMIT 5')->fetchAll();
    $stats['top_videos'] = db_query('SELECT MIN(title) AS title, yt_code, COUNT(DISTINCT fk_session) AS playlists FROM playlist WHERE yt_code IS NOT NULL GROUP BY yt_code HAVING COUNT(DISTINCT fk_session) > 1 ORDER BY playlists DESC, title LIMIT 5')->fetchAll();

    if (isset($options['json'])) {
        print_json($stats);
        return;
    }
    say('Base : ' . $stats['database'] . ' (' . $stats['driver'] . ', ' . number_format($size / 1024, 0, ',', ' ') . ' Kio)');
    echo "\n";
    $labels = ['users' => 'comptes', 'sessions' => 'playlists', 'playlist' => 'pistes', 'login_attempts' => 'échecs de connexion', 'disabled_users' => 'comptes désactivés'];
    $tables = [];
    foreach ($stats['rows'] as $table => $count) {
        $tables[] = ['table' => $table, 'label' => $labels[$table], 'count' => $count];
    }
    print_table($tables, ['table' => 'Table', 'label' => 'Contenu', 'count' => 'Lignes']);
    echo "\n";
    say(sprintf('Comptes   : %d en 7 jours, %d en 30 jours, %d sans playlist', $stats['users_last_7_days'], $stats['users_last_30_days'], $stats['users_without_playlist']));
    say(sprintf('            %d administrateur(s), inscriptions %s', $stats['users_admin'], $stats['registration_open'] ? 'ouvertes' : 'fermées'));
    say(sprintf('Playlists : %d publiques, %d vides, %d créées en 30 jours', $stats['playlists_public'], $stats['playlists_empty'], $stats['playlists_last_30_days']));
    say(sprintf('Pistes    : %d vidéos différentes, %s au total', $stats['videos_distinct'], human_duration($stats['total_seconds'])));
    say(sprintf('Audio     : %s, %d fichier(s), %d compte(s)%s', format_size($stats['audio']['size']), $stats['audio']['files'], $stats['audio']['users'], $stats['audio']['free'] === null ? '' : ', ' . format_size($stats['audio']['free']) . ' libres sur le disque'));
    if ($stats['top_audio']) {
        echo "\n";
        print_table(array_map(function ($user) {
            $user['usage'] = format_audio_usage($user['size']);
            return $user;
        }, $stats['top_audio']), ['email' => 'Comptes avec le plus d’audio', 'files' => 'Fichiers', 'usage' => 'Place']);
    }
    if ($stats['top_users']) {
        echo "\n";
        print_table($stats['top_users'], ['email' => 'Comptes avec le plus de pistes', 'tracks' => 'Pistes']);
    }
    if ($stats['top_videos']) {
        echo "\n";
        print_table($stats['top_videos'], ['title' => 'Vidéos présentes dans plusieurs playlists', 'playlists' => 'Playlists', 'yt_code' => 'YouTube']);
    }
}

function cmd_logins($args, $options)
{
    $emails = [];
    foreach (db_query('SELECT email FROM users')->fetchAll(PDO::FETCH_COLUMN) as $email) {
        $emails[hash('sha256', strtolower($email))] = $email;
    }
    $rows = db_query(
        'SELECT ip, email_hash, COUNT(*) AS failures, MAX(attempted_at) AS last_at FROM login_attempts WHERE attempted_at > ? GROUP BY ip, email_hash ORDER BY last_at DESC',
        [time() - LOGIN_WINDOW]
    )->fetchAll();
    $per_ip = [];
    foreach ($rows as $row) {
        $per_ip[$row['ip']] = (isset($per_ip[$row['ip']]) ? $per_ip[$row['ip']] : 0) + (int) $row['failures'];
    }
    $logins = [];
    foreach ($rows as $row) {
        $logins[] = [
            'ip' => $row['ip'],
            'email' => isset($emails[$row['email_hash']]) ? $emails[$row['email_hash']] : null,
            'failures' => (int) $row['failures'],
            'last_at' => gmdate('Y-m-d H:i:s', (int) $row['last_at']),
            'blocked' => (int) $row['failures'] >= LOGIN_MAX_PER_ACCOUNT || $per_ip[$row['ip']] >= LOGIN_MAX_PER_IP,
        ];
    }
    if (isset($options['json'])) {
        print_json($logins);
        return;
    }
    print_table(array_map(function ($login) {
        $login['email'] = $login['email'] === null ? '(compte inconnu)' : $login['email'];
        $login['blocked'] = yes_no($login['blocked']);
        return $login;
    }, $logins), ['ip' => 'IP', 'email' => 'Compte visé', 'failures' => 'Échecs', 'blocked' => 'Bloqué', 'last_at' => 'Dernier (UTC)']);
}

function cmd_logins_clear($args, $options)
{
    if (!$args) {
        confirm('Lever tous les blocages de connexion ?', $options);
        $deleted = db_query('DELETE FROM login_attempts')->rowCount();
    } elseif (strpos($args[0], '@') !== false) {
        $deleted = db_query('DELETE FROM login_attempts WHERE email_hash = ?', [hash('sha256', strtolower(trim($args[0])))])->rowCount();
    } else {
        $ip = client_ip_key($args[0]);
        if ($ip === '') {
            throw new AdminError('Ni une adresse e-mail ni une IP : ' . $args[0]);
        }
        $deleted = db_query('DELETE FROM login_attempts WHERE ip = ?', [$ip])->rowCount();
    }
    say('Échecs de connexion effacés : ' . $deleted);
}

function set_offline_audio($reference, $allowed)
{
    $user = find_user($reference);
    db_query('UPDATE users SET offline_audio = ? WHERE id = ?', [$allowed, $user['id']]);
    say($user['email'] . ($allowed ? ' peut envoyer ses fichiers audio.' : ' ne peut plus envoyer de fichiers audio.'));
    if ($allowed && !is_audio_enabled()) {
        say('Il reste à ouvrir la fonction sur le site : OFFLINE_AUDIO dans config.php.');
    }
}

function cmd_audio_allow($args, $options)
{
    set_offline_audio($args[0], 1);
}

function cmd_audio_deny($args, $options)
{
    set_offline_audio($args[0], 0);
}

function cmd_check($args, $options)
{
    $checks = [
        'Pistes sans playlist' => 'SELECT id FROM playlist WHERE fk_session NOT IN (SELECT id FROM sessions)',
        'Playlists sans propriétaire' => 'SELECT id FROM sessions WHERE fk_user IS NULL OR fk_user NOT IN (SELECT id FROM users)',
        'Pistes sans vidéo YouTube' => "SELECT id FROM playlist WHERE yt_code IS NULL OR yt_code = ''",
        'Pistes à la même position qu’une autre' => 'SELECT p.id FROM playlist p WHERE EXISTS (SELECT 1 FROM playlist o WHERE o.fk_session = p.fk_session AND o.`position` = p.`position` AND o.id < p.id)',
    ];
    $results = [];
    $failed = false;
    foreach ($checks as $label => $sql) {
        $ids = array_map('intval', db_query($sql)->fetchAll(PDO::FETCH_COLUMN));
        $results[] = ['check' => $label, 'count' => count($ids), 'ids' => $ids];
        $failed = $failed || $ids;
    }
    if (is_sqlite()) {
        $errors = array_values(array_diff(db_query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN), ['ok']));
        $results[] = ['check' => 'Erreurs dans le fichier SQLite', 'count' => count($errors), 'ids' => $errors];
        $failed = $failed || $errors;
    }
    if (isset($options['json'])) {
        print_json($results);
    } else {
        print_table(array_map(function ($result) {
            $result['ids'] = implode(', ', array_slice($result['ids'], 0, 8)) . ($result['count'] > 8 ? '…' : '');
            return $result;
        }, $results), ['check' => 'Contrôle', 'count' => 'Problèmes', 'ids' => 'Lignes (id)']);
    }
    return $failed ? 1 : 0;
}

function cmd_backup($args, $options)
{
    if (!is_sqlite()) {
        throw new AdminError('Commande réservée à SQLite. Pour MariaDB, utilise mariadb-dump --single-transaction.');
    }
    $path = $args ? $args[0] : dirname(__DIR__) . '/database/backup-' . date('Ymd-His') . '.sqlite';
    if (file_exists($path)) {
        throw new AdminError('Ce fichier existe déjà : ' . $path);
    }
    // La copie contient les adresses et les mots de passe hachés : lisible par son seul auteur.
    umask(077);
    db_query('VACUUM INTO ?', [$path]);
    say('Base copiée dans ' . $path);
}

// --- Lancement ---

function print_help()
{
    echo "Usage : bin/admin <commande> [arguments] [options]\n\nCommandes :\n";
    foreach (COMMANDS as $name => $command) {
        $usage = trim($name . ' ' . $command[0]);
        echo '  ', $usage, str_repeat(' ', max(2, 40 - text_width($usage))), $command[1], "\n";
    }
    echo "\nOptions, selon la commande (bin/admin <commande> --help) :\n";
    foreach (OPTIONS as $help) {
        echo '  ', $help, "\n";
    }
    echo "\n<compte> : id ou adresse e-mail. <playlist> : id ou code du lien de partage.\n";
}

function print_command_help($name)
{
    list($arguments, $description, $accepted) = COMMANDS[$name];
    echo 'Usage : bin/admin ', trim($name . ' ' . $arguments), $accepted ? ' [options]' : '', "\n", $description, ".\n";
    foreach ($accepted as $option) {
        echo '  ', OPTIONS[$option], "\n";
    }
}

/** Renvoie [arguments, options] ; refuse ce que la commande n’attend pas. */
function parse_arguments($name, $words)
{
    $args = [];
    $options = [];
    foreach ($words as $word) {
        if (strpos($word, '--') !== 0) {
            $args[] = $word;
            continue;
        }
        $parts = explode('=', substr($word, 2), 2);
        $has_value = isset($parts[1]) && $parts[1] !== '';
        if (!in_array($parts[0], COMMANDS[$name][2], true)) {
            throw new AdminError('Option inconnue pour ' . $name . ' : ' . $word, 2);
        }
        if (in_array($parts[0], ['search', 'user'], true) !== $has_value || (isset($parts[1]) && !$has_value)) {
            throw new AdminError('Option mal écrite. Attendu : ' . preg_replace('/\s{2,}.*/', '', OPTIONS[$parts[0]]), 2);
        }
        $options[$parts[0]] = $has_value ? $parts[1] : true;
    }
    $expected = substr_count(COMMANDS[$name][0], '<');
    $required = strpos(COMMANDS[$name][0], '[') === 0 ? 0 : $expected;
    if (count($args) < $required || count($args) > $expected) {
        throw new AdminError('Usage : bin/admin ' . trim($name . ' ' . COMMANDS[$name][0]), 2);
    }
    return [$args, $options];
}

function main($words)
{
    $name = (string) array_shift($words);
    if (in_array($name, ['', 'help', '--help', '-h'], true)) {
        print_help();
        return 0;
    }
    if (!isset(COMMANDS[$name])) {
        throw new AdminError('Commande inconnue : ' . $name . '. Liste : bin/admin help', 2);
    }
    if (array_intersect(['--help', '-h'], $words)) {
        print_command_help($name);
        return 0;
    }
    list($args, $options) = parse_arguments($name, $words);

    $GLOBALS['con'] = connect_database();
    if (!is_sqlite()) {
        // SQLite date en UTC ; MariaDB suit sinon le fuseau du serveur.
        db()->exec("SET time_zone = '+00:00'");
    }
    if (strpos($name, 'migrate') !== 0) {
        prepare_database(db());
    }
    return (int) call_user_func('cmd_' . str_replace(':', '_', $name), $args, $options);
}

require_once __DIR__ . '/../connect_inc.php';
require_once __DIR__ . '/../app.php';
require_once __DIR__ . '/../audio_files.php';
session_destroy();

try {
    exit(main(array_slice($argv, 1)));
} catch (AdminError | AccountError $exception) {
    fwrite(STDERR, clean($exception->getMessage()) . "\n");
    exit($exception->getCode() ?: 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Erreur : ' . clean($exception->getMessage()) . "\n");
    exit(1);
}
