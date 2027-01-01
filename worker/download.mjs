// Télécharge l’audio d’une vidéo avec yt-dlp.

import { spawn } from 'node:child_process';
import { readFile, stat } from 'node:fs/promises';
import { join } from 'node:path';

const MAX_SIZE = 50 * 1024 * 1024;
const TIMEOUT = 10 * 60 * 1000;

/** code : voir AUDIO_ERRORS dans audio_files.php. retry : l’erreur peut être passagère. */
export class DownloadError extends Error {
  constructor(code, retry) {
    super(code);
    this.code = code;
    this.retry = retry;
  }
}

// La première règle qui correspond l’emporte : l’âge passe avant le blocage, car les
// deux messages commencent par « Sign in to confirm ».
const RULES = [
  [/does not pass filter/i, 'live', false],
  [/larger than max-filesize/i, 'too_large', false],
  [/confirm your age|age.restricted|inappropriate for some users/i, 'age', false],
  [/Sign in to confirm|HTTP Error 429|Too Many Requests|rate.limited|try again later/i, 'blocked', true],
  [/private video|members.only|join this channel/i, 'private', false],
  [/(in|from) your (country|location)|geo.?restrict/i, 'region', false],
  [/live event|premieres in|is not currently live/i, 'live', false],
  [/requested format is not available/i, 'format', false],
  [/video (is )?(unavailable|not available|no longer available)|has been removed|been terminated/i, 'unavailable', false],
  [/timed out|unable to connect|connection|resolve|network|HTTP Error 5\d\d/i, 'network', true],
];

/** Traduit la sortie de yt-dlp en une erreur de la liste courte. */
export function classify(output) {
  // Seulement les lignes qui expliquent l’échec : un avertissement surmonté ne compte pas.
  const reasons = output.split('\n').filter((line) => /^ERROR:|does not pass filter|larger than max-filesize/i.test(line)).join('\n');
  for (const [pattern, code, retry] of RULES) {
    if (pattern.test(reasons)) {
      return new DownloadError(code, retry);
    }
  }
  return new DownloadError('unknown', true);
}

function commandLine(code, directory) {
  return [
    '--ignore-config',
    '--no-playlist',
    '--no-progress',
    '--no-cache-dir', // le disque est en lecture seule
    '--js-runtimes', 'node',
    '--socket-timeout', '30',
    '--match-filters', '!is_live',
    '--max-filesize', '50M',
    // yt-dlp répare ensuite le conteneur M4A avec ffmpeg, sans réencoder : Safari y tient.
    '--format', 'bestaudio[ext=m4a]',
    '--output', join(directory, 'audio.%(ext)s'),
    'https://www.youtube.com/watch?v=' + code,
  ];
}

/** Lance yt-dlp et renvoie { status, output }. Tout son groupe est arrêté en cas de délai ou d’arrêt. */
function run(program, args, directory, { timeout, signal, log }) {
  return new Promise((resolve, reject) => {
    const child = spawn(program, args, {
      cwd: directory,
      // Groupe à part : ffmpeg et Node, lancés par yt-dlp, s’arrêtent avec lui.
      detached: true,
      stdio: ['ignore', 'pipe', 'pipe'],
      // Le jeton du site n’est pas transmis.
      env: { PATH: process.env.PATH, HOME: directory, TMPDIR: directory, LANG: 'C.UTF-8' },
    });
    let output = '';
    let failure = null;
    const stop = (error) => {
      failure ??= error;
      try {
        process.kill(-child.pid, 'SIGKILL');
      } catch {
        // déjà terminé
      }
    };
    const onAbort = () => stop(new DownloadError('interrupted', true));
    const timer = setTimeout(() => stop(new DownloadError('timeout', true)), timeout);
    for (const stream of [child.stdout, child.stderr]) {
      stream.setEncoding('utf8');
      stream.on('data', (text) => {
        output = (output + text).slice(-100000);
        log(text.trimEnd());
      });
    }
    const finish = (settle) => {
      clearTimeout(timer);
      signal?.removeEventListener('abort', onAbort);
      settle();
    };
    child.on('error', (error) => finish(() => reject(error)));
    child.on('close', (status) => finish(() => (failure ? reject(failure) : resolve({ status, output }))));
    if (signal?.aborted) {
      onAbort();
    } else {
      signal?.addEventListener('abort', onAbort);
    }
  });
}

/** Renvoie l’audio M4A en clair. directory : dossier vide, en mémoire, effacé par l’appelant. */
export async function download(code, directory, { program = 'yt-dlp', timeout = TIMEOUT, signal, log = () => {} } = {}) {
  if (!/^[A-Za-z0-9_-]{11}$/.test(code)) {
    throw new DownloadError('unavailable', false);
  }
  const { status, output } = await run(program, commandLine(code, directory), directory, { timeout, signal, log });
  const path = join(directory, 'audio.m4a');
  // Un direct ou un fichier trop lourd est ignoré par yt-dlp sans code d’erreur.
  const size = status === 0 ? await stat(path).then((file) => file.size, () => 0) : 0;
  if (size === 0) {
    throw classify(output);
  }
  if (size > MAX_SIZE) {
    throw new DownloadError('too_large', false);
  }
  return readFile(path);
}
