{{-- Halaman tipe --}}
@php
  $pj = $t['project'];
  $parts = $t['turntable'];

  $galleryItems = collect($t['gallery'])->map(fn ($img, $i) => ['src' => asset($img['src']), 'alt' => "{$t['name']}, gambar ".($i + 1), 'w' => $img['w'] ?? null, 'h' => $img['h'] ?? null]);
  $galleryPayload = json_encode(['title' => "{$t['name']}: Galeri", 'items' => $galleryItems, 'index' => 0]);
  $denahItems = collect($t['denah'])->map(fn ($d) => ['src' => asset($d['image']), 'caption' => $d['label'], 'alt' => "Denah {$d['label']}"]);
  $denahPayload = fn ($index) => json_encode(['title' => "{$t['name']}: Denah", 'items' => $denahItems, 'index' => $index]);
  $vrUrl = filled($t['vr']['url']) ? asset($t['vr']['url']) : null;
  // Spesifikasi dan tombol
  $hasSide = $t['facts'] !== [] || $t['gallery'] !== [] || $vrUrl;
  $sideGallery = $t['gallery'] !== [] ? $galleryPayload : null;
  // Ada gambar zoom
  $zooms = collect($parts)->contains(fn (array $part): bool => ($part['zoom'] ?? null) !== null);
  $marker = ($pj['style']['marker'] ?? null) ?: ['shape' => 'circle', 'image' => null];
  // Denah per tab
  $tabPlans = collect($parts)->map(fn (array $part): ?string => $part['plan'] ?? null)->filter();
  // Kursor dari Globals
  $hasCursor = $site['cardCursor']['type'] !== 'default';
  // Gambar tanpa 360°
  $still = $parts === [] && $t['image'];
@endphp

<x-layouts.base
  :title="$t['name']"
  :description="$t['name'].': tampilan 360°, spesifikasi, denah, galeri, dan tur VR.'"
  :favicon="$pj['style']['favicon'] ?? null"
  :body-class="$pj ? 'is-type is-project' : 'is-type'"
  entry="resources/js/type.js"
