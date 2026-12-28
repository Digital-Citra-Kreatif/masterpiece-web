<?php

namespace App\Support;

use App\Models\UnitPoint;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Sunrice\Admin\Media\Media;
use Sunrice\Cms\Content as Cms;
use Sunrice\Cms\Models\EntryTranslation;

/** Data halaman proyek */
final class ProjectPage
{
    /**
     * Peta warna global
     *
     * @var array<string, string>
     */
    public const PALETTE = [
        'color_1' => '--accent',
        'color_2' => '--accent-ink',
        'color_3' => '--accent-light',
        'color_4' => '--paper',
        'color_5' => '--paper-2',
        'color_6' => '--ink',
        'color_7' => '--room',
        'color_8' => '--room-ink',
    ];

    /**
     * Posisi konten hero
     *
     * @var array<string, string>
     */
    public const HERO_ALIGN = [
        'split' => 'Bawah, nama kiri judul kanan',
        'top-left' => 'Atas kiri',
        'top-center' => 'Atas tengah',
        'top-right' => 'Atas kanan',
        'middle-left' => 'Tengah kiri',
        'middle-center' => 'Tengah',
        'middle-right' => 'Tengah kanan',
        'bottom-left' => 'Bawah kiri',
        'bottom-center' => 'Bawah tengah',
        'bottom-right' => 'Bawah kanan',
    ];

    /**
     * Peta font global
     *
     * @var array<string, string>
     */
    public const FONTS = [
        'heading' => '--display',
        'description' => '--sans',
        'button' => '--button',
    ];

    /** Pilihan background section */
    public const SECTION_BACKGROUNDS = [
        ['value' => 'default', 'label' => 'Bawaan (White)'],
        ['value' => 'color', 'label' => 'Warna'],
        ['value' => 'image', 'label' => 'Gambar'],
    ];

    /** Section dengan background */
    public const BACKGROUND_SECTIONS = ['location', 'facilities', 'types', 'availability'];

    /** Urutan section */
    public const SECTIONS = [
        'masterplan' => ['id' => 'masterplan', 'label' => 'Masterplan'],
        'location' => ['id' => 'location', 'label' => 'Lokasi'],
        'cluster' => ['id' => 'cluster', 'label' => 'Cluster'],
        'facilities' => ['id' => 'facility', 'label' => 'Fasilitas'],
        'turntable' => ['id' => 'view-360', 'label' => '360°'],
        'types' => ['id' => 'type', 'label' => 'Tipe'],
        'availability' => ['id' => 'unit', 'label' => 'Unit'],
    ];

    /** Urutan section tipe */
    public const TYPE_SECTIONS = [
        'detail' => '360° dan keterangan',
        'info' => 'Ringkasan unit',
        'specs' => 'Spesifikasi bangunan',
        'plans' => 'Denah (bila tanpa 360°)',
        'others' => 'Tipe lain',
    ];

    private const FALLBACK_FONT = "'DM Sans Variable', 'Helvetica Neue', Arial, sans-serif";

    /**
     * @param  array<string, mixed>  $values
     * @return array{title: string, description: ?string, style: array{css: string, logo: ?array<string, mixed>, favicon: ?array{href: string, type: string}, marker: ?array{shape: ?string, image: ?string}}, hero: array<string, mixed>, sections: array<string, array<string, mixed>>, nav: list<array{href: string, label: string, active: bool, newTab: bool}>, whatsapp: ?array<string, mixed>, footer: array<string, mixed>}
     */
    public static function page(EntryTranslation $entry, array $values): array
    {
        $sections = self::sections($values, $entry->entry_id);
        $style = self::style(self::group($values, 'global_style'));

        // Jalur titik orbit
        foreach (array_keys(ProjectTracks::sections()) as $handle) {
            if (isset($sections[$handle]['scene']) && ! isset($sections[$handle]['scene']['scene']['still'])) {
                $placed = ProjectTracks::placed($sections[$handle]['points'], $handle);
                $sections[$handle]['scene']['tracks'] = ProjectTracks::for($entry->entry_id, $handle, $placed, (string) $entry->slug);
                $sections[$handle]['scene']['motion'] = ProjectTracks::steps($entry->entry_id, $handle);
            }
        }

        return [
            'title' => (string) $entry->title,
            // Meta deskripsi kartu
            'description' => filled($values['card']['description'] ?? null) ? (string) $values['card']['description'] : null,
            'style' => $style,
            'hero' => self::hero(self::group($values, 'hero'), (string) $entry->title),
            'sections' => $sections,
            'nav' => self::nav($sections),
            'whatsapp' => self::whatsapp(self::group($values, 'whatsapp')),
            'footer' => self::group($values, 'footer'),
        ];
    }

