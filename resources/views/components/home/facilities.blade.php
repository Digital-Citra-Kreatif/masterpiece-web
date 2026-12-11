{{-- Karusel fasilitas --}}
@props(['facilities', 'heading', 'id' => 'fasilitas', 'variant' => 'default', 'background' => null])

@php
  $split = $variant === 'split';
  // Gandakan kartu loop
  $slides = $split && count($facilities) > 0 && count($facilities) < 8 ? [...$facilities, ...$facilities] : $facilities;
  $lightbox = fn (int $index): string => json_encode([
      'title' => $heading['title'],
      'items' => array_map(fn (array $f): array => ['src' => asset($f['full'] ?? $f['image']), 'alt' => $f['title'], 'caption' => $f['title']], $facilities),
      'index' => $index % max(1, count($facilities)),
  ]);
@endphp

<section id="{{ $id }}" @class(['fac', 'fac--split' => $split, 'has-sec-bg' => $background]) @if ($background) style="{{ $background }}" @endif @if ($split && $site['cardCursor']['type'] !== 'default') data-view-cursor @endif aria-labelledby="{{ $id }}-title">
  <div @class(['wrap', 'fac__split' => $split])>
    @if ($split)
      <div class="fac__head">
        <h2 class="display fac__title" id="{{ $id }}-title">{{ $heading['title'] }}</h2>
      </div>
    @else
      <x-sheet-header
        id="{{ $id }}-title"
        :title="$heading['title']"
        :intro="$heading['intro']"
      />
    @endif

  @unless ($split)
  </div>
  @endunless

  <div @class(['fac__rail', 'swiper' => $split]) @if ($split) data-fac-swiper data-fac-count="{{ count($facilities) }}" @else data-carousel @endif>
    <ul @class(['fac__track', 'swiper-wrapper' => $split]) @unless ($split) data-track tabindex="0" @endunless aria-label="Galeri fasilitas">
      @foreach ($slides as $f)
        <li @class(['fac__slide', 'swiper-slide' => $split])@if ($split && $loop->index >= count($facilities)) aria-hidden="true"@endif>
          <figure>
            <div class="fac__img">
              @if ($split)
                <button class="fac__zoom" type="button" data-view-target data-open="gallery" data-payload="{{ $lightbox($loop->index) }}" @if ($loop->index >= count($facilities)) tabindex="-1" @endif aria-label="Perbesar {{ $f['title'] }}"></button>
              @endif
              <img src="{{ asset($f['image']) }}" @if (filled($f['srcset'] ?? null)) srcset="{{ $f['srcset'] }}" sizes="(min-width: 961px) 50vw, 100vw" @endif alt="{{ $f['title'] }}" loading="lazy" decoding="async" />
              @if ($site['showPlaceholderBadges'] && $loop->first)
                <span class="badge fac__badge">Gambar contoh</span>
              @endif
            </div>
            <figcaption>
              {{ $f['title'] }}
            </figcaption>
          </figure>
        </li>
      @endforeach
    </ul>

    @unless ($split)
      <div class="fac__controls wrap">
        <div class="fac__progress" aria-hidden="true"><span data-progress></span></div>
        <button class="icon-btn" type="button" data-dir="-1" aria-label="Fasilitas sebelumnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M15 5l-7 7 7 7"></path></svg>
        </button>
        <button class="icon-btn" type="button" data-dir="1" aria-label="Fasilitas berikutnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 5l7 7-7 7"></path></svg>
        </button>
      </div>
    @endunless
  </div>

  @if ($split)
    {{-- Progres dan panah --}}
    <div class="fac__foot">
      <div class="fac__progress" aria-hidden="true"><span data-fac-progress></span></div>
      <div class="fac__arrows">
        <button class="fac__arrow" type="button" data-fac-prev aria-label="Fasilitas sebelumnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M15 5l-7 7 7 7"></path></svg>
        </button>
        <button class="fac__arrow" type="button" data-fac-next aria-label="Fasilitas berikutnya">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M9 5l7 7-7 7"></path></svg>
        </button>
      </div>
    </div>
  </div>

  <x-view-cursor />
  @endif
</section>
