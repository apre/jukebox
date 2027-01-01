<?php

/**
 * Comptes, rôles, réglages du site et préférences. Chargé par app.php ; partagé par
 * les pages publiques, la console web (admin.php) et bin/admin.
 */

/** Saisie refusée : le message peut être montré tel quel à l’utilisateur. */
final class AccountError extends RuntimeException
{
}

const PASSWORD_MIN_LENGTH = 12;
const ROLES = ['user', 'admin'];

// --- Comptes ---

function check_password($password)
{
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        throw new AccountError('Le mot de passe doit contenir au moins ' . PASSWORD_MIN_LENGTH . ' caractères.');
    }
}

function generate_password()
{
    return rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
}

/** Crée un compte et renvoie son id. */
function create_user($email, $name, $password, $role = 'user')
{
    $email = strtolower(trim($email));
    $name = trim($name);
    if ($name === '' || string_length($name) > 100) {
        throw new AccountError('Indique un nom de 1 à 100 caractères.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || string_length($email) > 190) {
        throw new AccountError('Indique une adresse e-mail valide.');
    }
    check_password($password);
    if (!in_array($role, ROLES, true)) {
        throw new AccountError('Rôle inconnu.');
    }
    try {
        db_query('INSERT INTO users (email, password_hash, display_name, role) VALUES (?, ?, ?, ?)', [$email, password_hash($password, PASSWORD_DEFAULT), $name, $role]);
    } catch (PDOException $exception) {
        // 23000 : contrainte violée, ici l’unicité de l’adresse.
        if ((string) $exception->getCode() === '23000') {
            throw new AccountError('Un compte existe déjà avec cette adresse e-mail.');
        }
        throw $exception;
    }
    return (int) db()->lastInsertId();
}

/** Redemande son mot de passe à un utilisateur connecté. Même limite qu’à la connexion : une session volée ne permet pas de le deviner. */
function confirm_password($user, $password)
{
    $ip = client_ip_key($_SERVER['REMOTE_ADDR']);
    if (!register_login_attempt($user['email'], $ip)) {
        throw new AccountError('Trop de tentatives. Réessaie dans ' . (LOGIN_WINDOW / 60) . ' minutes.');
    }
    $hash = db_query('SELECT password_hash FROM users WHERE id = ?', [$user['id']])->fetchColumn();
    if (!password_verify($password, $hash)) {
        throw new AccountError('Le mot de passe actuel est incorrect.');
    }
    clear_login_attempts($user['email'], $ip);
}

/**
 * Remplace le mot de passe, lève les blocages de connexion et oublie les appareils « Rester connecté » et bin/jb.
 * La clé audio chiffrée avec l’ancien mot de passe ne s’ouvrirait plus : elle est oubliée aussi.
 */
function set_user_password($user, $password)
{
    check_password($password);
    db_query('UPDATE users SET password_hash = ?, audio_password_key = NULL WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    db_query('DELETE FROM remember_tokens WHERE fk_user = ?', [$user['id']]);
    db_query('DELETE FROM api_tokens WHERE fk_user = ?', [$user['id']]);
    db_query('DELETE FROM login_attempts WHERE email_hash = ?', [hash('sha256', $user['email'])]);
}

/** Adresse d’expédition des e-mails, ou '' si l’envoi n’est pas configuré. */
function mail_sender()
{
    $from = trim(config_value('MAIL_FROM'));
    return filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : '';
}

/**
 * Envoie son nouveau mot de passe à l’utilisateur. false : le serveur d’envoi l’a refusé ;
 * true : il l’a accepté, ce qui ne garantit pas la réception.
 */
function send_password_email($user, $password, $login_url)
{
    $from = mail_sender();
    if ($from === '') {
        return false;
    }
    $body = "Bonjour,\n\nL’administration de Jukebox a réinitialisé ton mot de passe.\n\n"
        . 'Adresse e-mail : ' . $user['email'] . "\n"
        . 'Nouveau mot de passe : ' . $password . "\n\n"
        . 'Connexion : ' . $login_url . "\n\n"
        . "Change-le dès ta première connexion, dans « Réglages ».\n";
    return @mail(
        $user['email'],
        '=?UTF-8?B?' . base64_encode('Jukebox : ton nouveau mot de passe') . '?=',
        chunk_split(base64_encode($body)),
        [
            'From' => 'Jukebox <' . $from . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
        ]
    );
}

function set_user_role($user_id, $role)
{
    if (!in_array($role, ROLES, true)) {
        throw new AccountError('Rôle inconnu.');
    }
    db_query('UPDATE users SET role = ? WHERE id = ?', [$role, $user_id]);
}

function set_user_disabled($user_id, $disabled)
{
    if (!$disabled) {
        db_query('DELETE FROM disabled_users WHERE fk_user = ?', [$user_id]);
    } elseif (!is_user_disabled($user_id)) {
        db_query('INSERT INTO disabled_users (fk_user) VALUES (?)', [$user_id]);
        db_query('DELETE FROM remember_tokens WHERE fk_user = ?', [$user_id]);
        db_query('DELETE FROM api_tokens WHERE fk_user = ?', [$user_id]);
    }
}

/** Droit d’envoyer et d’écouter ses fichiers audio. Le retirer conserve les fichiers déjà envoyés. */
function set_user_offline_audio($user_id, $allowed)
{
    db_query('UPDATE users SET offline_audio = ? WHERE id = ?', [$allowed ? 1 : 0, $user_id]);
}

/** Supprime un compte, ses playlists et leurs pistes. */
function delete_user($user)
{
    db()->beginTransaction();
    try {
        // Suppression explicite : une ancienne base MariaDB peut ne pas avoir les clés étrangères.
        db_query('DELETE FROM playlist WHERE fk_session IN (SELECT id FROM sessions WHERE fk_user = ?)', [$user['id']]);
        db_query('DELETE FROM sessions WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM disabled_users WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM user_settings WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM api_tokens WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM audio_devices WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM audio_files WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM remember_tokens WHERE fk_user = ?', [$user['id']]);
        db_query('DELETE FROM login_attempts WHERE email_hash = ?', [hash('sha256', $user['email'])]);
        db_query('DELETE FROM users WHERE id = ?', [$user['id']]);
        db()->commit();
    } catch (Throwable $exception) {
        db()->rollBack();
        throw $exception;
    }
}

function like_pattern($text)
{
    return '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

/** Comptes avec leur nombre de playlists, de pistes et de fichiers audio, et la place de ces derniers (octets). $suffix : ORDER BY et LIMIT, jamais une saisie. */
function fetch_users($where = '1 = 1', $params = [], $suffix = 'ORDER BY u.id')
{
    $users = db_query(
        'SELECT u.id, u.email, u.display_name, u.role, u.offline_audio, u.created_at, d.disabled_at,
            (SELECT COUNT(*) FROM sessions s WHERE s.fk_user = u.id) AS playlists,
            (SELECT COUNT(*) FROM playlist p JOIN sessions s ON s.id = p.fk_session WHERE s.fk_user = u.id) AS tracks,
            (SELECT COUNT(*) FROM audio_files a WHERE a.fk_user = u.id AND a.status = \'ready\') AS audio_files,
            (SELECT COALESCE(SUM(a.size), 0) FROM audio_files a WHERE a.fk_user = u.id) AS audio_size
        FROM users u LEFT JOIN disabled_users d ON d.fk_user = u.id
        WHERE ' . $where . ' ' . $suffix,
        $params
    )->fetchAll();
    foreach ($users as &$user) {
        foreach (['id', 'playlists', 'tracks', 'audio_files', 'audio_size'] as $key) {
            $user[$key] = (int) $user[$key];
        }
        $user['offline_audio'] = (bool) $user['offline_audio'];
    }
    return $users;
}

function is_admin($user)
{
    return $user && isset($user['role']) && $user['role'] === 'admin';
}

/** Réserve une page à l’administration. Un simple compte n’apprend rien de plus qu’un refus. */
function require_admin()
{
    $user = require_user();
    if (!is_admin($user)) {
        http_response_code(403);
        exit('Cette page est réservée à l’administration.');
    }
    return $user;
}

/**
 * Crée l’administrateur décrit par ADMIN_EMAIL, ADMIN_PASSWORD et ADMIN_NAME tant que
 * le site n’a aucun administrateur. Renvoie le message à afficher, ou null s’il n’y a
 * rien à faire. Changer ces réglages ensuite ne modifie pas le compte.
 */
function seed_admin()
{
    $email = strtolower(trim(config_value('ADMIN_EMAIL')));
    if ($email === '' || db_query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() !== false) {
        return null;
    }
    $password = config_value('ADMIN_PASSWORD');
    $user = db_query('SELECT id, password_hash FROM users WHERE email = ?', [$email])->fetch();
    if (!$user) {
        try {
            create_user($email, config_value('ADMIN_NAME', 'Admin'), $password, 'admin');
        } catch (AccountError $exception) {
            throw new AccountError('Administrateur non créé, vérifie ADMIN_EMAIL, ADMIN_PASSWORD et ADMIN_NAME. ' . $exception->getMessage());
        }
        return 'Administrateur créé : ' . $email;
    }
    // Les adresses ne sont pas vérifiées : quelqu’un a pu s’inscrire avec celle-ci.
    // Seul un compte qui a le mot de passe configuré est promu.
    if (!password_verify($password, $user['password_hash'])) {
        throw new AccountError('Le compte ' . $email . ' existe déjà avec un autre mot de passe que ADMIN_PASSWORD. S’il est bien à toi : bin/admin user:promote ' . $email);
    }
    set_user_role($user['id'], 'admin');
    return 'Compte existant promu administrateur : ' . $email;
}

/** Avant une connexion ou une inscription : une erreur de réglage ne doit pas bloquer le site. */
function seed_admin_quietly()
{
    try {
        $message = seed_admin();
    } catch (AccountError $exception) {
        $message = $exception->getMessage();
    }
    if ($message !== null) {
        error_log($message);
    }
}

// --- Réglages du site ---

/** Écrit une ligne nom/valeur, qu’elle existe déjà ou non, sur SQLite comme sur MariaDB. */
function replace_row($table, $row)
{
    db_query(
        'REPLACE INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')',
        array_values($row)
    );
}

function is_registration_open()
{
    return db_query("SELECT value FROM app_settings WHERE name = 'registration'")->fetchColumn() !== 'closed';
}

function set_registration_open($open)
{
    replace_row('app_settings', ['name' => 'registration', 'value' => $open ? 'open' : 'closed']);
}

// --- Préférences de chaque compte ---

/** valeur => [nom affiché, couleur de la barre du navigateur, interface terminal ?] */
const THEMES = [
    'auto' => ['Automatique', '#111827', false],
    'light' => ['Clair', '#111827', false],
    'dark' => ['Sombre', '#0b1020', false],
    'synthwave' => ['Synthwave', '#1a0b2e', false],
    'terminal' => ['Terminal', '#050a05', true],
    'amber' => ['Terminal ambre', '#0d0700', true],
    'ice' => ['Terminal glace', '#020a12', true],
];

/** réglage => valeurs acceptées ; la première est la valeur par défaut. */
function user_setting_choices()
{
    return [
        'theme' => array_keys(THEMES),
        'play_mode' => ['sequential', 'random'],
        'autoplay' => ['on', 'off'],
        'shortcuts' => ['on', 'off'],
        'crt' => ['on', 'off'],
        'audio_source' => ['storage', 'youtube'],
    ];
}

/** Préférences complètes : valeurs par défaut pour un visiteur ou un réglage jamais choisi. */
function user_settings($user)
{
    $settings = array_map(function ($choices) {
        return $choices[0];
    }, user_setting_choices());
    if ($user) {
        foreach (db_query('SELECT name, value FROM user_settings WHERE fk_user = ?', [$user['id']])->fetchAll(PDO::FETCH_KEY_PAIR) as $name => $value) {
            // Un réglage ou un thème retiré du code ne doit pas casser l’affichage.
            if (is_valid_setting($name, $value)) {
                $settings[$name] = $value;
            }
        }
    }
    return $settings;
}

function is_valid_setting($name, $value)
{
    $choices = user_setting_choices();
    return isset($choices[$name]) && in_array($value, $choices[$name], true);
}

/** Enregistre les préférences fournies, toutes valides ou aucune. */
function save_user_settings($user_id, $settings)
{
    foreach ($settings as $name => $value) {
        if (!is_valid_setting($name, $value)) {
            throw new AccountError('Réglage invalide.');
        }
    }
    foreach ($settings as $name => $value) {
        replace_row('user_settings', ['fk_user' => $user_id, 'name' => $name, 'value' => $value]);
    }
}
