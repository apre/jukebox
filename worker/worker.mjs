// Conteneur de l’audio hors connexion : réserve un titre sur le site (worker.php), le
// télécharge, le chiffre, le dépose, puis recommence.
//
//   node worker/worker.mjs          tourne sans fin
//   node worker/worker.mjs --once   vide la file puis s’arrête, pour cron

import { mkdtemp, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { encryptTrack } from '../assets/jbx.js';
import { download, DownloadError } from './download.mjs';
import { accountKey, loadSecret, secretId, wrapAccountKey } from './keys.mjs';

const EMPTY_QUEUE_PAUSE = 30;
const DEVICES_PAUSE = 10;
const BLOCKED_PAUSE = 30 * 60;

/** Réponse du site autre que celle attendue. */
class SiteError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}

function log(message) {
  console.log(new Date().toISOString() + ' ' + message);
}

function readSettings(env) {
  const token = env.AUDIO_WORKER_TOKEN;
  if (!token) {
    throw new Error('AUDIO_WORKER_TOKEN manque : même valeur que dans le config.php du site.');
  }
  const url = new URL((env.JUKEBOX_URL || '').replace(/\/*$/, '/'));
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
  if (url.protocol !== 'https:' && !(url.protocol === 'http:' && local)) {
    throw new Error('JUKEBOX_URL doit être en https (http seulement pour localhost).');
  }
  const pause = Number(env.WORKER_PAUSE || 5);
  if (!(pause >= 0)) {
    throw new Error('WORKER_PAUSE doit être un nombre de secondes.');
  }
  return {
    token,
    url: new URL('worker.php', url),
    pause,
    secretFile: env.SECRET_FILE || '/data/secret',
    workDirectory: env.WORK_DIRECTORY || '/work',
  };
}

const stopping = new AbortController();
for (const name of ['SIGTERM', 'SIGINT']) {
  process.once(name, () => stopping.abort());
}

/** Attend, sauf si l’arrêt est demandé. */
function sleep(seconds) {
  return delay(seconds * 1000, undefined, { signal: stopping.signal }).catch(() => {});
}

let settings;
let secret;

/** Appelle worker.php ; renvoie le JSON d’une réponse 200, ou null pour une 204. */
async function call(action, id = null, body = undefined) {
  const url = new URL(settings.url);
  url.searchParams.set('action', action);
  if (id !== null) {
    url.searchParams.set('id', id);
  }
  const headers = { 'X-Worker-Token': settings.token, 'X-Worker-Key-Id': secretId(secret) };
  if (body instanceof Uint8Array) {
    headers['Content-Type'] = 'application/octet-stream';
  }
  const response = await fetch(url, {
    method: 'POST',
    headers,
    body,
    redirect: 'error', // le jeton ne suit pas une redirection
    signal: AbortSignal.timeout(action === 'upload' ? 300000 : 60000),
  });
  if (response.status === 204) {
    return null;
  }
  const text = await response.text();
  if (response.status === 200) {
    return JSON.parse(text);
  }
  throw new SiteError(response.status, response.status === 404
    ? 'Le site refuse le jeton (404) : vérifie AUDIO_WORKER_TOKEN et JUKEBOX_URL.'
    : 'Le site répond ' + response.status + ' : ' + text.slice(0, 200));
}

/** Dépose le fichier chiffré ; false si le titre n’est plus à nous. */
async function upload(id, file) {
  try {
    await call('upload', id, file);
    return true;
  } catch (error) {
    if (error.status === 409) {
      log(error.message);
      return false;
    }
    log('Dépôt impossible. ' + error.message);
    // Le fichier respecte déjà la limite du site : 413 vient d’un réglage de l’hébergeur.
    throw error.status === 413 ? new DownloadError('upload', false) : new DownloadError('network', true);
  }
}

/** Prépare un titre réservé. Renvoie le code de l’erreur, ou null. */
async function prepare(title) {
  log('Titre ' + title.id + ' : vidéo ' + title.yt_code);
  let directory = null;
  try {
    directory = await mkdtemp(join(settings.workDirectory, 'titre-'));
    const audio = await download(title.yt_code, directory, { signal: stopping.signal, log: (text) => console.log(text) });
    const file = await encryptTrack(await accountKey(secret, title.user_id), title.id, title.yt_code, audio);
    if (await upload(title.id, file)) {
      log('Titre ' + title.id + ' : prêt, ' + file.length + ' octets');
    }
    return null;
  } catch (error) {
    if (!(error instanceof DownloadError)) {
      log('Erreur inattendue. ' + error.message);
    }
    const { code, retry } = error instanceof DownloadError ? error : new DownloadError('unknown', true);
    log('Titre ' + title.id + ' : échec, ' + code);
    // Si cet appel échoue aussi, le site reprendra le titre après 15 minutes.
    await call('fail', title.id, new URLSearchParams({ error: code, retry: retry ? '1' : '0' }))
      .catch((failure) => log(failure.message));
    return code;
  } finally {
    if (directory) {
      await rm(directory, { recursive: true, force: true });
    }
  }
}

const refusedDevices = new Set();

/** Donne la clé de leur compte aux nouveaux appareils. */
async function serveDevices() {
  for (const device of await call('devices')) {
    if (refusedDevices.has(device.id)) {
      continue;
    }
    let wrapped;
    try {
      wrapped = await wrapAccountKey(secret, device.user_id, device.public_key);
    } catch (error) {
      // Signalé une fois : sa clé publique ne changera pas.
      refusedDevices.add(device.id);
      log('Appareil ' + device.id + ' ignoré. ' + error.message);
      continue;
    }
    try {
      await call('device', device.id, new URLSearchParams({ wrapped_key: wrapped }));
      log('Appareil ' + device.id + ' : clé déposée');
    } catch (error) {
      // 409 : appareil supprimé, ou servi par un autre conteneur.
      if (error.status !== 409) {
        throw error;
      }
    }
  }
}

/** Pause entre deux titres, irrégulière : de 5 à 15 secondes par défaut. */
function pauseBetweenTitles() {
  return sleep(settings.pause * (1 + 2 * Math.random()));
}

async function runOnce() {
  await serveDevices();
  while (!stopping.signal.aborted) {
    const title = await call('claim');
    if (!title) {
      return;
    }
    if (await prepare(title) === 'blocked') {
      log('YouTube bloque les téléchargements : la suite au prochain lancement.');
      return;
    }
    await pauseBetweenTitles();
  }
}

async function titlesLoop() {
  while (!stopping.signal.aborted) {
    try {
      const title = await call('claim');
      if (!title) {
        await sleep(EMPTY_QUEUE_PAUSE);
      } else if (await prepare(title) === 'blocked') {
        log('YouTube bloque les téléchargements : pause de 30 minutes.');
        await sleep(BLOCKED_PAUSE);
      } else {
        await pauseBetweenTitles();
      }
    } catch (error) {
      log(error.message);
      await sleep(EMPTY_QUEUE_PAUSE);
    }
  }
}

/** Boucle séparée : un nouvel appareil n’attend ni un téléchargement, ni une pause. */
async function devicesLoop() {
  while (!stopping.signal.aborted) {
    try {
      await serveDevices();
    } catch (error) {
      log('Appareils : ' + error.message);
    }
    await sleep(DEVICES_PAUSE);
  }
}

try {
  settings = readSettings(process.env);
  secret = loadSecret(settings.secretFile);
  if (process.argv.includes('--once')) {
    await runOnce();
  } else {
    log('Démarré pour ' + settings.url.origin);
    await Promise.all([titlesLoop(), devicesLoop()]);
  }
} catch (error) {
  log(error.message);
  process.exitCode = 1;
}
