// Parallax gambar
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

/**
 * Target parallax
 *
 * @type {Array<[string, number, number, number]>}
 */
const TARGETS = [
  ['.prj__frame img', -7, 7, 1.16],
  ['.pj-band img', -7, 7, 1.16],
  ['.fac__img img', -6, 6, 1.14],
  ['.types--project .card__img img', -4, 4, 1.1], // Bangunan tetap utuh
];

/**
 * Pasang parallax
 *
 * @returns {gsap.Context|null}
 */
export function initParallax(scope = document) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return null;

  return gsap.context(() => {
    for (const [selector, from, to, scale] of TARGETS) {
      for (const img of scope.querySelectorAll(selector)) {
        gsap.fromTo(
          img,
          { yPercent: from, scale, force3D: true },
          {
            yPercent: to,
            ease: 'none',
            scrollTrigger: { trigger: img.parentElement, start: 'top bottom', end: 'bottom top', scrub: 0.6 },
          },
        );
      }
    }
    // Logo lapisan depan
    for (const logo of scope.querySelectorAll('.prj__logo')) {
      gsap.fromTo(
        logo,
        { y: 10 },
        {
          y: -22,
          ease: 'none',
          scrollTrigger: { trigger: logo.parentElement, start: 'top bottom', end: 'bottom top', scrub: 0.6 },
        },
      );
    }
  }, scope);
}
