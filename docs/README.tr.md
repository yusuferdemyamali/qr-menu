# Menuvilla dokümantasyonu

[Ürün tanıtımı](../README.tr.md) · [English](README.md)

## Docker kurulumu

[Docker hızlı başlangıç](../README.tr.md#hızlı-başlangıç) adımlarını izleyin. Kurulum PostgreSQL ve Redis’i başlatır, veritabanı şemasını oluşturur ve kalıcı bir uygulama anahtarı üretir. Ana makinedeki `8000` portu konteynerdeki `8080` portuna yönlenir. PostgreSQL ve Redis, Compose ağı içinde kalır. Yerel DNS çözümlemesi çalışmazsa `qrmenu.localhost` ve seçtiğiniz `<slug>.qrmenu.localhost` adreslerini `127.0.0.1` ile eşleyin.

Ayarları değiştirmek için [`.env.docker.example`](../.env.docker.example) dosyasını `.env.docker` olarak kopyalayın ve her Compose komutuna `--env-file .env.docker` ekleyin. `APP_URL` ile `HTTP_PORT` aynı portu kullanmalı. `BASE_DOMAIN` yalnızca alan adını içermeli. İnternete açık kurulumda güçlü `DB_PASSWORD` ve `REDIS_PASSWORD` parolaları belirleyin. Wildcard DNS, HTTPS ve güvenilir bir ters vekil sunucu yapılandırın. [Docker kılavuzu](deployment/docker.md) · [Üretim kılavuzu](deployment/production.md)

## Yerel geliştirme

PDO PostgreSQL, GD ve XMLWriter eklentileriyle PHP 8.5, Composer 2, npm 12 ile Node 26 ve rootless Podman kullanın. Örnek yapılandırma, PostgreSQL için yerel `55432` portundaki `qrmenu_dev` veritabanını ve Redis için yerel `56379` portunu kullanır.

```sh
git clone https://github.com/yusuferdemyamali/qr-menu.git
cd qr-menu
bash scripts/dev-services.sh
composer install --no-interaction --prefer-dist
npm ci --allow-remote=all

if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --quiet
fi

php artisan migrate
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Mevcut bir çalışma kopyasında veritabanı şemasını güncellemeden önce hedef veritabanını kontrol edin ve kurulumun uygulama anahtarını koruyun. [qrmenu.localhost:8000](http://qrmenu.localhost:8000/) adresini açın ve `/kayit` sayfasından bir işletme kaydedin. İşletme sahibi kendi alt alan adında `/yonetim/giris` yolundan giriş yapar.

- Ön yüz değişikliklerinin anında yüklenmesi için ikinci bir terminalde `npm run dev` çalıştırın.
- Geçici bir kurulumda `php artisan menuvilla:demo` komutuyla `http://demo-bistro.qrmenu.localhost:8000/` adresinde örnek bir menü oluşturun. Örnek menüye bağlı işletme sahibi hesabı yoktur.
- Yerel bir platform yöneticisi oluşturmak için etkileşimli terminalde `php artisan platform:admin:create admin@example.test` çalıştırın. Ana alan adındaki `/admin` yolundan giriş yapın.
- Yerel e-posta altyapısı iletileri bellekte tutar. Şifre sıfırlama e-postası göndermek için [yapılandırma başvurusuna](deployment/configuration.md) bakın.
- Plana bağlı özellikleri denemek için platform panelinden bir plan atayın. İşletme sahibinin plan aktivasyonunu yerelde test etmek için `SUBSCRIPTION_ACTIVATION_MODE` değerini `simulated` olarak ayarlayın. Yönetici atamaları bu ayardan bağımsız çalışır.

## Teknoloji yığını

| Katman                          | Teknolojiler                                                           |
| ------------------------------- | ---------------------------------------------------------------------- |
| Sunucu tarafı                   | PHP, Laravel, Spatie Multitenancy                                      |
| İşletme ve platform arayüzleri  | Inertia, React, TypeScript                                             |
| Ziyaretçi menüleri ve sayfaları | Blade, Tailwind CSS                                                    |
| Veri ve önbellek                | PostgreSQL, Redis                                                      |
| Derleme ve çalıştırma           | Vite Plus, FrankenPHP, Docker Compose, isteğe bağlı Dokploy ve Traefik |

Paket sürümleri [Composer](../composer.lock) ve [npm](../package-lock.json) kilit dosyalarında sabitlenir. [CI](../.github/workflows/tests.yml), PHP 8.5 ve Node 26 kullanır.

## Mimariye genel bakış

Tek bir modüler Laravel uygulaması, ana alan adında kayıt ekranını ve platform yönetimini sunar. Doğrulanan her işletme alt alan adında ziyaretçi menüsü `/`, işletme paneli `/yonetim` yolunda açılır. İşletmeler ortak PostgreSQL şemasını kullanır. Veriler uygulama katmanında işletmeye göre kapsamlanır ve veritabanı kısıtlarıyla korunur. Medya dosyaları erişim denetimiyle yerel veya S3 uyumlu depolamadan sunulur.

[Sisteme genel bakış](architecture/overview.md) · [İstek yaşam döngüsü](architecture/request-lifecycle.md) · [İşletme izolasyonu](architecture/multi-tenancy.md)

## Testler

```sh
bash scripts/dev-services.sh
npm run build
composer ci:check
```

Testler geçici PostgreSQL veritabanında çalışır ve geliştirme veritabanının yenilenmesini engeller. İşletme izolasyonunu hedefli sınamak için `php artisan test --filter=TenantIsolationTest` çalıştırın. [Test kılavuzu](engineering/testing.md)

## Dokümantasyon

| Mimari                                                         | Dağıtım                                                        | Mühendislik                                            |
| -------------------------------------------------------------- | -------------------------------------------------------------- | ------------------------------------------------------ |
| [Genel bakış](architecture/overview.md)                   | [Docker](deployment/docker.md)                            | [Performans](engineering/performance.md)          |
| [Sistem tasarımı](architecture/system-design.md)          | [Üretim](deployment/production.md)                        | [Performans ölçümleri](engineering/benchmarks.md) |
| [Çoklu işletme yapısı](architecture/multi-tenancy.md)     | [Yapılandırma](deployment/configuration.md)               | [Güvenlik](engineering/security.md)               |
| [Veritabanı tasarımı](architecture/database-design.md)    | [Yedekleme ve geri yükleme](deployment/backup-restore.md) | [Testler](engineering/testing.md)                 |
| [İstek yaşam döngüsü](architecture/request-lifecycle.md)  | [Sorun giderme](deployment/troubleshooting.md)            |                                                        |
| [Tema motoru](architecture/theme-engine.md)               |                                                                |                                                        |
| [Önbellek stratejisi](architecture/caching-strategy.md)   |                                                                |                                                        |
| [Mimari kararlar](architecture/architecture-decisions.md) |                                                                |                                                        |

[İlk MVP spesifikasyonu](main_spec.md), abonelik ve arayüz yerelleştirmesi eklenmeden önce yazıldı. Ayrıntılar ve doğrulama geçmişi için [tema kataloğuna](theme-collection.md), [yerelleştirme kılavuzuna](internationalization.md) ve [faz raporuna](phase-execution-report.md) bakın.

## Katkı ve bakım

Hata bildirimleri, fikirler, dokümantasyon iyileştirmeleri ve değişiklik önerileri kabul edilir. [Katkı kılavuzu](../CONTRIBUTING.md) ve [davranış kuralları](../CODE_OF_CONDUCT.md) ile başlayın. Güvenlik açıklarını özel olarak bildirmek için [güvenlik politikasını](../SECURITY.md) izleyin.

Menuvilla bir portföy projesidir. Proje geliştiricisi bildirimleri ve değişiklik önerilerini zamanı elverdiğince inceler. Yazılım olduğu gibi, garantisiz sunulur. Hizmet seviyesi anlaşması, sürüm takvimi, yeni özellik taahhüdü, garantili yanıt süresi ve ticari destek yoktur. [Değişiklik günlüğü](../CHANGELOG.md) · [v1.0.0 sürüm notları](releases/v1.0.0.md)

## Lisans

Menuvilla'nın özgün kaynak kodu ve projeye ait materyaller yalnızca [GNU Affero Genel Kamu Lisansı v3.0](../LICENSE) (`AGPL-3.0-only`) kapsamında lisanslanır.

Menuvilla'yı değiştirir ve kullanıcıların değiştirdiğiniz sürümle ağ üzerinden etkileşmesine izin verirseniz, 13. madde uyarınca kullanıcılara o sürümün karşılık gelen kaynak koduna ağ üzerinden ücretsiz erişme olanağını belirgin biçimde sunmalısınız. Konteyner imajı dahil nesne kodu dağıtırken 6. maddedeki kaynak dağıtım koşulları geçerlidir. [Lisans metni](../LICENSE)

Üçüncü taraf kod, yazı tipleri ve medya kendi koşullarına tabidir. Menuvilla adı ve logoları ticari markalardır. Marka kullanımı ayrı izin gerektirir. [Üçüncü taraf ve marka bildirimleri](../THIRD_PARTY_NOTICES.md)
