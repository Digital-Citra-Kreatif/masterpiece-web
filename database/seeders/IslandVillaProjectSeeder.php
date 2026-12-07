<?php

namespace Database\Seeders;

use App\Jobs\ProcessOrbitFrames;
use App\Support\OrbitFrames;
use App\Support\ProjectTracks;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Sunrice\Admin\Actions\Media\SaveMediaFolder;
use Sunrice\Admin\Actions\Media\UploadMedia;
use Sunrice\Admin\Media\Media;
use Sunrice\Admin\Media\MediaFolder;
use Sunrice\Cms\Actions\Entries\PublishEntry;
use Sunrice\Cms\Actions\Entries\SaveDraft;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Structure\StructureImporter;

/** Proyek Island Villa */
class IslandVillaProjectSeeder extends Seeder
{
    private const SLUG = 'island-villa';

    private const TITLE = 'Island Villa';

    private const SOURCE = 'project-two/Kws ISLAND VILLA';

    /** ZIP 360° kawasan */
    private const ORBIT_ZIP = 'BEV Kawasan 3Dec 2K Q7.zip';

    /** @var array<string, int> file content hash => media id */
    private array $uploaded = [];

    private ?MediaFolder $folder = null;

    /** Jalankan seeder */
    public function run(StructureImporter $importer, SaveDraft $saveDraft, PublishEntry $publish): void
    {
        $importer->import(['entries' => [self::entry('projects', self::SLUG, self::TITLE, [])]]);
        $project = self::translation('projects', self::SLUG);

        $typeIds = [];
        foreach ($this->typeEntries($project->entry_id) as $type) {
            $importer->import(['entries' => [$type]]);
            $translation = self::translation('types', $type['slug']);
            $this->fillBlank($translation, $type['translations']['id']['data'], $saveDraft, $publish);
            $typeIds[] = $translation->entry_id;
        }

        $sections = collect($this->sections())->map(fn (callable $section): array => $section())->all();
        $sections['types']['units'] = $typeIds;
        $this->fillBlank($project->refresh(), $sections, $saveDraft, $publish);
        $this->queueOrbit($project->entry_id);
    }

    /** Antrekan ZIP 360° */
    private function queueOrbit(int $projectId): void
    {
        $zip = base_path(self::SOURCE.'/'.self::ORBIT_ZIP);
        foreach (array_keys(ProjectTracks::sections()) as $section) {
            if (OrbitFrames::base($projectId, $section) !== null || OrbitFrames::status($projectId, $section)['state'] === 'queued') {
                continue;
            }

            // Jalur unggah bertahap
            $target = OrbitFrames::upload($projectId, $section).'.zip';
            Storage::disk('local')->makeDirectory(dirname($target));
            copy($zip, Storage::disk('local')->path($target));
            OrbitFrames::setSource($projectId, $section, null);
            OrbitFrames::setStatus($projectId, $section, 'queued');
            ProcessOrbitFrames::dispatch($projectId, $section);
        }
    }

