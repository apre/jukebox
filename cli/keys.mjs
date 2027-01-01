// Secret de l’utilisateur et clés qui en découlent. Le secret ne quitte jamais son ordinateur.

import { createHash, randomBytes } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';

/** Lit le secret ; null s’il n’y en a pas encore. */
export function readSecret(path) {
  let text;
  try {
    text = readFileSync(path, 'utf8');
  } catch (error) {
    if (error.code === 'ENOENT') {
      return null;
    }
    throw error;
  }
  // Un secret abîmé n’est pas remplacé : tous les fichiers deviendraient illisibles.
  if (!/^[0-9a-f]{64}\s*$/.test(text)) {
    throw new Error('Secret illisible : restaure ta sauvegarde de ' + path);
  }
  return Buffer.from(text.trim(), 'hex');
}

/** Crée le secret, sans jamais en remplacer un. */
export function createSecret(path) {
  const secret = randomBytes(32);
  writeFileSync(path, secret.toString('hex') + '\n', { mode: 0o600, flag: 'wx', flush: true });
  return secret;
}

/** Empreinte envoyée au site, pour qu’il refuse un autre secret. */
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

/**
 * Code de « jb pair » : clé du compte, puis 4 octets de contrôle qui dépendent du compte, en
 * base64url. Le secret n’y est pas : ce code ouvre les fichiers de ce compte, et rien d’autre.
 */
export async function pairingCode(secret, userId) {
  const key = Buffer.from(await accountKeyBytes(secret, userId));
  const check = createHash('sha256').update('jukebox-pair|' + userId + '|').update(key).digest().subarray(0, 4);
  return Buffer.concat([key, check]).toString('base64url');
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
