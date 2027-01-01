// Pilotage au clavier : raccourcis, console de commandes et lecteur ASCII.
(function () {
  'use strict';

  const root = document.documentElement;
  const player = function () { return window.JukeboxPlayer || null; };
  const THEMES = ['auto', 'light', 'dark', 'synthwave', 'terminal', 'amber', 'ice'];
  const ASCII_THEMES = ['terminal', 'amber', 'ice'];
  const OPEN_KEY = 'jukebox-console';
  const history = [];
  let historyIndex = 0;
  let consoleElement = null;
  let output = null;
  let input = null;

  function csrf() {
    const field = document.querySelector('input[name="csrf"]');
    return field ? field.value : '';
  }

  function isLoggedIn() {
    return Boolean(document.querySelector('form[action="logout.php"]'));
  }

  function plain(text) {
    return String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
  }

  function clock(seconds) {
    const total = Math.max(0, Math.floor(seconds));
    return Math.floor(total / 60) + ':' + String(total % 60).padStart(2, '0');
  }

  function applyTheme(name) {
    root.dataset.theme = name;
    root.classList.toggle('ascii', ASCII_THEMES.includes(name));
  }

  function applyAutoplay(enabled) {
    root.dataset.autoplay = enabled ? 'on' : 'off';
    if (player()) {
      player().setAutoplay(enabled);
    }
  }

  // --- Affichage de la console ---

  function print(text, kind) {
    const line = document.createElement('div');
    if (kind) {
      line.className = 'console-' + kind;
    }
    line.textContent = text;
    output.appendChild(line);
    while (output.childElementCount > 300) {
      output.firstElementChild.remove();
    }
    output.scrollTop = output.scrollHeight;
  }

  function rememberOpen(open) {
    try {
      window.sessionStorage.setItem(OPEN_KEY, open ? '1' : '0');
    } catch (error) {
      return;
    }
  }

  function wasOpen() {
    try {
      return window.sessionStorage.getItem(OPEN_KEY);
    } catch (error) {
      return null;
    }
  }

  function openConsole(focus) {
    if (!consoleElement) {
      buildConsole();
    }
    consoleElement.hidden = false;
    root.classList.add('has-console');
    rememberOpen(true);
    if (focus) {
      input.focus();
    }
  }

  function closeConsole() {
    consoleElement.hidden = true;
    root.classList.remove('has-console');
    rememberOpen(false);
    input.blur();
  }

  function buildConsole() {
    consoleElement = document.createElement('section');
    consoleElement.className = 'console';
    consoleElement.setAttribute('aria-label', 'Console');

    output = document.createElement('div');
    output.className = 'console-output';
    output.setAttribute('role', 'log');
    output.tabIndex = -1;

    const form = document.createElement('form');
    form.className = 'console-form';
    const label = document.createElement('label');
    label.htmlFor = 'console-input';
    label.textContent = 'jukebox:~$';
    input = document.createElement('input');
    input.id = 'console-input';
    input.type = 'text';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('autocapitalize', 'off');
    input.placeholder = 'help';
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'console-close';
    close.textContent = '[x]';
    close.setAttribute('aria-label', 'Fermer la console');
    close.addEventListener('click', closeConsole);

    form.append(label, input, close);
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      const line = input.value.trim();
      input.value = '';
      run(line);
    });
    input.addEventListener('keydown', onConsoleKey);
    consoleElement.append(output, form);
    document.body.appendChild(consoleElement);
    new ResizeObserver(function () {
      root.style.setProperty('--console-height', consoleElement.offsetHeight + 'px');
    }).observe(consoleElement);
  }

  function onConsoleKey(event) {
    if (event.key === 'Escape') {
      // Les autres composants de la page ferment aussi leurs panneaux sur Échap.
      event.stopPropagation();
      closeConsole();
    } else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
      event.preventDefault();
      historyIndex = Math.min(history.length, Math.max(0, historyIndex + (event.key === 'ArrowUp' ? -1 : 1)));
      input.value = history[historyIndex] || '';
    } else if (event.key === 'Tab' && !event.shiftKey && input.value.trim() !== '') {
      event.preventDefault();
      complete();
    }
  }

  function complete() {
    const words = input.value.trimStart().split(/\s+/);
    let pool = words.length === 1 ? Object.keys(COMMANDS) : [];
    if (words.length === 2 && words[0] === 'theme') {
      pool = THEMES;
    } else if (words.length === 2 && words[0] === 'auto') {
      pool = ['on', 'off'];
    }
    const last = words[words.length - 1];
    const matches = pool.filter(function (word) { return word.startsWith(last); });
    if (matches.length === 1) {
      words[words.length - 1] = matches[0];
      input.value = words.join(' ') + ' ';
    } else if (matches.length > 1) {
      print(matches.join('  '));
    }
  }

  // --- Données de la page ---

  function playlistsIn(page) {
    return Array.from(page.querySelectorAll('.playlist-card')).map(function (card) {
      const link = card.querySelector('h3 a');
      const details = card.querySelector('p');
      return { name: link.textContent, href: link.getAttribute('href'), details: details ? details.textContent : '' };
    });
  }

  async function playlists() {
    if (document.querySelector('.playlist-section')) {
      return playlistsIn(document);
    }
    const response = await fetch('index.php', { credentials: 'same-origin' });
    if (!response.ok) {
      throw new Error('Impossible de lire les playlists.');
    }
    return playlistsIn(new DOMParser().parseFromString(await response.text(), 'text/html'));
  }

  /** Trouve un élément par son numéro affiché, sinon par une partie de son nom. */
  function pick(items, query, name) {
    if (/^\d+$/.test(query)) {
      return Number(query) >= 1 && Number(query) <= items.length ? Number(query) - 1 : -1;
    }
    const wanted = plain(query);
    return items.findIndex(function (item) { return plain(name(item)).includes(wanted); });
  }

  function needPlayer() {
    if (!player() || !player().tracks().length) {
      throw new Error('Ouvre d’abord une playlist avec des pistes : ls, puis cd <numéro>.');
    }
    return player();
  }

  function submitForm(selector, fieldName, value, missing) {
    const form = document.querySelector(selector);
    if (!form) {
      throw new Error(missing);
    }
    form.elements[fieldName].value = value;
    form.requestSubmit();
  }

  async function saveSetting(name, value) {
    const response = await fetch('tr_settings.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      body: new URLSearchParams({ action: 'preferences', csrf: csrf(), [name]: value })
    });
    if (!response.ok) {
      throw new Error('Le réglage n’a pas pu être enregistré.');
    }
  }

  // --- Commandes : nom => [arguments, aide, fonction] ---

  const COMMANDS = {
    help: ['', 'affiche cette aide', function () {
      Object.keys(COMMANDS).forEach(function (name) {
        print('  ' + (name + ' ' + COMMANDS[name][0]).padEnd(20) + COMMANDS[name][1]);
      });
      if (root.dataset.shortcuts === 'on') {
        print('Raccourcis : espace lecture/pause, n/p suivante/précédente, j/k liste, r aléatoire, / chercher, : console');
      }
    }],
    ls: ['', 'liste les pistes, ou les playlists à l’accueil', async function () {
      if (player()) {
        const tracks = player().tracks();
        tracks.forEach(function (track, index) {
          const mark = index === player().index() ? '>' : ' ';
          print(mark + String(index + 1).padStart(3) + '  ' + track.title + '  ' + clock(track.duration));
        });
        print(tracks.length + ' piste(s)');
        return;
      }
      await COMMANDS.playlists[2]();
    }],
    playlists: ['', 'liste les playlists', async function () {
      const items = await playlists();
      items.forEach(function (item, index) {
        print(String(index + 1).padStart(4) + '  ' + item.name + '  (' + item.details + ')');
      });
      print(items.length + ' playlist(s)');
    }],
    cd: ['<n|nom|..>', 'ouvre une playlist, « cd .. » revient à l’accueil', async function (query) {
      if (query === '' || query === '..' || query === '~' || query === '/') {
        window.location.href = 'index.php';
        return;
      }
      const items = await playlists();
      const index = pick(items, query, function (item) { return item.name; });
      if (index < 0) {
        throw new Error('cd: playlist introuvable : ' + query);
      }
      print('Ouverture de « ' + items[index].name + ' »…');
      window.location.href = items[index].href;
    }],
    play: ['[n|titre]', 'lit une piste, ou reprend la lecture', function (query) {
      const current = needPlayer();
      if (query === '') {
        if (!current.progress().playing) {
          current.toggle();
        }
        return;
      }
      const index = pick(current.tracks(), query, function (track) { return track.title; });
      if (index < 0) {
        throw new Error('play: piste introuvable : ' + query);
      }
      current.play(index);
      print('> ' + current.tracks()[index].title);
    }],
    pause: ['', 'met en pause', function () {
      if (needPlayer().progress().playing) {
        player().toggle();
      }
    }],
    next: ['', 'piste suivante', function () { needPlayer().next(); }],
    prev: ['', 'piste précédente', function () { needPlayer().previous(); }],
    random: ['', 'lecture aléatoire', function () { needPlayer().setMode('random'); print('Mode aléatoire.'); }],
    order: ['', 'lecture dans l’ordre', function () { needPlayer().setMode('sequential'); print('Dans l’ordre.'); }],
    auto: ['[on|off]', 'lecture automatique à l’ouverture', async function (value) {
      if (value !== '' && value !== 'on' && value !== 'off') {
        throw new Error('Usage : auto [on|off]');
      }
      const previous = root.dataset.autoplay !== 'off';
      const enabled = value === '' ? !previous : value === 'on';
      applyAutoplay(enabled);
      if (!isLoggedIn()) {
        print('Lecture automatique ' + (enabled ? 'activée' : 'désactivée') + ', jusqu’au prochain chargement. Connecte-toi pour la garder.');
        return;
      }
      try {
        await saveSetting('autoplay', enabled ? 'on' : 'off');
      } catch (error) {
        applyAutoplay(previous);
        throw error;
      }
      print('Lecture automatique ' + (enabled ? 'activée' : 'désactivée') + ' pour les prochaines ouvertures.');
    }],
    add: ['<url>', 'ajoute une vidéo YouTube à ta playlist', function (url) {
      if (url === '') {
        throw new Error('Usage : add <url YouTube>');
      }
      submitForm('form[action="play_tr.php"]', 'url', url, 'add: ouvre d’abord une de tes playlists.');
    }],
    yt: ['<texte>', 'cherche sur YouTube', function (query) {
      if (query.length < 2) {
        throw new Error('Usage : yt <texte>');
      }
      const toggle = document.getElementById('discovery-toggle');
      if (toggle && toggle.getAttribute('aria-expanded') !== 'true') {
        toggle.click();
      }
      submitForm('#youtube-search-form', 'q', query, 'yt: ouvre d’abord une de tes playlists.');
    }],
    mk: ['<nom>', 'crée une playlist privée', function (name) {
      if (name === '') {
        throw new Error('Usage : mk <nom>');
      }
      submitForm('form[action="tr_session.php"]', 'nom', name, 'mk: connecte-toi d’abord.');
    }],
    theme: ['[nom]', 'change de thème : ' + THEMES.join(', '), async function (name) {
      if (name === '') {
        print('Thème actuel : ' + root.dataset.theme + '. Disponibles : ' + THEMES.join(', '));
        return;
      }
      if (!THEMES.includes(name)) {
        throw new Error('theme: inconnu : ' + name);
      }
      const previous = root.dataset.theme;
      applyTheme(name);
      if (!isLoggedIn()) {
        print('Thème ' + name + ', jusqu’au prochain chargement. Connecte-toi pour le garder.');
        return;
      }
      try {
        await saveSetting('theme', name);
      } catch (error) {
        applyTheme(previous);
        throw error;
      }
      print('Thème ' + name + ' enregistré dans ton compte.');
    }],
    whoami: ['', 'affiche ton nom', function () {
      const name = document.querySelector('.account-name');
      print(name ? name.textContent : 'visiteur');
    }],
    settings: ['', 'ouvre les réglages', function () { window.location.href = 'settings.php'; }],
    admin: ['', 'ouvre l’administration', function () { window.location.href = 'admin.php'; }],
    logout: ['', 'déconnecte', function () {
      const form = document.querySelector('form[action="logout.php"]');
      if (!form) {
        throw new Error('logout: tu n’es pas connecté.');
      }
      form.requestSubmit();
    }],
    clear: ['', 'vide l’écran', function () { output.textContent = ''; }],
    exit: ['', 'ferme la console', function () { closeConsole(); }]
  };

  async function run(line) {
    if (line === '') {
      return;
    }
    history.push(line);
    historyIndex = history.length;
    print('$ ' + line, 'command');
    const name = line.split(/\s+/)[0].toLowerCase();
    if (!Object.prototype.hasOwnProperty.call(COMMANDS, name)) {
      print(name + ': commande inconnue. Tape help.', 'error');
      return;
    }
    try {
      await COMMANDS[name][2](line.slice(name.length).trim());
    } catch (error) {
      print(error.message, 'error');
    }
  }

  // --- Raccourcis ---

  function moveInTracks(step) {
    const buttons = Array.from(document.querySelectorAll('.track-item:not([hidden]) .track-play'));
    if (!buttons.length) {
      return;
    }
    let index = buttons.indexOf(document.activeElement);
    if (index < 0) {
      index = buttons.findIndex(function (button) { return button.closest('.track-item').classList.contains('active'); });
      index = step > 0 ? index - 1 : index + 1;
    }
    buttons[Math.min(buttons.length - 1, Math.max(0, index + step))].focus();
  }

  function onShortcut(event) {
    if (root.dataset.shortcuts !== 'on' || event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) {
      return;
    }
    const target = event.target;
    if (target.closest('input, select, textarea, [contenteditable]')) {
      return;
    }
    const current = player();
    const actions = {
      ':': function () { openConsole(true); },
      '?': function () { openConsole(true); run('help'); }
    };
    if (current && current.tracks().length) {
      actions.n = function () { current.next(); };
      actions.p = function () { current.previous(); };
      actions.r = function () { current.setMode(current.mode() === 'random' ? 'sequential' : 'random'); };
      actions.j = function () { moveInTracks(1); };
      actions.k = function () { moveInTracks(-1); };
      actions['/'] = function () { document.getElementById('track-search-input').focus(); };
      // Espace garde son rôle habituel sur un bouton ou un lien.
      if (!target.closest('button, a, summary')) {
        actions[' '] = function () { current.toggle(); };
      }
    }
    if (Object.prototype.hasOwnProperty.call(actions, event.key)) {
      event.preventDefault();
      actions[event.key]();
    }
  }

  // --- Lecteur ASCII ---

  function startAsciiPlayer() {
    const anchor = document.getElementById('now-playing');
    if (!anchor || !player() || !player().tracks().length) {
      return;
    }
    const screen = document.createElement('pre');
    screen.className = 'ascii-player';
    screen.setAttribute('aria-hidden', 'true');
    anchor.after(screen);
    const still = window.matchMedia('(prefers-reduced-motion: reduce)');
    // Décoratif : le son du lecteur YouTube n’est pas accessible à la page.
    const levels = ' .:-=+*#';

    function draw() {
      if (document.hidden || !root.classList.contains('ascii')) {
        return;
      }
      const state = player().progress();
      const width = 30;
      const filled = state.duration > 0 ? Math.min(width, Math.round(width * state.current / state.duration)) : 0;
      let wave = '';
      for (let i = 0; i < 16; i += 1) {
        wave += state.playing && !still.matches ? levels[Math.floor(Math.random() * levels.length)] : '.';
      }
      screen.textContent = (state.playing ? '|> ' : '|| ') + '[' + '#'.repeat(filled) + '-'.repeat(width - filled) + '] '
        + clock(state.current) + '/' + clock(state.duration) + '  ' + wave;
    }
    draw();
    window.setInterval(draw, 250);
  }

  function initThemePreview() {
    const form = document.getElementById('settings-form');
    if (form) {
      form.addEventListener('change', function (event) {
        if (event.target.name === 'theme') {
          applyTheme(event.target.value);
        } else if (event.target.name === 'crt') {
          root.dataset.crt = event.target.value;
        }
      });
    }
  }

  function init() {
    initThemePreview();
    startAsciiPlayer();
    document.addEventListener('keydown', onShortcut);
    // Ouverte d’office dans les thèmes terminal, sauf si elle a été fermée.
    if (wasOpen() === '1' || (wasOpen() === null && root.classList.contains('ascii'))) {
      openConsole(false);
      print('Jukebox. Tape help pour la liste des commandes.');
    }
  }

  // app.js, chargé avant avec defer, a déjà préparé le lecteur.
  init();
}());
