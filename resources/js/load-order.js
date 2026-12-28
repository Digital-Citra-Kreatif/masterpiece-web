// Urutan unduh halaman
let done = () => {};

/** Frame ringan orbit selesai */
export const lightReady = new Promise((resolve) => { done = resolve; });
export const lightDone = () => done();

if (!document.querySelector('[data-scene][data-base]')) done();
