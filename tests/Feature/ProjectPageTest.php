<?php

use App\Models\UnitPoint;
use App\Support\ProjectPage;
use Database\Seeders\SiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Sunrice\Admin\Actions\Media\UploadMedia;
use Sunrice\Admin\Media\Media;
use Sunrice\Cms\Actions\Entries\CreateEntry;
use Sunrice\Cms\Actions\Entries\PublishEntry;
use Sunrice\Cms\Models\Blueprint;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Models\EntryTranslation;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake(); // Tanpa pelacakan titik
    Storage::fake('public');
    $this->seed(SiteContentSeeder::class);
    $this->projects = Collection::query()->where('handle', 'projects')->firstOrFail();
});

/**
 * Entri proyek terbit
 *
 * @param  array<string, mixed>  $data
 */
function publishProject(Collection $projects, array $data, string $slug = 'westlake'): EntryTranslation
{
    $translation = app(CreateEntry::class)->handle($projects, ['title' => 'Westlake', 'slug' => $slug, 'locale' => 'id', 'data' => $data]);
    app(PublishEntry::class)->handle($translation->fresh());

    return $translation->fresh();
}

/**
 * Entri unit terbit
 *
 * @param  array<string, mixed>  $data
 */
function publishUnit(string $code, array $data): EntryTranslation
{
    $units = Collection::query()->where('handle', 'units')->firstOrFail();
    $translation = app(CreateEntry::class)->handle($units, ['title' => $code, 'slug' => str($code)->slug()->toString(), 'locale' => 'id', 'data' => $data]);
    app(PublishEntry::class)->handle($translation->fresh());

    return $translation->fresh();
}

function projectImage(string $name): int
{
    return app(UploadMedia::class)->handle(UploadedFile::fake()->image($name, 40, 30), [])->id;
}

function projectFont(string $name): int
{
    return app(UploadMedia::class)->handle(UploadedFile::fake()->createWithContent($name, 'wOF2font'), [])->id;
}

/** @return array<string, mixed> */
function inactiveStyle(): array
{
    return ['active' => false, 'marker' => ['type' => 'shape', 'shape' => 'circle']];
}

test('the masterplan is the Kawasan scene with its opening, and points without a position add no sample hotspots', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'description' => 'Around the district.', 'points' => [
            ['number' => '01', 'name' => 'West Lakeside', 'image' => null],
        ]],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertDontSee('scene--project', false)
        ->assertSee('data-base="'.url('media/scroll/kawasan').'/"', false)
        ->assertDontSee('area-plaza', false)
        ->assertDontSee('Plaza &amp; boulevard ruko', false)
        ->assertSee('scene--masterplan', false)
        ->assertSee('data-src="'.asset('media/hero/teaser.mp4').'"', false)
        ->assertSee('data-mp-title>Masterplan</h2>', false)
        ->assertSee('<p class="mp__text" data-mp-text>Around the district.</p>', false)
        ->assertDontSee('class="scene__loc-img"', false);
});

test('the masterplan orbit carries the CMS points with a position as its hotspots', function () {
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'active' => true],
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'points' => [
            ['number' => '01', 'name' => 'West Lakeside', 'image' => null, 'x' => 50, 'y' => 52],
            ['number' => '06', 'name' => 'JX Hometown', 'image' => null, 'x' => 31, 'y' => null],
        ]],
    ]);

    $html = $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('scene scene--masterplan', false)
        ->assertSee('data-base="'.url('media/scroll/kawasan').'/"', false)
        ->assertSee('data-src="'.asset('media/hero/teaser.mp4').'"', false)
        ->assertSee('data-spot-open="masterplan-1"', false)
        ->assertDontSee('data-spot-open="masterplan-2"', false)
        ->assertDontSee('data-spot-open="area-plaza"', false)
        // Pin penanda
        ->assertSee('class="spot spot--marker"', false)
        ->assertSee('pj-marker pj-marker--circle', false)
        // Kembali bawah panah
        ->assertSeeInOrder(['data-loc-step="1"', 'scene__back scene__back--below', 'Kembali ke masterplan'], false)
        ->getContent();

    preg_match('/data-spots="([^"]+)"/', $html, $match);
    expect(json_decode(html_entity_decode($match[1]), true)['masterplan-1']['point'])->toBe([50, 52]);
    expect(substr_count($html, 'class="scene__back"'))->toBe(0);
});

test('masterplan and cluster points are numbered by their order in the CMS, not by an old number field', function () {
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'active' => true],
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'points' => [
            ['number' => '06', 'name' => 'JX Hometown', 'image' => null, 'x' => 31, 'y' => 40],
            ['name' => 'West Lakeside', 'image' => null, 'x' => 50, 'y' => 52],
        ]],
        'cluster' => ['title' => 'Cluster', 'points' => [
            ['number' => '09', 'name' => 'Lakeview Units', 'description' => null, 'image' => null, 'x' => 45, 'y' => 56],
        ]],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSeeInOrder(['<span class="spot__no">01</span>', '<span class="spot__no">02</span>', 'id="cluster"', '<span class="spot__no">01</span>'], false)
        ->assertDontSee('<span class="spot__no">06</span>', false)
        ->assertDontSee('<span class="spot__no">09</span>', false);
});

test('a masterplan or cluster image from the CMS replaces the sample orbit frames, without tracks or the teaser video', function () {
    $masterplan = app(UploadMedia::class)->handle(UploadedFile::fake()->image('masterplan.jpg', 1600, 900), []);
    $cluster = app(UploadMedia::class)->handle(UploadedFile::fake()->image('cluster.jpg', 1200, 800), []);
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'image' => $masterplan->id, 'points' => [
            ['number' => '01', 'name' => 'West Lakeside', 'image' => null, 'x' => 50, 'y' => 52],
        ]],
        'cluster' => ['title' => 'Cluster', 'image' => $cluster->id, 'points' => [
            ['number' => '01', 'name' => 'Lakeview Units', 'description' => null, 'image' => null, 'x' => 45, 'y' => 56],
        ]],
    ]);

    $html = $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('data-still="'.$masterplan->url('large').'"', false)
        ->assertSee('data-still="'.$cluster->url('large').'"', false)
        ->assertDontSee('data-base=', false)
        ->assertDontSee('data-tracks=', false)
        ->assertDontSee('media/hero/teaser.mp4', false)
        ->assertSee('data-spot-open="masterplan-1"', false)
        ->assertSee('data-spot-open="cluster-1"', false)
        ->getContent();

    preg_match('/data-spots="([^"]+)"/', $html, $match);
    expect(json_decode(html_entity_decode($match[1]), true)['masterplan-1']['point'])->toBe([50, 52]);
});

