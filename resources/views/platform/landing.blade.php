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
    <nav class="mv-sections" aria-label="Bölümler">
      <ul>
        <li><a class="mv-bar-link" href="#nasil-calisir">Nasıl çalışır</a></li>
        <li><a class="mv-bar-link" href="#temalar">Temalar</a></li>
        <li><a class="mv-bar-link" href="#ozellikler">Özellikler</a></li>
      </ul>
    </nav>
    <nav class="mv-actions" aria-label="Hesap işlemleri">
      <ul>
        <li><a class="mv-btn mv-btn-ghost mv-btn-compact" href="{{ route('find-business') }}">Giriş yap</a></li>
        <li><a class="mv-btn mv-btn-primary mv-btn-compact" href="{{ route('register') }}">Kayıt ol</a></li>
      </ul>
    </nav>
  </div>
</header>

<main id="icerik" tabindex="-1">
  <section class="mv-mast" aria-labelledby="mv-h1">
    <div class="mv-wrap wrap">
      <h1 id="mv-h1">Masadan ekrana.</h1>
      <div class="mv-mast-row">
        <div class="mv-mast-lead">
          <p class="mv-lead">Kafe ve restoranlar için QR menü. Menünüzü panelden güncelleyin, aynı kodla sunun.</p>
        </div>
        <div class="mv-mast-cta">
          <a class="mv-btn mv-btn-primary mv-btn-lg" href="{{ route('register') }}">Menünüzü oluşturun</a>
          <a class="mv-btn mv-btn-quiet" href="#temalar">Örnek menüleri inceleyin</a>
        </div>
      </div>
    </div>
  </section>

  <section class="mv-stage-sec" aria-label="Masadaki QR koddan açılan örnek menü">
    <figure class="mv-stage" aria-labelledby="mv-stage-legend">
      <span class="mv-corner mv-corner-tl" aria-hidden="true"></span>
      <span class="mv-corner mv-corner-tr" aria-hidden="true"></span>
      <span class="mv-corner mv-corner-bl" aria-hidden="true"></span>
      <span class="mv-corner mv-corner-br" aria-hidden="true"></span>
      <div class="mv-stage-photo">
        <img src="{{ asset('landing/masa-fotograf.webp') }}" alt="Ahşap kafe masasında kahve ve kruvasan" width="600" height="600" loading="eager" fetchpriority="high" decoding="async">
        <div class="mv-print">
          <img class="mv-print-qr" src="{{ asset('landing/demo-qr.svg') }}" alt="" width="148" height="148" loading="eager" decoding="async">
          <p><strong>Örnek QR kodu</strong><small>Canlı menüye yönlendirmez</small></p>
        </div>
      </div>
      <div class="mv-stage-menu">
        <div class="mv-phone">
          <img src="{{ asset('landing/menu-hero.webp') }}" alt="Örnek Cafe teması (cafe): üst bölümde işletme fotoğrafı ve ürün listesi" width="720" height="1060" loading="eager" decoding="async">
        </div>
        <div class="mv-stage-note" id="mv-stage-legend">
          <span class="mv-rule" aria-hidden="true"></span>
          <p class="mv-note-title">Okut, menü açılsın.</p>
          <p class="mv-note-text">Örnek Cafe teması — hayalî “Avlu” işletmesinin menüsü. Kod ve menü yalnızca görseldir.</p>
        </div>
      </div>
    </figure>
  </section>

  <section class="mv-duo-sec" id="nasil-calisir" aria-labelledby="mv-h2-nasil">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-nasil">Basılı kod aynı kalır, menü değişir</h2>
      <p class="mv-section-lead">QR kodu bir kez yazdırırsınız; fiyat, fotoğraf ve “tükendi” durumunu panelden güncellersiniz. Menü değişse bile masadaki kod çalışır.</p>
      <div class="mv-duo">
        <div class="mv-duo-static">
          <img src="{{ asset('landing/demo-qr.svg') }}" alt="" width="160" height="160" loading="lazy" decoding="async">
          <h3>Aynı kod</h3>
          <p>Masa, giriş ve vitrinde kalır. PNG ya da SVG olarak indirirsiniz.</p>
        </div>
        <svg class="mv-duo-arrow" viewBox="0 0 32 32" aria-hidden="true">
          <path d="M6 16 H26 M20 10 L26 16 L20 22" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <div class="mv-duo-live">
          <ul class="mv-duo-lines" aria-label="Örnek Avlu menüsünden iki satır.">
            <li><span class="mv-dish">Flat white</span><span class="mv-price">₺140,00</span></li>
            <li><span class="mv-dish">Filtre kahve</span><span class="mv-price">₺115,00</span><em class="mv-soldout">Tükendi</em></li>
          </ul>
          <h3>Değişen içerik</h3>
          <p>Fiyat ve “tükendi” durumu panelden güncellenir.</p>
        </div>
      </div>
      <ol class="mv-start">
        <li>
          <h3>İşletmenizi oluşturun</h3>
          <p>Adınızı ve size özel adresinizi belirleyin; kaydınız tamamlanınca yayına başlayın.</p>
        </li>
        <li>
          <h3>Menünüzü düzenleyin</h3>
          <p>Kendi adresinizden giriş yapın; kategori, ürün, fotoğraf, fiyat ve “tükendi” durumunu dilediğinizde güncelleyin.</p>
        </li>
        <li>
          <h3>QR kodunuzu paylaşın</h3>
          <p>Yazdırıp masa, giriş ve vitrine yerleştirin.</p>
        </li>
      </ol>
    </div>
  </section>

  <section class="mv-themes" id="temalar" aria-labelledby="mv-h2-tema">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-tema">Aynı menü, üç ayrı karakter</h2>
      <p class="mv-section-lead">Üç hazır temadan birini seçin; menü içeriğiniz değişmez, görünümü değişir. Görseller hayalî “Avlu” işletmesinin gerçek tema ekranlarıdır, müşteri örneği değildir.</p>
      <div class="mv-exhibit">
        <article class="mv-ex-main" aria-label="Örnek Cafe tema (cafe)">
          <div class="mv-ex-cap">
            <h3>Fotoğraflı — Cafe</h3>
            <p>Günlük menü ve sıcak sunum için; fotoğraflar önde.</p>
          </div>
          <img src="{{ asset('landing/themes/cafe.webp') }}" alt="Örnek Cafe tema görünümü (cafe): fotoğraflı sıcak ürün kartları" width="640" height="960" loading="lazy" decoding="async">
        </article>
        <div class="mv-ex-side">
          <article class="mv-ex-dark" aria-label="Örnek Şık tema (premium)">
            <div class="mv-ex-cap">
              <h3>Koyu vitrin — Şık</h3>
              <p>Özenli akşam sunumu için.</p>
            </div>
            <img src="{{ asset('landing/themes/premium.webp') }}" alt="Örnek Şık tema görünümü (premium): koyu zeminli ürün kartları" width="640" height="960" loading="lazy" decoding="async">
          </article>
          <article class="mv-ex-plain" aria-label="Örnek Sade tema (minimal)">
            <div class="mv-ex-cap">
              <h3>Hızlı liste — Sade</h3>
              <p>Yoğun menülerde hızlı okunur.</p>
            </div>
            <img src="{{ asset('landing/themes/minimal.webp') }}" alt="Örnek Sade tema görünümü (minimal): sade ürün listesi" width="640" height="960" loading="lazy" decoding="async">
          </article>
        </div>
      </div>
    </div>
  </section>

  <section class="mv-feats" id="ozellikler" aria-labelledby="mv-h2-ozellik">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-ozellik">Tek panelde yönetin</h2>
      <p class="mv-section-lead">Menü, profil, sayfa ve QR kodu — hepsi kendi adresinizdeki panelde. <a href="#nasil-calisir">Nasıl çalıştığını yukarıda görün.</a></p>
      <dl class="mv-rows">
        <div>
          <dt>Menü yönetimi</dt>
          <dd>Kategori ve ürün ekleyin; fotoğraf, fiyat ve “tükendi” durumunu dilediğinizde güncelleyin.</dd>
        </div>
        <div>
          <dt>Tema seçimi</dt>
          <dd>Sade, Şık ve Cafe arasından işletmenize uyan görünümü seçin; menü içeriğiniz değişmez.</dd>
        </div>
        <div>
          <dt>İşletme profili ve adresi</dt>
          <dd>Adınız, açıklamanız ve size özel adresiniz tek sayfada yayınlanır.</dd>
        </div>
        <div>
          <dt>Tanıtım sayfaları</dt>
          <dd>Hikâyenizi ve duyurularınızı ayrı sayfalarda toplayın, menüye bağlayın.</dd>
        </div>
        <div>
          <dt>QR kodu</dt>
          <dd>Menünüze özel kodu PNG ya da SVG olarak indirin, yazdırıp dilediğiniz yere koyun.</dd>
        </div>
      </dl>
    </div>
  </section>

  <section class="mv-closer" aria-labelledby="mv-h2-cta">
    <div class="mv-wrap wrap">
      <h2 id="mv-h2-cta">Menünüzü yayına alın</h2>
      <p>Kaydınızı oluşturun, menünüzü girin, QR kodunuzu yerleştirin. Bugün okutulan kod, yarın da aynı kalır.</p>
      <a class="mv-btn mv-btn-primary mv-btn-lg" href="{{ route('register') }}">Kayıt ol</a>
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
    <p class="mv-credit">Masa fotoğrafı: <a href="https://unsplash.com/photos/a-cup-of-coffee-and-a-croissant-on-a-wooden-table-fCUHx-iVGBE">Fajar Imani Firdaus</a> — Unsplash Lisansı. Örnek menüler hayalî “Avlu” işletmesinindir.</p>
    <ul class="mv-footer-links">
      <li><a href="{{ route('register') }}">Kayıt ol</a></li>
      <li><a href="{{ route('find-business') }}">Giriş yap</a></li>
      <li><a href="#top">Başa dön</a></li>
    </ul>
  </div>
</footer>
</body>
</html>
