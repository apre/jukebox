// QR code en mode octets, correction M, versions 1 à 10 : assez pour une adresse de 213 octets.
// Écrit ici pour garder l’outil sans dépendance. Norme ISO/IEC 18004.

const ECC_LENGTH = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26]; // par bloc, selon la version
const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
const CODEWORDS = [0, 26, 44, 70, 100, 134, 172, 196, 242, 292, 346];
const ALIGNMENT = [[], [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];
const MASKS = [
  (x, y) => (x + y) % 2,
  (x, y) => y % 2,
  (x) => x % 3,
  (x, y) => (x + y) % 3,
  (x, y) => (Math.floor(x / 3) + Math.floor(y / 2)) % 2,
  (x, y) => x * y % 2 + x * y % 3,
  (x, y) => (x * y % 2 + x * y % 3) % 2,
  (x, y) => ((x + y) % 2 + x * y % 3) % 2,
];

/** Produit dans GF(2^8), polynôme 0x11d. */
function multiply(a, b) {
  let result = 0;
  for (let i = 7; i >= 0; i--) {
    result = (result << 1) ^ ((result >>> 7) * 0x11d) ^ (((b >>> i) & 1) * a);
  }
  return result;
}

function errorCorrection(data, length) {
  let divisor = [1];
  for (let i = 0, root = 1; i < length; i++, root = multiply(root, 2)) {
    divisor = [...divisor, 0].map((value, j) => value ^ (j ? multiply(divisor[j - 1], root) : 0));
  }
  const remainder = new Array(length).fill(0);
  for (const byte of data) {
    const factor = byte ^ remainder.shift();
    remainder.push(0);
    remainder.forEach((value, i) => { remainder[i] = value ^ multiply(divisor[i + 1], factor); });
  }
  return remainder;
}

/** Données et correction, entrelacées bloc par bloc. */
function codewords(bytes, version) {
  const capacity = CODEWORDS[version] - ECC_LENGTH[version] * BLOCKS[version];
  const bits = [];
  const push = (value, length) => { for (let i = length - 1; i >= 0; i--) { bits.push((value >>> i) & 1); } };
  push(4, 4);
  push(bytes.length, version < 10 ? 8 : 16);
  bytes.forEach((byte) => push(byte, 8));
  push(0, Math.min(4, capacity * 8 - bits.length));
  while (bits.length % 8) {
    bits.push(0);
  }
  const data = [];
  for (let i = 0; i < bits.length; i += 8) {
    data.push(parseInt(bits.slice(i, i + 8).join(''), 2));
  }
  for (let pad = 0xec; data.length < capacity; pad ^= 0xec ^ 0x11) {
    data.push(pad);
  }
  const count = BLOCKS[version];
  const short = Math.floor(capacity / count);
  const blocks = [];
  for (let i = 0, start = 0; i < count; i++) {
    const length = short + (i >= count - capacity % count ? 1 : 0);
    blocks.push(data.slice(start, start += length));
  }
  const corrections = blocks.map((block) => errorCorrection(block, ECC_LENGTH[version]));
  const interleave = (lists) => Array.from({ length: Math.max(...lists.map((list) => list.length)) }, (_, i) => lists.map((list) => list[i])).flat().filter((value) => value !== undefined);
  return [...interleave(blocks), ...interleave(corrections)];
}

function bch(value, generator, length) {
  let remainder = value;
  for (let i = 0; i < length; i++) {
    remainder = (remainder << 1) ^ ((remainder >>> (length - 1)) * generator);
  }
  return value << length | remainder;
}

/** Note d’un masque : plus elle est basse, plus le code est facile à lire. */
function penalty(modules) {
  const size = modules.length;
  const lines = [...modules, ...modules.map((_, x) => modules.map((row) => row[x]))].map((line) => line.map(Number).join(''));
  let score = 0;
  for (const line of lines) {
    for (const [run] of line.matchAll(/0{5,}|1{5,}/g)) {
      score += run.length - 2;
    }
    score += 40 * [...line.matchAll(/(?=00001011101|10111010000)/g)].length;
  }
  let dark = 0;
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      dark += modules[y][x] ? 1 : 0;
      if (x && y && modules[y][x] === modules[y - 1][x] && modules[y][x] === modules[y][x - 1] && modules[y][x] === modules[y - 1][x - 1]) {
        score += 3;
      }
    }
  }
  return score + 10 * Math.floor(Math.abs(dark * 20 - size * size * 10) / (size * size));
}

