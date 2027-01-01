'use strict';

// Service worker : affiche offline.html quand une page ne peut pas être chargée.
// Aucune page du site n’est mise en cache : elles dépendent du compte connecté.
// Change ce nom à chaque modification de offline.html.
const CACHE = 'jukebox-offline-1';
const OFFLINE = 'offline.html';

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(CACHE).then(function (cache) {
    return cache.add(new Request(OFFLINE, { cache: 'reload' }));
  }).then(function () {
    return self.skipWaiting();
  }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (names) {
    return Promise.all(names.filter(function (name) {
      return name.startsWith('jukebox-') && name !== CACHE;
    }).map(function (name) {
      return caches.delete(name);
    }));
  }).then(function () {
    return self.clients.claim();
  }));
});

self.addEventListener('fetch', function (event) {
  // Les formulaires (POST), les fichiers et YouTube passent sans intermédiaire.
  if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
    return;
  }
  event.respondWith(fetch(event.request).catch(function () {
    return caches.match(OFFLINE).then(function (page) {
      return page || Response.error();
    });
  }));
});
