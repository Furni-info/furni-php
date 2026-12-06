// Tests for the suggester in public/assets/autocomplete.js, with Node's built-in runner:
//     node --test tests/js/autocomplete.test.cjs     (or: composer test, which runs PHPUnit too)
// The file is named explicitly: newer Node versions don't accept a directory here.
// Time and the network are fakes, so each test controls exactly when answers arrive.
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { createSuggester } = require('../../public/assets/autocomplete.js');

/** A fake clock with setTimeout/clearTimeout, and a fake fetch whose answers the test releases. */
function harness() {
  let clock = 0;
  let timers = [];
  const requests = [];
  const states = [];

  const fake = {
    setTimeout(fn, ms) { const t = { at: clock + ms, fn }; timers.push(t); return t; },
    clearTimeout(t) { timers = timers.filter((x) => x !== t); },
  };
  const advance = async (ms) => {
    clock += ms;
    for (const t of timers.filter((x) => x.at <= clock)) {
      timers = timers.filter((x) => x !== t);
      t.fn();
    }
    await flush();
  };
  const flush = () => new Promise((resolve) => setImmediate(resolve));

  const fetchSuggestions = (query, hotel, signal) => new Promise((resolve, reject) => {
    const request = { query, hotel, signal, aborted: false };
    signal.addEventListener('abort', () => { request.aborted = true; });   // a real server may answer anyway
    request.answer = (items) => resolve({ status: 200, body: { query, hotel, suggestions: items.map((name) => ({ name })) } });
    request.fail = (status, body) => resolve({ status, body: { query, hotel, ...body } });
    request.networkError = () => reject(new TypeError('Failed to fetch'));
    requests.push(request);
  });

  const suggester = createSuggester({ fetchSuggestions, render: (s) => states.push(s), timers: fake, now: () => clock });
  const last = () => states[states.length - 1];
  return { suggester, advance, flush, requests, states, last };
}

test('waits for a 250 ms pause in typing, then asks once for the latest text', async () => {
  const h = harness();
  h.suggester.update('th', 'nl');
  await h.advance(100);
  h.suggester.update('thr', 'nl');
  await h.advance(100);
  h.suggester.update('thro', 'nl');
  await h.advance(249);
  assert.equal(h.requests.length, 0);
  await h.advance(1);
  assert.deepEqual(h.requests.map((r) => r.query), ['thro']);
  assert.equal(h.last().state, 'loading');
});

test('asks nothing below two characters', async () => {
  const h = harness();
  h.suggester.update(' t ', 'nl');
  await h.advance(1000);
  assert.equal(h.requests.length, 0);
  assert.equal(h.last().state, 'idle');
});

test('an older answer arriving last never replaces the newer one', async () => {
  const h = harness();
  h.suggester.update('dr', 'nl');
  await h.advance(250);                     // "dr" is sent
  h.suggester.update('dra', 'nl');
  await h.advance(250);                     // "dra" is sent; "dr" is aborted in the browser
  const [dr, dra] = h.requests;
  assert.equal(dr.aborted, true);
  dra.answer(['Drakenlamp']);
  await h.flush();
  dr.answer(['Something older']);           // the server answered anyway, and late
  await h.flush();
  const shown = h.states.filter((s) => s.state === 'results').map((s) => s.query);
  assert.deepEqual(shown, ['dra']);
  assert.equal(h.last().items[0].name, 'Drakenlamp');
});

test('changing hotel drops the pending answer and asks again for the new hotel', async () => {
  const h = harness();
  h.suggester.update('troon', 'nl');
  await h.advance(250);
  h.suggester.hotelChanged('troon', 'com');
  assert.ok(['idle', 'typing'].includes(h.last().state));   // both clear the list: nothing from the old hotel stays
  await h.advance(250);
  const [nl, com] = h.requests;
  nl.answer(['Troon']);
  await h.flush();
  assert.notEqual(h.last().state, 'results');
  com.answer(['Throne']);
  await h.flush();
  assert.equal(h.last().hotel, 'com');
  assert.equal(h.last().items[0].name, 'Throne');
});

