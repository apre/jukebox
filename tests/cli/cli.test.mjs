// bin/jb sans site ni réseau : chiffrement, secret et contrôle des fichiers.

import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, rmSync, statSync, truncateSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, test } from 'node:test';
import { decryptTrack, encryptTrack } from '../../assets/jbx.js';
import { audioFormat, readAudio } from '../../cli/audio.mjs';
import { accountKey, createSecret, readSecret, secretId, wrapAccountKey } from '../../cli/keys.mjs';
import { compute, INPUT } from './vectors.mjs';

const root = mkdtempSync(join(tmpdir(), 'jukebox-cli-'));
after(() => rmSync(root, { recursive: true, force: true }));

const secret = Buffer.alloc(32, 7);
const ID = '01900000-0000-7000-8000-000000000001';
const CODE = 'kDF_OSyIFTU';
const AUDIO = new TextEncoder().encode('audio');

test('Un fichier chiffré se relit, et change à chaque envoi', async () => {
  const key = await accountKey(secret, 1);
  const file = await encryptTrack(key, ID, CODE, AUDIO);
  assert.equal(Buffer.from(file.subarray(0, 4)).toString(), 'JBX1');
  assert.equal(file.length, 4 + 12 + AUDIO.length + 16);
  assert.deepEqual(new Uint8Array(await decryptTrack(key, ID, CODE, file)), AUDIO);
  assert.notDeepEqual(await encryptTrack(key, ID, CODE, AUDIO), file);
});

test('Refuse un fichier modifié, échangé, tronqué ou chiffré pour un autre compte', async () => {
  const key = await accountKey(secret, 1);
  const file = await encryptTrack(key, ID, CODE, AUDIO);
  for (const position of [0, 4, 16, file.length - 1]) {
    const damaged = file.slice();
    damaged[position] ^= 1;
    await assert.rejects(decryptTrack(key, ID, CODE, damaged), 'octet ' + position);
  }
  await assert.rejects(decryptTrack(key, ID.replace(/1$/, '2'), CODE, file));
  await assert.rejects(decryptTrack(key, ID, 'crblDrrcunQ', file));
  await assert.rejects(decryptTrack(key, ID, CODE, file.subarray(0, 20)));
  await assert.rejects(decryptTrack(await accountKey(secret, 2), ID, CODE, file));
});

test('Les valeurs de test de docs/api.md sont justes', async () => {
  const documentation = readFileSync(join(import.meta.dirname, '../../docs/api.md'), 'utf8');
  const expected = compute(INPUT);
  for (const value of [...Object.values(INPUT), ...Object.values(expected)]) {
    assert.ok(documentation.includes('`' + value + '`'), 'Absent de docs/api.md : ' + value);
  }
  const bytes = Buffer.from(INPUT.secret, 'hex');
  assert.equal(secretId(bytes), expected.key_id);
  const audio = await decryptTrack(await accountKey(bytes, INPUT.user_id), INPUT.id, INPUT.yt_code, new Uint8Array(Buffer.from(expected.file, 'hex')));
  assert.equal(Buffer.from(audio).toString('hex'), INPUT.audio);
});

test('Un téléphone autorisé lit les fichiers du compte', async () => {
  const device = await crypto.subtle.generateKey(
    { name: 'RSA-OAEP', hash: 'SHA-256', modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]) }, false, ['encrypt', 'decrypt', 'unwrapKey']);
  const publicKey = Buffer.from(await crypto.subtle.exportKey('spki', device.publicKey)).toString('base64');
  const wrapped = await wrapAccountKey(secret, 1, publicKey);
  assert.match(wrapped, /^[A-Za-z0-9+/]{512}$/);
  const key = await crypto.subtle.unwrapKey('raw', Buffer.from(wrapped, 'base64'), device.privateKey, { name: 'RSA-OAEP' }, 'AES-GCM', false, ['decrypt']);
  const file = await encryptTrack(await accountKey(secret, 1), ID, CODE, AUDIO);
  assert.deepEqual(new Uint8Array(await decryptTrack(key, ID, CODE, file)), AUDIO);
  await assert.rejects(wrapAccountKey(secret, 1, 'pas une clé'));
});

test('Le secret n’est lisible que par l’utilisateur, et jamais remplacé', () => {
  const path = join(root, 'secret');
  assert.equal(readSecret(path), null);
  const first = createSecret(path);
  assert.equal(statSync(path).mode & 0o777, 0o600);
  assert.deepEqual(readSecret(path), first);
  assert.throws(() => createSecret(path), { code: 'EEXIST' });
  writeFileSync(path, 'abîmé');
  assert.throws(() => readSecret(path), /restaure/);
});

test('Reconnaît MP3 et M4A d’après le contenu', async () => {
  const format = (hex) => audioFormat(Buffer.from(hex.padEnd(24, '0'), 'hex'));
  assert.equal(format('494433'), 'mp3');
  assert.equal(format('fffb90'), 'mp3');
  assert.equal(format('00000020667479704'), 'm4a');
  for (const other of ['fff150', '4f676753', '664c6143', '52494646', '3c68746d6c', '']) {
    assert.equal(format(other), null, other);
  }
  const path = join(root, 'titre.mp3');
  writeFileSync(path, 'pas de la musique');
  await assert.rejects(readAudio(path), /MP3 ou M4A/);
  truncateSync(path, 50 * 1024 * 1024 + 1);
  await assert.rejects(readAudio(path), /trop lourd/);
  await assert.rejects(readAudio(root), /introuvable/);
});
