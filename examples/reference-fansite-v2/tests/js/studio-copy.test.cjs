'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { snippetOf, copy } = require('../../public/assets/studio-copy.js');

const button = (text) => ({ parentElement: { querySelector: (sel) => (sel === 'pre code' && text !== null ? { textContent: text } : null) } });

test('a button copies the code of its own tile', () => {
  assert.strictEqual(snippetOf(button('$url = 1;')), '$url = 1;');
  assert.strictEqual(snippetOf(button(null)), '');
});

test('copy says what happened and never throws', async () => {
  let got = null;
  assert.strictEqual(await copy('x', { writeText: async (t) => { got = t; } }), 'Copied');
  assert.strictEqual(got, 'x');
  assert.strictEqual(await copy('x', { writeText: async () => { throw new Error('denied'); } }), 'Select the code to copy it');
  assert.strictEqual(await copy('x', undefined), 'Select the code to copy it');
  assert.strictEqual(await copy('', { writeText: async () => {} }), 'Nothing to copy');
});
