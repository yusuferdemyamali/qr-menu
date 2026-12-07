# Faz 10.2 — Entitlements & Quotas

Kapsam: Faz 10.1 altyapısının mevcut modüllere bağlanması. Gerçek ödeme YOK (10.1 sözleşmesi korunur). Kapsam-dışı: ödeme/fatura/yenileme/iptal, upgrade-downgrade akışları, prorating, grace/expiration politikası, admin abonelik ekranı, kapsamlı dashboard, özel tema oluşturucu, yeni renk editörü, import çoğaltma.

Yetki notu: `main_spec.md` §15/§2.2/AC-19 abonelik-gating'i yasaklar; bu faz, kullanıcı isteğiyle verilen açık Faz 10.2 yetkisine dayanır. `main_spec.md` değiştirilmedi; istisna burada ve `phase-execution-report.md` Faz 10.2 girişinde kayıtlıdır.

## 1. Merkezi mimari

- `EntitlementService::{allows,limit,allowedThemes}` imzaları donduruldu (10.1 sözleşmesi). Legacy kuralı yalnızca metod içlerine eklendi.
- Yeni: `Enums/ResourceKey.php` (Products, Categories, Pages, StorageBytes → `FeatureKey` limit eşlemesi).
- Yeni: `Services/QuotaService.php` — `usage($tenant,$res):int`, `limit():?int` (null=sınırsız), `remaining():?int`, `unlimited():bool`, `canCreate($t,$res,$n=1):bool`, `assertCanCreate()` → `QuotaExceededException`.
- Yeni: `Services/LegacyAccess.php` + `config/subscriptions.php` (`legacy_cutoff`, varsayılan null). Aktif aboneliği olmayan ve `created_at <= cutoff` olan tenant tam haklıdır. Cutoff null/bozuksa fail-closed. Sunucu taraflı, merkezi; yeni tenant edinemez.
- Yeni: `Contracts/StorageUsageProvider.php` → `Services/DbStorageUsage.php` (`tenant_media` toplamı; tablo yoksa 0 — deploy'da migration çalıştırılmalı, bkz. §5).
- Hatalar: `Exceptions/QuotaExceededException` (QUOTA_EXCEEDED, 422 JSON / Inertia redirect-back), `FeatureNotAvailableException` (FEATURE_NOT_AVAILABLE + SUBSCRIPTION_REQUIRED/SUBSCRIPTION_EXPIRED, 403 JSON). Payload: `feature/resource, current_usage, limit, remaining, required_plan`. Türkçe mesajlar; stack trace ve cross-tenant veri sızmaz.

```php
$quotas->assertCanCreate($tenant, ResourceKey::Products); // 75/300 dolunca 422
$entitlements->allows($tenant, FeatureKey::CustomFonts);  // standart=false
$entitlements->allowedThemes($tenant);                    // standart: [minimal,cafe,premium]
```

## 2. Kota hesaplama (dönemsel sayaç YOK)

| Kaynak | usage() | Not |
|---|---|---|
| Ürün | `products` satır sayısı (gizli/tükendi dahil) | Hard delete boşaltır; düzenle/sırala/görünürlük tüketmez |
| Kategori | `categories` satır sayısı (gizli dahil) | Ürünlü kategori silme kuralı korunur |
| Sayfa | `pages` satır sayısı (taslak+yayınlı) | Bloklar tüketmez; silme boşaltır; auto-delete yok |
| Depolama | `tenant_media.bytes` toplamı | Gerçek sunucu boyutu; istemci beyanı yok sayılır |

- Eşzamanlılık: `DB::transaction` + tenant `lockForUpdate` içinde kontrol-then-create; ürün/kategori/sayfa/depolama rezervi aynı kilitte. Başarısız işlem rollback + staged dosya telafisi. Gerçek PostgreSQL paralel testleri (proc_open / pcntl_fork) yeşil; SQLite kanıt sayılmaz.
- Süresi dolmuş abonelik: yeni ücretli hak vermez; mevcut içerik silinmez/kapatılmaz (10.4'e bırakıldı).

## 3. Enforcement uygulanan modüller

- Menü: `MenuProductController@store` (Products), `MenuCategoryController@store` (Categories). Sayfalar: `PageController@store` (önce `allows(PagesEnabled)` 403, sonra kota 422) + `PageBlockController@store/update` (PagesEnabled şartı). Temalar: `ThemeSettingsController@update` (izinli tema dışı 403; standart font sessizce temaya sıfırlanır; gelişmiş renk anahtarları standartta reddedilir/atılır; `hide_branding=true` yetkisizde atılır). Medya: `BusinessSettingsController`, `MenuProductController`, `PageBlockController` içinde `TenantStorageQuota` net-delta kapısı + `TenantMediaLedger` (path-unique, çifte sayım yok).
- Renk ayrımı: `ThemeSettings::basicColorKeys()=['primary_color']`, `advancedColorKeys()=[]` — gelişmiş renk editörü üründe yok; ticari beklenti raporda (§7) işaretli, editör inşa edilmedi.
- `custom_theme_builder`: premium=true / plus=false bayrağı var; oluşturucu ürünü yok, sahte ekran yok.

## 4. Public renderer

- İzin dışı kayıtlı tema → `minimal` ile güvenli render (ayar silinmez). Kilitli tema önizlemesi salt-okunur demo; kaydetme kapalı.
- `!allows(PagesEnabled)` → yayınlı sayfa URL'leri 404 (`PageReader` null), navigasyon boş; `/` menüsü etkilenmez. Sayfa satırları korunur.
- Branding: `themes/layout.blade.php` merkezi footer ("menuvilla ile oluşturuldu"); `show_branding = !(allows(RemoveBranding) && hide_branding)`. Menü + CMS sayfaları aynı kabuğu kullanır.
- Cache: uygulama tenant-içerik cache'i kullanmıyor (10.1 kararı); invalidation ihtiyacı yok. Ortam: Redis infra, R2/S3 uyumlu disk.

## 5. Depolama metadata ve reconciliation

- `2026_12_07_120332_create_tenant_media_table` (`tenant_id` FK cascade, `path` unique, `bytes`; idempotent guard).
- `TenantMediaLedger`: stage→upsert, delete→drop, `sync()` (kayıp dosya düşer/boşaltır, listeleme hatasında budama yok). Aynı fiziksel dosya çifte sayılmaz.
- `media:reconcile-usage [--tenant=] [--dry-run]` — idempotent backfill/reconciliation.
- Değiştirme net-delta ile (eski dosya dayanıklı olmadan kota düşmez); başarısız silme boşaltmaz; per-file MIME/boyut tavanları korunur (premium 5GB toplam ≠ tek dosya 5GB).

## 6. Frontend verisi ve UI

- Global: `subscription {plan,billingCycle,active}` (tenant host'ta 2 ucuz sorgu). Sayfa dilimleri: menu `quotas.{products,categories}`, pages `quotas.pages+pagesEnabled`, themes `entitlements+currentBranding`, settings `storage`. Tipler: `resources/js/types/subscription.ts`.
- UI (impeccable): kompakt sayaçlar ("62 / 75 ürün"), limitte disabled aksiyon + gerekçe + abonelik bilgisi linki (sahte upgrade butonu yok); standartta kilitli CMS ekranı; kilitli temalar okunabilir + kilit rozeti + plan notu (önizleme açık, kaydetme kapalı); standartta font notu + temel renk; branding opt-out yalnızca yetkide; depolama hapı ("184 MB / 250 MB"); premium sınırsızda progress bar yok.

## 7. Henüz geliştirilmemiş ticari özellikler

Gelişmiş renk editörü (alan yok), özel tema oluşturucu, upgrade/downgrade/prorating/iptal/grace akışları, admin abonelik ekranı, kapsamlı dashboard, destek önceliği.ticket altyapısı. Bayrakları tanımlı, ürün yok — kullanıcıya sahte ekran sunulmadı.

## 8. Testler

```sh
PATH=/usr/bin:$PATH php artisan test --filter="QuotaServiceTest|LegacyAccessTest|ProductQuotaTest|CategoryQuotaTest|PageQuotaTest|PageEntitlementTest|ThemeEntitlementTest|StorageQuotaTest"
PATH=/usr/bin:$PATH php artisan test                 # tam süit (build sonrası)
PATH=/usr/bin:$PATH php vendor/bin/pint --test
PATH=/usr/bin:$PATH php -d memory_limit=1G vendor/bin/phpstan analyse --memory-limit=1G
npm run check && npm run types:check && npm run build
```

- Yeni: 8 dosya (kota/entitlement/depolama/concurrency). Mevcut 77 test fixture'ı `tests/Support/ActivatesSubscriptions.php` (premium-monthly) ile yetkilendirildi; assertion zayıflatılmadı.
- Not: worktree'de `.env` kopyası + `PATH=/usr/bin:$PATH` build gerektirir (wayfinder `php` çözümü); `public/build/manifest.json` Blade testleri için şart.

## 9. Faz 10.3 / 10.4 entegrasyon noktaları

- 10.3: `subscription` global + dilim tipleri upgrade/dashboard akışına hazır; `required_plan` payload'ı yönlendirme için kullanılabilir; `ActivateSubscription` yalnızca ilk aktivasyon (plan değişimi yok — 10.3'te ele alınmalı).
- 10.4: legacy cutoff kaldırma/geçiş, expiration yaşam döngüsü, downgrade veri politikaları (şu an: silme yok, yayın kapatma yok).
