/*
 * The furni detail stage: turn it, choose its state, pause it. The page hands over every picture address
 * (built by the SDK from the item's own render metadata); this only picks one and swaps the <img>.
 * No request is made here except the picture itself, and nothing is built from the visitor's input.
 */
(function () {
  'use strict';

  /** What to show for a direction index, state id and play/pause: the address, and the words for a screen reader. */
  function view(data, index, state, playing) {
    var d = data.directions.length ? data.directions[index] : 'x';
    var urls = data.urls[d + ':' + state];
    if (!urls) { return null; }
    var info = null;
    for (var i = 0; i < data.states.length; i++) { if (data.states[i].id === state) { info = data.states[i]; } }
    var parts = [];
    if (data.directions.length > 1) { parts.push('Facing ' + (index + 1) + ' of ' + data.directions.length); }
    if (data.states.length > 1 && info) { parts.push(info.label.toLowerCase()); }
    if (urls.animated) { parts.push(playing ? 'playing' : 'paused'); }
    return { src: urls.animated && playing ? urls.animated : urls.still, canAnimate: !!urls.animated, status: parts.join(', ') };
  }

  /** The next direction index, turning by `by` (±1) and wrapping. */
  function turn(index, by, count) { return (index + by + count) % count; }

  if (typeof module !== 'undefined' && module.exports) { module.exports = { view: view, turn: turn }; }
  if (typeof document === 'undefined') { return; }
  var root = document.querySelector('[data-stage]');
  if (!root) { return; }
  var data;
  try { data = JSON.parse(root.getAttribute('data-stage') || ''); } catch (e) { return; }
  var img = root.querySelector('#stage-img');
  var controls = root.querySelector('.stage__controls');
  var status = root.querySelector('[data-status]');
  var stateSelect = root.querySelector('[data-state]');
  var play = root.querySelector('[data-play]');
  if (!img || !controls || !data || !data.urls) { return; }

  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var first = String(data.first).split(':');
  var index = Math.max(0, data.directions.indexOf(parseInt(first[0], 10)));
  var state = parseInt(first[1], 10) || 0;
  var playing = !reduce;
  // Animations are fetched behind the still, and only swapped in once they have arrived: they weigh far more.
  var loaded = {};
  var failed = {};
  var wanted = '';

  function show(announce) {
    var v = view(data, index, state, playing);
    if (!v) { return; }
    var urls = data.urls[(data.directions.length ? data.directions[index] : 'x') + ':' + state];
    var src = v.src;
    var note = '';
    if (urls.animated && src === urls.animated && !loaded[src]) {
      // Not here yet: the still now, the animation when it lands (if this is still what the visitor is looking at).
      src = urls.still;
      if (failed[urls.animated]) {
        note = 'The animation could not be loaded; showing the still.';
      } else {
        wanted = urls.animated;
        var probe = new Image();
        probe.onload = function () { loaded[urls.animated] = true; if (wanted === urls.animated && playing) { show(false); } };
        probe.onerror = function () { failed[urls.animated] = true; if (wanted === urls.animated) { show(true); } };
        probe.src = urls.animated;
      }
    }
    if (img.getAttribute('src') !== src) { img.setAttribute('src', src); }
    if (play) {
      play.hidden = !v.canAnimate || !!(urls.animated && failed[urls.animated]);
      play.textContent = playing ? 'Pause' : 'Play';
      play.setAttribute('aria-pressed', playing ? 'true' : 'false');
    }
    if (status && (announce || note)) { status.textContent = note !== '' ? note : v.status; }
  }

  controls.hidden = false;
  Array.prototype.forEach.call(root.querySelectorAll('[data-turn]'), function (button) {
    button.addEventListener('click', function () {
      index = turn(index, parseInt(button.getAttribute('data-turn'), 10), data.directions.length);
      show(true);
    });
  });
  if (stateSelect) {
    stateSelect.value = String(state);
    stateSelect.addEventListener('change', function () {
      state = parseInt(stateSelect.value, 10);
      show(true);
    });
  }
  if (play) {
    play.addEventListener('click', function () { playing = !playing; show(true); });
  }
  show(false);
})();
