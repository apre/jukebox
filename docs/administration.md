# Administration

## Administrateur initial

Définis `ADMIN_EMAIL`, `ADMIN_PASSWORD` (12 caractères au moins) et, si tu veux, `ADMIN_NAME` dans `config.php`. Tant que le site n’a aucun administrateur, le compte est créé à la première connexion ou inscription, ou tout de suite avec `bin/admin seed`.

- Si l’adresse a déjà un compte, il n’est promu que si son mot de passe est `ADMIN_PASSWORD` : les adresses ne sont pas vérifiées, quelqu’un d’autre a pu s’inscrire avec. Sinon, `bin/admin user:promote <e-mail>`.
- Une fois le compte créé, ces réglages ne servent plus qu’à ouvrir [`migrate.php`](migrations.md#les-lancer-depuis-le-navigateur). Change le mot de passe dans « Réglages » ; si tu n’utilises pas cette page, retire `ADMIN_PASSWORD` du fichier.

## Console web

`admin.php`, lien « Admin » de l’en-tête, est réservée aux administrateurs. Elle permet de créer un compte, le désactiver, remplacer son mot de passe, changer son rôle, le supprimer, et de fermer les inscriptions : les comptes sont alors créés uniquement par l’administration. Personne ne peut y modifier son propre compte, il reste donc toujours un administrateur.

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
- Remplacer un mot de passe ne ferme pas les sessions déjà ouvertes, mais oublie les appareils « Rester connecté ».
- Avec SQLite, lance l’outil avec l’utilisateur du serveur web (`sudo -u www-data bin/admin …`), pour que les fichiers créés lui restent accessibles.
- Une sauvegarde contient les adresses e-mail et les mots de passe hachés : ne la laisse pas dans un dossier public.
