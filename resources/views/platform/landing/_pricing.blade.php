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

    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $fmtMonthlyEquiv = fn ($y) => number_format($y / 12, 2, ',', '.');

    $priceInt = fn (PlanKey $key, BillingCycle $cycle) => intdiv(PlanCatalog::priceKurus($key, $cycle), 100);

    $storageLabel = function (PlanKey $key): string {
        $bytes = PlanCatalog::featureValue($key, FeatureKey::StorageLimitBytes);
        if (! is_int($bytes)) {
            return '';
        }
        if ($bytes >= 1024 * 1024 * 1024) {
            $gb = $bytes / (1024 * 1024 * 1024);
            return ($gb == (int) $gb ? (string) (int) $gb : number_format($gb, 1, ',', '')) . ' GB';
        }
        return ((int) round($bytes / (1024 * 1024))) . ' MB';
    };

    $productsLabel = function (PlanKey $key): string {
        $v = PlanCatalog::featureValue($key, FeatureKey::ProductsLimit);
        return $v === null ? 'Sınırsız' : (string) $v;
    };
    $categoriesLabel = function (PlanKey $key): string {
        $v = PlanCatalog::featureValue($key, FeatureKey::CategoriesLimit);
        return $v === null ? 'Sınırsız' : (string) $v;
    };
    $themesCount = function (PlanKey $key): int {
        $v = PlanCatalog::featureValue($key, FeatureKey::AllowedThemes);
        return is_array($v) ? count($v) : 0;
    };
    $pagesLabel = function (PlanKey $key): string {
        $enabled = PlanCatalog::featureValue($key, FeatureKey::PagesEnabled);
        $limit = PlanCatalog::featureValue($key, FeatureKey::PagesLimit);
        if ($enabled !== true) {
            return 'Yok';
        }
        return $limit === null ? 'Sınırsız' : (string) $limit;
    };

    $standardCount = $themesCount(PlanKey::Standard);
    $plusCount = $themesCount(PlanKey::Plus);
    $premiumCount = $themesCount(PlanKey::Premium);

    $plans = [
        [
            'key' => PlanKey::Standard->value,
            'name' => 'Standart',
            'audience' => 'Dijital menüye geçmek isteyen küçük işletmeler için.',
            'monthly' => $priceInt(PlanKey::Standard, BillingCycle::Monthly),
            'yearly' => $priceInt(PlanKey::Standard, BillingCycle::Yearly),
            'save_pct' => PlanCatalog::yearlySavingsPercent(PlanKey::Standard),
            'featured' => false,
            'cta' => 'Standart ile başla',
            'highlights' => [
                ['k' => 'ürün', 'v' => $productsLabel(PlanKey::Standard) . ' ürün · ' . $categoriesLabel(PlanKey::Standard) . ' kategori'],
                ['k' => 'tema', 'v' => $standardCount . ' hazır tema'],
                ['k' => 'renk', 'v' => 'Temel renk özelleştirme'],
                ['k' => 'yazi', 'v' => 'Temanın varsayılan yazı tipi'],
                ['k' => 'depolama', 'v' => $storageLabel(PlanKey::Standard) . ' görsel depolama'],
            ],
        ],
        [
            'key' => PlanKey::Plus->value,
            'name' => 'Plus',
            'audience' => 'Dijital kimliğini güçlendirmek isteyen profesyoneller için.',
            'monthly' => $priceInt(PlanKey::Plus, BillingCycle::Monthly),
            'yearly' => $priceInt(PlanKey::Plus, BillingCycle::Yearly),
            'save_pct' => PlanCatalog::yearlySavingsPercent(PlanKey::Plus),
            'featured' => true,
            'cta' => 'Plus ile devam et',
            'highlights' => [
                ['k' => 'ürün', 'v' => $productsLabel(PlanKey::Plus) . ' ürün · ' . $categoriesLabel(PlanKey::Plus) . ' kategori'],
                ['k' => 'tema', 'v' => $plusCount . ' hazır tema'],
                ['k' => 'kisisel', 'v' => 'Gelişmiş renk + tüm yazı tipleri'],
                ['k' => 'sayfa', 'v' => $pagesLabel(PlanKey::Plus) . ' tanıtım sayfası'],
                ['k' => 'ibare', 'v' => 'Menuvilla ibaresini kaldırma'],
                ['k' => 'depolama', 'v' => $storageLabel(PlanKey::Plus) . ' görsel depolama'],
            ],
        ],
        [
            'key' => PlanKey::Premium->value,
            'name' => 'Premium',
            'audience' => 'Tarzını ve marka kimliğini özgürce yansıtmak isteyenler için.',
            'monthly' => $priceInt(PlanKey::Premium, BillingCycle::Monthly),
            'yearly' => $priceInt(PlanKey::Premium, BillingCycle::Yearly),
            'save_pct' => PlanCatalog::yearlySavingsPercent(PlanKey::Premium),
            'featured' => false,
            'cta' => 'Premium ile büyüt',
            'highlights' => [
                ['k' => 'ürün', 'v' => 'Sınırsız ürün ve kategori'],
                ['k' => 'tema', 'v' => $premiumCount . ' tema + kendi temanı oluştur'],
                ['k' => 'kisisel', 'v' => 'Gelişmiş renk + tüm yazı tipleri'],
                ['k' => 'sayfa', 'v' => 'Sınırsız tanıtım sayfası'],
                ['k' => 'depolama', 'v' => $storageLabel(PlanKey::Premium) . ' görsel depolama · öncelikli destek'],
            ],
        ],
    ];

    $plusPages = $pagesLabel(PlanKey::Plus);

    $compareGroups = [
        'Menü yönetimi' => [
            ['Ürün limiti', [$productsLabel(PlanKey::Standard), $productsLabel(PlanKey::Plus), $productsLabel(PlanKey::Premium)]],
            ['Kategori limiti', [$categoriesLabel(PlanKey::Standard), $categoriesLabel(PlanKey::Plus), $categoriesLabel(PlanKey::Premium)]],
            ['Ürün görselleri', ['Var', 'Var', 'Var']],
            ['Alerjen bilgisi', ['Var', 'Var', 'Var']],
            ['Kalori bilgisi', ['Var', 'Var', 'Var']],
            ['İçerik bilgisi', ['Var', 'Var', 'Var']],
        ],
        'Tasarım ve özelleştirme' => [
            ['Hazır tema', [(string) $standardCount, (string) $plusCount, (string) $premiumCount]],
            ['Canlı tema önizleme', ['Var', 'Var', 'Var']],
            ['Renk özelleştirme', ['Temel', 'Gelişmiş', 'Gelişmiş']],
            ['Yazı tipi seçimi', ['Temanın varsayılanı', 'Tüm yazı tipleri', 'Tüm yazı tipleri']],
            ['Kendi temanı oluşturma', ['Yok', 'Yok', 'Var']],
            ['İşletme logosu', ['Var', 'Var', 'Var']],
            ['Kapak görseli', ['Var', 'Var', 'Var']],
            ['Menuvilla ibaresini kaldırma', ['Yok', 'Var', 'Var']],
        ],
        'İşletme web sitesi' => [
            ['İşletmeye özel subdomain', ['Var', 'Var', 'Var']],
            ['Tanıtım sayfaları', ['Yok', $plusPages, 'Sınırsız']],
            ['Görsel depolama', [$storageLabel(PlanKey::Standard), $storageLabel(PlanKey::Plus), $storageLabel(PlanKey::Premium)]],
        ],
        'QR kod' => [
            ['PNG ve SVG QR indirme', ['Var', 'Var', 'Var']],
            ['Sınırsız QR okutma', ['Var', 'Var', 'Var']],
            ['Kalıcı QR adresi', ['Var', 'Var', 'Var']],
        ],
        'Teknik destek' => [
            ['Teknik destek', ['Standart', 'Standart', 'Öncelikli']],
        ],
    ];

    $saves = [
        PlanCatalog::yearlySavingsPercent(PlanKey::Standard),
        PlanCatalog::yearlySavingsPercent(PlanKey::Plus),
        PlanCatalog::yearlySavingsPercent(PlanKey::Premium),
    ];
    $saveNote = '%' . min($saves) . '–%' . max($saves) . ' avantaj';
