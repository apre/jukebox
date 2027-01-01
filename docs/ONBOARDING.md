# Guide de démarrage pour les développeurs

Ce guide t'emmène d'une machine vide à l'application qui tourne en local, tests compris. Les commandes sont données pour Debian/Ubuntu.

## 1. Installer les prérequis

| Outil | À quoi il sert |
| --- | --- |
| [asdf](https://asdf-vm.com/guide/getting-started.html) (0.16 ou plus) | Installe PHP, Node et dotenvx aux versions fixées dans `.tool-versions` |
| [Docker](https://docs.docker.com/engine/install/) | Fait tourner MariaDB, sans l'installer sur ta machine |
| `make` et un compilateur C | asdf compile PHP à partir des sources |

```bash
sudo apt-get install build-essential autoconf bison pkg-config libssl-dev libxml2-dev zlib1g-dev unzip
```

Vérifie que Docker fonctionne sans `sudo` avec `docker ps`, et que les *shims* d'asdf sont dans ton `PATH` (voir le guide d'asdf).

## 2. Préparer le projet

Depuis le dossier du projet :

```bash
make setup
```

Cette commande installe les outils et les dépendances Composer, puis crée `.env` avec un mot de passe de base aléatoire. La première fois, la compilation de PHP prend plusieurs minutes. Tu peux la relancer sans risque : un `.env` existant est conservé.

### La clé YouTube

Sans clé, tu peux créer des comptes et des playlists, mais pas chercher ni ajouter de vidéo. Pour en obtenir une :

1. Ouvre la [console Google Cloud](https://console.cloud.google.com) et crée un projet.
2. Active **YouTube Data API v3**.
3. Crée une clé API et restreins-la à cette API.
4. Colle-la dans `.env`, à la ligne `YOUTUBE_API_KEY=`.

Chaque développeur utilise sa propre clé.

## 3. Lancer l'application

```bash
make run
```

Ouvre <http://127.0.0.1:8000> et crée un compte avec « Créer un compte ». `Ctrl+C` arrête l'application. MariaDB continue de tourner : `make db-down` l'arrête et garde les données.

Si le port 8000 est pris : `make run PORT=8080`.

## 4. Lancer les tests

```bash
make test
```

| Commande | Contenu |
| --- | --- |
| `make lint` | Syntaxe PHP et JavaScript |
| `make test-unit` | Fonctions utilitaires, sans base ni Docker |
| `make test-integration` | L'application entière : comptes, playlists, pistes et droits d'accès |

Les tests d'intégration démarrent leur propre MariaDB, en mémoire, sur le port 3308. **Ils ne touchent pas à ta base locale.** YouTube y est simulé : ni clé ni connexion nécessaires.

Pour lancer un seul test :

```bash
make test-db
vendor/bin/phpunit --testdox --filter testReorder
```

La base de test reste allumée pour accélérer les lancements suivants. Arrête-la avec `make test-db-down`, notamment après une modification de `database/schema.sql` : le schéma n'est importé qu'au démarrage.

## 5. Se repérer dans le code

Il n'y a pas de framework : chaque URL correspond à un fichier PHP à la racine.

| Fichier | Rôle |
| --- | --- |
| `bootstrap.php` | Chargé par chaque page : connexion à la base puis `app.php` |
| `connect_inc.php` | Connexion MariaDB, à partir des variables d'environnement |
| `app.php` | Session, CSRF, droits d'accès, appels YouTube, fonctions communes |
| `layout.php` | En-tête et pied de page HTML |
| `index.php` | Liste des playlists et page d'une playlist |
| `login.php`, `register.php`, `logout.php` | Comptes |
| `tr_*.php`, `play_tr.php` | Actions qui modifient les données |
| `youtube_search.php` | Recherche YouTube (JSON) |
| `assets/` | CSS et JavaScript, sans étape de compilation |
| `database/` | Schéma et scripts de migration |
| `tests/` | Tests unitaires, tests d'intégration et leurs outils |

Attention au vocabulaire de la base, hérité de la première version :

- la table `sessions` contient les **playlists** (rien à voir avec les sessions PHP) ;
- la table `playlist` contient les **pistes** d'une playlist.

## 6. Les règles à suivre

Toute page qui modifie des données commence par ces contrôles :

```php
require_post();                                // refuse les GET
$user = require_user();                        // refuse les visiteurs
verify_csrf();                                 // refuse les formulaires externes
$playlist = load_playlist_or_exit($hash, true); // refuse les non-propriétaires
```

- **SQL :** toujours des requêtes préparées. Dans `bind_param()`, il faut une lettre de type par variable.
- **HTML :** toute valeur affichée passe par `e()`.
- **Nouvelle action :** ajoute-la à `writes()` dans `tests/Integration/AccessTest.php`. Les contrôles ci-dessus seront alors testés.
- **Secrets :** uniquement dans `.env`, jamais dans le code ni dans `.env.example`. Un secret committé doit être révoqué : le supprimer dans un commit suivant ne suffit pas.
- **Avant un commit :** `make test` doit passer.

## 7. En cas de problème

| Symptôme | Solution |
| --- | --- |
| `Definition 8.x.y not found` pendant `make setup` | Le plugin asdf ne connaît pas cette version de PHP : `asdf plugin update php`, puis relance |
| La compilation de PHP échoue | Une bibliothèque manque : son nom est dans le message d'erreur. Installe le paquet `-dev` correspondant |
| `La variable DB_USER doit être définie` | L'application a été lancée sans dotenvx. Utilise `make run` |
| `Access denied` après un changement de `DB_*` dans `.env` | MariaDB n'applique ces valeurs qu'à la création de la base. Remets les anciennes |
| Port 3307 déjà utilisé | Change `DB_PORT` dans `.env` avant le premier `make run` |
| Port 3308 déjà utilisé | `make test TEST_DB_PORT=3309` |
| MariaDB ne répond pas | `docker logs jukebox-mariadb` |

Pour explorer la base : `make db-shell`. Pour voir toutes les commandes : `make`.
