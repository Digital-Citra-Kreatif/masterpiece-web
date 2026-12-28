// Urutan unduh halaman
let done = () => {};

/** Frame ringan orbit selesai */
export const lightReady = new Promise((resolve) => { done = resolve; });
export const lightDone = () => done();

/** Kerangka orbit siap */
let opened = () => {};
export const framesReady = new Promise((resolve) => { opened = resolve; });
export const framesDone = () => opened();

if (!document.querySelector('[data-scene][data-base]')) {
  done();
  opened();
}