    /**
     * Isi tiap section
     *
     * @return array<string, callable(): array<string, mixed>>
     */
    private function sections(): array
    {
        return [
            'hero' => fn (): array => [
                'heading' => 'The Best for The Last',
                'align' => 'split',
                'media' => [
                    $this->image('_web/CL Island Villa 01 IM EXT D BEV- Aerial View 1 Final.jpg'),
                    $this->image('_web/CL Island Villa 02 IM EXT D BEV- Aerial View 2 Final.jpg'),
                ],
            ],
            'card' => fn (): array => [
                'image' => $this->image('_web/CL Island Villa 02 IM EXT D BEV- Aerial View 2 Final.jpg'),
                'description' => 'Villa privat di NavaPark BSD City, dikelilingi Botanic Park dan aliran sungai.',
            ],
            'masterplan' => fn (): array => [
                'title' => 'Masterplan',
                'description' => 'Island Villa berdiri sedikit terpisah dari sekitarnya: sebuah pulau yang dibentuk bukan oleh air, melainkan oleh desain, dengan batas kawasan yang tertata dan letak yang istimewa di NavaPark.',
                'collage' => $this->rows([
                    ['Gallery Lain-Lain/CL Island Villa 45 IM EXT E MEV - Balcony to Lake Final.jpg', 'Balcony to Lake'],
                    ['Gallery Lain-Lain/CL Island Villa 47 IM EXT D MEV - Balcony to River 1 Final.jpg', 'Balcony to River'],
                    ['Gallery Lain-Lain/CL Island Villa 66 IM EXT D MEV – Jogging Track Viewing deck Final.jpg', 'Viewing Deck'],
                    ['Gallery Lain-Lain/CL Island Villa 71 IM EXT D TOP View – Blockplan Final.jpg', 'Blockplan'],
                ], fn (array $item): array => ['image' => $this->image($item[0]), 'label' => $item[1]]),
                'points' => $this->rows([
                    ['Island Villa', '_web/CL Island Villa 01 IM EXT D BEV- Aerial View 1 Final.jpg'],
                    ['Botanic Park', '03 Data Cluster (Gallery)/Central Botanic Park/BEV - Green Central to Island Villa EV.jpg'],
                    ['NavaPark Country Club', null],
                    ['The Breeze', '01 Data Masterplan/The Breeze.jpg'],
                ], fn (array $point): array => ['name' => $point[0], 'image' => $this->image($point[1])]),
            ],
            'location' => fn (): array => [
                'title' => 'Lokasi',
                'description' => 'Berada di NavaPark, BSD City, dekat BSD Grand Boulevard, dengan akses ke Tol Serpong–Balaraja dan Tol Kunciran–BSD–Bandara.',
                'maps' => [$this->image('02 Data Location/Location.png')],
                'background' => ['type' => 'default'],
            ],
            'cluster' => fn (): array => [
                'title' => 'Cluster',
                'points' => $this->rows([
                    ['Main Gate', 'Gerbang utama dengan sistem double gate yang menjaga kawasan tetap tenang dan aman, siang maupun malam.', 'Main Gate/Menuju gate Final.jpg'],
                    ['Island Park', 'Taman tengah kawasan dengan gazebo, welcoming garden, dan area bermain anak, dikelilingi hamparan bunga dan kolam air mancur.', 'Island Park (Taman Tengah)/Central Garden Final.jpg'],
                    ['Central Botanic Park', 'Bagian tengah Botanic Park: Green Central, dog park, outdoor gym, melody garden, rabbit garden, mini golf, dan Chanson Bridge.', 'Central Botanic Park/BEV - Botanic CPG to Island Villa.jpg'],
                    ['Meandering', 'Jalur hijau berkelok dengan open-air shelter, bird sanctuary, dan viewing deck.', 'Meandering - Botanic Park/Semi BEV - Viewing Deck to Island Villa EV.jpg'],
                    ['Serenity', 'Area tepi danau dengan Serenity Plaza, Serenity Pavilion, dan Serenity Bridge.', 'Serenity - Botanic Park/Jogging Track Lake Final.jpg'],
                    ['Jogging Track Tepi Sungai', 'Jalur privat menyusuri sisi rumah, tersambung dengan jalur kedua yang melintasi kawasan, untuk lari pagi dan jalan santai sore hari.', 'Jogging track river/Jogging Track River Final REV.jpg'],
                    ['Island Villa Tipe Premium', 'Villa tiga lantai di kavling 20 x 50 m.', 'Island Villa Type Premium/Fasad Premium Frontal.jpg'],
                    ['Island Villa Tipe Signature', 'Villa tiga lantai di kavling 30 x 50 m, dengan fasad yang lebih lebar dan megah.', 'Island Villa Type Signature/Fasad Signature Cam 1.jpg'],
                ], fn (array $point): array => ['name' => $point[0], 'description' => $point[1], 'image' => $this->image('03 Data Cluster (Gallery)/'.$point[2])]),
            ],
            'facilities' => fn (): array => [
                'title' => 'Fasilitas',
                'description' => 'Botanic Park menjadi fitur utama: taman hidup dengan udara segar dan lanskap yang menenangkan. Dilengkapi NavaPark Country Club seluas 2,5 hektare dengan kolam renang, gym, lapangan olahraga, dan May Star Restaurant.',
                'items' => $this->rows([
                    ['Indulgence That Lingers In Every Sense', '04 Data Facility/Indulgence That Lingers In Every Sense.jpg'],
                    ['Effortless Connection To Nature', '04 Data Facility/Effortless Connection To Nature.jpg'],
                    ['Bringing You Fortune That Never Ends', '04 Data Facility/Bringing You Fortune That Never Ends.jpg'],
                    ['Serenity Never Felt This Real', '04 Data Facility/Serenity Never Felt This Real.jpg'],
                    ['Life Gently Flows With Nature', '04 Data Facility/Life Gently Flows With Nature.jpg'],
                ], fn (array $item): array => ['name' => $item[0], 'image' => $this->image($item[1])]),
                'background' => ['type' => 'default'],
            ],
            'types' => fn (): array => [
                'title' => 'Tipe Unit',
                'hero_image' => $this->image('05 Data Type Unit/Hero Image.jpg'),
                'background' => ['type' => 'default'],
            ],
            'availability' => fn (): array => [
                'title' => 'Ketersediaan Unit',
                'description' => 'Siteplan Island Villa lengkap dengan status unit: tersedia, dipesan, dan terjual.',
                'siteplan' => $this->image('06 Data Unit/Siteplan.jpg'),
                'background' => ['type' => 'default'],
            ],
            'whatsapp' => fn (): array => [
                'label' => 'Chat dengan Marketing',
                'heading' => 'Tanya langsung ke tim kami',
                'description' => 'Hubungi NavaPark Marketing Gallery untuk info harga, ketersediaan unit, dan jadwal kunjungan.',
                'show_button' => false,
                'contacts' => [[
                    'avatar' => null,
                    'title' => 'NavaPark Marketing Gallery',
                    'number' => '628817787877',
                    'message' => 'Halo, saya ingin info Island Villa at NavaPark.',
                ]],
            ],
            'footer' => fn (): array => [
                'description' => 'Island Villa at NavaPark, dikembangkan oleh Hongkong Land dan Sinar Mas Land.',
                'address' => "NavaPark Marketing Gallery\nJl. Grand Boulevard BSD City\nTangerang Selatan, Indonesia",
                'phone' => '021-2958 0282',
            ],
            'global_style' => fn (): array => [
                'logo' => $this->image('Island Villa_Logo.png'),
            ],
        ];
    }

