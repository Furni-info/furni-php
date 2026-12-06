// Tests for the market log's "Check for newer changes" in public/assets/market-log.js, with Node's
// built-in runner:     node --test tests/js/market-log.test.cjs     (or: composer test)
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { createMarketLog } = require('../../public/assets/market-log.js');

const W0 = '2026-09-17T10:06:12Z';
const W1 = '2026-09-17T10:10:30Z';
const ev = (id) => ({ id, html: '<li data-event-id="' + id + '"></li>' });

function harness(answers, overrides = {}) {
  const asked = [];
  const log = createMarketLog({
    watermark: W0,
    shownIds: ['a', 'b'],
    fetchDelta: async (watermark) => { asked.push(watermark); return answers.shift(); },
    ...overrides,
  });
  return { log, asked };
}

test('new changes are added, the overlap is skipped by id and counted', async () => {
  const { log, asked } = harness([{ status: 200, body: { watermark: W1, events: [ev('b'), ev('c')], notes: [] } }]);
  const r = await log.check();
  assert.equal(r.state, 'checked');
  assert.deepEqual(r.added.map((e) => e.id), ['c']);
  assert.equal(r.repeated, 1);
  assert.deepEqual(asked, [W0]);
  assert.equal(log.watermark(), W1, 'the next check starts from the server’s watermark');
});

test('a change added once is skipped the next time it is repeated', async () => {
  const { log, asked } = harness([
    { status: 200, body: { watermark: W1, events: [ev('c')], notes: [] } },
    { status: 200, body: { watermark: W1, events: [ev('c')], notes: [] } },
  ]);
  await log.check();
  const r = await log.check();
  assert.deepEqual(r.added, []);
  assert.equal(r.repeated, 1);
  assert.deepEqual(asked, [W0, W1]);
});

test('a failed check keeps the watermark, so nothing is skipped', async () => {
  const { log, asked } = harness([{ status: 503, body: { error: 'unavailable' } }, { status: 200, body: { watermark: W1, events: [], notes: [] } }]);
  assert.equal((await log.check()).state, 'failed');
  assert.equal(log.watermark(), W0);
  await log.check();
  assert.deepEqual(asked, [W0, W0]);
});

test('busy waits for the server’s Retry-After before asking again', async () => {
  let t = 0;
  const { log, asked } = harness([{ status: 503, body: { error: 'busy', retryAfter: 30 } }, { status: 200, body: { watermark: W1, events: [], notes: [] } }], { now: () => t });
  assert.equal((await log.check()).state, 'busy');
  t = 10000;
  const waiting = await log.check();
  assert.equal(waiting.state, 'busy');
  assert.equal(waiting.waitMs, 20000);
  assert.equal(asked.length, 1, 'no request while waiting');
  t = 30000;
  assert.equal((await log.check()).state, 'checked');
});

test('one check at a time', async () => {
  let release;
  const { log, asked } = harness([], {
    fetchDelta: (watermark) => { asked.push(watermark); return new Promise((resolve) => { release = resolve; }); },
  });
  const first = log.check();
  assert.equal((await log.check()).state, 'checking');
  release({ status: 200, body: { watermark: W1, events: [], notes: [] } });
  assert.equal((await first).state, 'checked');
  assert.equal(asked.length, 1);
});

test('a malformed answer is a failure, never a new watermark', async () => {
  const { log } = harness([{ status: 200, body: { events: 'nope' } }]);
  assert.equal((await log.check()).state, 'failed');
  assert.equal(log.watermark(), W0);
});
