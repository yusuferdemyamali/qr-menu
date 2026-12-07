# Faz 10.1 — Subscription Foundation

Kapsam: Menuvilla abonelik altyapısının temeli. Gerçek ödeme YOK. Kapsam-dışı (Faz 10.2+): ödeme sağlayıcısı, fatura, webhook, yenileme, iptal, upgrade/downgrade, prorating, kupon, kota enforcement, tema/CMS erişim kısıtları, abonelik dashboard'u, admin abonelik ekranları.

Yetki notu: `main_spec.md` §2.2/§7.7 ve AC-19 aboneliği MVP dışında tutar. Bu dosya ve `phase-execution-report.md` Faz 10.1 girişi, yalnızca bu fazın tanımladığı kapsam için sınırlı istisnadır; diğer MVP-dışı sınırlar geçerlidir.

## 1. Kurulum

- Paket: `laravelcm/laravel-subscriptions:^1.8` (doğrulanan `v1.8.0`; `php ^8.2`, `illuminate ^10|^11|^12|^13`; Laravel 13 + PHP 8.5 uyumlu, dry-run + gerçek kurulum PASS).
- `composer require laravelcm/laravel-subscriptions:^1.8`
- `php artisan vendor:publish --provider="Laravelcm\Subscriptions\SubscriptionServiceProvider"` (config + 7 migration; paket `runsMigrations` çağırmaz, publish zorunlu).
- `php artisan migrate` (PostgreSQL 18 doğrulandı).
- `morphs('subscriber')` = `bigint unsigned` + string; `tenants.id` bigint ile tip uyumlu. 3 migration'da `down()` yok → rollback yerine `migrate:fresh` / `RefreshDatabase`.
- Vendor dizinine dokunulmadı.

## 2. Merkezi paket kataloğu

Tek kaynak: `app/Modules/Subscriptions/Services/PlanCatalog.php`.

