# Audio hors connexion (POC)

Écouter une playlist dans la PWA écran éteint et sans Internet, à partir de copies audio préparées par un conteneur.

Statut : étape 1 développée, selon un autre modèle que celui décrit ici.

> **Changé le 2027-01-01 : plus de conteneur ni de `yt-dlp`.** Chaque utilisateur envoie ses propres fichiers audio avec `bin/jb`, qui les chiffre sur son ordinateur. Le site ne sait pas d'où ils viennent. Sont remplacées par [l'architecture](../docs/architecture.md) et [la spécification de l'API](../docs/api.md) : les parties « Architecture », « Chiffrement » (sauf le format `.jbx`), « Téléchargement », « Tables » et `worker.php`. Restent valables : « PWA », le bouton « Offline », la lecture sur le téléphone et les étapes 2 à 4.

## Ce que le POC doit prouver

1. Le son continue écran éteint, y compris au passage d'un titre au suivant, sur iPhone et sur Android, **avec des fichiers déchiffrés sur le téléphone**.
2. Une playlist gardée sur le téléphone se lit en mode avion, application fermée puis rouverte.
3. Le conteneur prépare une playlist entière sans intervention.

Si le point 1 échoue sur iPhone, la PWA ne suffit pas : on reparlera de Flutter. Le serveur et le conteneur, eux, resteraient les mêmes.

## Cadre

- Usage sur invitation, avec deux verrous, fermés par défaut :
  - `OFFLINE_AUDIO` dans `config.php` ouvre la fonction sur le site ;
  - l'admin l'active ensuite compte par compte, dans `admin.php`.
- Aucun fichier n'est accessible à un visiteur ou à un autre compte, même si la playlist est publique.
- Le serveur web ne voit jamais l'audio en clair et ne stocke rien qui suffise à le déchiffrer.

Hors POC : quotas, choix de la qualité, conversion en MP3, cookies ou compte YouTube, notifications, partage d'un fichier entre comptes, stockage S3.

## Parcours

1. La première fois sur un appareil, « Offline » l'enregistre tout seul. Il n'y a rien à saisir.
2. Sur une playlist, « Offline » demande l'audio de tous les titres que le site n'a pas encore.
3. La page affiche l'avancement : en attente, en cours, prêt, sur le téléphone, échec. « Réessayer » relance les échecs.
4. Dès qu'un titre est prêt, la PWA le copie sur le téléphone. La page doit rester ouverte pendant ces copies. Interrompues, elles reprennent à la visite suivante.
5. La page « Mes titres hors connexion » lit ces copies, avec ou sans Internet. Sans Internet, la page « Hors connexion » y mène.
6. « Tout effacer » retire les copies et la clé du téléphone. Celles du site restent, pour les autres appareils.

Le lecteur YouTube actuel ne change pas.

## Architecture

```
                     clé publique, demande
PWA (sa clé)     ─────────────────────────> Site PHP <──── worker.php (HTTPS) ──── Conteneur
       ^                                       │            réserver, déposer       yt-dlp,
       └────────── fichier chiffré ────────────┘                                    chiffrement
```

- **Le conteneur appelle le site, jamais l'inverse.** Il n'a accès ni à la base, ni aux fichiers du site, et n'ouvre aucun port. Il peut donc tourner sur la machine du site ou ailleurs, avec le même code.
- **Le site garde un fichier chiffré par titre et par compte.** Chaque appareil du compte vient le copier, sans nouveau téléchargement depuis YouTube. Le fichier est supprimé quand le titre n'est plus dans aucune playlist du compte.

### Deux installations

| | Pi | Julien |
| --- | --- | --- |
| Site PHP | Sur le Pi | Chez un hébergeur |
| Conteneur | Sur le même Pi | Sur une autre machine, chez Julien par exemple |
| `JUKEBOX_URL` | `http://localhost:…`, conteneur lancé avec le réseau de l'hôte | Adresse publique du site, en HTTPS |
| Docker sur la machine du site | Oui | Non |
| Secret du conteneur | Sur le Pi, dans un volume Docker que PHP ne lit pas. Le vol de la carte SD est un risque accepté | Jamais chez l'hébergeur |

- Chaque site a son conteneur et son jeton.
- Même sur le Pi, le conteneur passe par `worker.php` : il n'y a qu'un seul chemin à écrire et à tester. PHP n'a accès ni à Docker, ni aux fichiers du conteneur.
- L'image est construite pour `arm64` (Pi, avec un système 64 bits) et `amd64`.
- Le téléphone exige HTTPS dans les deux cas, donc un nom de domaine et un certificat pour le Pi aussi.

## Chiffrement

### Modèle retenu : le conteneur garde la clé

**Le mot de passe ne sert pas au chiffrement.** Qu'il soit changé par l'utilisateur, changé par l'admin ou perdu, aucun fichier n'est rechiffré et aucun appareil n'est à reconfigurer.

1. **Secret du conteneur.** À son premier démarrage, le conteneur tire un secret de 32 octets et le garde dans son volume. Il ne l'envoie jamais.
2. **Clé du compte.** Le conteneur la calcule à partir du secret et du numéro du compte (HKDF, SHA-256). C'est une clé AES-256, toujours la même pour un compte : il n'y a rien à stocker.
3. **Nouvel appareil.** La PWA crée une paire de clés RSA-OAEP 3072 bits et envoie la clé publique au site. Le conteneur chiffre la clé du compte pour cet appareil et la dépose sur le site. La PWA la déchiffre et la garde **non extractible** dans IndexedDB : le JavaScript de la page peut s'en servir, pas la lire.
4. **Titre.** Le conteneur chiffre l'audio avec la clé du compte. Le même fichier sert à tous les appareils du compte, présents et futurs.
5. **Lecture.** La PWA garde le fichier chiffré en cache et le déchiffre en mémoire.

| Situation | Effet |
| --- | --- |
| Mot de passe changé ou perdu | Aucun |
| Téléphone changé, application supprimée, clé effacée par iOS | L'appareil s'enregistre de nouveau tout seul, puis recopie les fichiers du site |
| Conteneur arrêté | Un nouvel appareil attend. Les autres continuent |
| Secret du conteneur perdu | Tout est à préparer de nouveau. Il faut donc le sauvegarder |

**Secret perdu ou remplacé.** Le conteneur envoie à chaque appel une empreinte de son secret (`X-Worker-Key-Id`). Le site garde la première reçue dans `app_settings` et répond 409 si elle change : deux clés ne se mélangent pas. `bin/admin audio-reset` accepte la nouvelle, supprime les fichiers, remet les titres en attente et fait redemander leur clé aux appareils.

### Modèles écartés

| Modèle | Pourquoi |
| --- | --- |
| Clé chiffrée par le mot de passe, avec clé master | Mot de passe à saisir sur chaque appareil, et récupération à la main s'il est perdu |
| Code de secours aléatoire | Un code à conserver |
| Passkey | Dépend du navigateur, et se synchronise mal entre iPhone et Android |
| Clé en base | Une copie du site donne les fichiers et les clés |

### Ce que cela protège, et ce que cela ne protège pas

| Situation | Protégé ? |
| --- | --- |
| Vol de la base, des fichiers ou d'une sauvegarde du site | Oui, tant que le secret du conteneur n'est pas dedans |
| Hébergeur qui lit le disque (Julien) | Oui |
| Vol de la carte SD du Pi | Non : risque accepté |
| Mot de passe volé | Non : il permet d'ajouter un appareil au compte |
| Jeton du conteneur volé | En partie : il montre les vidéos demandées et permet de déposer de faux fichiers, pas de lire les autres |
| Liste des vidéos demandées | Non : le site en a besoin |
| Site piraté pendant qu'il tourne | Non : il peut ajouter un faux appareil à un compte, ou modifier le JavaScript |
| Conteneur piraté | Non : il a le secret et voit l'audio en clair |
| Téléphone déverrouillé dans d'autres mains | Non : l'application sait lire ses copies |

C'est un chiffrement de bout en bout **du conteneur au téléphone**, pas un zéro trust complet.

### Format du fichier `{uuid}.jbx`

| Octets | Contenu |
| --- | --- |
| 4 | `JBX1`, version du format |
| 12 | Vecteur d'initialisation, aléatoire |
| reste | Audio M4A chiffré en AES-256-GCM, suivi du code d'authentification (16 octets) |

- Données authentifiées (AAD) : `JBX1|{uuid}|{yt_code}`. L'`uuid` et le vecteur sont nouveaux à chaque préparation. Un fichier abîmé ou échangé avec un autre est refusé, et la PWA le copie de nouveau.
- Le conteneur (Node) et la PWA utilisent la même API, WebCrypto, et le même fichier `assets/jbx.js`. Aucune bibliothèque de chiffrement à ajouter.
- GCM se vérifie sur le fichier entier : la PWA le télécharge et le déchiffre d'un bloc. `Range` ne sert donc à rien.
- WebCrypto exige HTTPS, ou `localhost`.

## Téléchargement

### Vie d'un titre

```
pending ──> working ──> ready
   ^           │
   └───────────┴──> failed
```

| Passage | Déclencheur |
| --- | --- |
| → `pending` | « Offline » ou « Réessayer » |
| `pending` → `working` | Le conteneur réserve le titre ; `attempts` augmente de 1 |
| `working` → `ready` | Fichier chiffré reçu en entier |
| `working` → `pending` | Erreur passagère, ou 15 minutes sans nouvelle |
| `working` → `failed` | Erreur définitive, ou troisième essai raté |

« Sur le téléphone » n'est pas un état en base : chaque appareil regarde son propre cache. Une copie disparue est reprise sur le site, sans repasser par YouTube.

### API du conteneur : `worker.php`

Uniquement en POST, sans session. Le jeton `AUDIO_WORKER_TOKEN` (32 octets aléatoires, dans `config.php`) est envoyé dans l'en-tête `X-Worker-Token` et comparé avec `hash_equals`. Jeton absent de la configuration ou faux : 404.

| Appel | Envoi | Réponse |
| --- | --- | --- |
| `?action=devices` | rien | 200 : appareils sans clé, avec `id`, `user_id` et `public_key` |
| `?action=device&id=…` | clé du compte, chiffrée pour l'appareil | 204 |
| `?action=claim` | rien | 200 : `id`, `user_id`, `yt_code`. 204 : rien à faire |
| `?action=upload&id=…` | fichier chiffré, en corps brut | 204 |
| `?action=fail&id=…` | `error`, `retry` (0 ou 1) | 204 |

- `claim` réserve un seul titre, le plus ancien. L'`UPDATE` vérifie que le titre est toujours `pending` : deux conteneurs ne reçoivent pas le même.
- `upload` écrit dans `{uuid}.part`, vérifie la taille et l'en-tête `JBX1`, puis renomme : un fichier incomplet n'est jamais servi. Au-delà de 51 Mo : 413.
- `upload` et `fail` répondent 409 si le titre n'est plus `working`. Le conteneur passe alors au suivant.
- `claim` fait aussi le ménage : réservations expirées, titres absents de toutes les playlists du compte, fichiers sans ligne en base. Aucune tâche cron à prévoir.
- L'hébergeur peut limiter la taille des envois (`post_max_size`, `LimitRequestBody`) : à régler à 51 Mo au moins.

### Conteneur

- Image : Node, `yt-dlp` et `ffmpeg`. Pas de PHP. Node sert au programme et à `yt-dlp`, qui en a besoin pour YouTube.
- `worker/worker.mjs` répète : réserver, télécharger, chiffrer, déposer, effacer, attendre de 5 à 15 secondes. File vide : nouvel appel après 30 secondes.
- Une boucle séparée traite les nouveaux appareils toutes les 10 secondes : ils n'attendent ni un téléchargement, ni une pause.
- Réglages : `JUKEBOX_URL` (HTTPS obligatoire, sauf `localhost`) et `AUDIO_WORKER_TOKEN`.
- `yt_code` est vérifié (`^[A-Za-z0-9_-]{11}$`), puis passé dans une URL complète, sans shell.
- Options de `yt-dlp` : meilleur audio M4A, `--no-playlist`, `--max-filesize 50M`, direct refusé, Node comme moteur JavaScript. `ffmpeg` répare le conteneur M4A, sans réencoder : sinon Safari peut refuser le fichier.
- 10 minutes au plus par titre, puis le processus est arrêté.
- L'audio en clair n'existe que dans un `tmpfs` (en mémoire), effacé après chaque titre, même en cas d'échec.
- Lancé sans root, système de fichiers en lecture seule. Un seul volume, pour le secret, lisible par le conteneur uniquement et à sauvegarder.
- Commande : `make audio-worker`.

| Erreur | Suite |
| --- | --- |
| Vidéo supprimée, privée, limitée par âge ou par pays, direct, pas d'audio M4A, trop lourde | `failed` tout de suite, avec la raison |
| Réseau, délai dépassé | Nouvel essai, 3 au plus |
| Blocage par YouTube (« Sign in to confirm », 429) | Nouvel essai, et pause de 30 minutes pour toute la file |

Le message affiché à l'utilisateur vient d'une liste courte. La sortie complète de `yt-dlp` reste dans les journaux du conteneur.

## Site

### Tables (migration 0006, SQLite et MariaDB)

`users` reçoit une colonne `offline_audio`, à 0 par défaut. Elle n'est pas dans `user_settings`, que chacun peut modifier pour soi.

`audio_devices`, une ligne par appareil :

| Colonne | Rôle |
| --- | --- |
| `id` | UUIDv7, clé primaire |
| `fk_user` | Propriétaire. Compte supprimé : appareils supprimés |
| `public_key` | Clé publique RSA, format SPKI en base64 |
| `wrapped_key` | Clé du compte, chiffrée pour cet appareil. Vide tant que le conteneur n'a pas répondu |
| `created_at` | Date d'ajout, en secondes |

`audio_files`, une ligne par titre et par compte :

| Colonne | Rôle |
| --- | --- |
| `id` | UUIDv7, clé primaire et nom du fichier (`{uuid}.jbx`) |
| `fk_user` | Seul compte auquel `audio.php` envoie le fichier |
| `yt_code` | Identifiant YouTube. Unique par compte, même si le titre est dans plusieurs playlists |
| `status` | `pending`, `working`, `ready` ou `failed` |
| `attempts` | Nombre d'essais |
| `error` | Dernière erreur, courte |
| `size` | Taille en octets, une fois prêt |
| `updated_at` | Date du dernier changement, en secondes |

### Pages

| Fichier | Rôle |
| --- | --- |
| `tr_offline.php` | POST, JSON, avec CSRF. `device` : enregistre une clé publique, ou renvoie la clé chiffrée de l'appareil. `forget` : supprime l'appareil. `queue` : demande des titres d'une playlist. `status` : état de chacun. |
| `audio.php?id=…` | GET. Envoie un fichier chiffré `ready`, en entier, avec `Cache-Control: no-store` |
| `worker.php` | API du conteneur, décrite plus haut |

- `tr_offline.php` et `audio.php` vérifient : fonction ouverte sur le site, compte connecté et autorisé, appareil ou fichier à ce compte. `queue` et `status` vérifient en plus que la playlist lui appartient. Sinon 404.
- `queue` n'accepte que des titres présents dans la playlist.
- Les fichiers sont dans `database/audio/`, déjà interdit d'accès HTTP et à ajouter à `.gitignore`.
- Ce dossier est sur le disque du site. Un stockage compatible S3 pourra le remplacer plus tard : les fichiers y seraient déjà chiffrés. Pour que ce soit simple, seules quelques fonctions (écrire, envoyer, supprimer) touchent à ce dossier.

## PWA

- `lecteur.html` : page autonome, gardée par le service worker avec ses scripts, une balise `<audio>` et les commandes de l'écran verrouillé (Media Session).
- Fichiers chiffrés dans la Cache API. Clés, titres et ordre des playlists dans IndexedDB : `localStorage` ne sait pas stocker une clé non extractible.
- Lecture : fichier chiffré → déchiffrement en mémoire → URL `blob:` → `<audio>`.
- **Le titre suivant est déchiffré dès le début du titre en cours.** À la fin, il ne reste qu'à changer l'adresse de la même balise `<audio>`, sans rien attendre écran éteint. L'URL du titre terminé est ensuite libérée.
- Le stockage persistant est demandé au navigateur, qui peut le refuser.
- `sw.js` est à adapter : il supprime aujourd'hui tout cache `jukebox-*` autre que le sien, et affiche `offline.html` pour toute page hors ligne, donc aussi à la place de `lecteur.html`. Le cache audio s'appellera `audio-1`.

### iPhone et Android

Un seul code pour les deux : AAC dans un fichier M4A, WebCrypto, Cache API, IndexedDB et Media Session existent des deux côtés. Les différences :

| | iPhone (Safari) | Android (Chrome) |
| --- | --- | --- |
| Installation | À la main : Partager, « Sur l'écran d'accueil » | Bouton « Installer Jukebox » |
| Stockage | Séparé entre Safari et l'application installée : garder les titres depuis l'application | Commun à Chrome et à l'application |
| Risque écran éteint | Son coupé au changement de titre | Application arrêtée par l'économie de batterie de certaines marques |
| Essai | HTTPS obligatoire | HTTPS, ou `localhost` par câble USB |

**Repli si l'iPhone coupe le son avec les URL `blob:`** : déchiffrer à la réception et garder l'audio en clair dans le cache du téléphone. Le transport et le site restent chiffrés ; seule la copie locale ne l'est plus.

## Limites connues

- **Conteneur arrêté** : si sa machine est éteinte, les titres restent en attente. Ceux déjà prêts restent disponibles.
- **Blocages** : YouTube peut refuser les téléchargements. Une connexion à domicile y est moins exposée qu'un serveur hébergé. `yt-dlp` doit être mis à jour souvent, en reconstruisant l'image.
- **Conditions de YouTube** : elles interdisent le téléchargement sans autorisation. D'où l'usage sur invitation.
- **Place** : environ 4 Mo par titre, sur le téléphone et sur le site, pour chaque compte. iOS peut effacer les copies s'il manque d'espace : elles sont alors reprises sur le site.
- **iPhone** : il faut installer la PWA sur l'écran d'accueil. Son stockage est séparé de celui de Safari.
- **Secret du conteneur perdu** : tout est à préparer de nouveau.
- **Téléphone partagé** : les copies restent après une déconnexion, jusqu'à « Tout effacer ».

## Vérifications

- **Automatiques, sans réseau**, avec un faux `yt-dlp` : droits d'accès, jeton, file d'attente, réservation expirée, essais, dépôt incomplet ou trop lourd, nettoyage.
- **Chiffrement** : aller-retour avec `assets/jbx.js`, puis refus d'un fichier modifié, d'un autre `uuid` et d'une autre clé. Ajout d'un second appareil sans refaire les fichiers. Mot de passe changé par l'utilisateur, puis par l'admin : les fichiers et les appareils restent valables. Secret du conteneur remplacé : 409, puis `audio-reset`.
- **À la main** : un vrai téléchargement avec une vidéo sous licence libre, puis la lecture hors connexion dans Chromium.
- **Sur téléphone, par toi** : écran éteint pendant trois titres, puis mode avion. Android est possible par câble USB (`localhost`) ; l'iPhone demande le site en HTTPS. L'adresse `http://…sslip.io` de `make run` ne convient pas.

## Étapes

1. Tables, `worker.php`, secret du conteneur et téléchargement d'un titre chiffré.
2. Activation par compte, enregistrement d'un appareil, bouton « Offline », copie sur le téléphone.
3. `lecteur.html` et lecture hors connexion.
4. Essai complet sur iPhone et Android : écran éteint, puis mode avion.

La lecture écran éteint n'est donc vérifiée qu'à la fin. Si elle échoue, le repli décrit dans « PWA » ou Flutter ne changent que la partie téléphone : les étapes 1 et 2 restent utiles.

## Décidé

- Une clé par compte, gardée par le conteneur. Changer ou perdre son mot de passe ne fait rien rechiffrer (2027-01-01).
- Le vol de la carte SD du Pi est un risque accepté (2027-01-01).
- Le conteneur tourne sur le Pi avec le site, ou sur une autre machine que le site pour Julien (2027-01-01).
- La PWA vise l'iPhone et Android (2027-01-01).
- Les fichiers sont stockés en local, sur le disque du site. Un S3 viendra peut-être plus tard (2027-01-01).
- La déconnexion n'efface rien sur le téléphone : ni les copies, ni la clé. Seul « Tout effacer » les retire (2027-01-01).
- Pas d'essai écran éteint préalable : il se fait à la fin, avec l'application complète (2027-01-01).
