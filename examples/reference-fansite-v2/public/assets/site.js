// Furni Club: a picture that fails to load becomes a placeholder instead of a broken image.
// The /v0 renderer answers an unknown classname with a transparent 1×1 PNG (status 200), so a
// "successful" load that small counts as a failure too. The site works without JavaScript.
(() => {
  const blank = (img) => img.naturalWidth <= 1 && img.naturalHeight <= 1;
  const fail = (img) => {
    const frame = img.closest('.art, .avatar');
    if (frame) {
      frame.classList.add(frame.classList.contains('avatar') ? 'avatar--failed' : 'art--failed');
      img.remove();
    }
  };
  // Image events don't bubble, so listen in the capture phase.
  document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement && event.target.hasAttribute('data-fallback')) {
      fail(event.target);
    }
  }, true);
  document.addEventListener('load', (event) => {
    if (event.target instanceof HTMLImageElement && event.target.hasAttribute('data-fallback') && blank(event.target)) {
      fail(event.target);
    }
  }, true);
  // Pictures that finished before this script ran.
  document.querySelectorAll('img[data-fallback]').forEach((img) => {
    if (img.complete && blank(img)) {
      fail(img);
    }
  });
})();
