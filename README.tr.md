<a name="menuvilla"></a>

<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/logo/logo-wordmark-dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="public/logo/logo-wordmark.svg">
    <img src="public/logo/logo-wordmark.svg" width="300" alt="Menuvilla">
  </picture>
</h1>

<p align="center"><strong>Restoran ve kafeler için kendi sunucunuzda çalışan açık kaynaklı QR menü.</strong></p>

<p align="center">
  <a href="composer.lock"><img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat" alt="Laravel 13"></a>
  <a href="docs/deployment/docker.md"><img src="https://img.shields.io/badge/Docker-Compose-2496ED?style=flat" alt="Docker Compose"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0--only-18251C?style=flat" alt="AGPL-3.0-only lisansı"></a>
</p>

<p align="center">
  <a href="#hızlı-başlangıç">Hızlı başlangıç</a> ·
  <a href="#dokümantasyon">Dokümantasyon</a> ·
  <a href="README.md">English</a> ·
  <a href="#geliştirici">Geliştirici</a>
</p>

<picture>
  <source media="(max-width: 480px)" srcset="docs/assets/readme/public-menu-mobile.webp">
  <img src="docs/assets/readme/public-menu-desktop.webp" alt="Bir kafenin Menuvilla menüsünde kategori gezinmesi, ürün fotoğrafları ve fiyatlar.">
</picture>

Menuvilla her işletmeye kendi alt alan adında bir ziyaretçi menüsü ve ayrı bir yönetim paneli sunar. Misafirler QR kodu tarayarak menüyü tarayıcıda açar. İşletme sahibi ürünleri, fiyatları ve satış durumunu panelden günceller.

## Özellikler

- Menü kategorilerini ve ürünleri fotoğraf, fiyat, satış durumu, içerik, alerjen ve kalori bilgileriyle düzenleyin.
- On temadan birini seçin, görünümü özelleştirin ve değişiklikleri yönetim panelinde önizleyin.
- Yapılandırılmış içerik bloklarıyla ek sayfalar yayınlayın.
- Menü adresi için sunucuda üretilen PNG ve SVG QR kodlarını indirin.
- Türkçe ve İngilizce arayüz arasında geçiş yapın. İşletmeler menü ve sayfa içeriklerini tek bir dilde girer.
- Platform panelinden işletmeleri ve abonelikleri yönetin. Kullanılabilir özellikleri ve kotaları işletmeye atanan plan belirler. Kontrollü ortamlarda panelden plan aktivasyonu simüle edilebilir. Ödeme işleme ve otomatik faturalandırma mevcut kapsamın dışındadır.

## Hızlı başlangıç

Güvendiğiniz bir makinede Docker ve Compose eklentisini kullanın. Depoyu klonlayıp tüm servisleri başlatın.

```sh
git clone https://github.com/yusuferdemyamali/qr-menu.git
cd qr-menu
docker compose -f compose.selfhost.yaml up -d --build
```

Henüz birleştirilmemiş bir değişikliği denemek için `git clone` sonrasına `--branch <dal-adı>` ekleyin ve pull request dalının adını kullanın.

