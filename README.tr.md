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
  <a href="https://yusuferdemyamali.github.io/qr-menuvilla/">Proje sitesi</a> ·
  <a href="#hızlı-başlangıç">Hızlı başlangıç</a> ·
  <a href="#dokümantasyon">Dokümantasyon</a> ·
  <a href="README.md">English</a> ·
  <a href="#geliştirici">Geliştirici</a>
</p>

<picture>
  <source media="(max-width: 480px)" srcset="docs/assets/readme/public-menu-mobile.webp">
  <img src="docs/assets/readme/public-menu-desktop.webp" alt="Bir kafenin Menuvilla menüsünde kategori gezinmesi, ürün fotoğrafları ve fiyatlar.">
</picture>

## Tema vitrini

<p align="center">
  <a href="docs/assets/readme/theme-noir.webp"><img src="docs/assets/readme/theme-noir.webp" width="30%" alt="Koyu yüzeyler ve sıcak vurgularla Noir temasının mobil görünümü."></a>
  <a href="docs/assets/readme/theme-botanica.webp"><img src="docs/assets/readme/theme-botanica.webp" width="30%" alt="Yeşil vurgular ve dairesel ürün fotoğraflarıyla Botanica temasının mobil görünümü."></a>
  <a href="docs/assets/readme/theme-bistro.webp"><img src="docs/assets/readme/theme-bistro.webp" width="30%" alt="Noktalı fiyat satırlarıyla Bistro temasının mobil görünümü."></a>
  <br>
  <sub>Noir · Botanica · Bistro</sub>
</p>

## İşletme yönetim paneli

<p align="center">
  <a href="docs/assets/readme/owner-dashboard.webp"><img src="docs/assets/readme/owner-dashboard.webp" width="48%" alt="İşletme bilgilerini ve menü kısayollarını gösteren yönetim paneli."></a>
  <a href="docs/assets/readme/owner-products.webp"><img src="docs/assets/readme/owner-products.webp" width="48%" alt="Kategorileri, ürün fiyatlarını ve yayın durumlarını gösteren menü yönetimi."></a>
  <br>
  <sub>Genel bakış · Kategoriler ve ürünler</sub>
</p>

<p align="center">
  <a href="docs/assets/readme/owner-theme.webp"><img src="docs/assets/readme/owner-theme.webp" width="48%" alt="Yayınlanan menü için tema seçeneklerini gösteren görünüm ekranı."></a>
  <a href="docs/assets/readme/owner-qr.webp"><img src="docs/assets/readme/owner-qr.webp" width="48%" alt="Menü adresini ve PNG ile SVG indirme düğmelerini gösteren QR kod ekranı."></a>
  <br>
  <sub>Tema seçimi · QR kod indirme</sub>
</p>

<a name="özellikler"></a>

Her işletmenin kendi menüsü ve yönetim paneli vardır. Ürünleri düzenleyin, sayfalar yayınlayın, [on temadan](docs/theme-collection.md) birini seçin ve QR kodları PNG veya SVG olarak indirin. Arayüz Türkçe ve İngilizce kullanılabilir.

## Hızlı başlangıç

Docker ve Compose eklentisini kullanın.

```sh
git clone https://github.com/yusuferdemyamali/qr-menu.git
cd qr-menu
docker compose -f compose.selfhost.yaml up -d --build
```

[qrmenu.localhost:8000](http://qrmenu.localhost:8000/) adresini açın veya [yerel örnek menüyü](http://qrmenu.localhost:8000/demo) deneyin.

Compose, varsayılan olarak uygulamayı ana makinenin tüm ağ arayüzlerine açar. Yerel erişimi güvenlik duvarıyla veya yalnızca loopback adresine port bağlayarak sınırlayın. Uygulamayı internete açmadan önce üretim kılavuzunu izleyin. [Docker kılavuzu](docs/deployment/docker.md) · [Üretim kılavuzu](docs/deployment/production.md)

## Dokümantasyon

<a name="i̇lk-kurulum"></a>
<a name="yerel-geliştirme"></a>
<a name="teknoloji-yığını"></a>
<a name="mimariye-genel-bakış"></a>
<a name="testler"></a>

[Dokümantasyon dizini](docs/README.tr.md) · [Yerel geliştirme](docs/README.tr.md#yerel-geliştirme) · [Teknoloji yığını](docs/README.tr.md#teknoloji-yığını) · [Mimari](docs/architecture/overview.md) · [Testler](docs/engineering/testing.md)

## Geliştirici

[Yusuf Erdem Yamalı (@yusuferdemyamali)](https://github.com/yusuferdemyamali) · Full Stack Web Developer

<a name="katkı-ve-bakım"></a>
<a name="lisans"></a>

[Katkı kılavuzu](CONTRIBUTING.md) · [Davranış kuralları](CODE_OF_CONDUCT.md) · [Güvenlik](SECURITY.md) · [Bakım](docs/README.tr.md#katkı-ve-bakım) · [AGPL-3.0-only lisansı](LICENSE) · [Üçüncü taraf bildirimleri](THIRD_PARTY_NOTICES.md)

[Değişiklik günlüğü](CHANGELOG.md) · [v1.0.0 sürüm notları](docs/releases/v1.0.0.md)
