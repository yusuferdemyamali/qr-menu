{{-- Canlı fiyat ve stok demosu — Forest vitrinin devamı. JS yoksa fallback görünür. --}}
<div class="mv-live" data-mv-live>
  <div class="mv-live-grid">
    <div class="mv-live-head">
      <h3 class="mv-live-title">Fiyat değişince menü böyle güncellenir.</h3>
      <p class="mv-live-sub">Örnek ürün — yalnızca burada değişir.</p>
    </div>
    <div class="mv-live-panel">
      <div class="mv-live-fallback" data-mv-live-fallback>
        <p class="mv-live-fallback-title">Ürün düzenleme</p>
        <p class="mv-live-fallback-row"><span>Flat White</span><strong>140,00&nbsp;₺</strong></p>
        <p class="mv-live-fallback-note">JavaScript açıldığında fiyatı ve stok durumunu buradan değiştirebilirsiniz.</p>
      </div>
      <div class="mv-live-controls" data-mv-live-controls hidden>
        <p class="mv-editor-title">Ürün düzenle <span>— Flat White</span></p>
        <div class="mv-field">
          <label for="mv-price-input">Fiyat (₺)</label>
          <input
            id="mv-price-input"
            data-mv-price-input
            type="text"
            inputmode="decimal"
            enterkeyhint="done"
            autocomplete="off"
            spellcheck="false"
            value="140,00"
            aria-describedby="mv-price-help"
            aria-invalid="false"
          >
          <div class="mv-feedback">
            <p class="mv-field-help" id="mv-price-help">Virgül kullanın, örneğin 140,00. Fiyat misafir menüsünde anında güncellenir.</p>
            <p class="mv-field-error" id="mv-price-error" data-mv-price-error hidden></p>
          </div>
        </div>
        <label class="mv-check" for="mv-available">
          <input type="checkbox" data-mv-available id="mv-available" checked>
          <span>Stokta var</span>
        </label>
        <div class="mv-editor-actions">
          <button type="button" data-mv-reset class="mv-live-reset">Sıfırla</button>
          <span class="mv-editor-note">Örnek düzen — kayıt gerekmez.</span>
        </div>
      </div>
    </div>
    <div class="mv-guest-wrap">
      <p class="mv-guest-label">Misafir görünümü</p>
      <div class="mv-guest-phone">
        <span class="mv-guest-notch" aria-hidden="true"></span>
        <article class="mv-guest-card" aria-label="Örnek misafir menüsü: Flat White">
          <div class="mv-guest-photo">
            <img src="{{ asset('landing/real/flat-white.webp') }}" alt="" width="408" height="274" loading="lazy" decoding="async">
            <p class="mv-guest-sold" data-mv-guest-sold hidden><span><i aria-hidden="true">●</i> Tükendi</span></p>
          </div>
          <div class="mv-guest-body">
            <div class="mv-guest-row">
              <h4>Flat White</h4>
              <p class="mv-guest-price"><span data-mv-guest-price>140,00&nbsp;₺</span></p>
            </div>
            <p class="mv-guest-desc">Çift espresso, ipeksi süt</p>
          </div>
        </article>
      </div>
    </div>
  </div>
  <p class="mv-sr" role="status" data-mv-live-status></p>
</div>
