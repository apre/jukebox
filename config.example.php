<?php

// Copie ce fichier vers config.php sur le serveur et remplis-le.
// config.php est ignoré par Git. Ne mets jamais de vraie valeur ici.
// Une variable d’environnement du même nom reste prioritaire.

return [
    'DB_DRIVER' => 'mysql', // ou 'sqlite'
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'jukebox',
    'DB_USER' => '',
    'DB_PASS' => '',

    // Avec sqlite, chemin absolu, de préférence hors de la racine du site :
    // 'DB_PATH' => '/home/compte/donnees/jukebox.sqlite',

    'YOUTUBE_API_KEY' => '',
];
