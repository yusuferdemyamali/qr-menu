<a name="menuvilla"></a>

<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/logo/logo-wordmark-dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="public/logo/logo-wordmark.svg">
    <img src="public/logo/logo-wordmark.svg" width="300" alt="Menuvilla">
  </picture>
</h1>

<p align="center"><strong>Open-source, self-hosted QR menus for restaurants and cafés.</strong></p>

<p align="center">
  <a href="composer.lock"><img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat" alt="Laravel 13"></a>
  <a href="docs/deployment/docker.md"><img src="https://img.shields.io/badge/Docker-Compose-2496ED?style=flat" alt="Docker Compose"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0--only-18251C?style=flat" alt="AGPL-3.0-only license"></a>
</p>

<p align="center">
  <a href="https://yusuferdemyamali.github.io/qr-menuvilla/en/">Project site</a> ·
  <a href="#quick-start">Quick start</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="#author">Author</a>
</p>

<picture>
  <source media="(max-width: 480px)" srcset="docs/assets/readme/public-menu-mobile.webp">
  <img src="docs/assets/readme/public-menu-desktop.webp" alt="A Menuvilla café menu showing category navigation and menu items with photos and prices.">
</picture>

## Theme showcase

<p align="center">
  <a href="docs/assets/readme/theme-noir.webp"><img src="docs/assets/readme/theme-noir.webp" width="30%" alt="Noir mobile theme with dark surfaces and warm accents."></a>
  <a href="docs/assets/readme/theme-botanica.webp"><img src="docs/assets/readme/theme-botanica.webp" width="30%" alt="Botanica mobile theme with green accents and circular product photos."></a>
  <a href="docs/assets/readme/theme-bistro.webp"><img src="docs/assets/readme/theme-bistro.webp" width="30%" alt="Bistro mobile theme with dotted price lines."></a>
  <br>
  <sub>Noir · Botanica · Bistro</sub>
</p>

## Owner dashboard

<p align="center">
  <a href="docs/assets/readme/owner-dashboard.webp"><img src="docs/assets/readme/owner-dashboard.webp" width="48%" alt="Owner dashboard showing business details and menu shortcuts."></a>
  <a href="docs/assets/readme/owner-products.webp"><img src="docs/assets/readme/owner-products.webp" width="48%" alt="Menu management with categories, product prices, and publication states."></a>
  <br>
  <sub>Overview · Categories and products</sub>
</p>

<p align="center">
  <a href="docs/assets/readme/owner-theme.webp"><img src="docs/assets/readme/owner-theme.webp" width="48%" alt="Appearance screen with theme choices for the published menu."></a>
  <a href="docs/assets/readme/owner-qr.webp"><img src="docs/assets/readme/owner-qr.webp" width="48%" alt="QR screen showing the public menu URL and PNG and SVG download actions."></a>
  <br>
  <sub>Theme selection · QR downloads</sub>
</p>

<a name="features"></a>

Each business has its own menu and dashboard. Manage products, publish pages, choose from [ten themes](docs/theme-collection.md), and download PNG or SVG QR codes. The interface supports English and Turkish.

## Quick start

Use Docker with the Compose plugin.

```sh
git clone https://github.com/yusuferdemyamali/qr-menu.git
cd qr-menu
docker compose -f compose.selfhost.yaml up -d --build
```

Open [qrmenu.localhost:8000](http://qrmenu.localhost:8000/) or try the [local demo](http://qrmenu.localhost:8000/demo).

Compose exposes the app on all host interfaces by default. Limit local access with a firewall or loopback-only port binding. Follow the production guide before exposing the service online. [Docker guide](docs/deployment/docker.md) · [Production guide](docs/deployment/production.md)

## Documentation

<a name="getting-started"></a>
<a name="local-development"></a>
<a name="technology-stack"></a>
<a name="architecture-at-a-glance"></a>
<a name="testing"></a>

[Documentation index](docs/README.md) · [Local development](docs/README.md#local-development) · [Technology stack](docs/README.md#technology-stack) · [Architecture](docs/architecture/overview.md) · [Testing](docs/engineering/testing.md) · [Project site maintenance](docs/deployment/github-pages.md)

## Author

[Yusuf Erdem Yamalı (@yusuferdemyamali)](https://github.com/yusuferdemyamali) · Full Stack Web Developer

<a name="contributing-and-maintenance"></a>
<a name="licensing"></a>

[Contributing](CONTRIBUTING.md) · [Code of Conduct](CODE_OF_CONDUCT.md) · [Security](SECURITY.md) · [Maintenance](docs/README.md#contributing-and-maintenance) · [AGPL-3.0-only license](LICENSE) · [Third-party notices](THIRD_PARTY_NOTICES.md)

[Changelog](CHANGELOG.md) · [v1.0.0 release notes](docs/releases/v1.0.0.md)
