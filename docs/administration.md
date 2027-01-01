# Administration

## Administrateur initial

Définis `ADMIN_EMAIL`, `ADMIN_PASSWORD` (12 caractères au moins) et, si tu veux, `ADMIN_NAME` dans `config.php`. Tant que le site n’a aucun administrateur, le compte est créé à la première connexion ou inscription, ou tout de suite avec `bin/admin seed`.

- Si l’adresse a déjà un compte, il n’est promu que si son mot de passe est `ADMIN_PASSWORD` : les adresses ne sont pas vérifiées, quelqu’un d’autre a pu s’inscrire avec. Sinon, `bin/admin user:promote <e-mail>`.
- Une fois le compte créé, ces réglages ne servent plus qu’à ouvrir [`migrate.php`](migrations.md#les-lancer-depuis-le-navigateur). Change le mot de passe dans « Réglages » ; si tu n’utilises pas cette page, retire `ADMIN_PASSWORD` du fichier.

## Console web

`admin.php`, lien « Admin » de l’en-tête, est réservée aux administrateurs. Elle permet de créer un compte, le désactiver, remplacer son mot de passe, changer son rôle, lui ouvrir ou fermer l’audio hors connexion, le supprimer, et de fermer les inscriptions : les comptes sont alors créés uniquement par l’administration. Personne ne peut y modifier son propre compte, sauf le droit à l’audio : il reste donc toujours un administrateur.

« Gérer les playlists » (`admin_playlists.php`) montre les playlists de tous les comptes, privées comprises, et leurs pistes. On peut y rendre une playlist publique ou privée, la donner à un autre compte ou la supprimer.

« Échecs de connexion » montre les échecs des 15 dernières minutes et les blocages en cours. On peut débloquer un compte, une IP, ou tout à la fois.

Elle montre aussi la place prise par les fichiers audio, au total et pour chaque compte ; le filtre « Stockage audio » range les comptes du plus gros au plus petit. En ligne de commande : `bin/admin stats` et `bin/admin users`.

Deux façons de réinitialiser un mot de passe : l’afficher une seule fois à l’écran, ou l’envoyer à l’utilisateur par e-mail. L’envoi demande `MAIL_FROM` et un serveur où la fonction `mail()` de PHP fonctionne. Si l’envoi est refusé, le nouveau mot de passe est affiché à l’administration. Un envoi accepté peut encore finir dans les indésirables : utilise une adresse du domaine du site, avec SPF et DKIM. Le mot de passe circule en clair dans l’e-mail : l’utilisateur est invité à le changer.

## Ligne de commande

`bin/admin` gère le serveur en ligne de commande. Il utilise la même configuration que le site : vérifie la base visée avec `bin/admin stats`.

```bash
bin/admin                                  # toutes les commandes
bin/admin users --search=alice
bin/admin user:disable alice@example.com
bin/admin user:delete alice@example.com    # demande confirmation, sauf avec --yes
bin/admin user:password alice@example.com --prompt  # mot de passe choisi ; généré sans --prompt
bin/admin user:promote alice@example.com   # droits d’administration
bin/admin registration:close               # comptes créés par l’administration seulement
bin/admin playlists                        # avec leur propriétaire
bin/admin stats
bin/admin audio:allow alice@example.com    # peut envoyer ses fichiers audio ; audio:deny l’interdit
bin/admin backup                           # copie SQLite dans database/
```

Il permet aussi de créer un compte, remplacer un mot de passe, transférer, masquer ou supprimer une playlist, lever un blocage de connexion et contrôler la cohérence de la base. Les commandes de lecture, sauf l’aide, acceptent `--json`.

- Un compte désactivé est déconnecté immédiatement et ne peut plus se connecter. Ses données sont conservées et ses playlists publiques restent visibles.
- Remplacer un mot de passe ne ferme pas les sessions déjà ouvertes, mais oublie les appareils « Rester connecté ». Si ce mot de passe ouvrait les fichiers audio de l’utilisateur, celui-ci doit refaire `jb pair`.
- Avec SQLite, lance l’outil avec l’utilisateur du serveur web (`sudo -u www-data bin/admin …`), pour que les fichiers créés lui restent accessibles.
- Une sauvegarde contient les adresses e-mail et les mots de passe hachés : ne la laisse pas dans un dossier public.

## Promouvoir un administrateur en SQL

À utiliser quand ni la console web ni `bin/admin user:promote` ne sont accessibles, par exemple sur un hébergement sans SSH, avec phpMyAdmin. Le compte doit déjà exister : sinon, inscris-toi d’abord sur le site.

Ouvre la base indiquée dans `config.php` : l’onglet « SQL » de phpMyAdmin, ou un terminal.

```bash
mysql -h <DB_HOST> -P <DB_PORT> -u <DB_USER> -p <DB_NAME>      # MariaDB
sudo -u www-data sqlite3 database/jukebox.sqlite               # SQLite, ou le fichier de DB_PATH
```

Les requêtes sont les mêmes pour les deux bases :

```sql
-- 1. Vérifier le compte
SELECT id, email, display_name, role FROM users WHERE email = 'alice@example.com';

-- 2. Le promouvoir
UPDATE users SET role = 'admin' WHERE email = 'alice@example.com';

-- 3. Contrôler la liste des administrateurs
SELECT id, email, role FROM users WHERE role = 'admin';
```

- N’oublie pas le `WHERE` : sans lui, tous les comptes deviennent administrateurs.
- Le rôle s’écrit exactement `admin`, en minuscules. Toute autre valeur ne donne aucun droit.
- L’effet est immédiat, sans reconnexion : le lien « Admin » apparaît à la page suivante.
- Un compte désactivé le reste : réactive-le depuis la console web ou avec `bin/admin`.
- Si la colonne `role` n’existe pas, applique d’abord les [migrations](migrations.md).

Pour retirer les droits, remets `user`, en gardant au moins un administrateur :

```sql
UPDATE users SET role = 'user' WHERE email = 'alice@example.com';
```
