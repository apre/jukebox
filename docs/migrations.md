# Migrations de la base

Le schéma est décrit par les fichiers numérotés de `database/migrations/`, un par base (`.sqlite.sql` et `.mysql.sql`). Chacun est appliqué une seule fois, dans l’ordre des numéros, et noté dans la table `schema_migrations`.

## Ce qui les démarre

À chaque page, `bootstrap.php` compare ces fichiers à la table `schema_migrations`, et `bin/admin` fait de même avant chaque commande. S’il en manque :

| Base | `DB_AUTO_MIGRATE` | Ce qui se passe |
| --- | --- | --- |
| SQLite | `1` (par défaut) | Elles sont appliquées aussitôt, puis la page s’affiche. Rien à lancer |
| MariaDB | `0` (par défaut) | Rien n’est appliqué : le site répond « en cours de mise à jour » (503) jusqu’à un lancement par [`migrate.php`](#les-lancer-depuis-le-navigateur) ou `bin/admin migrate` |
| MariaDB | `1` | Comme SQLite |

`make run` et `make db-up` ne lancent pas les migrations eux-mêmes : en local avec SQLite, c’est la première page ouverte qui les applique.

## Les lancer depuis le navigateur

Pour un hébergement PHP sans ligne de commande : ouvre `https://ton-site/migrate.php`. La page liste les migrations appliquées et en attente, et un bouton lance toutes celles qui restent, dans l’ordre. Elle fonctionne même quand le reste du site répond 503, ou sur une base vide.

- **Identifiants** : `ADMIN_EMAIL` et `ADMIN_PASSWORD` (12 caractères au moins), lus dans `config.php` uniquement. Ni les comptes du site ni les variables d’environnement n’y donnent accès.
- **Fermeture** : sans ces deux réglages, la page refuse toute connexion. Retire-les après usage si tu préfères, puis remets-les avant la prochaine mise à jour.
- **Sécurité** : ouvre-la en HTTPS. Les échecs de connexion sont limités comme ceux du site, dès que la table `login_attempts` existe.

## Les lancer en ligne de commande

```bash
bin/admin migrate:status   # ce qui est appliqué, ce qui reste (code de sortie 1 s’il en reste)
bin/admin migrate          # applique ce qui reste ; en local : make migrate ou just migrate
```

**Vérifie la base visée avec `bin/admin stats`.** `bin/admin` lit les mêmes réglages que le site, dans `config.php`. Seule une variable d’environnement `DB_*`, définie pour l’un et pas pour l’autre, peut les faire viser deux bases différentes.

## En cas d’échec

- **SQLite** : tout le lot passe, ou rien.
- **MariaDB** : un changement de schéma ne s’annule pas. Sauvegarde d’abord avec `mariadb-dump --single-transaction`. Les migrations sont rejouables : corrige la cause, puis relance. `migrate.php` affiche l’erreur renvoyée par la base.

Deux lancements simultanés ne se gênent pas : le second attend la fin du premier.

## Ajouter une migration

1. Crée `database/migrations/NNNN_nom.sqlite.sql` **et** `NNNN_nom.mysql.sql`, avec le numéro suivant.
2. Termine chaque instruction par `;` en fin de ligne. Pour MariaDB, écris-la rejouable (`IF NOT EXISTS`).
3. Lance `make test` et `make test-mysql`.

Ne modifie jamais une migration déjà publiée : elle ne serait pas rejouée. Ajoutes-en une autre.

## Bases créées avant ce système

Une base créée avant ce système est reconnue et complétée, sans perte de données. Seule une base de la toute première version, sans comptes, demande d’abord l’étape suivante.

## Migration de la toute première version

Cette section ne concerne que MariaDB, et les bases dont la table `sessions` n’a pas de colonne `fk_user`. Aucun outil ne copie une base MariaDB vers SQLite.

Fais d’abord une sauvegarde complète. Le script `database/migrate.sql` est une migration unique, pas un script à rejouer.

1. Importe `database/migrate.sql`. Il ajoute les utilisateurs, le propriétaire et la position des pistes. Les positions initiales suivent l’ordre des `id` dans chaque playlist. Lance ensuite `bin/admin migrate`.
2. Configure l’application et crée un compte via `register.php`.
3. Attribue les anciennes playlists à ce compte en remplaçant `ID_DU_COMPTE` par son identifiant :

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
