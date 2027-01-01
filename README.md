# Jukebox

Application PHP (SQLite ou MariaDB) pour créer des playlists de vidéos YouTube, les organiser et les partager.

## Fonctionnalités

- Inscription et connexion par e-mail avec mot de passe haché.
- Playlists privées réservées à leur propriétaire.
- Playlists publiques visibles dans l’annuaire et partageables par lien.
- Lecture dans l’ordre de la playlist ou en mode aléatoire sans répétition immédiate.
- Passage à la vidéo suivante piloté par l’API YouTube IFrame, sans rechargement de page.
- Métadonnées et commandes Media Session en meilleur effort sur les navigateurs compatibles.
- Recherche YouTube en texte brut avec cartes de résultats, lecture directe et ajout à la playlist.
- Import d’une playlist Spotify publique : chaque titre est retrouvé sur YouTube.
- Réorganisation par glisser-déposer ou avec les boutons Monter/Descendre, enregistrée en base avec restauration en cas d’échec.
- Recherche instantanée des pistes avec suggestions, filtrage insensible aux accents et navigation clavier.
- Titres visibles limités à 40 caractères, avec titre complet dans l’info-bulle et le lecteur.
- Contraintes anti-débordement sur mobile et balayage mesuré des titres trop longs au survol ou au focus, désactivé si le mouvement réduit est demandé.
- Interface responsive en CSS et JavaScript natifs, sans jQuery Mobile.
- Console d’administration web : comptes, rôles, ouverture ou fermeture des inscriptions.
- Préférences enregistrées dans le compte : thème, mode de lecture, raccourcis clavier.
- Sept thèmes, dont trois en interface ASCII, et une console de commandes pour piloter le site au clavier.
- Connexion limitée à 5 échecs par compte et par IP, et 20 par IP, sur 15 minutes.
- Requêtes préparées, protection CSRF et contrôle de propriété sur chaque modification.

## Prérequis

- PHP 7.4 ou supérieur avec PDO et `pdo_sqlite`.
- Facultatif : MariaDB 10.4 ou supérieur, avec `pdo_mysql`.
- Une clé YouTube Data API v3 pour récupérer les titres et durées, ajouter une vidéo et rechercher de nouveaux titres.
- HTTPS en production, notamment pour les cookies sécurisés et la copie du lien de partage.

## Développement

**Nouveau sur le projet ? Suis le [guide de démarrage](docs/ONBOARDING.md)** : installation, lancement, tests et organisation du code.

```bash
make setup   # outils, dépendances et .env
make run     # http://localhost:8000
make test
```

## Secrets

