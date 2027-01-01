// Fichiers audio de l’utilisateur : enregistre ce navigateur, puis télécharge et déchiffre.
// Chargé par app.js, seulement quand la playlist a des fichiers à lire.
//
// Ce qui est gardé dans IndexedDB : une paire de clés par compte, dont la clé privée n’est pas
// extractible. Ni la clé du compte ni les fichiers : ils sont redemandés au site, donc
// inaccessibles après une déconnexion.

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

/** options : account (numéro du compte), playlist (code de la playlist), csrf. */
export function openStorage(options) {
  // Un même domaine peut porter plusieurs Jukebox, chacun dans son dossier.
  const site = new URL('.', document.baseURI).pathname;
  const slot = site + '|' + options.account;
  let accountKey = null;
  let deviceId = null;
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
    if (!response.ok) {
      throw new Error('le site répond ' + response.status);
    }
    return response.json();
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
    accountKey = answer.wrapped_key
      ? await crypto.subtle.unwrapKey('raw', fromBase64(answer.wrapped_key), device.privateKey, RSA, 'AES-GCM', false, ['decrypt'])
      : null;
  }

  return {
    /** Ce navigateur peut-il lire les fichiers ? Sinon, deviceId() est à autoriser avec bin/jb. */
    refresh: function () {
      if (!refreshing) {
        // Deux onglets ouverts ensemble ne s’enregistrent pas chacun de leur côté.
        const run = navigator.locks ? navigator.locks.request('jukebox-device' + slot, connect) : connect();
        refreshing = run.then(function () { return accountKey !== null; }).finally(function () { refreshing = null; });
      }
      return refreshing;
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