    /**
     * Tipe unit proyek
     *
     * @return list<array<string, mixed>>
     */
    private function typeEntries(int $projectId): array
    {
        // Brosur hal. 13 & 22
        $types = [
            'Premium' => ['20 x 50 m', 1000, 931, '1.000 – 1.788 m²', 30, 'Gallery - Type Premium 20x50m', 'Fasad Premium Frontal.jpg'],
            'Signature' => ['30 x 50 m', 1500, 1329, '1.500 – 2.214 m²', 5, 'Gallery - Type Signature 30x50m', 'Fasad Signature Cam 1.jpg'],
        ];

        return collect($types)->map(fn (array $type, string $name): array => self::entry(
            'types',
            str("Tipe {$name}")->slug()->toString(),
            "Tipe {$name}",
            [
                'project' => $projectId,
                'label' => 'Villa',
                'dimensions' => $type[0],
                'image' => $this->image("05 Data Type Unit/{$type[5]}/{$type[6]}"),
                'lt' => $type[1],
                'lb' => $type[2],
                'bedrooms' => 5,
                'floors' => 3,
                'summary_extra' => [
                    ['label' => 'Luas tanah', 'value' => $type[3]],
                    ['label' => 'Jumlah unit', 'value' => "{$type[4]} unit"],
                ],
                'info_rows' => self::rooms(),
                'building_specs_title' => 'Spesifikasi Bangunan',
                'building_specs' => self::buildingSpecs($name),
                'building_specs_note' => '*Spesifikasi dan material dapat berubah sewaktu-waktu tanpa pemberitahuan.',
                'floor_plans' => [['label' => 'GF, 1F & 2F', 'image' => $this->image("05 Data Type Unit/Floor plan - Island Villa {$name}.jpg")]],
                'gallery' => $this->folderImages("05 Data Type Unit/{$type[5]}"),
            ],
        ))->values()->all();
    }