test('the cluster is the homepage Cluster scene with the CMS points that have a position as hotspots', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'cluster' => ['title' => 'Cluster', 'points' => [
            ['number' => '01', 'name' => 'Lakeview Units', 'description' => 'Lake views.', 'image' => null, 'x' => 45, 'y' => 56],
            ['number' => '06', 'name' => 'Lakefront Pods', 'description' => null, 'image' => null],
        ]],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('data-base="'.url('media/scroll/kawasan').'/"', false)
        ->assertDontSee('data-still=', false)
        ->assertDontSee('scene--project', false)
        ->assertSee('data-spot-open="cluster-1"', false)
        // Titik tanpa posisi
        ->assertDontSee('data-spot-open="cluster-2"', false)
        ->assertDontSee('Lakefront Pods');
});

test('the location shows only the map, without spots or area figures', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'location' => [
            'title' => 'Location',
            'maps' => [projectImage('map.png')],
            'pins' => [['name' => 'West Lakeside', 'x' => 41, 'y' => 40], ['name' => 'Unplaced', 'x' => null, 'y' => 10]],
            'stats' => [['value' => '500K+', 'label' => 'Population in BSD City']],
        ],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('<div class="pj-loc__map is-main">', false)
        ->assertDontSee('aria-label="Perbesar peta"', false)
        ->assertDontSee('pj-loc__pin', false)
        ->assertDontSee('West Lakeside')
        ->assertDontSee('500K+');
});

test('a project page shows each section with content and skips the empty ones', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $type->update(['data' => [...$type->data, 'dimensions' => '4,5 x 10 m', 'lt' => 45, 'lb' => 93, 'floors' => 2]]);

    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'A New Landmark by the Lake', 'description' => 'By the lake in BSD City.', 'media' => [projectImage('hero.jpg')]],
        'masterplan' => ['title' => 'Masterplan', 'description' => 'Around the district.', 'points' => [
            ['number' => '01', 'name' => 'West Lakeside', 'image' => projectImage('point.jpg')],
            ['number' => '05', 'name' => 'Office & Hotel', 'image' => null],
        ]],
        'cluster' => ['title' => 'Cluster', 'points' => [
            ['number' => '01', 'name' => 'Lakeview Units', 'description' => 'Lake views.', 'image' => projectImage('cluster.jpg')],
            ['number' => '06', 'name' => 'Lakefront Pods', 'description' => null, 'image' => null],
        ]],
        'facilities' => ['title' => 'Facilities', 'items' => [
            ['name' => 'Lakeside Social Deck', 'image' => projectImage('deck.jpg')],
        ]],
        'types' => [
            'title' => 'Type',
            'units' => [$type->entry_id],
        ],
        'availability' => ['title' => 'Unit Availability', 'siteplan' => projectImage('siteplan.jpg')],
        'whatsapp' => ['contacts' => []],
    ]);
    // Slug proyek URL
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id]]);
    $a1 = publishUnit('A-1', ['project' => $project->entry_id, 'sale_status' => 'sold']);
    publishUnit('A-2', ['project' => $project->entry_id, 'sale_status' => 'available']);
    $other = publishProject($this->projects, ['whatsapp' => ['contacts' => []]], 'lain');
    $z9 = publishUnit('Z-9', ['project' => $other->entry_id, 'sale_status' => 'reserved']);
    UnitPoint::factory()->create(['project_id' => $project->entry_id, 'unit_id' => $a1->entry_id, 'x' => 5.97, 'y' => 66]);
    UnitPoint::factory()->create(['project_id' => $other->entry_id, 'unit_id' => $z9->entry_id, 'x' => 10, 'y' => 10]);

    $response = $this->get('/projects/westlake')->assertOk();

    $response
        // Hero proyek
        ->assertSeeInOrder(['<h1 class="hero__title" id="hero-title">', '<span class="word-in" style="--i: 0">A</span>', '>Landmark</span>', '>Lake</span>', '</h1>'], false)
        ->assertDontSee('class="hero__lead"', false)
        ->assertDontSee('class="hero__rule"', false)
        ->assertSee('data-hero-slides', false)
        ->assertDontSee('Play Full Video')
        ->assertSee('scene scene--masterplan', false)
        // Tanpa hotspot contoh
        ->assertDontSee('cluster-plaza', false)
        ->assertDontSee('Lakefront Pods')
        ->assertSee('<section id="facility" class="fac fac--split"', false)
        ->assertSeeInOrder(['<section id="type" class="types types--project"', 'data-card-cursor="zoom"', 'aria-labelledby="type-title"'], false)
        ->assertSee('href="'.url('/westlake/tipe/tipe-1').'"', false)
        ->assertDontSee('data-sheet=', false)
        ->assertSee('Lakeside Social Deck')
        ->assertSee($type->title)
        ->assertSee('4,5 x 10 m')
        ->assertSee('93 m²')
        // Titik status unit
        ->assertSee('<section id="unit" class="units"', false)
        ->assertSee('style="left: 5.97%; top: 66%"', false)
        ->assertSee('title="A-1 · Terjual"', false)
        ->assertDontSee('title="A-2', false)
        ->assertDontSee('title="Z-9', false)
        ->assertDontSee('id="location"', false)
        ->assertDontSee('href="#location"', false);

    $html = $response->getContent();
    expect(substr_count($html, 'class="ov is-info pj-sheet"'))->toBe(0)
        ->and(substr_count($html, 'class="roll-host"'))->toBe(5);
});

test('the hero slides through every image and video of its media', function () {
    $video = app(UploadMedia::class)->handle(UploadedFile::fake()->create('clip.mp4', 200, 'video/mp4'), [])->id;
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake', 'media' => [projectImage('one.jpg'), $video, projectImage('two.jpg')]],
    ]);

    $html = $this->get('/projects/westlake')->assertOk()->getContent();

    expect(preg_match_all('/class="hero__slide[ "]/', $html))->toBe(3)
        ->and(substr_count($html, '<video class="hero__media"'))->toBe(1)
        ->and(preg_match_all('/<img\s+class="hero__media"/', $html))->toBe(2);
});

