// Section « Fichiers audio sur cet appareil » des réglages : autorisation et cache de ce navigateur.

const section = document.getElementById('device-audio');

function megabytes(size) {
  return size >= 1024 ** 3
    ? (size / 1024 ** 3).toFixed(1).replace('.', ',') + ' Go'
    : (size / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo';
}

function show(name, text) {
  document.getElementById('device-' + name).textContent = text;
}

async function showState(storage) {
  const state = await storage.cacheState();
  const estimate = navigator.storage && navigator.storage.estimate ? await navigator.storage.estimate().catch(function () { return {}; }) : {};
  show('files', state
    ? state.count + (state.total === null ? '' : ' sur ' + state.total) + (state.count ? ', ' + megabytes(state.size) : '')
    : 'ce navigateur ne permet pas d’en garder');
  show('free', estimate.quota ? 'environ ' + megabytes(Math.max(0, estimate.quota - estimate.usage)) : 'inconnue');
  document.getElementById('device-clear').hidden = !state || state.count === 0;
}

async function start() {
  if (!window.isSecureContext || !window.crypto.subtle || !window.indexedDB) {
    show('access', 'impossible ici : il faut ouvrir le site en HTTPS');
    show('files', 'aucun');
    show('free', 'inconnue');
    return;
  }
  const module = await import(new URL(section.dataset.module, document.baseURI).href);
  const storage = module.openStorage({ account: Number(section.dataset.account), csrf: section.dataset.csrf });
  const clear = document.getElementById('device-clear');
  clear.addEventListener('click', async function () {
    clear.disabled = true;
    await storage.clearCache().catch(function () {});
    await showState(storage);
    clear.disabled = false;
  });
  await showState(storage);
  const isAuthorized = await storage.isAuthorized().catch(function () { return null; });
  show('access', isAuthorized === null ? 'inconnue, le site ne répond pas' : isAuthorized ? 'autorisé à lire tes fichiers' : 'pas encore autorisé');
  document.getElementById('device-pair').hidden = isAuthorized !== false;
}

start().catch(function () { show('access', 'inconnue, recharge la page'); });
