<?php

namespace Database\Seeders;

use App\Support\CmsLayout;
use App\Support\Content;
use App\Support\ProjectPage;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Sunrice\Admin\Actions\Media\UploadMedia;
use Sunrice\Admin\Media\Media;
use Sunrice\Cms\Actions\Entries\SetHomepage;
use Sunrice\Cms\Models\Blueprint;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Structure\StructureImporter;

/** Struktur konten CMS */
class SiteContentSeeder extends Seeder
{
    /** @var list<array{int, string, string, int|float, int|float, int, int, int}> number, label, card image, LT, LB, bedrooms, bathrooms, floors */
    private const TYPES = [
        [1, 'Ruko Hook', 'ruko-front-34.jpg', 120, 180, 2, 2, 2],
        [2, '', 'ruko-34.jpg', 90, 150, 2, 2, 2],
        [3, '', 'ruko-side-2.jpg', 100, 165, 3, 2, 2],
        [4, '', 'ruko-front.jpg', 110, 170, 3, 3, 2],
        [5, '', 'ruko-back-34.jpg', 126, 190, 3, 3, 2],
        [6, '', 'ruko-side.jpg', 140, 240, 4, 3, 3],
    ];

    private const GALLERY = ['ruko-front.jpg', 'ruko-34.jpg', 'ruko-side.jpg', 'ruko-back.jpg', 'ruko-back-34.jpg', 'ruko-side-2.jpg', 'ruko-front-34.jpg'];

