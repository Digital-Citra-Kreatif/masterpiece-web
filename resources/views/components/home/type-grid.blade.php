{{-- Grid tipe unit --}}
@props(['types', 'heading', 'id' => 'tipe', 'top' => null, 'background' => null])

@php($cursor = $site['cardCursor']['type'])

<section id="{{ $id }}" @class(['types types--project', 'has-sec-bg' => $background]) @if ($background) style="{{ $background }}" @endif data-card-cursor="{{ $cursor }}" @if ($cursor !== 'default') data-view-cursor @endif aria-labelledby="{{ $id }}-title">
  @if ($top)
    <div class="types__top">
      <div class="wrap">{{ $top }}</div>
    </div>
  @endif

  {{-- Jangkar ke judul --}}
  <div class="wrap" @if ($top) data-anchor @endif>
    <x-sheet-header
      id="{{ $id }}-title"
      :title="$heading['title']"
      :intro="$heading['intro']"
    />

    <ul class="types__grid">
      @foreach ($types as $t)
        @php($specs = $t['specs'] ?? array_values(array_filter([$t['lt'] !== null ? ['LT', "{$t['lt']} m²"] : null, $t['lb'] !== null ? ['LB', "{$t['lb']} m²"] : null, ['K. tidur', $t['bedrooms']], ['K. mandi', $t['bathrooms']]])))
        <li>
          <{{ isset($t['sheet']) ? 'article' : 'a' }} class="card" data-view-target @unless (isset($t['sheet'])) href="{{ $t['url'] }}" @endunless>
            <div class="card__img">
              @if ($t['image'])
                <img src="{{ asset($t['image']) }}" alt="{{ $t['name'] }}{{ $t['label'] ? ", {$t['label']}" : '' }}" loading="lazy" decoding="async" />
              @endif
              <span class="card__open" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 17L17 7M9 7h8v8" /></svg>
              </span>
            </div>
            <div class="card__body">
              <div class="card__head">
                <h3 class="card__name display">
                  @isset($t['sheet'])
                    <button class="card__sheet" type="button" data-sheet="{{ $t['sheet'] }}" aria-haspopup="dialog">{{ $t['name'] }}</button>
                  @else
                    {{ $t['name'] }}
                  @endisset
                </h3>
                @if ($t['size'] ?? null)
                  <span class="card__size">{{ $t['size'] }}</span>
                @elseif ($t['label'])
                  <span class="card__label eyebrow">{{ $t['label'] }}</span>
                @endif
              </div>
              @if ($specs !== [])
                <dl class="card__specs">
                  @foreach ($specs as [$label, $value])
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                  @endforeach
                </dl>
              @endif
            </div>
          </{{ isset($t['sheet']) ? 'article' : 'a' }}>
        </li>
      @endforeach
    </ul>
  </div>

  @if ($cursor !== 'default')
    <x-view-cursor />
  @endif
</section>
