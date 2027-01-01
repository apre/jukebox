// Contrôle du fichier choisi par l’utilisateur, avant chiffrement.

import { readFile, stat } from 'node:fs/promises';

const MAX_SIZE = 50 * 1024 * 1024;

/** Format d’après le contenu, et non l’extension : 'mp3', 'm4a' ou null. */
export function audioFormat(bytes) {
  const text = (start, end) => String.fromCharCode(...bytes.subarray(start, end));
  if (text(4, 8) === 'ftyp') {
    return 'm4a';
  }
  // Étiquette ID3, ou début d’une trame MPEG de couche III.
  if (text(0, 3) === 'ID3' || (bytes[0] === 0xff && (bytes[1] & 0xe6) === 0xe2)) {
    return 'mp3';
  }
  return null;
}

/** Lit un fichier audio que l’iPhone et Android savent lire. Aucune conversion. */
export async function readAudio(path) {
  const info = await stat(path).catch(() => null);
  if (!info?.isFile()) {
    throw new Error('Fichier introuvable : ' + path);
  }
  if (info.size > MAX_SIZE) {
    throw new Error('Fichier trop lourd : 50 Mo au plus.');
  }
  const audio = await readFile(path);
  if (!audioFormat(audio)) {
    throw new Error('Format non reconnu : il faut un fichier MP3 ou M4A (AAC).');
  }
  return audio;
}
