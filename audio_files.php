<?php

/**
 * Audio hors connexion, côté site : file d’attente et fichiers chiffrés. Chargé par
 * worker.php et bin/admin. Le site ne voit jamais l’audio en clair, ni aucune clé.
 */

const AUDIO_MAX_SIZE = 51 * 1024 * 1024; // octets ; l’audio en clair est limité à 50 Mo
const AUDIO_MAGIC = 'JBX1';
const AUDIO_MIN_SIZE = 33; // en-tête (4), vecteur (12), un octet d’audio, authentification (16)
const AUDIO_LEASE = 900; // secondes sans nouvelle avant de reprendre un titre
const AUDIO_MAX_ATTEMPTS = 3;

/** Erreurs que le conteneur peut signaler : code en base => message pour l’utilisateur. */
const AUDIO_ERRORS = [
    'unavailable' => 'Vidéo supprimée ou indisponible.',
    'private' => 'Vidéo privée ou réservée aux membres.',
    'age' => 'Vidéo limitée par âge.',
    'region' => 'Vidéo bloquée dans ce pays.',
    'live' => 'Les directs ne peuvent pas être gardés.',
    'format' => 'Aucun audio compatible.',
    'too_large' => 'Vidéo trop longue.',
    'upload' => 'Le site a refusé le fichier.',
    'network' => 'Problème de réseau.',
    'timeout' => 'Préparation trop longue.',
    'blocked' => 'YouTube bloque les téléchargements pour le moment.',
    'interrupted' => 'Préparation interrompue.',
    'unknown' => 'Erreur inattendue.',
];

/** UUIDv7 : commence par l’heure, donc rangé par ordre de création. */
function uuid7()
{
    $bytes = substr(pack('J', (int) (microtime(true) * 1000)), 2) . random_bytes(10);
    $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x70);
    $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

// --- Dossier des fichiers : seules ces fonctions y touchent ---

function audio_directory()
{
    // Par défaut dans database/, interdit d’accès HTTP (.htaccess, bin/router.php).
    return config_value('AUDIO_PATH', __DIR__ . '/database/audio');
}

function audio_path($id)
{
    return audio_directory() . '/' . $id . '.jbx';
}

/** Fichier provisoire, propre à cet envoi : deux envois du même titre ne se mélangent pas. */
function audio_temporary_path($id)
{
    $directory = audio_directory();
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Dossier audio impossible à créer : ' . $directory);
    }
    return $directory . '/' . $id . '.' . bin2hex(random_bytes(4)) . '.part';
}

/** @return array chemin => id du titre, fichiers provisoires compris */
function audio_stored_files()
{
    $files = [];
    foreach (array_merge(glob(audio_directory() . '/*.jbx') ?: [], glob(audio_directory() . '/*.part') ?: []) as $path) {
        $files[$path] = explode('.', basename($path), 2)[0];
    }
    return $files;
}

function delete_audio_paths($paths)
{
    foreach ($paths as $path) {
        @unlink($path); // déjà supprimé par un appel simultané : rien à faire
    }
}

// --- File d’attente ---

/** Réservations expirées, titres retirés des playlists et fichiers abandonnés. */
function clean_audio_files()
{
    $expired = time() - AUDIO_LEASE;
    db_query(
        "UPDATE audio_files SET status = CASE WHEN attempts >= ? THEN 'failed' ELSE 'pending' END, error = 'interrupted', updated_at = ?
        WHERE status = 'working' AND updated_at <= ?",
        [AUDIO_MAX_ATTEMPTS, time(), $expired]
    );
    db_query(
        'DELETE FROM audio_files WHERE NOT EXISTS (
            SELECT 1 FROM playlist p JOIN sessions s ON s.id = p.fk_session
            WHERE s.fk_user = audio_files.fk_user AND p.yt_code = audio_files.yt_code)'
    );

    // Les fichiers sont listés avant les lignes : une ligne précède toujours son fichier,
    // un dépôt en cours n’est donc jamais pris pour un abandon.
    $files = audio_stored_files();
    $ids = array_flip(db_query('SELECT id FROM audio_files')->fetchAll(PDO::FETCH_COLUMN));
    delete_audio_paths(array_keys(array_filter($files, function ($id, $path) use ($ids, $expired) {
        return !isset($ids[$id]) || (substr($path, -5) === '.part' && (int) @filemtime($path) <= $expired);
    }, ARRAY_FILTER_USE_BOTH)));
}