    /**
     * Proyek halaman tipe
     *
     * @return array{title: string, url: string, backUrl: string, style: array<string, mixed>, nav: list<array{href: string, label: string, active: bool, newTab: bool}>, whatsapp: ?array<string, mixed>, footer: array<string, mixed>, turntable: ?array<string, mixed>, othersTitle: string, types: list<array<string, mixed>>}|null
     */
    public static function forType(EntryTranslation $type, mixed $project): ?array
    {
        if (! $project instanceof EntryTranslation) {
            return null;
        }

        $values = $project->values();
        $sections = self::sections($values, $project->entry_id);
        $url = (string) $project->url();

        return [
            'title' => (string) $project->title,
            'url' => $url,
            // Kembali judul tipe
            'backUrl' => isset($sections['types']) ? $url.'#'.self::SECTIONS['types']['id'].'-title' : $url,
            'style' => self::style(self::group($values, 'global_style')),
            'nav' => self::nav($sections, $url),
            'whatsapp' => self::whatsapp(self::group($values, 'whatsapp')),
            'footer' => self::group($values, 'footer'),
            // Tab 360° proyek
            'turntable' => $sections['turntable'] ?? null,
            'othersTitle' => filled(self::group($values, 'types')['others_title'] ?? null) ? (string) self::group($values, 'types')['others_title'] : 'Tipe lain',
            'types' => collect($sections['types']['cards'] ?? [])
                ->filter(fn (array $card): bool => $card['url'] !== null && $card['url'] !== $type->url())
                ->values()
                ->all(),
        ];
    }

    /**
     * Section berisi
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array<string, mixed>>
     */
    private static function sections(array $values, int $project): array
    {
        $sections = array_filter([
            'masterplan' => self::masterplan(self::group($values, 'masterplan'), $project),
            'location' => self::location(self::group($values, 'location')),
            'cluster' => self::cluster(self::group($values, 'cluster'), $project),
            'facilities' => self::facilities(self::group($values, 'facilities')),
            'turntable' => self::turntable(self::group($values, 'turntable'), $project),
            'types' => self::types(self::group($values, 'types')),
            'availability' => self::availability(self::group($values, 'availability'), $project),
        ]);
        // Urutan dari CMS
        $order = self::ordered(array_keys(self::SECTIONS), $values['section_order'] ?? null);

        return array_filter(array_merge(array_fill_keys($order, null), $sections));
    }

    /**
     * Urutan section CMS
     *
     * @param  list<string>  $handles  urutan bawaan
     * @return list<string>
     */
    public static function ordered(array $handles, mixed $rows): array
    {
        $picked = collect(is_iterable($rows) ? $rows : [])
            ->map(fn (mixed $row): mixed => is_array($row) ? ($row['section'] ?? null) : null)
            ->filter(fn (mixed $handle): bool => in_array($handle, $handles, true))
            ->unique()
            ->values()
            ->all();

        // Sisa di akhir
        return [...$picked, ...array_values(array_diff($handles, $picked))];
    }

    /**
     * Link header section
     *
     * @param  array<string, array<string, mixed>>  $sections
     * @return list<array{href: string, label: string, active: bool, newTab: bool}>
     */
    private static function nav(array $sections, string $base = ''): array
    {
        // Ikut urutan section
        return collect($sections)
            ->map(fn (array $section, string $handle): array => [
                'href' => $base.'#'.self::SECTIONS[$handle]['id'],
                // Judul section CMS
                'label' => filled($section['title'] ?? null) ? (string) $section['title'] : self::SECTIONS[$handle]['label'],
                'active' => false,
                'newTab' => false,
            ])
            ->values()
            ->all();
    }

