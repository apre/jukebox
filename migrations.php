<?php

/**
 * Migrations de la base : database/migrations/NNNN_nom.<sqlite|mysql>.sql, appliquées
 * une seule fois, dans l’ordre des numéros, et notées dans schema_migrations.
 * Une migration publiée ne se modifie plus : on en ajoute une autre.
 */

/** La base est en retard sur le code et ne se met pas à jour toute seule. */
final class PendingMigrations extends RuntimeException
{
}

function migration_driver(PDO $pdo)
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'sqlite' : 'mysql';
}

/** @return array nom => chemin du fichier, dans l’ordre d’application */
function migration_files($driver, $directory = null)
{
    $files = [];
    $suffix = '.' . $driver . '.sql';
    foreach (glob(($directory ?: __DIR__ . '/database/migrations') . '/[0-9]*' . $suffix) ?: [] as $path) {
        $files[basename($path, $suffix)] = $path;
    }
    ksort($files, SORT_STRING);
    if (!$files) {
        throw new RuntimeException('Aucune migration trouvée : le dossier database/migrations est-il déployé ?');
    }
    return $files;
}

function table_exists(PDO $pdo, $table)
{
    $sql = migration_driver($pdo) === 'sqlite'
        ? "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?"
        : 'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$table]);
    return $stmt->fetchColumn() !== false;
}

/** @return array nom => date d’application (UTC) */
function applied_migrations(PDO $pdo)
{
    if (!table_exists($pdo, 'schema_migrations')) {
        return [];
    }
    return $pdo->query('SELECT name, applied_at FROM schema_migrations ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** @return array nom => chemin des migrations qui restent à appliquer */
function pending_migrations(PDO $pdo, $directory = null)
{
    return array_diff_key(migration_files(migration_driver($pdo), $directory), applied_migrations($pdo));
}

/** Découpe un script sur les « ; » de fin de ligne ; les commentaires « -- » occupent leur propre ligne. */
function sql_statements($sql)
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)), 'strlen'));
}

/**
 * Applique les migrations en attente et renvoie leurs noms. Deux processus
 * simultanés ne se gênent pas : le second attend, puis ne trouve plus rien à faire.
 */
function migrate_database(PDO $pdo, $directory = null)
{
    if (!pending_migrations($pdo, $directory)) {
        return [];
    }
    return migration_driver($pdo) === 'sqlite'
        ? migrate_sqlite($pdo, $directory)
        : migrate_mysql($pdo, $directory);
}

function mysql_column_exists(PDO $pdo, $table, $column)
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return $stmt->fetchColumn() !== false;
}

function apply_migration(PDO $pdo, $name, $path)
{
    $driver = migration_driver($pdo);
    foreach (sql_statements(file_get_contents($path)) as $statement) {
        if ($driver === 'mysql' && preg_match('/^ALTER\s+TABLE\s+`?([a-z0-9_]+)`?\s+ADD\s+COLUMN\s+IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?\s+(.+)$/is', $statement, $matches)) {
            if (mysql_column_exists($pdo, $matches[1], $matches[2])) {
                continue;
            }
            $statement = 'ALTER TABLE `' . $matches[1] . '` ADD COLUMN `' . $matches[2] . '` ' . $matches[3];
        }
        $pdo->exec($statement);
    }
    $pdo->prepare('INSERT INTO schema_migrations (name, applied_at) VALUES (?, ?)')->execute([$name, gmdate('Y-m-d H:i:s')]);
}

/** SQLite annule aussi les changements de schéma : tout passe, ou rien. */
function migrate_sqlite(PDO $pdo, $directory)
{
    $done = [];
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name TEXT PRIMARY KEY NOT NULL, applied_at TEXT NOT NULL)');
        // Relu sous verrou : un autre processus a pu passer entre-temps.
        foreach (pending_migrations($pdo, $directory) as $name => $path) {
            apply_migration($pdo, $name, $path);
            $done[] = $name;
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $exception) {
        $pdo->exec('ROLLBACK');
        throw $exception;
    }
    return $done;
}

/** MariaDB valide chaque changement de schéma aussitôt : les migrations doivent être rejouables. */
function migrate_mysql(PDO $pdo, $directory)
{
    $done = [];
    // Propre à chaque base : le verrou est commun à tout le serveur MariaDB.
    $lock = $pdo->query("SELECT CONCAT('jukebox_migrate_', LEFT(SHA2(DATABASE(), 256), 32))")->fetchColumn();
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 30)');
    $stmt->execute([$lock]);
    if ((int) $stmt->fetchColumn() !== 1) {
        throw new PendingMigrations('Une autre migration est en cours.');
    }
    try {
        // Base de la toute première version : ses playlists n’ont pas de propriétaire.
        if (table_exists($pdo, 'sessions') && !$pdo->query("SHOW COLUMNS FROM sessions LIKE 'fk_user'")->fetch()) {
            throw new PendingMigrations('Base trop ancienne : importe d’abord database/migrate.sql (voir docs/migrations.md).');
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name varchar(100) NOT NULL PRIMARY KEY, applied_at varchar(19) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        foreach (pending_migrations($pdo, $directory) as $name => $path) {
            apply_migration($pdo, $name, $path);
            $done[] = $name;
        }
    } finally {
        $pdo->prepare('DO RELEASE_LOCK(?)')->execute([$lock]);
    }
    return $done;
}

/**
 * Met la base au niveau du code. SQLite : automatique. MariaDB : `bin/admin migrate`
 * ou migrate.php, ou automatique avec DB_AUTO_MIGRATE=1 (hébergement sans accès en ligne de commande).
 */
function prepare_database(PDO $pdo)
{
    $auto = config_value('DB_AUTO_MIGRATE', migration_driver($pdo) === 'sqlite' ? '1' : '0') === '1';
    if ($auto) {
        migrate_database($pdo);
        return;
    }
    $pending = pending_migrations($pdo);
    if ($pending) {
        throw new PendingMigrations('Migrations en attente : ' . implode(', ', array_keys($pending)) . '. Lance bin/admin migrate ou ouvre migrate.php.');
    }
}