test('the 360° section sits above Type as a contained section with pill tabs, spinning, still and shared tabs, without WebRotate', function () {
    $frames = collect(['frame_10.jpg', 'frame_2.jpg', 'frame_1.jpg'])->map(fn (string $name): int => projectImage($name))->all();
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'turntable' => ['title' => 'Explore the unit', 'tabs' => [
            ['name' => 'Fasad', 'description' => 'Tampak depan.', 'images' => $frames, 'frame' => null],
            ['name' => 'Lantai 1', 'description' => 'Denah aksonometri.', 'images' => [projectImage('floor.jpg')], 'frame' => null],
            ['name' => 'Lantai 2', 'description' => 'Pakai gambar Fasad.', 'images' => [], 'frame' => 2],
        ]],
        'types' => ['title' => 'Type', 'hero_image' => projectImage('cutaway.jpg')],
    ]);

    $html = $this->get('/projects/westlake')->assertOk()
        ->assertSeeInOrder(['id="view-360"', 'class="tph tph--section"', '<h2 class="pj-title display" id="view-360-title">Explore the unit</h2>', 'id="type"'], false)
        ->assertSee('data-spin="drag"', false)
        ->assertDontSee('scene--project', false)
        ->assertSee('href="#view-360"', false)
        ->assertSeeInOrder(['data-spin-tab="0"', 'Fasad', 'data-spin-tab="1"', 'Lantai 1', 'data-spin-tab="2"', 'Lantai 2'], false)
        ->assertSee('<strong>Fasad.</strong> Tampak depan.</p>', false)
        ->assertSee('data-spin-step="1" aria-label="Putar ke kanan"', false)
        ->assertDontSee('data-turntable', false)
        ->assertDontSee('wr360', false)
        ->getContent();

    preg_match('/data-tabs="([^"]+)"/', $html, $match);
    $tabs = json_decode(html_entity_decode($match[1]), true);
    $names = fn (array $urls): array => array_map(fn (string $url): string => preg_replace('/.*-(frame-\d+)\.jpg.*/', '$1', $url), $urls);
    expect($tabs)->toHaveCount(3)
        ->and($names($tabs[0]['frames']))->toBe(['frame-1', 'frame-2', 'frame-10'])
        ->and($tabs[1]['frames'])->toHaveCount(1)
        // Cadangan gambar Fasad
        ->and($tabs[2]['frames'])->toBe($tabs[0]['frames'])
        // Sudut dibagi rata
        ->and([$tabs[0]['frame'], $tabs[1]['frame'], $tabs[2]['frame']])->toBe([0, 0, 1])
        ->and($tabs[0])->not->toHaveKey('config');
});

test('360° tabs that hold the same images open at evenly spread angles of one turn', function () {
    $frames = collect(['frame_1.jpg', 'frame_2.jpg', 'frame_3.jpg', 'frame_4.jpg', 'frame_5.jpg', 'frame_6.jpg'])->map(fn (string $name): int => projectImage($name))->all();
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'turntable' => ['title' => 'Explore the unit', 'tabs' => [
            ['name' => 'Depan', 'description' => '', 'images' => $frames],
            ['name' => 'Samping', 'description' => '', 'images' => $frames],
            ['name' => 'Belakang', 'description' => '', 'images' => $frames],
        ]],
    ]);

    $html = $this->get('/projects/westlake')->assertOk()->getContent();

    preg_match('/data-tabs="([^"]+)"/', $html, $match);
    $tabs = json_decode(html_entity_decode($match[1]), true);
    expect(array_column($tabs, 'frame'))->toBe([0, 2, 4])
        ->and($tabs[1]['frames'])->toBe($tabs[0]['frames']);
});

test('the Type cutaway image sits inside the section, above the title', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['title' => 'Type', 'hero_image' => projectImage('cutaway.jpg')],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSeeInOrder(['<section id="type" class="types types--project"', '<div class="types__top">', 'class="pj-band"', 'id="type-title"'], false);
});

test('an active Global Style sets the project\'s fonts and colours over the homepage tokens', function () {
    $style = [
        'active' => true,
        'palette' => ['color_1' => '#1F4D3A', 'color_4' => '#F5EFE3'],
        'fonts' => ['heading' => projectFont('heading.woff2'), 'description' => projectFont('body.ttf')],
        'marker' => ['type' => 'shape', 'shape' => 'diamond', 'color' => '#C9A227'],
        'corner' => ['style' => 'rounded', 'size' => 6],
    ];
    publishProject($this->projects, ['global_style' => $style, 'hero' => ['heading' => 'Westlake']]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee("@font-face{font-family:'project-heading'", false)
        ->assertSee("format('woff2')", false)
        ->assertSee("format('truetype')", false)
        ->assertSee("--display:'project-heading', 'DM Sans Variable'", false)
        ->assertSee("--sans:'project-description', 'DM Sans Variable'", false)
        ->assertDontSee('--button:', false)
        ->assertSee('--accent:#1f4d3a;--paper:#f5efe3;', false)
        ->assertDontSee('--ink:', false)
        ->assertSee('--radius:6px;', false)
        ->assertDontSee('--marker:', false); // Pin selalu putih
});

test('a Google Font embed sets its role\'s font over an uploaded file and loads it first', function () {
    $embed = "<style>\n@import url('https://fonts.googleapis.com/css2?family=Nunito+Sans:ital,opsz,wght@0,6..12,200..1000&family=Roboto:wght@100..900&display=swap');\n</style>";
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'active' => true, 'fonts' => [
            'heading' => projectFont('heading.woff2'),
            'description' => projectFont('body.ttf'),
            'heading_embed' => $embed,
        ]],
        'hero' => ['heading' => 'Westlake'],
    ]);

    $html = $this->get('/projects/westlake')->assertOk()->getContent();
    $css = substr($html, strpos($html, '@import'));

    expect($css)->toStartWith('@import url("https://fonts.googleapis.com/css2?family=Nunito+Sans:ital,opsz,wght@0,6..12,200..1000&family=Roboto:wght@100..900&display=swap");')
        ->and($html)->toContain('--display:"Nunito Sans", \'DM Sans Variable\'')
        ->and($html)->not->toContain("font-family:'project-heading'")
        ->and($html)->toContain("--sans:'project-description', 'DM Sans Variable'");
});

test('a Google Font embed ignores code that is not a fonts.googleapis.com link', function () {
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'active' => true, 'fonts' => [
            'heading_embed' => "@import url('https://evil.example/x.css'); </style><script>alert(1)</script>",
            'button_embed' => '<link href="https://fonts.googleapis.com/css2?family=Bad%22Name&display=swap" rel="stylesheet">',
        ]],
        'hero' => ['heading' => 'Westlake'],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertDontSee('evil.example', false)
        ->assertDontSee('<script>alert(1)', false)
        ->assertDontSee('@import', false)
        ->assertDontSee('--display:', false)
        ->assertDontSee('--button:', false);
});

test('a chamfer Global Style cuts cards, images and the logo at most 24px and leaves buttons square', function () {
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'active' => true, 'corner' => ['style' => 'chamfer', 'size' => 40]],
        'hero' => ['heading' => 'Westlake'],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('--frame-clip:polygon(24px 0, calc(100% - 24px) 0,', false)
        ->assertSee('--logo-clip:polygon(0 0, 100% 0, 100% calc(100% - 24px),', false)
        ->assertSee('--chamfer:24px;', false)
        ->assertSee('--radius:0px;', false);
});

test('a rounded Global Style of 0px writes a zero radius so the logo and pin labels lose their default rounding', function () {
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'active' => true, 'corner' => ['style' => 'rounded', 'size' => 0]],
        'hero' => ['heading' => 'Westlake'],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('--radius:0px;', false)
        ->assertDontSee('--frame-clip:', false);
});

