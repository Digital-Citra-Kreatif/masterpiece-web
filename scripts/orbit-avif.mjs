// AVIF frame orbit
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import sharp from 'sharp';

const dir = process.argv[2];
// Mutu setara WebP
const QUALITY = { lg: 50, xl: 60, hd: 60 };
const file = path.join(dir, 'manifest.json');
const manifest = JSON.parse(fs.readFileSync(file, 'utf8'));
const ext = path.extname(manifest.pattern);
const sizes = Object.keys(QUALITY).filter((size) => manifest.sizes?.[size] && fs.existsSync(path.join(dir, size)));
// Sumber terbesar
const top = ['hd', 'xl', 'lg'].find((size) => sizes.includes(size));
const name = (i) => `f_${String(i).padStart(3, '0')}`;

const jobs = [];
for (let i = 0; i < manifest.count; i++) for (const size of sizes) jobs.push([i, size]);

async function convert([i, size]) {
  const out = path.join(dir, size, `${name(i)}.avif`);
  if (fs.existsSync(out) && fs.statSync(out).size > 0) return;
  const { width, height } = await sharp(path.join(dir, size, name(i) + ext)).metadata();
  let image = sharp(path.join(dir, top, name(i) + ext));
  if (size !== top) image = image.resize(width, height);
  // Tulis lalu ganti nama
  const tmp = `${out}.tmp`;
  await image.avif({ quality: QUALITY[size], effort: 4, chromaSubsampling: '4:2:0' }).toFile(tmp);
  fs.renameSync(tmp, out);
}

const lanes = Math.max(1, Math.min(4, os.availableParallelism() - 1));
await Promise.all(Array.from({ length: lanes }, async () => {
  for (let job = jobs.shift(); job; job = jobs.shift()) await convert(job);
}));

// Aktif setelah lengkap
manifest.avif = sizes;
fs.writeFileSync(file, JSON.stringify(manifest));
console.log(JSON.stringify({ count: manifest.count, sizes }));
