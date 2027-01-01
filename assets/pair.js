// Page pair.php : reçoit la clé de « jb pair » par le fragment de l’adresse, ou collée à la main.

const WAITING = 'jukebox-pair'; // garde le code dans cet onglet, le temps de se connecter
const section = document.getElementById('pair');
const form = document.getElementById('pair-form');

/** Retire le code de la barre d’adresse et de l’historique, puis le renvoie. */
function takeCode() {
  let code = window.location.hash.slice(1);
  if (code) {
    window.history.replaceState(null, '', window.location.pathname);
  }
  try {
    if (!form && code) {
      window.sessionStorage.setItem(WAITING, code);
    } else if (form) {
      code = code || window.sessionStorage.getItem(WAITING) || '';
      window.sessionStorage.removeItem(WAITING);
    }
  } catch (error) {
    return code; // stockage refusé : il faudra rouvrir le lien après la connexion
  }
  return code;
}

function start() {
  const code = takeCode();
  if (!form) {
    return;
  }
  const input = document.getElementById('pair-code');
  const status = document.getElementById('pair-status');
  const button = form.querySelector('button');
  if (code) {
    input.value = code;
    button.focus();
  }
  const keep = document.getElementById('pair-keep');
  const password = document.getElementById('pair-password');
  if (keep) {
    keep.onchange = function () {
      document.getElementById('pair-keep-details').hidden = !keep.checked;
      password.required = keep.checked;
      if (keep.checked) {
        password.focus();
      }
    };
    keep.onchange(); // un navigateur peut recocher la case au rechargement
  }
  form.onsubmit = async function (event) {
    event.preventDefault();
    button.disabled = true;
    status.textContent = 'Autorisation…';
    try {
      if (!window.isSecureContext || !window.crypto.subtle || !window.indexedDB) {
        throw new Error('il faut ouvrir le site en HTTPS');
      }
      const module = await import(new URL(section.dataset.module, document.baseURI).href);
      const storage = module.openStorage({ account: Number(section.dataset.account), email: section.dataset.email, csrf: section.dataset.csrf });
      await storage.pair(input.value, keep && keep.checked ? password.value : '');
      input.value = '';
      if (keep) {
        password.value = '';
      }
      form.hidden = true;
      status.textContent = 'C’est fait : ce navigateur lit maintenant tes fichiers audio.';
      document.getElementById('pair-done').hidden = false;
    } catch (error) {
      status.textContent = 'Autorisation impossible : ' + error.message + '.';
    } finally {
      button.disabled = false;
    }
  };
}

start();
// Lien ouvert alors que la page l’était déjà : seul le fragment change.
window.addEventListener('hashchange', function () {
  if (window.location.hash.length > 1) {
    start();
  }
});
