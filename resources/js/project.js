// Entri halaman proyek
import './hero.js';
import './masterplan.js';
import './scroll-scene.js';
import './facilities-swiper.js';
import './view-cursor.js';
import './lightbox.js';
import './unit-filter.js';
import './project-page.js';
import './whatsapp.js';
import './keep-place.js';

// 360° bila ada
if (document.querySelector('[data-spin]')) {
  import('./spin-scene.js');
}

// Tab dengan transisi
if (document.querySelector('[data-view-moves]')) {
  import('./view-moves.js');
}
