<?php

/**
 * Ouvre la base décrite par les variables DB_* : SQLite par défaut, ou MariaDB.
 * Les tests passent le préfixe TEST_ pour viser leur propre base.
 */
function connect_database($prefix = '')
{
    $env = function ($name, $default = '') use ($prefix) {
        $value = getenv($prefix . $name);
        return is_string($value) && $value !== '' ? $value : $default;
    };
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    // Une installation MariaDB antérieure à DB_DRIVER ne définit que DB_USER :
    // elle ne doit pas basculer en silence sur une base SQLite vide.
    $driver = $env('DB_DRIVER', $env('DB_USER') !== '' ? 'mysql' : 'sqlite');

    if ($driver === 'sqlite') {
        // Le dossier database/ est interdit d’accès HTTP (.htaccess, bin/router.php).
        $pdo = new PDO('sqlite:' . $env('DB_PATH', __DIR__ . '/database/jukebox.sqlite'), null, null, $options);
        // Attente, en secondes, quand une autre requête est en train d’écrire.
        $pdo->setAttribute(PDO::ATTR_TIMEOUT, 5);
        $pdo->exec('PRAGMA foreign_keys = ON');
        if (!$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'login_attempts'")->fetchColumn()) {
            $pdo->exec(file_get_contents(__DIR__ . '/database/schema.sqlite.sql'));
        }
        return $pdo;
    }

    if ($driver === 'mysql') {
        if ($env('DB_USER') === '') {
            throw new RuntimeException('La variable DB_USER doit être définie.');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $env('DB_HOST', 'localhost'), $env('DB_PORT', '3306'), $env('DB_NAME', 'jukebox'));
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        return new PDO($dsn, $env('DB_USER'), $env('DB_PASS'), $options);
    }

    throw new RuntimeException('DB_DRIVER doit valoir sqlite ou mysql.');
}
