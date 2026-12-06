// Tests for the publishable-key card in public/assets/embed.js, with Node's built-in runner:
//     node --test tests/js/embed.test.cjs     (or: composer test)
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { interpret, interpretQuota, loadCard, loadQuota } = require('../../public/assets/embed.js');

const market = (hotels) => ({ data: { furni: { kind: 'furni', id: 'throne', name: 'Troon' }, hotels } });
const priced = { hotel: 'nl', state: 'priced', current_price: 380, open_offers: 12, freshness: { as_of: '2026-09-28T10:11:02Z' } };

test('a priced answer becomes a card with its price, offers and time', () => {
  const r = interpret({ status: 200, body: market([priced]) }, 'nl');
  assert.equal(r.state, 'ok');
  assert.deepEqual(r.card, { name: 'Troon', hotel: 'nl', price: 380, offers: 12, asOf: '2026-09-28T10:11:02Z', note: null });
});

test('no offers and an unknown hotel are said as that, never as a price of 0', () => {
  const none = interpret({ status: 200, body: market([{ hotel: 'nl', state: 'no_offers', current_price: null, open_offers: 0, freshness: {} }]) }, 'nl');
  assert.equal(none.card.price, null);
  assert.equal(none.card.note, 'No offers are open for it right now.');
  const missing = interpret({ status: 200, body: market([priced]) }, 'de');
  assert.equal(missing.card.price, null);
  assert.match(missing.card.note, /no price for this item on this hotel/);
});

test('403 forbidden-origin is its own state, and says the origin is not on the list', () => {
  const r = interpret({ status: 403, body: { type: 'https://furni.info/problems/forbidden-origin', status: 403 } }, 'nl');
  assert.equal(r.state, 'forbidden-origin');
  assert.match(r.message, /origin isn’t on it/);
  // Another 403 (a suspended key, say) is not claimed to be an origin problem.
  assert.equal(interpret({ status: 403, body: { type: 'https://furni.info/problems/suspended' } }, 'nl').state, 'unexpected');
});

test('401, 429, 404, a malformed answer and no answer at all are each their own state', () => {
  assert.equal(interpret({ status: 401, body: null }, 'nl').state, 'unauthorized');
  assert.equal(interpret({ status: 429, body: null }, 'nl').state, 'rate-limited');
  assert.equal(interpret({ status: 404, body: null }, 'nl').state, 'not-found');
  assert.equal(interpret({ status: 200, body: { data: {} } }, 'nl').state, 'unexpected');
  const blocked = interpret({ failed: true }, 'nl');
  assert.equal(blocked.state, 'network');
  assert.match(blocked.message, /origin isn’t allowed/);
});

test('loadCard sends the key only as a bearer token, with no cookies, to the base it was given', async () => {
  const seen = [];
  const fetchImpl = async (url, init) => { seen.push({ url, init }); return { status: 200, json: async () => market([priced]) }; };
  const r = await loadCard({ base: 'https://api.example/', key: 'pk_demo', cn: 'throne', hotel: 'nl', fetchImpl });
  assert.equal(r.state, 'ok');
  assert.equal(seen.length, 1);
  assert.equal(seen[0].url, 'https://api.example/v1/furni/throne/market?hotel=nl');
  assert.equal(seen[0].init.headers.Authorization, 'Bearer pk_demo');
  assert.equal(seen[0].init.credentials, 'omit');
  assert.ok(!seen[0].url.includes('pk_demo'), 'the key is never in the URL');
});

test('a request the browser blocks (fetch throws) is the network state; a non-JSON body does not crash the card', async () => {
  const blocked = await loadCard({ base: 'https://api.example', key: 'pk_demo', cn: 'throne', hotel: 'nl', fetchImpl: async () => { throw new TypeError('Failed to fetch'); } });
  assert.equal(blocked.state, 'network');
  const html = await loadCard({ base: 'https://api.example', key: 'pk_demo', cn: 'throne', hotel: 'nl', fetchImpl: async () => ({ status: 502, json: async () => { throw new SyntaxError('no json'); } }) });
  assert.equal(html.state, 'unexpected');
});

test('the key limits come from the API answer, and anything else is simply not shown', async () => {
  const body = { data: { key: { exposure: 'publishable' }, limits: { burst_capacity: 5, daily_requests: 1000 } } };
  assert.deepEqual(interpretQuota(body), { exposure: 'publishable', burst: 5, daily: 1000 });
  assert.equal(interpretQuota({ data: {} }), null);
  assert.deepEqual(await loadQuota({ base: 'https://api.example', key: 'pk_demo', fetchImpl: async () => ({ status: 200, json: async () => body }) }), { exposure: 'publishable', burst: 5, daily: 1000 });
  assert.equal(await loadQuota({ base: 'https://api.example', key: 'pk_demo', fetchImpl: async () => ({ status: 403, json: async () => ({}) }) }), null);
  assert.equal(await loadQuota({ base: 'https://api.example', key: 'pk_demo', fetchImpl: async () => { throw new Error('x'); } }), null);
});
