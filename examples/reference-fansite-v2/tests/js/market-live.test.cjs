// Tests for the market's live updates in public/assets/market-live.js, with Node's built-in runner:
//     node --test tests/js/market-live.test.cjs     (or: composer test)
// Time and the network are fakes, so each test controls exactly when answers arrive.
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { createMarketLive } = require('../../public/assets/market-live.js');

const W0 = '2026-09-28T10:10:02Z';
const W1 = '2026-09-28T10:11:30Z';

function harness(overrides = {}) {
  let clock = 0;
  let timers = [];
  const requests = [];
  const states = [];
  let reloads = 0;
  let visible = true;

  const fake = {
    setTimeout(fn, ms) { const t = { at: clock + ms, fn }; timers.push(t); return t; },
    clearTimeout(t) { timers = timers.filter((x) => x !== t); },
  };
  const flush = () => new Promise((resolve) => setImmediate(resolve));
  const advance = async (ms) => {
    const until = clock + ms;
    for (;;) {
      const due = timers.filter((t) => t.at <= until).sort((a, b) => a.at - b.at)[0];
      if (!due) { break; }
      clock = due.at;
      timers = timers.filter((x) => x !== due);
      due.fn();
      await flush();
    }
    clock = until;
    await flush();
  };

  const fetchDelta = (watermark, signal) => new Promise((resolve, reject) => {
    const request = { watermark, aborted: false };
    signal.addEventListener('abort', () => { request.aborted = true; });
    request.answer = (next, rows = {}) => resolve({ status: 200, body: { watermark: next, changed: Object.keys(rows).length, rows, notes: [] } });
    request.fail = (status, body) => resolve({ status, body });
    request.networkError = () => reject(new TypeError('Failed to fetch'));
    requests.push(request);
  });

  const live = createMarketLive({
    watermark: W0, fetchDelta, render: (s) => states.push(s), reload: () => { reloads++; },
    timers: fake, pollMs: 60000, fullRefreshMs: 600000, isVisible: () => visible, ...overrides,
  });
  const last = () => states[states.length - 1];
  return { live, advance, flush, requests, states, last, reloads: () => reloads, hide: () => { visible = false; }, show: () => { visible = true; } };
}

test('asks nothing until the visitor turns it on', async () => {
  const h = harness();
  await h.advance(10 * 60000);
  assert.equal(h.requests.length, 0);
  assert.equal(h.reloads(), 0);
});

test('polls once a minute, each time from the watermark the server handed out', async () => {
  const h = harness();
  h.live.start();
  await h.advance(60000);
  assert.equal(h.requests.length, 1);
  assert.equal(h.requests[0].watermark, W0, 'the first delta starts from the page’s watermark');

  h.requests[0].answer(W1, { throne: '<tr data-cn="throne">…</tr>' });
  await h.flush();
  assert.equal(h.last().state, 'updated');
  assert.deepEqual(Object.keys(h.last().rows), ['throne']);

  await h.advance(60000);
  assert.equal(h.requests[1].watermark, W1, 'then from the one the delta returned');
});

test('a failed delta keeps the old watermark and waits a full minute: nothing is skipped or rushed', async () => {
  const h = harness();
  h.live.start();
  await h.advance(60000);
  h.requests[0].fail(503, { error: 'unavailable' });
  await h.flush();
  assert.equal(h.last().state, 'failed');

  await h.advance(59000);
  assert.equal(h.requests.length, 1, 'no early retry');
  await h.advance(1000);
  assert.equal(h.requests[1].watermark, W0);

  h.requests[1].networkError();
  await h.flush();
  assert.equal(h.live.watermark(), W0);
});

test('busy waits for Retry-After when that is longer than a minute', async () => {
  const h = harness();
  h.live.start();
  await h.advance(60000);
  h.requests[0].fail(503, { error: 'busy', retryAfter: 300 });
  await h.flush();
  assert.equal(h.last().state, 'busy');

  await h.advance(299000);
  assert.equal(h.requests.length, 1);
  await h.advance(1000);
  assert.equal(h.requests.length, 2);
});

test('one request at a time: a slow answer is not overtaken', async () => {
  const h = harness();
  h.live.start();
  await h.advance(60000);
  await h.advance(5 * 60000);
  assert.equal(h.requests.length, 1, 'the next poll is scheduled only once an answer arrives');
});

test('turning it off makes a late answer obsolete', async () => {
  const h = harness();
  h.live.start();
  await h.advance(60000);
  h.live.stop();
  assert.equal(h.requests[0].aborted, true);

  h.requests[0].answer(W1, { throne: '<tr>late</tr>' });
  await h.flush();
  assert.equal(h.last().state, 'off', 'the late answer is not shown');
  assert.equal(h.live.watermark(), W0, 'nor does it move the watermark');
  await h.advance(10 * 60000);
  assert.equal(h.requests.length, 1);
  assert.equal(h.reloads(), 0, 'no full refresh once off');
});

test('reloads in full after ten minutes, since an expiry never arrives as a delta', async () => {
  const h = harness();
  h.live.start();
  for (let minute = 1; minute < 10; minute++) {
    await h.advance(60000);
    h.requests[h.requests.length - 1].answer(W1);
    await h.flush();
  }
  assert.equal(h.reloads(), 0);
  await h.advance(60000);
  assert.equal(h.reloads(), 1);
});

test('no requests while the tab is hidden', async () => {
  const h = harness();
  h.live.start();
  h.hide();
  await h.advance(3 * 60000);
  assert.equal(h.requests.length, 0);
  h.show();
  await h.advance(60000);
  assert.equal(h.requests.length, 1);
});
