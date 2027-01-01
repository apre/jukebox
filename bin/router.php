<?php

// Routeur du serveur PHP local : équivalent des règles de .htaccess.
// Pas de parse_url() : il prend « //.env » pour un nom d’hôte et le laisserait passer.
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);

if (preg_match('~/\.(?!well-known/)|/(bin|database|tests)(/|$)|/(Makefile|README\.md)$~i', $path)) {
    http_response_code(404);
    exit('Introuvable.');
}

return false;
