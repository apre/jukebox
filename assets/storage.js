// Fichiers audio de l’utilisateur : enregistre ce navigateur, puis télécharge et déchiffre.
// Chargé par app.js, seulement quand la playlist a des fichiers à lire.
//
// Ce qui est gardé dans IndexedDB : une paire de clés par compte, dont la clé privée n’est pas
// extractible. Ni la clé du compte ni les fichiers : ils sont redemandés au site, donc
// inaccessibles après une déconnexion.
//
// Si l’utilisateur l’a choisi, le site garde aussi la clé du compte chiffrée avec son mot de passe.
// À la connexion, password.js en tire une clé non extractible, gardée ici jusqu’à son premier emploi.

import { decryptTrack } from './jbx.js';

const RSA = { name: 'RSA-OAEP', hash: 'SHA-256' };

function done(request) {
  return new Promise(function (resolve, reject) {
    request.onsuccess = function () { resolve(request.result); };
    request.onerror = function () { reject(request.error); };
  });
}

async function withDevices(mode, action) {
  const opening = indexedDB.open('jukebox-audio', 1);
  opening.onupgradeneeded = function () { opening.result.createObjectStore('devices'); };
  const database = await done(opening);
  try {
    return await done(action(database.transaction('devices', mode).objectStore('devices')));
  } finally {
    database.close();
  }
}

function toBase64(buffer) {
  return btoa(String.fromCharCode(...new Uint8Array(buffer)));
}

function fromBase64(text) {
  return Uint8Array.from(atob(text), function (character) { return character.charCodeAt(0); });
}

/** Safari ne lit une URL blob: que si son type est juste. bin/jb n’envoie que du MP3 ou du M4A. */
function audioType(audio) {
  return String.fromCharCode(...new Uint8Array(audio, 4, 4)) === 'ftyp' ? 'audio/mp4' : 'audio/mpeg';
}

// --- Clé du compte chiffrée avec le mot de passe ---

const PASSWORD_ROUNDS = 600000;
const PASSWORD_LIFETIME = 12 * 3600 * 1000; // ms : connexion, puis ouverture d’une playlist
const PASSWORD_SLOT = 'password|' + new URL('.', document.baseURI).pathname;

async function passwordKey(email, password) {
  const encoder = new TextEncoder();
  const material = await crypto.subtle.importKey('raw', encoder.encode(password), 'PBKDF2', false, ['deriveKey']);
  const salt = encoder.encode('jukebox-password|' + email.trim().toLowerCase());
  return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt: salt, iterations: PASSWORD_ROUNDS }, material,
    { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
}

function sealing(iv, account) {
  return { name: 'AES-GCM', iv: iv, additionalData: new TextEncoder().encode('jukebox-password|' + account) };
}

async function seal(key, account, bytes) {
  const iv = crypto.getRandomValues(new Uint8Array(12));
  return toBase64(new Uint8Array([...iv, ...new Uint8Array(await crypto.subtle.encrypt(sealing(iv, account), key, bytes))]));
}

async function unseal(key, account, text) {
  const bytes = fromBase64(text);
  return new Uint8Array(await crypto.subtle.decrypt(sealing(bytes.slice(0, 12), account), key, bytes.slice(12)));
}

/** À la connexion : garde de quoi ouvrir la clé du compte, sans garder le mot de passe. */
export async function rememberPassword(email, password) {
  const key = await passwordKey(email, password);
  await withDevices('readwrite', function (store) { return store.put({ key: key, at: Date.now() }, PASSWORD_SLOT); });
}

export function forgetPassword() {
  return withDevices('readwrite', function (store) { return store.delete(PASSWORD_SLOT); });
}

/** Au changement de mot de passe : la même clé du compte, chiffrée avec le nouveau. */
export async function resealPassword(account, email, sealed, current, next) {
  const bytes = await unseal(await passwordKey(email, current), account, sealed);
  const result = await seal(await passwordKey(email, next), account, bytes);
  bytes.fill(0);
  return result;
}

