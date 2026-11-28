/**
 * Muchat for PrestaShop
 *
 * @author    Muchat
 * @copyright Since 2025 Muchat
 * @license   Proprietary. All rights reserved.
 */
(() => {
  const root = document.getElementById('muchat-admin');
  if (!root) return;

  // The path hint explains what an empty list means for the selected mode.
  const mode = root.querySelector('#muchat-mode');
  if (mode) {
    const hints = root.querySelectorAll('#muchat-path-hint [data-mode]');
    const showHint = () => {
      for (const hint of hints) hint.hidden = hint.dataset.mode !== mode.value;
    };
    mode.addEventListener('change', showHint);
    window.addEventListener('pageshow', showHint);
    showHint();
  }

  // A description only matters for a field that is shared.
  for (const box of root.querySelectorAll('input[name="order_fields[]"]')) {
    const label = box.closest('tr')?.querySelector('input[type="text"]');
    if (!label) continue;
    const sync = () => { label.disabled = !box.checked; };
    box.addEventListener('change', sync);
    sync();
  }

  for (const button of root.querySelectorAll('[data-muchat-confirm]')) {
    button.addEventListener('click', (event) => {
      if (!window.confirm(button.dataset.muchatConfirm)) event.preventDefault();
    });
  }
})();
