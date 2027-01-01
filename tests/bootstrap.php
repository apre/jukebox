<?php

require_once __DIR__ . '/../vendor/autoload.php';

// app.php ouvre une session dès son chargement : pas de cookie en ligne de commande.
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
// Les tests n’utilisent jamais le config.php du développeur.
putenv('JUKEBOX_CONFIG=' . __DIR__ . '/aucune-configuration.php');
require_once __DIR__ . '/../connect_inc.php';
require_once __DIR__ . '/../app.php';
require_once __DIR__ . '/../spotify.php';
require_once __DIR__ . '/../audio_files.php';
