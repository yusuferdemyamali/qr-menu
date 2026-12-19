@php
  $projectSite = $projectSite ?? null;
  $homeUrl = $projectSite['home'] ?? route('home');
  $canonical = $projectSite['canonical'] ?? route('home');
  $startUrl = $projectSite['quickStart'] ?? route('register');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-type="software">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="page-type" content="software">
<meta name="site-kind" content="software">
<title>{{ __($projectSite ? 'project-site.title' : 'landing.meta.title') }}</title>
<meta name="description" content="{{ __($projectSite ? 'project-site.description' : 'landing.meta.description') }}">
<meta name="theme-color" content="#18251C">
<meta property="og:type" content="website">
<meta property="og:locale" content="{{ \App\Modules\I18n\Locales::ogLocale() }}">
<meta property="og:locale:alternate" content="{{ app()->getLocale() === 'tr' ? 'en_US' : 'tr_TR' }}">
<meta property="og:title" content="{{ __($projectSite ? 'project-site.title' : 'landing.meta.og_title') }}">
<meta property="og:description" content="{{ __($projectSite ? 'project-site.description' : 'landing.meta.og_description') }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $projectSite['heroImage'] ?? url('landing/approved/hero.webp') }}">
<meta property="og:image:width" content="1600">
<meta property="og:image:height" content="923">
<meta property="og:image:alt" content="{{ __('landing.meta.og_image_alt') }}">
<link rel="canonical" href="{{ $canonical }}">
@foreach ($projectSite['alternates'] ?? [] as $locale => $alternate)
<link rel="alternate" hreflang="{{ $locale }}" href="{{ $alternate }}">
@endforeach
<link rel="alternate" hreflang="x-default" href="{{ $projectSite['alternates']['tr'] ?? $canonical }}">
<link rel="icon" href="{{ asset('logo/favicon.ico') }}" sizes="any">
<link rel="icon" href="{{ asset('logo/favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('logo/favicon-16x16.png') }}" type="image/png" sizes="16x16">
<link rel="icon" href="{{ asset('logo/favicon-32x32.png') }}" type="image/png" sizes="32x32">
<link rel="icon" href="{{ asset('logo/favicon-48x48.png') }}" type="image/png" sizes="48x48">
<link rel="apple-touch-icon" href="{{ asset('logo/apple-touch-icon.png') }}">
@vite(['resources/css/app.css', 'resources/js/landing-motion.ts'])
</head>
<body class="mv-landing" id="top">
<a class="mv-skip" href="#icerik">{{ __('common.skip_to_content') }}</a>
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
  <defs>
    <clipPath id="mvHeroClip" clipPathUnits="objectBoundingBox">
      <path d="M 0.41 0 C 0.30 0.12 0.17 0.28 0.135 0.45 C 0.11 0.60 0.14 0.78 0.195 0.90 C 0.22 0.95 0.24 0.98 0.26 1 L 1 1 L 1 0 Z"/>
    </clipPath>
  </defs>
</svg>

<header class="mv-header" data-hero="header">
  <div class="mv-head">
    <a class="mv-logo" href="{{ $homeUrl }}" aria-label="{{ __('landing.header.logo_aria') }}">
      <img src="{{ asset('logo/logo-wordmark.svg') }}" alt="" width="148" height="34">
    </a>
    <nav class="mv-sections" aria-label="{{ __('landing.header.nav_aria') }}">
      <ul>
        <li><a class="mv-bar-link" href="#nasil-calisir">{{ __('landing.header.nav_how') }}</a></li>
        <li><a class="mv-bar-link" href="#temalar">{{ __('landing.header.nav_themes') }}</a></li>
        <li><a class="mv-bar-link" href="#ozellikler">{{ __('landing.header.nav_features') }}</a></li>
        @unless ($projectSite)
          <li><a class="mv-bar-link" href="#fiyatlandirma">{{ __('landing.header.nav_pricing') }}</a></li>
        @endunless
      </ul>
    </nav>
    <nav class="mv-actions" aria-label="{{ __($projectSite ? 'project-site.project_nav' : 'landing.header.account_aria') }}">
      <ul>
        @if ($projectSite)
          <li><a class="mv-btn mv-btn-primary mv-btn-compact" href="{{ $projectSite['repository'] }}">GitHub</a></li>
        @else
          <li><a class="mv-btn mv-btn-login mv-btn-compact" href="{{ route('find-business') }}">{{ __('landing.header.login') }}</a></li>
          <li><a class="mv-btn mv-btn-primary mv-btn-compact" href="{{ route('register') }}">{{ __('landing.header.register') }}</a></li>
        @endif
      </ul>
    </nav>
    @include('partials.locale-switcher', ['variant' => 'landing'])
  </div>
