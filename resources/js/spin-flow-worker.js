// Hitung gerak di belakang
import { flowBetween } from './spin-flow.js';

self.onmessage = ({ data: { key, a, b } }) => {
  const flow = flowBetween(a, b);
  self.postMessage({ key, flow }, { transfer: [flow.buffer] });
};