test('a project page uses the project logo as its browser icon while the Global Style is active', function () {
    $logo = projectImage('logo.png');
    publishProject($this->projects, ['global_style' => [...inactiveStyle(), 'active' => true, 'logo' => $logo], 'hero' => ['heading' => 'Westlake']]);
    publishProject($this->projects, ['global_style' => [...inactiveStyle(), 'logo' => $logo], 'hero' => ['heading' => 'Westlake']], 'off');

    $url = Media::query()->findOrFail($logo)->url();
    $this->get('/projects/westlake')->assertOk()->assertSee('<link rel="icon" href="'.$url.'" type="image/png" />', false);
    $this->get('/projects/off')->assertOk()->assertDontSee('<link rel="icon" href="'.$url.'"', false);
});

test('an inactive Global Style leaves the homepage look', function () {
    publishProject($this->projects, [
        'global_style' => [...inactiveStyle(), 'palette' => ['color_1' => '#1F4D3A'], 'fonts' => ['heading' => projectFont('heading.woff2')]],
        'hero' => ['heading' => 'Westlake'],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertDontSee('@font-face', false)
        ->assertDontSee('--accent:#1f4d3a', false)
        ->assertSee('masterpiece-logo.png', false);
});

test('the WhatsApp button shows only with contacts', function () {
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake'], 'whatsapp' => ['contacts' => []]]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertDontSee('data-wa', false)
        ->assertDontSee('wa.me');

    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake'], 'whatsapp' => [
        'label' => 'Chat with us',
        'show_button' => true,
        'contacts' => [['title' => 'Marketing', 'number' => '6281234567890', 'message' => 'Halo, saya tertarik']],
    ]], 'westlake-wa');

    $this->get('/projects/westlake-wa')
        ->assertOk()
        ->assertSee('Chat with us')
        ->assertSee('https://wa.me/6281234567890?text=Halo%2C%20saya%20tertarik', false);
});

test('a project\'s type page has the project\'s logo, a button back to the project and lists the other types', function () {
    $types = EntryTranslation::query()->whereIn('slug', ['tipe-1', 'tipe-2'])->get()->keyBy('slug');
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['title' => 'Type', 'others_title' => 'Tipe lainnya di Westlake', 'units' => [$types['tipe-1']->entry_id, $types['tipe-2']->entry_id]],
        'whatsapp' => ['contacts' => [['title' => 'Marketing', 'number' => '6281234567890']]],
    ]);
    foreach ($types as $type) {
        $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id]]);
    }

    $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSee('<header class="hd hd--type">', false)
        ->assertDontSee('hd__nav', false)
        ->assertSee('<a class="hd__mark" href="'.url('/projects/westlake').'" aria-label="Westlake, halaman proyek">', false)
        // Kembali kanan judul
        ->assertSeeInOrder(['</header>', '<div class="wrap tph__head">', 'id="type-name"', '<a class="hd__back tp-back" href="'.url('/projects/westlake').'#type-title">'], false)
        // Kembali di header menempel
        ->assertSee('<a class="hd__back tp-back hd__back--stuck" href="'.url('/projects/westlake').'#type-title">', false)
        // Tanpa huruf bergulir
        ->assertSee('<span class="tp-back__label">Kembali <span class="hd__btn-more">ke Westlake</span></span>', false)
        ->assertDontSee('btn hd__btn', false)
        ->assertDontSee('Lihat Proyek')
        ->assertSee('<h1 class="display tph__name" id="type-name"><span class="word-in" style="--i: 0">', false)
        ->assertDontSee('tph__tabs', false)
        ->assertDontSee('data-turntable', false)
        ->assertSee('<section id="tipe-lain" class="types types--project"', false)
        ->assertSee('Tipe lainnya di Westlake')
        ->assertSee('href="'.url('/westlake/tipe/tipe-2').'"', false)
        ->assertSee('data-wa', false);
});

test('a project lists its chosen types in the Types collection order, not the order they were picked', function () {
    $types = EntryTranslation::query()->whereIn('slug', ['tipe-1', 'tipe-2', 'tipe-3'])->get()->keyBy('slug');
    // Urutan panah CMS
    foreach (['tipe-3' => 1, 'tipe-1' => 2, 'tipe-2' => 3] as $slug => $order) {
        $types[$slug]->entry->update(['sort_order' => $order]);
    }
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['title' => 'Type', 'units' => [$types['tipe-1']->entry_id, $types['tipe-2']->entry_id, $types['tipe-3']->entry_id]],
    ]);
    foreach ($types as $type) {
        $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id]]);
    }

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSeeInOrder([url('/westlake/tipe/tipe-3'), url('/westlake/tipe/tipe-1'), url('/westlake/tipe/tipe-2')], false);

    // Urutan tipe sama
    $this->get('/westlake/tipe/tipe-2')
        ->assertOk()
        ->assertSeeInOrder(['id="tipe-lain"', url('/westlake/tipe/tipe-3'), url('/westlake/tipe/tipe-1')], false);
});

test('a type card on the project page shows every Data ringkasan lain row, with no limit, and skips hidden rows', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['title' => 'Type', 'units' => [$type->entry_id]],
    ]);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'summary_extra' => [
        ['label' => 'Carport', 'value' => '2 mobil'],
        ['label' => 'Daya', 'value' => '3500 VA'],
        ['label' => 'Air', 'value' => 'PDAM'],
        ['label' => 'Rahasia', 'value' => 'x', '_hidden' => true],
    ]]]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSeeInOrder(['<dl class="card__specs">', '<dt>Carport</dt><dd>2 mobil</dd>', '<dt>Daya</dt><dd>3500 VA</dd>', '<dt>Air</dt><dd>PDAM</dd>', '</dl>'], false)
        ->assertDontSee('<dt>Rahasia</dt>', false);
});

