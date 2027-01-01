// Mot de passe qui ouvre les fichiers audio : connexion (login.php) et changement (settings.php).
// Le formulaire part toujours, même si ce calcul échoue : il faudra alors « jb pair ».

const TIMEOUT = 8000; // ms, pour un téléphone lent

async function prepare(form, module) {
  const data = form.dataset;
  const value = function (name) { return form.elements[name].value; };
  if (data.audioPassword === 'login') {
    await module.rememberPassword(value('email'), value('password'));
  } else if (value('password') === value('password_confirmation')) {
    form.elements.audio_key.value = await module.resealPassword(Number(data.account), data.email, data.key, value('current_password'), value('password'));
  }
}

const form = document.querySelector('form[data-audio-password]');
if (form && window.isSecureContext && window.crypto.subtle && window.indexedDB) {
  const loading = import(new URL(form.dataset.module, document.baseURI).href);
  if (form.dataset.audioPassword === 'login') {
    // Reste d’une connexion précédente, jamais utilisé.
    loading.then(function (module) { return module.forgetPassword(); }).catch(function () {});
  }
  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) {
      return;
    }
    button.disabled = true;
    const late = new Promise(function (resolve) { window.setTimeout(resolve, TIMEOUT); });
    await Promise.race([loading.then(function (module) { return prepare(form, module); }), late]).catch(function () {});
    form.submit();
  });
  // Retour en arrière : la page revient telle qu’elle était, bouton compris.
  window.addEventListener('pageshow', function () {
    form.querySelector('button[type="submit"]').disabled = false;
  });
}
