# Jukebox

Application PHP/MariaDB pour créer des playlists de vidéos YouTube, les organiser et les partager.

## Fonctionnalités

- Inscription et connexion par e-mail avec mot de passe haché.
- Playlists privées réservées à leur propriétaire.
- Playlists publiques visibles dans l’annuaire et partageables par lien.
- Lecture dans l’ordre de la playlist ou en mode aléatoire sans répétition immédiate.
- Passage à la vidéo suivante piloté par l’API YouTube IFrame, sans rechargement de page.
- Métadonnées et commandes Media Session en meilleur effort sur les navigateurs compatibles.
- Recherche YouTube en texte brut avec cartes de résultats, lecture directe et ajout à la playlist.
- Réorganisation par glisser-déposer ou avec les boutons Monter/Descendre, enregistrée en base avec restauration en cas d’échec.
- Recherche instantanée des pistes avec suggestions, filtrage insensible aux accents et navigation clavier.
- Titres visibles limités à 40 caractères, avec titre complet dans l’info-bulle et le lecteur.
- Contraintes anti-débordement sur mobile et balayage mesuré des titres trop longs au survol ou au focus, désactivé si le mouvement réduit est demandé.
- Interface responsive en CSS et JavaScript natifs, sans jQuery Mobile.
- Requêtes préparées, protection CSRF et contrôle de propriété sur chaque modification.

## Prérequis

- PHP 7.4 ou supérieur avec MySQLi et mysqlnd.
- MariaDB 10.4 ou supérieur.
- Une clé YouTube Data API v3 pour récupérer les titres et durées, ajouter une vidéo et rechercher de nouveaux titres.
- HTTPS en production, notamment pour les cookies sécurisés et la copie du lien de partage.

## Démarrage en local

Il faut [asdf](https://asdf-vm.com), Docker, `make` et de quoi compiler PHP (`build-essential`, `autoconf`, `bison`, `pkg-config`, `libssl-dev`, `libxml2-dev`, `zlib1g-dev` sous Debian/Ubuntu). La première installation prend quelques minutes.

```bash
make setup   # PHP, Node et dotenvx (versions dans .tool-versions), puis crée .env
make run     # démarre MariaDB et l'application sur http://127.0.0.1:8000
make test
```

Renseigne `YOUTUBE_API_KEY` dans `.env`. Lance `make` pour voir les autres commandes.

Les secrets sont dans `.env`, ignoré par Git, et injectés par [dotenvx](https://dotenvx.com). `.env.example` liste les variables attendues, sans valeur secrète.

La racine du site étant celle du dépôt, `.htaccess` bloque l’accès HTTP à `.env` et `.git`. Ce fichier n’a d’effet que sous Apache avec `AllowOverride` : avec un autre serveur, ajoute une règle équivalente avant d’y déposer un `.env`.

## Configuration

Définis les variables d’environnement du serveur web :

| Variable | Rôle |
| --- | --- |
| `DB_HOST` | Hôte MariaDB, `localhost` par défaut |
| `DB_PORT` | Port MariaDB, `3306` par défaut |
| `DB_NAME` | Nom de la base, `jukebox` par défaut |
| `DB_USER` | Utilisateur MariaDB, obligatoire |
| `DB_PASS` | Mot de passe MariaDB |
| `YOUTUBE_API_KEY` | Clé YouTube Data API v3, obligatoire pour ajouter des vidéos |

Ne committe pas ces valeurs. Restreins la clé API à YouTube Data API v3 dans la console Google Cloud et, si possible, aux adresses IP du serveur. Une restriction par référent HTTP ne convient pas aux appels API effectués côté serveur.

La recherche utilise `search.list`, qui consomme davantage de quota que `videos.list`. Elle est réservée au propriétaire de la playlist, déclenchée uniquement par le bouton ou Entrée, limitée à 10 résultats et mise en cache pendant 10 minutes dans la session pour éviter les appels répétés.

## Installation neuve

1. Crée une base `jukebox` en `utf8mb4`.
2. Importe `database/schema.sql`.
3. Configure les variables d’environnement.
4. Fais pointer la racine du site vers ce dossier.
5. Ouvre `register.php` pour créer le premier compte.

## Migration de l’existant

Fais d’abord une sauvegarde complète. Le script `database/migrate.sql` est une migration unique, pas un script à rejouer.

1. Importe `database/migrate.sql`. Il ajoute les utilisateurs, le propriétaire et la position des pistes. Les positions initiales suivent l’ordre des `id` dans chaque playlist.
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
- Une playlist **publique** est visible par tous et affiche un bouton de copie de son lien.
- Le propriétaire ajoute une URL YouTube classique, courte, `shorts`, `live` ou `embed`.
- Pour découvrir un titre, le propriétaire saisit du texte dans « Rechercher sur YouTube » puis valide avec Entrée ou le bouton. Chaque carte propose « Lire » pour une lecture directe sans modifier la playlist, ou « Ajouter » pour l’ajouter à la fin. Le bouton « Fermer » arrête la lecture directe.
- Le mode de lecture choisi est mémorisé localement pour chaque playlist.
- Pour rechercher, saisis un titre ou une partie du titre : la liste est filtrée et des suggestions apparaissent. Utilise les flèches et Entrée au clavier, ou clique une suggestion pour atteindre la piste.
- Pour réorganiser, utilise la poignée `↕` ou les boutons `↑` et `↓`. Une recherche active est effacée avant le déplacement afin de toujours enregistrer la liste complète.
- Les titres de plus de 40 caractères sont tronqués avec une ellipse ; le titre complet reste disponible dans l’info-bulle, les libellés accessibles et le lecteur. Sur les navigateurs avec JavaScript, un titre qui dépasse réellement son conteneur peut être balayé au survol ou au focus ; la distance est recalculée après redimensionnement et l’animation est désactivée avec `prefers-reduced-motion`.

## Lecture en tâche de fond

Une page web ne peut pas garantir la continuation du son lorsque le navigateur passe en tâche de fond ou est fermé. Le système mobile peut suspendre ou terminer l’onglet, et le lecteur YouTube intégré peut interrompre la lecture. Chrome et Firefox peuvent continuer l’audio dans certains cas, mais ce comportement ne peut pas être forcé par le site.

L’application utilise la Media Session API en meilleur effort pour afficher le titre, la pochette et les commandes lecture/pause/précédent/suivant sur les navigateurs compatibles. Cette API ne maintient pas le navigateur en vie et ne force pas le lecteur YouTube à continuer en tâche de fond. Une lecture garantie nécessite une application native avec un service audio au premier plan, ou l’application YouTube officielle selon les fonctions et l’abonnement disponibles sur l’appareil.

## Sécurité importante

L’historique initial contenait des identifiants MariaDB et une clé API YouTube en clair. Révoque et régénère ces identifiants même s’ils ont été retirés des fichiers actuels. Leur suppression dans un nouveau commit ne les efface pas de l’historique Git.

## Vérifications

```bash
make test
```