    /**
     * Gaya global proyek
     *
     * @param  array<string, mixed>  $style
     * @return array{css: string, logo: ?array<string, mixed>, marker: ?array{shape: ?string, image: ?string}}
     */
    public static function style(array $style): array
    {
        if (($style['active'] ?? false) !== true) {
            return ['css' => '', 'logo' => null, 'favicon' => null, 'marker' => null];
        }

        $imports = [];
        $faces = [];
        $tokens = [];
        $fonts = is_array($style['fonts'] ?? null) ? $style['fonts'] : [];
        foreach (self::FONTS as $field => $token) {
            // Google Font utama
            $google = self::googleFont($fonts["{$field}_embed"] ?? null);
            if ($google !== null) {
                $imports[$google['url']] = '@import url('.self::cssString($google['url']).');';
                $tokens[$token] = self::cssString($google['family']).', '.self::FALLBACK_FONT;

                continue;
            }

            $font = $fonts[$field] ?? null;
            $format = $font instanceof Media ? self::fontFormat($font) : null;
            if ($format === null) {
                continue;
            }
            $family = "project-{$field}";
            $faces[] = "@font-face{font-family:'{$family}';src:url(".self::cssString($font->url()).") format('{$format}');font-display:swap;}";
            $tokens[$token] = "'{$family}', ".self::FALLBACK_FONT;
        }

        $palette = is_array($style['palette'] ?? null) ? $style['palette'] : [];
        foreach (self::PALETTE as $field => $token) {
            if (self::isHex($palette[$field] ?? null)) {
                $tokens[$token] = strtolower($palette[$field]);
            }
        }

        $marker = is_array($style['marker'] ?? null) ? $style['marker'] : [];

        $corner = is_array($style['corner'] ?? null) ? $style['corner'] : [];
        $size = is_numeric($corner['size'] ?? null) ? max(0, (int) $corner['size']) : 0;
        $chamfer = ($corner['style'] ?? 'rounded') === 'chamfer';
        // Radius selalu tertulis
        $tokens['--radius'] = $chamfer ? '0px' : "{$size}px";
        if ($chamfer && $size > 0) {
            // Potongan maks 24px
            $cut = min($size, 24).'px';
            $tokens['--frame-clip'] = "polygon({$cut} 0, calc(100% - {$cut}) 0, 100% {$cut}, 100% calc(100% - {$cut}), calc(100% - {$cut}) 100%, {$cut} 100%, 0 calc(100% - {$cut}), 0 {$cut})";
            // Logo sudut bawah
            $tokens['--logo-clip'] = "polygon(0 0, 100% 0, 100% calc(100% - {$cut}), calc(100% - {$cut}) 100%, {$cut} 100%, 0 calc(100% - {$cut}))";
            $tokens['--chamfer'] = $cut;
        }

        // @import paling awal
        $css = implode('', $imports).implode('', $faces);
        if ($tokens !== []) {
            $css .= ':root{'.collect($tokens)->map(fn (string $value, string $token): string => "{$token}:{$value};")->implode('').'}';
        }

        $markerImage = ($marker['type'] ?? 'shape') === 'image' ? ($marker['image'] ?? null) : null;

        return [
            'css' => $css,
            'logo' => self::image($style['logo'] ?? null, 'medium'),
            // Favicon, cadangan logo
            'favicon' => ($icon = collect([$style['favicon'] ?? null, $style['logo'] ?? null])->first(fn (mixed $media): bool => $media instanceof Media && $media->isImage()))
                ? ['href' => $icon->url(), 'type' => $icon->mime_type]
                : null,
            'marker' => match (true) {
                $markerImage instanceof Media => ['shape' => null, 'image' => $markerImage->url('thumbnail')],
                in_array($marker['shape'] ?? null, ['circle', 'square', 'diamond', 'pin'], true) => ['shape' => $marker['shape'], 'image' => null],
                default => null,
            },
        ];
    }

    /**
     * Hero proyek
     *
     * @param  array<string, mixed>  $hero
     * @return array{title: string, background: string, slides: list<array{type: string, src: string, srcset: string, alt: string}>, align: string, video: ?array{kind: 'video'|'iframe', src: string}}
     */
    private static function hero(array $hero, string $fallbackTitle): array
    {
        $slides = collect($hero['media'] ?? [])
            ->filter(fn (mixed $media): bool => $media instanceof Media)
            ->map(fn (Media $media): array => [
                'type' => $media->isImage() ? 'image' : 'video',
                'src' => $media->isImage() ? self::fullUrl($media) : $media->url(),
                'srcset' => $media->isImage() ? self::srcsetOf($media) : '',
                'alt' => $media->altIn() ?? '',
            ])
            ->values()
            ->all();

        return [
            'title' => filled($hero['heading'] ?? null) ? (string) $hero['heading'] : $fallbackTitle,
            'background' => $slides === [] ? 'none' : 'slider',
            'slides' => $slides,
            'align' => array_key_exists($hero['align'] ?? '', self::HERO_ALIGN) ? (string) $hero['align'] : 'split',
            'video' => self::heroVideo($hero),
        ];
    }

    /**
     * Gambar urut nama
     *
     * @return Collection<int, Media>
     */
    private static function sortedImages(mixed $images): Collection
    {
        return collect(is_iterable($images) ? $images : [])
            ->filter(fn (mixed $media): bool => $media instanceof Media && $media->isImage())
            ->sortBy(fn (Media $media): string => (string) $media->filename, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Video popup hero
     *
     * @param  array<string, mixed>  $hero
     * @return array{kind: 'video'|'iframe', src: string}|null
     */
    private static function heroVideo(array $hero): ?array
    {
        $file = $hero['video_file'] ?? null;
        if ($file instanceof Media && str_starts_with((string) $file->mime_type, 'video/')) {
            return ['kind' => 'video', 'src' => $file->url()];
        }

        // ID video YouTube
        $url = trim((string) ($hero['video_url'] ?? ''));
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $match) === 1) {
            return ['kind' => 'iframe', 'src' => "https://www.youtube-nocookie.com/embed/{$match[1]}?autoplay=1&rel=0"];
        }

        return null;
    }

