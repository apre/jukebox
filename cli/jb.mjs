// bin/jb : associe des fichiers audio de l’utilisateur aux titres de ses playlists.
// Le fichier est chiffré ici. Le site n’en reçoit ni le nom, ni l’origine, ni la clé.

import { randomUUID } from 'node:crypto';
import { mkdirSync, readFileSync, renameSync, rmSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { createInterface } from 'node:readline/promises';
import { Writable } from 'node:stream';
import { parseArgs } from 'node:util';
import { encryptTrack } from '../assets/jbx.js';
import { readAudio } from './audio.mjs';
import { accountKey, createSecret, readSecret, secretId, wrapAccountKey } from './keys.mjs';

const HELP = `Usage : jb <commande>

  login <site> <e-mail>     Connecte cet ordinateur à ton compte
  logout                    Le déconnecte ; ton secret est conservé
  list                      Titres demandés hors connexion, et leur état
  upload <id> <fichier>     Chiffre un fichier MP3 ou M4A et l’associe à un titre
  devices                   Téléphones en attente d’autorisation
  devices <id>              Autorise un téléphone à lire tes fichiers
  reset                     Secret perdu : supprime tes fichiers du site pour recommencer

Options
  --all       list : tous les titres de tes playlists
  --json      list : sortie JSON, pour les scripts
  --replace   upload : remplace le fichier déjà associé
  --stdin     login : lit le mot de passe sur l’entrée standard
  --yes       reset : ne demande pas de confirmation
`;

const directory = join(process.env.XDG_CONFIG_HOME || join(homedir(), '.config'), 'jukebox');
const loginFile = join(directory, 'login.json');

/** Réponse du site autre que celle attendue. */
class SiteError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}

/** Titres et messages viennent d’ailleurs : retire de quoi piloter le terminal. */
function clean(text) {
  return String(text).replace(/[\p{Cc}\u202a-\u202e\u2066-\u2069]+/gu, ' ');
}

function say(text) {
  console.log(clean(text));
}

