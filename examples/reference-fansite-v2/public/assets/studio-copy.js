// Copy buttons for the Studio's SDK snippets. Without this script the code is simply shown, to select.
(function (root) {
  'use strict';

  // The text a button copies: the code of the tile it sits in.
  function snippetOf(button) {
    const code = button.parentElement && button.parentElement.querySelector('pre code');
    return code ? code.textContent : '';
  }

  // Copies and says what happened in words; never throws.
  async function copy(text, clipboard) {
    if (!text) return 'Nothing to copy';
    if (!clipboard || typeof clipboard.writeText !== 'function') return 'Select the code to copy it';
    try {
      await clipboard.writeText(text);
      return 'Copied';
    } catch (e) {
      return 'Select the code to copy it';
    }
  }

  const api = { snippetOf, copy };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  if (typeof document === 'undefined') return;

  document.querySelectorAll('button[data-copy]').forEach(function (button) {
    button.hidden = false;
    const label = button.textContent;
    button.addEventListener('click', async function () {
      button.textContent = await copy(snippetOf(button), root.navigator && root.navigator.clipboard);
      setTimeout(function () { button.textContent = label; }, 1600);
    });
  });
})(typeof window !== 'undefined' ? window : globalThis);
