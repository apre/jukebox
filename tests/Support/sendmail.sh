#!/bin/sh
# Remplace sendmail pour le serveur de test : garde l'e-mail dans un fichier, n'envoie rien.
[ ! -e "$JUKEBOX_TEST_MAIL.panne" ] || exit 1
exec cat >> "$JUKEBOX_TEST_MAIL"
