// Valeurs de test publiées dans docs/api.md, pour une autre implémentation.
// « node tests/cli/vectors.mjs » les recalcule.

import { createCipheriv, createHash, hkdfSync } from 'node:crypto';

export const INPUT = {
  secret: '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f',
  user_id: 42,
  id: '0b9f7c1e-3a52-4d86-9c0e-5f2a7b81d3c4',
  yt_code: 'kDF_OSyIFTU',
  iv: '202122232425262728292a2b',
  audio: '49443304000000000000',
};

/** Calcul avec node:crypto, indépendant de WebCrypto et du code de l’outil. */
export function compute({ secret, user_id, id, yt_code, iv, audio }) {
  const bytes = Buffer.from(secret, 'hex');
  const key = Buffer.from(hkdfSync('sha256', bytes, '', 'jukebox-account|' + user_id, 32));
  const cipher = createCipheriv('aes-256-gcm', key, Buffer.from(iv, 'hex')).setAAD(Buffer.from('JBX1|' + id + '|' + yt_code));
  const file = Buffer.concat([Buffer.from('JBX1'), Buffer.from(iv, 'hex'), cipher.update(Buffer.from(audio, 'hex')), cipher.final(), cipher.getAuthTag()]);
  return {
    key_id: createHash('sha256').update('jukebox-key-id|').update(bytes).digest('hex'),
    account_key: key.toString('hex'),
    pairing_code: Buffer.concat([key, createHash('sha256').update('jukebox-pair|' + user_id + '|').update(key).digest().subarray(0, 4)]).toString('base64url'),
    file: file.toString('hex'),
  };
}

if (process.argv[1] === import.meta.filename) {
  console.log(JSON.stringify({ ...INPUT, ...compute(INPUT) }, null, 2));
}
