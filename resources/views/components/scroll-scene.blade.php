{{-- Scene scroll --}}
@props(['id', 'title', 'intro', 'scene', 'hotspots', 'masterplan' => null, 'marker' => null, 'tracks' => null, 'motion' => null, 'panel' => null, 'transition' => null])

@php
  $still = $scene['still'] ?? null;
  $spots = collect($hotspots)->map(fn ($h, $key) => [
      'key' => $key,
      'number' => $h['number'] ?? null,
      'short' => ($h['short'] ?? null) ?: $h['title'],
      'content' => [
          'track' => $h['track'] ?? $key,
          'point' => isset($h['x'], $h['y']) ? [$h['x'], $h['y']] : null,
          'frame' => $h['frame'] ?? null,
          'title' => $h['title'],
          'text' => $h['text'],
          'image' => $h['image'] ?? null,
          'zoom' => $h['zoom'] ?? null,
          'zoomFast' => $h['zoomFast'] ?? null,
      ],
  ])->values();
  $zoom = ($masterplan['panel'] ?? $panel) === 'zoom';
  $base = $still ? null : rtrim(asset($scene['base']), '/').'/';
  $firstFrame = $still ? $still['src'] : $base.'lg/f_'.sprintf('%03d', $scene['startFrame'] ?? 0).'.'.($scene['ext'] ?? 'jpg');
  [$frameW, $frameH] = $still ? [$still['width'], $still['height']] : [$scene['width'] ?? 1280, $scene['height'] ?? 720];
  // Pembuka ikut HD
  $firstSet = ! $still && isset($scene['sizes']['hd'])
      ? collect($scene['sizes'])->sort()->map(fn (int $width, string $size): string => str_replace('/lg/', "/{$size}/", $firstFrame)." {$width}w")->implode(', ')
      : null;
  $sparse = ! $still && ($scene['count'] ?? 0) > 0 && $scene['count'] < \App\Support\OrbitFrames::SPARSE;
@endphp

@if (! $still && ($scene['tiny'] ?? []))
  {{-- Kerangka putaran lebih awal --}}
  <link rel="preload" as="fetch" href="{{ $base }}manifest.json" crossorigin="anonymous" />
  @foreach ($scene['tiny'] as $n)
    <link rel="preload" as="fetch" href="{{ $base }}xs/f_{{ sprintf('%03d', $n) }}.{{ $scene['ext'] }}" crossorigin="anonymous" fetchpriority="low" />
  @endforeach
@endif
<section
  @class(['scene', 'scene--masterplan' => $masterplan, 'scene--still' => $still, 'scene--sparse' => $sparse])
  data-scene
  @if ($tracks) data-tracks="{{ json_encode($tracks) }}" @endif
  @if ($motion && ! $still) data-motion="{{ json_encode($motion) }}" @endif
  @if ($zoom) data-panel="zoom" @endif
  @if ($masterplan || $transition === 'fade') data-transition="fade" @endif
  @if ($still)
    data-still="{{ $still['src'] }}"
  @else
    data-base="{{ $base }}"
  @endif
  data-start="{{ $scene['startFrame'] ?? 0 }}"
  data-spots="{{ json_encode($spots->pluck('content', 'key')) }}"
  aria-labelledby="{{ $id }}-title"
