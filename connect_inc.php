<?php

require_once __DIR__ . '/migrations.php';

/**
 * Contenu de config.php (voir config.example.php), sans l’environnement.
 * JUKEBOX_CONFIG remplace config.php par un autre fichier : les tests ignorent ainsi
 * la configuration du développeur.
 */
function config_file_values()
{
    static $config = null;
    if ($config === null) {
        $file = getenv('JUKEBOX_CONFIG') ?: __DIR__ . '/config.php';
        $config = is_file($file) ? require $file : [];
        if (!is_array($config)) {
            throw new RuntimeException('config.php doit renvoyer un tableau : voir config.example.php.');
        }
    }
    return $config;
}

/** Réglage lu dans l’environnement ou, à défaut, dans config.php. */
function config_value($name, $default = '')
{
    $value = getenv($name);
    if (is_string($value) && $value !== '') {
        return $value;
    }
    $config = config_file_values();
    return isset($config[$name]) && (string) $config[$name] !== '' ? (string) $config[$name] : $default;
}

/**
 * Ouvre la base décrite par les réglages DB_* : SQLite par défaut, ou MariaDB.
 * Ne touche pas au schéma : voir prepare_database().
 * Les tests passent le préfixe TEST_ pour viser leur propre base.
 */
function connect_database($prefix = '')
{
    $env = function ($name, $default = '') use ($prefix) {
        return config_value($prefix . $name, $default);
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
        return $pdo;
    }

    if ($driver === 'mysql') {
        if ($env('DB_USER') === '') {
            throw new RuntimeException('DB_USER doit être défini, dans l’environnement ou dans config.php.');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $env('DB_HOST', 'localhost'), $env('DB_PORT', '3306'), $env('DB_NAME', 'jukebox'));
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        return new PDO($dsn, $env('DB_USER'), $env('DB_PASS'), $options);
    }

    throw new RuntimeException('DB_DRIVER doit valoir sqlite ou mysql.');
}
