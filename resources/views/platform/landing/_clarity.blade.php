{{-- Şeffaf menü bilgisi — faydalar ile son çağrı arasında.
     CSS-only 3 radyo: JS yoksa da çalışır, seçim örnek Fırın Tostu kartında
     ilgili satırı vurgular. --}}
<section class="mv-clarity" aria-labelledby="mv-h2-seffaf">
  <div class="mv-clarity-grid">
    <div class="mv-clarity-copy">
      <p class="mv-eyebrow">{{ __('landing.clarity.eyebrow') }}</p>
      <h2 id="mv-h2-seffaf">{{ __('landing.clarity.title') }}</h2>
      <p class="mv-clarity-lead">{{ __('landing.clarity.lead') }}</p>
      <p class="mv-clarity-save">{{ __('landing.clarity.save') }}</p>
      <fieldset class="mv-cl-pick">
        <legend>{{ __('landing.clarity.legend') }}</legend>
        <label class="mv-cl-opt"><input type="radio" name="mv-clarity" id="mv-cl-icerik" value="icerik" checked><span class="mv-cl-lb-full">{{ __('landing.clarity.opt_ingredients_full') }}</span><span class="mv-cl-lb-short">{{ __('landing.clarity.opt_ingredients_short') }}</span></label>
        <label class="mv-cl-opt"><input type="radio" name="mv-clarity" id="mv-cl-alerjen" value="alerjen"><span class="mv-cl-lb-full">{{ __('landing.clarity.opt_allergens_full') }}</span><span class="mv-cl-lb-short">{{ __('landing.clarity.opt_allergens_short') }}</span></label>
        <label class="mv-cl-opt"><input type="radio" name="mv-clarity" id="mv-cl-kalori" value="kalori"><span class="mv-cl-lb-full">{{ __('landing.clarity.opt_calories_full') }}</span><span class="mv-cl-lb-short">{{ __('landing.clarity.opt_calories_short') }}</span></label>
      </fieldset>
      <div class="mv-cl-card">
        <p class="mv-cl-name">{{ __('landing.clarity.card_name') }}</p>
        <dl class="mv-cl-rows">
          <div class="mv-cl-row mv-cl-row-icerik">
            <dt>{{ __('landing.clarity.row_ingredients') }}</dt>
            <dd>{{ __('landing.clarity.row_ingredients_text') }}</dd>
          </div>
          <div class="mv-cl-row mv-cl-row-alerjen">
            <dt>{{ __('landing.clarity.row_allergens') }}</dt>
            <dd>{{ __('landing.clarity.row_allergens_text') }}</dd>
          </div>
          <div class="mv-cl-row mv-cl-row-kalori">
            <dt>{{ __('landing.clarity.row_calories') }}</dt>
            <dd>420 kcal</dd>
          </div>
        </dl>
      </div>
      <p class="mv-clarity-note">{{ __('landing.clarity.note') }}</p>
    </div>
    <div class="mv-clarity-media">
      <figure class="mv-clarity-shot mv-clarity-shot--panel">
        <figcaption>{{ __('landing.clarity.panel_caption') }}</figcaption>
        <img src="{{ asset('landing/real/product-details-panel.webp') }}" alt="{{ __('landing.clarity.panel_alt') }}" width="924" height="1458" loading="lazy" decoding="async">
      </figure>
      <figure class="mv-clarity-shot mv-clarity-shot--menu">
        <figcaption>{{ __('landing.clarity.menu_caption') }}</figcaption>
        <img src="{{ asset('landing/real/product-details-menu.webp') }}" alt="{{ __('landing.clarity.menu_alt') }}" width="732" height="706" loading="lazy" decoding="async">
      </figure>
    </div>
  </div>
</section>
