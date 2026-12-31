(function () {
  'use strict';

  const config = window.JUKEBOX || null;
  let tracks = config && Array.isArray(config.tracks) ? config.tracks.slice() : [];
  let currentIndex = -1;
  let player = null;
  let playerReady = false;
  let playWhenReady = false;
  let mode = 'sequential';

  function setNowPlaying(message) {
    const element = document.getElementById('now-playing');
    if (element) {
      element.textContent = message;
    }
  }

  function randomIndex(except) {
    if (tracks.length <= 1) {
      return 0;
    }
    if (except < 0) {
      return Math.floor(Math.random() * tracks.length);
    }
    let index = except;
    while (index === except) {
      index = Math.floor(Math.random() * tracks.length);
    }
    return index;
  }

  function updateModeButtons() {
    document.querySelectorAll('[data-mode]').forEach(function (button) {
      const active = button.dataset.mode === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function updateTrackUI() {
    const current = tracks[currentIndex];
    document.querySelectorAll('.track-item').forEach(function (item) {
      item.classList.toggle('active', Boolean(current && Number(item.dataset.id) === current.id));
    });
    if (current) {
      setNowPlaying('Sélection : ' + current.title);
    }
  }

  function updatePositions() {
    const list = document.getElementById('track-list');
    if (!list) {
      return;
    }
    Array.from(list.children).forEach(function (item, index) {
      const position = item.querySelector('.track-position');
      if (position) {
        position.textContent = String(index + 1);
      }
    });
  }

  function reorderTracks(ids) {
    const byId = new Map(tracks.map(function (track) {
      return [Number(track.id), track];
    }));
    const reordered = ids.map(function (id) {
      return byId.get(Number(id));
    });
    if (reordered.length !== tracks.length || reordered.some(function (track) { return !track; })) {
      return;
    }
    const activeId = tracks[currentIndex] ? tracks[currentIndex].id : null;
    tracks = reordered;
    currentIndex = activeId === null ? 0 : tracks.findIndex(function (track) {
      return track.id === activeId;
    });
    updatePositions();
    updateTrackUI();
  }

  function playIndex(index, autoplay) {
    if (index < 0 || index >= tracks.length) {
      return;
    }
    currentIndex = index;
    const track = tracks[index];
    updateTrackUI();
    if (playerReady && player) {
      playWhenReady = false;
      if (autoplay === false) {
        player.cueVideoById(track.videoId);
      } else {
        player.loadVideoById(track.videoId);
      }
    } else if (autoplay !== false) {
      playWhenReady = true;
    }
  }

  function playNext() {
    if (!tracks.length) {
      return;
    }
    if (mode === 'random') {
      playIndex(randomIndex(currentIndex), true);
    } else if (currentIndex < tracks.length - 1) {
      playIndex(currentIndex + 1, true);
    } else {
      setNowPlaying('Fin de la playlist.');
    }
  }

  function createPlayer() {
    if (player || !tracks.length || !document.getElementById('youtube-player')) {
      return;
    }
    const initial = tracks[currentIndex] || tracks[0];
    player = new window.YT.Player('youtube-player', {
      videoId: initial.videoId,
      playerVars: {
        autoplay: 0,
        rel: 0,
        origin: window.location.origin
      },
      events: {
        onReady: function () {
          playerReady = true;
          updateTrackUI();
          if (playWhenReady) {
            playWhenReady = false;
            player.loadVideoById(tracks[currentIndex].videoId);
          }
        },
        onStateChange: function (event) {
          if (event.data === window.YT.PlayerState.ENDED) {
            playNext();
          }
        },
        onError: function () {
          setNowPlaying('Cette vidéo YouTube ne peut pas être lue.');
        }
      }
    });
  }

  function loadYouTube() {
    if (window.YT && window.YT.Player) {
      createPlayer();
      return;
    }
    const previousCallback = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = function () {
      if (typeof previousCallback === 'function') {
        previousCallback();
      }
      createPlayer();
    };
    const script = document.createElement('script');
    script.src = 'https://www.youtube.com/iframe_api';
    script.async = true;
    script.onerror = function () {
      setNowPlaying('L’API YouTube n’a pas pu être chargée.');
    };
    document.head.appendChild(script);
  }

  function restoreMode() {
    if (!config || !config.playlistHash) {
      return;
    }
    try {
      const saved = window.localStorage.getItem('jukebox-mode-' + config.playlistHash);
      if (saved === 'sequential' || saved === 'random') {
        mode = saved;
      }
    } catch (error) {
      mode = 'sequential';
    }
  }

  function bindPlayerControls() {
    document.querySelectorAll('[data-mode]').forEach(function (button) {
      button.addEventListener('click', function () {
        mode = button.dataset.mode === 'random' ? 'random' : 'sequential';
        try {
          window.localStorage.setItem('jukebox-mode-' + config.playlistHash, mode);
        } catch (error) {
          setNowPlaying('Le mode ne pourra pas être mémorisé sur ce navigateur.');
        }
        updateModeButtons();
        setNowPlaying(mode === 'random' ? 'Mode aléatoire activé.' : 'Lecture dans l’ordre de la playlist.');
      });
    });

    document.querySelectorAll('.track-play').forEach(function (button) {
      button.addEventListener('click', function () {
        const id = Number(button.dataset.trackId);
        const index = tracks.findIndex(function (track) {
          return track.id === id;
        });
        playIndex(index, true);
      });
    });

    const toggle = document.getElementById('play-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        if (!tracks.length) {
          return;
        }
        if (!playerReady || !player) {
          playWhenReady = true;
          return;
        }
        if (player.getPlayerState() === window.YT.PlayerState.PLAYING) {
          player.pauseVideo();
        } else {
          player.playVideo();
        }
      });
    }

    const next = document.getElementById('next-track');
    if (next) {
      next.addEventListener('click', playNext);
    }
  }

  function initReorder() {
    const list = document.getElementById('track-list');
    const status = document.getElementById('reorder-status');
    if (!list) {
      return;
    }

    let dragged = null;
    let activeHandle = null;
    let activePointer = null;
    let originalIds = [];
    let changed = false;

    function getIds() {
      return Array.from(list.children).map(function (item) {
        return Number(item.dataset.id);
      });
    }

    function restoreDom(ids) {
      const items = new Map(Array.from(list.children).map(function (item) {
        return [Number(item.dataset.id), item];
      }));
      ids.forEach(function (id) {
        const item = items.get(Number(id));
        if (item) {
          list.appendChild(item);
        }
      });
      updatePositions();
    }

    async function saveOrder(previousIds) {
      const ids = getIds();
      if (ids.join(',') === previousIds.join(',')) {
        return;
      }
      list.classList.add('saving');
      if (status) {
        status.textContent = 'Enregistrement de l’ordre…';
      }
      try {
        const response = await fetch(config.reorderUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': config.csrf
          },
          body: JSON.stringify({ session: config.playlistHash, ids: ids })
        });
        let data = {};
        try {
          data = await response.json();
        } catch (error) {
          data = {};
        }
        if (!response.ok) {
          throw new Error(data.error || 'L’ordre n’a pas pu être enregistré.');
        }
        reorderTracks(ids);
        if (status) {
          status.textContent = 'Ordre enregistré.';
        }
      } catch (error) {
        restoreDom(previousIds);
        reorderTracks(previousIds);
        if (status) {
          status.textContent = error.message || 'L’ordre n’a pas pu être enregistré.';
        }
      } finally {
        list.classList.remove('saving');
      }
    }

    function moveDrag(event) {
      if (!dragged || event.pointerId !== activePointer) {
        return;
      }
      event.preventDefault();
      const element = document.elementFromPoint(event.clientX, event.clientY);
      const target = element ? element.closest('.track-item') : null;
      if (!target || target === dragged || target.parentElement !== list) {
        return;
      }
      const rect = target.getBoundingClientRect();
      const after = event.clientY >= rect.top + rect.height / 2;
      const reference = after ? target.nextElementSibling : target;
      if (reference !== dragged) {
        list.insertBefore(dragged, reference);
        changed = true;
        updatePositions();
      }
    }

    function finishDrag(event) {
      if (!dragged || event.pointerId !== activePointer) {
        return;
      }
      const handle = activeHandle;
      const item = dragged;
      const previousIds = originalIds;
      const shouldSave = event.type === 'pointerup' && changed;
      handle.removeEventListener('pointermove', moveDrag);
      handle.removeEventListener('pointerup', finishDrag);
      handle.removeEventListener('pointercancel', finishDrag);
      if (handle.hasPointerCapture(event.pointerId)) {
        handle.releasePointerCapture(event.pointerId);
      }
      item.classList.remove('dragging');
      dragged = null;
      activeHandle = null;
      activePointer = null;
      changed = false;
      if (shouldSave) {
        saveOrder(previousIds);
      } else if (event.type === 'pointercancel') {
        restoreDom(previousIds);
      }
    }

    function startDrag(event) {
      if (dragged || list.classList.contains('saving') || (event.pointerType === 'mouse' && event.button !== 0)) {
        return;
      }
      event.preventDefault();
      const handle = event.currentTarget;
      dragged = handle.closest('.track-item');
      activeHandle = handle;
      activePointer = event.pointerId;
      originalIds = getIds();
      changed = false;
      dragged.classList.add('dragging');
      handle.setPointerCapture(event.pointerId);
      handle.addEventListener('pointermove', moveDrag);
      handle.addEventListener('pointerup', finishDrag);
      handle.addEventListener('pointercancel', finishDrag);
    }

    list.querySelectorAll('.drag-handle').forEach(function (handle) {
      handle.addEventListener('pointerdown', startDrag);
      handle.addEventListener('keydown', function (event) {
        if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
          return;
        }
        event.preventDefault();
        if (list.classList.contains('saving')) {
          return;
        }
        const item = handle.closest('.track-item');
        const previousIds = getIds();
        if (event.key === 'ArrowUp' && item.previousElementSibling) {
          list.insertBefore(item, item.previousElementSibling);
        } else if (event.key === 'ArrowDown' && item.nextElementSibling) {
          list.insertBefore(item, item.nextElementSibling.nextElementSibling);
        } else {
          return;
        }
        updatePositions();
        saveOrder(previousIds);
      });
    });
  }

  function initConfirmations() {
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (!window.confirm(form.dataset.confirm)) {
          event.preventDefault();
        }
      });
    });
  }

  function initShare() {
    const button = document.getElementById('copy-share');
    const input = document.getElementById('share-url');
    if (!button || !input) {
      return;
    }
    button.addEventListener('click', async function () {
      input.value = new URL('index.php?session=' + encodeURIComponent(input.dataset.hash), window.location.href).href;
      input.focus();
      input.select();
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(input.value);
        } else if (!document.execCommand('copy')) {
          throw new Error('Copie impossible');
        }
        button.textContent = 'Lien copié';
      } catch (error) {
        button.textContent = 'Lien sélectionné';
      }
      window.setTimeout(function () {
        button.textContent = 'Copier le lien';
      }, 2000);
    });
  }

  function init() {
    initConfirmations();
    initShare();
    if (!config) {
      return;
    }
    restoreMode();
    currentIndex = tracks.length ? (mode === 'random' ? randomIndex(-1) : 0) : -1;
    bindPlayerControls();
    updateModeButtons();
    updateTrackUI();
    if (tracks.length) {
      loadYouTube();
    }
    if (config.isOwner) {
      initReorder();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}());
