// Conteneur audio, sans site ni réseau : chiffrement, secret et yt-dlp (simulé).

import assert from 'node:assert/strict';
import { mkdtempSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, test } from 'node:test';
import { decryptTrack, encryptTrack } from '../../assets/jbx.js';
import { classify, download } from '../../worker/download.mjs';
import { accountKey, loadSecret, secretId, wrapAccountKey } from '../../worker/keys.mjs';

const program = join(import.meta.dirname, '../Support/bin/yt-dlp');
const root = mkdtempSync(join(tmpdir(), 'jukebox-worker-'));
after(() => rmSync(root, { recursive: true, force: true }));
const directory = () => mkdtempSync(join(root, 'd-'));

const secret = Buffer.alloc(32, 7);
const UUID = '01900000-0000-7000-8000-000000000001';
const CODE = 'kDF_OSyIFTU';
const AUDIO = new TextEncoder().encode('audio');

test('Un fichier chiffré se relit, et change à chaque préparation', async () => {
  const key = await accountKey(secret, 1);
  const file = await encryptTrack(key, UUID, CODE, AUDIO);
  assert.equal(Buffer.from(file.subarray(0, 4)).toString(), 'JBX1');
  assert.equal(file.length, 4 + 12 + AUDIO.length + 16);
  assert.deepEqual(new Uint8Array(await decryptTrack(key, UUID, CODE, file)), AUDIO);
  assert.notDeepEqual(await encryptTrack(key, UUID, CODE, AUDIO), file);
});

test('Refuse un fichier modifié, échangé, tronqué ou chiffré pour un autre compte', async () => {
  const key = await accountKey(secret, 1);
  const file = await encryptTrack(key, UUID, CODE, AUDIO);
  for (const position of [0, 4, 16, file.length - 1]) {
    const damaged = file.slice();
    damaged[position] ^= 1;
    await assert.rejects(decryptTrack(key, UUID, CODE, damaged), 'octet ' + position);
  }
  await assert.rejects(decryptTrack(key, UUID.replace(/1$/, '2'), CODE, file));
  await assert.rejects(decryptTrack(key, UUID, 'crblDrrcunQ', file));
  await assert.rejects(decryptTrack(key, UUID, CODE, file.subarray(0, 20)));
  await assert.rejects(decryptTrack(await accountKey(secret, 2), UUID, CODE, file));
});

test('La clé du compte ouvre ses fichiers sur un nouvel appareil', async () => {
  const device = await crypto.subtle.generateKey(
    { name: 'RSA-OAEP', hash: 'SHA-256', modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]) }, false, ['encrypt', 'decrypt', 'unwrapKey']);
  const publicKey = Buffer.from(await crypto.subtle.exportKey('spki', device.publicKey)).toString('base64');
  const wrapped = await wrapAccountKey(secret, 1, publicKey);
  assert.match(wrapped, /^[A-Za-z0-9+/]{512}$/);
  const key = await crypto.subtle.unwrapKey('raw', Buffer.from(wrapped, 'base64'), device.privateKey, { name: 'RSA-OAEP' }, 'AES-GCM', false, ['decrypt']);
  const file = await encryptTrack(await accountKey(secret, 1), UUID, CODE, AUDIO);
  assert.deepEqual(new Uint8Array(await decryptTrack(key, UUID, CODE, file)), AUDIO);
  await assert.rejects(wrapAccountKey(secret, 1, 'pas une clé'));
});

test('Le secret est créé une fois, lisible par le conteneur seul, et jamais remplacé', () => {
  const path = join(directory(), 'secret');
  const first = loadSecret(path);
  assert.equal(first.length, 32);
  assert.equal(statSync(path).mode & 0o777, 0o600);
  assert.deepEqual(loadSecret(path), first);
  assert.match(secretId(first), /^[0-9a-f]{64}$/);
  writeFileSync(path, 'abîmé');
  assert.throws(() => loadSecret(path), /restaure/);
});

test('yt-dlp reçoit une URL complète, et pas le jeton du site', async () => {
  process.env.AUDIO_WORKER_TOKEN = 'jeton';
  let output = '';
  const audio = await download(CODE, directory(), { program, log: (text) => { output += text; } });
  delete process.env.AUDIO_WORKER_TOKEN;
  assert.equal(audio.toString(), 'audio en clair de ' + CODE);
  const { args, env } = JSON.parse(output.replace('APPEL ', ''));
  assert.equal(args.at(-1), 'https://www.youtube.com/watch?v=' + CODE);
  for (const option of ['--ignore-config', '--no-playlist', '--max-filesize', '--match-filters']) {
    assert.ok(args.includes(option), option);
  }
  assert.equal(env.AUDIO_WORKER_TOKEN, undefined);
});

test('Un code inattendu n’atteint pas yt-dlp', async () => {
  for (const code of ['--exec=ls__', 'court', CODE + '\n', 'a/../../b/c']) {
    const program_ = join(root, 'absent');
    await assert.rejects(download(code, directory(), { program: program_ }), { code: 'unavailable', retry: false });
  }
});

test('Traduit les échecs de yt-dlp', async () => {
  for (const [code, error, retry] of [['prive______', 'private', false], ['bloque_____', 'blocked', true], ['reseau_____', 'network', true], ['direct_____', 'live', false]]) {
    await assert.rejects(download(code, directory(), { program }), { code: error, retry }, code);
  }
  const cases = {
    'ERROR: [youtube] x: Sign in to confirm your age. This video may be inappropriate for some users.': 'age',
    'ERROR: [youtube] x: HTTP Error 429: Too Many Requests': 'blocked',
    'ERROR: [youtube] x: Video unavailable. This content isn\'t available, try again later.': 'blocked',
    'ERROR: [youtube] x: The uploader has not made this video available in your country': 'region',
    'ERROR: [youtube] x: Requested format is not available. Use --list-formats': 'format',
    'ERROR: [youtube] x: Video unavailable. This video has been removed by the uploader': 'unavailable',
    'ERROR: [youtube] x: This live event will begin in 2 hours.': 'live',
    '[download] File is larger than max-filesize (60000000 bytes > 52428800 bytes). Aborting.': 'too_large',
    'WARNING: HTTP Error 429, retrying\nERROR: surprise': 'unknown',
  };
  for (const [output, code] of Object.entries(cases)) {
    assert.equal(classify(output).code, code, output);
  }
});

test('Un délai dépassé ou un arrêt termine aussi les processus enfants', async () => {
  for (const reason of ['timeout', 'interrupted']) {
    const abort = new AbortController();
    let child = 0;
    const log = (text) => {
      child = Number(text.match(/ENFANT (\d+)/)?.[1] ?? child);
      if (reason === 'interrupted') {
        abort.abort();
      }
    };
    await assert.rejects(download('lent_______', directory(), { program, log, signal: abort.signal, timeout: reason === 'timeout' ? 1500 : 60000 }), { code: reason, retry: true });
    assert.ok(child > 0);
    await new Promise((resolve) => setTimeout(resolve, 100));
    assert.throws(() => process.kill(child, 0), { code: 'ESRCH' });
  }
});
