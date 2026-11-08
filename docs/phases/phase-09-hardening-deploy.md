# Faz 09 — Hardening, tam kabul testi ve deployment

> **Ana referans:** `main_spec.md` — bu dosyanın yerine geçmez.  
> **Faz:** 9/09  
> **İlgili ana kabul kriterleri:** AC-03 (final), AC-04 (final), AC-16, AC-17, AC-18, AC-19, AC-20  
> **Çıktı tipi:** Çalışan kod + doğrulanmış testler + faz sonu raporu.

## Amaç

Birbirini takip eden fazlardan çıkan uygulamanın güvenliğini, performansını, çapraz tenant davranışını ve tek deployment ile üretime alınabilirliğini tamamlamak. Yeni ürün modülü eklemek yok.

## Bağımlılık

Faz 01–08 tamamlanmış ve temel regresyon testleri geçiyor olmalı.

## Yapılacak işler

- [ ] `main_spec.md` §10–13 kapsamını gerçek kodla tek tek karşılaştır; eksik AC varsa **yalnız ilgili kapsamda** düzelt.
- [ ] Tenant A/B için REST/route-model-binding/query/create/update/delete/sıralama, medya, page block, cache, session ve queue (varsa) izolasyonunu adversarial testlerle doğrula.
- [ ] Host header/proxy, cross-domain cookie, yetkilendirme, CSRF, rate limit, upload MIME/size/path, XSS/escape ve secret loglama risklerini gözden geçir; regression test ekle.
- [ ] Public menü ve sayfalarda N+1, büyük görsel, boş state ve çok kategorili senaryoları kontrol et. Gerekliyse **yalnız menü** için tenant-prefixed Redis cache ekle; mutation/tema/işletme aktif-pasif/sayfa değişikliklerinde invalidation test et.
- [ ] Üç tema + CMS + QR + kayıt/oturum akışını mobil ve masaüstü tarayıcıda manuel/uçtan uca doğrula. Hata, yükleniyor, boş, başarılı durumları ve erişilebilirlik problemlerini düzelt.
- [ ] Docker/Dokploy için tek uygulama deploy konfigürasyonu yaz; Postgres, Redis, storage/R2, environment, migration ve queue gerekiyorsa worker işletim notları ver. Tenant başına container/DB yaratma.
- [ ] Cloudflare wildcard DNS, SSL ve Traefik host routing'i `BASE_DOMAIN` değişkeni üzerinden belgele. Edge + origin arasında geçerli HTTPS, yanlış host 404 ve subdomain testi göster.
- [ ] README: local kurulum, `.env.example`, migration, admin CLI/seed, fake tenant subdomain, build/test komutları, deploy, geri alma/rollback başlıklarını tamamla.
- [ ] Kod ve UI içinde ödeme/abonelik/plan/kota/faturalandırma/placeholder olmadığını açıkça denetle.
- [ ] Final acceptance matrix'i tüm AC'ler için PASS/FAIL/NOT_VERIFIED şeklinde gerçek kanıtla doldur. Fail varsa MVP tamamlandı deme.

## Kabul test matrisi

- [ ] AC-01–AC-04: kayıt, unique slug, single deployment, tenant owner yetkileri.
- [ ] AC-05–AC-07: işletme bilgisi, kategori, ürün, görseller ve fiyat.
- [ ] AC-08–AC-12: üç tema, tema değişimi, CMS, taslak/gizleme, public SSR.
- [ ] AC-13–AC-15: QR PNG/SVG, admin, pasif tenant.
- [ ] AC-16: DB/route/media/cache izolasyon ve güvenlik otomatik testleri.
- [ ] AC-17: mobil/masaüstü E2E ve görsel kontroller.
- [ ] AC-18: production benzeri tek Docker/Dokploy wildcard HTTPS doğrulaması.
- [ ] AC-19: ödeme/abonelik altyapısı **yok**.
- [ ] AC-20: tekrarlanabilir README kurulum ve dağıtım belgeleri.

## Kanıt ve bitiş raporu

Aşağıdaki tabloyu kodla **gerçekten** doğruladığın sonuçlarla doldur:

| AC | Durum (PASS/FAIL/NOT_VERIFIED) | Test/kanıt | Açık risk |
|---|---|---|---|
| AC-01 ... AC-20 | | | |

Production DNS veya sunucuya erişimin yoksa AC-18'i otomatik PASS olarak işaretleme; local config doğrulamayı, gerçek wildcard HTTPS kontrolünden ayır.

## Bitiş kapısı

Tüm 20 AC doğrulanmış, kritik güvenlik açığı kalmamış ve üretim ortamı koşulları yerine getirilmişse MVP tamamdır. Doğrulanamayan kriterleri açıkça belirt.

## Bütün fazlarda geçerli kurallar

- `main_spec.md` ürün ve teknik kapsam için **tek doğruluk kaynağıdır**. Bu dosya ile çelişen veya eksik görünen bir konu çıkarsa gereksiz özellik icat etme; minimum güvenli çözümü seç ve sapmayı raporla.
- Mevcut repoyu, testleri, migration'ları, route'ları ve paket sürümlerini **önce incele**. Varsa çalışan uygulamayı yeniden kurma; onaysız büyük refactor yapma.
- Yalnız bu fazın kapsamını uygula. Sonraki fazın özelliğini, placeholder panelini, modelini veya servisini peşinen ekleme; yalnız açıkça belirtilmiş bağımlılık hazırlıklarını yap.
- **Kesin kapsam dışı:** Ödeme, abonelik, paket, kota, faturalandırma, sipariş/sepet, POS, masa bazlı QR, analitik, çoklu personel/şube, özel domain, çoklu dil, sürükle-bırak editör, microservice.
- Kullanıcıdan gelen `tenant_id` değerini yetki kaynağı kabul etme. Tenant sorguları, ilişkiler, mutation ve önbellek için sunucuda tenant bağlamı uygula.
- Backend doğrulama ve authorization zorunludur. UI denetimleri güvenlik sınırı değildir.
- Var olan çalışan davranışı koru. Gerekliyse kapsamın gerektirdiği küçük, güvenli migration'lar yap.
- Faz sonunda ilgili otomatik testleri çalıştır; çalıştırılamayan komut ve nedeni açıkça yaz. **Test edilmediği halde başarılı olduğunu iddia etme.**
- Her fazın sonunda: değişen dosyalar, migration'lar, test komutları/sonuçları, doğrulanan kriterler, açık riskler ve bir sonraki faz için notları kısa raporla.

## Coding agent'a görev olarak ver

> Repo'yu ve `main_spec.md` dosyasını incele. Yalnızca `phase-09` planındaki işleri, bu planın bağımlılıkları ve kapsam sınırları içinde uygula. Mevcut çalışan davranışı bozma. Belirsizlikte kapsamı genişletme. Her gerekli test için gerçek komut ve sonuç bildir; eksikleri saklama. Faz bittiğinde ilerleme raporu ve bir sonraki faza geçiş koşullarını yaz.