test('a project\'s type page shows the project\'s 360° tabs beside the type sheet', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $frames = collect(['frame_1.jpg', 'frame_2.jpg'])->map(fn (string $name): int => projectImage($name))->all();
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'turntable' => ['title' => 'Explore the unit', 'tabs' => [
            ['name' => 'Fasad', 'description' => 'Tampak depan.', 'images' => $frames, 'frame' => null],
            ['name' => 'Lantai 1', 'description' => 'Area usaha.', 'images' => [projectImage('floor.jpg')], 'frame' => null],
        ]],
    ]);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id]]);

    $html = $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSee('<h1 class="display tph__name" id="type-name"><span class="word-in" style="--i: 0">', false)
        // Tanpa label tab
        ->assertDontSee('tps__part', false)
        // Tab hanya nama
        ->assertSeeInOrder(['class="tph__tabs tps__tab-row"', 'data-spin-tab="0">Fasad</button>', 'data-spin-tab="1">Lantai 1</button>', '</ul>', '<p class="tps__tab-text" id="type-360-text" aria-live="polite" data-spin-text>Tampak depan.</p>'], false)
        ->assertDontSee('tph__desc', false)
        // Tanpa sticky gulir
        ->assertSee('class="tps tps--spin"', false)
        ->assertSee('data-spin="drag"', false)
        ->assertDontSee('data-spin="scroll"', false)
        ->assertDontSee('tps__pin', false)
        ->assertDontSee('data-spin-pin', false)
        ->assertSee('data-spin-step="-1" aria-label="Putar ke kiri"', false)
        ->assertSee('data-spin-step="1" aria-label="Putar ke kanan"', false)
        ->assertDontSee('tps__no', false)
        ->assertSee('aria-pressed="true"', false)
        ->getContent();

    preg_match('/data-tabs="([^"]+)"/', $html, $match);
    $parts = json_decode(html_entity_decode($match[1]), true);

    expect($parts)->toHaveCount(2)
        ->and(array_column($parts, 'text'))->toBe(['Tampak depan.', 'Area usaha.'])
        ->and($html)->not->toContain('data-turntable')
        ->and($html)->not->toContain('wr360');
});

test('a type page\'s 360° section holds the viewer, tabs and tab text, unit label, size and facts; the rest sits below it', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'turntable' => ['title' => 'Explore the unit', 'tabs' => [
            ['name' => 'Fasad', 'description' => 'Tampak depan.', 'images' => [projectImage('frame_1.jpg'), projectImage('frame_2.jpg')]],
            ['name' => 'Lantai 1', 'description' => 'Area usaha.', 'images' => [projectImage('floor.jpg')]],
        ]],
    ]);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'label' => 'Ruko Hook', 'dimensions' => '4,5 x 10 m', 'summary_extra' => [['label' => 'Carport', 'value' => '1']]]]);

    $html = $this->get('/westlake/tipe/tipe-1')->assertOk()->getContent();
    $viewer = substr($html, strpos($html, 'data-spin="drag"'), strpos($html, '</section>', strpos($html, 'data-spin="drag"')) - strpos($html, 'data-spin="drag"'));

    expect($viewer)->toContain('data-spin-tab="1"')
        ->and($viewer)->toContain('data-spin-text>Tampak depan.</p>')
        ->and($viewer)->not->toContain('tps__intro')
        // Ringkasan di 360°
        ->and($viewer)->toContain('<dt>Carport</dt>')
        // Denah kanan 360°
        ->and($viewer)->toContain('class="tps__plans"')
        ->and($html)->not->toContain('<section class="tpd"')
        ->and(substr_count($html, 'class="tps__facts"'))->toBe(1);
    $this->get('/westlake/tipe/tipe-1')
        // Label ruko 360
        ->assertSeeInOrder(['data-spin="drag"', 'class="tph__tabs tps__tab-row"', 'Tampak depan.</p>', '<div class="tps__meta">', '<p class="eyebrow tps__label">Ruko Hook</p>', '<p class="display tps__size">4,5 x 10 m</p>'], false)
        // Tanpa section keterangan
        ->assertDontSee('tps--about', false);
    expect(substr_count($html, 'tps__label'))->toBe(1)
        ->and(substr_count($html, 'tps__size'))->toBe(1);
});

test('a project\'s type page no longer shows a description or its mark, even with old data', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'intro' => '<p>Ruko di tepi danau.</p>']]);

    $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertDontSee('tps__mark', false)
        ->assertDontSee('tps__intro', false)
        ->assertDontSee('Ruko di tepi danau.');
});

test('a type with its own 360° tabs shows them on its page instead of the project\'s', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'turntable' => ['title' => 'Explore the unit', 'tabs' => [
            ['name' => 'Fasad proyek', 'description' => 'Milik proyek.', 'images' => [projectImage('project.jpg')]],
        ]],
    ]);
    $own = collect(['type_1.jpg', 'type_2.jpg', 'type_3.jpg'])->map(fn (string $name): int => projectImage($name))->all();
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'turntable' => ['tabs' => [
        ['name' => 'Depan', 'description' => 'Fasad tipe ini.', 'images' => $own],
        ['name' => 'Denah', 'description' => '', 'images' => [projectImage('denah.jpg')]],
    ]]]]);

    $html = $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSeeInOrder(['data-spin-tab="0"', 'Depan', 'data-spin-tab="1"', 'Denah'], false)
        ->assertDontSee('Fasad proyek')
        ->getContent();

    preg_match('/data-tabs="([^"]+)"/', $html, $match);
    $parts = json_decode(html_entity_decode($match[1]), true);
    expect(array_map('count', array_column($parts, 'frames')))->toBe([3, 1]);
});

test('a type tab\'s own floor plan shows in the 360° column for that tab, and tabs without one fall back to the type\'s floor plans', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);
    $plan = app(UploadMedia::class)->handle(UploadedFile::fake()->image('denah-lantai-1.jpg', 40, 30), []);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'turntable' => ['tabs' => [
        ['name' => 'Fasad', 'description' => '', 'images' => [projectImage('fasad.jpg')]],
        ['name' => 'Lantai 1', 'description' => '', 'images' => [projectImage('lantai-1.jpg')], 'floor_plan' => $plan->id],
    ]]]]);

    $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        // Cadangan denah tipe
        ->assertSeeInOrder(['data-spin-plans', 'data-spin-plan="1" hidden', 'src="'.$plan->url().'"', 'alt="Denah Lantai 1"', 'data-spin-plan-rest'], false)
        ->assertDontSee('data-spin-plan="0"', false)
        ->assertDontSee('data-spin-plan-rest hidden', false);
});

test('a type whose first 360° tab has a floor plan shows it first and hides the type\'s floor plans', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);
    $plan = app(UploadMedia::class)->handle(UploadedFile::fake()->image('denah-fasad.jpg', 40, 30), []);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'turntable' => ['tabs' => [
        ['name' => 'Fasad', 'description' => '', 'images' => [projectImage('fasad.jpg')], 'floor_plan' => $plan->id],
    ]]]]);

    $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSeeInOrder(['data-spin-plan="0"', 'src="'.$plan->url().'"', 'data-spin-plan-rest hidden'], false)
        ->assertDontSee('data-spin-plan="0" hidden', false);
});