    /** Jalankan seeder */
    public function run(StructureImporter $importer): void
    {
        // Rute proyek Types
        $structure = $this->structure();
        $types = collect($structure['collections'])->firstWhere('handle', 'types');
        $tipe = Blueprint::query()->where('handle', 'tipe')->first();
        if (! collect($tipe->fields ?? [])->contains('handle', 'project')) {
            $structure['collections'] = array_map(fn (array $collection): array => $collection['handle'] === 'types' ? [...$collection, 'route' => '/tipe/{slug}'] : $collection, $structure['collections']);
        }
        $importer->import($structure);
        $importer->import(['collections' => [$types]]);
        $importer->import([
            'globals' => $this->globals(),
            'entries' => [...$this->types(), $this->homepage()],
            'settings' => ['site' => [
                'description' => 'Kawasan ruko dan hunian. Jelajahi kawasan, cluster, fasilitas, dan tipe unit dalam 360°.',
            ]],
        ]);

        // Rapikan form CMS
        CmsLayout::apply();

        $home = Collection::query()->where('handle', 'pages')->firstOrFail()
            ->entries()->whereHas('translations', fn ($query) => $query->where('slug', 'home'))->firstOrFail();
        app(SetHomepage::class)->handle($home);

        $this->call(MaintenanceModeSeeder::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function structure(): array
    {
        $text = fn (string $handle, array $extra = []): array => $this->field($handle, 'text', [], $extra);
        $textarea = fn (string $handle, array $extra = []): array => $this->field($handle, 'textarea', [], $extra);
        $image = fn (string $handle, array $extra = []): array => $this->field($handle, 'media', ['types' => ['image']], $extra);
        $number = fn (string $handle, string $label): array => $this->field($handle, 'number', ['min' => 0, 'suffix' => 'm²'], ['label' => $label, 'width' => 25]);

        return [
            'blueprints' => [
                ['handle' => 'page', 'title' => 'Halaman', 'fields' => [$textarea('intro'), $this->field('body', 'rich_text')]],
                ['handle' => 'homepage', 'title' => 'Beranda', 'fields' => [
                    $this->field('hero', 'group', [], ['label' => 'Hero banner', 'fields' => [
                        $text('heading', ['label' => 'Heading', 'required' => true]),
                        $textarea('description', ['label' => 'Deskripsi']),
                        $this->field('video', 'media', ['types' => ['video']], ['label' => 'Video background', 'translatable' => false, 'width' => 50]),
                        $this->field('image', 'media', ['types' => ['image']], ['label' => 'Gambar background', 'translatable' => false, 'width' => 50]),
                        $text('css_id', ['label' => 'CSS ID', 'translatable' => false, 'instructions' => 'Contoh: #beranda']),
                    ]]),
                    $this->field('projects', 'group', [], ['label' => 'Grid proyek', 'fields' => [
                        $text('title', ['label' => 'Judul']),
                        $textarea('description', ['label' => 'Deskripsi']),
                        $text('css_id', ['label' => 'CSS ID', 'translatable' => false, 'instructions' => 'Contoh: #proyek']),
                    ]]),
                ]],
                ['handle' => 'tipe', 'title' => 'Tipe', 'fields' => [
                    $this->field('project', 'entries', ['collections' => ['projects'], 'multiple' => false], [
                        'label' => 'Proyek',
                        'translatable' => false,
                    ]),
                    $text('label'),
                    $text('dimensions', ['translatable' => false, 'instructions' => 'Contoh: 4,5 x 10 m.']),
                    $image('image', ['required' => true, 'instructions' => 'Rasio 6:5.']),
                    $number('lt', 'Luas tanah'),
                    $number('lb', 'Luas bangunan'),
                    $this->field('bedrooms', 'number', ['min' => 0, 'step' => 1], ['width' => 25]),
                    $this->field('bathrooms', 'number', ['min' => 0, 'step' => 1], ['width' => 25]),
                    $this->field('floors', 'number', ['min' => 1, 'step' => 1]),
                    $this->field('summary_extra', 'repeater', [], [
                        'label' => 'Data ringkasan lain',
                        'fields' => [$text('label', ['label' => 'Label singkat', 'required' => true, 'width' => 50]), $text('value', ['label' => 'Nilai', 'required' => true, 'width' => 50])],
                    ]),
                    $this->field('info_rows', 'repeater', [], [
                        'instructions' => 'Info selain luas, lantai, dan kamar.',
                        'fields' => [$text('label', ['required' => true, 'width' => 50]), $text('value', ['required' => true, 'width' => 50])],
                    ]),
                    $text('building_specs_title', ['label' => 'Judul spesifikasi bangunan']),
                    $this->field('building_specs', 'repeater', [], [
                        'label' => 'Spesifikasi bangunan',
                        'fields' => [$text('label', ['label' => 'Bagian', 'required' => true, 'width' => 50]), $text('value', ['label' => 'Material', 'required' => true, 'width' => 50])],
                    ]),
                    $text('building_specs_note', ['label' => 'Catatan spesifikasi']),
                    $this->field('floor_plans', 'repeater', ['max' => 6], [
                        'fields' => [$text('label', ['required' => true, 'width' => 50]), $image('image', ['required' => true, 'width' => 50])],
                    ]),
                    $this->field('gallery', 'media', ['types' => ['image'], 'multiple' => true], ['translatable' => false]),
                    $text('vr_url', ['translatable' => false]),
                    // Seperti 360° proyek
                    $this->field('turntable', 'group', [], ['label' => '360°', 'fields' => [
                        $this->field('tabs', 'repeater', [], ['label' => 'Tab', 'fields' => [
                            $text('name', ['label' => 'Nama', 'required' => true]),
                            $textarea('description', ['label' => 'Deskripsi']),
                            $this->field('images', 'media', ['types' => ['image'], 'multiple' => true], ['label' => 'Gambar', 'translatable' => false]),
                            // Tampil saat diklik
                            $image('zoom_image', ['label' => 'Gambar zoom', 'translatable' => false, 'instructions' => 'Gambar dan deskripsi tab ini tampil saat indikatornya diklik.']),
                            // Ganti ikut tab
                            $image('floor_plan', ['label' => 'Denah', 'translatable' => false, 'instructions' => 'Tampil di kanan saat tab ini aktif. Kosong: denah tipe.']),
                            // Panel bawah tab
                            ...array_map(fn (string $axis): array => $this->field($axis, 'number', ['min' => 0, 'max' => 100], [
                                'label' => 'Posisi '.strtoupper($axis).' (%)', 'translatable' => false, 'width' => 50,
                            ]), ['x', 'y']),
                        ]]),
                    ]]),
                    // Paling akhir
                    $this->orderField(ProjectPage::TYPE_SECTIONS),
                ]],
                ['handle' => 'unit', 'title' => 'Unit', 'fields' => [
                    $this->field('project', 'entries', ['collections' => ['projects'], 'multiple' => false], [
                        'label' => 'Proyek',
                        'required' => true,
                        'translatable' => false,
                        'width' => 50,
                    ]),
                    $this->field('sale_status', 'select', ['options' => [
                        ['value' => 'available', 'label' => 'Tersedia'],
                        ['value' => 'reserved', 'label' => 'Dipesan'],
                        ['value' => 'sold', 'label' => 'Terjual'],
                    ], 'default' => 'available'], ['label' => 'Status', 'required' => true, 'width' => 50]),
                ]],
                ['handle' => 'situs', 'title' => 'Situs', 'fields' => [
                    $image('logo_light', ['label' => 'Logo header terang', 'translatable' => false, 'width' => 50, 'instructions' => 'Di atas foto hero.']),
                    $image('logo_dark', ['label' => 'Logo header gelap', 'translatable' => false, 'width' => 50, 'instructions' => 'Di header berlatar terang.']),
                    $this->field('status_labels', 'group', [], ['fields' => [
                        $text('sold', ['required' => true, 'width' => 33]),
                        $text('reserved', ['required' => true, 'width' => 33]),
                        $text('available', ['required' => true, 'width' => 33]),
                    ]]),
                    $this->field('protect_media', 'toggle', [], ['instructions' => 'Nonaktifkan fitur simpan gambar/video di browser']),
                    // Animasi pembuka
                    $this->field('preload_active', 'toggle', ['default' => true], ['label' => 'Preload aktif', 'translatable' => false, 'width' => 50, 'instructions' => 'Animasi pembuka saat pengunjung pertama masuk.']),
                    $this->field('preload_hours', 'number', ['min' => 1, 'max' => 720], ['label' => 'Tampil lagi setelah (jam)', 'translatable' => false, 'width' => 50, 'instructions' => 'Kosong: 6 jam.']),
                    $this->field('scroll_top_active', 'toggle', ['default' => false], ['label' => 'Tombol ke atas', 'translatable' => false, 'width' => 50, 'instructions' => 'Tombol kembali ke atas di kanan bawah.']),
                    $this->field('card_cursor', 'select', ['options' => Content::CARD_CURSOR_OPTIONS, 'default' => 'zoom'], ['label' => 'Kursor kartu', 'translatable' => false, 'width' => 50, 'instructions' => 'Kursor di atas kartu proyek dan tipe unit.']),
                    $image('card_cursor_icon', ['label' => 'Ikon kursor', 'width' => 50, 'instructions' => 'SVG atau PNG transparan, tampil putih. Diisi: teks diabaikan.', 'condition' => ['field' => 'card_cursor', 'operator' => 'equals', 'value' => 'custom']]),
                    $text('card_cursor_text', ['label' => 'Teks kursor', 'translatable' => false, 'width' => 50, 'instructions' => 'Dipakai bila ikon kosong.', 'condition' => ['field' => 'card_cursor', 'operator' => 'equals', 'value' => 'custom']]),
                ]],
                $this->projectBlueprint(),
                $this->footerBlueprint(),
                $this->notFoundBlueprint(),
            ],
            'collections' => [
                ['handle' => 'pages', 'title' => 'Pages', 'blueprint' => 'page', 'blueprints' => ['homepage'], 'hierarchical' => true, 'ordered' => true, 'route' => '/{slug}'],
                ['handle' => 'types', 'title' => 'Types', 'blueprint' => 'tipe', 'ordered' => true, 'route' => '/{project}/tipe/{slug}'],
                ['handle' => 'units', 'title' => 'Units', 'blueprint' => 'unit'],
                ['handle' => 'projects', 'title' => 'Projects', 'blueprint' => 'project', 'ordered' => true, 'route' => '/projects/{slug}'],
            ],
            // Kategori di beranda
            'taxonomies' => [[
                'handle' => Content::PROJECT_CATEGORIES,
                'title' => 'Kategori Proyek',
                'collections' => ['projects'],
                'collection_pages' => ['projects' => ['single' => false, 'pages' => false, 'index' => false]],
            ]],
            'terms' => [
                ['taxonomy' => Content::PROJECT_CATEGORIES, 'slug' => 'commercial', 'translations' => ['id' => ['title' => 'Commercial', 'slug' => 'commercial']]],
            ],
        ];
    }

    /**
     * Definisi satu blueprint
     *
     * @return array<string, mixed>
     */
    public function blueprint(string $handle): array
    {
        return collect($this->structure()['blueprints'])->firstOrFail(fn (array $blueprint): bool => $blueprint['handle'] === $handle);
    }

    /**
     * Blueprint proyek
     *
     * @return array<string, mixed>
     */
    private function projectBlueprint(): array
    {
        $whenActive = ['condition' => ['field' => 'active', 'operator' => 'equals', 'value' => true]];
        $hex = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'text', ['placeholder' => '#000000'], [
            'label' => $label,
            'translatable' => false,
            'validation' => ['regex:/^#[0-9A-Fa-f]{6}$/'],
            ...$extra,
        ]);
        $font = fn (string $handle, string $label): array => $this->field($handle, 'media', [], ['label' => $label, 'translatable' => false, 'width' => 33]);
        $image = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'media', ['types' => ['image']], [
            'label' => $label, 'translatable' => false, ...$extra,
        ]);
        $text = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'text', [], ['label' => $label, ...$extra]);

