{{-- Şeffaf menü bilgisi — faydalar ile son çağrı arasında.
     CSS-only 3 radyo: JS yoksa da çalışır, seçim örnek Fırın Tostu kartında
     ilgili satırı vurgular. --}}
<section class="mv-clarity" aria-labelledby="mv-h2-seffaf">
  <div class="mv-clarity-grid">
    <div class="mv-clarity-copy">
      <p class="mv-eyebrow">Şeffaf menü</p>
      <h2 id="mv-h2-seffaf">İçinde ne varsa menüde o görünsün.</h2>
      <p class="mv-clarity-lead">Restoran menüsü ya da kafe menüsü hazırlarken ürünlerinize içerik bilgisi, alerjen bilgisi ve porsiyon başına kalori bilgisi ekleyin.</p>
      <p class="mv-clarity-save">Yönetim panelinde kaydettiğiniz bilgiler dijital menünüze anında yansır. Misafirler QR menüyü açtığında güncel bilgileri ürün detayında görür.</p>
      <fieldset class="mv-cl-pick">
        <legend>Vurgulanacak bilgiyi seçin — örnek Fırın Tostu kartı</legend>
        <label class="mv-cl-opt"><input type="radio" name="mv-clarity" id="mv-cl-icerik" value="icerik" checked><span class="mv-cl-lb-full">İçerik bilgisi</span><span class="mv-cl-lb-short">İçerik</span></label>
        <label class="mv-cl-opt"><input type="radio" name="mv-clarity" id="mv-cl-alerjen" value="alerjen"><span class="mv-cl-lb-full">Alerjen bilgisi</span><span class="mv-cl-lb-short">Alerjen</span></label>
        <label class="mv-cl-opt"><input type="radio" name="mv-clarity" id="mv-cl-kalori" value="kalori"><span class="mv-cl-lb-full">Kalori bilgisi</span><span class="mv-cl-lb-short">Kalori</span></label>
      </fieldset>
      <div class="mv-cl-card">
        <p class="mv-cl-name">Fırın Tostu</p>
        <dl class="mv-cl-rows">
          <div class="mv-cl-row mv-cl-row-icerik">
            <dt>İçindekiler</dt>
            <dd>Ekşi maya ekmeği, kaşar peyniri, domates.</dd>
          </div>
          <div class="mv-cl-row mv-cl-row-alerjen">
            <dt>Alerjenler</dt>
            <dd>Gluten içeren tahıllar, Süt ve süt ürünleri</dd>
          </div>
          <div class="mv-cl-row mv-cl-row-kalori">
            <dt>Kalori</dt>
            <dd>420 kcal</dd>
          </div>
        </dl>
      </div>
      <p class="mv-clarity-note">Bu bilgiler misafirlerin bilinçli seçim yapmasına yardımcı olur ve işletmenizin güncel mevzuata uyum sürecini destekler.</p>
    </div>
    <div class="mv-clarity-media">
      <figure class="mv-clarity-shot mv-clarity-shot--panel">
        <figcaption>Yönetim panelinde bir kez yazın</figcaption>
        <img src="{{ asset('landing/real/product-details-panel.webp') }}" alt="Örnek yönetim paneli: Fırın Tostu ürününde içerik, alerjen ve kalori alanları" width="924" height="1458" loading="lazy" decoding="async">
      </figure>
      <figure class="mv-clarity-shot mv-clarity-shot--menu">
        <figcaption>Misafir menüde böyle görür</figcaption>
        <img src="{{ asset('landing/real/product-details-menu.webp') }}" alt="Örnek misafir menüsü: Fırın Tostu ürün detayında içerik, alerjen ve kalori görünümü" width="732" height="706" loading="lazy" decoding="async">
      </figure>
    </div>
  </div>
</section>