- 3 ticari paket: `standard` 169/1.490 TL, `plus` 299/2.790 TL, `premium` 499/4.790 TL (TRY, KDV dahil, integer kuruş; float YOK).
- 6 plan slug: `standard-monthly`, `standard-yearly`, `plus-monthly`, `plus-yearly`, `premium-monthly`, `premium-yearly`.
- Aylık/yıllık aynı pakette aynı feature/limit. Yıllık avantaj: 26/22/20 (indirim oranından üretilir).
- Sınırsız = `null` (asla `999999` yok); `toStorageValue(null)='unlimited'` normalizasyonu servis katmanında.
- Standart temalar: `minimal`, `cafe`, `premium` (ThemeRegistry gerçek key'leri). Plus/Premium: 10 temanın tamamı.
- Enum'lar: `Enums/PlanKey.php`, `Enums/BillingCycle.php`, `Enums/FeatureKey.php` (23 key, type-safe).
- Landing `_pricing.blade.php` görsel değişikliksiz katalogdan beslenir (hardcode fiyat/features YOK). `?plan=<paket>-<periyot>` ön-seçimi yalnızca görüntü notudur; aktivasyon yapmaz, fiyat taşımaz.

## 3. Tenant abonelik mimarisi

- Abonelik `User`'a değil `Tenant` modeline bağlı (`HasPlanSubscriptions` trait, `Tenant.php` +3 satır).
- Tenant her zaman güvenilir host + `TenantContext` üzerinden çözülür (`HostTenantFinder`, `ResolveTenantHost`); `tenant_id` istemciden ASLA alınmaz.
- Ana abonelik slug'ı: `main`. Her tenant için en fazla 1 geçerli ana abonelik (`ActivateSubscription`: transaction + `lockForUpdate`, geçerli varken ilk-aktivasyon reddedilir).
- Platform admin ↔ tenant owner yetkileri ayrı (`RequiresTenantOwner` altında `/yonetim/abonelik` rotaları; admin bu rotaya giremez).
- `Tenant.is_active=false` aktivasyonla açılamaz (kilit öncesi + sonrası çift kontrol).
- Tarihler: aylık `addMonthNoOverflow`, yıllık `addYearNoOverflow` (30/365 sabit YOK). Bitiş tarihine ulaşan geçersizdir. Uygulama timezone stratejisi korunur; sunucu tarihi esas alınır.

## 4. Simüle aktivasyon

- Sözleşme: `Contracts/SubscriptionActivator.php` → `Activators/SimulatedSubscriptionActivator.php`. Gelecekteki gerçek ödeme backend'i bu sözleşmeye takılır; entitlement altyapısı yeniden yazılmaz.
- Akış: paket seç → periyot seç → sunucu planı doğrular → onay → `ActivateSubscription` (transaction) → panel.
- Konfigürasyon: `SUBSCRIPTION_ACTIVATION_MODE=disabled|simulated`, varsayılan `disabled` (`.env.example:75`). `disabled` iken `POST /yonetim/abonelik/ilk-aktivasyon` 404 döner (yalnızca buton gizleme YOK).
- Sunucu fiyatı katalogdan belirler; istemci fiyatı/tarihi/feature'ı yoksayılır. Geçersiz plan/periyot reddedilir.
- Sahte dekont/fatura/işlem-no/kart-formu/ödeme-başarılı ekranı YOK. Tüm UI durumlarında simülasyon + ödemesizlik notu görünür.
- Rotalar (`routes/tenant.php`, `RequiresTenantOwner` altında):
  - `GET /yonetim/abonelik` → paket listesi (sunucu fiyatları), aktif abonelik, `activation_mode` + `simulated` bayrağı.
  - `POST /yonetim/abonelik/ilk-aktivasyon` → `{plan}` validate edilir (`in:standard-monthly,...`).

## 5. Seed ve migration komutları

```sh
php artisan vendor:publish --provider="Laravelcm\Subscriptions\SubscriptionServiceProvider"
php artisan migrate
php artisan db:seed --class=SubscriptionPlansSeeder   # idempotent: updateOrCreate, aboneliklere dokunmaz
```

`PlanCatalogSync::sync()` seeder tarafından çağrılır; tekrar çalışmada duplicate plan/feature YOK, abonelik silinmez/tarih sıfırlanmaz, plan id sabit kalır, kabul edilmiş fiyatlar geçmişe dönük değişmez. (`DatabaseSeeder`'a bilerek bağlanmadı; çağrı explicit yapılır.)

## 6. Servis kullanım örnekleri

```php
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Enums\FeatureKey;

// Aktif abonelik
$sub = app(SubscriptionService::class)->active($tenant);
$has = app(SubscriptionService::class)->hasActive($tenant);
$plan = app(SubscriptionService::class)->package($tenant); // ?PlanKey
$cycle = app(SubscriptionService::class)->cycle($tenant); // ?BillingCycle

// Entitlement (read-only; Faz 10.2 enforcement yok)
$ent = app(EntitlementService::class);
$ent->allows($tenant, FeatureKey::CustomFonts);      // bool
$ent->limit($tenant, FeatureKey::ProductsLimit);     // ?int (null = sınırsız)
$ent->allowedThemes($tenant);                        // list<string>
```

Paket adı kontrollerini (`$tenant->plan === 'premium'`) uygulama koduna dağıtma; entitlement servisini kullan.

## 7. Güvenlik kararları

- Tenant izolasyonu backend'de: route-model binding cross-tenant erişimi engeller; `TenantContext` dışı tenant kabul edilmez.
- Mevcut auth/CSRF/rate-limit korunur; yeni endpoint `RequiresTenantOwner` + throttle altındadır.
- Inertia'ya yalnızca gerekli abonelik bilgisi serialize edilir.
- Bu fazda ek cache katmanı YOK (doğruluk öncelikli). Gelecekte cache eklenirse tenant-bazlı + aktivasyonda invalidate edilir.
- Platform admin yetkileri genişletilmedi.

## 8. Test komutları

```sh
/usr/bin/php artisan test --filter=Subscriptions   # 36 test (katalog/aktivasyon/entitlement/izolasyon)
/usr/bin/php artisan test                          # tam süit (build sonrası)
/usr/bin/vendor/bin/pint --test
/usr/bin/php -d memory_limit=1G vendor/bin/phpstan analyse --memory-limit=1G
npm run check && npm run types:check && npm run build
```

Not: PATH'te `yerd` shim'i varsa `/usr/bin/` prefix'i gerekir; `npm run build` `public/build/manifest.json` üretmeden Blade testleri 500 verir.

## 9. Bilinen kısıtlamalar

- Eşzamanlılık: gerçek paralel HTTP race koşulmadı; seri çift-submit + row-lock kapsandı (Phase02 tarzı proc_open işçisi kurulmadı).
- Tarayıcı: 390/1440px gerçek tarayıcı görüntüleri bu ortamda alınamadı (PHP'siz tasarım ortamı); build + DOM/motion iddiaları kod-seviyesinde doğrulandı (`prefers-reduced-motion` kuralı dahil).
- `SubscriptionPlansSeeder` `DatabaseSeeder`'a bağlı değil; seed explicit çağrılır.
- Tasarım ortamındaki `parsePreselectedPlan` / `parsePlanQuery` parse ikizliği drift riski taşır (bug yok).

## 10. Faz 10.2'ye hazır noktalar

- `EntitlementService::{allows,limit,allowedThemes}` — Faz 10.2'de ürün/kategori/tema/CMS/depolama enforcement bu arayüze bağlanır; imza değişmemeli.
- `SubscriptionService::active($tenant)` — kota sayaçları (`QuotaService`) bu abonelikten beslenmeli.
- `SubscriptionActivator` sözleşmesi — gerçek ödeme backend'i `SimulatedSubscriptionActivator` yerine geçer; `ActivateSubscription` değişmez.
- Saklanan `price` (kabul anındaki kuruş fiyat) — prorating/fiyat-farkı hesapları için kaynaktır.