>
  @if ($pj && $pj['style']['css'] !== '')
    <x-slot:head>
      <style>{!! $pj['style']['css'] !!}</style>
    </x-slot:head>
  @endif

  @if ($pj)
    <x-header variant="type" :logo="$pj['style']['logo']" :back="false" :mark="['href' => $pj['url'], 'label' => $pj['title'].', halaman proyek']" :stuck-back="['href' => $pj['backUrl'], 'label' => $pj['title']]" />
  @else
    <x-header variant="type" />
  @endif

  <main>
    {{-- Judul parallax --}}
    <div data-hero-parallax>
      <section class="tph tph--title" aria-labelledby="type-name" data-hero>
        {{-- Judul dan kembali --}}
        <div class="wrap tph__head">
          {{-- Animasi per kata --}}
          <h1 class="display tph__name" id="type-name">@foreach (preg_split('/\s+/', trim($t['name']), -1, PREG_SPLIT_NO_EMPTY) as $text)@if (! $loop->first) @endif<span class="word-in" style="--i: {{ $loop->index }}">{{ $text }}</span>@endforeach</h1>
          @if ($pj)
            <a class="hd__back tp-back" href="{{ $pj['backUrl'] }}">
              <span class="tp-back__label">Kembali <span class="hd__btn-more">ke {{ $pj['title'] }}</span></span>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                <path d="M5 12h14M13 6l6 6-6 6" />
              </svg>
            </a>
          @endif
        </div>
      </section>
    </div>

    {{-- Urutan dari CMS --}}
    @foreach ($t['order'] as $block)
      @if ($block === 'detail')
        @if ($parts !== [] || $t['image'])
        {{-- 360° tipe --}}
        {{-- Section 360° --}}
        <section
          @class(['tps', 'tps--spin' => $parts !== [] || $still, 'tps--still' => $still])
          aria-label="Detail {{ $t['name'] }}"
          @if ($hasCursor && ($parts !== [] || $still) && ($t['denah'] !== [] || $tabPlans->isNotEmpty())) data-view-cursor @endif
          @if ($parts !== []) data-spin="drag" data-tabs="{{ json_encode(collect($parts)->map(fn (array $part): array => Arr::only($part, ['name', 'text', 'frames', 'high', 'width', 'height', 'frame', 'zoom', 'x', 'y']))) }}" @endif
        >
          <div @class(['wrap', 'tps__grid', 'tps__grid--solo' => $parts === [] && ! $still])>
            @if ($parts !== [])
              {{-- Viewer 360° --}}
              @php($first = $parts[0])
              <div class="tps__view" style="--native: {{ $first['width'] }}px">
                <div class="tps__stage" role="region" aria-label="{{ $t['name'] }}, tampilan 360°" style="aspect-ratio: {{ $first['width'] }} / {{ $first['height'] }}; --spot-x: {{ $first['x'] }}%; --spot-y: {{ $first['y'] }}%">
                  {{-- Poster sebelum kanvas --}}
                  <img class="tps__poster" src="{{ $first['frames'][$first['frame']] ?? $first['frames'][0] }}" alt="" width="{{ $first['width'] }}" height="{{ $first['height'] }}" data-spin-poster />
                  <canvas class="tps__canvas" tabindex="0" role="img" aria-label="{{ $t['name'] }}, {{ $first['name'] }}: gulir atau geser untuk memutar" data-spin-canvas></canvas>
                  <button class="icon-btn tps__nav tps__nav--prev" type="button" data-spin-step="-1" aria-label="Putar ke kiri">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M15 5l-7 7 7 7" /></svg>
                  </button>
                  <button class="icon-btn tps__nav tps__nav--next" type="button" data-spin-step="1" aria-label="Putar ke kanan">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M9 5l7 7-7 7" /></svg>
                  </button>
                  @if ($zooms)
                    {{-- Gambar zoom tab --}}
                    <img class="tps__zoom" alt="" decoding="async" data-spin-zoom />
                    {{-- Indikator tab --}}
                    <button class="spot spot--marker tps__spot" type="button" aria-label="Lihat {{ $first['name'] }}" data-spin-spot @if (($first['zoom'] ?? null) === null) hidden @endif>
                      <span class="spot__dot"><x-project.marker :marker="$marker" /></span>
                      <span class="spot__label" aria-hidden="true">{{ $first['name'] }}</span>
                    </button>
                  @endif
                </div>
              </div>

              {{-- Tab dan label --}}
              <div class="tps__info">
                {{-- Tab nama --}}
                <div class="tps__tabs" data-spin-tabs>
                  @if (count($parts) > 1)
                    {{-- Tab bila banyak --}}
                    <ul class="tph__tabs tps__tab-row" aria-label="Bagian 360°">
                      @foreach ($parts as $part)
                        <li>
                          <button class="tph__tab" type="button" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-controls="type-360-text" data-spin-tab="{{ $loop->index }}">{{ $part['name'] }}</button>
                        </li>
                      @endforeach
                    </ul>
                  @endif
                  <p class="tps__tab-text" id="type-360-text" aria-live="polite" data-spin-text{{ $first['text'] === '' ? ' hidden' : '' }}>{{ $first['text'] }}</p>
                </div>

                @if ($zooms)
                  {{-- Detail tab terbuka --}}
                  {{-- Info kanan tetap --}}
                  <div class="tps__detail" role="group" aria-labelledby="type-360-detail-title" data-spin-detail data-spin-keep hidden>
                    <h3 class="visually-hidden" id="type-360-detail-title" tabindex="-1" data-spin-detail-title></h3>
                    <p class="visually-hidden" data-spin-detail-text></p>
                  </div>
                @endif

                @if ($t['denah'] !== [] || $tabPlans->isNotEmpty())
                  {{-- Denah per tab --}}
                  <div class="tps__plans" @if (! $tabPlans->has(0) && $t['denah'] === []) hidden @endif data-spin-plans>
                    @foreach ($tabPlans as $k => $plan)
                      <div class="tps__plan-list" data-spin-plan="{{ $k }}" {{ $k !== 0 ? 'hidden' : '' }}>
                        <button class="tps__plan" type="button" data-open="gallery" data-payload="{{ json_encode(['title' => "{$t['name']}: Denah", 'items' => [['src' => $plan, 'caption' => $parts[$k]['name'], 'alt' => "Denah {$parts[$k]['name']}"]], 'index' => 0]) }}" aria-label="Perbesar denah {{ $parts[$k]['name'] }}" data-view-target>
                          <img src="{{ $plan }}" alt="Denah {{ $parts[$k]['name'] }}" loading="lazy" decoding="async" />
                        </button>
                      </div>
                    @endforeach
                    @if ($t['denah'] !== [])
                      <ul @class(['tps__plan-list', 'tps__plan-list--many' => count($t['denah']) > 1]) data-spin-plan-rest {{ $tabPlans->has(0) ? 'hidden' : '' }}>
                        @foreach ($t['denah'] as $d)
                          <li>
                            <button class="tps__plan" type="button" data-open="gallery" data-payload="{{ $denahPayload($loop->index) }}" aria-label="Perbesar denah {{ $d['label'] }}" data-view-target>
                              <img src="{{ asset($d['image']) }}" alt="Denah {{ $d['label'] }}" loading="lazy" decoding="async" />
                            </button>
                            @if (count($t['denah']) > 1 && $d['label'])
                              <span class="tps__plan-label">{{ $d['label'] }}</span>
                            @endif
                          </li>
                        @endforeach
                      </ul>
                    @endif
                  </div>
                @endif

                @if ($t['label'] || $t['dimensions'])
                  <div class="tps__meta">
                    @if ($t['label'])
                      <p class="eyebrow tps__label">{{ $t['label'] }}</p>
                    @endif
                    @if ($t['dimensions'])
                      <p class="display tps__size">{{ $t['dimensions'] }}</p>
                    @endif
                  </div>
                @endif

                @if ($hasSide || $zooms)
                  <x-type-side :facts="$t['facts']" :gallery="$sideGallery" :vr="$vrUrl" :back="$zooms" />
                @endif
              </div>
            @elseif ($t['image'])
              {{-- Gambar tipe --}}
              <div class="tps__view">
                <div class="tps__stage tps__stage--image">
                  <img src="{{ asset($t['image']) }}" alt="{{ $t['name'] }}" decoding="async" />
                </div>
              </div>

              {{-- Info samping --}}
              <div class="tps__info">
                @if ($t['denah'] !== [])
                  <div class="tps__plans">
                    <ul @class(['tps__plan-list', 'tps__plan-list--many' => count($t['denah']) > 1])>
                      @foreach ($t['denah'] as $d)
                        <li>
                          <button class="tps__plan" type="button" data-open="gallery" data-payload="{{ $denahPayload($loop->index) }}" aria-label="Perbesar denah {{ $d['label'] }}" data-view-target>
                            <img src="{{ asset($d['image']) }}" alt="Denah {{ $d['label'] }}" loading="lazy" decoding="async" />
                          </button>
                          @if (count($t['denah']) > 1 && $d['label'])
                            <span class="tps__plan-label">{{ $d['label'] }}</span>
                          @endif
                        </li>
                      @endforeach
                    </ul>
                  </div>
                @endif

                @if ($t['label'] || $t['dimensions'])
                  <div class="tps__meta">
                    @if ($t['label'])
                      <p class="eyebrow tps__label">{{ $t['label'] }}</p>
                    @endif
                    @if ($t['dimensions'])
                      <p class="display tps__size">{{ $t['dimensions'] }}</p>
                    @endif
                  </div>
                @endif

                @if ($hasSide)
                  <x-type-side :facts="$t['facts']" :gallery="$sideGallery" :vr="$vrUrl" />
                @endif
              </div>
            @endif
          </div>
          @if (($parts !== [] || $still) && ($t['denah'] !== [] || $tabPlans->isNotEmpty()))
            <x-view-cursor />
          @endif
        </section>
        @endif

        {{-- Label tanpa 360° --}}
        @if ($parts === [] && ! $still && ($t['label'] || $t['dimensions'] || $hasSide))
          {{-- Keterangan tipe --}}
          <section class="tps tps--about" aria-label="Keterangan {{ $t['name'] }}">
            <div class="wrap">
              <div class="tps__about">
                @if ($t['label'] || $t['dimensions'])
                  <div class="tps__lead">
                    @if ($t['label'])
                      <p class="eyebrow tps__label">{{ $t['label'] }}</p>
                    @endif
                    @if ($t['dimensions'])
                      <p class="display tps__size">{{ $t['dimensions'] }}</p>
                    @endif
                  </div>
                @endif

                @if ($hasSide)
                  {{-- Kolom kanan --}}
                  <x-type-side :facts="$t['facts']" :gallery="$sideGallery" :vr="$vrUrl" />
                @endif
              </div>
            </div>
          </section>
        @endif
      @endif
      @if ($block === 'info')
        @if ($t['info'] !== [])
          {{-- Ringkasan unit --}}
          <section class="tpi" aria-label="Ringkasan unit">
            <div class="wrap">
              <dl class="tps__specs" aria-label="Spesifikasi">
                @foreach ($t['info'] as [$k, $v])
                  <div>
                    <dt>{{ $k }}</dt>
                    <dd>{{ $v }}</dd>
                  </div>
                @endforeach
              </dl>
            </div>
          </section>
        @endif
      @endif
      @if ($block === 'specs')
        @if ($t['buildingSpecs'] !== [])
          {{-- Spesifikasi bangunan --}}
          <section class="tpb" aria-labelledby="build-title">
            <div class="wrap tpb__grid">
              <h2 class="display tpb__title" id="build-title">{{ $t['specsTitle'] }}</h2>
              <div class="tpb__body">
                <dl class="tpb__list">
                  @foreach ($t['buildingSpecs'] as [$k, $v])
                    <div>
                      <dt>{{ $k }}</dt>
                      <dd>{{ $v }}</dd>
                    </div>
                  @endforeach
                </dl>
                @if ($t['specsNote'])
                  <p class="tpb__note">{{ $t['specsNote'] }}</p>
                @endif
              </div>
            </div>
          </section>
        @endif
      @endif
      @if ($block === 'plans')
        @if ($t['denah'] !== [] && $parts === [] && ! $still)
          {{-- Denah tanpa 360° --}}
          @php($slidePlans = count($t['denah']) > 1)
          <section class="tpd" aria-label="Denah" {{ $hasCursor ? 'data-view-cursor' : '' }}>
            <div @class(['tpd__frame', 'swiper' => $slidePlans]) @if ($slidePlans) data-plans-swiper @endif>
              <ul @class(['tpd__plans', 'swiper-wrapper' => $slidePlans])>
                @foreach ($t['denah'] as $d)
                  <li @class(['swiper-slide' => $slidePlans])>
                    <button class="tpd__plan" type="button" data-open="gallery" data-payload="{{ $denahPayload($loop->index) }}" aria-label="Perbesar denah {{ $d['label'] }}" data-view-target>
                      <img src="{{ asset($d['image']) }}" alt="Denah {{ $d['label'] }}" loading="lazy" decoding="async" />
                    </button>
                  </li>
                @endforeach
              </ul>
              @if ($slidePlans)
                <button class="icon-btn tpd__nav tpd__nav--prev" type="button" data-plans-prev aria-label="Denah sebelumnya">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M15 5l-7 7 7 7" /></svg>
                </button>
                <button class="icon-btn tpd__nav tpd__nav--next" type="button" data-plans-next aria-label="Denah berikutnya">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M9 5l7 7-7 7" /></svg>
                </button>
              @endif
            </div>
            <x-view-cursor />
          </section>
        @endif
      @endif
      @if ($block === 'others')
        @if ($pj && $pj['types'] !== [])
          <x-home.type-grid id="tipe-lain" :types="$pj['types']" :heading="['title' => $pj['othersTitle'], 'intro' => null]" />
        @endif
      @endif
    @endforeach
  </main>

  @if ($pj && $pj['whatsapp'])
    <x-project.whatsapp :whatsapp="$pj['whatsapp']" :logo="$pj['style']['logo']" />
  @endif

  <x-footer :logo="$pj['style']['logo'] ?? null" :name="$pj['title'] ?? null" :project="$pj['footer'] ?? []" />
</x-layouts.base>