    /**
     * Titik Masterplan
     *
     * @param  array<string, mixed>  $section
     * @return array{title: string, intro: ?string, points: list<array{number: ?string, name: string, image: ?array<string, mixed>, zoom: ?string, zoomFast: ?string, x: ?float, y: ?float}>, scene: ?array<string, mixed>, collage: list<array{image: array<string, mixed>, label: ?string}>}|null
     */
    private static function masterplan(array $section, int $project): ?array
    {
        $percent = fn (mixed $value): ?float => is_numeric($value) ? max(0.0, min(100.0, (float) $value)) : null;
        $points = collect($section['points'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['name'] ?? null))
            ->values()
            ->map(function (array $row, int $index) use ($percent): array {
                [$x, $y] = [$percent($row['x'] ?? null), $percent($row['y'] ?? null)];

                return [
                    // Nomor dari urutan
                    'number' => sprintf('%02d', $index + 1),
                    'name' => (string) $row['name'],
                    'image' => self::image($row['image'] ?? null, 'medium'),
                    'zoom' => self::zoomImage($row['zoom_image'] ?? null),
                    'zoomFast' => self::zoomPreview($row['zoom_image'] ?? null),
                    'x' => $x !== null && $y !== null ? $x : null,
                    'y' => $x !== null && $y !== null ? $y : null,
                ];
            })
            ->all();

        $points = self::renumber($points);

        // Orbit dengan titik
        $hotspots = self::hotspots($points, 'masterplan');
        $scene = $points === [] ? null : self::frames([...Content::sampleArea(), 'hotspots' => $hotspots], $section['image'] ?? null, $project, 'masterplan');

        // Kolase pembuka
        $collage = collect($section['collage'] ?? [])
            ->map(fn (mixed $row): ?array => is_array($row) && ($image = self::image($row['image'] ?? null, 'medium')) !== null
                ? ['image' => $image, 'label' => filled($row['label'] ?? null) ? (string) $row['label'] : null]
                : null)
            ->filter()
            ->take(4)
            ->values()
            ->all();

        return self::section($section, ['points' => $points, 'scene' => $scene, 'collage' => $collage], $points !== []);
    }

    /**
     * Peta lokasi
     *
     * @param  array<string, mixed>  $section
     * @return array{title: string, intro: ?string, maps: list<array<string, mixed>>}|null
     */
    private static function location(array $section): ?array
    {
        $maps = self::images($section['maps'] ?? []);

        return self::section($section, ['maps' => $maps], $maps !== []);
    }

    /**
     * Orbit Cluster
     *
     * @param  array<string, mixed>  $section
     * @return array{title: string, intro: ?string, points: list<array{number: ?string, name: string, description: ?string, image: ?array<string, mixed>, zoom: ?string, zoomFast: ?string, x: ?float, y: ?float}>, scene: ?array<string, mixed>}|null
     */
    private static function cluster(array $section, int $project): ?array
    {
        $percent = fn (mixed $value): ?float => is_numeric($value) ? max(0.0, min(100.0, (float) $value)) : null;
        $points = collect($section['points'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['name'] ?? null))
            ->values()
            ->map(function (array $row, int $index) use ($percent): array {
                [$x, $y] = [$percent($row['x'] ?? null), $percent($row['y'] ?? null)];

                return [
                    // Nomor dari urutan
                    'number' => sprintf('%02d', $index + 1),
                    'name' => (string) $row['name'],
                    'description' => filled($row['description'] ?? null) ? (string) $row['description'] : null,
                    'image' => self::image($row['image'] ?? null, 'medium'),
                    'zoom' => self::zoomImage($row['zoom_image'] ?? null),
                    'zoomFast' => self::zoomPreview($row['zoom_image'] ?? null),
                    'x' => $x !== null && $y !== null ? $x : null,
                    'y' => $x !== null && $y !== null ? $y : null,
                ];
            })
            ->all();

        $points = self::renumber($points);
        $hotspots = self::hotspots($points, 'cluster');
        $scene = $points === [] ? null : self::frames([...Content::sampleCluster(), 'hotspots' => $hotspots], $section['image'] ?? null, $project, 'cluster');

        return self::section($section, ['points' => $points, 'scene' => $scene], $points !== []);
    }

    /**
     * Gambar scene proyek
     *
     * @param  array{scene: array<string, mixed>, hotspots: array<string, array<string, mixed>>, video?: string}  $scene
     * @return array{scene: array<string, mixed>, hotspots: array<string, array<string, mixed>>, video?: ?string}
     */
    private static function frames(array $scene, mixed $media, int $project, string $section): array
    {
        $base = OrbitFrames::base($project, $section);
        if ($base !== null) {
            return ['scene' => ['base' => $base, ...OrbitFrames::info($base)], 'hotspots' => $scene['hotspots'], 'video' => null];
        }
        $image = self::image($media);
        if ($image === null) {
            return $scene;
        }

        return [
            'scene' => ['still' => ['src' => $image['full'], 'width' => $image['width'] ?: 1600, 'height' => $image['height'] ?: 900]],
            'hotspots' => $scene['hotspots'],
            'video' => null,
        ];
    }

    /** Latar zoom asli */
    private static function zoomImage(mixed $media): ?string
    {
        return $media instanceof Media && $media->isImage() ? $media->url() : null;
    }

    /** Latar zoom cepat */
    private static function zoomPreview(mixed $media): ?string
    {
        return $media instanceof Media && $media->isImage() ? $media->url('large') : null;
    }

    /**
     * Nomor titik terpasang
     *
     * @param  list<array<string, mixed>>  $points
     * @return list<array<string, mixed>>
     */
    private static function renumber(array $points): array
    {
        $placed = collect($points)->filter(fn (array $point): bool => $point['x'] !== null);
        if ($placed->isEmpty()) {
            return $points;
        }
        $n = 0;

        return collect($points)
            ->map(function (array $point) use (&$n): array {
                return [...$point, 'number' => $point['x'] !== null ? sprintf('%02d', ++$n) : null];
            })
            ->all();
    }