[qrmenu.localhost:8000](http://qrmenu.localhost:8000/) adresini açıp `/kayit` üzerinden bir işletme kaydedin veya [yerel örnek menüyü](http://qrmenu.localhost:8000/demo) görüntüleyin. Yerel DNS çözümlemesi çalışmazsa `qrmenu.localhost` ve seçtiğiniz `<slug>.qrmenu.localhost` adreslerini `127.0.0.1` ile eşleyin.

Varsayılan kurulum PostgreSQL ve Redis'i başlatır, veritabanı şemasını oluşturur ve kalıcı bir uygulama anahtarı üretir. Uygulamanın konteynerdeki `8080` portu ana makinede `8000` portuna açılır. Compose varsayılan olarak uygulamayı ana makinenin tüm ağ arayüzlerinden erişilebilir kılar. Yerel kullanımda erişimi güvenlik duvarıyla veya yalnızca loopback arayüzünü kullanan bir Compose ayarıyla sınırlayın. PostgreSQL ve Redis, Compose ağı içinde kalır.

Ayarları değiştirmek için [`.env.docker.example`](.env.docker.example) dosyasını `.env.docker` olarak kopyalayın ve her Compose komutuna `--env-file .env.docker` ekleyin. `APP_URL` ile `HTTP_PORT` aynı portu kullanmalı. `BASE_DOMAIN` yalnızca alan adını içermeli. İnternete açık kurulumda güçlü `DB_PASSWORD` ve `REDIS_PASSWORD` parolaları belirleyin. Wildcard DNS, HTTPS ve güvenilir bir ters vekil sunucu yapılandırın. [Docker kılavuzu](docs/deployment/docker.md) · [Üretim kılavuzu](docs/deployment/production.md)

## Tema vitrini

Aynı menünün Noir, Botanica ve Bistro görünümlerini inceleyin. Bu üçü [on temalık koleksiyonda](docs/theme-collection.md) yer alır.

<p align="center">
  <img src="docs/assets/readme/theme-noir.webp" width="30%" alt="Koyu yüzeyler ve sıcak vurgular içeren Noir temasının mobil görünümü.">
  <img src="docs/assets/readme/theme-botanica.webp" width="30%" alt="Yeşil vurgular ve botanik detaylar içeren Botanica temasının mobil görünümü.">
  <img src="docs/assets/readme/theme-bistro.webp" width="30%" alt="Kafe ürünlerini dergi tarzında sergileyen Bistro temasının mobil görünümü.">
</p>

## İşletme yönetim paneli

<details>
  <summary>Panele genel bakış</summary>

![İşletme bilgileri ve menü yönetimi kısayollarının yer aldığı yönetim paneli.](docs/assets/readme/owner-dashboard.webp)

</details>

<details>
  <summary>Kategoriler ve ürünler</summary>

![Kategoriler, ürün listesi, fiyatlar ve yayın durumlarını gösteren menü yönetim ekranı.](docs/assets/readme/owner-products.webp)

</details>

<details>
  <summary>Tema seçimi</summary>

![Ziyaretçi menüsü için tema seçeneklerini gösteren görünüm ekranı.](docs/assets/readme/owner-theme.webp)

</details>

<details>
  <summary>QR kod indirme</summary>

![Ziyaretçi menüsü adresini ve PNG ile SVG indirme düğmelerini gösteren QR kod ekranı.](docs/assets/readme/owner-qr.webp)

</details>

## İlk kurulum

### Yerel geliştirme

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
- Yerel e-posta altyapısı iletileri bellekte tutar. Şifre sıfırlama e-postası göndermek için [yapılandırma başvurusuna](docs/deployment/configuration.md) bakın.
- Plana bağlı özellikleri denemek için platform panelinden bir plan atayın. İşletme sahibinin plan aktivasyonunu yerelde test etmek için `SUBSCRIPTION_ACTIVATION_MODE` değerini `simulated` olarak ayarlayın. Yönetici atamaları bu ayardan bağımsız çalışır.

## Teknoloji yığını

| Katman                          | Teknolojiler                                                           |
| ------------------------------- | ---------------------------------------------------------------------- |
| Sunucu tarafı                   | PHP, Laravel, Spatie Multitenancy                                      |
| İşletme ve platform arayüzleri  | Inertia, React, TypeScript                                             |
| Ziyaretçi menüleri ve sayfaları | Blade, Tailwind CSS                                                    |
| Veri ve önbellek                | PostgreSQL, Redis                                                      |
| Derleme ve çalıştırma           | Vite Plus, FrankenPHP, Docker Compose, isteğe bağlı Dokploy ve Traefik |

Paket sürümleri [Composer](composer.lock) ve [npm](package-lock.json) kilit dosyalarında sabitlenir. [CI](.github/workflows/tests.yml), PHP 8.5 ve Node 26 kullanır.

## Mimariye genel bakış

Tek bir modüler Laravel uygulaması, ana alan adında kayıt ekranını ve platform yönetimini sunar. Doğrulanan her işletme alt alan adında ziyaretçi menüsü `/`, işletme paneli `/yonetim` yolunda açılır. İşletmeler ortak PostgreSQL şemasını kullanır. Veriler uygulama katmanında işletmeye göre kapsamlanır ve veritabanı kısıtlarıyla korunur. Medya dosyaları erişim denetimiyle yerel veya S3 uyumlu depolamadan sunulur.

[Sisteme genel bakış](docs/architecture/overview.md) · [İstek yaşam döngüsü](docs/architecture/request-lifecycle.md) · [İşletme izolasyonu](docs/architecture/multi-tenancy.md)

## Testler

```sh
bash scripts/dev-services.sh
npm run build
composer ci:check
```

Testler geçici PostgreSQL veritabanında çalışır ve geliştirme veritabanının yenilenmesini engeller. İşletme izolasyonunu hedefli sınamak için `php artisan test --filter=TenantIsolationTest` çalıştırın. [Test kılavuzu](docs/engineering/testing.md)

## Dokümantasyon

| Mimari                                                         | Dağıtım                                                        | Mühendislik                                            |
| -------------------------------------------------------------- | -------------------------------------------------------------- | ------------------------------------------------------ |
| [Genel bakış](docs/architecture/overview.md)                   | [Docker](docs/deployment/docker.md)                            | [Performans](docs/engineering/performance.md)          |
| [Sistem tasarımı](docs/architecture/system-design.md)          | [Üretim](docs/deployment/production.md)                        | [Performans ölçümleri](docs/engineering/benchmarks.md) |
| [Çoklu işletme yapısı](docs/architecture/multi-tenancy.md)     | [Yapılandırma](docs/deployment/configuration.md)               | [Güvenlik](docs/engineering/security.md)               |
| [Veritabanı tasarımı](docs/architecture/database-design.md)    | [Yedekleme ve geri yükleme](docs/deployment/backup-restore.md) | [Testler](docs/engineering/testing.md)                 |
| [İstek yaşam döngüsü](docs/architecture/request-lifecycle.md)  | [Sorun giderme](docs/deployment/troubleshooting.md)            |                                                        |
| [Tema motoru](docs/architecture/theme-engine.md)               |                                                                |                                                        |
| [Önbellek stratejisi](docs/architecture/caching-strategy.md)   |                                                                |                                                        |
| [Mimari kararlar](docs/architecture/architecture-decisions.md) |                                                                |                                                        |

[İlk MVP spesifikasyonu](docs/main_spec.md), abonelik ve arayüz yerelleştirmesi eklenmeden önce yazıldı. Ayrıntılar ve doğrulama geçmişi için [tema kataloğuna](docs/theme-collection.md), [yerelleştirme kılavuzuna](docs/internationalization.md) ve [faz raporuna](docs/phase-execution-report.md) bakın.

## Geliştirici

[Yusuf Erdem Yamalı (@yusuferdemyamali)](https://github.com/yusuferdemyamali) · Full Stack Web Developer

## Katkı ve bakım

Hata bildirimleri, fikirler, dokümantasyon iyileştirmeleri ve değişiklik önerileri kabul edilir. [Katkı kılavuzu](CONTRIBUTING.md) ve [davranış kuralları](CODE_OF_CONDUCT.md) ile başlayın. Güvenlik açıklarını özel olarak bildirmek için [güvenlik politikasını](SECURITY.md) izleyin.

Menuvilla bir portföy projesidir. Proje geliştiricisi bildirimleri ve değişiklik önerilerini zamanı elverdiğince inceler. Yazılım olduğu gibi, garantisiz sunulur. Hizmet seviyesi anlaşması, sürüm takvimi, yeni özellik taahhüdü, garantili yanıt süresi ve ticari destek yoktur. [Değişiklik günlüğü](CHANGELOG.md) · [Taslak v1.0.0 sürüm notları](docs/releases/v1.0.0.md)

## Lisans

Menuvilla'nın özgün kaynak kodu ve projeye ait materyaller yalnızca [GNU Affero Genel Kamu Lisansı v3.0](LICENSE) (`AGPL-3.0-only`) kapsamında lisanslanır.

Menuvilla'yı değiştirir ve kullanıcıların değiştirdiğiniz sürümle ağ üzerinden etkileşmesine izin verirseniz, 13. madde uyarınca kullanıcılara o sürümün karşılık gelen kaynak koduna ağ üzerinden ücretsiz erişme olanağını belirgin biçimde sunmalısınız. Konteyner imajı dahil nesne kodu dağıtırken 6. maddedeki kaynak dağıtım koşulları geçerlidir. [Lisans metni](LICENSE)

Üçüncü taraf kod, yazı tipleri ve medya kendi koşullarına tabidir. Menuvilla adı ve logoları ticari markalardır. Marka kullanımı ayrı izin gerektirir. [Üçüncü taraf ve marka bildirimleri](THIRD_PARTY_NOTICES.md)
