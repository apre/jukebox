# Audio hors connexion (POC)

Écouter une playlist dans la PWA écran éteint et sans Internet, à partir de copies audio préparées par un conteneur.

Statut : proposition, rien n'est développé.

## Ce que le POC doit prouver

1. Le son continue écran éteint, y compris au passage d'un titre au suivant, sur iPhone et sur Android.
2. Une playlist gardée sur le téléphone se lit en mode avion, application fermée puis rouverte.
3. Le conteneur prépare une playlist entière sans intervention.

Si le point 1 échoue sur iPhone, la PWA ne suffit pas : on reparlera de Flutter. Le serveur, lui, resterait le même.

## Cadre

- Usage sur invitation. un feature toggle est set par l'admin sur les utilisateurs : désactivé par défaut (`OFFLINE_AUDIO` dans `config.php`)
- Aucun fichier n'est accessible à un visiteur ou à un autre compte, même si la playlist est publique.


Hors POC : autres comptes, quotas, choix de la qualité, conversion en MP3, cookies ou compte YouTube, notifications.

## Parcours

1. Sur une playlist, « Garder hors connexion » demande l'audio de tous les titres.
2. La page affiche l'avancement : en attente, en cours, prêt, échec. « Réessayer » relance les échecs.
3. Dès qu'un titre est prêt, la PWA le copie sur le téléphone. La page doit rester ouverte pendant ces copies. Interrompues, elles reprennent à la visite suivante.
4. La page « Mes titres hors connexion » lit ces copies, avec ou sans Internet. Sans Internet, la page « Hors connexion » y mène.
5. « Tout effacer » retire les copies du téléphone.

Le lecteur YouTube actuel ne change pas.

## Architecture

```
PWA ── demande ──> Backend PHP ──> table audio_files <── lue par ── Conteneur
PWA <── audio ──── Backend PHP <── database/audio/ <── écrit par ── (yt-dlp)
```

Le backend ne lance jamais le conteneur : il écrit une ligne en base, le conteneur la lit. Un PHP exposé sur le web n'a donc pas besoin d'accéder à Docker.

### Table `audio_files` (migration 0006)

- Une ligne par vidéo, partagée entre les playlists qui la contiennent.
- elle contient le uuidv7 du fichier audio qui sera créé par le container de download. 
- le containier de download enregistre ce fichier ({uuid}.extention)
- contient le user_id pour pas que audio.php envoie le fichier d'un autre utilisateur

| Colonne | Rôle |
| --- | --- |
| `yt_code` | Identifiant YouTube, clé primaire |
| `status` | `pending`, `working`, `ready` ou `failed` |
| `error` | Dernière erreur, courte |
| `size` | Taille en octets, une fois prêt |
| `updated_at` | Date du dernier changement, en secondes |

### Backend

| Fichier | Rôle |
| --- | --- |
| `tr_offline.php` | POST, JSON. `queue` : demande les titres d'une playlist. `status` : état de chacun |
| `audio.php` | GET. Envoie le fichier d'une piste, avec reprise partielle (`Range`) |

Les deux vérifient : option activée, administrateur, propriétaire de la playlist. Sinon 404. Les fichiers sont dans `database/audio/`, déjà interdit d'accès HTTP et à ajouter à `.gitignore`.

pas de database partagbe. le container de download peu accéder par api a la liste des fichiers a downlodad par contre. 

le fichier téléchargé sera chiffré (end to end). clé de chiffrement , modèle a définir.  j'aime bien idée zéro trust mais sinon clé stoqué en base. à rafiner.  le client pwa sait déchiffrer. il stoque les fichies dans son cache. lecture écran éteint. 

bouton "offline" pour trigger la demande de download

### Conteneur

- Image : PHP en ligne de commande, `yt-dlp`, `ffmpeg` et Node, que `yt-dlp` utilise pour YouTube.
- `bin/audio-worker.php` prend un titre à la fois, télécharge l'audio en M4A (sans conversion), puis note `ready` ou `failed`.
- Le fichier est écrit sous un nom temporaire, puis renommé : un fichier incomplet n'est jamais servi.
- Un titre resté `working` plus de 15 minutes retourne dans la file.
- Limites : 50 Mo et 10 minutes de téléchargement par titre, une pause entre deux titres.
- Un fichier qui n'est plus dans aucune playlist est supprimé.
- Le code est monté en lecture seule, seul `database/` est modifiable. Lancé avec l'utilisateur courant, pas root.
- Commande : `make audio-worker`.

### PWA

- `lecteur.html` : page autonome, gardée par le service worker, avec une balise `<audio>` et les commandes de l'écran verrouillé.
- Fichiers audio dans la Cache API ; titres et ordre des playlists dans `localStorage`.
- Le titre suivant est préparé à l'avance, pour enchaîner sans attendre quand l'écran est éteint.
- Le stockage persistant est demandé au navigateur, qui peut le refuser.

## Limites connues

- **Hébergement** : il faut Docker et, avec SQLite, la même machine que le site. Un hébergement PHP mutualisé ne convient pas.
- **Blocages** : YouTube peut refuser les téléchargements, surtout depuis un serveur hébergé. `yt-dlp` doit être mis à jour souvent, en reconstruisant l'image.
- **Place** : environ 4 Mo par titre. iOS peut effacer les copies s'il manque d'espace : elles sont alors à retélécharger.
- **Téléphone partagé** : les copies restent après une déconnexion, jusqu'à « Tout effacer ».

## Vérifications

- **Automatiques, sans réseau** : droits d'accès, file d'attente, `Range`, échec et nouvel essai, nettoyage. Un faux `yt-dlp` remplace le vrai.
- **À la main** : un vrai téléchargement avec une vidéo sous licence libre, puis la lecture hors connexion dans Chromium.
- **Sur téléphone, par toi** : écran éteint pendant trois titres, puis mode avion. Android est possible par câble USB ; l'iPhone demande le site en HTTPS.

## Étapes

1. Table, conteneur et téléchargement d'un titre.
2. Accès protégé et bouton « Garder hors connexion ».
3. Lecteur hors connexion, puis essais sur téléphone.

## À décider

| Question | Proposition |
| --- | --- |
| Comment essayer sur iPhone ? | Un tunnel HTTPS temporaire vers ton ordinateur, ou Android seulement au début |
| Effacer les copies à la déconnexion ? | Non : un bouton suffit pour un usage personnel |
