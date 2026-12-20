// Kartu tab bergeser
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Geser kartu saat tab berganti
 *
 * @param {HTMLElement[]} buttons
 * @param {() => void} change
 */
export function slideCards(buttons, change) {
  const parts = reduced ? [] : buttons.map((b) => b.closest('.tph__part')).filter(Boolean);
  const tops = parts.map((part) => part.getBoundingClientRect().top);
  change();
  tops.forEach((top, k) => {
    const shift = top - parts[k].getBoundingClientRect().top;
    if (shift) parts[k].animate([{ transform: `translateY(${shift}px)` }, { transform: 'none' }], { duration: 550, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' });
  });
}