</header>

<main id="icerik" tabindex="-1">
  <section class="mv-hero" aria-labelledby="mv-h1">
    <div class="mv-hero-copy">
      <h1 id="mv-h1"><span class="mv-hero-line" data-hero="line1">{{ __('landing.hero.line1') }}</span><span class="mv-hero-line" data-hero="line2">{{ __('landing.hero.line2') }}</span></h1>
      <svg class="mv-underline" data-hero="underline" viewBox="0 0 320 24" aria-hidden="true" focusable="false">
        <path d="M6 15 C 90 7, 230 7, 314 13" fill="none" stroke="#C5F36B" stroke-width="9" stroke-linecap="round"/>
      </svg>
      <p class="mv-lead" data-hero="lead">{{ __($projectSite ? 'project-site.lead' : 'landing.hero.lead') }}</p>
      <div class="mv-hero-cta" data-hero="cta">
        <a class="mv-btn mv-btn-primary mv-btn-lg" href="{{ $startUrl }}">{{ __($projectSite ? 'project-site.quick_start' : 'landing.hero.cta_primary') }}
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <a class="mv-btn mv-btn-outline mv-btn-lg" href="#nasil-calisir">{{ __('landing.hero.cta_secondary') }}</a>
      </div>
      <ul class="mv-micro" data-hero="micro">
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><rect x="9" y="9" width="6" height="6" rx="1" fill="none" stroke="currentColor" stroke-width="2"/></svg>{{ __('landing.hero.micro1') }}</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v4h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>{{ __('landing.hero.micro2') }}</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/></svg>{{ __('landing.hero.micro3') }}</li>
      </ul>
    </div>
    <div class="mv-hero-photo">
      <picture>
        <source media="(max-width: 899px)" srcset="{{ asset('landing/approved/hero-small.webp') }}">
        <img src="{{ asset('landing/approved/hero.webp') }}" data-hero="photo" alt="{{ __('landing.hero_photo_alt') }}" width="1600" height="923" sizes="(min-width: 900px) 60vw, 100vw" loading="eager" fetchpriority="high" decoding="async">
      </picture>
      <p class="mv-demo-tag">{{ __('landing.demo_tag') }}</p>
    </div>
  </section>

  <section class="mv-steps" id="nasil-calisir" aria-labelledby="mv-h2-nasil">
    <div class="mv-steps-grid">
      <div class="mv-steps-intro" data-mv-reveal="block">
        <p class="mv-eyebrow">{{ __('landing.steps.eyebrow') }}</p>
        <h2 id="mv-h2-nasil">{{ __('landing.steps.title') }}</h2>
        <p>{{ __($projectSite ? 'project-site.steps_lead' : 'landing.steps.lead') }}</p>
      </div>
      <ol class="mv-step-cards" data-mv-reveal="steps">
        <li class="mv-step">
          <span class="mv-step-arrow" aria-hidden="true"><svg viewBox="0 0 20 20"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div class="mv-step-media">
            @if ($projectSite)
              <img class="mv-step-photo" src="{{ asset('landing/real/step-install.webp') }}" alt="{{ __('project-site.step_image') }}" width="1440" height="900" loading="lazy" decoding="async">
            @else
              <img class="mv-step-photo" src="{{ asset('landing/real/step-kayit.webp') }}" srcset="{{ asset('landing/real/step-kayit-small.webp') }} 480w, {{ asset('landing/real/step-kayit.webp') }} 680w" sizes="(min-width: 700px) 292px, 348px" alt="{{ __('landing.steps.step1_img_alt') }}" width="680" height="340" loading="lazy" decoding="async">
            @endif
            <span class="mv-num" aria-hidden="true">1</span>
          </div>
          <div class="mv-step-body">
            <h3>{{ __($projectSite ? 'project-site.step_title' : 'landing.steps.step1_title') }}</h3>
            <p>{{ __($projectSite ? 'project-site.step_text' : 'landing.steps.step1_text') }}</p>
          </div>
        </li>
        <li class="mv-step">
          <span class="mv-step-arrow" aria-hidden="true"><svg viewBox="0 0 20 20"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div class="mv-step-media">
            <img class="mv-step-photo" src="{{ asset('landing/real/step-menu.webp') }}" srcset="{{ asset('landing/real/step-menu-small.webp') }} 480w, {{ asset('landing/real/step-menu.webp') }} 680w" sizes="(min-width: 700px) 292px, 348px" alt="{{ __('landing.steps.step2_img_alt') }}" width="680" height="340" loading="lazy" decoding="async">
            <span class="mv-num" aria-hidden="true">2</span>
          </div>
          <div class="mv-step-body">
            <h3>{{ __('landing.steps.step2_title') }}</h3>
            <p>{{ __('landing.steps.step2_text') }}</p>
          </div>
        </li>
        <li class="mv-step">
          <div class="mv-step-media">
            <img class="mv-step-photo" src="{{ asset('landing/real/step-qr.webp') }}" srcset="{{ asset('landing/real/step-qr-small.webp') }} 480w, {{ asset('landing/real/step-qr.webp') }} 680w" sizes="(min-width: 700px) 292px, 348px" alt="{{ __('landing.steps.step3_img_alt') }}" width="680" height="340" loading="lazy" decoding="async">
            <span class="mv-num" aria-hidden="true">3</span>
          </div>
          <div class="mv-step-body">
            <h3>{{ __('landing.steps.step3_title') }}</h3>
            <p>{{ __('landing.steps.step3_text') }}</p>
          </div>
        </li>
      </ol>
    </div>
  </section>

  <section class="mv-showcase" aria-labelledby="mv-h2-panel">
    <div class="mv-band">
      <div class="mv-band-grid">
        <div class="mv-band-copy" data-mv-reveal="block">
          <p class="mv-eyebrow mv-eyebrow-dark">{{ __('landing.showcase.eyebrow') }}</p>
          <h2 id="mv-h2-panel">{{ __('landing.showcase.title') }}</h2>
          <svg class="mv-underline mv-underline-sm" viewBox="0 0 320 24" aria-hidden="true" focusable="false">
            <path d="M6 15 C 90 7, 230 7, 314 13" fill="none" stroke="#C5F36B" stroke-width="9" stroke-linecap="round"/>
          </svg>
          <p>{{ __('landing.showcase.lead') }}</p>
          <ul class="mv-checks">
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>{{ __('landing.showcase.check1_title') }}</strong> — {{ __('landing.showcase.check1_text') }}</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>{{ __('landing.showcase.check2_title') }}</strong> — {{ __('landing.showcase.check2_text') }}</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>{{ __('landing.showcase.check3_title') }}</strong> — {{ __('landing.showcase.check3_text') }}</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>{{ __('landing.showcase.check4_title') }}</strong> — {{ __('landing.showcase.check4_text') }}</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>{{ __('landing.showcase.check5_title') }}</strong> — {{ __('landing.showcase.check5_text') }}</span></li>
          </ul>
        </div>
        <div class="mv-device" data-mv-reveal="device">
          <svg class="mv-arc" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
            <g fill="none" stroke="#C5F36B" stroke-linecap="round">
              <path d="M 8 200 A 192 192 0 0 1 200 8" stroke-width="10" opacity="0.10"/>
              <path d="M 48 200 A 152 152 0 0 1 200 48" stroke-width="10" opacity="0.16"/>
              <path d="M 88 200 A 112 112 0 0 1 200 88" stroke-width="10" opacity="0.24"/>
            </g>
          </svg>
          <svg class="mv-rays" viewBox="0 0 100 100" aria-hidden="true" focusable="false">
            <g stroke="#C5F36B" stroke-width="7" stroke-linecap="round">
              <line x1="18" y1="30" x2="46" y2="22"/><line x1="12" y1="52" x2="44" y2="48"/>
              <line x1="20" y1="74" x2="50" y2="72"/>
            </g>
          </svg>
          <div class="mv-tablet" role="img" aria-label="{{ __('landing.showcase.device_aria') }}">
            <img src="{{ asset('landing/real/showcase-panel.webp') }}" srcset="{{ asset('landing/real/showcase-panel-small.webp') }} 640w, {{ asset('landing/real/showcase-panel.webp') }} 1280w" sizes="(min-width: 1120px) 850px, (min-width: 700px) calc(100vw - 100px), 320px" alt="" width="1280" height="889" loading="lazy" decoding="async">
          </div>
        </div>
      </div>
      @include('platform.landing._live')
    </div>
  </section>

  <section class="mv-themes" id="temalar" data-mv-themes aria-labelledby="mv-h2-tema">
    @include('platform.landing._gallery')
  </section>

  <section class="mv-benefits" id="ozellikler" aria-label="{{ __('landing.benefits.section_aria') }}">
    <h2 class="mv-sr" id="mv-h2-ozellik">{{ __('landing.benefits.section_aria') }}</h2>
    <ul class="mv-benefit-row" data-mv-reveal="benefits">
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg></span>
        <div><h3>{{ __('landing.benefits.title1') }}</h3><p>{{ __('landing.benefits.text1') }}</p></div>
      </li>
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l2.2 4.9L19 9l-3.6 3.4.9 5.1-4.3-2.5-4.3 2.5.9-5.1L4 9l4.8-1.1z"/></svg></span>
        <div><h3>{{ __('landing.benefits.title2') }}</h3><p>{{ __('landing.benefits.text2') }}</p></div>
      </li>
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v4h-4"/></svg></span>
        <div><h3>{{ __('landing.benefits.title3') }}</h3><p>{{ __('landing.benefits.text3') }}</p></div>
      </li>
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4.5" width="13" height="9" rx="1.5"/><path d="M6 17.5h8M9 13.5v4M17 9.5l3 0a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2z"/></svg></span>
        <div><h3>{{ __('landing.benefits.title4') }}</h3><p>{{ __('landing.benefits.text4') }}</p></div>
      </li>
    </ul>
  </section>

  @include('platform.landing._clarity')

