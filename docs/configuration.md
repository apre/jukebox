# Configuration

Tous les réglages sont dans `config.php`, en local comme en production. PHP le lit à chaque requête, pour le site comme pour `bin/admin`. En local, `make setup` le crée. En production, copie `config.example.php` vers `config.php` sur le serveur et remplis-le.

- Limite sa lecture : `chmod 600`, ou `640` si PHP tourne sous un autre utilisateur.
- De préférence, garde les valeurs hors du dossier public. `config.php` ne contient alors que `<?php return require '/home/compte/secrets/jukebox.php';`.
- N’envoie ni `.git` ni ton `config.php` local sur le serveur.

Une variable d’environnement du même nom, si le serveur en définit, passe avant `config.php`.

| Réglage | Rôle |
| --- | --- |
| `DB_DRIVER` | `sqlite` ou `mysql` (MariaDB). Par défaut `sqlite`, sauf si `DB_USER` est défini |
| `DB_PATH` | Chemin absolu du fichier SQLite, `database/jukebox.sqlite` par défaut |
| `DB_HOST` | Hôte MariaDB, `localhost` par défaut |
| `DB_PORT` | Port MariaDB, `3306` par défaut |
| `DB_NAME` | Nom de la base, `jukebox` par défaut |
| `DB_USER` | Utilisateur MariaDB, obligatoire avec `mysql` |
| `DB_PASS` | Mot de passe MariaDB |
| `DB_AUTO_MIGRATE` | `1` applique les migrations à la première visite, `0` non. Par défaut `1` avec SQLite, `0` avec MariaDB |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME` | Administrateur à créer (voir [Administrateur initial](administration.md#administrateur-initial)). Dans `config.php`, les deux premiers ouvrent aussi [`migrate.php`](migrations.md#les-lancer-depuis-le-navigateur) |
| `MAIL_FROM` | Expéditeur des e-mails. Vide, l’envoi est désactivé |
| `OFFLINE_AUDIO` | `1` laisse les comptes autorisés [envoyer leurs fichiers audio](architecture.md#ouvrir-la-fonction) et les lire sur le site. Fermé par défaut |
| `AUDIO_QUOTA_MB` | Place de chaque compte pour ces fichiers, 1000 Mo par défaut |
| `AUDIO_PATH` | Dossier des fichiers audio chiffrés, `database/audio` par défaut |
| `YOUTUBE_API_KEY` | Clé YouTube Data API v3, obligatoire pour ajouter des vidéos |

Ne committe pas ces valeurs. Restreins la clé API à YouTube Data API v3 dans la console Google Cloud et, si possible, aux adresses IP du serveur. Une restriction par référent HTTP ne convient pas aux appels API effectués côté serveur.

La recherche utilise `search.list`, qui consomme davantage de quota que `videos.list`. Elle est réservée au propriétaire de la playlist, déclenchée uniquement par le bouton ou Entrée, limitée à 10 résultats et mise en cache pendant 10 minutes dans la session pour éviter les appels répétés.

## Secrets

Les secrets sont en clair dans `config.php`, ignoré par Git : voir le [haut de cette page](#configuration).

La racine du site étant celle du dépôt, `.htaccess` bloque l’accès HTTP à `config.php`, `.git` et aux fichiers internes. Ce fichier n’a d’effet que sous Apache avec `AllowOverride` : avec un autre serveur, ajoute une règle équivalente.

## Identifiants à révoquer

L’historique initial contenait des identifiants MariaDB et une clé API YouTube en clair. Révoque et régénère ces identifiants même s’ils ont été retirés des fichiers actuels. Leur suppression dans un nouveau commit ne les efface pas de l’historique Git.