    /**
     * Ruang per tipe
     *
     * @return list<array{label: string, value: string}>
     */
    private static function rooms(): array
    {
        return collect([
            'Car porch' => '3 mobil',
            'Garasi' => '3 mobil',
            'Arrival pavilion' => '1',
            'Inner courtyard' => '1',
            'Living & dining area' => '1',
            'Junior suite' => '1',
            'Family lounge' => '1',
            'Grand suite master bedroom' => '1',
            'Kamar anak' => '3',
            'Ruang serbaguna' => '3',
            'Roof terrace' => '1',
            'Kamar asisten rumah tangga' => '1',
        ])->map(fn (string $value, string $label): array => ['label' => $label, 'value' => $value])->values()->all();
    }

    /**
     * Spesifikasi bangunan
     *
     * @return list<array{label: string, value: string}>
     */
    private static function buildingSpecs(string $type): array
    {
        $signature = $type === 'Signature';

        return collect([
            'Pondasi' => 'Tiang pancang beton',
            'Struktur utama' => 'Beton bertulang',
            'Lantai teras & balkon' => 'Homogeneous tile',
            'Lantai umum, ruang tamu & makan, tangga utama, kamar mandi' => 'Marmer impor',
            'Lantai kamar tidur' => 'SPC motif kayu',
            'Lantai garasi, dapur basah & area servis' => 'Homogeneous tile',
            'Dinding dalam' => 'Plester & cat; marmer impor ukuran slab di kamar mandi',
            'Dinding luar' => 'Plester & cat, cladding kayu artifisial, homogeneous tile slab, screen aluminium',
            'Plafon' => 'Gypsum board cat; moisture resistant di kamar mandi & car porch',
            'Atap' => 'Asphalt shingle dengan rangka baja ringan & insulasi',
            'Pintu utama' => 'Solid engineered wood dengan kunci digital',
            'Pintu dalam' => 'Solid engineered wood',
            'Pintu geser & jendela' => 'Rangka aluminium dengan kaca Low-E',
            'Pintu garasi' => 'Pintu geser rangka metal bermotor',
            'Sanitair' => 'Kohler / setara; intelligent water closet di semua kamar mandi utama',
            'Bathtub master bathroom' => $signature ? 'Free standing floating bathtub, Toto / setara' : 'Free standing bathtub, Kohler / setara',
            'Shower master bathroom' => $signature ? 'Kontrol digital' : 'Kontrol manual',
            'Dapur kering' => 'Kabinet & island counter top marmer impor, kompor induksi Gaggenau / setara',
            'Dapur basah' => 'Kabinet top compressed quartz, kompor gas SMEG / setara, oven & dishwasher Bosch / setara',
            'Lift' => 'Lift penumpang 630 kg (8 orang) dengan kaca',
            'Listrik' => '33.000 VA, panel surya on grid',
            'AC' => $signature ? 'AC concealed di area utama & ruang serbaguna, AC dinding di kamar tidur' : 'AC concealed di area utama, AC dinding di kamar tidur',
            'Smart home' => 'Kontrol lampu: sensor gerak garasi, timer lanskap & fasad, saklar pintar',
            'Parkir' => '3 mobil di car porch, 3 mobil di garasi',
            'Keamanan' => 'IP-CCTV, panic button, video intercom, keamanan 24 jam',
        ])->map(fn (string $value, string $label): array => ['label' => $label, 'value' => $value])->values()->all();
    }