/** Réserve le titre en attente le plus ancien ; null s’il n’y en a pas. */
function claim_audio_file()
{
    while (true) {
        $file = db_query("SELECT id, fk_user, yt_code FROM audio_files WHERE status = 'pending' ORDER BY updated_at, id LIMIT 1")->fetch();
        if (!$file) {
            return null;
        }
        // Un autre conteneur a pu le réserver entre-temps : on passe alors au suivant.
        $claimed = db_query(
            "UPDATE audio_files SET status = 'working', attempts = attempts + 1, updated_at = ? WHERE id = ? AND status = 'pending'",
            [time(), $file['id']]
        )->rowCount();
        if ($claimed === 1) {
            return ['id' => $file['id'], 'user_id' => (int) $file['fk_user'], 'yt_code' => $file['yt_code']];
        }
    }
}

function is_audio_file_working($id)
{
    return db_query("SELECT 1 FROM audio_files WHERE id = ? AND status = 'working'", [$id])->fetchColumn() !== false;
}

/** Met en place un fichier reçu en entier ; false si le titre n’est plus réservé. */
function publish_audio_file($id, $temporary, $size)
{
    db()->beginTransaction();
    try {
        $updated = db_query(
            "UPDATE audio_files SET status = 'ready', error = NULL, size = ?, updated_at = ? WHERE id = ? AND status = 'working'",
            [$size, time(), $id]
        )->rowCount();
        // Renommé dans la transaction : un titre « ready » a toujours son fichier.
        if ($updated === 1 && !rename($temporary, audio_path($id))) {
            throw new RuntimeException('Fichier audio impossible à mettre en place.');
        }
        db()->commit();
    } catch (Throwable $exception) {
        db()->rollBack();
        throw $exception;
    }
    return $updated === 1;
}

/** Note un échec : nouvel essai si $retry et s’il en reste. false si le titre n’est plus réservé. */
function fail_audio_file($id, $error, $retry)
{
    return db_query(
        "UPDATE audio_files SET status = CASE WHEN attempts < ? THEN 'pending' ELSE 'failed' END, error = ?, updated_at = ?
        WHERE id = ? AND status = 'working'",
        [$retry ? AUDIO_MAX_ATTEMPTS : 0, isset(AUDIO_ERRORS[$error]) ? $error : 'unknown', time(), $id]
    )->rowCount() === 1;
}

// --- Secret du conteneur ---

/**
 * Vérifie l’empreinte du secret du conteneur. La première reçue est gardée : des fichiers
 * chiffrés avec deux secrets différents ne doivent pas se mélanger.
 */
function accept_audio_key($key_id)
{
    $read = function () {
        return db_query("SELECT value FROM app_settings WHERE name = 'audio_key_id'")->fetchColumn();
    };
    $known = $read();
    if ($known === false) {
        try {
            db_query("INSERT INTO app_settings (name, value) VALUES ('audio_key_id', ?)", [$key_id]);
            return true;
        } catch (PDOException $exception) {
            // 23000 : un appel simultané vient d’enregistrer la sienne.
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $known = $read();
        }
    }
    return hash_equals((string) $known, $key_id);
}

/**
 * Secret du conteneur perdu ou remplacé : oublie l’ancien, remet les titres en attente et
 * fait redemander leur clé aux appareils. Renvoie le nombre de titres à préparer de nouveau.
 */
function reset_audio()
{
    $files = audio_stored_files();
    db()->beginTransaction();
    try {
        db_query("DELETE FROM app_settings WHERE name = 'audio_key_id'");
        db_query('UPDATE audio_devices SET wrapped_key = NULL');
        $ids = db_query('SELECT id FROM audio_files')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            // Nouvel id : un dépôt en cours avec l’ancien secret sera refusé.
            db_query(
                "UPDATE audio_files SET id = ?, status = 'pending', attempts = 0, error = NULL, size = NULL, updated_at = ? WHERE id = ?",
                [uuid7(), time(), $id]
            );
        }
        db()->commit();
    } catch (Throwable $exception) {
        db()->rollBack();
        throw $exception;
    }
    delete_audio_paths(array_keys($files));
    return count($ids);
}
