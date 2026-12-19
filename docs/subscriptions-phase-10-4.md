# Faz 10.4 — Subscription Lifecycle & Hardening

Kapsam: Faz 10.1–10.3 altyapısı üzerinde uçtan uca abonelik yaşam döngüsü. Gerçek ödeme YOK — bütün ücretli işlemler mevcut simüle aktivasyon mekanizması üzerinden yapılır. Kapsam-dışı (§25 aynen korunur): Stripe/Paddle/iyzico/PayTR, Laravel Cashier, kart saklama, otomatik tahsilat, fatura/e-fatura, payment webhook, prorating/iade/kredi, grace period, kupon/referral, gelir dashboard'u.

Yetki notu: `main_spec.md` §2.2/§7.7/§15 ve AC-19 abonelikleri MVP dışı tutar. Bu dosya ve `phase-execution-report.md` Faz 10.4 girişi, yalnızca bu fazın tanımladığı kapsam için sınırlı istisnadır.

## 1. Durum modeli (§4)

Tek kaynak: `SubscriptionService::status()` + `isValid()` (başka tabloda durum saklanmaz):

| Durum | Anlamı |
|---|---|
| `no_subscription` | Hiç main satırı yok |
| `legacy` | Aktif yok + geçmiş yok + `created_at <= cutoff` |
| `active` | `starts_at <= now < ends_at` ve `canceled_at` yok |
| `cancellation_scheduled` | Dönem sonuna kadar geçerli, `canceled_at` set |
| `expired` | Geçmiş var ama geçerli yok, legacy değil |

- Geçerlilik yalnızca package `active()` ile değil, `starts_at <= now < ends_at` + package kontrolüyle hesaplanır (`isValid`). Paket `active()` `starts_at`'a bakmadığı için gelecek-dated satırlar erken hak vermez.
- Planlanmış paket/periyot değişikliği durum değil, aktif aboneliğin niteliğidir (`subscription_scheduled_changes`, tenant başına en fazla 1 `pending` — partial unique index).
- `is_active=false` (pasif) abonelik işlemiyle açılmaz; yenileme pasifi aktif etmez.
- Ödeme durumu (`payment_failed` vb.) yoktur — simülasyon.

**Faz 10.2'den bilinçli kural değişikliği:** `LegacyAccess::isLegacy()` artık abonelik GEÇMİŞİ olan tenant'ı legacy saymaz. Gerekçe (§18): başarılı aktivasyon legacy istisnasını kalıcı kaldırır; sonraki expiry `expired` olur, legacy geri gelmez. `LegacyAccessTest::test_expired_subscription_of_old_tenant_*` bu kurala güncellendi.

## 2. Upgrade / downgrade / periyot politikaları (§6–9)

- **Upgrade** (Standart→Plus/Premium, Plus→Premium): anında. Yeni dönem işlem anında başlar (`addMonthNoOverflow`/`addYearNoOverflow`), önceki dönem `ends_at=now` ile kapatılıp geçmişte korunur. Kalan süre aktarılmaz (onay öncesi açıkça yazılır). Bekleyen değişiklik atomik uzlaştırılır (superseded); planlı iptal varsa geri alınır. Yeni entitlement'lar derhal geçerli.
- **Downgrade** (Premium→Plus/Standart, Plus→Standart): dönem sonunda. Haklar `ends_at`'e kadar korunur; hedef `effective_at = ends_at`'te scheduler ile uygulanır. Tek bekleyen kuralı; açık onay (`confirm_replace`) olmadan değiştirilemez; kullanıcı istediğinde iptal edebilir. Upgrade veya dönem-sonu-iptal çakışması 422 + açıklamayla çözülür (sessiz drop yok).
- **Periyot değişimi** (aynı paket aylık↔yıllık): dönem sonunda, bitiş değişmez, entitlement etkilenmez. Paket+periyot birlikte ise upgrade/downgrade tarafı zamanlamayı belirler.
- Paket/periyot adları, fiyatlar, limitler yalnızca `PlanCatalog`'dan gelir; istemciden fiyat/tarih/seviye asla alınmaz. Yeni action'lar: `UpgradeSubscription`, `ScheduleDowngrade`, `ChangeBillingCycle`.

## 3. Yenileme / iptal (§10–11)

