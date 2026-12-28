{{-- Halaman proyek --}}
@php
  $s = $p['sections'];
  $marker = $p['style']['marker'];
  $gallery = fn (string $title, array $images, int $index = 0): string => json_encode([
      'title' => $title,
      'items' => array_map(fn (array $image): array => ['src' => $image['full'], 'alt' => $image['alt'] ?: ($image['label'] ?? $image['name'] ?? $title), 'caption' => $image['label'] ?? $image['name'] ?? ''], $images),
      'index' => $index,
  ]);
  $sectionId = fn (string $handle): string => \App\Support\ProjectPage::SECTIONS[$handle]['id'];
@endphp

<x-layouts.base :favicon="$p['style']['favicon']" :title="$p['title']" :description="$p['description']" body-class="is-project" entry="resources/js/project.js">
  @if ($p['style']['css'] !== '')
    <x-slot:head>
      <style>{!! $p['style']['css'] !!}</style>
    </x-slot:head>
  @endif

  <x-header variant="project" :nav="$p['nav']" :logo="$p['style']['logo']" :mark="['href' => request()->url(), 'label' => $p['title'].', muat ulang halaman proyek']" />

  <main>
    {{-- Hero proyek --}}
    {{-- Lindungi gambar hero --}}
    <div data-protect data-hero-parallax>
      {{-- Tanpa deskripsi --}}
      <x-home.hero :hero="[...$p['hero'], 'eyebrow' => $p['title'], 'cue' => 'Gulir ke bawah', 'subtitle' => '']" />
    </div>

    {{-- Urutan dari CMS --}}
    @foreach (array_keys($s) as $handle)
      @if ($handle === 'masterplan')
        {{-- Scene Masterplan Cluster --}}
        @php($mp = $s['masterplan'])
        @if ($mp['scene'])
          <x-scroll-scene
            :id="$sectionId('masterplan')"
            :title="$mp['title']"
            :intro="null"
            :scene="$mp['scene']['scene']"
            :hotspots="$mp['scene']['hotspots']"
            :tracks="$mp['scene']['tracks'] ?? null"
            :motion="$mp['scene']['motion'] ?? null"
            :masterplan="['title' => $mp['title'], 'text' => $mp['intro'], 'video' => $mp['scene']['video'] ?? null, 'panel' => 'zoom', 'collage' => $mp['collage']]"
            :marker="$marker"
          />
        @else
          <x-project.points :section="$mp" :id="$sectionId('masterplan')" />
        @endif
      @endif
      @if ($handle === 'location')
        <x-project.location :loc="$s['location']" :id="$sectionId('location')" />
      @endif
      @if ($handle === 'cluster')
        @php($cl = $s['cluster'])
        @if ($cl['scene'])
          <x-scroll-scene
            :id="$sectionId('cluster')"
            :title="$cl['title']"
            :intro="null"
            :scene="$cl['scene']['scene']"
            :hotspots="$cl['scene']['hotspots']"
            :tracks="$cl['scene']['tracks'] ?? null"
            :motion="$cl['scene']['motion'] ?? null"
            :marker="$marker"
            panel="zoom"
            transition="fade"
          />
        @else
          <x-project.points :section="$cl" :id="$sectionId('cluster')" />
        @endif
      @endif
      @if ($handle === 'facilities')
        <x-home.facilities
          :id="$sectionId('facilities')"
          :facilities="$s['facilities']['items']"
          :title="$s['facilities']['title']"
          :background="$s['facilities']['background']"
        />
      @endif
      @if ($handle === 'turntable')
        <x-project.spin-scene :section="$s['turntable']" :id="$sectionId('turntable')" />
      @endif
      @if ($handle === 'types')
        @php($ty = $s['types'])
        <x-home.type-grid :id="$sectionId('types')" :types="$ty['cards']" :heading="['title' => $ty['title'], 'intro' => null]" :background="$ty['background']">
          {{-- Gambar potongan --}}
          @if ($ty['heroImage'])
            <x-slot:top>
              <x-project.band :image="$ty['heroImage']" />
            </x-slot:top>
          @endif
        </x-home.type-grid>
      @endif
      @if ($handle === 'availability')
        {{-- Ketersediaan unit --}}
        <x-home.unit-update :id="$sectionId('availability')" :units="$s['availability']['units']" :counts="$s['availability']['counts']" :heading="['title' => $s['availability']['title'], 'intro' => $s['availability']['intro']]"
          :background="$s['availability']['background']"
          :siteplan="$s['availability']['siteplan'] ? ['image' => $s['availability']['siteplan']['full'], 'width' => $s['availability']['siteplan']['width'] ?: 1600, 'height' => $s['availability']['siteplan']['height'] ?: 1000, 'placeholder' => false] : null"
        />
      @endif
    @endforeach
  </main>

  @isset($s['types'])
    @foreach ($s['types']['units'] as $unit)
      @if ($unit['url'] === null)
        <x-project.unit-sheet :unit="$unit" :gallery="$gallery" />
      @endif
    @endforeach
  @endisset

  @if ($p['whatsapp'])
    <x-project.whatsapp :whatsapp="$p['whatsapp']" :logo="$p['style']['logo']" />
  @endif

  <x-footer :logo="$p['style']['logo']" :name="$p['title']" :project="$p['footer']" />
</x-layouts.base>
