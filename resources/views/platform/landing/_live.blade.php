{{-- Canlı fiyat ve stok demosu — Forest vitrinin devamı. JS yoksa fallback görünür. --}}
@php
  $liveIsTr = app()->getLocale() === 'tr';
  $livePriceInput = __('landing.live.price_value');
  // Static fallback mirrors the JS demo's formatted output for the current locale.
  $liveGuestPrice = str_replace('.', $liveIsTr ? ',' : '.', $livePriceInput).'&nbsp;₺';
@endphp
<div class="mv-live" data-mv-live>
  <div class="mv-live-grid">
    <div class="mv-live-head">
      <h3 class="mv-live-title">{{ __('landing.live.title') }}</h3>
      <p class="mv-live-sub">{{ __('landing.live.sub') }}</p>
    </div>
    <div class="mv-live-panel">
      <div class="mv-live-fallback" data-mv-live-fallback>
        <p class="mv-live-fallback-title">{{ __('landing.live.fallback_title') }}</p>
        <p class="mv-live-fallback-row"><span>Flat White</span><strong>{!! $liveGuestPrice !!}</strong></p>
        <p class="mv-live-fallback-note">{{ __('landing.live.fallback_note') }}</p>
      </div>
      <div class="mv-live-controls" data-mv-live-controls hidden>
        <p class="mv-editor-title">{{ __('landing.live.editor_title') }} <span>{{ __('landing.live.editor_suffix') }}</span></p>
        <div class="mv-field">
          <label for="mv-price-input">{{ __('landing.live.price_label') }}</label>
          <input
            id="mv-price-input"
            data-mv-price-input
            type="text"
            inputmode="decimal"
            enterkeyhint="done"
            autocomplete="off"
            spellcheck="false"
            value="{{ $livePriceInput }}"
            aria-describedby="mv-price-help"
            aria-invalid="false"
          >
          <div class="mv-feedback">
            <p class="mv-field-help" id="mv-price-help">{{ __('landing.live.price_help') }}</p>
            <p class="mv-field-error" id="mv-price-error" data-mv-price-error hidden></p>
          </div>
        </div>
        <label class="mv-check" for="mv-available">
          <input type="checkbox" data-mv-available id="mv-available" checked>
          <span>{{ __('landing.live.available') }}</span>
        </label>
        <div class="mv-editor-actions">
          <button type="button" data-mv-reset class="mv-live-reset">{{ __('landing.live.reset') }}</button>
          <span class="mv-editor-note">{{ __('landing.live.editor_note') }}</span>
        </div>
      </div>
    </div>
    <div class="mv-guest-wrap">
      <p class="mv-guest-label">{{ __('landing.live.guest_label') }}</p>
      <div class="mv-guest-phone">
        <span class="mv-guest-notch" aria-hidden="true"></span>
        <article class="mv-guest-card" aria-label="{{ __('landing.live.guest_card_aria') }}">
          <div class="mv-guest-photo">
            <img src="{{ asset('landing/real/flat-white.webp') }}" alt="" width="408" height="274" loading="lazy" decoding="async">
            <p class="mv-guest-sold" data-mv-guest-sold hidden><span><i aria-hidden="true">●</i> {{ __('landing.live.guest_sold') }}</span></p>
          </div>
          <div class="mv-guest-body">
            <div class="mv-guest-row">
              <h4>Flat White</h4>
              <p class="mv-guest-price"><span data-mv-guest-price>{!! $liveGuestPrice !!}</span></p>
            </div>
            <p class="mv-guest-desc">{{ __('landing.live.guest_desc') }}</p>
          </div>
        </article>
      </div>
    </div>
  </div>
  <p class="mv-sr" role="status" data-mv-live-status></p>
</div>
