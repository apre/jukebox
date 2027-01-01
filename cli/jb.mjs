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
  status                    Connexion, place utilisée et état du secret
  list                      Titres demandés hors connexion, et leur état
  ls [playlist]             Playlists, ou titres de la playlist choisie (« ls / » : playlists)
  cd [playlist]             Choisit une playlist ; « cd », « cd / » ou « cd .. » en sort
  upload <titre> <fichier>  Chiffre un fichier MP3 ou M4A et l’associe à un titre
  rm <titre>...             Supprime du site le fichier d’un titre, pour en envoyer un autre
  devices                   Téléphones en attente d’autorisation
  devices <id>              Autorise un téléphone à lire tes fichiers
  reset                     Secret perdu : supprime tes fichiers du site pour recommencer

<playlist> : numéro ou nom. <titre> : numéro, ou nom exact dans la playlist choisie.

Options
  --all       list : tous les titres de tes playlists
  --json      toutes les commandes : résultat en JSON, pour les scripts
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

/** Avec --json, la sortie standard ne porte que le résultat de la commande. */
let json = false;

function say(text) {
  if (!json) {
    console.log(clean(text));
  }
}

/** À lire même avec --json : passe alors par la sortie d’erreur. */
function warn(text) {
  (json ? console.error : console.log)(clean(text));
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
    warn('Secret créé : ' + path);
    warn('Sauvegarde ce fichier. Sans lui, tes titres seront à envoyer de nouveau.');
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
  const output = hidden ? new Writable({ write: (chunk, encoding, done) => done() }) : process.stderr;
  const terminal = createInterface({ input: process.stdin, output, terminal: true });
  terminal.on('SIGINT', () => {
    console.error();
    process.exit(130);
  });
  if (hidden) {
    process.stderr.write(question);
  }
  const answer = await terminal.question(hidden ? '' : question);
  terminal.close();
  if (hidden) {
    console.error();
  }
  return answer;
}

// --- Playlists, vues comme des dossiers ---

const ROOT = ['/', '..'];

/** Titres du site, avec l’adresse de leur vidéo ; null si son code est absent ou mal formé. */
async function fetchTracks(login, all = true) {
  const tracks = await call(login, { action: 'tracks', all: all ? '1' : '0' });
  return tracks.map((track) => ({
    ...track,
    url: /^[\w-]{11}$/.test(track.yt_code ?? '') ? 'https://www.youtube.com/watch?v=' + track.yt_code : null,
  }));
}

/** Playlists qui ont au moins un titre, dans l’ordre du site. */
function groupByPlaylist(tracks) {
  const playlists = new Map();
  for (const track of tracks) {
    if (!playlists.has(track.playlist_id)) {
      playlists.set(track.playlist_id, { id: track.playlist_id, name: track.playlist, tracks: [] });
    }
    playlists.get(track.playlist_id).tracks.push(track);
  }
  return [...playlists.values()];
}

function sameName(a, b) {
  const simplify = (text) => clean(text).normalize('NFC').trim().toLowerCase();
  return simplify(a) === simplify(b);
}

/** Un nombre est toujours un numéro, jamais un nom : « rm 1979 » ne doit pas être ambigu. */
function pick(candidates, reference, nameKey, missing) {
  const found = /^\d+$/.test(reference)
    ? candidates.filter((candidate) => String(candidate.id) === reference)
    : candidates.filter((candidate) => sameName(candidate[nameKey] ?? '', reference));
  if (!found.length) {
    throw new Error(missing);
  }
  if (found.length > 1) {
    throw new Error('Plusieurs « ' + reference + ' » : précise le numéro (' + found.map((candidate) => candidate.id).join(', ') + ').');
  }
  return found[0];
}

function findPlaylist(tracks, reference) {
  return pick(groupByPlaylist(tracks), reference, 'name', 'Aucune playlist « ' + reference + ' » avec des titres : voir « jb ls / ».');
}

function findTrack(login, tracks, reference) {
  if (/^\d+$/.test(reference)) {
    return pick(tracks, reference, 'title', 'Aucun titre n° ' + reference + ' dans tes playlists : voir « jb ls ».');
  }
  if (!login.playlist) {
    throw new Error('Donne le numéro du titre, ou choisis d’abord sa playlist avec « jb cd ».');
  }
  return pick(tracks.filter((track) => track.playlist_id === login.playlist), reference, 'title',
    'Aucun titre « ' + reference + ' » dans la playlist choisie : voir « jb ls ».');
}