    /**
     * Titik jadi hotspot
     *
     * @param  list<array<string, mixed>>  $points
     * @return array<string, array{number: ?string, x: float, y: float, title: string, short: string, text: string, image: ?string, zoom: ?string, zoomFast: ?string}>
     */
    private static function hotspots(array $points, string $prefix): array
    {
        return collect($points)
            ->filter(fn (array $point): bool => $point['x'] !== null && $point['y'] !== null)
            ->mapWithKeys(fn (array $point, int $index): array => ["{$prefix}-".($index + 1) => [
                'number' => $point['number'] ?? null,
                'x' => $point['x'],
                'y' => $point['y'],
                'title' => $point['name'],
                'short' => $point['name'],
                'text' => (string) ($point['description'] ?? ''),
                'image' => $point['image']['src'] ?? null,
                'zoom' => $point['zoom'] ?? null,
                'zoomFast' => $point['zoomFast'] ?? null,
            ]])
            ->all();
    }

    /**
     * Tab 360°
     *
     * @param  array<string, mixed>  $section
     * @return array{title: string, tabs: list<array<string, mixed>>, moves: list<array<string, mixed>>}|null
     */
    private static function turntable(array $section, int $project): ?array
    {
        $linked = self::linkedTabs($section);
        $tabs = $linked['tabs'] ?? collect(self::turntableTabs($section))
            ->map(fn (array $tab): array => Arr::except($tab, 'source'))
            ->all();

        // Wajib ada tab
        return $tabs === [] ? null : self::section($section, ['tabs' => $tabs, 'moves' => $linked['moves'] ?? []], true);
    }

    /**
     * Tab dengan transisi
     *
     * @param  array<string, mixed>  $section
     * @return array{tabs: list<array{name: string, text: string, frames: list<string>, width: int, height: int, frame: int}>, moves: list<array{from: int, to: int, frames: list<string>, small: list<string>}>}|null
     */
    private static function linkedTabs(array $section): ?array
    {
        $letters = ['A', 'B', 'C'];
        $rows = collect(is_iterable($section['tabs'] ?? null) ? $section['tabs'] : [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['name'] ?? null))
            ->values();
        $count = $rows->count();
        $stills = [];
        $moves = [];
        foreach (is_iterable($section['moves'] ?? null) ? $section['moves'] : [] as $row) {
            $from = array_search($row['from'] ?? null, $letters, true);
            $to = array_search($row['to'] ?? null, $letters, true);
            $frames = self::sortedImages($row['images'] ?? null);
            if ($from === false || $to === false || $from === $to || max($from, $to) >= $count || $frames->count() < 2) {
                continue;
            }
            // Ujung jadi gambar diam
            $stills[$from] ??= $frames->first();
            $stills[$to] ??= $frames->last();
            $moves[] = [
                'from' => $from,
                'to' => $to,
                'frames' => $frames->map(fn (Media $media): string => $media->url())->all(),
                'small' => $frames->map(fn (Media $media): string => $media->url('medium'))->all(),
            ];
        }
        // Semua tab wajib bergambar
        if ($count < 2 || count($stills) < $count) {
            return null;
        }

        return [
            'tabs' => $rows->map(fn (array $row, int $index): array => [
                'name' => (string) $row['name'],
                'text' => (string) ($row['description'] ?? ''),
                'frames' => [$stills[$index]->url()],
                'width' => (int) ($stills[$index]->width ?: 1600),
                'height' => (int) ($stills[$index]->height ?: 900),
                'frame' => 0,
            ])->all(),
            'moves' => $moves,
        ];
    }

