/*
 * Furni Club: the hover layer of the online chart (hotel.php).
 *
 * Two parts:
 * 1. bucketAt(): which bucket a point on the chart belongs to. No DOM, so it is tested with Node's
 *    built-in runner (tests/js/presence-chart.test.cjs).
 * 2. The wiring at the bottom: a crosshair that snaps to the nearest bucket, and one tooltip listing
 *    every series there. The arrow keys move it when the chart has focus.
 *
 * The tooltip only repeats what the table view under the chart already shows. Labels are inserted
 * with textContent. Without JavaScript the chart is simply the picture.
 */
(function (root) {
  'use strict';

  /** The bucket index under x, for n buckets spread evenly between plotLeft and plotRight. */
  function bucketAt(x, plotLeft, plotRight, n) {
    if (n <= 0) {
      return -1;
    }
    const step = (plotRight - plotLeft) / n;
    const i = Math.floor((x - plotLeft) / step);

    return Math.min(n - 1, Math.max(0, i));
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { bucketAt };
    return;
  }

  // ---- the wiring ------------------------------------------------------------------------------
  const doc = root.document;
  const series = ['Confirmed online', 'Estimated online', 'In open public rooms'];
  doc && doc.querySelectorAll('[data-presence-chart]').forEach((figure) => {
    const svg = figure.querySelector('svg[data-points]');
    if (!svg) {
      return;
    }
    const points = JSON.parse(svg.getAttribute('data-points'));
    const [left, right, top, bottom] = svg.getAttribute('data-plot').split(' ').map(Number);
    const width = svg.viewBox.baseVal.width;
    const step = (right - left) / points.length;

    const cross = doc.createElementNS('http://www.w3.org/2000/svg', 'line');
    cross.setAttribute('class', 'pchart__cross');
    cross.setAttribute('y1', String(top));
    cross.setAttribute('y2', String(bottom));
    cross.style.display = 'none';
    svg.appendChild(cross);
    const tip = doc.createElement('div');
    tip.className = 'pchart-tip';
    tip.hidden = true;
    tip.setAttribute('role', 'status');
    figure.appendChild(tip);

    let current = -1;
    function show(i) {
      current = i;
      const p = points[i];
      const x = left + step * (i + 0.5);
      cross.setAttribute('x1', String(x));
      cross.setAttribute('x2', String(x));
      cross.style.display = '';
      tip.replaceChildren();
      const head = doc.createElement('div');
      head.textContent = p.label + (p.note ? ' · ' + p.note : '');
      tip.appendChild(head);
      p.values.forEach((v, s) => {
        const row = doc.createElement('div');
        const key = doc.createElement('span');
        key.className = 'key key--s' + (s + 1);
        const value = doc.createElement('b');
        value.textContent = v === null ? '—' : v.toLocaleString('en');
        row.append(key, value, doc.createTextNode(' ' + series[s]));
        tip.appendChild(row);
      });
      tip.hidden = false;
      // Measured from the figure, so a chart scrolled sideways on a phone still places it right.
      const box = svg.getBoundingClientRect();
      const frame = figure.getBoundingClientRect();
      const scale = box.width / width;
      const px = box.left - frame.left + x * scale;
      tip.style.left = Math.max(0, Math.min(px + 12, figure.clientWidth - tip.offsetWidth - 4)) + 'px';
      tip.style.top = (box.top - frame.top + top * scale) + 'px';
    }
    function hide() {
      current = -1;
      cross.style.display = 'none';
      tip.hidden = true;
    }

    svg.addEventListener('pointermove', (event) => {
      const box = svg.getBoundingClientRect();
      show(bucketAt((event.clientX - box.left) * (width / box.width), left, right, points.length));
    });
    svg.addEventListener('pointerleave', hide);
    figure.tabIndex = 0;
    figure.addEventListener('focus', () => show(current < 0 ? points.length - 1 : current));
    figure.addEventListener('blur', hide);
    figure.addEventListener('keydown', (event) => {
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        show(Math.min(points.length - 1, Math.max(0, current + (event.key === 'ArrowLeft' ? -1 : 1))));
      } else if (event.key === 'Escape') {
        hide();
      }
    });
  });
})(typeof window !== 'undefined' ? window : globalThis);
