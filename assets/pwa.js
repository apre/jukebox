(function () {
  'use strict';

  // Absent sans HTTPS, sauf sur localhost : le site marche alors comme avant.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('sw.js').catch(function (error) {
      console.warn('Service worker non installé :', error);
    });
  }

  // Émis par Chrome, Edge et Samsung Internet quand l’application peut être installée.
  const button = document.getElementById('install-app');
  let installPrompt = null;
  window.addEventListener('beforeinstallprompt', function (event) {
    installPrompt = event;
    if (button) {
      button.hidden = false;
    }
  });
  if (button) {
    button.addEventListener('click', function () {
      // Une invitation ne sert qu’une fois ; le navigateur en émet une autre si besoin.
      button.hidden = true;
      if (installPrompt) {
        installPrompt.prompt();
        installPrompt = null;
      }
    });
  }
}());
