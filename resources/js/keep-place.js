// Posisi saat layar diputar
const blocks = [...document.querySelectorAll('main > *')];
let width = window.innerWidth;
let place = null;

const mark = () => {
  const line = window.scrollY;
  for (const el of blocks) {
    const top = el.getBoundingClientRect().top + line;
    if (el.offsetHeight && top + el.offsetHeight > line) {
      place = { el, part: (line - top) / el.offsetHeight };
      return;
    }
  }
  place = null;
};

window.addEventListener('scroll', mark, { passive: true });
window.addEventListener('resize', () => {
  // Hanya lebar berubah
  if (window.innerWidth === width) return;
  width = window.innerWidth;
  const kept = place;
  if (!kept) return;
  requestAnimationFrame(() => {
    const top = kept.el.getBoundingClientRect().top + window.scrollY;
    window.scrollTo({ top: top + kept.part * kept.el.offsetHeight, behavior: 'instant' });
  });
});
mark();