        $globalStyle = $this->field('global_style', 'group', [], ['label' => 'Global Style', 'fields' => [
            $this->field('active', 'toggle', ['default' => false], ['label' => 'Aktif', 'translatable' => false, 'instructions' => 'Tampilan project mengikuti global style.']),
            $image('logo', 'Logo', ['width' => 25, ...$whenActive]),
            $this->field('palette', 'group', [], [
                'label' => 'Warna',
                'width' => 75,
                ...$whenActive,
                // Token warna situs
                'fields' => collect([
                    1 => 'Warna utama',
                    2 => 'Warna utama gelap',
                    3 => 'Warna utama terang',
                    4 => 'Latar halaman',
                    5 => 'Latar sekunder',
                    6 => 'Teks',
                    7 => 'Latar gelap',
                    8 => 'Teks di latar gelap',
                ])->map(fn (string $label, int $number): array => $hex("color_{$number}", $label, ['width' => 25]))->values()->all(),
            ]),
            $this->field('fonts', 'group', [], [
                'label' => 'Font',
                ...$whenActive,
                'fields' => [
                    $font('heading', 'Heading'), $font('description', 'Deskripsi'), $font('button', 'Tombol'),
                    // Google Font prioritas
                    ...collect(['heading' => 'Heading', 'description' => 'Deskripsi', 'button' => 'Tombol'])->map(fn (string $label, string $handle): array => $this->field("{$handle}_embed", 'textarea', [], [
                        'label' => "Google Font {$label}", 'translatable' => false, 'width' => 33,
                        'instructions' => 'Tempel kode @import Google Font. Font pertama di kode yang dipakai.',
                    ]))->values()->all(),
                ],
            ]),
            // Bentuk atau gambar
            $this->field('marker', 'group', [], [
                'label' => 'Penanda',
                ...$whenActive,
                'fields' => [
                    $this->field('type', 'select', ['options' => [
                        ['value' => 'shape', 'label' => 'Warna & bentuk'],
                        ['value' => 'image', 'label' => 'Gambar / SVG'],
                    ], 'default' => 'shape'], ['label' => 'Jenis', 'required' => true, 'translatable' => false, 'width' => 33]),
                    $this->field('shape', 'select', ['options' => [
                        ['value' => 'circle', 'label' => 'Lingkaran'],
                        ['value' => 'square', 'label' => 'Kotak'],
                        ['value' => 'diamond', 'label' => 'Belah ketupat'],
                        ['value' => 'pin', 'label' => 'Pin'],
                    ], 'default' => 'circle'], ['label' => 'Bentuk', 'required' => true, 'translatable' => false, 'width' => 33, 'condition' => ['field' => 'type', 'operator' => 'not_equals', 'value' => 'image']]),
                    $image('image', 'Gambar / SVG', ['width' => 33, 'condition' => ['field' => 'type', 'operator' => 'equals', 'value' => 'image']]),
                ],
            ]),
            $this->field('corner', 'group', [], [
                'label' => 'Sudut',
                ...$whenActive,
                'fields' => [
                    $this->field('style', 'select', ['options' => [
                        ['value' => 'rounded', 'label' => 'Membulat'],
                        ['value' => 'chamfer', 'label' => 'Chamfer'],
                    ], 'default' => 'rounded'], ['label' => 'Bentuk', 'translatable' => false, 'width' => 50]),
                    $this->field('size', 'number', ['min' => 0, 'step' => 1, 'suffix' => 'px'], ['label' => 'Ukuran', 'translatable' => false]),
                ],
            ]),
        ]]);