- **Erken yenileme:** `yeni_bitiş = eski_bitiş + periyot` (kalan korunur). Örnek: bitiş 15 Mart, 1 Mart'ta aylık yenileme → 15 Nisan.
- **Süresi dolmuş yenileme:** yeni dönem işlem anında başlar, aynı paket korunur, içerik durur. Kotalar sıfırlanmaz.
- Yenileme aynı pakettedir (periyot seçilebilir); paketi değiştirmek upgrade/downgrade yoludur. Bekleyen değişiklik/iptal varken yenileme 422'dir; `confirm_pending` ile bekleyen yeni bitişe taşınır (asla sessiz silinmez). `X-Idempotency-Key` (veya body `idempotency_key`) çift submit'i tek uzatmaya indirger (tenant-bazlı unique).
- **İptal:** dönem sonunda; haklar bitişe kadar sürer, bitiş değişmez, iade kaydı yok. `Rev sen?` — geri alma yeni dönem açmaz. İptal anket/retention/dark pattern içermez.

## 4. Expiration (§12)

Grace yok, otomatik yenileme yok. Bitişte ücretli haklar biter; public QR menü + CMS sayfaları + public medya **503 + `private, no-store` + `noindex`** tarafsız ekran verir (ticari bilgi yok, 404/410 yok, URL değişmez). Yenileyince aynı URL çalışır. Owner yönetimi (abonelik ekranı dahil) çalışmaya devam eder; içerik/medya korunur; pasif tenant pasif kalır.

**Güvenli geçiş kararı:** `no_subscription` (hiç geçmişi olmayan) tenant'lar MVP davranışını korur (menü açık); yalnızca `expired` (geçmişi olan) gate'lenir. Mevcut işletmeler altyapı yüzünden karartılmaz. Gate: `PublicSubscriptionGate` (yalnızca public controller'lar; owner/admin yolları etkilenmez). Scheduler gecikse bile entitlement okumaları fail-closed olduğu için hak sızmaz.

## 5. Downgrade veri koruma (§8)

Otomatik silme yok. Limit üstü kullanımda: mevcut içerik korunur ve düzenlenebilir/silinebilir; yalnızca yeni oluşturma engellenir (kotaya inince açılır). Sayfalar: Plus→Standart'ta içerik durur, public kapanır, oluşturma/düzenleme/yayın engellenir; tekrar yükselince mevcut içerik kullanılabilir olur (taslaklar kendiliğinden yayınlanmaz). Tema: izinsiz tema `minimal` ile render edilir, tercih silinmez. Standart'ta varsayılan font + temel renk; gelişmiş ayarlar saklanır ama uygulanmaz. Branding: Standart'ta Menuvilla ibaresi görünür (tercih korunur, hak önceliklidir). Özel tema verisi silinmez, premium dışında seçilemez. Depolama: dosyalar silinmez/erişim kapatılmaz; yalnızca net-artıran yükleme engellenir, silme/azaltan değişim serbesttir.

## 5.1. Review-fix-loop düzeltmeleri (round 1 → round 2)

- Owner ilk aktivasyonu artık `activated` audit'i + `SubscriptionActivated` event'i üretiyor (cache invalidate dahil).
- JSON `show()` sözleşmesine additive `status`, `cancellation_scheduled`, `pending_change` + payload'a `canceled_at` eklendi (mevcut `assertJsonMissingPath` anahtarları etkilenmedi).
- Admin liste N+1 giderildi (`LegacyAccess::isLegacyBatch` + tek sorguluk özet; status aynı kuraldan türetiliyor).
- Admin uzatma bekleyen değişikliği görüyor (onaysız 422, onaylı taşıma + audit).
- Admin değiştirme tek transaction içinde atomik (`ReplaceSubscriptionImmediately` + confirm bayrakları).
- Scheduler `expired` event'ini yalnızca yeni audit yazıldığında dispatch ediyor.
- `SubscriptionActivated` + `SubscriptionChangedByAdmin` listener'a bağlandı.
- Pasif guard'ları (iptal yolları), legacy CLI hata yakalama, expired taramasında `subscriber_type` filtresi, admin yenilemede `confirm_pending` eklendi.
- Sayfa update/reorder `requirePagesEnabled` ile kapatıldı (destroy açık); render `resolveEntitled` yetkisiz custom font'u tema varsayılanıyla çiziyor (tercih sızdırmaz).

## 6. Scheduler (§13)

`routes/console.php`: `subscriptions:process-lifecycle` her 5 dakikada, `withoutOverlapping` + `onOneServer`. Komut: `--tenant=` (tekil), `--chunk=` (varsayılan 500). Chunk + tenant-lock ile idempotent; çift çalıştırma çift uygulamaz; `expired` audit'i subscription başına bir kez. Request-time kontroller scheduler'dan bağımsızdır (aynı `isValid` semantiği). Scheduler + manuel yenileme yarışı tenant lock ile serileşir.

Production: `compose.dokploy.yaml` içinde `scheduler` servisi (`php artisan schedule:work`, tek replica, Traefik'siz, app ile aynı image/env). `onOneServer` Redis mutex kullanır (`CACHE_STORE=redis` production'da tanımlı).

## 7. Simülasyon (§14)

`SUBSCRIPTION_ACTIVATION_MODE=simulated` kapalıyken ücretli mutasyonlar (upgrade/downgrade-planla/periyot/yenile/ilk-aktivasyon) reddedilir; iptal planla/geri al, bekleyen-iptal, expiration ve read'ler çalışır. Admin işlemleri `source=admin` + zorunlu gerekçeyle simülasyon kapalıyken de çalışır (ayrı aktivasyon kaynağı). Sahte dekont/fatura/işlem-no yok; bütün ücretli UI'da "Gerçek ödeme alınmaz (simülasyon)" notu var. Gerçek ödeme sağlayıcısı geldiğinde aynı action'lar provider doğrulaması arkasında yeniden kullanılır; adapter/webhook bu fazda yok.

## 8. Audit trail (§15)

`subscription_audits` append-only (update/delete rotası yok): ilk aktivasyon, upgrade, downgrade-planla, bekleyen-iptal, downgrade-uygulama, periyot-değişimi, yenileme (+idempotency key), iptal-planla/geri-al, expired, admin atama/değişim/uzatma/yenileme/iptal, legacy-geçiş. Her satır: tenant, event, actor (owner/admin/system/scheduler), actor_id, from/to plan, from/to ends, price_kurus (kabul anı katalog fiyatı, TRY), source (simulated/admin/system), reason, metadata. Finansal tahsilat kaydı değildir; kart/secret/token yok.

## 9. Event + cache (§16)

Event'ler (`Subscription*` — activated/upgraded/downgradeScheduled/downgraded/renewed/cancellationScheduled/cancellationRevoked/expired/billingCycleChanged/changedByAdmin/pendingChangeCancelled/legacyMigrated) transaction commit'inden SONRA dispatch edilir; listener `InvalidateTenantSubscriptionCache` tenant-önekli exact key'leri siler (global flush yok, başka tenant etkilenmez). Uygulamada abonelikten türeyen cache fiilen yoktur (bilinçli 10.1/10.2 kararı); invalidation geleceğe hazır no-op + kayıt noktasıdır. Stale entitlement ile bypass mümkün değildir (yetki her request'te canlı hesaplanır).

