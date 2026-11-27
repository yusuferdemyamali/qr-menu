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
<link rel="icon" href="{{ asset('logo/favicon.ico') }}" sizes="any">
<link rel="icon" href="{{ asset('logo/favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('logo/favicon-16x16.png') }}" type="image/png" sizes="16x16">
<link rel="icon" href="{{ asset('logo/favicon-32x32.png') }}" type="image/png" sizes="32x32">
<link rel="icon" href="{{ asset('logo/favicon-48x48.png') }}" type="image/png" sizes="48x48">
<link rel="apple-touch-icon" href="{{ asset('logo/apple-touch-icon.png') }}">
@vite('resources/css/app.css')
</head>
<body class="mv-landing" id="top">
<a class="mv-skip" href="#icerik">İçeriğe atla</a>

<header class="mv-header">
  <div class="mv-wrap wrap mv-head">
    <a class="mv-logo" href="{{ route('home') }}" aria-label="menuvilla — Ana sayfa">
      <img src="{{ asset('logo/logo-wordmark.svg') }}" alt="" width="148" height="34">
    </a>
    <nav class="mv-actions" aria-label="Hesap işlemleri">
      <ul>
        <li><a class="mv-btn mv-btn-ghost mv-btn-compact" href="{{ route('find-business') }}">Giriş yap</a></li>
        <li><a class="mv-btn mv-btn-primary mv-btn-compact" href="{{ route('register') }}">Kayıt ol</a></li>
      </ul>
    </nav>
    <nav class="mv-sections" aria-label="Bölümler">
      <ul>
        <li><a class="mv-bar-link" href="#nasil-calisir">Nasıl çalışır</a></li>
        <li><a class="mv-bar-link" href="#temalar">Temalar</a></li>
        <li><a class="mv-bar-link" href="#ozellikler">Özellikler</a></li>
      </ul>
    </nav>
  </div>
</header>