function megabytes(size) {
  return (size / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo';
}

// --- Site ---

function siteUrl(text) {
  let url;
  try {
    url = new URL((text.includes('://') ? text : 'https://' + text).replace(/\/*$/, '/'));
  } catch {
    throw new Error('Adresse du site invalide : ' + text);
  }
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
  if (url.protocol !== 'https:' && !(url.protocol === 'http:' && local)) {
    throw new Error('L’adresse du site doit être en https (http seulement pour localhost).');
  }
  return url.origin + url.pathname;
}

/** Appelle api.php ; renvoie le JSON d’une réponse 200, ou null pour une 204. */
async function call(login, parameters, { body, headers = {} } = {}) {
  const url = new URL('api.php', login.site);
  url.search = new URLSearchParams(parameters);
  if (login.token) {
    headers['X-Jukebox-Token'] = login.token;
  }
  let response;
  try {
    // Ni le mot de passe ni le jeton ne suivent une redirection.
    response = await fetch(url, { method: 'POST', headers, body, redirect: 'error', signal: AbortSignal.timeout(600000) });
  } catch (error) {
    throw new Error('Le site ne répond pas : ' + (error.cause?.message || error.message));
  }
  if (response.status === 204) {
    return null;
  }
  const text = await response.text();
  if (response.status === 200) {
    try {
      return JSON.parse(text);
    } catch {
      throw new Error('Réponse inattendue : est-ce bien l’adresse d’un Jukebox ?');
    }
  }
  const isPlain = response.headers.get('content-type')?.startsWith('text/plain');
  throw new SiteError(response.status, isPlain && text ? text : 'Le site répond ' + response.status + '.');
}

// --- Connexion et secret ---

function readLogin() {
  try {
    return JSON.parse(readFileSync(loginFile, 'utf8'));
  } catch (error) {
    if (error.code === 'ENOENT') {
      throw new Error('Pas connecté : lance « jb login <site> <e-mail> ».');
    }
    throw error;
  }
}

function saveLogin(login) {
  const temporary = loginFile + '.' + process.pid;
  writeFileSync(temporary, JSON.stringify(login) + '\n', { mode: 0o600, flag: 'wx' });
  renameSync(temporary, loginFile);
}

function secretPath(login) {
  return join(directory, 'secret-' + login.site.replace(/^https?:\/\//, '').replace(/[^\w.-]+/g, '_') + '-' + login.user_id);
}

/** Secret du compte, créé au premier besoin. Refuse d’en utiliser un autre que celui des fichiers déjà envoyés. */
async function accountSecret(login) {
  const { key_id: known } = await call(login, { action: 'account' });
  const path = secretPath(login);
  let secret = readSecret(path);
  if (known && (!secret || secretId(secret) !== known)) {
    throw new Error('Tes fichiers sont chiffrés avec un autre secret. Copie-le depuis ton premier ordinateur vers '
      + path + '. S’il est perdu : « jb reset ».');
  }
  if (!secret) {
    secret = createSecret(path);
    say('Secret créé : ' + path);
    say('Sauvegarde ce fichier. Sans lui, tes titres seront à envoyer de nouveau.');
  }
  return secret;
}

async function readPassword(fromStdin) {
  if (fromStdin) {
    let text = '';
    for await (const chunk of process.stdin.setEncoding('utf8')) {
      text += chunk;
    }
    return text.replace(/\r?\n[^]*$/, '');
  }
  if (!process.stdin.isTTY) {
    throw new Error('Mot de passe impossible à demander sans terminal : ajoute --stdin.');
  }
  return ask('Mot de passe : ', true);
}

async function ask(question, hidden = false) {
  const output = hidden ? new Writable({ write: (chunk, encoding, done) => done() }) : process.stdout;
  const terminal = createInterface({ input: process.stdin, output, terminal: true });
  terminal.on('SIGINT', () => {
    console.log();
    process.exit(130);
  });
  if (hidden) {
    process.stdout.write(question);
  }
  const answer = await terminal.question(hidden ? '' : question);
  terminal.close();
  if (hidden) {
    console.log();
  }
  return answer;
}

// --- Commandes ---

const STATUS = { pending: 'demandé', ready: 'prêt' };

const commands = {
  async login([site, email], options) {
    const url = siteUrl(site);
    const password = await readPassword(options.stdin);
    const { token, user_id } = await call({ site: url }, { action: 'login' }, { body: new URLSearchParams({ email, password }) });
    mkdirSync(directory, { recursive: true, mode: 0o700 });
    saveLogin({ site: url, email, user_id, token });
    say('Connecté : ' + email + ' sur ' + url);
  },

  async logout() {
    const login = readLogin();
    try {
      await call(login, { action: 'logout' });
    } catch (error) {
      if (error.status !== 401) {
        say('Le site n’a pas pu être prévenu (' + error.message + '). Le jeton y expirera seul, 90 jours après sa dernière utilisation.');
      }
    }
    rmSync(loginFile);
    say('Déconnecté. Ton secret est conservé : ' + secretPath(login));
  },

  async list(args, options) {
    const login = readLogin();
    const tracks = await call(login, { action: 'tracks', all: options.all ? '1' : '0' });
    if (options.json) {
      console.log(JSON.stringify(tracks, null, 2));
      return;
    }
    if (!tracks.length) {
      say(options.all ? 'Tes playlists sont vides.' : 'Aucun titre demandé. « jb list --all » montre tous tes titres.');
    }
    const width = Math.max(2, ...tracks.map((track) => String(track.id).length));
    let playlist = null;
    for (const track of tracks) {
      if (track.playlist !== playlist) {
        playlist = track.playlist;
        console.log((track === tracks[0] ? '' : '\n') + clean(playlist));
      }
      const size = track.status === 'ready' ? megabytes(track.size) : '';
      say('  ' + String(track.id).padStart(width) + '  ' + (STATUS[track.status] ?? '-').padEnd(8) + size.padStart(8) + '  ' + track.title);
    }
    const { used, quota } = await call(login, { action: 'account' });
    console.log('\nPlace utilisée : ' + megabytes(used) + ' sur ' + megabytes(quota));
  },

  async upload([id, path], options) {
    const login = readLogin();
    const audio = await readAudio(path);
    const track = (await call(login, { action: 'tracks', all: '1' })).find((candidate) => String(candidate.id) === id);
    if (!track) {
      throw new Error('Aucun titre n° ' + id + ' dans tes playlists : voir « jb list --all ».');
    }
    if (track.status === 'ready' && !options.replace) {
      throw new Error('« ' + track.title + ' » a déjà un fichier. Ajoute --replace pour le remplacer.');
    }
    const secret = await accountSecret(login);
    const uuid = randomUUID();
    const file = await encryptTrack(await accountKey(secret, login.user_id), uuid, track.yt_code, audio);
    await call(login, { action: 'upload', id: uuid, track: id, code: track.yt_code, replace: options.replace ? '1' : '0' }, {
      body: file,
      headers: { 'Content-Type': 'application/octet-stream', 'X-Jukebox-Key-Id': secretId(secret) },
    });
    say('Envoyé, chiffré : « ' + track.title + ' » (' + megabytes(file.length) + ')');
  },

  async devices([id]) {
    const login = readLogin();
    const devices = await call(login, { action: 'devices' });
    if (!id) {
      for (const device of devices) {
        say(device.id + '  ajouté le ' + new Date(device.created_at * 1000).toLocaleString('fr-FR'));
      }
      say(devices.length ? 'N’autorise qu’un téléphone que tu viens d’ajouter : « jb devices <id> ».' : 'Aucun téléphone en attente.');
      return;
    }
    const device = devices.find((candidate) => candidate.id === id);
    if (!device) {
      throw new Error('Aucun téléphone en attente avec cet id.');
    }
    const secret = await accountSecret(login);
    await call(login, { action: 'device', id }, {
      body: new URLSearchParams({ wrapped_key: await wrapAccountKey(secret, login.user_id, device.public_key) }),
      headers: { 'X-Jukebox-Key-Id': secretId(secret) },
    });
    say('Téléphone autorisé.');
  },

  async reset(args, options) {
    const login = readLogin();
    if (!options.yes) {
      if (!process.stdin.isTTY) {
        throw new Error('Confirmation impossible sans terminal : ajoute --yes.');
      }
      if ((await ask('Supprimer du site tous tes fichiers audio ? Tape « oui » pour confirmer : ')).trim().toLowerCase() !== 'oui') {
        throw new Error('Annulé, rien n’a été modifié.');
      }
    }
    await call(login, { action: 'reset' });
    say('Fichiers supprimés. Tes titres sont de nouveau à envoyer, et tes téléphones à autoriser.');
  },
};

/** commande => [nombre minimal d’arguments, nombre maximal, options acceptées] */
const SYNTAX = {
  login: [2, 2, ['stdin']],
  logout: [0, 0, []],
  list: [0, 0, ['all', 'json']],
  upload: [2, 2, ['replace']],
  devices: [0, 1, []],
  reset: [0, 0, ['yes']],
};

async function main() {
  const names = ['all', 'json', 'replace', 'stdin', 'yes', 'help'];
  let parsed;
  try {
    parsed = parseArgs({ allowPositionals: true, options: Object.fromEntries(names.map((name) => [name, { type: 'boolean' }])) });
  } catch {
    parsed = null;
  }
  const [name, ...args] = parsed?.positionals ?? [];
  if (parsed && (parsed.values.help || !name || name === 'help')) {
    process.stdout.write(HELP);
    return;
  }
  const [least, most, accepted] = (name && Object.hasOwn(SYNTAX, name) && SYNTAX[name]) || [1, 0, []];
  if (!parsed || args.length < least || args.length > most || Object.keys(parsed.values).some((option) => !accepted.includes(option))) {
    process.stderr.write(HELP);
    process.exitCode = 2;
    return;
  }
  await commands[name](args, parsed.values);
}

main().catch((error) => {
  console.error(clean(error.message));
  process.exitCode = 1;
});
