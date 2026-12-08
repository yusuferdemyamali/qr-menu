# Faz 10.3 — Subscription UI

Kapsam: Faz 10.1 + 10.2 altyapısı üzerinde salt-okunur abonelik yönetim deneyimi. Gerçek ödeme YOK (10.1 sözleşmesi korunur). Kapsam-dışı: ödeme/fatura/yenileme/iptal, upgrade/downgrade mutasyonları, prorating, fiyat-farkı, grace/expiration politikası, admin abonelik ekranı, destek ticket altyapısı, tracking/recommendation altyapısı, premium tema oluşturucu, landing redesign, panel redesign.

Yetki notu: `main_spec.md` §15/§2.2/AC-19 abonelik ekranlarını yasaklar; bu faz kullanıcı isteğiyle verilen açık Faz 10.3 yetkisine dayanır. `main_spec.md`, `PRODUCT.md` değiştirilmedi; istisna burada ve `phase-execution-report.md` Faz 10.3 girişinde kayıtlıdır.

## 1. Bilgi mimarisi (`GET /yonetim/abonelik`)

Sekme yok, bento yok. İki `SectionCard`:

1. Özet kartı: `SubscriptionSummary` (eyebrow + Manrope plan adı + fiyat/periyot + Başlangıç/Bitiş + kalan gün; durum rozeti metinli) → `ResourceUsage` satırları (ürün/kategori/sayfa/depolama) → `EntitlementList` (tema sayısı, yazı tipi, renk, sayfa, marka ibaresi, oluşturucu, destek) → bağlamsal `UpgradeHint` (tek ince şerit, kota/entitlement verisinden).
2. Plan kartı: `PlanCompare` (periyot toggle + 3 plan + `Collapsible` karşılaştırma) → `UpgradePreview` (yalnızca fark listesi + "bu ekranda ödeme/plan değişikliği yapılmaz" notu).

Nav: `Abonelik ve Paket` (`CreditCard`, `management-layout.tsx`). Dashboard: mevcut `SubscriptionSection` aynen + kompakt `Aboneliğimi görüntüle` satırı.

## 2. Backend (salt-okunur, additive)

- `SubscriptionController@show`: `expectsJson()` → 10.1 JSON'u birebir (dashboard bileşeni + testler etkilenmez); diğer istekler → `Inertia::render('subscription/index', ...)`. Route değişmedi.
- Yeni prop'lar (hepsi mevcut servislerden, imza değişikliği yok):
  - `subscription`: aktif yük + **kabul fiyatı** (`price_kurus` int, `price_tl`) — aboneliğin kendi `plan_slug`'undan `PlanCatalog` ile; toggle fiyatlarıyla karıştırılmaz.
  - `last_subscription`: aktif yok + geçmiş `main` satırı varsa paket kimliği + dönem (fiyat/kalan gün/yenileme yok).
  - `legacy`: `LegacyAccess` (sahte plan atanmaz).
  - `quotas.{products,categories,pages}`: `{used,limit,remaining,unlimited,canCreate}` (Menu/PageController dilimiyle aynı).
  - `pagesEnabled`, `entitlements.{allowedThemes,customFonts,advancedColors,removeBranding,customThemeBuilder,currentBranding}` (Theme dilimiyle aynı), `storage.{usedBytes,limitBytes}` (`StorageSlice`; settings sayfasındaki `{limit,...}` şekli kullanılmadı).
- `SubscriptionService::latestMain()` eklendi (additive; frozen imzalar değişmedi). `ActivateSubscription` değişmedi: aktif abonelik varken ilk-aktivasyon 422 (test kilitli).
- Abonelik satırı fiyat snapshot'ı tutmaz (LaravelCM şeması); kabul fiyatı = slug'ın katalog fiyatı. Katalog fiyatları bu fazda dondurulduğu için tutarsızlık mümkün değil; yapı ileride katalog değişse bile doğru kaynağı gösterir.

## 3. Frontend veri sözleşmesi