En local, les secrets sont dans `.env`, ignoré par Git, et injectés par [dotenvx](https://dotenvx.com). En production, ils sont dans `config.php`, lui aussi ignoré par Git : voir [Configuration](#configuration).

La racine du site étant celle du dépôt, `.htaccess` bloque l’accès HTTP à `.env`, `.git` et aux fichiers internes. Ce fichier n’a d’effet que sous Apache avec `AllowOverride` : avec un autre serveur, ajoute une règle équivalente avant d’y déposer un `.env`.

## Configuration

En production, copie `config.example.php` vers `config.php` sur le serveur et remplis-le. PHP le lit à chaque requête, pour le site comme pour `bin/admin`, sans dotenvx ni variable d’environnement.

- Limite sa lecture : `chmod 600`, ou `640` si PHP tourne sous un autre utilisateur.
- De préférence, garde les valeurs hors du dossier public. `config.php` ne contient alors que `<?php return require '/home/compte/secrets/jukebox.php';`.
- N’envoie ni `.env` ni `.git` sur le serveur.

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
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME` | Administrateur à créer (voir [Administrateur initial](#administrateur-initial)) |
| `MAIL_FROM` | Expéditeur des e-mails. Vide, l’envoi est désactivé |
| `YOUTUBE_API_KEY` | Clé YouTube Data API v3, obligatoire pour ajouter des vidéos |

Ne committe pas ces valeurs. Restreins la clé API à YouTube Data API v3 dans la console Google Cloud et, si possible, aux adresses IP du serveur. Une restriction par référent HTTP ne convient pas aux appels API effectués côté serveur.

La recherche utilise `search.list`, qui consomme davantage de quota que `videos.list`. Elle est réservée au propriétaire de la playlist, déclenchée uniquement par le bouton ou Entrée, limitée à 10 résultats et mise en cache pendant 10 minutes dans la session pour éviter les appels répétés.

## Installation neuve

1. Crée `config.php` (voir [Configuration](#configuration)).
2. Prépare la base :
   - **SQLite** : rien à importer, le fichier est créé à la première visite. Le serveur web doit pouvoir écrire dans son dossier. S’il reste sous la racine du site, vérifie que `.htaccess` est bien appliqué ; sinon, place-le ailleurs avec `DB_PATH`.
   - **MariaDB** : crée une base `jukebox` en `utf8mb4`, puis lance `bin/admin migrate` (ou mets `DB_AUTO_MIGRATE` à `1`).
3. Fais pointer la racine du site vers ce dossier.
4. Définis `ADMIN_EMAIL` et `ADMIN_PASSWORD`, puis connecte-toi avec : le compte d’administration est créé.

## Migrations de la base

Le schéma est décrit par les fichiers numérotés de `database/migrations/`, un par base (`.sqlite.sql` et `.mysql.sql`). Chacun est appliqué une seule fois et noté dans la table `schema_migrations`.

```bash
bin/admin migrate:status   # ce qui est appliqué, ce qui reste (code de sortie 1 s’il en reste)
bin/admin migrate          # applique ce qui reste
```

- **SQLite** : automatique à la première visite. Tout le lot passe, ou rien.
- **MariaDB** : lance `bin/admin migrate` après chaque déploiement. D’ici là, le site répond « en cours de mise à jour » (503). MariaDB ne sait pas annuler un changement de schéma : sauvegarde d’abord avec `mariadb-dump --single-transaction`.

Une base créée avant ce système est reconnue et complétée, sans perte de données. Seule une base de la toute première version, sans comptes, demande d’abord l’étape suivante.

## Migration de la toute première version

Cette section ne concerne que MariaDB, et les bases dont la table `sessions` n’a pas de colonne `fk_user`. Aucun outil ne copie une base MariaDB vers SQLite.

Fais d’abord une sauvegarde complète. Le script `database/migrate.sql` est une migration unique, pas un script à rejouer.

1. Importe `database/migrate.sql`. Il ajoute les utilisateurs, le propriétaire et la position des pistes. Les positions initiales suivent l’ordre des `id` dans chaque playlist. Lance ensuite `bin/admin migrate`.
2. Configure l’application et crée un compte via `register.php`.
3. Attribue les anciennes playlists à ce compte en remplacant `ID_DU_COMPTE` par son identifiant :

   ```sql
   UPDATE sessions SET fk_user = ID_DU_COMPTE WHERE fk_user IS NULL;
   ```

4. Vérifie les pistes orphelines :

   ```sql
   SELECT p.fk_session, COUNT(*) AS tracks
   FROM playlist p
   LEFT JOIN sessions s ON s.id = p.fk_session
   WHERE s.id IS NULL
   GROUP BY p.fk_session;
   ```

   Le dump fourni contient de telles pistes. Rattache-les à une playlist existante ou traite-les manuellement après sauvegarde. Ne lance pas la contrainte tant que ce contrôle retourne des lignes.

5. Une fois les propriétaires et les pistes orphelines résolus, importe `database/foreign_keys.sql`.
6. Facultatif, après attribution de toutes les playlists :

   ```sql
   ALTER TABLE sessions MODIFY fk_user int(11) NOT NULL;
   ```

Tant que les clés étrangères ne sont pas ajoutées, l’application supprime explicitement les pistes lors de la suppression d’une playlist.

## Utilisation

- Une playlist **privée** n’est visible que par son propriétaire connecté.
- Une playlist **publique** est visible par tous ; son propriétaire peut copier son lien avec le bouton « Partager » sous le lecteur.
- Pour créer une playlist, le propriétaire utilise « + Nouvelle playlist » dans le header.
- Le bouton « Ajouter », placé après les modes de lecture, affiche ou masque les formulaires d’ajout par URL et de recherche YouTube. Pour une playlist publique, « Partager » copie son lien. Les actions de visibilité et de suppression se trouvent dans la même barre sous le lecteur. Masquer la recherche arrête aussi la lecture directe.
- Le propriétaire ajoute une URL YouTube classique, courte, `shorts`, `live` ou `embed`.
- Pour découvrir un titre, le propriétaire saisit du texte dans « Rechercher sur YouTube » puis valide avec Entrée ou le bouton. Chaque carte propose « Lire » pour une lecture directe sans modifier la playlist, ou « Ajouter » pour l’ajouter en haut de la playlist. Pour en ajouter plusieurs d’un coup, coche leurs vignettes (ou « Tout cocher ») puis « Ajouter la sélection ». Le bouton « Fermer » arrête la lecture directe.
- Pour importer une playlist Spotify publique, le propriétaire colle son lien dans « Importer une playlist Spotify », dans le même panneau, et garde la page ouverte jusqu’à la fin. Voir [Import Spotify](#import-spotify).
- Le mode de lecture choisi est mémorisé localement pour chaque playlist.
- Pour rechercher, saisis un titre ou une partie du titre : la liste est filtrée et des suggestions apparaissent. Utilise les flèches et Entrée au clavier, ou clique une suggestion pour atteindre la piste.
- Pour réorganiser, utilise la poignée `↕` ou les boutons `↑` et `↓`. Une recherche active est effacée avant le déplacement afin de toujours enregistrer la liste complète.
- Les titres de plus de 40 caractères sont tronqués avec une ellipse ; le titre complet reste disponible dans l’info-bulle, les libellés accessibles et le lecteur. Sur les navigateurs avec JavaScript, un titre qui dépasse réellement son conteneur peut être balayé au survol ou au focus ; la distance est recalculée après redimensionnement et l’animation est désactivée avec `prefers-reduced-motion`.

## Thèmes et pilotage au clavier

« Réglages » propose les thèmes automatique (suit l’appareil), clair, sombre, synthwave et trois terminaux ASCII : vert, ambre et glace. Les préférences sont dans la table `user_settings` : elles suivent le compte d’un appareil à l’autre. Un visiteur a le thème automatique.

| Touche | Action |
| --- | --- |
| Espace | Lecture ou pause |
| `n` / `p` | Piste suivante ou précédente |
| `j` / `k`, puis Entrée | Parcourir la liste, puis lire |
| `r` | Aléatoire ou dans l’ordre |
| `/` | Chercher dans la playlist |
| `:` ou `?` | Ouvrir la console, avec l’aide pour `?` |

La console est ouverte d’office dans les thèmes terminal. `help` liste ses commandes : `ls`, `cd trip-hop`, `play 3`, `yt morcheeba`, `mk Ma playlist`, `theme amber`… Tab complète, les flèches rappellent l’historique, Échap ferme. L’égaliseur du lecteur ASCII est décoratif : une page ne peut pas lire le son du lecteur YouTube.

## Import Spotify

L’import lit la playlist, cherche chaque titre sur YouTube Music et ajoute la vidéo la plus ressemblante (titre, artiste, durée) à la fin de la playlist. Aucun son n’est téléchargé. Il ne demande ni compte ni clé Spotify, et consomme environ une unité de quota YouTube pour 4 titres.

- La playlist Spotify doit être publique. Spotify n’en montre que les 100 premiers titres ; les suivants ne sont pas importés.
- Les titres introuvables sont listés à la fin. Une vidéo déjà présente n’est pas ajoutée une seconde fois : un import interrompu peut donc être relancé.
- La correspondance est automatique : une autre version du morceau peut parfois être choisie.
- Les pages lues (`open.spotify.com/embed` et la recherche de YouTube Music) ne sont pas des API officielles. Si l’une d’elles change, l’import peut cesser de fonctionner : le code à adapter est dans `spotify.php`.

## Lecture en tâche de fond

Une page web ne peut pas garantir la continuation du son lorsque le navigateur passe en tâche de fond ou est fermé. Le système mobile peut suspendre ou terminer l’onglet, et le lecteur YouTube intégré peut interrompre la lecture. Chrome et Firefox peuvent continuer l’audio dans certains cas, mais ce comportement ne peut pas être forcé par le site.

L’application utilise la Media Session API en meilleur effort pour afficher le titre, la pochette et les commandes lecture/pause/précédent/suivant sur les navigateurs compatibles. Cette API ne maintient pas le navigateur en vie et ne force pas le lecteur YouTube à continuer en tâche de fond. Une lecture garantie nécessite une application native avec un service audio au premier plan, ou l’application YouTube officielle selon les fonctions et l’abonnement disponibles sur l’appareil.

## Limite de connexion

Les échecs sont enregistrés dans la table `login_attempts` et purgés après 15 minutes.

L’IP est celle de `REMOTE_ADDR`. Derrière un proxy inverse, configure le serveur web pour y rétablir l’IP du client (`mod_remoteip`, `real_ip`) ; sinon tous les visiteurs partagent la même limite.

## Administration

### Administrateur initial

Définis `ADMIN_EMAIL`, `ADMIN_PASSWORD` (12 caractères au moins) et, si tu veux, `ADMIN_NAME` dans `config.php` ou `.env`. Tant que le site n’a aucun administrateur, le compte est créé à la première connexion ou inscription, ou tout de suite avec `bin/admin seed`.

- Si l’adresse a déjà un compte, il n’est promu que si son mot de passe est `ADMIN_PASSWORD` : les adresses ne sont pas vérifiées, quelqu’un d’autre a pu s’inscrire avec. Sinon, `bin/admin user:promote <e-mail>`.
- Une fois le compte créé, ces réglages ne servent plus. Change le mot de passe dans « Réglages » et retire `ADMIN_PASSWORD` du fichier.

### Console web

`admin.php`, lien « Admin » de l’en-tête, est réservée aux administrateurs. Elle permet de créer un compte, le désactiver, remplacer son mot de passe, changer son rôle, le supprimer, et de fermer les inscriptions : les comptes sont alors créés uniquement par l’administration. Personne ne peut y modifier son propre compte, il reste donc toujours un administrateur.

Deux façons de réinitialiser un mot de passe : l’afficher une seule fois à l’écran, ou l’envoyer à l’utilisateur par e-mail. L’envoi demande `MAIL_FROM` et un serveur où la fonction `mail()` de PHP fonctionne. Si l’envoi est refusé, le nouveau mot de passe est affiché à l’administration. Un envoi accepté peut encore finir dans les indésirables : utilise une adresse du domaine du site, avec SPF et DKIM. Le mot de passe circule en clair dans l’e-mail : l’utilisateur est invité à le changer.

### Ligne de commande

`bin/admin` gère le serveur en ligne de commande. Il utilise la même configuration que le site : vérifie la base visée avec `bin/admin stats`.

```bash
bin/admin                                  # toutes les commandes
bin/admin users --search=alice
bin/admin user:disable alice@example.com
bin/admin user:delete alice@example.com    # demande confirmation, sauf avec --yes
bin/admin user:promote alice@example.com   # droits d’administration
bin/admin registration:close               # comptes créés par l’administration seulement
bin/admin playlists                        # avec leur propriétaire
bin/admin stats
bin/admin backup                           # copie SQLite dans database/
```

Il permet aussi de créer un compte, remplacer un mot de passe, transférer, masquer ou supprimer une playlist, lever un blocage de connexion et contrôler la cohérence de la base. Les commandes de lecture, sauf l’aide, acceptent `--json`.

- Un compte désactivé est déconnecté immédiatement et ne peut plus se connecter. Ses données sont conservées et ses playlists publiques restent visibles.
- Remplacer un mot de passe ne ferme pas les sessions déjà ouvertes.
- Avec SQLite, lance l’outil avec l’utilisateur du serveur web (`sudo -u www-data bin/admin …`), pour que les fichiers créés lui restent accessibles.
- Une sauvegarde contient les adresses e-mail et les mots de passe hachés : ne la laisse pas dans un dossier public.

## Sécurité importante

L’historique initial contenait des identifiants MariaDB et une clé API YouTube en clair. Révoque et régénère ces identifiants même s’ils ont été retirés des fichiers actuels. Leur suppression dans un nouveau commit ne les efface pas de l’historique Git.

## Vérifications

```bash
make test        # sur SQLite
make test-mysql  # les mêmes tests d’intégration sur MariaDB
```