test('a type tab\'s zoom image goes to the 360° tabs as the original file and adds the indicator, zoom layer and detail panel', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);
    $zoom = app(UploadMedia::class)->handle(UploadedFile::fake()->image('lantai-1.jpg', 3000, 2000), []);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'turntable' => ['tabs' => [
        ['name' => 'Fasad', 'description' => 'Tampak depan.', 'images' => [projectImage('type_1.jpg'), projectImage('type_2.jpg')]],
        ['name' => 'Lantai 1', 'description' => 'Area usaha.', 'images' => [], 'zoom_image' => $zoom->id],
    ]]]]);

    $html = $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSeeInOrder(['data-spin-canvas', 'data-spin-zoom', 'data-spin-spot', 'data-spin-tabs', 'data-spin-detail data-spin-keep hidden', 'data-spin-detail-text', 'class="tps__actions"', 'Galeri', '<button class="btn tps__back" type="button" data-spin-back hidden>', 'Kembali'], false)
        ->getContent();
    // Indikator zoom tersembunyi
    expect($html)->toMatch('/aria-label="Lihat Fasad" data-spin-spot\s+hidden/');
    preg_match('/data-tabs="([^"]+)"/', $html, $match);
    $parts = json_decode(html_entity_decode($match[1]), true);

    // File asli
    expect(array_column($parts, 'zoom'))->toBe([null, $zoom->url()]);
});

test('a type tab\'s X/Y places its indicator and zoom target, and a tab without both stays centred', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);
    $zoom = app(UploadMedia::class)->handle(UploadedFile::fake()->image('lantai-1.jpg', 300, 200), []);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'turntable' => ['tabs' => [
        ['name' => 'Fasad', 'images' => [projectImage('type_1.jpg'), projectImage('type_2.jpg')], 'zoom_image' => $zoom->id, 'x' => 30, 'y' => 72.5],
        ['name' => 'Lantai 1', 'images' => [], 'zoom_image' => $zoom->id, 'x' => 40],
    ]]]]);

    $html = $this->get('/westlake/tipe/tipe-1')->assertOk()->getContent();
    // Posisi awal gambar
    expect($html)->toContain('--spot-x: 30%; --spot-y: 72.5%');
    preg_match('/data-tabs="([^"]+)"/', $html, $match);
    $parts = json_decode(html_entity_decode($match[1]), true);

    expect(array_map(fn (array $part): array => [$part['x'], $part['y']], $parts))->toEqual([[30, 72.5], [50, 50]]);
});

test('a type page without zoom images has no tab indicator or detail panel', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'turntable' => ['tabs' => [
        ['name' => 'Fasad', 'description' => 'Tampak depan.', 'images' => [projectImage('type_1.jpg'), projectImage('type_2.jpg')]],
    ]]]]);

    $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSee('data-spin="drag"', false)
        ->assertDontSee('data-spin-spot', false)
        ->assertDontSee('data-spin-zoom', false)
        ->assertDontSee('data-spin-detail', false);
});

test('the logo on a project page reloads that project page', function () {
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('<a class="hd__mark" href="'.url('/projects/westlake').'" aria-label="Westlake, muat ulang halaman proyek">', false);
});

test('the project header menu uses each section title from the CMS, or the default label without one', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Rencana Induk', 'points' => [['number' => '01', 'name' => 'West Lakeside', 'image' => null]]],
        'turntable' => ['title' => '', 'tabs' => [['name' => 'Fasad', 'description' => '', 'images' => [projectImage('frame_1.jpg')], 'frame' => null]]],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSeeInOrder(['class="hd__nav"', 'href="#masterplan"', 'Rencana Induk', 'href="#view-360"', '360°'], false)
        ->assertDontSee('>Masterplan</a>', false);
});

test('a project page takes its meta description from the home card description', function () {
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake'], 'card' => ['description' => 'Ruko tepi danau di BSD City.']]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('<meta name="description" content="Ruko tepi danau di BSD City." />', false);
});

test('the project hero swaps the scroll cue for a play button that opens an uploaded video or a YouTube link', function () {
    $video = app(UploadMedia::class)->handle(UploadedFile::fake()->createWithContent('film.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom"), []);
    $video->update(['mime_type' => 'video/mp4']); // Seperti mp4 asli
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake', 'video_file' => $video->id, 'video_url' => 'https://youtu.be/dQw4w9WgXcQ']]);
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']], 'tube');
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake', 'video_url' => 'https://evil.example/watch?v=dQw4w9WgXcQ']], 'none');

    // Upload diutamakan
    $this->get('/projects/westlake')->assertOk()
        ->assertSee('class="btn btn--light hero__play" type="button" data-open="video"', false)
        ->assertSee(e(json_encode(['src' => $video->url(), 'title' => 'Westlake'])).'" data-framed>', false)
        ->assertDontSee('hero__cue', false);

    $this->get('/projects/tube')->assertOk()
        ->assertSee('data-open="iframe"', false)
        ->assertSee(e(json_encode(['src' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', 'title' => 'Westlake'])), false);

    // Non-YouTube: petunjuk gulir
    $this->get('/projects/none')->assertOk()
        ->assertDontSee('hero__play', false)
        ->assertSee('<p class="hero__cue" aria-hidden="true">Gulir ke bawah</p>', false);
});

test('the project hero places its content where the CMS says and falls back to the split layout', function () {
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake', 'align' => 'top-center']]);
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake']], 'odd');

    $this->get('/projects/westlake')->assertOk()->assertSee('<section class="hero hero--placed hero--y-top hero--x-center"', false);
    $this->get('/projects/odd')->assertOk()->assertSee('<section class="hero"', false)->assertDontSee('hero--placed', false);
});

test('the unit availability shows reserved and sold units with their colours and counts', function () {
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'availability' => ['title' => 'Ketersediaan Unit', 'siteplan' => projectImage('siteplan.jpg')],
    ]);
    foreach (['A-1' => 'reserved', 'A-2' => 'sold', 'A-3' => 'sold', 'A-4' => 'available'] as $code => $status) {
        $unit = publishUnit($code, ['project' => $project->entry_id, 'sale_status' => $status]);
        UnitPoint::factory()->create(['project_id' => $project->entry_id, 'unit_id' => $unit->entry_id, 'x' => 10, 'y' => 20]);
    }

    $html = $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('class="dot dot--reserved"', false)
        ->assertSee('title="A-1 · Dipesan"', false)
        ->assertSee('class="dot dot--sold"', false)
        ->assertSee('title="A-2 · Terjual"', false)
        ->getContent();

    // Jumlah per status
    $legend = preg_replace('/\s+/', ' ', $html);
    expect($legend)
        ->toContain('<span class="units__label">Tersedia</span> <span class="units__count display">1</span>')
        ->toContain('<span class="units__label">Dipesan</span> <span class="units__count display">1</span>')
        ->toContain('<span class="units__label">Terjual</span> <span class="units__count display">2</span>');
});

test('a masterplan point carries its original zoom image and a quick large version to show first', function () {
    $zoom = Media::query()->findOrFail(projectImage('zoom.jpg'));
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'points' => [
            ['name' => 'West Lakeside', 'image' => null, 'x' => 50, 'y' => 52, 'zoom_image' => $zoom->id],
            ['name' => 'JX Hometown', 'image' => null, 'x' => 30, 'y' => 40],
        ]],
    ]);

    $html = $this->get('/projects/westlake')->assertOk()->assertSee('data-scene-zoom', false)->getContent();

    preg_match('/data-spots="([^"]+)"/', $html, $match);
    $spots = json_decode(html_entity_decode($match[1]), true);
    expect($spots['masterplan-1']['zoom'])->toBe($zoom->url())
        ->and($spots['masterplan-1']['zoomFast'])->toBe($zoom->url('large'))
        ->and($spots['masterplan-2']['zoom'])->toBeNull()
        ->and($spots['masterplan-2']['zoomFast'])->toBeNull();
});

test('the masterplan opening shows up to four collage images with their labels, and none without them', function () {
    $rows = collect(['Balcony', 'Double Fasade', 'Plaza', 'Lake View', 'Extra'])
        ->map(fn (string $label): array => ['image' => projectImage(Str::slug($label).'.jpg'), 'label' => $label])
        ->all();
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'collage' => array_slice($rows, 0, 4), 'points' => [
            ['name' => 'West Lakeside', 'image' => null, 'x' => 50, 'y' => 52],
        ]],
    ]);

    $html = $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('class="mp mp--collage"', false)
        ->assertSeeInOrder(['<figcaption><span>Balcony</span></figcaption>', '<figcaption><span>Plaza</span></figcaption>', '<figcaption><span>Double Fasade</span></figcaption>', '<figcaption><span>Lake View</span></figcaption>'], false)
        ->assertDontSee('Extra')
        ->getContent();

    expect(substr_count($html, 'data-mp-tile '))->toBe(4)
        // Empat sudut
        ->and(preg_match_all('/data-mp-tile data-x="(-?1)" data-y="(-?1)"/', $html, $found))->toBe(4)
        ->and(array_map(null, $found[1], $found[2]))->toBe([['-1', '-1'], ['-1', '1'], ['1', '-1'], ['1', '1']]);

    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'masterplan' => ['title' => 'Masterplan', 'points' => [['name' => 'West Lakeside', 'image' => null, 'x' => 50, 'y' => 52]]],
    ], 'plain');

    $this->get('/projects/plain')
        ->assertOk()
        ->assertSee('class="mp"', false)
        ->assertDontSee('data-mp-tile', false);
});

