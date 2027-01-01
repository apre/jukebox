// Secret du conteneur et clés qui en découlent. Le secret ne quitte jamais son volume.

import { createHash, randomBytes } from 'node:crypto';
import { linkSync, readFileSync, unlinkSync, writeFileSync } from 'node:fs';

/** Lit le secret, ou le crée au premier démarrage. */
export function loadSecret(path) {
  let text;
  try {
    text = readFileSync(path, 'utf8');
  } catch (error) {
    if (error.code !== 'ENOENT') {
      throw error;
    }
    // Écrit à part puis lié : ni fichier à moitié écrit, ni secret existant remplacé.
    const temporary = path + '.' + process.pid + '.tmp';
    writeFileSync(temporary, randomBytes(32).toString('hex') + '\n', { mode: 0o600, flag: 'wx', flush: true });
    try {
      linkSync(temporary, path);
    } catch (linkError) {
      if (linkError.code !== 'EEXIST') {
        throw linkError;
      }
    } finally {
      unlinkSync(temporary);
    }
    text = readFileSync(path, 'utf8');
  }
  // Un secret abîmé n’est pas remplacé : tous les fichiers deviendraient illisibles.
  if (!/^[0-9a-f]{64}\s*$/.test(text)) {
    throw new Error('Secret illisible dans ' + path + ' : restaure sa sauvegarde.');
  }
  return Buffer.from(text.trim(), 'hex');
}

/** Empreinte envoyée au site, pour qu’il remarque un changement de secret. */
export function secretId(secret) {
  return createHash('sha256').update('jukebox-key-id|').update(secret).digest('hex');
}

/** Clé AES-256 d’un compte, toujours la même : HKDF du secret et du numéro du compte. */
async function accountKeyBytes(secret, userId) {
  if (!Number.isSafeInteger(userId) || userId <= 0) {
    throw new Error('Numéro de compte invalide.');
  }
  const material = await crypto.subtle.importKey('raw', secret, 'HKDF', false, ['deriveBits']);
  const info = new TextEncoder().encode('jukebox-account|' + userId);
  return crypto.subtle.deriveBits({ name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(), info }, material, 256);
}

export async function accountKey(secret, userId) {
  return crypto.subtle.importKey('raw', await accountKeyBytes(secret, userId), 'AES-GCM', false, ['encrypt', 'decrypt']);
}

/** Clé du compte chiffrée pour un appareil, en base64. publicKey : RSA-OAEP 3072 bits, SPKI en base64. */
export async function wrapAccountKey(secret, userId, publicKey) {
  const key = await crypto.subtle.importKey('spki', Buffer.from(publicKey, 'base64'), { name: 'RSA-OAEP', hash: 'SHA-256' }, false, ['encrypt']);
  if (key.algorithm.modulusLength !== 3072) {
    throw new Error('Clé RSA de ' + key.algorithm.modulusLength + ' bits, 3072 attendus.');
  }
  const wrapped = await crypto.subtle.encrypt({ name: 'RSA-OAEP' }, key, await accountKeyBytes(secret, userId));
  return Buffer.from(wrapped).toString('base64');
}