<main id="icerik" tabindex="-1">
  <section class="mv-hero" aria-labelledby="mv-h1">
    <div class="mv-wrap wrap">
      <div class="mv-hero-grid">
        <div class="mv-hero-copy">
          <h1 id="mv-h1">İşletmenize özel QR menü</h1>
          <p class="mv-lead">Dijital menünüzü oluşturun, temanızı seçin, QR kodla sunun.</p>
          <div class="mv-hero-cta">
            <a class="mv-btn mv-btn-primary" href="{{ route('register') }}">Menünüzü oluşturun</a>
            <a class="mv-btn mv-btn-quiet" href="#temalar">Örnek menüleri inceleyin</a>
          </div>
        </div>
        <figure class="mv-stage" aria-labelledby="mv-stage-legend">
          <div class="mv-stage-frame">
          <span class="mv-corner mv-corner-tl" aria-hidden="true"></span>
          <span class="mv-corner mv-corner-tr" aria-hidden="true"></span>
          <span class="mv-corner mv-corner-bl" aria-hidden="true"></span>
          <span class="mv-corner mv-corner-br" aria-hidden="true"></span>
          <div class="mv-stage-body">
            <div class="mv-qr-card">
              <p class="mv-qr-head">
                <img src="{{ asset('logo/icon-digital-scan.svg') }}" alt="" width="24" height="24" loading="eager" decoding="async">
                <span><strong>Örnek QR kodu</strong><small>Canlı menüye yönlendirmez</small></span>
              </p>
              <img class="mv-qr-code" src="{{ asset('landing/demo-qr.svg') }}" alt="" width="160" height="160" loading="eager" decoding="async">
            </div>
            <svg class="mv-handoff" viewBox="0 0 32 16" aria-hidden="true">
              <path d="M2 8 H26 M20 3 L27 8 L20 13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <div class="mv-menu-shot">
              <img src="{{ asset('landing/menu-hero.webp') }}" alt="Örnek Cafe teması (cafe): üst bölümde işletme fotoğrafı ve ürün listesi" width="720" height="1060" loading="eager" fetchpriority="high" decoding="async">
            </div>
          </div>
          </div>
          <figcaption class="mv-stage-legend" id="mv-stage-legend">Örnek menü • Avlu</figcaption>
        </figure>
      </div>
    </div>
  </section>

  <section class="mv-band" id="nasil-calisir" aria-labelledby="mv-h2-nasil">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-nasil">Üç adımda yayında</h2>
      <p class="mv-section-lead">Kayıttan QR koduna kadar hepsi bu sayfadan başlar.</p>
      <ol class="mv-steps">
        <li>
          <span class="mv-step-no" aria-hidden="true">01</span>
          <h3>İşletmenizi oluşturun</h3>
          <p>Adınızı ve size özel adresinizi belirleyin; kaydınız tamamlanınca yayına başlayın.</p>
        </li>
        <li>
          <span class="mv-step-no" aria-hidden="true">02</span>
          <h3>Menünüzü düzenleyin</h3>
          <p>Kendi adresinizden giriş yapın; kategori, ürün, fotoğraf, fiyat ve “tükendi” durumunu dilediğinizde güncelleyin.</p>
        </li>
        <li>
          <span class="mv-step-no" aria-hidden="true">03</span>
          <h3>QR kodunuzu paylaşın</h3>
          <p>Menünüze özel kodu PNG ya da SVG olarak indirin; masa, giriş ve vitrine yerleştirin. Menü değişse bile aynı kod çalışır.</p>
        </li>
      </ol>
    </div>
  </section>

  <section class="mv-section" id="temalar" aria-labelledby="mv-h2-tema">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-tema">İşletmenizin tarzına uygun tema</h2>
      <p class="mv-section-lead">Üç hazır temadan birini seçin. Menünüzü QR kodla paylaşın, fiyatları dilediğinizde güncelleyin. Görseller, hayalî “Avlu” işletmesinin örnek menüsüdür.</p>
      <ul class="mv-gallery">
        <li>
          <article class="mv-specimen" aria-label="Örnek Sade tema (minimal)">
            <h3>Sade</h3>
            <p>Sade liste düzeni; yoğun menülerde hızlı okunur.</p>
            <img src="{{ asset('landing/themes/minimal.webp') }}" alt="Örnek Sade tema görünümü (minimal): sade ürün listesi" width="640" height="960" loading="lazy" decoding="async">
          </article>
        </li>
        <li>
          <article class="mv-specimen" aria-label="Örnek Şık tema (premium)">
            <h3>Şık</h3>
            <p>Koyu zeminli vitrin; özenli sunum için.</p>
            <img src="{{ asset('landing/themes/premium.webp') }}" alt="Örnek Şık tema görünümü (premium): koyu zeminli ürün kartları" width="640" height="960" loading="lazy" decoding="async">
          </article>
        </li>
        <li>
          <article class="mv-specimen" aria-label="Örnek Cafe tema (cafe)">
            <h3>Cafe</h3>
            <p>Fotoğraflı sıcak kartlar; günlük menü için.</p>
            <img src="{{ asset('landing/themes/cafe.webp') }}" alt="Örnek Cafe tema görünümü (cafe): fotoğraflı sıcak ürün kartları" width="640" height="960" loading="lazy" decoding="async">
          </article>
        </li>
      </ul>
    </div>
  </section>

  <section class="mv-section" id="ozellikler" aria-labelledby="mv-h2-ozellik">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-ozellik">Neler yapabilirsiniz</h2>
      <p class="mv-section-lead">Menü, profil, sayfa ve QR kodu tek panelden yönetin.</p>
      <ul class="mv-features">
        <li>
          <span class="mv-feature-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
          </span>
          <div>
            <h3>Menü yönetimi</h3>
            <p>Kategori ve ürün ekleyin; fotoğraf, fiyat ve “tükendi” durumunu dilediğinizde güncelleyin.</p>
          </div>
        </li>
        <li>
          <span class="mv-feature-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 4v3M12 17v3M4 12h3M17 12h3"/></svg>
          </span>
          <div>
            <h3>Tema seçimi</h3>
            <p>Sade, Şık ve Cafe arasından işletmenize uyan görünümü seçin.</p>
          </div>
        </li>
        <li>
          <span class="mv-feature-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/></svg>
          </span>
          <div>
            <h3>İşletme profili ve adresi</h3>
            <p>Adınız, açıklamanız ve size özel adresiniz tek sayfada yayınlanır.</p>
          </div>
        </li>
        <li>
          <span class="mv-feature-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11H4zM8 21h8"/></svg>
          </span>
          <div>
            <h3>Tanıtım sayfaları</h3>
            <p>Hikâyenizi ve duyurularınızı ayrı sayfalarda toplayın, menüye bağlayın.</p>
          </div>
        </li>
        <li>
          <span class="mv-feature-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M9 9h6v6H9zM4 9h2M4 15h2M18 9h2M18 15h2M9 4v2M15 4v2M9 18v2M15 18v2"/></svg>
          </span>
          <div>
            <h3>QR kodu</h3>
            <p>Menünüze özel kodu PNG ya da SVG olarak indirin, yazdırıp dilediğiniz yere koyun.</p>
          </div>
        </li>
      </ul>
    </div>
  </section>

  <section class="mv-closer" aria-labelledby="mv-h2-cta">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-cta">Menünüzü yayına alın</h2>
      <p>Kaydınızı oluşturun, menünüzü girin, QR kodunuzu yerleştirin.</p>
      <a class="mv-btn mv-btn-primary" href="{{ route('register') }}">Kayıt ol</a>
    </div>
  </section>
</main>

<footer class="mv-footer">
  <div class="mv-wrap wrap mv-footer-inner">
    <a class="mv-footer-brand" href="#top" aria-label="Menuvilla — Yeni nesil menü, başa dön">
      <img src="{{ asset('logo/logo-primary-dark.svg') }}" alt="" width="180" height="70">
    </a>
    <p>Kafe ve restoranlar için QR menü.</p>
    <p>© {{ now()->year }} menuvilla — Yeni nesil menü</p>
    <ul class="mv-footer-links">
      <li><a href="{{ route('register') }}">Kayıt ol</a></li>
      <li><a href="{{ route('find-business') }}">Giriş yap</a></li>
      <li><a href="#top">Başa dön</a></li>
    </ul>
  </div>
</footer>
</body>
</html>
