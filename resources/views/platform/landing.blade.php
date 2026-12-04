<!DOCTYPE html>
<html lang="tr" data-type="software">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="page-type" content="software">
<meta name="site-kind" content="software">
<title>menuvilla — İşletmenize özel QR menü</title>
<meta name="description" content="menuvilla: kafe ve restoranlar için QR kodla erişilen dijital menü ve tanıtım sayfası. İşletmenize özel menünüzü oluşturun, tarzınıza uygun temayı seçin, misafirlerinize QR kodla sunun.">
<meta name="theme-color" content="#18251C">
<meta property="og:type" content="website">
<meta property="og:locale" content="tr_TR">
<meta property="og:title" content="menuvilla — İşletmenize özel QR menü">
<meta property="og:description" content="Dijital menünüzü oluşturun, tarzınıza uygun temayı seçin, misafirlerinize QR kodla sunun.">
<meta property="og:image" content="{{ url('landing/approved/hero.webp') }}">
<meta property="og:image:width" content="1600">
<meta property="og:image:height" content="923">
<meta property="og:image:alt" content="Örnek kafe masası düzeni">
<link rel="icon" href="{{ asset('logo/favicon.ico') }}" sizes="any">
<link rel="icon" href="{{ asset('logo/favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('logo/favicon-16x16.png') }}" type="image/png" sizes="16x16">
<link rel="icon" href="{{ asset('logo/favicon-32x32.png') }}" type="image/png" sizes="32x32">
<link rel="icon" href="{{ asset('logo/favicon-48x48.png') }}" type="image/png" sizes="48x48">
<link rel="apple-touch-icon" href="{{ asset('logo/apple-touch-icon.png') }}">
@vite(['resources/css/app.css', 'resources/js/landing-motion.ts'])
</head>
<body class="mv-landing" id="top">
<a class="mv-skip" href="#icerik">İçeriğe atla</a>
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
  <defs>
    <clipPath id="mvHeroClip" clipPathUnits="objectBoundingBox">
      <path d="M 0.41 0 C 0.30 0.12 0.17 0.28 0.135 0.45 C 0.11 0.60 0.14 0.78 0.195 0.90 C 0.22 0.95 0.24 0.98 0.26 1 L 1 1 L 1 0 Z"/>
    </clipPath>
  </defs>
</svg>

<header class="mv-header" data-hero="header">
  <div class="mv-head">
    <a class="mv-logo" href="{{ route('home') }}" aria-label="menuvilla — Ana sayfa">
      <img src="{{ asset('logo/logo-wordmark.svg') }}" alt="" width="148" height="34">
    </a>
    <nav class="mv-sections" aria-label="Bölümler">
      <ul>
        <li><a class="mv-bar-link" href="#nasil-calisir">Nasıl çalışır</a></li>
        <li><a class="mv-bar-link" href="#temalar">Temalar</a></li>
        <li><a class="mv-bar-link" href="#ozellikler">Özellikler</a></li>
      </ul>
    </nav>
    <nav class="mv-actions" aria-label="Hesap işlemleri">
      <ul>
        <li><a class="mv-btn mv-btn-login mv-btn-compact" href="{{ route('find-business') }}">Giriş yap</a></li>
        <li><a class="mv-btn mv-btn-primary mv-btn-compact" href="{{ route('register') }}">Kayıt ol</a></li>
      </ul>
    </nav>
  </div>
</header>

