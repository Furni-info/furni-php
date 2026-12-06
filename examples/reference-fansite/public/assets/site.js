// Furni Club: small progressive enhancements. The site works without JavaScript.
(() => {
  document.documentElement.classList.add('js');

  // A picture that fails to load becomes the placeholder instead of a broken image.
  // (Registered in the capture phase: image error events don't bubble.)
  const fail = (img) => {
    const frame = img.closest('.art');
    if (frame) {
      frame.classList.add('art--failed');
      img.remove();
    }
  };
  document.addEventListener('error', (event) => {
    const img = event.target;
    if (img instanceof HTMLImageElement && img.hasAttribute('data-fallback')) {
      fail(img);
    }
  }, true);
  // The /v0 renderer answers an unknown classname with a transparent 1×1 PNG (status 200), so a
  // "successful" load that is that small counts as a failure too.
  const blank = (img) => img.naturalWidth <= 1 && img.naturalHeight <= 1;
  document.addEventListener('load', (event) => {
    const img = event.target;
    if (img instanceof HTMLImageElement && img.hasAttribute('data-fallback') && blank(img)) {
      fail(img);
    }
  }, true);
  // Images that finished (or failed) before this script ran.
  document.querySelectorAll('img[data-fallback]').forEach((img) => {
    if (img.complete && blank(img)) {
      fail(img);
    }
  });

  // The hotel switcher deliberately does NOT submit on "change": keyboard users arrowing through
  // the list would be sent to a new page at every step. The Switch button submits.
})();