test('no matches, unavailable and busy are different states', async () => {
  const h = harness();
  h.suggester.update('qqxq', 'nl');
  await h.advance(250);
  h.requests[0].answer([]);
  await h.flush();
  assert.equal(h.last().state, 'empty');

  h.suggester.update('zzfail', 'nl');
  await h.advance(250);
  h.requests[1].fail(503, { error: 'unavailable' });
  await h.flush();
  assert.equal(h.last().state, 'error');

  h.suggester.update('zzbusy', 'nl');
  await h.advance(250);
  h.requests[2].fail(503, { error: 'busy', retryAfter: 5 });
  await h.flush();
  assert.equal(h.last().state, 'busy');
});

test('after "busy" it pauses for Retry-After instead of retrying, so fast typing cannot cause a storm', async () => {
  const h = harness();
  h.suggester.update('zzbusy', 'nl');
  await h.advance(250);
  h.requests[0].fail(503, { error: 'busy', retryAfter: 5 });
  await h.flush();

  for (const text of ['th', 'thr', 'thro', 'thron', 'throne']) {
    h.suggester.update(text, 'nl');
    await h.advance(300);
  }
  assert.equal(h.requests.length, 1, 'no request while paused');
  assert.equal(h.last().state, 'busy');

  await h.advance(5000);
  h.suggester.update('throne', 'nl');
  await h.advance(250);
  assert.equal(h.requests.length, 2, 'asks again once the pause is over');
});

test('a failure is not retried on its own', async () => {
  const h = harness();
  h.suggester.update('throne', 'nl');
  await h.advance(250);
  h.requests[0].networkError();
  await h.flush();
  assert.equal(h.last().state, 'error');
  await h.advance(60000);
  assert.equal(h.requests.length, 1);
});

test('typing again invalidates the pending answer at once, even if it arrives during the new debounce', async () => {
  const h = harness();
  h.suggester.update('dr', 'nl');
  await h.advance(250);                     // "dr" is sent
  const [dr] = h.requests;
  h.suggester.update('dragon', 'nl');       // the text changed: "dr" is now obsolete
  assert.equal(dr.aborted, true, 'the obsolete browser request is aborted straight away');
  assert.equal(h.last().state, 'typing', 'old suggestions are cleared, so they cannot be chosen');
  await h.advance(100);                     // still inside the new 250 ms debounce
  dr.answer(['Old answer for dr']);         // the server answered anyway
  await h.flush();
  assert.equal(h.states.filter((s) => s.state === 'results').length, 0, 'the "dr" answer is never shown');
  await h.advance(150);                     // debounce over: "dragon" is sent
  assert.deepEqual(h.requests.map((r) => r.query), ['dr', 'dragon']);
  h.requests[1].answer(['Drakenlamp']);
  await h.flush();
  assert.equal(h.last().state, 'results');
  assert.equal(h.last().query, 'dragon');
});

test('Escape dismisses for good: a pending or debounced answer never reopens the list', async () => {
  const h = harness();
  h.suggester.update('dr', 'nl');
  await h.advance(250);                     // "dr" is in flight
  h.suggester.dismiss();
  assert.equal(h.requests[0].aborted, true);
  h.requests[0].answer(['Late']);
  await h.flush();
  assert.equal(h.states.filter((s) => s.state === 'results').length, 0);

  h.suggester.update('dra', 'nl');          // typing again resumes suggestions…
  await h.advance(100);
  h.suggester.dismiss();                    // …but Escape inside the debounce cancels them
  await h.advance(1000);
  assert.equal(h.requests.length, 1, 'the debounced request was never sent');

  h.suggester.update('drag', 'nl');         // fresh input: suggestions come back
  await h.advance(250);
  h.requests[1].answer(['Drakenlamp']);
  await h.flush();
  assert.equal(h.last().state, 'results');
});

test('an answer to a different question is ignored', async () => {
  const h = harness();
  h.suggester.update('throne', 'nl');
  await h.advance(250);
  const request = h.requests[0];
  request.fail(200, { query: 'other', suggestions: [{ name: 'X' }] });
  await h.flush();
  assert.equal(h.last().state, 'loading');
});