    /**
     * Tab 360° bergambar
     *
     * @param  array<string, mixed>  $section
     * @return list<array{name: string, text: string, frames: list<string>, high: list<list<string>>, width: int, height: int, frame: int, zoom: ?string, plan: ?string, x: float, y: float, source: int}>
     */
    public static function turntableTabs(array $section): array
    {
        $percent = fn (mixed $value): ?float => is_numeric($value) ? max(0.0, min(100.0, (float) $value)) : null;
        $rows = collect($section['tabs'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['name'] ?? null))
            ->values()
            ->map(fn (array $row): array => [
                'row' => $row,
                // Urut nama file
                'frames' => self::sortedImages($row['images'] ?? null),
            ]);

        // Cadangan tab pertama
        $first = $rows->search(fn (array $item): bool => $item['frames']->isNotEmpty());
        if ($first === false) {
            return [];
        }

        // Kelompok gambar sama
        $keys = $rows->map(fn (array $item): string => $item['frames']->map(fn (Media $media): int => $media->id)->implode(','));
        $sources = $keys->map(fn (string $key): int => $key === '' ? $first : (int) $keys->search($key));

        return $rows
            ->map(function (array $item, int $index) use ($rows, $sources, $percent): array {
                $source = $sources[$index];
                // Indikator tengah cadangan
                [$x, $y] = [$percent($item['row']['x'] ?? null), $percent($item['row']['y'] ?? null)];
                $placed = $x !== null && $y !== null;
                $frames = $rows[$source]['frames'];
                // Sudut dibagi rata
                $sharing = $sources->filter(fn (int $other): bool => $other === $source)->keys()->values();
                $frame = intdiv($sharing->search($index) * $frames->count(), $sharing->count());

                return [
                    'name' => (string) $item['row']['name'],
                    'text' => (string) ($item['row']['description'] ?? ''),
                    'frames' => $frames->map(fn (Media $media): string => $media->url())->all(),
                    // Tingkat kamera atas
                    'high' => collect(['images_top', 'images_top_2', 'images_top_3', 'images_top_4'])
                        ->map(fn (string $level): array => self::sortedImages($item['row'][$level] ?? null)->map(fn (Media $media): string => $media->url())->all())
                        ->filter()
                        ->values()
                        ->all(),
                    'width' => (int) ($frames->first()->width ?: 1600),
                    'height' => (int) ($frames->first()->height ?: 1200),
                    'frame' => $frame,
                    'zoom' => self::zoomImage($item['row']['zoom_image'] ?? null),
                    // Denah tab tipe
                    'plan' => ($item['row']['floor_plan'] ?? null) instanceof Media && $item['row']['floor_plan']->isImage() ? $item['row']['floor_plan']->url() : null,
                    'x' => $placed ? $x : 50.0,
                    'y' => $placed ? $y : 50.0,
                    'source' => $source,
                ];
            })
            ->all();
    }

    /**
     * Karusel fasilitas
     *
     * @param  array<string, mixed>  $section
     * @return array{title: string, intro: ?string, items: list<array{title: string, image: string, srcset: string, full: string}>}|null
     */
    private static function facilities(array $section): ?array
    {
        $items = collect($section['items'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['name'] ?? null) && ($row['image'] ?? null) instanceof Media)
            ->map(fn (array $row): array => [
                'title' => (string) $row['name'],
                'image' => $row['image']->url('large'),
                'srcset' => self::srcsetOf($row['image']),
                'full' => self::fullUrl($row['image']),
            ])
            ->values()
            ->all();

        return self::section($section, ['items' => $items], $items !== []);
    }