/** Clé contenue dans le code de « jb pair » : 32 octets, puis 4 de contrôle, en base64url. */
async function readPairingCode(text, account) {
  // Le lien entier peut être collé à la place du code.
  const code = text.trim().replace(/^.*#/, '');
  const bytes = /^[\w-]{48}$/.test(code) ? fromBase64(code.replaceAll('-', '+').replaceAll('_', '/')) : null;
  const key = bytes && bytes.slice(0, 32);
  const prefix = new TextEncoder().encode('jukebox-pair|' + account + '|');
  const check = bytes && new Uint8Array(await crypto.subtle.digest('SHA-256', new Uint8Array([...prefix, ...key])));
  if (!bytes || !bytes.slice(32).every(function (byte, i) { return byte === check[i]; })) {
    throw new Error('ce code est incomplet, ou fait pour un autre compte');
  }
  return key;
}

/** options : account (numéro du compte), csrf, email (pour pair() avec un mot de passe), et playlist (code de la playlist ouverte), facultatif. */
export function openStorage(options) {
  // Un même domaine peut porter plusieurs Jukebox, chacun dans son dossier.
  const site = new URL('.', document.baseURI).pathname;
  const slot = site + '|' + options.account;
  let accountKey = null;
  let deviceId = null;
  let publicKey = '';
  let refreshing = null;

  async function ask(fields) {
    const response = await fetch('tr_offline.php', {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      signal: AbortSignal.timeout(10000),
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': options.csrf },
      body: JSON.stringify({ action: 'device', ...fields })
    });
    if (response.status === 404 && fields.id) {
      return null; // oublié par le site
    }
    if (response.status === 404) {
      throw new Error('ton compte n’a pas encore de fichier audio');
    }
    if (response.status === 422) {
      throw new Error((await response.json()).error.replace(/\.$/, ''));
    }
    if (!response.ok) {
      throw new Error('le site répond ' + response.status);
    }
    return response.json();
  }

  /** Chiffre la clé du compte pour ce navigateur et la dépose sur le site, comme le fait « jb devices ». */
  async function authorize(key) {
    const own = await crypto.subtle.importKey('spki', fromBase64(publicKey), RSA, false, ['encrypt']);
    const wrapped = toBase64(await crypto.subtle.encrypt({ name: RSA.name }, own, key));
    key.fill(0);
    if (!await ask({ action: 'authorize', id: deviceId, wrapped_key: wrapped })) {
      throw new Error('ce navigateur n’est plus connu du site, recharge la page');
    }
    return wrapped;
  }

  /** S’autorise avec le mot de passe tapé à la connexion. null : pas possible, il faut « jb pair ». */
  async function openWithPassword(sealed) {
    try {
      const saved = await withDevices('readonly', function (store) { return store.get(PASSWORD_SLOT); });
      if (!saved) {
        return null;
      }
      await forgetPassword(); // ne sert qu’une fois
      if (!sealed || Date.now() - saved.at > PASSWORD_LIFETIME) {
        return null;
      }
      return await authorize(await unseal(saved.key, options.account, sealed));
    } catch (error) {
      return null; // autre compte, ou mot de passe changé depuis
    }
  }

  async function connect() {
    let device = await withDevices('readonly', function (store) { return store.get(slot); });
    let answer = device && device.id ? await ask({ id: device.id }) : null;
    if (!answer) {
      if (!device) {
        const pair = await crypto.subtle.generateKey(
          { ...RSA, modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]) }, false, ['encrypt', 'decrypt', 'unwrapKey']);
        device = { privateKey: pair.privateKey, publicKey: toBase64(await crypto.subtle.exportKey('spki', pair.publicKey)) };
        // Gardée avant l’envoi : si le navigateur refuse, rien n’est enregistré sur le site à chaque visite.
        await withDevices('readwrite', function (store) { return store.put(device, slot); });
      }
      answer = await ask({ session: options.playlist, public_key: device.publicKey });
      device.id = answer.id;
      await withDevices('readwrite', function (store) { return store.put(device, slot); });
    }
    deviceId = device.id;
    publicKey = device.publicKey;
    if (!answer.wrapped_key) {
      answer.wrapped_key = await openWithPassword(answer.password_key);
    }
    accountKey = answer.wrapped_key
      ? await crypto.subtle.unwrapKey('raw', fromBase64(answer.wrapped_key), device.privateKey, RSA, 'AES-GCM', false, ['decrypt'])
      : null;
  }

  function refresh() {
    if (!refreshing) {
      // Deux onglets ouverts ensemble ne s’enregistrent pas chacun de leur côté.
      const run = navigator.locks ? navigator.locks.request('jukebox-device' + slot, connect) : connect();
      refreshing = run.then(function () { return accountKey !== null; }).finally(function () { refreshing = null; });
    }
    return refreshing;
  }

  return {
    /** Ce navigateur peut-il lire les fichiers ? Sinon, deviceId() est à autoriser avec bin/jb. */
    refresh: refresh,
    /** Autorise ce navigateur avec le code de « jb pair ». password, facultatif : ouvrira aussi la clé sur les prochains. */
    pair: async function (code, password) {
      const key = await readPairingCode(code, options.account);
      await refresh();
      if (password) {
        // D’abord : un mot de passe refusé n’autorise pas le navigateur à moitié.
        await ask({ action: 'password', password: password, password_key: await seal(await passwordKey(options.email, password), options.account, key) });
      }
      await authorize(key);
      await refresh();
    },
    isReady: function () { return accountKey !== null; },
    deviceId: function () { return deviceId; },
    /** Renvoie l’audio en clair, dans un Blob. */
    load: async function (id, code, signal) {
      const response = await fetch('audio.php?id=' + encodeURIComponent(id), { credentials: 'same-origin', cache: 'no-store', signal: signal });
      if (!response.ok) {
        throw new Error(response.status === 404 ? 'fichier supprimé ou remplacé, recharge la page' : 'le site répond ' + response.status);
      }
      const file = new Uint8Array(await response.arrayBuffer());
      let audio;
      try {
        audio = await decryptTrack(accountKey, id, code, file);
      } catch (error) {
        throw new Error('fichier illisible avec la clé de ce navigateur');
      }
      return new Blob([audio], { type: audioType(audio) });
    }
  };
}
