/*
 * Furni Club: live updates for the market table (market.php).
 *
 * Two parts:
 * 1. createMarketLive(): decides WHEN to ask and WHAT to keep. No DOM, so it is tested with Node's
 *    built-in runner (tests/js/market-live.test.cjs).
 * 2. The wiring at the bottom: the toggle button, the status line, and swapping rows.
 *
 * Rules:
 * - Off until the visitor turns it on. Then one delta every 60 s, one request at a time, and none
 *   while the tab is hidden.
 * - Each delta starts from the watermark the server handed out (first the page's, then each
 *   answer's). A failed delta keeps the old one, so nothing is skipped. The browser's clock never
 *   decides what has changed.
 * - Nothing is retried early. After "busy", it waits for the server's Retry-After.
 * - An expired price never arrives as a delta, so while updates are on, the page reloads in full
 *   every ten minutes.
 * - Turning it off makes everything pending obsolete: a late answer is ignored.
 * - Without JavaScript the table is simply the page as loaded.
 */
(function (root) {
  'use strict';

  function createMarketLive(options) {
    const fetchDelta = options.fetchDelta;          // (watermark, signal) => Promise<{status, body}>
    const show = options.render;                    // (state) => void
    const reload = options.reload;                  // () => void: the full refresh
    const pollMs = options.pollMs ?? 60000;
    const fullRefreshMs = options.fullRefreshMs ?? 600000;
    const timers = options.timers ?? root;
    const isVisible = options.isVisible ?? (() => true);

    let watermark = options.watermark;
    let on = false;
    let generation = 0;           // bumped by stop(): answers from an older generation are ignored
    let pollTimer = null;
    let refreshTimer = null;
    let inFlight = null;

    function schedule(ms) {
      timers.clearTimeout(pollTimer);
      pollTimer = timers.setTimeout(poll, ms);
    }

    async function poll() {
      if (!on || inFlight !== null) {
        return;
      }
      if (!isVisible()) {
        schedule(pollMs);
        return;
      }
      const mine = generation;
      const controller = new AbortController();
      inFlight = controller;
      show({ state: 'asking', watermark });
      let answer;
      try {
        answer = await fetchDelta(watermark, controller.signal);
      } catch (error) {
        answer = { status: 0, body: { error: 'network' } };
      }
      if (mine !== generation) {
        return;   // turned off (or on again) while this was in flight
      }
      inFlight = null;
      const body = answer.body ?? {};
      if (answer.status === 200 && typeof body.watermark === 'string') {
        watermark = body.watermark;
        show({ state: 'updated', rows: body.rows ?? {}, changed: body.changed ?? 0, notes: body.notes ?? [], watermark });
        schedule(pollMs);
      } else if (body.error === 'busy') {
        const waitMs = Math.max(pollMs, (body.retryAfter ?? 60) * 1000);
        show({ state: 'busy', waitMs, watermark });
        schedule(waitMs);
      } else {
        show({ state: 'failed', watermark });
        schedule(pollMs);
      }
    }

    function start() {
      if (on) {
        return;
      }
      on = true;
      generation++;
      show({ state: 'on', watermark });
      schedule(pollMs);
      timers.clearTimeout(refreshTimer);
      refreshTimer = timers.setTimeout(() => { if (on) { reload(); } }, fullRefreshMs);
    }

    function stop() {
      on = false;
      generation++;
      timers.clearTimeout(pollTimer);
      timers.clearTimeout(refreshTimer);
      if (inFlight !== null) {
        inFlight.abort();
        inFlight = null;
      }
      show({ state: 'off', watermark });
    }

    return { start, stop, isOn: () => on, watermark: () => watermark };
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { createMarketLive };
    return;
  }

  // ---- the wiring ------------------------------------------------------------------------------
  const box = root.document && root.document.querySelector('[data-market-live]');
  if (!box) {
    return;
  }
  const button = box.querySelector('[data-live-toggle]');
  const status = box.querySelector('[data-live-status]');
  const rows = root.document.querySelector('[data-live-rows]');
  const hotel = box.dataset.hotel;
  const visible = rows ? Array.from(rows.querySelectorAll('tr[data-cn]'), (tr) => tr.dataset.cn) : [];

  const time = () => new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  const say = (text) => { status.textContent = text; };

  const live = createMarketLive({
    watermark: box.dataset.watermark,
    pollMs: Number(box.dataset.pollSeconds) * 1000,
    fullRefreshMs: Number(box.dataset.fullRefreshSeconds) * 1000,
    isVisible: () => root.document.visibilityState !== 'hidden',
    fetchDelta: async (watermark, signal) => {
      const query = new URLSearchParams({ hotel, since: watermark, cn: visible.join(',') });
      const response = await root.fetch(box.dataset.endpoint + '?' + query, { signal, headers: { Accept: 'application/json' } });
      return { status: response.status, body: await response.json().catch(() => ({})) };
    },
    // The full refresh keeps updates on: the reloaded page starts them again (?live=1).
    reload: () => {
      const url = new URL(root.location.href);
      url.searchParams.set('live', '1');
      root.location.replace(url.toString());
    },
    render: (s) => {
      if (s.state === 'on' || s.state === 'off') {
        button.setAttribute('aria-pressed', s.state === 'on' ? 'true' : 'false');
        button.textContent = s.state === 'on' ? 'Live updates: on' : 'Live updates: off';
        say(s.state === 'on' ? 'Live updates on: checking every minute.' : 'Live updates off.');
      } else if (s.state === 'updated') {
        let patched = 0;
        for (const [cn, html] of Object.entries(s.rows)) {
          const tr = rows && rows.querySelector('tr[data-cn="' + CSS.escape(cn) + '"]');
          if (tr) {
            tr.outerHTML = html;
            patched++;
          }
        }
        const notes = s.notes.length > 0 ? ' ' + s.notes.join(' ') : '';
        say('Checked at ' + time() + ': ' + patched + ' of the rows shown changed (' + s.changed + ' on the hotel).' + notes);
      } else if (s.state === 'busy') {
        say('Furni.info is busy: trying again in ' + Math.round(s.waitMs / 1000) + ' seconds.');
      } else if (s.state === 'failed') {
        say('Couldn’t check at ' + time() + '. The table is as of the last successful check; trying again in a minute.');
      }
    },
  });

  button.addEventListener('click', () => (live.isOn() ? live.stop() : live.start()));
  box.hidden = false;
  if (box.hasAttribute('data-start')) {
    live.start();
  }
})(typeof window !== 'undefined' ? window : globalThis);
