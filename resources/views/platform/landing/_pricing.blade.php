{{-- Fiyatlandırma — kayıt akışına bağlanır; ödeme/abonelik altyapısı yok.
     Tek kaynak PlanCatalog: fiyatlar (kuruş), tasarruf ve standart tema seti
     katalogdan beslenir; kartlar + karşılaştırma aynı diziden beslenir.
     Görsel/animasyon/karşılaştırma düzeni değişmedi. --}}
@php
    use App\Modules\Subscriptions\Enums\BillingCycle;
    use App\Modules\Subscriptions\Enums\FeatureKey;
    use App\Modules\Subscriptions\Enums\PlanKey;
    use App\Modules\Subscriptions\Services\PlanCatalog;
    use App\Modules\Themes\ThemeRegistry;

    $pricingIsTr = app()->getLocale() === 'tr';
    $pricingThou = $pricingIsTr ? '.' : ',';
    $pricingDec = $pricingIsTr ? ',' : '.';
    $fmt = fn ($n) => number_format($n, 0, $pricingDec, $pricingThou);
    $fmtMonthlyEquiv = fn ($y) => number_format($y / 12, 2, $pricingDec, $pricingThou);

    $priceInt = fn (PlanKey $key, BillingCycle $cycle) => intdiv(PlanCatalog::priceKurus($key, $cycle), 100);

    $storageLabel = function (PlanKey $key) use ($pricingDec): string {
        $bytes = PlanCatalog::featureValue($key, FeatureKey::StorageLimitBytes);
        if (! is_int($bytes)) {
            return '';
        }
        if ($bytes >= 1024 * 1024 * 1024) {
            $gb = $bytes / (1024 * 1024 * 1024);
            return ($gb == (int) $gb ? (string) (int) $gb : number_format($gb, 1, $pricingDec, '')) . ' GB';
        }
        return ((int) round($bytes / (1024 * 1024))) . ' MB';
    };

    $productsLabel = function (PlanKey $key): string {
        $v = PlanCatalog::featureValue($key, FeatureKey::ProductsLimit);
        return $v === null ? __('landing.pricing.unlimited') : (string) $v;
    };
    $categoriesLabel = function (PlanKey $key): string {
        $v = PlanCatalog::featureValue($key, FeatureKey::CategoriesLimit);
        return $v === null ? __('landing.pricing.unlimited') : (string) $v;
    };
    $themesCount = function (PlanKey $key): int {
        $v = PlanCatalog::featureValue($key, FeatureKey::AllowedThemes);
        return is_array($v) ? count($v) : 0;
    };
    $pagesLabel = function (PlanKey $key): string {
        $enabled = PlanCatalog::featureValue($key, FeatureKey::PagesEnabled);
        $limit = PlanCatalog::featureValue($key, FeatureKey::PagesLimit);
        if ($enabled !== true) {
            return __('landing.pricing.pages_none');
        }
        return $limit === null ? __('landing.pricing.unlimited') : (string) $limit;
    };

    $standardCount = $themesCount(PlanKey::Standard);
    $plusCount = $themesCount(PlanKey::Plus);
    $premiumCount = $themesCount(PlanKey::Premium);

    $plans = [
        [
            'key' => PlanKey::Standard->value,
            'name' => __('landing.pricing.plans.standard.name'),
            'audience' => __('landing.pricing.plans.standard.audience'),
            'monthly' => $priceInt(PlanKey::Standard, BillingCycle::Monthly),
            'yearly' => $priceInt(PlanKey::Standard, BillingCycle::Yearly),
            'save_pct' => PlanCatalog::yearlySavingsPercent(PlanKey::Standard),
            'featured' => false,
            'cta' => __('landing.pricing.plans.standard.cta'),
            'highlights' => [
                ['k' => 'ürün', 'v' => __('landing.pricing.highlights.products', ['value' => $productsLabel(PlanKey::Standard), 'categories' => $categoriesLabel(PlanKey::Standard)])],
                ['k' => 'tema', 'v' => __('landing.pricing.highlights.themes', ['count' => $standardCount])],
                ['k' => 'renk', 'v' => __('landing.pricing.highlights.color_basic')],
                ['k' => 'yazi', 'v' => __('landing.pricing.highlights.font_default')],
                ['k' => 'depolama', 'v' => __('landing.pricing.highlights.storage', ['value' => $storageLabel(PlanKey::Standard)])],
            ],
        ],
        [
            'key' => PlanKey::Plus->value,
            'name' => __('landing.pricing.plans.plus.name'),
            'audience' => __('landing.pricing.plans.plus.audience'),
            'monthly' => $priceInt(PlanKey::Plus, BillingCycle::Monthly),
            'yearly' => $priceInt(PlanKey::Plus, BillingCycle::Yearly),
            'save_pct' => PlanCatalog::yearlySavingsPercent(PlanKey::Plus),
            'featured' => true,
            'cta' => __('landing.pricing.plans.plus.cta'),
            'highlights' => [
                ['k' => 'ürün', 'v' => __('landing.pricing.highlights.products', ['value' => $productsLabel(PlanKey::Plus), 'categories' => $categoriesLabel(PlanKey::Plus)])],
                ['k' => 'tema', 'v' => __('landing.pricing.highlights.themes', ['count' => $plusCount])],
                ['k' => 'kisisel', 'v' => __('landing.pricing.highlights.color_advanced')],
                ['k' => 'sayfa', 'v' => __('landing.pricing.highlights.pages', ['value' => $pagesLabel(PlanKey::Plus)])],
                ['k' => 'ibare', 'v' => __('landing.pricing.highlights.branding')],
                ['k' => 'depolama', 'v' => __('landing.pricing.highlights.storage', ['value' => $storageLabel(PlanKey::Plus)])],
            ],
        ],
        [
            'key' => PlanKey::Premium->value,
            'name' => __('landing.pricing.plans.premium.name'),
            'audience' => __('landing.pricing.plans.premium.audience'),
            'monthly' => $priceInt(PlanKey::Premium, BillingCycle::Monthly),
            'yearly' => $priceInt(PlanKey::Premium, BillingCycle::Yearly),
            'save_pct' => PlanCatalog::yearlySavingsPercent(PlanKey::Premium),
            'featured' => false,
            'cta' => __('landing.pricing.plans.premium.cta'),
            'highlights' => [
                ['k' => 'ürün', 'v' => __('landing.pricing.highlights.products_unlimited')],
                ['k' => 'tema', 'v' => __('landing.pricing.highlights.themes_custom', ['count' => $premiumCount])],
                ['k' => 'kisisel', 'v' => __('landing.pricing.highlights.color_advanced')],
                ['k' => 'sayfa', 'v' => __('landing.pricing.highlights.pages_unlimited')],
                ['k' => 'depolama', 'v' => __('landing.pricing.highlights.storage_priority', ['value' => $storageLabel(PlanKey::Premium)])],
            ],
        ],
    ];

    $plusPages = $pagesLabel(PlanKey::Plus);

    // Raw cell sentinels stay Turkish literals for the yes/no attribute
    // logic below; display strings resolve through keyed labels.
    $cellLabel = fn (string $v): string => match ($v) {
        'Var' => __('landing.pricing.yes'),
        'Yok' => __('landing.pricing.no'),
        'Temel' => __('landing.pricing.basic'),
        'Gelişmiş' => __('landing.pricing.advanced'),
        'Temanın varsayılanı' => __('landing.pricing.font_default_cell'),
        'Tüm yazı tipleri' => __('landing.pricing.font_all'),
        'Standart' => __('landing.pricing.support_standard'),
        'Öncelikli' => __('landing.pricing.support_priority'),
        default => $v,
    };

    $compareGroups = [
        'menu' => [
            ['product_limit', [$productsLabel(PlanKey::Standard), $productsLabel(PlanKey::Plus), $productsLabel(PlanKey::Premium)]],
            ['category_limit', [$categoriesLabel(PlanKey::Standard), $categoriesLabel(PlanKey::Plus), $categoriesLabel(PlanKey::Premium)]],
            ['product_images', ['Var', 'Var', 'Var']],
            ['allergen_info', ['Var', 'Var', 'Var']],
            ['calorie_info', ['Var', 'Var', 'Var']],
            ['ingredient_info', ['Var', 'Var', 'Var']],
        ],
        'design' => [
            ['ready_themes', [(string) $standardCount, (string) $plusCount, (string) $premiumCount]],
            ['live_preview', ['Var', 'Var', 'Var']],
            ['color_custom', ['Temel', 'Gelişmiş', 'Gelişmiş']],
            ['font_choice', ['Temanın varsayılanı', 'Tüm yazı tipleri', 'Tüm yazı tipleri']],
            ['own_theme', ['Yok', 'Yok', 'Var']],
            ['business_logo', ['Var', 'Var', 'Var']],
            ['cover_image', ['Var', 'Var', 'Var']],
            ['remove_branding', ['Yok', 'Var', 'Var']],
        ],
        'site' => [
            ['subdomain', ['Var', 'Var', 'Var']],
            ['promo_pages', ['Yok', $plusPages, __('landing.pricing.unlimited')]],
            ['image_storage', [$storageLabel(PlanKey::Standard), $storageLabel(PlanKey::Plus), $storageLabel(PlanKey::Premium)]],
        ],
        'qr' => [
            ['qr_download', ['Var', 'Var', 'Var']],
            ['qr_scans', ['Var', 'Var', 'Var']],
            ['qr_url', ['Var', 'Var', 'Var']],
        ],
        'support' => [
            ['tech_support', ['Standart', 'Standart', 'Öncelikli']],
        ],
    ];

    $saves = [
        PlanCatalog::yearlySavingsPercent(PlanKey::Standard),
        PlanCatalog::yearlySavingsPercent(PlanKey::Plus),
        PlanCatalog::yearlySavingsPercent(PlanKey::Premium),
    ];
    $saveNote = __('landing.pricing.save_range', ['min' => min($saves), 'max' => max($saves)]);
