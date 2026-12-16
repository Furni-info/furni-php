// The room studio's editor: a canvas laid over the server-drawn room picture.
//
// The picture is always Furni.info's own render; this script only changes the spec's item lines (the
// textarea is the source of truth) and asks for a new picture. The render says where tile (0,0) landed
// (X-Studio-Origin, from the SDK's RenderImage::tileOrigin()), so
//   screen = origin + ((x - y) * 32, (x + y) * 16 - z * 32) * scale
// maps tiles to pixels and back. Everything above the DOM section is pure and tested with node.
//
// Controls, as in the game: Ctrl-click picks an item up, Shift-click turns it, Alt-drag (or plain drag)
// moves it, double-click steps its state. Delete removes, R turns, arrows nudge, Ctrl+Z / Ctrl+Y undo and redo.
(function (root) {
  'use strict';

  // ---- Geometry ---------------------------------------------------------------------------------
  function toScreen(view, x, y, z) {
    z = z || 0;
    return [view.origin[0] + (x - y) * 32 * view.scale, view.origin[1] + ((x + y) * 16 - z * 32) * view.scale];
  }

  // Continuous room coordinates under a screen point, for a point at height z.
  function toRoom(view, px, py, z) {
    z = z || 0;
    const u = (px - view.origin[0]) / (32 * view.scale);
    const v = ((py - view.origin[1]) / view.scale + z * 32) / 16;
    return [(u + v) / 2, (v - u) / 2];
  }

  // The tiles an item covers: a quarter turn swaps its sides.
  function footprint(meta, dir) {
    const m = meta || { w: 1, l: 1 };
    return dir === 2 || dir === 6 ? [m.l, m.w] : [m.w, m.l];
  }

  // ---- The spec's text ------------------------------------------------------------------------------
  // A floor line is "classname x y [direction] [state]"; a wall line (":w=…") is kept as it was written.
  const FLOOR = /^([\w.*\-]{1,100})\s+(\d{1,2})\s+(\d{1,2})(?:\s+(\d))?(?:\s+([\w\-]{1,30}))?$/;

  function parseItems(text) {
    return String(text).replace(/\r/g, '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean).map(function (line) {
      const m = FLOOR.exec(line);
      if (!m) return { kind: 'raw', raw: line };
      return { kind: 'floor', cn: m[1], x: +m[2], y: +m[3], dir: m[4] === undefined ? null : +m[4], state: m[5] === undefined ? null : m[5] };
    });
  }

  function formatItems(entries) {
    return entries.map(function (e) {
      if (e.kind !== 'floor') return e.raw;
      const tail = e.state !== null ? ' ' + (e.dir !== null ? e.dir : 2) + ' ' + e.state : (e.dir !== null ? ' ' + e.dir : '');
      return e.cn + ' ' + e.x + ' ' + e.y + tail;
    }).join('\n');
  }

  // The plan: rows of tile heights, x = no tile.
  function parsePlan(text) {
    return String(text).replace(/\r/g, '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
  }
  function walkable(plan, x, y) {
    const row = plan[y];
    return row !== undefined && x >= 0 && x < row.length && row[x].toLowerCase() !== 'x';
  }

  // ---- Where things can go --------------------------------------------------------------------------
  function covers(entry, meta, tx, ty) {
    const f = footprint(meta, entry.dir === null ? defaultDir(meta) : entry.dir);
    return tx >= entry.x && ty >= entry.y && tx < entry.x + f[0] && ty < entry.y + f[1];
  }
  function defaultDir(meta) {
    return meta && meta.dirs && meta.dirs.length ? (meta.dirs.indexOf(2) >= 0 ? 2 : meta.dirs[0]) : 2;
  }

  // Whether an item of this meta may stand at x,y facing dir: on plan tiles, not on a non-stackable item.
  function canPlace(plan, entries, metaOf, meta, x, y, dir, ignore) {
    const f = footprint(meta, dir);
    for (let tx = x; tx < x + f[0]; tx++) {
      for (let ty = y; ty < y + f[1]; ty++) {
        if (!walkable(plan, tx, ty)) return false;
        for (const o of entries) {
          if (o === ignore || o.kind !== 'floor') continue;
          const om = metaOf(o.cn);
          if (covers(o, om, tx, ty) && !(om && om.stack)) return false;
        }
      }
    }
    return true;
  }

  // The front-most item under a screen point. An item stands up, so a point above its tiles can still
  // be on it: look at the point lowered by each height the item reaches.
  function pick(view, entries, metaOf, px, py) {
    let best = null, bestDepth = -Infinity;
    for (const e of entries) {
      if (e.kind !== 'floor') continue;
      const meta = metaOf(e.cn);
      const reach = (meta && meta.z ? meta.z : 1) + 1.5;
      for (let z = 0; z <= reach; z += 0.25) {
        const r = toRoom(view, px, py, z);
        if (covers(e, meta, Math.floor(r[0]), Math.floor(r[1]))) {
          const f = footprint(meta, e.dir === null ? defaultDir(meta) : e.dir);
          const depth = e.x + f[0] + e.y + f[1];
          if (depth > bestDepth) { best = e; bestDepth = depth; }
          break;
        }
      }
    }
    return best;
  }

  // ---- Edits (each returns a new list; the old one is untouched, so undo is a stack of them) -----------
  const replace = function (entries, old, next) { return entries.map(function (e) { return e === old ? next : e; }); };

  function rotate(entries, e, meta) {
    const dirs = meta && meta.dirs && meta.dirs.length ? meta.dirs : [2];
    const at = dirs.indexOf(e.dir === null ? defaultDir(meta) : e.dir);
    return replace(entries, e, Object.assign({}, e, { dir: dirs[(at + 1) % dirs.length] }));
  }
  function stepState(entries, e, meta) {
    const states = meta && meta.states ? meta.states : 1;
    if (states < 2) return entries;
    const next = ((parseInt(e.state === null ? '0' : e.state, 10) || 0) + 1) % states;
    return replace(entries, e, Object.assign({}, e, { state: next === 0 ? null : String(next) }));
  }
  const moveTo = function (entries, e, x, y) { return replace(entries, e, Object.assign({}, e, { x: x, y: y })); };
  const remove = function (entries, e) { return entries.filter(function (o) { return o !== e; }); };
  function add(entries, cn, x, y, dir, max) {
    if (entries.length >= max) return entries;
    return entries.concat([{ kind: 'floor', cn: cn, x: x, y: y, dir: dir, state: null }]);
  }

  // ---- History: a stack of item texts -----------------------------------------------------------------
  function history(initial) {
    const past = [initial];
    let at = 0;
    return {
      push: function (text) { if (text === past[at]) return; past.length = at + 1; past.push(text); at++; },
      undo: function () { if (at > 0) at--; return past[at]; },
      redo: function () { if (at < past.length - 1) at++; return past[at]; },
      canUndo: function () { return at > 0; },
      canRedo: function () { return at < past.length - 1; },
    };
  }

  const core = { toScreen, toRoom, footprint, parseItems, formatItems, parsePlan, walkable, canPlace, pick, rotate, stepState, moveTo, remove, add, history, defaultDir, covers };
  if (typeof module !== 'undefined' && module.exports) module.exports = core;
  if (typeof document === 'undefined') return;

  // ---- The page ---------------------------------------------------------------------------------------
  const host = document.querySelector('[data-room-editor]');
  if (!host) return;
  const $ = function (s) { return host.querySelector(s); };
  const img = $('[data-room-img]'), cv = $('[data-room-overlay]'), ctx = cv.getContext('2d');
  const status = $('[data-room-status]');
  const itemsBox = document.getElementById('r-items');
  const planBox = document.getElementById('r-plan');
  const max = parseInt(host.getAttribute('data-max-items') || '20', 10);
  const palette = $('[data-room-palette]');
  const FIELDS = ['preset', 'plan', 'door', 'floor', 'wall', 'land', 'wallh', 'hidewalls', 'items'];
  const form = itemsBox.form;

  const metas = new Map();        // classname -> meta | null | Promise
  const stills = new Map();       // url -> HTMLImageElement
  let view = null;                // {origin: [x, y], scale}
  let entries = parseItems(itemsBox.value);
  let hist = history(itemsBox.value);
  let sel = null, drag = null, hand = null, pointer = null;
  let controller = null, timer = null;

  const metaNow = function (cn) { const m = metas.get(cn); return m && !(m instanceof Promise) ? m : null; };
  function loadMeta(cn) {
    if (metas.has(cn)) return Promise.resolve(metas.get(cn));
    const p = fetch('/studio-room-furni.php?cn=' + encodeURIComponent(cn)).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; })
      .then(function (m) { metas.set(cn, m); draw(); return m; });
    metas.set(cn, p);
    return p;
  }
  function say(text) { status.textContent = text; }

  function query(scale) {
    const q = new URLSearchParams();
    FIELDS.forEach(function (f) {
      const el = form.elements[f];
      if (el && 'value' in el && el.value !== '' && !(el.type === 'checkbox' && !el.checked)) q.set(f, el.value);
    });
    q.set('items', itemsBox.value);
    return { q: q, scale: scale };
  }

  function sync(text) {
    itemsBox.value = text;
    entries = parseItems(text);
    schedule();
  }
  function commit(next) {
    const text = formatItems(next);
    hist.push(text);
    sync(text);
    buttons();
  }

  function schedule() { clearTimeout(timer); timer = setTimeout(render, 120); }
  async function render() {
    if (controller) controller.abort();
    controller = new AbortController();
    const p = query(2);
    p.q.set('scale', '2');
    say('Drawing…');
    try {
      const r = await fetch('/studio-room-image.php?' + p.q, { signal: controller.signal });
      const origin = (r.headers.get('X-Studio-Origin') || '').split(',').map(Number);
      const scale = Number(r.headers.get('X-Studio-Scale') || 2);
      if (!r.ok || origin.length !== 2 || origin.some(isNaN)) { say('The room could not be drawn; the picture below is the last good one.'); return; }
      const blob = await r.blob();
      const url = URL.createObjectURL(blob);
      img.onload = function () {
        cv.width = img.naturalWidth; cv.height = img.naturalHeight;
        view = { origin: origin, scale: scale };
        say('');
        draw();
      };
      img.src = url;
    } catch (e) {
      if (e && e.name === 'AbortError') return;
      say('The room could not be drawn right now.');
    }
    // The spec's code and JSON follow the picture, from the same builder the page uses.
    const c = new URLSearchParams(query(2).q); c.set('parts', 'code');
    fetch('/studio-room.php?' + c).then(function (r) { return r.json(); }).then(function (j) {
      const code = document.querySelector('[data-room-code]'), json = document.querySelector('[data-room-json]');
      if (code && j.code) code.textContent = j.code;
      if (json && j.json) json.textContent = j.json;
      const next = new URLSearchParams(query(2).q);
      history_replace(next);
    }).catch(function () {});
  }
  function history_replace(q) { try { root.history.replaceState(null, '', '?' + q); } catch (e) { /* the address is a nicety */ } }

  // ---- Drawing the overlay -------------------------------------------------------------------------
  function diamond(x, y, w, l, fill, stroke) {
    const a = toScreen(view, x, y), b = toScreen(view, x + w, y), c = toScreen(view, x + w, y + l), d = toScreen(view, x, y + l);
    ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.lineTo(c[0], c[1]); ctx.lineTo(d[0], d[1]); ctx.closePath();
    if (fill) { ctx.fillStyle = fill; ctx.fill(); }
    if (stroke) { ctx.strokeStyle = stroke; ctx.lineWidth = 2; ctx.stroke(); }
  }
  function stillOf(cn, dir) {
    const m = metaNow(cn);
    const url = m && m.still ? (m.still[String(dir)] || m.still[Object.keys(m.still)[0]]) : null;
    if (!url) return null;
    let im = stills.get(url);
    if (!im) { im = new Image(); im.onload = draw; im.src = url; stills.set(url, im); }
    return im.complete && im.naturalWidth ? im : null;
  }
  function ghost(cn, dir, x, y, ok) {
    const meta = metaNow(cn), f = footprint(meta, dir);
    diamond(x, y, f[0], f[1], ok ? 'rgba(80,220,140,.35)' : 'rgba(240,80,80,.35)', ok ? '#50dc8c' : '#f05050');
    const im = stillOf(cn, dir);
    if (!im) return;
    // The picture's bottom centre rests on the middle of the footprint's front edge: an approximation of
    // where the game draws it; the tiles outlined above are the exact part.
    const p = toScreen(view, x + f[0] / 2 + f[1] / 2 - 0.5 + 0.5, y + f[1] / 2 + f[0] / 2 - 0.5 + 0.5);
    const anchor = toScreen(view, x + f[0], y + f[1]);
    ctx.globalAlpha = 0.6;
    ctx.drawImage(im, p[0] - im.naturalWidth / 2 + (anchor[0] - p[0]) * 0, anchor[1] - im.naturalHeight - 8 * view.scale + 8 * view.scale, im.naturalWidth, im.naturalHeight);
    ctx.globalAlpha = 1;
  }
  function draw() {
    if (!view) return;
    ctx.clearRect(0, 0, cv.width, cv.height);
    if (sel && entries.indexOf(sel) >= 0 && !(drag && drag.moved)) {
      const f = footprint(metaNow(sel.cn), sel.dir === null ? defaultDir(metaNow(sel.cn)) : sel.dir);
      diamond(sel.x, sel.y, f[0], f[1], 'rgba(70,190,245,.18)', '#46bef5');
    }
    if (drag && drag.moved && drag.target) ghost(drag.entry.cn, drag.target.dir, drag.target.x, drag.target.y, drag.ok);
    else if (hand && pointer) {
      const r = toRoom(view, pointer[0], pointer[1], 0), meta = metaNow(hand.cn), dir = hand.dir, f = footprint(meta, dir);
      const x = Math.floor(r[0] - (f[0] - 1) / 2), y = Math.floor(r[1] - (f[1] - 1) / 2);
      hand.at = [x, y]; hand.ok = !!meta && entries.length < max && canPlace(parsePlan(planBox.value), entries, metaNow, meta, x, y, dir, null);
      ghost(hand.cn, dir, x, y, hand.ok);
    } else if (pointer && !drag) {
      const r = toRoom(view, pointer[0], pointer[1], 0);
      diamond(Math.floor(r[0]), Math.floor(r[1]), 1, 1, 'rgba(255,255,255,.08)', null);
    }
  }

  // ---- Pointer and keyboard ---------------------------------------------------------------------------
  const pos = function (e) {
    const r = cv.getBoundingClientRect();
    return [(e.clientX - r.left) * (cv.width / r.width), (e.clientY - r.top) * (cv.height / r.height)];
  };
  function buttons() {
    const u = $('[data-act=undo]'), r = $('[data-act=redo]');
    if (u) u.disabled = !hist.canUndo();
    if (r) r.disabled = !hist.canRedo();
  }
  function startHand(cn, dir) {
    loadMeta(cn).then(function (m) {
      if (!m) { say('That furni can’t be placed here.'); return; }
      hand = { cn: cn, dir: dir === undefined || dir === null ? defaultDir(m) : dir, at: null, ok: false };
      cv.focus();
      say('Click a tile to place it. Esc cancels.');
      draw();
    });
  }

  cv.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  cv.addEventListener('pointerdown', function (e) {
    if (!view || e.button !== 0) return;
    cv.focus({ preventScroll: true });
    const p = pos(e);
    if (hand) {
      if (hand.ok && hand.at) {
        const e2 = add(entries, hand.cn, hand.at[0], hand.at[1], hand.dir, max);
        commit(e2);
        sel = e2[e2.length - 1];
        hand = null; say('');
      } else say(entries.length >= max ? 'The room is full (' + max + ' items).' : 'It doesn’t fit there.');
      draw();
      return;
    }
    const o = pick(view, entries, metaNow, p[0], p[1]);
    if (e.ctrlKey || e.metaKey) {
      if (o) { const next = remove(entries, o); commit(next); startHand(o.cn, o.dir); sel = null; }
      return;
    }
    if (e.shiftKey) {
      if (o) { const next = rotate(entries, o, metaNow(o.cn)); commit(next); sel = next[entries.indexOf(o)] || null; sel = parseItems(itemsBox.value).find(function (n) { return n.cn === o.cn && n.x === o.x && n.y === o.y; }) || null; }
      return;
    }
    sel = o;
    draw();
    if (!o) return;
    drag = { entry: o, start: p, moved: false, target: null, ok: false, grab: toRoom(view, p[0], p[1], 0) };
    cv.setPointerCapture(e.pointerId);
  });
  cv.addEventListener('pointermove', function (e) {
    if (!view) return;
    const p = pos(e);
    pointer = p;
    if (drag) {
      if (!drag.moved && Math.hypot(p[0] - drag.start[0], p[1] - drag.start[1]) < 6) return;
      drag.moved = true;
      const r = toRoom(view, p[0], p[1], 0);
      const dx = Math.round(r[0] - drag.grab[0]), dy = Math.round(r[1] - drag.grab[1]);
      const dir = drag.entry.dir === null ? defaultDir(metaNow(drag.entry.cn)) : drag.entry.dir;
      drag.target = { x: drag.entry.x + dx, y: drag.entry.y + dy, dir: dir };
      drag.ok = canPlace(parsePlan(planBox.value), entries, metaNow, metaNow(drag.entry.cn), drag.target.x, drag.target.y, dir, drag.entry);
    }
    draw();
  });
  cv.addEventListener('pointerup', function () {
    const d = drag;
    drag = null;
    if (!d || !d.moved) { draw(); return; }
    if (!d.ok) { say('It doesn’t fit there.'); draw(); return; }
    commit(moveTo(entries, d.entry, d.target.x, d.target.y));
    sel = parseItems(itemsBox.value).find(function (n) { return n.cn === d.entry.cn && n.x === d.target.x && n.y === d.target.y; }) || null;
    draw();
  });
  cv.addEventListener('pointerleave', function () { pointer = null; draw(); });
  cv.addEventListener('dblclick', function (e) {
    if (!view || hand) return;
    const p = pos(e), o = pick(view, entries, metaNow, p[0], p[1]);
    if (o) { const m = metaNow(o.cn); if (m && m.states > 1) commit(stepState(entries, o, m)); else say('This one has no other state.'); }
  });
  cv.addEventListener('keydown', function (e) {
    const mod = e.ctrlKey || e.metaKey;
    if (e.key === 'Escape') { hand = null; say(''); draw(); return; }
    if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); sync(e.shiftKey ? hist.redo() : hist.undo()); sel = null; buttons(); return; }
    if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); sync(hist.redo()); sel = null; buttons(); return; }
    if (!sel || entries.indexOf(sel) < 0) return;
    const d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
    if (d) {
      e.preventDefault();
      const dir = sel.dir === null ? defaultDir(metaNow(sel.cn)) : sel.dir;
      if (canPlace(parsePlan(planBox.value), entries, metaNow, metaNow(sel.cn), sel.x + d[0], sel.y + d[1], dir, sel)) { const at = sel; commit(moveTo(entries, at, at.x + d[0], at.y + d[1])); sel = entries.find(function (n) { return n.cn === at.cn && n.x === at.x + d[0] && n.y === at.y + d[1]; }) || null; draw(); }
      return;
    }
    if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); commit(remove(entries, sel)); sel = null; draw(); return; }
    if (e.key.toLowerCase() === 'r') { const at = sel; commit(rotate(entries, at, metaNow(at.cn))); sel = entries.find(function (n) { return n.cn === at.cn && n.x === at.x && n.y === at.y; }) || null; draw(); }
  });

  if (palette) {
    palette.querySelectorAll('[data-add]').forEach(function (b) {
      b.hidden = false;
      b.addEventListener('click', function () { startHand(b.getAttribute('data-add')); });
    });
  }
  host.querySelectorAll('[data-act]').forEach(function (b) {
    b.addEventListener('click', function () {
      const act = b.getAttribute('data-act');
      if (act === 'undo') sync(hist.undo());
      if (act === 'redo') sync(hist.redo());
      sel = null; buttons(); cv.focus();
    });
  });
  itemsBox.addEventListener('change', function () { entries = parseItems(itemsBox.value); hist.push(itemsBox.value); buttons(); schedule(); });

  host.setAttribute('data-ready', '');
  cv.tabIndex = 0;
  buttons();
  Array.from(new Set(entries.filter(function (e) { return e.kind === 'floor'; }).map(function (e) { return e.cn; }))).forEach(loadMeta);
  render();
})(typeof window !== 'undefined' ? window : globalThis);