        // Kartu bawah Hero
        $sections = $this->projectSections();

        return ['handle' => 'project', 'title' => 'Project', 'fields' => [
            $sections[0],
            $this->field('card', 'group', [], ['label' => 'Kartu Proyek', 'fields' => [
                $image('image', 'Thumbnail', ['width' => 50]),
                $this->field('description', 'textarea', [], ['label' => 'Short description', 'width' => 50]),
            ]]),
            ...array_slice($sections, 1),
            $this->field('whatsapp', 'group', [], ['label' => 'WhatsApp Floating', 'fields' => [
                $text('label', 'Label', ['width' => 50]),
                $text('heading', 'Heading', ['width' => 50]),
                $this->field('description', 'textarea', [], ['label' => 'Deskripsi singkat']),
                $this->field('show_button', 'toggle', [], ['label' => 'Tampilkan tombol', 'translatable' => false]),
                $this->field('contacts', 'repeater', [], ['label' => 'Kontak WhatsApp', 'fields' => [
                    $image('avatar', 'Avatar', ['width' => 33]),
                    $text('title', 'Judul', ['width' => 33]),
                    $text('number', 'Nomor WhatsApp', [
                        'required' => true,
                        'translatable' => false,
                        'validation' => ['regex:/^[0-9]{8,15}$/'],
                        'instructions' => 'Contoh: 6281234567890',
                        'width' => 33,
                    ]),
                    $this->field('message', 'textarea', [], ['label' => 'Pesan']),
                ]]),
            ]]),
            // Cadangan Footer global
            $this->field('footer', 'group', [], ['label' => 'Footer', 'instructions' => 'Kosong: mengikuti Globals → Footer.', 'fields' => [
                $this->field('description', 'textarea', [], ['label' => 'Deskripsi singkat']),
                $this->field('address', 'textarea', [], ['label' => 'Alamat', 'width' => 50]),
                $this->field('hours', 'textarea', [], ['label' => 'Jam operasional', 'width' => 50]),
                $text('phone', 'Telepon', ['translatable' => false, 'width' => 50]),
                $text('email', 'Email', ['translatable' => false, 'width' => 50, 'validation' => ['email']]),
            ]]),
            $globalStyle,
            // Paling akhir
            $this->orderField(array_map(fn (array $section): string => $section['label'], ProjectPage::SECTIONS)),
        ]];
    }

    /**
     * Section halaman proyek
     *
     * @return list<array<string, mixed>>
     */
    private function projectSections(): array
    {
        $text = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'text', [], ['label' => $label, ...$extra]);
        $textarea = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'textarea', [], ['label' => $label, ...$extra]);
        $image = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'media', ['types' => ['image']], [
            'label' => $label, 'translatable' => false, ...$extra,
        ]);
        $gallery = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'media', ['types' => ['image'], 'multiple' => true], [
            'label' => $label, 'translatable' => false, ...$extra,
        ]);
        $section = fn (string $handle, string $label, array $fields, bool $description = true): array => $this->field($handle, 'group', [], ['label' => $label, 'fields' => [
            $text('title', 'Judul'),
            ...($description ? [$textarea('description', 'Deskripsi')] : []),
            ...$fields,
        ]]);
        $letters = array_map(fn (string $letter): array => ['value' => $letter, 'label' => $letter], ['A', 'B', 'C']);
        // Panel bawah gambar
        $percent = fn (string $handle, string $label): array => $this->field($handle, 'number', ['min' => 0, 'max' => 100], [
            'label' => $label, 'translatable' => false, 'width' => 50,
        ]);
        // Gambar atau ZIP
        $scene = fn (): array => $this->field('image', 'media', ['types' => ['image', 'document']], [
            'label' => 'Gambar atau ZIP 360°',
            'translatable' => false,
            'instructions' => 'Gambar diam, atau ZIP frame 360° (urut nama file).',
        ]);
        // Latar saat zoom
        $zoom = fn (): array => $this->field('zoom_image', 'media', ['types' => ['image']], [
            'label' => 'Gambar zoom',
            'translatable' => false,
            'width' => 33,
            'instructions' => 'Latar resolusi tinggi saat titik ini di-zoom.',
        ]);
        $points = fn (string $label, array $fields): array => $this->field('points', 'repeater', [], ['label' => $label, 'fields' => $fields]);

        return [
            $this->field('hero', 'group', [], ['label' => 'Hero', 'fields' => [
                $text('heading', 'Heading', ['width' => 50]),
                // Letak teks
                $this->field('align', 'select', ['options' => collect(ProjectPage::HERO_ALIGN)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(), 'default' => 'split'], [
                    'label' => 'Posisi konten', 'translatable' => false, 'width' => 50,
                ]),
                $this->field('media', 'media', ['types' => ['image', 'video'], 'multiple' => true, 'max' => 6], [
                    'label' => 'Media',
                    'translatable' => false,
                    'width' => 33,
                    'instructions' => 'Gambar/video 1920×1080.',
                ]),
                // Tombol putar video
                $this->field('video_file', 'media', ['types' => ['video']], ['label' => 'Video popup (upload)', 'translatable' => false, 'width' => 33]),
                $text('video_url', 'Link YouTube', ['translatable' => false, 'width' => 33, 'instructions' => 'Dipakai bila video upload kosong.']),
            ]]),
            $section('masterplan', 'Masterplan', [
                $scene(),
                $this->field('collage', 'repeater', ['max' => 4], ['label' => 'Gambar pembuka', 'instructions' => 'Maks 4 gambar, tampil sebagai kolase sebelum masterplan.', 'fields' => [
                    $image('image', 'Gambar', ['required' => true, 'width' => 50]),
                    $text('label', 'Label', ['width' => 50]),
                ]]),
                $points('Titik kawasan', [
                    $text('name', 'Nama', ['required' => true, 'width' => 33]),
                    $image('image', 'Gambar', ['width' => 33]),
                    $zoom(),
                    $percent('x', 'Posisi X (%)'),
                    $percent('y', 'Posisi Y (%)'),
                ]),
            ]),
            $section('location', 'Lokasi', [
                $gallery('maps', 'Peta'),
                ProjectPage::backgroundField(),
            ]),
            $section('cluster', 'Cluster', [
                $scene(),
                $points('Titik cluster', [
                    $text('name', 'Nama', ['required' => true, 'width' => 33]),
                    $image('image', 'Gambar', ['width' => 33]),
                    $zoom(),
                    $textarea('description', 'Deskripsi'),
                    $percent('x', 'Posisi X (%)'),
                    $percent('y', 'Posisi Y (%)'),
                ]),
            ], description: false),
            $section('facilities', 'Fasilitas', [
                // Label baris tunggal
                $this->field('items', 'repeater', [], ['label' => 'Fasilitas proyek', 'fields' => [
                    $image('image', 'Gambar', ['required' => true, 'width' => 50]),
                    $text('name', 'Nama', ['required' => true, 'width' => 50]),
                ]]),
                ProjectPage::backgroundField(),
            ], description: false),
            $section('turntable', '360°', [
                $this->field('tabs', 'repeater', [], ['label' => 'Tab', 'fields' => [
                    $text('name', 'Nama', ['required' => true]),
                    $textarea('description', 'Deskripsi'),
                    $gallery('images', 'Gambar'),
                ]]),
                $this->field('moves', 'repeater', ['max' => 3], ['label' => 'Transisi antar tab', 'translatable' => false, 'instructions' => 'Tab berurutan: A, B, C. Arah balik otomatis', 'fields' => [
                    $this->field('from', 'select', ['options' => $letters], ['label' => 'Dari tab', 'translatable' => false, 'width' => 50]),
                    $this->field('to', 'select', ['options' => $letters], ['label' => 'Ke tab', 'translatable' => false, 'width' => 50]),
                    $gallery('images', 'Gambar transisi', ['instructions' => 'Urut nama file']),
                ]]),
            ], description: false),
            $section('types', 'Tipe', [
                $image('hero_image', 'Gambar potongan'),
                $this->field('units', 'entries', ['collections' => ['types'], 'multiple' => true], ['label' => 'Tipe unit', 'translatable' => false]),
                $text('others_title', 'Judul tipe lain di halaman unit'),
                ProjectPage::backgroundField(),
            ], description: false),
            $section('availability', 'Ketersediaan unit', [
                $image('siteplan', 'Siteplan'),
                ProjectPage::backgroundField(),
            ]),
        ];
    }

    /**
     * Footer semua halaman
     *
     * @return array<string, mixed>
     */
    private function footerBlueprint(): array
    {
        $text = fn (string $handle, string $label, array $extra = []): array => $this->field($handle, 'text', [], ['label' => $label, ...$extra]);

        return ['handle' => 'footer', 'title' => 'Footer', 'fields' => [
            $this->field('logo', 'media', ['types' => ['image']], ['label' => 'Logo', 'translatable' => false, 'width' => 33]),
            $this->field('description', 'textarea', [], ['label' => 'Deskripsi singkat', 'width' => 66]),
            $text('contact_title', 'Judul kontak', ['width' => 50]),
            $text('hours_title', 'Judul jam operasional', ['width' => 50]),
            $this->field('address', 'textarea', [], ['label' => 'Alamat']),
            $this->field('hours', 'textarea', [], ['label' => 'Jam operasional']),
            $text('phone', 'Telepon', ['translatable' => false, 'width' => 50]),
            $text('email', 'Email', ['translatable' => false, 'width' => 50, 'validation' => ['email']]),
        ]];
    }

    /**
     * Halaman 404
     *
     * @return array<string, mixed>
     */
    private function notFoundBlueprint(): array
    {
        return ['handle' => 'not_found', 'title' => '404', 'fields' => [
            $this->field('heading', 'text', [], ['label' => 'Judul']),
            $this->field('description', 'textarea', [], ['label' => 'Deskripsi']),
            $this->field('link', 'link', [], ['label' => 'Link', 'instructions' => 'Teks tombol dan halaman tujuannya.']),
        ]];
    }

    /**
     * Menu footer (Menus)
     *
     * @return array<string, mixed>
     */
    public function footerMenu(): array
    {
        return ['handle' => 'footer_menu', 'title' => 'Footer Menu', 'items' => [
            ['entry' => 'pages/home', 'labels' => ['id' => 'Home'], 'new_tab' => false, 'children' => []],
            ['entry' => 'pages/projects', 'labels' => [], 'new_tab' => false, 'children' => []],
            ['entry' => 'pages/unit', 'labels' => [], 'new_tab' => false, 'children' => []],
        ]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function globals(): array
    {
        return [
            ['handle' => 'situs', 'title' => 'Situs', 'blueprint' => 'situs', 'values' => ['id' => [
                'status_labels' => ['sold' => 'Terjual', 'reserved' => 'Dipesan', 'available' => 'Tersedia'],
                'protect_media' => false,
            ]]],
            // Diisi di CMS
            ['handle' => 'footer', 'title' => 'Footer', 'blueprint' => 'footer', 'values' => ['id' => [
                'logo' => $this->media('images/masterpiece-logo.png', 'Logo'),
            ]]],
            ['handle' => 'not_found', 'title' => '404', 'blueprint' => 'not_found', 'values' => ['id' => [
                'heading' => 'Halaman tidak ditemukan',
                'description' => 'Sepertinya halaman yang Anda cari sudah berpindah atau mungkin tidak pernah ada.',
                'link' => ['type' => 'url', 'url' => '/', 'label' => 'Kembali ke beranda', 'new_tab' => false],
            ]]],
        ];
    }

    /**
     * Halaman beranda
     *
     * @return array<string, mixed>
     */
    private function homepage(): array
    {
        return $this->entry('pages', 'home', 'Beranda', [
            'hero' => [
                'heading' => 'Hidup Tenang, Dekat ke Mana Saja.',
                'description' => "Kawasan hunian di Jakarta,\ndirancang untuk keluarga yang terus bertumbuh.",
                'image' => $this->media('media/stills/ruko-front-34.jpg', ''),
            ],
            'projects' => ['title' => 'Proyek', 'description' => 'Pilih proyek untuk melihat kawasan, tipe unit, dan ketersediaannya.'],
        ], blueprint: 'homepage');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function types(): array
    {
        $floorPlans = collect(['Lantai 1' => 'denah-lt1.svg', 'Lantai 2' => 'denah-lt2.svg', 'Atap' => 'denah-atap.svg'])
            ->map(fn (string $file, string $label): array => ['label' => $label, 'image' => $this->media("media/placeholder/{$file}", "Denah {$label}")])
            ->values()
            ->all();
        $gallery = collect(self::GALLERY)->map(fn (string $file): int => $this->media("media/stills/{$file}", ''))->all();

        return collect(self::TYPES)
            ->map(fn (array $type): array => $this->entry('types', "tipe-{$type[0]}", "Tipe {$type[0]}", [
                'label' => $type[1],
                'image' => $this->media("media/stills/{$type[2]}", ''),
                'lt' => $type[3],
                'lb' => $type[4],
                'bedrooms' => $type[5],
                'bathrooms' => $type[6],
                'floors' => $type[7],
                'floor_plans' => $floorPlans,
                'gallery' => $gallery,
                'vr_url' => '/vr/placeholder/index.html',
            ]))
            ->all();
    }

    /**
     * Entri terbit
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entry(string $collection, string $slug, string $title, array $data, ?string $blueprint = null): array
    {
        return array_filter([
            'collection' => $collection,
            'slug' => $slug,
            'blueprint' => $blueprint,
            'translations' => ['id' => ['title' => $title, 'slug' => $slug, 'published' => true, 'data' => $data]],
        ], fn (mixed $value): bool => $value !== null);
    }

    /** ID media file */
    private function media(string $path, string $alt): int
    {
        $source = public_path($path);
        $existing = Media::query()->where('filename', basename($source))->where('size', filesize($source))->first();

        return ($existing ?? app(UploadMedia::class)->handle(
            new UploadedFile($source, basename($source), null, null, true),
            ['alt' => $alt !== '' ? $alt : null],
        ))->id;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    /**
     * Urutan section, digeser
     *
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private function orderField(array $labels): array
    {
        $options = collect($labels)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all();

        return $this->field('section_order', 'repeater', [], ['label' => 'Urutan section', 'translatable' => false, 'instructions' => 'Geser baris untuk mengubah urutan. Section yang tidak ada di daftar tampil di akhir.', 'fields' => [
            $this->field('section', 'select', ['options' => $options], ['label' => 'Section', 'required' => true, 'translatable' => false]),
        ]]);
    }

    private function field(string $handle, string $type, array $config = [], array $extra = []): array
    {
        return ['handle' => $handle, 'type' => $type, 'config' => $config, ...$extra];
    }
}
