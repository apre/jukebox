# Conteneur de l’audio hors connexion. À construire depuis la racine du dépôt :
#   make audio-worker
FROM node:24-trixie-slim

RUN apt-get update \
  && apt-get install -y --no-install-recommends ca-certificates ffmpeg python3 python3-venv \
  && rm -rf /var/lib/apt/lists/* \
  && python3 -m venv /opt/yt-dlp \
  && mkdir -m 700 /data /work && chown node:node /data /work

# YouTube change souvent : make audio-worker passe la date du jour, pour reprendre la
# dernière version de yt-dlp une fois par jour au plus.
ARG YTDLP_DATE=
RUN echo "yt-dlp du $YTDLP_DATE" && /opt/yt-dlp/bin/pip install --no-cache-dir --upgrade 'yt-dlp[default]'

ENV PATH=/opt/yt-dlp/bin:$PATH
WORKDIR /app
COPY assets/jbx.js assets/
COPY worker/*.mjs worker/

USER node
# Le secret : à sauvegarder. /work reçoit l’audio en clair : toujours un tmpfs.
VOLUME /data
ENTRYPOINT ["node", "worker/worker.mjs"]
