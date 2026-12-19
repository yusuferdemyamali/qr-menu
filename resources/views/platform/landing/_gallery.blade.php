{{-- Tema galerisi — kayıt defterindeki koleksiyon SSR ile tam liste; seçim yalnızca önizlemeyi değiştirir. --}}
@php
    $galleryThemes = $galleryThemes ?? \App\Modules\Themes\ThemeRegistry::themes();
    $galleryFirst = $galleryThemes[0] ?? null;
    $galleryDesc = function (array $theme): string {
        $variant = (string) ($theme['variant'] ?? '');
        $key = 'landing.gallery.descriptions.'.$variant;
        // Registry stays the source of truth; translations overlay display only.
        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : (string) ($theme['description'] ?? '');
    };
@endphp
@if ($galleryFirst)
<div class="mv-themes-gallery">
  <div class="mv-themes-head">
    <h2 id="mv-h2-tema">{{ __('landing.gallery.title') }}</h2>
    <p>{{ __('landing.gallery.count', ['count' => count($galleryThemes)]) }}</p>
    <p class="mv-demo-note">{{ __('landing.gallery.demo_note') }}</p>
    <a class="mv-btn mv-btn-outline" href="#tema-ornekleri">{{ __('landing.gallery.cta') }}</a>
@unless ($projectSite ?? null)
    <a class="mv-btn mv-btn-outline" href="{{ route('demo') }}">{{ __('landing.gallery.cta_demo') }}</a>
@endunless
  </div>
  <div class="mv-themes-body" id="tema-ornekleri" tabindex="-1">
    <figure class="mv-stage" aria-labelledby="mv-stage-label">
      <span class="mv-stage-frame">
        <img data-mv-stage-img src="{{ asset('landing/themes/' . $galleryFirst['variant'] . '.webp') }}" alt="{{ __('landing.gallery.stage_alt', ['label' => $galleryFirst['label'], 'description' => $galleryDesc($galleryFirst)]) }}" width="780" height="1280" loading="lazy" decoding="async">
      </span>
    </figure>
    <div class="mv-stage-side">
      <div class="mv-stage-info">
        <strong id="mv-stage-label" data-mv-stage-label>{{ $galleryFirst['label'] }}</strong>
        <span data-mv-stage-desc>{{ $galleryDesc($galleryFirst) }}</span>
        <span class="mv-stage-bar">
          <span data-mv-stage-count>1 / {{ count($galleryThemes) }}</span>
          <span class="mv-stage-nav">
            <button type="button" data-mv-theme-prev hidden aria-label="{{ __('landing.gallery.prev') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M17 10H5M9 5l-5 5 5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            <button type="button" data-mv-theme-next hidden aria-label="{{ __('landing.gallery.next') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
          </span>
        </span>
      </div>
      <div class="mv-rail-wrap">
        <div class="mv-rail" data-mv-rail role="group" aria-label="{{ __('landing.gallery.rail_aria') }}">
          @foreach ($galleryThemes as $theme)
            <a class="mv-rail-item" href="{{ asset('landing/themes/' . $theme['variant'] . '.webp') }}" data-mv-rail-item="{{ $theme['key'] }}" data-mv-full="{{ asset('landing/themes/' . $theme['variant'] . '.webp') }}" data-mv-thumb="{{ asset('landing/themes/' . $theme['variant'] . '-thumb.webp') }}" data-mv-label="{{ $theme['label'] }}" data-mv-desc="{{ $galleryDesc($theme) }}" aria-label="{{ $theme['label'] }}: {{ $galleryDesc($theme) }}">
              <span class="mv-rail-thumb" aria-hidden="true"><img src="{{ asset('landing/themes/' . $theme['variant'] . '-thumb.webp') }}" alt="" width="195" height="320" loading="lazy" decoding="async"></span>
              <span class="mv-rail-name">{{ $theme['label'] }}</span>
              <span class="mv-rail-pick" aria-hidden="true">{{ __('landing.gallery.selected') }}</span>
            </a>
          @endforeach
        </div>
      </div>
    </div>
  </div>
  <p class="mv-sr" role="status" data-mv-theme-status></p>
</div>
@endif
