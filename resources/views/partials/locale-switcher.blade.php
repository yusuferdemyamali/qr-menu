{{-- Blade locale switcher (i18n Phase 01).

     Explicit POST (or PUT) to locale.update only — the single route that
     honors a `locale` input. The controller redirects back on the SAME
     host, so the visitor stays on the page; guests persist via the
     host-only cookie, authenticated users additionally via users.locale.
     No session writes, no cross-tenant carryover.

     Params: $variant ('landing' for the platform landing header,
     'menu' for the public theme shell). Current locale renders as a
     disabled, aria-current button; the other locale submits the form.
     Language names use endonyms (never translated). Self-contained
     styling: neutral currentColor pill that fits both the landing header
     and all ten theme shells without touching their stylesheets. --}}
@php
  $switcherVariant = ($variant ?? 'landing') === 'menu' ? 'menu' : 'landing';
  $switcherCurrent = \App\Modules\I18n\Locales::normalize(app()->getLocale()) ?? 'en';
  $switcherLabel = $switcherVariant === 'menu' ? __('themes.switcher.label') : __('landing.switcher.label');
@endphp
@if (isset($projectSite['localeLinks']))
<nav class="mv-locale mv-locale--{{ $switcherVariant }}" aria-label="{{ $switcherLabel }}">
  @foreach (['en' => 'English', 'tr' => 'Türkçe'] as $code => $endonym)
    <a class="{{ $code === $switcherCurrent ? 'mv-locale-current' : 'mv-locale-opt' }}" href="{{ $projectSite['localeLinks'][$code] }}" lang="{{ $code }}" hreflang="{{ $code }}" aria-label="{{ $endonym }}" @if ($code === $switcherCurrent) aria-current="page" @endif>{{ strtoupper($code) }}</a>
  @endforeach
</nav>
@else
<form method="POST" action="{{ route('locale.update') }}" class="mv-locale mv-locale--{{ $switcherVariant }}" role="group" aria-label="{{ $switcherLabel }}">
  @php
    $switcherPublicToken = request()->attributes->get('public_form_token');
  @endphp
  @if (is_string($switcherPublicToken) && $switcherPublicToken !== '')
    <input type="hidden" name="_token" value="{{ $switcherPublicToken }}">
  @else
    @csrf
  @endif
  @foreach (['en' => 'English', 'tr' => 'Türkçe'] as $code => $endonym)
    @if ($code === $switcherCurrent)
      <span class="mv-locale-current" aria-current="true" title="{{ $endonym }}">{{ strtoupper($code) }}</span>
    @else
      <button type="submit" name="locale" value="{{ $code }}" class="mv-locale-opt" title="{{ $endonym }}" aria-label="{{ $endonym }}">{{ strtoupper($code) }}</button>
    @endif
  @endforeach
</form>
@endif
<style>
  .mv-locale { display: inline-flex; align-items: center; gap: 4px; margin: 0; padding: 0; }
  .mv-locale--landing { margin-left: 8px; }
  .mv-locale--menu { justify-content: center; width: 100%; padding: 4px 0 0; }
  .mv-locale-current, .mv-locale-opt {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 34px; min-height: 30px; padding: 2px 8px;
    border: 1px solid currentColor; border-radius: 999px;
    font: 600 12px/1.4 system-ui, -apple-system, sans-serif; letter-spacing: .04em;
  }
  .mv-locale-current { opacity: .55; }
  .mv-locale-opt { background: transparent; color: inherit; cursor: pointer; }
  .mv-locale-opt:hover { text-decoration: underline; }
  .mv-locale-opt:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
</style>