@endphp
<section class="mv-pricing" id="fiyatlandirma" aria-labelledby="mv-h2-fiyat" data-mv-pricing data-billing="yearly">
  <div class="mv-pricing-head" data-mv-reveal="block">
    <p class="mv-eyebrow">{{ __('landing.pricing.eyebrow') }}</p>
    <h2 id="mv-h2-fiyat">{{ __('landing.pricing.title') }}</h2>
    <p class="mv-pricing-lead">{{ __('landing.pricing.lead') }}</p>
    <fieldset class="mv-billing" data-mv-billing>
      <legend class="mv-sr">{{ __('landing.pricing.billing_legend') }}</legend>
      <label class="mv-billing-opt">
        <input type="radio" name="mv-billing" value="monthly">
        <span>{{ __('landing.pricing.billing_monthly') }}</span>
      </label>
      <label class="mv-billing-opt">
        <input type="radio" name="mv-billing" value="yearly" checked>
        <span>{{ __('landing.pricing.billing_yearly') }}</span>
      </label>
      <span class="mv-billing-thumb" aria-hidden="true"></span>
      <span class="mv-billing-save" data-mv-billing-note>{{ __('landing.pricing.billing_save', ['range' => $saveNote]) }}</span>
    </fieldset>
  </div>

  <div class="mv-plan-grid" data-mv-reveal="steps">
    @foreach ($plans as $plan)
      <article class="mv-plan{{ $plan['featured'] ? ' mv-plan-featured' : '' }}" data-mv-plan="{{ $plan['key'] }}">
        @if ($plan['featured'])
          <p class="mv-plan-flag">{{ __('landing.pricing.featured') }}</p>
        @endif
        <h3>{{ $plan['name'] }}</h3>
        <p class="mv-plan-aud">{{ $plan['audience'] }}</p>
        <p class="mv-price" aria-live="off">
          <span class="mv-price-num" data-mv-price data-monthly="{{ $fmt($plan['monthly']) }}" data-yearly="{{ $fmt($plan['yearly']) }}">{{ $fmt($plan['yearly']) }} ₺</span>
          <span class="mv-price-per" data-mv-per data-monthly="{{ __('landing.pricing.per_month') }}" data-yearly="{{ __('landing.pricing.per_year') }}">{{ __('landing.pricing.per_year') }}</span>
        </p>
        <p class="mv-price-sub" data-mv-sub data-monthly="{{ __('landing.pricing.sub_monthly') }}" data-yearly="{{ __('landing.pricing.sub_yearly', ['total' => $fmt($plan['yearly']), 'monthly' => $fmtMonthlyEquiv($plan['yearly']), 'pct' => $plan['save_pct']]) }}">{{ __('landing.pricing.sub_yearly', ['total' => $fmt($plan['yearly']), 'monthly' => $fmtMonthlyEquiv($plan['yearly']), 'pct' => $plan['save_pct']]) }}</p>
        <ul class="mv-plan-list">
          @foreach ($plan['highlights'] as $h)
            <li><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span>{{ $h['v'] }}</span></li>
          @endforeach
        </ul>
        <a class="mv-btn {{ $plan['featured'] ? 'mv-btn-primary' : 'mv-btn-outline' }} mv-btn-lg mv-plan-cta" href="{{ route('register', ['plan' => $plan['key']]) }}" data-plan-key="{{ $plan['key'] }}">{{ $plan['cta'] }}
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 10h12M11 5l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
      </article>
    @endforeach
  </div>
  <p class="mv-pricing-note" data-mv-reveal="block">{{ __('landing.pricing.note') }}</p>

  <div class="mv-compare" data-mv-compare>
    <button type="button" class="mv-compare-btn" data-mv-compare-btn aria-expanded="false" aria-controls="mv-compare-panel">
      <span>{{ __('landing.pricing.compare_open') }}</span>
      <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 8l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
    <div class="mv-compare-panel" id="mv-compare-panel" data-mv-compare-panel hidden>
      <div class="mv-compare-scroll" tabindex="0" role="region" aria-label="{{ __('landing.pricing.compare_region') }}">
        <table class="mv-compare-table">
          <caption class="mv-sr">{{ __('landing.pricing.compare_caption') }}</caption>
          <thead>
            <tr>
              <th scope="col"><span class="mv-sr">{{ __('landing.pricing.compare_feature') }}</span></th>
              <th scope="col">{{ __('landing.pricing.plans.standard.name') }}</th>
              <th scope="col">{{ __('landing.pricing.plans.plus.name') }}</th>
              <th scope="col">{{ __('landing.pricing.plans.premium.name') }}</th>
            </tr>
          </thead>
          @foreach ($compareGroups as $group => $rows)
            <tbody>
              <tr class="mv-compare-group">
                <th scope="rowgroup" colspan="4">{{ __('landing.pricing.groups.'.$group) }}</th>
              </tr>
              @foreach ($rows as [$label, $vals])
                <tr>
                  <th scope="row">{{ __('landing.pricing.rows.'.$label) }}</th>
                  @foreach ($vals as $i => $val)
                    <td data-plan="{{ ['standard', 'plus', 'premium'][$i] }}" data-yes="{{ $val === 'Var' ? '1' : '0' }}" data-no="{{ $val === 'Yok' ? '1' : '0' }}">{{ $cellLabel((string) $val) }}</td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
          @endforeach
        </table>
      </div>
    </div>
  </div>
</section>