function draw(data, version, mask) {
  const size = version * 4 + 17;
  const modules = Array.from({ length: size }, () => new Array(size).fill(false));
  const fixed = modules.map((row) => row.slice());
  const set = (x, y, dark) => {
    if (x >= 0 && y >= 0 && x < size && y < size) {
      modules[y][x] = Boolean(dark);
      fixed[y][x] = true;
    }
  };
  for (let i = 0; i < size; i++) {
    set(6, i, i % 2 === 0);
    set(i, 6, i % 2 === 0);
  }
  const square = (cx, cy, radius, light) => {
    for (let dy = -radius; dy <= radius; dy++) {
      for (let dx = -radius; dx <= radius; dx++) {
        set(cx + dx, cy + dy, !light.includes(Math.max(Math.abs(dx), Math.abs(dy))));
      }
    }
  };
  [[3, 3], [size - 4, 3], [3, size - 4]].forEach(([x, y]) => square(x, y, 4, [2, 4]));
  const centers = ALIGNMENT[version];
  const last = centers.length - 1;
  centers.forEach((x, i) => centers.forEach((y, j) => {
    if (!(i === 0 && j === 0) && !(i === 0 && j === last) && !(i === last && j === 0)) {
      square(x, y, 2, [1]);
    }
  }));
  const format = bch(mask, 0x537, 10) ^ 0x5412; // correction M : bits 00
  for (let i = 0; i < 15; i++) {
    const bit = (format >>> i) & 1;
    set(8, i < 6 ? i : i < 8 ? i + 1 : size - 15 + i, bit);
    set(i < 8 ? size - 1 - i : i === 8 ? 7 : 14 - i, 8, bit);
  }
  set(8, size - 8, true);
  if (version >= 7) {
    const information = bch(version, 0x1f25, 12);
    for (let i = 0; i < 18; i++) {
      const [a, b] = [size - 11 + i % 3, Math.floor(i / 3)];
      set(a, b, (information >>> i) & 1);
      set(b, a, (information >>> i) & 1);
    }
  }
  let index = 0;
  for (let right = size - 1; right >= 1; right -= 2) {
    if (right === 6) {
      right = 5;
    }
    for (let step = 0; step < size; step++) {
      const y = (right + 1) & 2 ? step : size - 1 - step;
      for (const x of [right, right - 1]) {
        if (!fixed[y][x]) {
          const bit = index < data.length * 8 ? (data[index >>> 3] >>> (7 - (index & 7))) & 1 : 0;
          modules[y][x] = Boolean(bit ^ (MASKS[mask](x, y) === 0 ? 1 : 0));
          index++;
        }
      }
    }
  }
  return modules;
}

/** Lignes de booléens (true : noir), sans marge ; null si le texte est trop long. mask : pour les tests. */
export function qrCode(text, mask = null) {
  const bytes = [...new TextEncoder().encode(text)];
  const version = CODEWORDS.findIndex((total, v) => v && bytes.length + (v < 10 ? 2 : 3) <= total - ECC_LENGTH[v] * BLOCKS[v]);
  if (version < 0) {
    return null;
  }
  const data = codewords(bytes, version);
  const candidates = (mask === null ? [0, 1, 2, 3, 4, 5, 6, 7] : [mask]).map((number) => draw(data, version, number));
  return candidates.reduce((best, candidate) => (penalty(candidate) < penalty(best) ? candidate : best));
}

/** Dessin pour le terminal, noir sur blanc quel que soit son thème, avec la marge de 4 exigée. */
export function qrText(modules) {
  const size = modules.length + 8;
  const dark = (x, y) => Boolean(modules[y - 4]?.[x - 4]);
  const lines = [];
  for (let y = 0; y < size; y += 2) {
    let line = '';
    for (let x = 0; x < size; x++) {
      line += [' ', '▄', '▀', '█'][(dark(x, y) ? 2 : 0) + (dark(x, y + 1) ? 1 : 0)];
    }
    lines.push('\x1b[38;5;16;48;5;231m' + line + '\x1b[0m');
  }
  return lines.join('\n');
}
