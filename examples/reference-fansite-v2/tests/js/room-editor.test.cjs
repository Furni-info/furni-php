'use strict';
const test = require('node:test');
const assert = require('node:assert');
const e = require('../../public/assets/room-editor.js');

const view = { origin: [300, 40], scale: 2 };
const plan = ['xxxxxxxxxx', 'x00000000x', 'x00000000x', '000000000x', 'x00000000x', 'xxxxxxxxxx'];
const sofa = { w: 3, l: 1, z: 1, stack: false, dirs: [2, 4], states: 1 };
const lamp = { w: 1, l: 1, z: 2, stack: false, dirs: [0, 2, 4, 6], states: 2 };
const rug = { w: 2, l: 2, z: 0, stack: true, dirs: [0], states: 1 };
const metas = { sofa, lamp, rug };
const metaOf = (cn) => metas[cn] || null;

test('a tile goes to a pixel and back: the SDK’s formula, at the render’s scale', () => {
  assert.deepStrictEqual(e.toScreen(view, 0, 0), [300, 40]);
  assert.deepStrictEqual(e.toScreen(view, 3, 1), [300 + 2 * 32 * 2, 40 + 4 * 16 * 2]);
  assert.deepStrictEqual(e.toScreen(view, 2, 2, 1), [300, 40 + (4 * 16 - 32) * 2], 'height lifts by 32 px a unit');
  for (const [x, y, z] of [[0, 0, 0], [5, 3, 0], [2, 7, 1.5], [9, 9, 0]]) {
    const [px, py] = e.toScreen(view, x + 0.5, y + 0.5, z);
    const [rx, ry] = e.toRoom(view, px, py, z);
    assert.ok(Math.abs(rx - (x + 0.5)) < 1e-9 && Math.abs(ry - (y + 0.5)) < 1e-9, [x, y, z].join());
  }
});

test('a quarter turn swaps an item’s sides, a half turn does not', () => {
  assert.deepStrictEqual(e.footprint(sofa, 2), [1, 3]);
  assert.deepStrictEqual(e.footprint(sofa, 4), [3, 1]);
  assert.deepStrictEqual(e.footprint(sofa, 6), [1, 3]);
  assert.deepStrictEqual(e.footprint(null, 2), [1, 1], 'an unknown item is one tile');
});

test('the spec text round-trips: floor lines are parsed, wall lines are kept as written', () => {
  const text = 'sofa 2 1 4\nwindow_basic :w=6,0 l=10,75 r\nlamp 5 2 0 1\nrug 3 3';
  const entries = e.parseItems(text);
  assert.deepStrictEqual(entries.map((x) => x.kind), ['floor', 'raw', 'floor', 'floor']);
  assert.deepStrictEqual(entries[2], { kind: 'floor', cn: 'lamp', x: 5, y: 2, dir: 0, state: '1' });
  assert.strictEqual(e.formatItems(entries), text);
  assert.strictEqual(e.formatItems(e.parseItems('  \nsofa  2   1  \n')), 'sofa 2 1');
});

test('an item can stand only on plan tiles, and only on another item that stacks', () => {
  const entries = e.parseItems('sofa 2 1 4\nrug 5 3 0');
  const ok = (meta, x, y, dir, ignore) => e.canPlace(plan, entries, metaOf, meta, x, y, dir, ignore);
  assert.ok(ok(lamp, 6, 2, 0, null));
  assert.ok(!ok(lamp, 0, 0, 0, null), 'void');
  assert.ok(!ok(lamp, 9, 1, 0, null), 'the edge column is void');
  assert.ok(!ok(lamp, 3, 1, 0, null), 'on the sofa');
  assert.ok(ok(lamp, 3, 1, 0, entries[0]), 'but not on itself');
  assert.ok(ok(lamp, 5, 3, 0, null), 'on a rug, which stacks');
  assert.ok(!ok(sofa, 7, 1, 4, null), 'a 3-wide sofa runs off the plan');
  assert.ok(ok(lamp, 0, 3, 0, null), 'the door tile is a tile');
  assert.ok(!ok(lamp, 1, 9, 0, null), 'below the plan');
});