// --- Commandes ---

const STATUS = { pending: 'demandé', ready: 'prêt' };
const SECRET_STATE = {
  ok: 'présent',
  none: 'pas encore créé, il le sera au premier envoi',
  missing: 'absent, à copier depuis ton premier ordinateur',
  different: 'différent de celui de tes fichiers, à copier depuis ton premier ordinateur',
};

function idWidth(items) {
  return Math.max(2, ...items.map((item) => String(item.id).length));
}

function sayTrack(track, width) {
  const size = track.status === 'ready' ? megabytes(track.size) : '';
  say('  ' + String(track.id).padStart(width) + '  ' + (STATUS[track.status] ?? '-').padEnd(8) + size.padStart(8) + '  ' + (track.url ?? '-').padEnd(43) + '  ' + track.title);
}

/** Chaque commande parle avec say(), et renvoie ce qu’affiche --json. */
const commands = {
  async login([site, email], options) {
    const url = siteUrl(site);
    const password = await readPassword(options.stdin);
    const { token, user_id } = await call({ site: url }, { action: 'login' }, { body: new URLSearchParams({ email, password }) });
    mkdirSync(directory, { recursive: true, mode: 0o700 });
    saveLogin({ site: url, email, user_id, token });
    say('Connecté : ' + email + ' sur ' + url);
    return { site: url, email, user_id };
  },

  async logout() {
    const login = readLogin();
    try {
      await call(login, { action: 'logout' });
    } catch (error) {
      if (error.status !== 401) {
        warn('Le site n’a pas pu être prévenu (' + error.message + '). Le jeton y expirera seul, 90 jours après sa dernière utilisation.');
      }
    }
    rmSync(loginFile);
    say('Déconnecté. Ton secret est conservé : ' + secretPath(login));
    return { site: login.site, email: login.email };
  },

  async status() {
    const login = readLogin();
    // Affiché avant l’appel : utile aussi quand le site refuse ou ne répond pas.
    say('Site      : ' + login.site);
    say('Compte    : ' + login.email);
    const { email, key_id: known, used, quota } = await call(login, { action: 'account' });
    say('Connexion : active');
    say('Place     : ' + megabytes(used) + ' sur ' + megabytes(quota) + (quota ? ' (' + Math.round(used / quota * 100) + ' %)' : ''));
    const path = secretPath(login);
    const secret = readSecret(path);
    let state = 'ok';
    if (!secret) {
      state = known ? 'missing' : 'none';
    } else if (known && secretId(secret) !== known) {
      state = 'different';
    }
    say('Secret    : ' + SECRET_STATE[state] + ' (' + path + ')');
    return { site: login.site, email, user_id: login.user_id, used, quota, secret: { state, path } };
  },

  async list(args, options) {
    const login = readLogin();
    const tracks = await fetchTracks(login, Boolean(options.all));
    if (json) {
      return tracks;
    }
    if (!tracks.length) {
      say(options.all ? 'Tes playlists sont vides.' : 'Aucun titre demandé. « jb list --all » montre tous tes titres.');
    }
    const width = idWidth(tracks);
    for (const [index, playlist] of groupByPlaylist(tracks).entries()) {
      if (index) {
        say('');
      }
      say(playlist.name);
      playlist.tracks.forEach((track) => sayTrack(track, width));
    }
    const { used, quota } = await call(login, { action: 'account' });
    say('');
    say('Place utilisée : ' + megabytes(used) + ' sur ' + megabytes(quota));
    return tracks;
  },

  async ls([reference]) {
    const login = readLogin();
    const tracks = await fetchTracks(login);
    if (ROOT.includes(reference) || (!reference && !login.playlist)) {
      const playlists = groupByPlaylist(tracks).map(({ id, name, tracks: content }) => (
        { id, name, ready: content.filter((track) => track.status === 'ready').length, total: content.length }));
      const width = idWidth(playlists);
      for (const { id, name, ready, total } of playlists) {
        say(String(id).padStart(width) + '  ' + (ready + '/' + total).padStart(7) + '  ' + name + '/');
      }
      say(playlists.length ? 'Titres prêts / total. « jb cd <playlist> » pour en choisir une.' : 'Tes playlists sont vides.');
      return playlists;
    }
    const playlist = reference
      ? findPlaylist(tracks, reference)
      : pick(groupByPlaylist(tracks), String(login.playlist), 'name', 'La playlist choisie est vide ou n’existe plus : « jb cd » pour en sortir.');
    say('/' + playlist.name);
    const width = idWidth(playlist.tracks);
    playlist.tracks.forEach((track) => sayTrack(track, width));
    return playlist.tracks;
  },

  async cd([reference = '/']) {
    const login = readLogin();
    if (ROOT.includes(reference)) {
      delete login.playlist;
      saveLogin(login);
      say('/');
      return { id: null, name: '/' };
    }
    const playlist = findPlaylist(await fetchTracks(login), reference);
    saveLogin({ ...login, playlist: playlist.id });
    say('/' + playlist.name);
    return { id: playlist.id, name: playlist.name };
  },

  async rm(references) {
    const login = readLogin();
    const tracks = await fetchTracks(login);
    // Tout est vérifié avant la première suppression. Une vidéo en double n’a qu’un fichier.
    const chosen = new Map();
    for (const reference of references) {
      const track = findTrack(login, tracks, reference);
      if (track.status !== 'ready') {
        throw new Error('« ' + track.title + ' » n’a pas de fichier. Rien n’a été supprimé.');
      }
      chosen.set(track.yt_code, track);
    }
    for (const track of chosen.values()) {
      await call(login, { action: 'delete', track: track.id });
      const copies = tracks.filter((other) => other.yt_code === track.yt_code).length - 1;
      say('Fichier supprimé du site : « ' + track.title + ' »' + (copies ? ' (présent ' + (copies + 1) + ' fois dans tes playlists, avec le même fichier)' : ''));
    }
    return [...chosen.values()].map((track) => ({ ...track, status: 'pending', size: 0 }));
  },

  async upload([reference, path], options) {
    const login = readLogin();
    const audio = await readAudio(path);
    const track = findTrack(login, await fetchTracks(login), reference);
    if (track.status === 'ready' && !options.replace) {
      throw new Error('« ' + track.title + ' » a déjà un fichier. Ajoute --replace pour le remplacer.');
    }
    const secret = await accountSecret(login);
    const uuid = randomUUID();
    const file = await encryptTrack(await accountKey(secret, login.user_id), uuid, track.yt_code, audio);
    await call(login, { action: 'upload', id: uuid, track: track.id, code: track.yt_code, replace: options.replace ? '1' : '0' }, {
      body: file,
      headers: { 'Content-Type': 'application/octet-stream', 'X-Jukebox-Key-Id': secretId(secret) },
    });
    say('Envoyé, chiffré : « ' + track.title + ' » (' + megabytes(file.length) + ')');
    return { ...track, status: 'ready', size: file.length };
  },

  async devices([id]) {
    const login = readLogin();
    const devices = await call(login, { action: 'devices' });
    if (!id) {
      for (const device of devices) {
        say(device.id + '  ajouté le ' + new Date(device.created_at * 1000).toLocaleString('fr-FR'));
      }
      say(devices.length ? 'N’autorise qu’un téléphone que tu viens d’ajouter : « jb devices <id> ».' : 'Aucun téléphone en attente.');
      return devices;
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
    return device;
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
    return { reset: true };
  },
};

/** commande => [nombre minimal d’arguments, nombre maximal, options acceptées en plus de --json] */
const SYNTAX = {
  login: [2, 2, ['stdin']],
  logout: [0, 0, []],
  status: [0, 0, []],
  list: [0, 0, ['all']],
  ls: [0, 1, []],
  cd: [0, 1, []],
  upload: [2, 2, ['replace']],
  rm: [1, Infinity, []],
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
  if (!parsed || args.length < least || args.length > most || Object.keys(parsed.values).some((option) => option !== 'json' && !accepted.includes(option))) {
    process.stderr.write(HELP);
    process.exitCode = 2;
    return;
  }
  json = Boolean(parsed.values.json);
  const result = await commands[name](args, parsed.values);
  if (json) {
    console.log(JSON.stringify(result, null, 2));
  }
}

main().catch((error) => {
  console.error(clean(error.message));
  process.exitCode = 1;
});
