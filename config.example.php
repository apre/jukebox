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

    // MariaDB seulement : '1' applique les migrations à la première visite,
    // sans rien lancer. Sinon : page migrate.php, ou bin/admin migrate.
    // 'DB_AUTO_MIGRATE' => '1',

    // Administrateur créé à la première connexion, tant que le site n’en a aucun.
    // Mot de passe : 12 caractères au moins. Ces identifiants ouvrent aussi migrate.php,
    // fermée tant qu’ils manquent : retire-les d’ici quand tu n’en as plus besoin.
    // 'ADMIN_EMAIL' => '',
    // 'ADMIN_PASSWORD' => '',
    // 'ADMIN_NAME' => 'Admin',

    // Expéditeur des e-mails (nouveaux mots de passe), de préférence une adresse du
    // domaine du site. Utilise la fonction mail() de PHP. Vide : envoi désactivé.
    // 'MAIL_FROM' => 'jukebox@example.com',

    // Audio hors connexion : '1' laisse les comptes autorisés (console web ou bin/admin audio:allow)
    // envoyer leurs fichiers, chiffrés, avec bin/jb. AUDIO_QUOTA_MB : place par compte.
    // 'OFFLINE_AUDIO' => '1',
    // 'AUDIO_QUOTA_MB' => '1000',
    // Dossier des fichiers chiffrés, database/audio par défaut :
    // 'AUDIO_PATH' => '/home/compte/donnees/audio',

    'YOUTUBE_API_KEY' => '',
];
