/*
 * Furni Club: the publishable-key embed demo (embed.php).
 *
 * This script runs in the visitor's browser and asks the Furni.info API directly, with a
 * publishable key (pk_...) the page was given. That key is meant to be visible; a secret key (sk_...)
 * never is. Two parts:
 * 1. interpret(): turns an answer (or the lack of one) into what the card says. No DOM, so it is
 *    tested with Node's built-in runner (tests/js/embed.test.cjs).
 * 2. The wiring at the bottom: it reads the card's data attributes and writes text, never markup.
 */
(function (root) {
  'use strict';

  const STATES = {
    'forbidden-origin': 'The API refused this page: it answered 403 forbidden-origin. A publishable key only works from the origins on its allow-list, and this page’s origin isn’t on it.',
    unauthorized: 'The API didn’t accept the key (401). It may be revoked, expired or mistyped.',
    'rate-limited': 'The key’s own, lower limits are used up for now (429). Try again in a moment.',
    'not-found': 'The API has no such furni (404).',
    network: 'The browser couldn’t read an answer. For a browser that usually means the page’s origin isn’t allowed by the key (the API’s answer carries no permission for it), or the network failed.',
    unexpected: 'The API answered, but not with something this card understands.',
  };

  /**
   * @param {{status?: number, body?: any, failed?: boolean}} answer  failed: no answer reached the page (a network error, or a browser block such as CORS)
   * @param {string} hotel
   * @returns {{state: string, message?: string, card?: object}}
   */
  function interpret(answer, hotel) {
    if (answer.failed || typeof answer.status !== 'number') {
      return { state: 'network', message: STATES.network };
    }
    const body = answer.body && typeof answer.body === 'object' ? answer.body : null;
    if (answer.status === 403 && body && typeof body.type === 'string' && body.type.endsWith('forbidden-origin')) {
      return { state: 'forbidden-origin', message: STATES['forbidden-origin'] };
    }
    if (answer.status === 401) return { state: 'unauthorized', message: STATES.unauthorized };
    if (answer.status === 429) return { state: 'rate-limited', message: STATES['rate-limited'] };
    if (answer.status === 404) return { state: 'not-found', message: STATES['not-found'] };
    if (answer.status !== 200 || !body || !body.data || !Array.isArray(body.data.hotels) || !body.data.furni) {
      return { state: 'unexpected', message: STATES.unexpected };
    }
    const head = body.data.hotels.find((h) => h && h.hotel === hotel);
    if (!head) {
      return { state: 'ok', card: { name: String(body.data.furni.name), hotel, price: null, note: 'Furni.info has no price for this item on this hotel in this answer.' } };
    }
    const priced = head.state === 'priced' && typeof head.current_price === 'number';
    const offers = typeof head.open_offers === 'number' ? head.open_offers : null;
    const asOf = head.freshness && typeof head.freshness.as_of === 'string' ? head.freshness.as_of : null;
    return {
      state: 'ok',
      card: {
        name: String(body.data.furni.name),
        hotel,
        price: priced ? head.current_price : null,
        offers,
        asOf,
        note: priced ? null : (head.state === 'no_offers' ? 'No offers are open for it right now.' : 'It has no current price here.'),
      },
    };
  }

  /** The key's own limits from /meta/quota, or null when the answer isn't one. Shown as the API says them, never hard-coded. */
  function interpretQuota(body) {
    const d = body && typeof body === 'object' ? body.data : null;
    if (!d || !d.key || !d.limits || typeof d.limits.burst_capacity !== 'number' || typeof d.limits.daily_requests !== 'number') return null;
    return { exposure: String(d.key.exposure), burst: d.limits.burst_capacity, daily: d.limits.daily_requests };
  }

  /** Asks the API and says what came back. The key goes only in the Authorization header, to `base`. */
  async function loadCard(options) {
    const url = options.base.replace(/\/$/, '') + '/v1/furni/' + encodeURIComponent(options.cn) + '/market?hotel=' + encodeURIComponent(options.hotel);
    let response;
    try {
      response = await options.fetchImpl(url, { headers: { Authorization: 'Bearer ' + options.key, Accept: 'application/json' }, credentials: 'omit', mode: 'cors' });
    } catch (e) {
      return interpret({ failed: true }, options.hotel);
    }
    let body = null;
    try {
      body = await response.json();
    } catch (e) {
      body = null;
    }
    return interpret({ status: response.status, body }, options.hotel);
  }

  /** The key's limits, or null if they can't be read: the card never depends on this. */
  async function loadQuota(options) {
    try {
      const response = await options.fetchImpl(options.base.replace(/\/$/, '') + '/v1/meta/quota', { headers: { Authorization: 'Bearer ' + options.key, Accept: 'application/json' }, credentials: 'omit', mode: 'cors' });
      return response.status === 200 ? interpretQuota(await response.json()) : null;
    } catch (e) {
      return null;
    }
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { interpret, interpretQuota, loadCard, loadQuota };
  }

  // --- wiring ---------------------------------------------------------------------------------------
  if (typeof document === 'undefined') return;
  const box = document.querySelector('[data-embed-card]');
  if (!box) return;
  const out = box.querySelector('[data-embed-out]');
  const say = (text) => { out.textContent = text; };

  loadCard({
    base: box.getAttribute('data-base') || '',
    key: box.getAttribute('data-key') || '',
    cn: box.getAttribute('data-cn') || '',
    hotel: box.getAttribute('data-hotel') || 'nl',
    fetchImpl: root.fetch.bind(root),
  }).then((r) => {
    box.setAttribute('data-state', r.state);
    if (r.state !== 'ok') {
      say(r.message + ' This page’s origin is ' + root.location.origin + '.');
      return;
    }
    const c = r.card;
    const lines = [c.name + ' on Habbo.' + c.hotel];
    lines.push(c.price !== null ? 'Lowest price: ' + c.price.toLocaleString('en') + ' credits' : c.note);
    if (c.offers !== null && c.offers !== undefined) lines.push(c.offers + (c.offers === 1 ? ' open offer' : ' open offers'));
    if (c.asOf) lines.push('As of ' + c.asOf.replace('T', ' ').replace('Z', ' UTC'));
    out.textContent = '';
    lines.forEach((line, i) => {
      const el = document.createElement(i === 0 ? 'strong' : 'span');
      el.textContent = line;
      out.appendChild(el);
      out.appendChild(document.createElement('br'));
    });
  });

  const limits = document.querySelector('[data-embed-limits]');
  if (limits) {
    loadQuota({ base: box.getAttribute('data-base') || '', key: box.getAttribute('data-key') || '', fetchImpl: root.fetch.bind(root) }).then((q) => {
      if (q) {
        limits.textContent = 'This key is ' + q.exposure + ', and the API says its own limits are a burst of ' + q.burst + ' requests and ' + q.daily.toLocaleString('en') + ' a day.';
      }
    });
  }
})(typeof window !== 'undefined' ? window : globalThis);
