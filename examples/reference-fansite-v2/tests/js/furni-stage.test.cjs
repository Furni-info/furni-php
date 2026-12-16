// Tests for the furni stage's choosing logic in public/assets/furni-stage.js:
//     node --test tests/js/furni-stage.test.cjs
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { view, turn } = require('../../public/assets/furni-stage.js');

const data = {
  directions: [0, 2],
  states: [{ id: 0, label: 'Idle', animated: false }, { id: 1, label: 'Active', animated: true }],
  urls: {
    '0:0': { still: '/i/0-0.webp', animated: null },
    '0:1': { still: '/i/0-1.webp', animated: '/i/0-1.apng' },
    '2:0': { still: '/i/2-0.webp', animated: null },
    '2:1': { still: '/i/2-1.webp', animated: '/i/2-1.apng' },
  },
};

test('an animated state plays as the apng and pauses to the still', () => {
  assert.equal(view(data, 0, 1, true).src, '/i/0-1.apng');
  assert.equal(view(data, 0, 1, false).src, '/i/0-1.webp');
});

test('a state that does not animate is always the still, and offers no play button', () => {
  const v = view(data, 1, 0, true);
  assert.equal(v.src, '/i/2-0.webp');
  assert.equal(v.canAnimate, false);
  assert.equal(view(data, 1, 1, true).canAnimate, true);
});

test('the status line says the facing, the state and whether it plays', () => {
  assert.equal(view(data, 1, 1, true).status, 'Facing 2 of 2, active, playing');
  assert.equal(view(data, 0, 1, false).status, 'Facing 1 of 2, active, paused');
  assert.equal(view(data, 0, 0, true).status, 'Facing 1 of 2, idle');
});

test('turning wraps in both directions', () => {
  assert.equal(turn(0, 1, 2), 1);
  assert.equal(turn(1, 1, 2), 0);
  assert.equal(turn(0, -1, 4), 3);
});

test('an item with no declared direction and one state has nothing to say about facing', () => {
  const single = { directions: [], states: [{ id: 0, label: 'State 0', animated: true }], urls: { 'x:0': { still: '/s.webp', animated: '/a.apng' } } };
  assert.equal(view(single, 0, 0, true).status, 'playing');
  assert.equal(view(single, 0, 0, true).src, '/a.apng');
});

test('an address the page never offered is nothing, never a guess', () => {
  assert.equal(view(data, 0, 7, true), null);
});

// ---- the page's behaviour, against a minimal fake DOM -----------------------------------------

function el(attrs = {}) {
  const listeners = {};
  return {
    attrs: { ...attrs }, hidden: false, textContent: '', value: '', listeners,
    getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; },
    setAttribute(n, v) { this.attrs[n] = String(v); },
    addEventListener(n, f) { listeners[n] = f; },
    querySelector() { return null; },
    querySelectorAll() { return []; },
  };
}

/** Loads the script fresh against a fake page; `probes` collects every Image the script creates to preload an animation. */
function mount(reduce = false) {
  const img = el({ src: '/i/0-1.webp' });
  const status = el();
  const play = el({ 'aria-pressed': 'true' });
  const controls = el();
  controls.hidden = true;
  const root = el({ 'data-stage': JSON.stringify({ ...data, first: '0:1' }) });
  const parts = { '#stage-img': img, '.stage__controls': controls, '[data-status]': status, '[data-play]': play };
  root.querySelector = (selector) => parts[selector] || null;
  const probes = [];
  global.document = { querySelector: (s) => (s === '[data-stage]' ? root : null) };
  global.window = { matchMedia: () => ({ matches: reduce }) };
  global.Image = function Image() { probes.push(this); };
  delete require.cache[require.resolve('../../public/assets/furni-stage.js')];
  require('../../public/assets/furni-stage.js');
  return { img, status, play, controls, probes };
}

test('the page starts on the still and swaps the animation in only once it has loaded', () => {
  const page = mount();
  assert.equal(page.controls.hidden, false);
  assert.equal(page.img.attrs.src, '/i/0-1.webp', 'the still first');
  assert.equal(page.probes.length, 1);
  assert.equal(page.probes[0].src, '/i/0-1.apng');
  page.probes[0].onload();
  assert.equal(page.img.attrs.src, '/i/0-1.apng');
});

test('an animation that fails to load leaves the still, says so, and offers no play button', () => {
  const page = mount();
  page.probes[0].onerror();
  assert.equal(page.img.attrs.src, '/i/0-1.webp');
  assert.match(page.status.textContent, /could not be loaded; showing the still/);
  assert.equal(page.play.hidden, true);
});

test('less motion starts paused on the still and loads no animation', () => {
  const page = mount(true);
  assert.equal(page.img.attrs.src, '/i/0-1.webp');
  assert.equal(page.probes.length, 0);
  assert.equal(page.play.textContent, 'Play');
  assert.equal(page.play.attrs['aria-pressed'], 'false');
});
