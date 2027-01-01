# Raccourcis vers le Makefile, qui reste la référence : `just run` = `make run`.
# Les réglages passent de la même façon : `just run PORT=8080 LAN=0`.

# Affiche les commandes disponibles
default:
    @just --list

# Installe les outils (asdf) et crée config.php
setup *args:
    @make --no-print-directory setup {{args}}

# Lance l'application, avec un QR code pour le téléphone (LAN=0 : en local seulement)
run *args:
    @make --no-print-directory run {{args}}

# Met à jour le schéma de la base (automatique avec SQLite)
migrate *args:
    @make --no-print-directory migrate {{args}}

# Démarre MariaDB, si DB_DRIVER=mysql (puis : make migrate)
db-up *args:
    @make --no-print-directory db-up {{args}}

# Arrête MariaDB (données conservées)
db-down *args:
    @make --no-print-directory db-down {{args}}

# Ouvre un client SQL sur MariaDB
db-shell *args:
    @make --no-print-directory db-shell {{args}}

# Construit et démarre le conteneur audio (JUKEBOX_URL=https://… s'il est ailleurs)
audio-worker *args:
    @make --no-print-directory audio-worker {{args}}

# Prépare les titres en attente puis s'arrête, pour cron
audio-worker-once *args:
    @make --no-print-directory audio-worker-once {{args}}

# Arrête le conteneur audio (secret conservé)
audio-worker-stop *args:
    @make --no-print-directory audio-worker-stop {{args}}

# Lance toutes les vérifications
test *args:
    @make --no-print-directory test {{args}}

# Vérifie la syntaxe PHP et JavaScript
lint *args:
    @make --no-print-directory lint {{args}}

# Lance les tests unitaires (sans base)
test-unit *args:
    @make --no-print-directory test-unit {{args}}

# Lance les tests du conteneur audio (Node, faux yt-dlp, sans réseau)
test-worker *args:
    @make --no-print-directory test-worker {{args}}

# Lance les tests sur une base SQLite jetable
test-integration *args:
    @make --no-print-directory test-integration {{args}}

# Lance les mêmes tests sur MariaDB (Docker)
test-mysql *args:
    @make --no-print-directory test-mysql {{args}}

# Démarre la base de test MariaDB (en mémoire, séparée de la base locale)
test-db *args:
    @make --no-print-directory test-db {{args}}

# Arrête la base de test MariaDB
test-db-down *args:
    @make --no-print-directory test-db-down {{args}}