test('a type card shows the first frame of the type\'s own 360° and falls back to its thumbnail without one', function () {
    $types = EntryTranslation::query()->whereIn('slug', ['tipe-1', 'tipe-2', 'tipe-3'])->get()->keyBy('slug');
    $facade = app(UploadMedia::class)->handle(UploadedFile::fake()->image('fasad-depan.jpg', 1600, 1200), []);
    $thumbnail = app(UploadMedia::class)->handle(UploadedFile::fake()->image('denah-kecil.jpg', 1200, 900), []);
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['title' => 'Type', 'units' => $types->pluck('entry_id')->all()],
    ]);
    // Thumbnail per tipe
    $types['tipe-1']->update(['data' => [...$types['tipe-1']->fresh()->data, 'project' => $project->entry_id, 'image' => $thumbnail->id, 'turntable' => ['tabs' => [
        ['name' => 'Fasad', 'images' => [$facade->id], 'frame' => null],
    ]]]]);
    $types['tipe-2']->update(['data' => [...$types['tipe-2']->fresh()->data, 'project' => $project->entry_id, 'image' => $thumbnail->id]]);
    $types['tipe-3']->update(['data' => [...$types['tipe-3']->fresh()->data, 'project' => $project->entry_id]]);

    $html = $this->get('/projects/westlake')->assertOk()->getContent();
    preg_match_all('/class="card__img">\s*<img src="([^"]+)"/', $html, $cards);

    expect($cards[1])->toHaveCount(3)
        ->and($cards[1][0])->toContain('fasad-depan')
        ->and($cards[1][1])->toContain('denah-kecil');

    // Tipe lain ikut
    $other = $this->get('/westlake/tipe/tipe-2')->assertOk()->getContent();
    preg_match_all('/class="card__img">\s*<img src="([^"]+)"/', $other, $others);

    expect($others[1][0] ?? '')->toContain('fasad-depan');
});

test('a project section keeps its default background when none is chosen', function () {
    publishProject($this->projects, ['global_style' => inactiveStyle(), 'hero' => ['heading' => 'Westlake'], 'location' => ['title' => 'Lokasi']]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('<section id="location" class="pj-loc"', false)
        ->assertDontSee('has-sec-bg', false);
});

test('a project section background color from the CMS applies to that section only', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'location' => ['title' => 'Lokasi', 'background' => ['type' => 'color', 'color' => '#F3EFE6']],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('<section id="location" class="pj-loc has-sec-bg"', false)
        ->assertSee('style="--sec-bg:#f3efe6"', false)
        ->assertSee('<body class="is-project"', false);
});

test('a project section background image from the CMS covers that section', function () {
    $image = app(UploadMedia::class)->handle(UploadedFile::fake()->image('latar.jpg', 1600, 900), []);
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'location' => ['title' => 'Lokasi', 'background' => ['type' => 'image', 'image' => $image->id]],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSee('class="pj-loc has-sec-bg"', false)
        ->assertSee('--sec-bg-image:url(', false);
});

test('a project section background without a valid color or image stays default', function () {
    publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'location' => ['title' => 'Lokasi', 'background' => ['type' => 'image', 'color' => '#F3EFE6']],
    ]);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertDontSee('has-sec-bg', false);
});

test('an old page background moves into the white sections and the field is removed', function () {
    $entry = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['background' => ['type' => 'color', 'color' => '#000000']],
    ]);
    DB::table('sunrice_entry_translations')->where('id', $entry->id)->update(['data' => json_encode([...$entry->data, 'page_background' => ['type' => 'color', 'color' => '#F3EFE6']])]);

    (require database_path('migrations/2026_11_20_085656_move_page_background_to_sections.php'))->up();

    $data = json_decode(DB::table('sunrice_entry_translations')->where('id', $entry->id)->value('data'), true);
    $fields = collect(Blueprint::query()->where('handle', 'project')->firstOrFail()->fields);
    expect($data)->not->toHaveKey('page_background')
        ->and($data['location']['background'])->toBe(['type' => 'color', 'color' => '#F3EFE6'])
        ->and($data['facilities']['background'])->toBe(['type' => 'color', 'color' => '#F3EFE6'])
        // Isian section tetap
        ->and($data['types']['background'])->toBe(['type' => 'color', 'color' => '#000000'])
        ->and($data['availability']['background']['type'] ?? 'default')->toBe('default')
        ->and($fields->pluck('handle'))->not->toContain('page_background')
        ->and(array_column($fields->firstWhere('handle', 'availability')['fields'], 'handle'))->toContain('background');
});