test('a click lands on the item under it, front-most first, including above its tiles', () => {
  const entries = e.parseItems('sofa 2 1 4\nlamp 3 2 0');
  const [px, py] = e.toScreen(view, 3.5, 2.5);
  assert.strictEqual(e.pick(view, entries, metaOf, px, py).cn, 'lamp', 'a lamp in front of the sofa is the one under the click');
  const [sx, sy] = e.toScreen(view, 3.5, 1.5);
  assert.strictEqual(e.pick(view, entries, metaOf, sx, sy).cn, 'sofa');
  const above = e.toScreen(view, 3.5, 2.5, 1.2);
  assert.ok(e.pick(view, entries, metaOf, above[0], above[1]), 'a point up on a tall item still hits it');
  const [fx, fy] = e.toScreen(view, 8.5, 4.5);
  assert.strictEqual(e.pick(view, entries, metaOf, fx, fy), null, 'empty floor');
  const wall = e.parseItems('window_basic :w=6,0 l=10,75 r');
  assert.strictEqual(e.pick(view, wall, metaOf, px, py), null, 'wall items are not picked here');
});

test('turning goes through the directions the item has, and wraps', () => {
  let entries = e.parseItems('sofa 2 1 4');
  entries = e.rotate(entries, entries[0], sofa);
  assert.strictEqual(entries[0].dir, 2);
  entries = e.rotate(entries, entries[0], sofa);
  assert.strictEqual(entries[0].dir, 4);
  const single = e.parseItems('rug 3 3');
  assert.strictEqual(e.rotate(single, single[0], rug)[0].dir, 0, 'one direction: it stays');
  assert.strictEqual(e.rotate(single, single[0], null)[0].dir, 2, 'unknown meta: the game’s default');
});

test('stepping the state cycles through the states it has and ends at resting', () => {
  let entries = e.parseItems('lamp 5 2 0');
  entries = e.stepState(entries, entries[0], lamp);
  assert.strictEqual(entries[0].state, '1');
  assert.strictEqual(e.formatItems(entries), 'lamp 5 2 0 1');
  entries = e.stepState(entries, entries[0], lamp);
  assert.strictEqual(entries[0].state, null, 'back to resting');
  const one = e.parseItems('sofa 2 1');
  assert.strictEqual(e.stepState(one, one[0], sofa), one, 'one state: nothing to step');
});

test('moving, removing and adding never change the list they were given', () => {
  const before = e.parseItems('sofa 2 1 4\nlamp 5 2 0');
  const snapshot = JSON.stringify(before);
  const moved = e.moveTo(before, before[1], 6, 3);
  assert.strictEqual(e.formatItems(moved), 'sofa 2 1 4\nlamp 6 3 0');
  assert.strictEqual(e.formatItems(e.remove(before, before[0])), 'lamp 5 2 0');
  assert.strictEqual(e.formatItems(e.add(before, 'rug', 1, 3, 0, 20)), 'sofa 2 1 4\nlamp 5 2 0\nrug 1 3 0');
  assert.strictEqual(JSON.stringify(before), snapshot);
});

test('the room is never filled past its cap', () => {
  let entries = [];
  for (let i = 0; i < 25; i++) entries = e.add(entries, 'lamp', 1, 1, 0, 20);
  assert.strictEqual(entries.length, 20);
});

test('undo and redo walk a history, and a new edit drops what was undone', () => {
  const h = e.history('a');
  h.push('b'); h.push('c'); h.push('c');
  assert.ok(h.canUndo() && !h.canRedo());
  assert.strictEqual(h.undo(), 'b');
  assert.strictEqual(h.undo(), 'a');
  assert.strictEqual(h.undo(), 'a', 'at the start, it stays');
  assert.strictEqual(h.redo(), 'b');
  h.push('d');
  assert.ok(!h.canRedo(), 'c is gone');
  assert.strictEqual(h.undo(), 'b');
});