@includeUnless($projectSite, 'platform.landing._pricing')

  <section class="mv-cta" aria-labelledby="mv-h2-cta">
    <div class="mv-cta-band" data-mv-reveal="cta">
      <div class="mv-cta-media" aria-hidden="true">
        <img src="{{ asset('landing/approved/food.webp') }}" alt="" width="600" height="600" loading="lazy" decoding="async">
      </div>
      <div class="mv-cta-copy">
        <h2 id="mv-h2-cta">{{ __($projectSite ? 'project-site.cta_title' : 'landing.cta.title') }}</h2>
        <p>{{ __($projectSite ? 'project-site.cta_text' : 'landing.cta.text') }}</p>
      </div>
      <div class="mv-scan">
        <span class="mv-scan-corner mv-sc-tl" aria-hidden="true"></span>
        <span class="mv-scan-corner mv-sc-tr" aria-hidden="true"></span>
        <span class="mv-scan-corner mv-sc-bl" aria-hidden="true"></span>
        <span class="mv-scan-corner mv-sc-br" aria-hidden="true"></span>
        <a class="mv-btn mv-btn-primary mv-btn-lg" href="{{ $startUrl }}">{{ __($projectSite ? 'project-site.quick_start' : 'landing.cta.button') }}
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
      </div>
    </div>
  </section>
