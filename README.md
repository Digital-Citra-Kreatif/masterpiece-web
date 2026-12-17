# Masterpiece Web

Situs pemasaran properti: satu beranda berisi daftar proyek, lalu halaman untuk tiap proyek dan tiap tipe unit, termasuk tampilan 360° dan status unit di siteplan.

Dibangun dengan Laravel 13, Blade, dan Vite. Konten dikelola lewat CMS **sunrice/admin** + **sunrice/cms**.

## Halaman

| Halaman | Alamat | Isi |
|---|---|---|
| Beranda | `/` | Hero dan kartu proyek per kategori |
| Proyek | `/projects/{slug}` | Hero, Masterplan, Lokasi, Cluster, Fasilitas, 360°, Tipe, Ketersediaan unit, WhatsApp |
| Tipe unit | `/{project}/types/{slug}` | 360°, denah, spesifikasi, galeri, VR, tipe lain |

## Konten

| Konten | Letak di CMS |
|---|---|
| Beranda | Pages → Beranda |
| Proyek, termasuk warna, font, dan logo proyek | Projects |
| Tipe unit | Types |
| Status unit di siteplan | Units, titiknya diatur di form proyek |
| Logo, label status, preload, kursor, proteksi media | Globals → Situs |
| Footer, halaman 404, maintenance | Globals |

Data CMS diolah untuk view di `app/Support/Content.php` (beranda dan tipe) dan `app/Support/ProjectPage.php` (proyek). Isi cadangan saat CMS masih kosong ada di `resources/data/`.

Perubahan struktur CMS dibuat lewat migration. Struktur awal untuk pemasangan baru ada di `database/seeders/SiteContentSeeder.php`.

## Struktur folder

```
app/Support/                   konten CMS → data untuk view, pengolah ZIP 360°, pelacak titik
resources/views/pages/         halaman beranda, proyek, dan tipe
resources/views/components/    hero, scroll scene, fasilitas, kartu tipe, status unit, dll.
resources/views/cms/           template yang dipilih CMS per koleksi
resources/css/components/      CSS per komponen
resources/js/                  hero, scroll scene, 360°, carousel, parallax, dll.
resources/data/                isi cadangan dan scene contoh
public/media/                  media contoh untuk isi cadangan
scripts/track-points.mjs       pelacak titik, dijalankan otomatis saat proyek disimpan
```

## Menjalankan secara lokal

Situs dilayani Laravel Herd di `http://masterpiece-web.test`.

```bash
composer setup                                         # install, .env, key, migrate, build aset
php artisan db:seed --class=SiteContentSeeder          # struktur CMS + konten awal
php artisan sunrice:make-admin                         # akun admin CMS
npm run dev                                            # Vite saat mengembangkan
php artisan queue:work                                 # ukuran gambar dan ZIP 360°
```

Admin CMS ada di `/admin`.

Video hero berukuran lebih dari 2 MB. Kalau seeder gagal mengunggahnya, naikkan `upload_max_filesize` dan `post_max_size` di php.ini.

## Test

```bash
php artisan test --compact
vendor/bin/pint --dirty --format agent    # format kode PHP
```