@endphp
<section class="mv-pricing" id="fiyatlandirma" aria-labelledby="mv-h2-fiyat" data-mv-pricing data-billing="yearly">
  <div class="mv-pricing-head" data-mv-reveal="block">
    <p class="mv-eyebrow">Paketler ve fiyatlandırma</p>
    <h2 id="mv-h2-fiyat">İşletmenize uygun paket, özgürce büyüyen menü.</h2>
    <p class="mv-pricing-lead">İhtiyacınıza uygun paketi seçin, dijital menünüzü kendi tarzınızla oluşturun. Fiyatlara KDV dahildir.</p>
    <fieldset class="mv-billing" data-mv-billing>
      <legend class="mv-sr">Ödeme periyodu seçin</legend>
      <label class="mv-billing-opt">
        <input type="radio" name="mv-billing" value="monthly">
        <span>Aylık</span>
      </label>
      <label class="mv-billing-opt">
        <input type="radio" name="mv-billing" value="yearly" checked>
        <span>Yıllık</span>
      </label>
      <span class="mv-billing-thumb" aria-hidden="true"></span>
      <span class="mv-billing-save" data-mv-billing-note>Yıllıkta {{ $saveNote }}</span>
    </fieldset>
  </div>

  <div class="mv-plan-grid" data-mv-reveal="steps">
    @foreach ($plans as $plan)
      <article class="mv-plan{{ $plan['featured'] ? ' mv-plan-featured' : '' }}" data-mv-plan="{{ $plan['key'] }}">
        @if ($plan['featured'])
          <p class="mv-plan-flag">Önerilen paket</p>
        @endif
        <h3>{{ $plan['name'] }}</h3>
        <p class="mv-plan-aud">{{ $plan['audience'] }}</p>
        <p class="mv-price" aria-live="off">
          <span class="mv-price-num" data-mv-price data-monthly="{{ $fmt($plan['monthly']) }}" data-yearly="{{ $fmt($plan['yearly']) }}">{{ $fmt($plan['yearly']) }} ₺</span>
          <span class="mv-price-per" data-mv-per data-monthly="/ay" data-yearly="/yıl">/yıl</span>
        </p>
        <p class="mv-price-sub" data-mv-sub data-monthly="Aylık ödeme · KDV dahil" data-yearly="Yıllık {{ $fmt($plan['yearly']) }} ₺ peşin · ayda {{ $fmtMonthlyEquiv($plan['yearly']) }} ₺ · %{{ $plan['save_pct'] }} avantajlı">Yıllık {{ $fmt($plan['yearly']) }} ₺ peşin · ayda {{ $fmtMonthlyEquiv($plan['yearly']) }} ₺ · %{{ $plan['save_pct'] }} avantajlı</p>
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
  <p class="mv-pricing-note" data-mv-reveal="block">Tüm paketlerde sınırsız QR okutma, kalıcı QR adresi ve PNG + SVG indirme bulunur. Abonelik ve ödeme altyapısı bu sayfada satışa sunulmaz; kayıt mevcut akışla devam eder.</p>

  <div class="mv-compare" data-mv-compare>
    <button type="button" class="mv-compare-btn" data-mv-compare-btn aria-expanded="false" aria-controls="mv-compare-panel">
      <span>Tüm özellikleri karşılaştır</span>
      <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 8l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
    <div class="mv-compare-panel" id="mv-compare-panel" data-mv-compare-panel hidden>
      <div class="mv-compare-scroll" tabindex="0" role="region" aria-label="Paket karşılaştırma tablosu — yatay kaydırılabilir">
        <table class="mv-compare-table">
          <caption class="mv-sr">Standart, Plus ve Premium paket karşılaştırması</caption>
          <thead>
            <tr>
              <th scope="col"><span class="mv-sr">Özellik</span></th>
              <th scope="col">Standart</th>
              <th scope="col">Plus</th>
              <th scope="col">Premium</th>
            </tr>
          </thead>
          @foreach ($compareGroups as $group => $rows)
            <tbody>
              <tr class="mv-compare-group">
                <th scope="rowgroup" colspan="4">{{ $group }}</th>
              </tr>
              @foreach ($rows as [$label, $vals])
                <tr>
                  <th scope="row">{{ $label }}</th>
                  @foreach ($vals as $i => $val)
                    <td data-plan="{{ ['standard', 'plus', 'premium'][$i] }}" data-yes="{{ $val === 'Var' ? '1' : '0' }}" data-no="{{ $val === 'Yok' ? '1' : '0' }}">{{ $val }}</td>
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