## 10. Platform admin (§17)

Liste: plan/durum/periyot/legacy kolonları + `?plan=&status=&cycle=&legacy=` filtreleri (batch sorgu, N+1 yok; mevcut sıralama korunur). Detay: aktif abonelik (başlangıç/bitiş/periyot/iptal), bekleyen değişiklik, kaynak kullanımı özeti, `is_active`, son 50 audit. İşlemler (hepsi `source=admin`, gerekçe zorunlu, `is_active`'e dokunmaz, impersonation yok): paketsize ata, derhal değiştir (her rank; bekleyen/iptal açık onayla uzlaştırılır), bitiş uzat (max +2 yıl), yenile, dönem-sonu-iptal, bekleyen-iptal, legacy-geçiş. Doğrudan alan düzenleme endpoint'i yok. Finansal dashboard/fatura/gelir raporu yok.

## 11. Legacy migration (§18)

`subscriptions:migrate-legacy`: `--dry-run` raporlar (değişiklik yok); `--tenant=ID --plan=slug` tekil atama yapar; parametresiz çalıştırma toplu atamayı reddeder. Başarılı aktivasyon legacy'yi kalıcı kapatır (geçmiş satırı oluştuğu için `isLegacy` bir daha true dönemez); yeni tenant'lar cutoff sonrası yaratıldıkça legacy olamaz. Admin panelinde legacy filtreyle görünür.

## 12. Tarih/fiyat/bütünlük (§21)

- Takvim ayı/yılı, `addMonthNoOverflow`/`addYearNoOverflow` (30/365 sabit yok). Başlangıç dahil/bitiş hariç. Scheduler ve request aynı semantik. Ay-sonu/Şubat/artık-yıl testleri var (`test_renewal_idempotency_and_month_end_math`: 31 Oca → 28 Şub).
- TRY, KDV dahil, integer kuruş, float yok. Kabul fiyatı snapshot'lanır (`price_kurus`), geçmişe dönük değişmez, istemciden fiyat alınmaz.
- **Planlanmış fiyat politikası:** schedule anındaki katalog fiyatı snapshot'lanır ve uygulama anında aynen uygulanır (katalog arada değişse bile sessiz farklı fiyat yok, yeniden onay istenmez). Gerekçe: simülasyon aşamasında ticari yeniden-değerlendirme notuyla belgelendi; gerçek ödeme öncesi bu politika (fiyat sabitleme vs. yeniden-onay) yeniden değerlendirilmeli.
- Tek geçerli main invariant'ı (transaction + `lockForUpdate` + `isValid` sayımı testli); slug değişmez; tenant_id istemciden alınmaz; is_active bağımsız.

## 13. Testler (§23)

```sh
PATH=/usr/bin:$PATH php artisan test --filter="SubscriptionUpgradeTest|SubscriptionDowngradeTest|SubscriptionRenewCancelTest|SubscriptionExpirationTest|AdminSubscriptionTest|LegacySchedulerSecurityTest|LegacyAccessTest"
PATH=/usr/bin:$PATH php artisan test                                  # tam süit
PATH=/usr/bin:$PATH php -d memory_limit=1G vendor/bin/phpstan analyse --memory-limit=1G
npm run check && npm run types:check && npm run build
```

Yeni 6 dosya (upgrade/downgrade/renew-cancel/expiration/admin/legacy-scheduler-security) + güncellenen `LegacyAccessTest` (10.4 kuralı). Gerçek PostgreSQL; idempotency (çift yenileme tek uzama), seri-çift-upgrade tek-valid, scheduler idempotency (`expired` audit bir kez), cross-tenant (B, A hostunda 302 + A etkilenmez), simulation-off reddi, pasif-tenant 503 + pasif-kalır. Paralel `proc_open` race worker bu fazda eklenmedi — eşzamanlılık tenant-lock + unique index + idempotency-key ile ve seri-çift-submit testleriyle kapsanır (bilinen sınırlama, §15).

## 14. Bilinen sınırlamalar ve ödeme-öncesi yeniden-değerlendirme listesi

- Planlanmış fiyat sabitleme politikası (yukarıda).
- Upgrade'de kalan-süre devretmeme (simülasyon politikası).
- Paralel race testi worker ile yapılmadı (seri + invariant testleri var).
- Plan kataloğu fiyat/feature değişimi geçmiş kabul fiyatlarını etkilemez (snapshot var) ama entitlement'lar canlı katalogdan okunur (10.1'den devralınan tasarım).
- `overviewPayload` fiyatı canlı katalogdan hesaplar (10.3 davranışı korundu); audit snapshot'ı ayrı tutulur.
- Henüz geliştirilmemiş ticari özellikler (10.2 §7 aynen): gelişmiş renk editörü (alan yok), özel tema oluşturucu (bayrak var, ürün yok), destek ticket altyapısı. Bayrakları tanımlı, sahte ekran yok.

## 15. Kabul kriterleri eşlemesi (§26)

Upgrade/downgrade/periyot/erken-yenileme/expired-yenileme/iptal/geri-al (§6–11) testli; expiration gate + QR-menü 503 + aynı-URL-renew testli; downgrade veri koruma (ürün/kategori/sayfa/tema/font/branding/depolama) testli; admin liste/detay/aksiyon+audit+reason testli; legacy dry-run/tekil/toplu-ret/geri-dönmezlik testli; scheduler idempotent + komut testli; cache invalidation (exact-key, post-commit) + stale-bypass-yok (canlı yetki) tasarımlı; concurrency single-valid + idempotency testli; simülasyon kapalıyken ret testli; gerçek ödeme entegrasyonu yok; tenant izolasyonu (cross-tenant 302 + veri etkilenmez) testli; @impeccable UI + reduced-motion + responsive tasarımcı doğrulamalı (types/check/build PASS).