>
  <span id="{{ $id }}" class="scene__anchor" aria-hidden="true"></span>
  @if ($masterplan)
    <span class="scene__zoom-end" data-zoom-end aria-hidden="true"></span>
    <span class="scene__intro-end" data-intro-end aria-hidden="true"></span>
  @endif

  <div class="scene__stage">
    <canvas class="scene__media scene__canvas" aria-hidden="true"></canvas>
    @if ($spots->contains(fn (array $s): bool => $s['content']['zoom'] !== null))
      {{-- Latar zoom tajam --}}
      <img class="scene__media scene__zoom" alt="" aria-hidden="true" decoding="async" data-scene-zoom />
    @endif
    <div class="scene__shade" aria-hidden="true"></div>

    <div class="scene__markers">
      @foreach ($spots as $s)
        <button @class(['spot', 'spot--marker' => $marker]) type="button" data-spot="{{ $s['key'] }}" tabindex="-1" hidden>
          <span class="spot__dot">
            @if ($marker)
              <x-project.marker :marker="$marker" />
              <span class="spot__no">{{ $s['number'] ?? $loop->iteration }}</span>
            @else
              {{ $loop->iteration }}
            @endif
          </span>
          <span class="spot__label">{{ $s['short'] }}</span>
        </button>
      @endforeach
    </div>

    @if ($site['showPlaceholderBadges'] && ($scene['placeholder'] ?? false))
      <span class="badge scene__badge" data-phase="area">Sekuens contoh</span>
    @endif

    @if ($masterplan)
      @php($tiles = $masterplan['collage'] ?? [])
      <div @class(['mp', 'mp--collage' => $tiles !== []]) data-masterplan>
        {{-- Rasio frame --}}
        <div class="mp__frame" data-mp-frame>
          @if ($masterplan['video'] ?? null)
            <video
              class="mp__img scene__video"
              muted
              loop
              playsinline
              preload="auto"
              poster="{{ $firstFrame }}"
              data-src="{{ asset($masterplan['video']) }}"
              data-mp-img
              data-w="{{ $frameW }}"
              data-h="{{ $frameH }}"
              aria-hidden="true"
            ></video>
          @else
            <img class="mp__img" src="{{ $firstFrame }}" @if ($firstSet) srcset="{{ $firstSet }}" sizes="max(100vw, {{ round($frameW / $frameH * 100, 2) }}vh)" @endif alt="" width="{{ $frameW }}" height="{{ $frameH }}" data-mp-img data-w="{{ $frameW }}" data-h="{{ $frameH }}" />
          @endif
        </div>
        @if ($tiles !== [])
          {{-- Kolase pembuka --}}
          <div class="mp__tiles" data-mp-tiles>
            @foreach ([[0, 2], [1, 3]] as $side => $column)
              @php($rows = array_values(array_filter($column, fn (int $index): bool => isset($tiles[$index]))))
              @continue($rows === [])
              <div class="mp__col">
                @foreach ($rows as $row => $index)
                  <figure class="mp__tile" data-mp-tile data-x="{{ count($tiles) === 1 ? 0 : ($side === 0 ? -1 : 1) }}" data-y="{{ count($rows) === 1 ? 0 : ($row === 0 ? -1 : 1) }}">
                    <x-project.img :image="$tiles[$index]['image']" sizes="(min-width: 761px) 20vw, 45vw" :alt="$tiles[$index]['label'] ?? $tiles[$index]['image']['alt']" :eager="true" />
                    @if ($tiles[$index]['label'])
                      <figcaption><span>{{ $tiles[$index]['label'] }}</span></figcaption>
                    @endif
                  </figure>
                @endforeach
              </div>
            @endforeach
          </div>
        @endif
        <span class="mp__box" data-mp-box aria-hidden="true"></span>
        <h2 class="display mp__title" data-mp-title>{{ $masterplan['title'] }}</h2>
        @if ($masterplan['text'])
          <p class="mp__text" data-mp-text>{!! nl2br(e($masterplan['text']), false) !!}</p>
        @endif
      </div>
    @endif

    <div class="scene__area wrap" data-phase="area">
      <h2 class="display scene__area-title" id="{{ $id }}-title">{{ $title }}</h2>
      @if ($intro)
        <p class="scene__intro">{{ $intro }}</p>
      @endif
      <ol class="scene__list">
        @foreach ($spots as $s)
          <li>
            <button type="button" data-spot-open="{{ $s['key'] }}">
              <span>{{ sprintf('%02d', $loop->iteration) }}</span>
              {{ $s['content']['title'] }}
            </button>
          </li>
        @endforeach
      </ol>
    </div>

    @if ($zoom)
      <!-- Gambar titik terbuka -->
      <figure class="scene__place-figure" data-place-figure hidden>
        <img alt="" />
      </figure>
    @endif

    <!-- Tampilan lokasi -->
    <div class="scene__loc wrap" role="group" aria-labelledby="{{ $id }}-loc-title" hidden>
      @unless ($zoom)
        <button class="scene__back" type="button">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <path d="M19 12H5M11 6l-6 6 6 6"></path>
          </svg>
          Kembali ke {{ Str::lower($title) }}
        </button>
      @endunless
      <h3 class="display scene__loc-title" id="{{ $id }}-loc-title" tabindex="-1"></h3>
      <p class="scene__loc-text"></p>
      <div class="scene__loc-nav">
        <button class="icon-btn" type="button" data-loc-step="-1" aria-label="Lokasi sebelumnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M15 5l-7 7 7 7"></path></svg>
        </button>
        <button class="icon-btn" type="button" data-loc-step="1" aria-label="Lokasi berikutnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 5l7 7-7 7"></path></svg>
        </button>
      </div>
      @if ($zoom)
        {{-- Kembali bawah panah --}}
        <button class="hd__back tp-back tp-back--prev scene__back scene__back--below" type="button">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6" /></svg>
          <span class="tp-back__label">Kembali ke {{ Str::lower($title) }}</span>
        </button>
      @endif
    </div>
  </div>
</section>
