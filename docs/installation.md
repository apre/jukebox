# Installation en production

Pour installer le projet sur ta machine, suis plutôt le [guide de démarrage](onboarding.md).

## Prérequis

- PHP 7.4 ou supérieur avec PDO et `pdo_sqlite`.
- Facultatif : MariaDB 10.4 ou supérieur, avec `pdo_mysql`.
- Une clé YouTube Data API v3 pour récupérer les titres et durées, ajouter une vidéo et rechercher de nouveaux titres.
- HTTPS en production, notamment pour les cookies sécurisés et la copie du lien de partage.

## Installation neuve

1. Crée `config.php` (voir [Configuration](configuration.md)).
2. Prépare la base :
   - **SQLite** : rien à importer, le fichier est créé à la première visite. Le serveur web doit pouvoir écrire dans son dossier. S’il reste sous la racine du site, vérifie que `.htaccess` est bien appliqué ; sinon, place-le ailleurs avec `DB_PATH`.
   - **MariaDB** : crée une base `jukebox` en `utf8mb4`, puis lance les migrations avec [`migrate.php`](migrations.md#les-lancer-depuis-le-navigateur), ou `bin/admin migrate`.
3. Fais pointer la racine du site vers ce dossier.
4. Définis `ADMIN_EMAIL` et `ADMIN_PASSWORD`, puis connecte-toi avec : le compte d’administration est créé.

## Mettre à jour un site existant

1. Sauvegarde la base.
2. Déploie le code, par exemple [par SFTP](deploiement.md).
3. Avec MariaDB, ouvre `migrate.php`, ou lance `bin/admin migrate`. Avec SQLite, il n’y a rien à faire. Voir [Migrations](migrations.md).

## Derrière un proxy inverse

Les échecs de connexion sont limités à 5 par compte et par IP, et 20 par IP, sur 15 minutes. Ils sont enregistrés dans la table `login_attempts` et purgés après 15 minutes.

L’IP est celle de `REMOTE_ADDR`. Derrière un proxy inverse, configure le serveur web pour y rétablir l’IP du client (`mod_remoteip`, `real_ip`) ; sinon tous les visiteurs partagent la même limite.
