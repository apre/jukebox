# Installer l’application

Jukebox s’installe depuis le navigateur, sans store : c’est une PWA (*Progressive Web App*). Elle a sa propre icône, s’ouvre sans barre d’adresse et affiche les mêmes pages que le site. Elle se met à jour toute seule, avec le site.

Il faut ouvrir le site **en HTTPS**. Seule exception : `http://localhost`, pour un [essai en local](#essayer-en-local).

## Android

1. Ouvre le site dans Chrome.
2. Connecte-toi, puis va dans « Réglages » et touche « Installer Jukebox ».
3. Confirme. L’icône arrive avec tes autres applications.

Si le bouton n’apparaît pas : menu ⋮ de Chrome, puis « Installer l’application » ou « Ajouter à l’écran d’accueil ».

## iPhone et iPad

Apple ne permet pas de bouton d’installation dans la page :

1. Ouvre le site dans Safari.
2. Touche le bouton Partager (le carré avec une flèche vers le haut). Sur les versions récentes d’iOS, il peut être dans le menu « ••• ».
3. Choisis « Sur l’écran d’accueil ». Fais défiler la liste si tu ne le vois pas.
4. Si l’option « Ouvrir comme app web » est proposée, laisse-la activée, puis touche « Ajouter ».

L’application ne partage pas la connexion de Safari : connecte-toi une fois dedans.

## Ordinateur

- **Chrome, Edge, Chromium** : « Réglages » du site, puis « Installer Jukebox », ou l’icône d’installation dans la barre d’adresse.
- **Safari sur Mac** (macOS Sonoma ou plus récent) : menu Fichier, puis « Ajouter au Dock ».

## Après l’installation

- **Connexion** : coche « Rester connecté sur cet appareil », sinon il faudra te reconnecter souvent. Voir [Rester connecté](utilisation.md#rester-connecté).
- **Hors connexion** : l’application affiche une page d’attente. La musique vient de YouTube, rien n’est lisible sans Internet.
- **Écran éteint** : la lecture peut s’arrêter. Voir [Lecture en tâche de fond](utilisation.md#lecture-en-tâche-de-fond).
- **Désinstaller** : comme une autre application, par un appui long sur l’icône. Tes playlists restent sur le site.

## Essayer en local

- **Sur l’ordinateur** : lance `make run` et ouvre <http://localhost:8000> dans Chrome ou Chromium.
- **Sur Android** : le lien du QR code est en HTTP, il ne permet pas l’installation complète. Passe par le câble USB :
  1. Sur le téléphone, active les options pour les développeurs, puis le débogage USB.
  2. Branche-le à l’ordinateur et accepte la demande d’autorisation.
  3. Lance `make run` et, dans un autre terminal, `adb reverse tcp:8000 tcp:8000` (`adb` : `sudo apt-get install adb`).
  4. Ouvre <http://localhost:8000> dans Chrome, sur le téléphone. Sans le câble, l’application installée affichera « Hors connexion ».
- **Sur iPhone** : pas d’équivalent, utilise le site en ligne.

## En cas de problème

| Symptôme | Solution |
| --- | --- |
| Pas de bouton « Installer Jukebox » | Vérifie que l’adresse commence par `https://` et que l’application n’est pas déjà installée. Firefox et Safari n’affichent jamais ce bouton |
| L’icône ouvre un onglet avec la barre d’adresse | C’est un simple raccourci, souvent créé depuis une adresse en HTTP. Supprime-le et recommence en HTTPS |
| La section « Application » a disparu des réglages | Normal dans l’application installée |
| « Hors connexion » alors qu’Internet marche | Le site lui-même ne répond pas : ouvre-le dans le navigateur pour vérifier |