</main>

<footer class="mv-footer">
  <div class="mv-footer-inner">
    <a class="mv-footer-brand" href="#top" aria-label="{{ __('landing.footer.brand_aria') }}">
      <img src="{{ asset('logo/logo-primary.svg') }}" alt="" width="180" height="68" loading="lazy" decoding="async">
    </a>
    <p class="mv-footer-desc">{{ __('landing.footer.desc') }}</p>
    <ul class="mv-footer-links">
      <li><a href="#nasil-calisir">{{ __('landing.header.nav_how') }}</a></li>
      <li><a href="#temalar">{{ __('landing.header.nav_themes') }}</a></li>
      <li><a href="#ozellikler">{{ __('landing.header.nav_features') }}</a></li>
      @if ($projectSite)
        <li><a href="{{ $projectSite['repository'] }}">GitHub</a></li>
        <li><a href="{{ $projectSite['documentation'] }}">{{ __('project-site.documentation') }}</a></li>
      @else
        <li><a href="#fiyatlandirma">{{ __('landing.header.nav_pricing') }}</a></li>
        <li><a href="https://github.com/yusuferdemyamali/qr-menu">{{ __('landing.footer.repository') }}</a></li>
        <li><a href="https://github.com/yusuferdemyamali/qr-menu/blob/main/README.md">{{ __('landing.footer.documentation') }}</a></li>
      @endif
      <li><a href="https://github.com/yusuferdemyamali">{{ __('landing.footer.maintainer') }}</a></li>
    </ul>
    <p class="mv-footer-year">{{ __('landing.footer.tagline', ['year' => now()->year]) }}</p>
  </div>
</footer>
</body>
</html>
