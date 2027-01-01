# Architecture

Le site, le conteneur qui prépare l’audio hors connexion, et ce qui circule entre eux.

L’audio hors connexion se construit par étapes. **En place : les tables, `worker.php` et le conteneur.** En pointillés dans les schémas : l’activation par compte, le bouton « Offline » et la lecture sur le téléphone. Aucune page ne permet donc encore de demander un titre.

## Vue d’ensemble

```mermaid
flowchart LR
    tel["Téléphone ou navigateur"]

    subgraph site["Site (PHP)"]
        pages["Pages<br/>index.php, tr_*.php…"]
        worker["worker.php"]
        base[("SQLite ou MariaDB")]
        fichiers[("database/audio<br/>fichiers chiffrés")]
    end

    subgraph conteneur["Conteneur audio (Node)"]
        boucle["worker.mjs"]
        ytdlp["yt-dlp + ffmpeg"]
        secret[("Secret<br/>volume Docker")]
    end

    youtube["YouTube"]

    tel -->|pages, playlists| pages
    pages --> base
    tel -.->|demande un titre, copie le fichier| pages
    boucle -->|"HTTPS + jeton<br/>réserver, déposer"| worker
    worker --> base
    worker --> fichiers
    boucle --> ytdlp --> youtube
    secret --> boucle
```

- **Le conteneur appelle le site, jamais l’inverse.** Il n’ouvre aucun port et n’accède ni à la base ni aux fichiers. Il peut tourner sur la machine du site ou chez toi, derrière une box.
- **Il ne connaît qu’une adresse : `JUKEBOX_URL`, celle du site.** Le site n’a pas à savoir où il se trouve.
- **Le site ne voit jamais l’audio en clair** et n’a aucune clé qui permette de le lire.

## Préparation d’un titre

```mermaid
sequenceDiagram
    participant C as Conteneur
    participant S as worker.php
    participant Y as YouTube

    loop toutes les 5 à 15 s, ou 30 s si la file est vide
        C->>S: claim
        Note over S: ménage, puis réserve<br/>le plus ancien titre en attente
        S-->>C: id, compte, vidéo
        C->>Y: yt-dlp
        Y-->>C: audio M4A, gardé en mémoire
        Note over C: chiffre avec la clé du compte,<br/>efface l’audio en clair
        alt réussi
            C->>S: upload (fichier chiffré)
            Note over S: vérifie, puis met en place
        else échec
            C->>S: fail (raison, nouvel essai ?)
        end
    end
```

```mermaid
stateDiagram-v2
    [*] --> pending: titre demandé
    pending --> working: claim
    working --> ready: fichier reçu en entier
    working --> pending: erreur passagère, ou 15 min sans nouvelle
    working --> failed: erreur définitive, ou 3e essai raté
```

- Deux conteneurs ne reçoivent jamais le même titre : la réservation vérifie qu’il est encore `pending`.
- Si YouTube bloque les téléchargements, toute la file attend 30 minutes.
- `claim` fait aussi le ménage : réservations expirées, titres retirés de toutes les playlists du compte, fichiers abandonnés. Il n’y a pas de tâche cron à prévoir sur le site.

## Chiffrement

```mermaid
flowchart LR
    secret["Secret du conteneur<br/>32 octets"] -->|"HKDF + numéro du compte"| cle["Clé du compte<br/>AES-256"]
    cle -->|AES-GCM| fichier["{uuid}.jbx"]
    publique["Clé publique de l’appareil<br/>RSA-OAEP 3072"] --> enveloppe["Clé du compte,<br/>chiffrée pour l’appareil"]
    cle --> enveloppe
    enveloppe -.->|clé privée de l’appareil| lecture["Lecture sur le téléphone"]
    fichier -.-> lecture
```

- La clé d’un compte est recalculée à chaque fois, jamais stockée. Le mot de passe n’intervient pas : le changer ne touche à aucun fichier.
- Chaque fichier est lié à son identifiant et à sa vidéo. Abîmé ou échangé avec un autre, il est refusé.
- Le format est décrit dans `assets/jbx.js`, commun au conteneur et au téléphone. C’est pour partager ce code que le conteneur est en Node ; `yt-dlp` a de toute façon besoin de Node pour YouTube.
- Le site garde l’empreinte du premier secret reçu, et répond 409 si elle change.

Limites : qui contrôle le conteneur lit l’audio, et qui contrôle le site pendant qu’il tourne peut ajouter un faux appareil à un compte.

## Fichiers et tables

| Élément | Rôle |
| --- | --- |
| `worker.php` | API du conteneur : `claim`, `upload`, `fail`, `devices`, `device`. Jeton obligatoire, sans session |
| `audio_files.php` | File d’attente et dossier des fichiers chiffrés |
| `worker/worker.mjs` | Boucle du conteneur |
| `worker/download.mjs` | `yt-dlp` : options, délai, traduction des erreurs |
| `worker/keys.mjs` | Secret et clés |
| `assets/jbx.js` | Chiffrement et déchiffrement d’un fichier |
| `audio_files` (table) | Un titre par compte : état, essais, erreur, taille |
| `audio_devices` (table) | Un appareil par ligne : clé publique, et clé du compte chiffrée pour lui |
| `users.offline_audio` | Autorisation par compte, pas encore utilisée |

## Installer le conteneur

Il faut Docker et une copie du dépôt sur la machine du conteneur.

1. Crée un jeton avec `openssl rand -hex 32` et mets-le dans le `config.php` du site, à `AUDIO_WORKER_TOKEN`.
2. Règle PHP pour accepter 52 Mo par envoi : `post_max_size`, et `LimitRequestBody` ou l’équivalent du serveur web. `make run` le fait déjà.
3. Démarre le conteneur :

```bash
# Sur la machine du site : le jeton est lu dans config.php
make audio-worker JUKEBOX_URL=http://localhost:8000

# Ailleurs : le site doit être en HTTPS
AUDIO_WORKER_TOKEN=… make audio-worker JUKEBOX_URL=https://jukebox.example.com
```

`docker logs -f jukebox-audio-worker` montre son activité, `make audio-worker-stop` l’arrête. Relance `make audio-worker` de temps en temps : il reprend la dernière version de `yt-dlp`, que YouTube oblige à suivre de près.

**Avec cron**, à la place du conteneur permanent : `make audio-worker-once` vide la file puis s’arrête. Espace les lancements d’au moins 30 minutes, pour ne pas insister quand YouTube bloque. Un nouvel appareil attend alors le lancement suivant.

| Variable du conteneur | Rôle |
| --- | --- |
| `JUKEBOX_URL` | Adresse du site, en HTTPS sauf pour `localhost` |
| `AUDIO_WORKER_TOKEN` | Le même jeton que le site |
| `WORKER_PAUSE` | Pause minimale entre deux titres, 5 secondes par défaut ; le maximum est le triple |

### Sauvegarder le secret

Sans lui, tous les fichiers sont à préparer de nouveau. Il est dans le volume `jukebox-audio-secret` :

```bash
docker cp jukebox-audio-worker:/data/secret ./secret-audio   # à garder hors du site
```

S’il est perdu, le conteneur en crée un autre, que le site refuse. `bin/admin audio:reset` accepte le nouveau, supprime les fichiers et remet tous les titres en attente.
