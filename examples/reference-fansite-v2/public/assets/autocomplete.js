/*
 * Furni Club: search-box suggestions.
 *
 * Two parts:
 * 1. createSuggester(): decides WHEN to ask and WHICH answer to show. No DOM, so it is tested with
 *    Node's built-in runner (tests/js/autocomplete.test.cjs).
 * 2. The combobox wiring at the bottom: keyboard, mouse, ARIA, and drawing each state.
 *
 * Rules:
 * - Ask only after 2+ characters and 250 ms without typing (the debounce).
 * - Any change of the text, the hotel, or Escape makes everything pending obsolete at once: the
 *   debounce timer stops, the browser request is aborted and the old suggestions disappear. An
 *   aborted request may still have reached the server and the API, so aborting does not save
 *   quota; the debounce is what keeps requests few.
 * - An answer is shown only if it belongs to the newest query and the current hotel, however late
 *   it arrives.
 * - Nothing is retried automatically. After "busy", the box pauses for the server's Retry-After.
 * - Without JavaScript, the form still submits to the full catalogue search.
 */
(function (root) {
  'use strict';

  function createSuggester(options) {
    const fetchSuggestions = options.fetchSuggestions;    // (query, hotel, signal) => Promise<{status, body}>
    const show = options.render;                           // (state) => void
    const debounceMs = options.debounceMs ?? 250;
    const minChars = options.minChars ?? 2;
    const timers = options.timers ?? root;
    const now = options.now ?? (() => Date.now());

    let debounceTimer = null;
    let newestRequest = 0;        // every request gets a number; only the newest may be shown
    let inFlight = null;          // AbortController of the request in flight
    let pausedUntil = 0;          // after "busy", no requests until this time

    function abortInFlight() {
      if (inFlight !== null) {
        inFlight.abort();
        inFlight = null;
      }
    }

    // Everything pending is now obsolete: the debounce timer, the request in flight (the browser is
    // asked to abort it, but the server may still answer, which the generation check then ignores).
    function invalidate() {
      timers.clearTimeout(debounceTimer);
      abortInFlight();
      newestRequest++;
    }

    // Called on every change of the text. Old suggestions go at once, so they can't be chosen.
    function update(rawQuery, hotel) {
      const query = rawQuery.trim();
      const typedAt = now();
      invalidate();
      if (query.length < minChars) {
        show({ state: 'idle' });
        return;
      }
      show({ state: 'typing' });
      debounceTimer = timers.setTimeout(() => ask(query, hotel, typedAt), debounceMs);
    }

    async function ask(query, hotel, typedAt) {
      const firedAt = now();
      if (firedAt < pausedUntil) {
        show({ state: 'busy', query, hotel });
        return;
      }
      abortInFlight();
      const request = ++newestRequest;
      const controller = new AbortController();
      inFlight = controller;
      show({ state: 'loading', query, hotel });

      let answer;
      try {
        answer = await fetchSuggestions(query, hotel, controller.signal);
      } catch (error) {
        if (error && error.name === 'AbortError') {
          return;                                   // replaced by a newer query
        }
        if (request === newestRequest) {
          inFlight = null;
          show({ state: 'error', query, hotel });   // no automatic retry
        }
        return;
      }
      if (request !== newestRequest) {
        return;                                     // an older answer never replaces a newer query
      }
      inFlight = null;
      const body = answer.body || {};
      if (body.query !== undefined && (body.query !== query || body.hotel !== hotel)) {
        return;                                     // belt and braces: not the question we asked
      }
      const timing = { typedAt, firedAt, respondedAt: now(), server: body.timing || null };

      if (answer.status === 200) {
        const items = Array.isArray(body.suggestions) ? body.suggestions : [];
        show({ state: items.length > 0 ? 'results' : 'empty', query, hotel, items, timing });
      } else if (body.error === 'busy') {
        pausedUntil = now() + 1000 * (body.retryAfter || 5);
        show({ state: 'busy', query, hotel, timing });
      } else {
        show({ state: 'error', query, hotel, timing });
      }
    }

    // The hotel changed: anything pending or shown belongs to the old hotel.
    function hotelChanged(rawQuery, hotel) {
      invalidate();
      show({ state: 'idle' });
      update(rawQuery, hotel);
    }

    // Escape: close the list and forget anything pending, until the text changes again.
    function dismiss() {
      invalidate();
      show({ state: 'dismissed' });
    }

    return { update, hotelChanged, dismiss };
  }

  if (typeof module === 'object' && module.exports) {
    module.exports = { createSuggester };
    return;
  }

  // ---- The combobox (browser only) ---------------------------------------------------------

  function wire(form) {
    const input = form.querySelector('[role="combobox"]');
    const list = form.querySelector('[role="listbox"]');
    const status = form.querySelector('.search__status');
    const hiddenHotel = form.querySelector('[data-hotel]');
    const hotelSelect = document.getElementById('hotel-select');
    const endpoint = form.getAttribute('data-endpoint');
    const devTiming = form.hasAttribute('data-dev-timing');
    let items = [];
    let active = -1;

    const currentHotel = () => (hotelSelect ? hotelSelect.value : hiddenHotel.value);

    async function fetchSuggestions(query, hotel, signal) {
      const url = endpoint + '?' + new URLSearchParams({ hotel, q: query });
      const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
      let body = {};
      try {
        body = await response.json();
      } catch (e) {
        body = {};
      }
      return { status: response.status, body };
    }

    function close() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    }

    function setActive(index) {
      const options = list.querySelectorAll('[role="option"]');
      options.forEach((option, i) => option.setAttribute('aria-selected', i === index ? 'true' : 'false'));
      active = index;
      if (index >= 0) {
        input.setAttribute('aria-activedescendant', options[index].id);
        options[index].scrollIntoView({ block: 'nearest' });
      } else {
        input.removeAttribute('aria-activedescendant');
      }
    }

    function render(s) {
      form.classList.toggle('is-loading', s.state === 'loading');
      if (s.state === 'loading') {
        status.textContent = 'Searching…';        // the list was already cleared when the text changed
        return;
      }
      if (s.state !== 'results') {
        items = [];
        list.replaceChildren();
        close();                                  // also resets the active option and its ARIA state
      }
      if (s.state === 'idle' || s.state === 'typing' || s.state === 'dismissed') {
        status.textContent = '';
      } else if (s.state === 'empty') {
        status.textContent = 'No furni match “' + s.query + '”. Press Enter to search the catalogue.';
      } else if (s.state === 'busy') {
        status.textContent = 'Suggestions are paused for a few seconds. Press Enter to search.';
      } else if (s.state === 'error') {
        status.textContent = 'Suggestions are unavailable right now. Press Enter to search.';
      } else if (s.state === 'results') {
        items = s.items;
        // Different furni can share a name (several "Troon"s): then show which one it is.
        const repeated = new Set(items.map((item) => item.name).filter((name, i, all) => all.indexOf(name) !== i));
        list.replaceChildren(...items.map((item, i) => {
          const li = document.createElement('li');
          li.id = 'site-search-option-' + i;
          li.setAttribute('role', 'option');
          li.setAttribute('aria-selected', 'false');
          li.className = 'search__option';
          const art = document.createElement('span');
          art.className = 'art art--chip';
          if (item.image) {
            const img = document.createElement('img');
            img.src = item.image;
            img.alt = '';
            img.setAttribute('data-fallback', '');
            art.append(img);
          } else {
            art.classList.add('art--empty');
          }
          art.setAttribute('data-glyph', item.name.charAt(0).toUpperCase());
          const name = document.createElement('span');
          name.className = 'search__name';
          name.textContent = item.name;
          const meta = document.createElement('span');
          meta.className = 'search__meta';
          meta.textContent = repeated.has(item.name) ? item.classname : item.category;
          li.append(art, name, meta);
          li.addEventListener('mousedown', (event) => event.preventDefault());   // keep focus in the box
          li.addEventListener('click', () => { window.location.href = item.url; });
          return li;
        }));
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        setActive(-1);                            // a new list starts with nothing chosen
        status.textContent = items.length + (items.length === 1 ? ' suggestion' : ' suggestions') + '. Use the arrow keys to choose.';
      }
      if (devTiming && s.timing) {
        recordTiming(s);
      }
    }

    // Development-only: how long each part took, from the last keystroke to painted suggestions.
    function recordTiming(s) {
      requestAnimationFrame(() => requestAnimationFrame(() => {
        const t = s.timing;
        const paintedAt = Date.now();
        const entry = {
          query: s.query,
          hotel: s.hotel,
          state: s.state,
          debounceMs: t.firedAt - t.typedAt,
          requestMs: t.respondedAt - t.firedAt,
          renderMs: paintedAt - t.respondedAt,
          totalMs: paintedAt - t.typedAt,
          server: t.server,
        };
        (window.furniClubTimings = window.furniClubTimings || []).push(entry);
        let panel = form.querySelector('.search__dev');
        if (!panel) {
          panel = document.createElement('p');
          panel.className = 'search__dev';
          form.append(panel);
        }
        const server = t.server ? ` · PHP ${t.server.handlerMs} ms (SDK ${t.server.sdkMs} ms, ${t.server.dispatched} sent, cache ${t.server.cache}, cost ${t.server.cost})` : '';
        panel.textContent = `dev · “${entry.query}”: ${entry.totalMs} ms to suggestions = debounce ${entry.debounceMs} + request ${entry.requestMs} + render ${entry.renderMs}${server}`;
      }));
    }

    const suggester = createSuggester({ fetchSuggestions, render });

    input.addEventListener('input', () => suggester.update(input.value, currentHotel()));

    input.addEventListener('keydown', (event) => {
      const open = !list.hidden && items.length > 0;
      if (event.key === 'ArrowDown' && open) {
        event.preventDefault();
        setActive((active + 1) % items.length);
      } else if (event.key === 'ArrowUp' && open) {
        event.preventDefault();
        setActive(active <= 0 ? items.length - 1 : active - 1);
      } else if (event.key === 'Enter' && open && active >= 0) {
        event.preventDefault();                   // open the chosen suggestion
        window.location.href = items[active].url;
      } else if (event.key === 'Escape') {
        // Close the list and forget anything pending, so a late answer can't reopen it. The text
        // stays (browsers would otherwise clear a search field), and Enter still searches.
        event.preventDefault();
        suggester.dismiss();
      }
      // Enter with nothing chosen submits the form: the full catalogue search.
    });

    input.addEventListener('blur', () => close());
    input.addEventListener('focus', () => {
      if (items.length > 0) {
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
      }
    });

    if (hotelSelect) {
      hotelSelect.addEventListener('change', () => {
        hiddenHotel.value = hotelSelect.value;    // the full search uses the chosen hotel too
        suggester.hotelChanged(input.value, hotelSelect.value);
      });
    }
  }

  document.querySelectorAll('form[data-autocomplete]').forEach(wire);
})(typeof globalThis !== 'undefined' ? globalThis : this);
