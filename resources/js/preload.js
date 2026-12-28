// Preload belah layar
import { framesReady } from './load-order.js';

const root = document.querySelector('[data-preload]');
const html = document.documentElement;

// Selesai duluan terbaca
const line = root.querySelector('.pl__line--right').getAnimations()[0];
const drawn = line ? line.finished.catch(() => {}) : Promise.resolve();
const loaded = document.readyState === 'complete' ? Promise.resolve() : new Promise((resolve) => addEventListener('load', resolve, { once: true }));
const late = new Promise((resolve) => setTimeout(resolve, 12000)); // Jangan tahan lama

// Kerangka orbit ikut ditunggu
Promise.all([drawn, Promise.race([Promise.all([loaded, framesReady]), late])]).then(() => {
  root.classList.add('is-open');
  root.querySelector('.pl__half--top').addEventListener('transitionend', () => html.classList.remove('is-preload'), { once: true });
});