test('tab 360 proyek berpindah lewat gambar transisi', function () {
    $frames = fn (string $name): array => [projectImage("{$name}-2.png"), projectImage("{$name}-1.png")];
    publishProject($this->projects, [
        'hero' => ['media' => [projectImage('slide.png')]],
        'turntable' => [
            'tabs' => [['name' => 'Fasad', 'description' => 'Tampak depan.'], ['name' => 'Taman'], ['name' => 'Kolam']],
            'moves' => [
                ['from' => 'A', 'to' => 'B', 'images' => $frames('ab')],
                ['from' => 'A', 'to' => 'C', 'images' => $frames('ac')],
                ['from' => 'B', 'to' => 'C', 'images' => $frames('bc')],
            ],
        ],
    ]);

    $html = $this->get('/projects/westlake')->assertOk()
        ->assertSee('data-hero-slides', false)
        ->assertSeeInOrder(['id="view-360"', 'data-spin-tab="0"', 'Fasad', 'data-spin-tab="2"', 'Kolam', 'data-view-canvas'], false)
        ->assertDontSee('data-spin="drag"', false)
        ->getContent();
    preg_match('/data-view-moves="([^"]+)"/', $html, $match);
    $data = json_decode(html_entity_decode($match[1]), true);
    expect($data['moves'])->toHaveCount(3)
        ->and($data['moves'][2])->toMatchArray(['from' => 1, 'to' => 2])
        ->and($data['moves'][0]['frames'][0])->toContain('ab-1')
        ->and($data['views'][2])->toContain('ac-2');
});

test('tab 360 tanpa transisi lengkap tetap memakai gambar tab', function () {
    publishProject($this->projects, ['turntable' => [
        'tabs' => [['name' => 'Fasad', 'images' => [projectImage('fasad.png')]], ['name' => 'Taman']],
        'moves' => [['from' => 'A', 'to' => 'C', 'images' => [projectImage('a.png'), projectImage('b.png')]]],
    ]]);

    $this->get('/projects/westlake')->assertOk()
        ->assertSee('data-spin="drag"', false)
        ->assertDontSee('data-view-moves', false);
});

test('field sudut hero pindah ke 360 proyek', function () {
    (require database_path('migrations/2026_12_17_060000_add_dome_levels_and_hero_views.php'))->up();
    (require database_path('migrations/2026_12_17_120000_move_hero_views_to_turntable.php'))->up();

    $fields = collect(Blueprint::query()->where('handle', 'project')->firstOrFail()->fields);
    expect(array_column($fields->firstWhere('handle', 'hero')['fields'], 'handle'))->toContain('media')->not->toContain('views', 'moves')
        ->and(array_count_values(array_column($fields->firstWhere('handle', 'turntable')['fields'], 'handle'))['moves'])->toBe(1);
});

test('tab 360 memuat semua tingkat kamera', function () {
    $media = fn (string $name): Media => Media::query()->findOrFail(projectImage($name));
    $tabs = ProjectPage::turntableTabs(['tabs' => [[
        'name' => 'Dome',
        'images' => [$media('d0.png')],
        'images_top' => [$media('d1.png')],
        'images_top_2' => [$media('d2.png')],
        'images_top_3' => [$media('d3.png')],
        'images_top_4' => [$media('d4.png')],
    ]]]);

    expect($tabs[0]['high'])->toHaveCount(4)->and($tabs[0]['high'][3][0])->toContain('d4');
});

test('urutan section proyek mengikuti CMS, sisa section tetap di akhir', function () {
    $types = EntryTranslation::query()->whereIn('slug', ['tipe-1', 'tipe-2'])->get()->keyBy('slug');
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        // Fasilitas tidak disebut
        'section_order' => [['section' => 'types'], ['section' => 'masterplan']],
        'facilities' => ['title' => 'Facilities', 'items' => [['name' => 'Kolam', 'image' => projectImage('kolam.jpg')]]],
        'types' => ['title' => 'Type', 'units' => [$types['tipe-1']->entry_id, $types['tipe-2']->entry_id]],
    ]);

    $page = ProjectPage::page($project, $project->values());
    expect(array_keys($page['sections']))->toBe(['types', 'facilities'])
        ->and(array_column($page['nav'], 'href'))->toBe(['#type', '#facility']);

    $this->get('/projects/westlake')
        ->assertOk()
        ->assertSeeInOrder(['id="type"', 'id="facility"'], false);
});

test('tanpa urutan CMS section proyek dan tipe memakai urutan bawaan', function () {
    expect(ProjectPage::ordered(['a', 'b', 'c'], null))->toBe(['a', 'b', 'c'])
        ->and(ProjectPage::ordered(['a', 'b', 'c'], [['section' => 'c'], ['section' => 'c'], ['section' => 'x']]))->toBe(['c', 'a', 'b']);
});

test('urutan section halaman tipe mengikuti CMS', function () {
    $type = EntryTranslation::query()->where('slug', 'tipe-1')->firstOrFail();
    $project = publishProject($this->projects, [
        'global_style' => inactiveStyle(),
        'hero' => ['heading' => 'Westlake'],
        'types' => ['title' => 'Type', 'units' => [$type->entry_id, EntryTranslation::query()->where('slug', 'tipe-2')->value('entry_id')]],
    ]);
    $type->update(['data' => [...$type->fresh()->data, 'project' => $project->entry_id, 'section_order' => [['section' => 'others'], ['section' => 'detail']]]]);

    $this->get('/westlake/tipe/tipe-1')
        ->assertOk()
        ->assertSeeInOrder(['id="tipe-lain"', 'aria-label="Detail '], false);
});

test('field urutan section ada di blueprint proyek dan tipe, bisa digeser', function () {
    foreach (['project' => 'masterplan', 'tipe' => 'detail'] as $handle => $first) {
        $field = collect(Blueprint::query()->where('handle', $handle)->firstOrFail()->fields)->firstWhere('handle', 'section_order');
        expect($field['type'])->toBe('repeater')
            ->and($field['fields'][0]['config']['options'][0]['value'])->toBe($first);
    }
});

test('field tingkat kamera kelima ada di blueprint tipe', function () {
    (require database_path('migrations/2026_12_17_060000_add_dome_levels_and_hero_views.php'))->up();
    $migration = require database_path('migrations/2026_12_22_090000_add_fifth_camera_level.php');
    $migration->up();
    $migration->up();
    $handles = function (): array {
        $turntable = collect(Blueprint::query()->where('handle', 'tipe')->firstOrFail()->fields)->firstWhere('handle', 'turntable');

        return array_count_values(array_column(collect($turntable['fields'])->firstWhere('handle', 'tabs')['fields'], 'handle'));
    };
    expect($handles()['images_top_4'])->toBe(1);

    $migration->down();
    expect($handles())->not->toHaveKey('images_top_4')->toHaveKey('images_top_3');
});
