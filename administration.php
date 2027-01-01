<?php

/**
 * Playlists de tous les comptes et blocages de connexion, pour l’administration
 * seulement. Partagé par la console web (admin.php, admin_playlists.php) et bin/admin.
 */

// --- Playlists ---

/** Playlists avec leur propriétaire, leur nombre de pistes et leur durée. $suffix : ORDER BY et LIMIT, jamais une saisie. */
function fetch_playlists($where = '1 = 1', $params = [], $suffix = 'ORDER BY s.id')
{
    $playlists = db_query(
        'SELECT s.id, s.nom AS name, s.hash, s.`public`, s.created_at, s.fk_user AS user_id, u.email AS user_email, u.display_name AS user_name,
            (SELECT COUNT(*) FROM playlist p WHERE p.fk_session = s.id) AS tracks,
            (SELECT COALESCE(SUM(p.duree), 0) FROM playlist p WHERE p.fk_session = s.id) AS seconds
        FROM sessions s LEFT JOIN users u ON u.id = s.fk_user
        WHERE ' . $where . ' ' . $suffix,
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

function set_playlist_public($playlist_id, $public)
{
    db_query('UPDATE sessions SET `public` = ? WHERE id = ?', [$public ? 1 : 0, $playlist_id]);
}

function transfer_playlist($playlist_id, $user_id)
{
    db_query('UPDATE sessions SET fk_user = ? WHERE id = ?', [$user_id, $playlist_id]);
}

/** Supprime une playlist et ses pistes. */
function delete_playlist($playlist_id)
{
    db()->beginTransaction();
    try {
        // Suppression explicite : une ancienne base MariaDB peut ne pas avoir les clés étrangères.
        db_query('DELETE FROM playlist WHERE fk_session = ?', [$playlist_id]);
        db_query('DELETE FROM sessions WHERE id = ?', [$playlist_id]);
        db()->commit();
    } catch (Throwable $exception) {
        db()->rollBack();
        throw $exception;
    }
}

// --- Blocages de connexion ---

/** Échecs récents par IP et par compte visé, du plus récent au plus ancien. email : null si aucun compte n’a cette adresse. */
function recent_logins()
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
    return array_map(function ($row) use ($emails, $per_ip) {
        return [
            'ip' => $row['ip'],
            'email' => isset($emails[$row['email_hash']]) ? $emails[$row['email_hash']] : null,
            'failures' => (int) $row['failures'],
            'last_at' => gmdate('Y-m-d H:i:s', (int) $row['last_at']),
            'blocked' => (int) $row['failures'] >= LOGIN_MAX_PER_ACCOUNT || $per_ip[$row['ip']] >= LOGIN_MAX_PER_IP,
        ];
    }, $rows);
}

/** Lève les blocages d’une adresse e-mail ou d’une IP, ou tous avec null. Renvoie le nombre d’échecs effacés. */
function clear_logins($target = null)
{
    if ($target === null) {
        return db_query('DELETE FROM login_attempts')->rowCount();
    }
    if (strpos($target, '@') !== false) {
        return db_query('DELETE FROM login_attempts WHERE email_hash = ?', [hash('sha256', strtolower(trim($target)))])->rowCount();
    }
    $ip = client_ip_key($target);
    if ($ip === '') {
        throw new AccountError('Ni une adresse e-mail ni une IP : ' . $target);
    }
    return db_query('DELETE FROM login_attempts WHERE ip = ?', [$ip])->rowCount();
}