    /**
     * Tipe unit
     *
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>|null
     */
    private static function types(array $section): ?array
    {
        $units = collect($section['units'] ?? [])
            // Urutan panah tipe
            ->sortBy(fn (mixed $item): array => $item instanceof EntryTranslation ? [(int) $item->entry->sort_order, $item->entry_id] : [PHP_INT_MAX, PHP_INT_MAX])
            ->values()
            ->map(fn (mixed $item): ?array => self::row($item, ['label' => 'category']))
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['name'] ?? null))
            ->values()
            ->map(fn (array $row, int $index): array => self::unit($row, $index));

        $heroImage = self::image($section['hero_image'] ?? null);

        return self::section($section, [
            'heroImage' => $heroImage,
            'units' => $units->all(),
            // Kartu tipe
            'cards' => $units
                ->map(fn (array $unit): array => [
                    'name' => $unit['name'],
                    'label' => $unit['category'],
                    'url' => $unit['url'],
                    'sheet' => $unit['url'] === null ? $unit['id'] : null,
                    // Fasad 360° dulu
                    'image' => $unit['facade'] ?? $unit['image']['src'] ?? null,
                    'size' => collect($unit['facts'])->firstWhere(0, 'Ukuran')[1] ?? null,
                    'specs' => collect($unit['facts'])->reject(fn (array $fact): bool => $fact[0] === 'Ukuran')->values()->all(),
                ])
                ->values()
                ->all(),
        ], $heroImage !== null || $units->isNotEmpty());
    }

    /**
     * Frame awal tipe
     *
     * @param  array<string, mixed>  $row
     */
    private static function facade(array $row): ?string
    {
        $tabs = is_array($row['turntable'] ?? null) ? ($row['turntable']['tabs'] ?? []) : [];
        foreach (is_iterable($tabs) ? $tabs : [] as $tab) {
            foreach (is_array($tab) && is_iterable($tab['images'] ?? null) ? $tab['images'] : [] as $media) {
                if ($media instanceof Media && $media->isImage()) {
                    return $media->url('medium');
                }
            }
        }

        return null;
    }

    /**
     * Satu tipe unit
     *
     * @param  array<string, mixed>  $row
     * @return array{id: string, name: string, category: ?string, facts: list<array{0: string, 1: string}>, image: ?array<string, mixed>, facade: ?string, plans: list<array<string, mixed>>, gallery: list<array<string, mixed>>, vr: ?string, url: ?string}
     */
    private static function unit(array $row, int $index): array
    {
        $facts = array_values(array_filter([
            filled($row['dimensions'] ?? null) ? ['Ukuran', (string) $row['dimensions']] : null,
            is_numeric($row['lt'] ?? null) && $row['lt'] > 0 ? ['LT', self::number($row['lt']).' m²'] : null,
            is_numeric($row['lb'] ?? null) && $row['lb'] > 0 ? ['LB', self::number($row['lb']).' m²'] : null,
            is_numeric($row['floors'] ?? null) && $row['floors'] > 0 ? ['Lantai', (string) (int) $row['floors']] : null,
        ]));
        // Ringkasan tambahan CMS
        $extra = collect($row['summary_extra'] ?? [])
            ->filter(fn (mixed $item): bool => is_array($item) && filled($item['label'] ?? null) && filled($item['value'] ?? null) && ($item['_hidden'] ?? false) !== true)
            ->map(fn (array $item): array => [(string) $item['label'], (string) $item['value']])
            ->values()
            ->all();
        $facts = [...$facts, ...$extra];

        return [
            'id' => 'unit-'.($index + 1),
            'name' => (string) $row['name'],
            'category' => filled($row['category'] ?? null) ? (string) $row['category'] : null,
            'facts' => $facts,
            'image' => self::image($row['image'] ?? null, 'medium'),
            'facade' => self::facade($row),
            'plans' => collect($row['floor_plans'] ?? [])
                ->filter(fn (mixed $plan): bool => is_array($plan) && self::image($plan['image'] ?? null) !== null)
                ->map(fn (array $plan): array => [...self::image($plan['image']), 'label' => (string) ($plan['label'] ?? '')])
                ->values()
                ->all(),
            'gallery' => self::images($row['gallery'] ?? []),
            // Alamat tur
            'vr' => preg_match('#^(https?://|/)#', (string) ($row['vr_url'] ?? '')) === 1 ? url((string) $row['vr_url']) : null,
            'url' => $row['url'] ?? null,
        ];
    }

    /**
     * Siteplan titik unit
     *
     * @param  array<string, mixed>  $section
     * @return array{title: string, intro: ?string, siteplan: ?array<string, mixed>, units: list<array{id: string, x: float, y: float, status: string}>, counts: array<string, int>}|null
     */
    private static function availability(array $section, int $project): ?array
    {
        $siteplan = self::image($section['siteplan'] ?? null);

        // Titik status unit
        $points = UnitPoint::query()->where('project_id', $project)->get()->keyBy('unit_id');
        $units = Cms::entries('units')->whereEntry('project', $project)->alphabetical()->get()
            ->filter(fn (EntryTranslation $unit): bool => $points->has($unit->entry_id))
            ->map(fn (EntryTranslation $unit): array => [
                'id' => (string) $unit->title,
                'x' => $points[$unit->entry_id]->x,
                'y' => $points[$unit->entry_id]->y,
                'status' => in_array($unit->values()['sale_status'] ?? null, Content::STATUSES, true) ? $unit->values()['sale_status'] : 'available',
            ])
            ->values();
        $counts = collect(Content::STATUSES)->mapWithKeys(fn (string $status): array => [$status => $units->where('status', $status)->count()])->all();

        return self::section($section, ['siteplan' => $siteplan, 'units' => $units->all(), 'counts' => $counts], $siteplan !== null);
    }

    /**
     * Tombol WhatsApp
     *
     * @param  array<string, mixed>  $whatsapp
     * @return array{label: string, heading: ?string, description: ?string, contacts: list<array{title: string, avatar: ?string, href: string}>}|null
     */
    private static function whatsapp(array $whatsapp): ?array
    {
        $contacts = collect($whatsapp['contacts'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && preg_match('/^[0-9]{8,15}$/', (string) ($row['number'] ?? '')) === 1)
            ->map(fn (array $row): array => [
                'title' => filled($row['title'] ?? null) ? (string) $row['title'] : '+'.$row['number'],
                'avatar' => ($row['avatar'] ?? null) instanceof Media ? $row['avatar']->url('thumbnail') : null,
                'href' => 'https://wa.me/'.$row['number'].(filled($row['message'] ?? null) ? '?text='.rawurlencode((string) $row['message']) : ''),
            ])
            ->values()
            ->all();

        if ($contacts === [] || ($whatsapp['show_button'] ?? null) === false) {
            return null;
        }

        return [
            'label' => filled($whatsapp['label'] ?? null) ? (string) $whatsapp['label'] : 'WhatsApp',
            'heading' => filled($whatsapp['heading'] ?? null) ? (string) $whatsapp['heading'] : null,
            'description' => filled($whatsapp['description'] ?? null) ? (string) $whatsapp['description'] : null,
            'contacts' => $contacts,
        ];
    }

    /**
     * Judul dan isi
     *
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>|null
     */
    private static function section(array $section, array $content, bool $hasContent): ?array
    {
        $title = filled($section['title'] ?? null) ? (string) $section['title'] : null;
        if ($title === null && ! $hasContent) {
            return null;
        }

        return [
            'title' => $title ?? '',
            'intro' => filled($section['description'] ?? null) ? (string) $section['description'] : null,
            'background' => self::sectionBackground(is_array($section['background'] ?? null) ? $section['background'] : []),
            ...$content,
        ];
    }

    /**
     * Baris section
     *
     * @param  array<string, string>  $rename
     * @return array<string, mixed>|null
     */
    private static function row(mixed $item, array $rename = []): ?array
    {
        if (is_array($item)) {
            return $item;
        }
        if (! $item instanceof EntryTranslation) {
            return null;
        }

        $values = $item->values();
        foreach ($rename as $field => $key) {
            $values[$key] = $values[$field] ?? null;
        }

        return [...$values, 'name' => $item->title, 'url' => $item->url()];
    }

    /**
     * Style background section, null: bawaan
     *
     * @param  array<string, mixed>  $background
     */
    private static function sectionBackground(array $background): ?string
    {
        $image = $background['image'] ?? null;

        return match ($background['type'] ?? 'default') {
            'color' => self::isHex($background['color'] ?? null) ? '--sec-bg:'.strtolower($background['color']) : null,
            'image' => $image instanceof Media && $image->isImage() ? '--sec-bg-image:url('.self::cssString($image->url('large')).')' : null,
            default => null,
        };
    }

    /**
     * Field background section
     *
     * @return array<string, mixed>
     */
    public static function backgroundField(): array
    {
        $field = fn (string $handle, string $type, string $label, array $config = [], array $extra = []): array => [
            'handle' => $handle,
            'type' => $type,
            'label' => $label,
            'required' => false,
            'instructions' => '',
            'translatable' => false,
            'validation' => [],
            'config' => $config,
            'fields' => [],
            ...$extra,
        ];
        $when = fn (string $value): array => ['condition' => ['field' => 'type', 'operator' => 'equals', 'value' => $value], 'width' => 33];

        return $field('background', 'group', 'Background', [], ['fields' => [
            $field('type', 'select', 'Jenis', ['options' => self::SECTION_BACKGROUNDS, 'default' => 'default'], ['width' => 33]),
            $field('color', 'text', 'Warna', ['placeholder' => '#000000'], ['validation' => ['regex:/^#[0-9A-Fa-f]{6}$/'], ...$when('color')]),
            $field('image', 'media', 'Gambar', ['types' => ['image']], $when('image')),
        ]]);
    }

    /**
     * Nilai group
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function group(array $values, string $handle): array
    {
        return is_array($values[$handle] ?? null) ? $values[$handle] : [];
    }

    /** Batas lebar asli */
    private const FULL_MAX = 2560;

    /** Asli bila wajar */
    private static function fullUrl(Media $media): string
    {
        return $media->width !== null && $media->width <= self::FULL_MAX ? $media->url() : $media->url('large');
    }

    /** Srcset tanpa raksasa */
    private static function srcsetOf(Media $media): string
    {
        $width = $media->width;
        if (! $media->isImage() || $width === null) {
            return '';
        }
        $candidates = [];
        foreach (['medium' => 800, 'large' => 1600] as $name => $size) {
            if ($width > $size) {
                $candidates[$size] = $media->url($name).' '.$size.'w';
            }
        }
        if ($width <= self::FULL_MAX) {
            $candidates[$width] = $media->url().' '.$width.'w';
        }
        ksort($candidates);

        return implode(', ', $candidates);
    }

    /**
     * Gambar responsif
     *
     * @return array{src: string, full: string, srcset: string, width: ?int, height: ?int, alt: string}|null
     */
    private static function image(mixed $media, string $size = 'large'): ?array
    {
        if (! $media instanceof Media || ! $media->isImage()) {
            return null;
        }

        return [
            'src' => $media->url($size),
            'full' => self::fullUrl($media),
            'srcset' => $media->srcset('medium', 'large'),
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->altIn() ?? '',
        ];
    }

    /**
     * @return list<array{src: string, full: string, srcset: string, width: ?int, height: ?int, alt: string}>
     */
    private static function images(mixed $media): array
    {
        return collect(is_iterable($media) ? $media : [])
            ->map(fn (mixed $item): ?array => self::image($item))
            ->filter()
            ->values()
            ->all();
    }

    private static function fontFormat(Media $font): ?string
    {
        return match (strtolower(pathinfo($font->filename, PATHINFO_EXTENSION))) {
            'woff2' => 'woff2',
            'woff' => 'woff',
            'ttf' => 'truetype',
            'otf' => 'opentype',
            default => null,
        };
    }

    private static function isHex(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1;
    }

    /** String CSS aman */
    /**
     * Font embed Google
     *
     * @return array{url: string, family: string}|null
     */
    private static function googleFont(mixed $embed): ?array
    {
        if (! is_string($embed) || ! preg_match('~https://fonts\.googleapis\.com/css2?\?[^\s\'"()<>]+~', $embed, $match)) {
            return null;
        }

        $url = html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5);
        if (! preg_match('/(?:^|&)family=([^&:]+)/', (string) parse_url($url, PHP_URL_QUERY), $family)) {
            return null;
        }

        $name = trim(str_replace('+', ' ', urldecode($family[1])));

        return preg_match('/^[A-Za-z0-9 ]+$/', $name) === 1 ? ['url' => $url, 'family' => $name] : null;
    }

    private static function cssString(string $value): string
    {
        return '"'.str_replace(['\\', '"', '<', "\n", "\r"], ['\\\\', '\\"', '\\3C ', '', ''], $value).'"';
    }

    /** Format luas */
    private static function number(int|float|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',');
    }
}
