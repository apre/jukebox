<?php

// Routeur du serveur PHP local : équivalent des règles de .htaccess.
// Pas de parse_url() : il prend « //.env » pour un nom d’hôte et le laisserait passer.
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);

if (preg_match('~/\.(?!well-known/)|/(bin|database|docs|tests|tmp|vendor|cli|tools)(/|$)|/(Makefile|justfile|[^/]*\.sqlite[^/]*|README\.md|config(\.example)?\.php|composer\.(json|lock)|phpunit\.xml)$~i', $path)) {
    http_response_code(404);
    exit('Introuvable.');
}

return false;