    /**
     * Isi field kosong
     *
     * @param  array<string, mixed>  $data
     */
    private function fillBlank(EntryTranslation $translation, array $data, SaveDraft $saveDraft, PublishEntry $publish): void
    {
        $stored = $translation->draft_data ?? [];
        $merged = self::mergeBlank($stored, $data);
        if ($merged === $stored) {
            return;
        }

        $publish->handle($saveDraft->handle($translation, ['data' => $merged, 'version' => $translation->version]));
    }

    /**
     * Isi nilai kosong
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function mergeBlank(array $stored, array $data): array
    {
        foreach ($data as $key => $value) {
            $current = $stored[$key] ?? null;
            $stored[$key] = match (true) {
                is_array($current) && is_array($value) && ! array_is_list($value) && ! array_is_list($current) => self::mergeBlank($current, $value),
                blank($current) => $value,
                default => $current,
            };
        }

        return $stored;
    }

    /** Entri bahasa Indonesia */
    private static function translation(string $collection, string $slug): EntryTranslation
    {
        return EntryTranslation::query()
            ->whereRelation('entry.collection', 'handle', $collection)
            ->where('locale', 'id')
            ->where('slug', $slug)
            ->firstOrFail();
    }

    /**
     * Entri terbit
     *
     * @param  array<string, mixed>  $data
     * @return array{collection: string, slug: string, translations: array<string, array<string, mixed>>}
     */
    private static function entry(string $collection, string $slug, string $title, array $data): array
    {
        return [
            'collection' => $collection,
            'slug' => $slug,
            'translations' => ['id' => ['title' => $title, 'slug' => $slug, 'published' => true, 'data' => $data]],
        ];
    }

    /**
     * @param  list<array<int, mixed>>  $items
     * @param  callable(array<int, mixed>): array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private function rows(array $items, callable $row): array
    {
        return array_map($row, $items);
    }

    /**
     * Foto satu folder
     *
     * @return list<int>
     */
    private function folderImages(string $folder): array
    {
        return collect(glob(base_path(self::SOURCE.'/'.$folder).'/*.{jpg,jpeg,png,webp}', GLOB_BRACE))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (string $file): int => $this->media($folder.'/'.basename($file)))
            ->values()
            ->all();
    }

    /** ID media foto */
    private function image(?string $path): ?int
    {
        return $path === null ? null : $this->media($path);
    }

    /** ID media file */
    private function media(string $path): int
    {
        // Versi web diperkecil
        if (is_file(base_path(self::SOURCE.'/_web/'.$path))) {
            $path = '_web/'.$path;
        }

        $source = collect(glob(base_path(self::SOURCE.'/'.dirname($path)).'/*'))
            ->first(fn (string $file): bool => strcasecmp(basename($file), basename($path)) === 0)
            ?? throw new \RuntimeException("Missing in the client's material: {$path}");
        $hash = md5_file($source);

        if (isset($this->uploaded[$hash])) {
            return $this->uploaded[$hash];
        }

        $existing = Media::query()->where('filename', basename($source))->where('size', filesize($source))->first();

        return $this->uploaded[$hash] = ($existing ?? app(UploadMedia::class)->handle(
            new UploadedFile($source, basename($source), null, null, true),
            ['folder_id' => $this->folder()->id, 'alt' => pathinfo($source, PATHINFO_FILENAME)],
        ))->id;
    }

    /** Folder media proyek */
    private function folder(): MediaFolder
    {
        if ($this->folder !== null) {
            return $this->folder;
        }

        $saveFolder = app(SaveMediaFolder::class);
        $root = MediaFolder::query()->whereNull('parent_id')->where('name', 'Projects')->first() ?? $saveFolder->handle('Projects');

        return $this->folder = MediaFolder::query()->where('parent_id', $root->id)->where('name', self::SLUG)->first()
            ?? $saveFolder->handle(self::SLUG, $root);
    }
}