`resources/js/types/subscription.ts`: `PlanEntry`, `SubscriptionPayload`/`SubscriptionDetail`, `QuotaDetail`, `PageQuotaDetail`, `ThemeEntitlements`, `StorageSlice` + `formatWholeTl/formatMonthlyEquiv/formatDateTr/cycleTr/planEntryFor` (eski `subscription-section.tsx` yerelleri buraya taşındı; ilk-aktivasyon akışı değişmedi).

`?plan=<paket>-<periyot>` ön-seçimi `parsePlanQuery` allowlist'iyle doğrulanır; bilinmeyen slug yoksayılır (activation yapmaz, fiyat taşımaz).

## 4. Bileşenler

| Bileşen | Görev |
|---|---|
| `SubscriptionSummary.tsx` | active / no-subscription / legacy / expired (`last_subscription`) durumları |
| `ResourceUsage.tsx` | 8 durum: normal/%80+ yaklaşma/%100 dolu/aşım/sınırsız (barsız)/dahil-değil/yükleniyor/hata; `role=progressbar` + metin (renk tek sinyal değil) |
| `EntitlementList.tsx` | mevcut planın somut hakları (sayı/değer, Var/Yok değil) |
| `UpgradeHint.tsx` | standard→Plus / plus→Premium tek cümle (`#planlar` linki); premium'da `null` |
| `PlanCompare.tsx` | toggle (varsayılan = mevcut periyot) + kartlar + `Collapsible` tablo (etiketli scroll-region) |
| `UpgradePreview.tsx` | fark-özeti, CTA yok, dürüstlük notu |

Kilitli-özellik CTA'ları (`quota.tsx` `QuotaLimitNote`, `themes/index.tsx` ×4, `pages/index.tsx`) → `/yonetim/abonelik#planlar` ("Abonelik ekranında" dili). Popup/modal/tracking yok.

## 5. Eşikler, motion, responsive, erişilebilirlik

Eşikler: %0–79 normal, %80–99 yaklaşma, %100 dolu, üzeri aşım (yalnızca UI geri bildirimi; backend kuralları değişmez). Aşımda bar %100'de kilitlenir + metin açıklar. Standart sayfa: "Paketinizde yok" (asla `0/0 — %100 dolu`).

Motion: micro 150ms / component 220ms / section 400ms (`--ease-brand`), sayfada tek giriş animasyonu; `prefers-reduced-motion` tüm `.mv-sub-*` hareketini kapatır. 320/375 tek sütun, tablo etiketli bölgede kayar (sayfa taşmaz); 768 iki sütun; 1024+ üç kart; 1440/1920 `max-w-6xl`. h1 tek; toggle/collapsible klavye-erişilir; 44px hedefler; 4.5:1 metin kontrastı (token'lar).

## 6. Testler

```sh
PATH=/usr/bin:$PATH php artisan test --filter="Subscriptions"   # 68 test (9 yeni)
PATH=/usr/bin:$PATH php artisan test                            # tam süit
PATH=/usr/bin:$PATH php -d memory_limit=1G vendor/bin/phpstan analyse --memory-limit=1G
npm run check && npm run types:check && npm run build
```

Yeni: `tests/Feature/Subscriptions/SubscriptionOverviewTest.php` (9 test: standard/plus-yearly/premium gerçek kullanım + kabul fiyatı; planless dürüst boş durum; legacy sınırsız-atama-yok; expired `last_subscription`; JSON kontratı `assertJsonMissingPath` ile kilitli; cross-tenant; ilk-aktivasyon üzerinden plan değişimi 422).

## 7. Faz 10.4 entegrasyon noktaları

- `UpgradePreview` fark-özeti, mutasyon UI'ının bağlanacağı yerdir (endpoint yok, placeholder buton yok).
- `last_subscription` + `remainingDays` + kabul fiyatı (`price_kurus`): prorating/fiyat-farkı hesabının okuma kaynakları.
- `ActivateSubscription` yalnızca ilk aktivasyon; plan değişimi 10.4'te yeni action + endpoint gerektirir (mevcut endpoint'in gevşetilmesi yasak).
- Legacy cutoff kaldırma/geçiş ve expiration lifecycle 10.4'te; bu faz yalnızca gösterir, uygulamaz.
