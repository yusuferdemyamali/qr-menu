{{-- Tema galerisi — kayıt defterindeki koleksiyon SSR ile tam liste; seçim yalnızca önizlemeyi değiştirir. --}}
@php
    $galleryThemes = $galleryThemes ?? \App\Modules\Themes\ThemeRegistry::themes();
    $galleryFirst = $galleryThemes[0] ?? null;
@endphp
@if ($galleryFirst)
<div class="mv-themes-gallery">
  <div class="mv-themes-head">
    <h2 id="mv-h2-tema">İşletmenizin tarzına uygun tema.</h2>
    <p>{{ count($galleryThemes) }} farklı tema arasından seçin — menünüz aynı kalır.</p>
    <p class="mv-demo-note">Örnek: Avlu Mutfak.</p>
    <a class="mv-btn mv-btn-outline" href="#tema-ornekleri">Temaları inceleyin</a>
  </div>
  <div class="mv-themes-body" id="tema-ornekleri" tabindex="-1">
    <figure class="mv-stage" aria-labelledby="mv-stage-label">
      <span class="mv-stage-frame">
        <img data-mv-stage-img src="{{ asset('landing/themes/' . $galleryFirst['variant'] . '.webp') }}" alt="Örnek {{ $galleryFirst['label'] }} teması: {{ $galleryFirst['description'] }}" width="780" height="1280" loading="lazy" decoding="async">
      </span>
    </figure>
    <div class="mv-stage-side">
      <div class="mv-stage-info">
        <strong id="mv-stage-label" data-mv-stage-label>{{ $galleryFirst['label'] }}</strong>
        <span data-mv-stage-desc>{{ $galleryFirst['description'] }}</span>
        <span class="mv-stage-bar">
          <span data-mv-stage-count>1 / {{ count($galleryThemes) }}</span>
          <span class="mv-stage-nav">
            <button type="button" data-mv-theme-prev hidden aria-label="Önceki tema"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M17 10H5M9 5l-5 5 5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
            <button type="button" data-mv-theme-next hidden aria-label="Sonraki tema"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
          </span>
        </span>
      </div>
      <div class="mv-rail-wrap">
        <div class="mv-rail" data-mv-rail role="group" aria-label="Tema seçimi — aynı Avlu içeriği">
          @foreach ($galleryThemes as $theme)
            <a class="mv-rail-item" href="{{ asset('landing/themes/' . $theme['variant'] . '.webp') }}" data-mv-rail-item="{{ $theme['key'] }}" data-mv-full="{{ asset('landing/themes/' . $theme['variant'] . '.webp') }}" data-mv-thumb="{{ asset('landing/themes/' . $theme['variant'] . '-thumb.webp') }}" data-mv-label="{{ $theme['label'] }}" data-mv-desc="{{ $theme['description'] }}" aria-label="{{ $theme['label'] }}: {{ $theme['description'] }}">
              <span class="mv-rail-thumb" aria-hidden="true"><img src="{{ asset('landing/themes/' . $theme['variant'] . '-thumb.webp') }}" alt="" width="195" height="320" loading="lazy" decoding="async"></span>
              <span class="mv-rail-name">{{ $theme['label'] }}</span>
              <span class="mv-rail-pick" aria-hidden="true">Seçili</span>
            </a>
          @endforeach
        </div>
      </div>
    </div>
  </div>
  <p class="mv-sr" role="status" data-mv-theme-status></p>
</div>
@endif
