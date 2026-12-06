/*
 * Furni Club: "Check for newer changes" on the market log (market-log.php).
 *
 * Two parts:
 * 1. createMarketLog(): decides WHAT is new and what to keep. No DOM, so it is tested with Node's
 *    built-in runner (tests/js/market-log.test.cjs).
 * 2. The wiring at the bottom: the button, the status line, and adding rows.
 *
 * Rules:
 * - Nothing happens until the visitor asks. One check at a time; no polling.
 * - Each check starts from the watermark the server handed out (first the page's, then each
 *   answer's). A failed check keeps the old one, so nothing is skipped. The browser's clock never
 *   decides what is new.
 * - The log repeats its last two minutes on purpose (the settling window), so an answer can hold
 *   changes the page already shows. They are skipped by id, and the status says how many.
 * - After "busy", the button waits for the server's Retry-After.
 * - Without JavaScript the list is simply the page as loaded.
 */
(function (root) {
  'use strict';

  function createMarketLog(options) {
    const fetchDelta = options.fetchDelta;   // (watermark) => Promise<{status, body}>
    const now = options.now ?? (() => Date.now());
    const shown = new Set(options.shownIds ?? []);
    let watermark = options.watermark;
    let checking = false;
    let busyUntil = 0;

    async function check() {
      if (checking) {
        return { state: 'checking' };
      }
      if (now() < busyUntil) {
        return { state: 'busy', waitMs: busyUntil - now() };
      }
      checking = true;
      try {
        const { status, body } = await fetchDelta(watermark);
        if (status === 200 && body && Array.isArray(body.events) && typeof body.watermark === 'string') {
          const added = [];
          let repeated = 0;
          for (const event of body.events) {          // oldest first
            if (shown.has(event.id)) {
              repeated++;
            } else {
              shown.add(event.id);
              added.push(event);
            }
          }
          watermark = body.watermark;
          return { state: 'checked', added, repeated, notes: Array.isArray(body.notes) ? body.notes : [] };
        }
        if (status === 503 && body && body.error === 'busy') {
          busyUntil = now() + (Number(body.retryAfter) || 60) * 1000;
          return { state: 'busy', waitMs: busyUntil - now() };
        }
        return { state: 'failed' };
      } catch (e) {
        return { state: 'failed' };
      } finally {
        checking = false;
      }
    }

    return { check, watermark: () => watermark };
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { createMarketLog };
    return;
  }

  // ---- the wiring ------------------------------------------------------------------------------
  const box = root.document && root.document.querySelector('[data-market-log]');
  if (!box) {
    return;
  }
  const button = box.querySelector('[data-market-log-check]');
  const status = box.querySelector('[data-market-log-status]');
  const rows = root.document.querySelector('[data-market-log-rows]');
  const say = (text) => { status.textContent = text; };
  const time = () => new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

  const log = createMarketLog({
    watermark: box.dataset.watermark,
    shownIds: rows ? Array.from(rows.querySelectorAll('li[data-event-id]'), (li) => li.dataset.eventId) : [],
    fetchDelta: async (watermark) => {
      const response = await root.fetch('/market-log-delta.php?' + box.dataset.query + '&since=' + encodeURIComponent(watermark), { headers: { Accept: 'application/json' } });
      return { status: response.status, body: await response.json().catch(() => ({})) };
    },
  });

  button.addEventListener('click', async () => {
    button.disabled = true;
    say('Checking…');
    const r = await log.check();
    button.disabled = false;
    if (r.state === 'checked') {
      for (const event of r.added) {                   // oldest first, so each goes on top
        rows.insertAdjacentHTML('afterbegin', event.html);
      }
      const added = r.added.length === 0 ? 'No newer changes' : r.added.length + (r.added.length === 1 ? ' newer change' : ' newer changes') + ' added at the top';
      const repeated = r.repeated === 0 ? '' : ' ' + r.repeated + ' already shown were skipped: the log repeats its last two minutes.';
      say('Checked at ' + time() + '. ' + added + '.' + repeated + (r.notes.length > 0 ? ' ' + r.notes.join(' ') : ''));
    } else if (r.state === 'busy') {
      say('Furni.info is busy: try again in ' + Math.ceil(r.waitMs / 1000) + ' seconds.');
    } else if (r.state === 'failed') {
      say('Couldn’t check at ' + time() + '. The list is as it was; try again in a moment.');
    }
  });
  box.hidden = false;
})(typeof window !== 'undefined' ? window : globalThis);
