// Format des fichiers audio chiffrés, {uuid}.jbx. Le même code sert au conteneur (Node),
// qui chiffre, et à l’application, qui déchiffre : les deux ont WebCrypto.
//
//   4 octets   « JBX1 », version du format
//   12 octets  vecteur d’initialisation, aléatoire
//   reste      audio chiffré en AES-256-GCM, suivi du code d’authentification (16 octets)

const MAGIC = new TextEncoder().encode('JBX1');
const IV_LENGTH = 12;
const HEADER_LENGTH = MAGIC.length + IV_LENGTH;
const TAG_LENGTH = 16;

/** Le fichier est lié à son identifiant et à sa vidéo : échangé avec un autre, il est refusé. */
function parameters(iv, uuid, code) {
  return { name: 'AES-GCM', iv, additionalData: new TextEncoder().encode('JBX1|' + uuid + '|' + code) };
}

/** Chiffre l’audio (ArrayBuffer ou Uint8Array) et renvoie le fichier complet. */
export async function encryptTrack(key, uuid, code, audio) {
  const iv = crypto.getRandomValues(new Uint8Array(IV_LENGTH));
  const encrypted = await crypto.subtle.encrypt(parameters(iv, uuid, code), key, audio);
  const file = new Uint8Array(HEADER_LENGTH + encrypted.byteLength);
  file.set(MAGIC);
  file.set(iv, MAGIC.length);
  file.set(new Uint8Array(encrypted), HEADER_LENGTH);
  return file;
}

/** Déchiffre un fichier (Uint8Array) ; échoue s’il est abîmé, échangé ou chiffré avec une autre clé. */
export async function decryptTrack(key, uuid, code, file) {
  if (file.length <= HEADER_LENGTH + TAG_LENGTH || !MAGIC.every((byte, i) => file[i] === byte)) {
    throw new Error('Ce fichier n’est pas au format JBX1.');
  }
  const iv = file.subarray(MAGIC.length, HEADER_LENGTH);
  return crypto.subtle.decrypt(parameters(iv, uuid, code), key, file.subarray(HEADER_LENGTH));
}