<main id="icerik" tabindex="-1">
  <section class="mv-hero" aria-labelledby="mv-h1">
    <div class="mv-hero-copy">
      <h1 id="mv-h1"><span class="mv-hero-line" data-hero="line1">Masadan</span><span class="mv-hero-line" data-hero="line2">ekrana.</span></h1>
      <svg class="mv-underline" data-hero="underline" viewBox="0 0 320 24" aria-hidden="true" focusable="false">
        <path d="M6 15 C 90 7, 230 7, 314 13" fill="none" stroke="#C5F36B" stroke-width="9" stroke-linecap="round"/>
      </svg>
      <p class="mv-lead" data-hero="lead">Kafe ve restoranlar için modern, işletmenize özel dijital menü.</p>
      <div class="mv-hero-cta" data-hero="cta">
        <a class="mv-btn mv-btn-primary mv-btn-lg" href="{{ route('register') }}">Menünüzü oluşturun
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <a class="mv-btn mv-btn-outline mv-btn-lg" href="#nasil-calisir">Nasıl çalışır?</a>
      </div>
      <ul class="mv-micro" data-hero="micro">
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><rect x="9" y="9" width="6" height="6" rx="1" fill="none" stroke="currentColor" stroke-width="2"/></svg>Basılı kod aynı kalır</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v4h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>Panelden güncellenir</li>
        <li><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="2"/></svg>On hazır tema</li>
      </ul>
    </div>
    <div class="mv-hero-photo">
      <picture>
        <source media="(max-width: 899px)" srcset="{{ asset('landing/approved/hero-small.webp') }}">
        <img src="{{ asset('landing/approved/hero.webp') }}" data-hero="photo" alt="Örnek kafe masası düzeni — QR kod canlı menüye yönlendirmez" width="1600" height="923" sizes="(min-width: 900px) 60vw, 100vw" loading="eager" fetchpriority="high" decoding="async">
      </picture>
      <p class="mv-demo-tag">Örnek düzen</p>
    </div>
  </section>

  <section class="mv-steps" id="nasil-calisir" aria-labelledby="mv-h2-nasil">
    <div class="mv-steps-grid">
      <div class="mv-steps-intro" data-mv-reveal="block">
        <p class="mv-eyebrow">Nasıl çalışır?</p>
        <h2 id="mv-h2-nasil">Üç adımda menünüz hazır.</h2>
        <p>Kaydınızı oluşturun, menünüzü girin, QR kodunuzu yerleştirin.</p>
      </div>
      <ol class="mv-step-cards" data-mv-reveal="steps">
        <li class="mv-step">
          <span class="mv-step-arrow" aria-hidden="true"><svg viewBox="0 0 20 20"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div class="mv-step-media">
            <img class="mv-step-photo" src="{{ asset('landing/real/step-kayit.webp') }}" srcset="{{ asset('landing/real/step-kayit-small.webp') }} 480w, {{ asset('landing/real/step-kayit.webp') }} 680w" sizes="(min-width: 700px) 292px, 348px" alt="Örnek işletme kayıt ekranı: İşletme oluştur formu" width="680" height="340" loading="lazy" decoding="async">
            <span class="mv-num" aria-hidden="true">1</span>
          </div>
          <div class="mv-step-body">
            <h3>İşletmenizi kaydedin.</h3>
            <p>Adınızı ve size özel adresinizi oluşturun; kaydınız tamamlanınca paneliniz açılır.</p>
          </div>
        </li>
        <li class="mv-step">
          <span class="mv-step-arrow" aria-hidden="true"><svg viewBox="0 0 20 20"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div class="mv-step-media">
            <img class="mv-step-photo" src="{{ asset('landing/real/step-menu.webp') }}" srcset="{{ asset('landing/real/step-menu-small.webp') }} 480w, {{ asset('landing/real/step-menu.webp') }} 680w" sizes="(min-width: 700px) 292px, 348px" alt="Örnek menü yönetimi ekranı: ürün, fiyat ve Tükendi durumu" width="680" height="340" loading="lazy" decoding="async">
            <span class="mv-num" aria-hidden="true">2</span>
          </div>
          <div class="mv-step-body">
            <h3>Menünüzü oluşturun.</h3>
            <p>Kategori, ürün, fotoğraf, fiyat ve “Tükendi” durumunu panelden düzenleyin.</p>
          </div>
        </li>
        <li class="mv-step">
          <div class="mv-step-media">
            <img class="mv-step-photo" src="{{ asset('landing/real/step-qr.webp') }}" srcset="{{ asset('landing/real/step-qr-small.webp') }} 480w, {{ asset('landing/real/step-qr.webp') }} 680w" sizes="(min-width: 700px) 292px, 348px" alt="Örnek QR kodu ekranı: menü adresi ve indirilebilir kod" width="680" height="340" loading="lazy" decoding="async">
            <span class="mv-num" aria-hidden="true">3</span>
          </div>
          <div class="mv-step-body">
            <h3>QR kodunuzu paylaşın.</h3>
            <p>Kodunuzu PNG ya da SVG olarak indirip masaya ve girişe yerleştirin.</p>
          </div>
        </li>
      </ol>
    </div>
  </section>

  <section class="mv-showcase" aria-labelledby="mv-h2-panel">
    <div class="mv-band">
      <div class="mv-band-grid">
        <div class="mv-band-copy" data-mv-reveal="block">
          <p class="mv-eyebrow mv-eyebrow-dark">İşletme paneli</p>
          <h2 id="mv-h2-panel">Menünüz sizin kontrolünüzde.</h2>
          <svg class="mv-underline mv-underline-sm" viewBox="0 0 320 24" aria-hidden="true" focusable="false">
            <path d="M6 15 C 90 7, 230 7, 314 13" fill="none" stroke="#C5F36B" stroke-width="9" stroke-linecap="round"/>
          </svg>
          <p>Fiyat, fotoğraf ve durum değişir; masadaki kod değişmez.</p>
          <ul class="mv-checks">
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>Ürün ve kategori</strong> — ürün ve kategorileri panelden yönetin.</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>Fiyat ve “Tükendi”</strong> — durumu anında güncellenir.</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>Ürün fotoğrafları</strong> — her ürüne görsel ekleyin.</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>Profil ve sayfalar</strong> — işletme profili ve tanıtım sayfaları.</span></li>
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>QR kodu</strong> — PNG ya da SVG olarak indirin.</span></li>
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
          <div class="mv-tablet" role="img" aria-label="Örnek yönetim paneli: menü yönetimi, ürünler, fiyatlar ve Tükendi durumu">
            <img src="{{ asset('landing/real/showcase-panel.webp') }}" srcset="{{ asset('landing/real/showcase-panel-small.webp') }} 640w, {{ asset('landing/real/showcase-panel.webp') }} 1280w" sizes="(min-width: 1120px) 850px, (min-width: 700px) calc(100vw - 100px), 320px" alt="" width="1280" height="889" loading="lazy" decoding="async">
          </div>
        </div>
      </div>
      @include('platform.landing._live')
    </div>
  </section>

  <section class="mv-themes" id="temalar" data-mv-themes aria-labelledby="mv-h2-tema">
    <div class="mv-themes-grid">
      <div class="mv-themes-copy" data-mv-reveal="block">
        <p class="mv-eyebrow">Tema seçimi</p>
        <h2 id="mv-h2-tema">İşletmenizin tarzına uygun tema.</h2>
        <p>Aynı menü, üç ayrı görünüm. İçeriğiniz değişmez.</p>
        <p class="mv-demo-note">Görseller, örnek “Avlu” menüsünün gerçek ekranlarıdır.</p>
        <fieldset class="mv-pick-group" data-mv-theme-controls hidden>
          <legend class="mv-sr">Tema seçin — aynı Avlu içeriği</legend>
          <label class="mv-pick"><input type="radio" name="mv-theme" value="minimal" data-mv-theme-choice checked><span>Minimal</span></label>
          <label class="mv-pick"><input type="radio" name="mv-theme" value="premium" data-mv-theme-choice><span>Premium</span></label>
          <label class="mv-pick"><input type="radio" name="mv-theme" value="cafe" data-mv-theme-choice><span>Cafe</span></label>
        </fieldset>
        <a class="mv-btn mv-btn-outline" href="#tema-ornekleri">Temaları inceleyin</a>
      </div>
      <div class="mv-tiles" id="tema-ornekleri" data-mv-reveal="tiles" tabindex="-1">
        <figure class="mv-tile mv-tile-minimal">
          <span class="mv-phone-frame"><span class="mv-notch" aria-hidden="true"></span><img src="{{ asset('landing/real/theme-minimal.webp') }}" srcset="{{ asset('landing/real/theme-minimal-small.webp') }} 440w, {{ asset('landing/real/theme-minimal.webp') }} 640w" sizes="(min-width: 900px) 225px, (min-width: 700px) 250px, 278px" alt="Örnek Minimal tema: örnek Avlu menüsünün gerçek ekranı" width="640" height="960" loading="lazy" decoding="async"></span>
          <figcaption><span>Minimal</span></figcaption>
        </figure>
        <figure class="mv-tile mv-tile-premium">
          <span class="mv-phone-frame"><span class="mv-notch" aria-hidden="true"></span><img src="{{ asset('landing/real/theme-premium.webp') }}" srcset="{{ asset('landing/real/theme-premium-small.webp') }} 440w, {{ asset('landing/real/theme-premium.webp') }} 640w" sizes="(min-width: 900px) 225px, (min-width: 700px) 250px, 278px" alt="Örnek Premium tema: örnek Avlu menüsünün gerçek ekranı" width="640" height="960" loading="lazy" decoding="async"></span>
          <figcaption><span>Premium</span></figcaption>
        </figure>
        <figure class="mv-tile mv-tile-cafe">
          <span class="mv-phone-frame"><span class="mv-notch" aria-hidden="true"></span><img src="{{ asset('landing/real/theme-cafe.webp') }}" srcset="{{ asset('landing/real/theme-cafe-small.webp') }} 440w, {{ asset('landing/real/theme-cafe.webp') }} 640w" sizes="(min-width: 900px) 225px, (min-width: 700px) 250px, 278px" alt="Örnek Cafe tema: örnek Avlu menüsünün gerçek ekranı" width="640" height="960" loading="lazy" decoding="async"></span>
          <figcaption><span>Cafe</span></figcaption>
        </figure>
      </div>
      @include('platform.landing._theme-detail')
    </div>
  </section>

  <section class="mv-benefits" id="ozellikler" aria-label="Öne çıkan özellikler">
    <h2 class="mv-sr" id="mv-h2-ozellik">Öne çıkan özellikler</h2>
    <ul class="mv-benefit-row" data-mv-reveal="benefits">
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg></span>
        <div><h3>Her masada erişim.</h3><p>Misafir QR kodu okutur, menü anında açılır.</p></div>
      </li>
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l2.2 4.9L19 9l-3.6 3.4.9 5.1-4.3-2.5-4.3 2.5.9-5.1L4 9l4.8-1.1z"/></svg></span>
        <div><h3>Kendi tarzınız.</h3><p>On hazır temadan size uyanı seçin.</p></div>
      </li>
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v4h-4"/></svg></span>
        <div><h3>Daima güncel.</h3><p>Fiyat ve durumu panelden değiştirin.</p></div>
      </li>
      <li>
        <span class="mv-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4.5" width="13" height="9" rx="1.5"/><path d="M6 17.5h8M9 13.5v4M17 9.5l3 0a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2z"/></svg></span>
        <div><h3>Tüm cihazlarda.</h3><p>Menü telefonda ve bilgisayarda okunur.</p></div>
      </li>
    </ul>
  </section>

  @include('platform.landing._clarity')

  <section class="mv-cta" aria-labelledby="mv-h2-cta">
    <div class="mv-cta-band" data-mv-reveal="cta">
      <div class="mv-cta-media" aria-hidden="true">
        <img src="{{ asset('landing/approved/food.webp') }}" alt="" width="600" height="600" loading="lazy" decoding="async">
      </div>
      <div class="mv-cta-copy">
        <h2 id="mv-h2-cta">Menünüzü bugün dijitale taşıyın.</h2>
        <p>Kaydınızı oluşturun, menünüzü girin, QR kodunuzu yerleştirin.</p>
      </div>
      <div class="mv-scan">
        <span class="mv-scan-corner mv-sc-tl" aria-hidden="true"></span>
        <span class="mv-scan-corner mv-sc-tr" aria-hidden="true"></span>
        <span class="mv-scan-corner mv-sc-bl" aria-hidden="true"></span>
        <span class="mv-scan-corner mv-sc-br" aria-hidden="true"></span>
        <a class="mv-btn mv-btn-primary mv-btn-lg" href="{{ route('register') }}">Hemen kayıt ol
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
      </div>
    </div>
  </section>
</main>

<footer class="mv-footer">
  <div class="mv-footer-inner">
    <a class="mv-footer-brand" href="#top" aria-label="menuvilla — Yeni nesil menü, başa dön">
      <img src="{{ asset('logo/logo-primary.svg') }}" alt="" width="180" height="68" loading="lazy" decoding="async">
    </a>
    <p class="mv-footer-desc">Kafe ve restoranlar için QR menü.</p>
    <ul class="mv-footer-links">
      <li><a href="#nasil-calisir">Nasıl çalışır</a></li>
      <li><a href="#temalar">Temalar</a></li>
      <li><a href="#ozellikler">Özellikler</a></li>
    </ul>
    <p class="mv-footer-year">© {{ now()->year }} menuvilla — Yeni nesil menü</p>
  </div>
</footer>
</body>
</html>
