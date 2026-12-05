# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Türkiye’de bağımsız kafelerden büyük restoranlara kadar yeme-içme işletmelerinin sahipleri, misafirlerine sunacakları menüyü yayımlar ve güncel tutar. Misafirler QR kodu okutarak menüyü hesap açmadan görüntüler. Platform yöneticisi ayrı bir yetki alanında işletmelerin durumunu yönetir.

## Product Purpose

Menuvilla, işletmelerin kendi dijital menülerini ve tanıtım sayfalarını yayımlamak için kullandığı bir platformdur. Başarı, işletme sahibinin menüyü oluşturabilmesi ve misafirinin QR kodla güncel menüye ulaşabilmesidir.

## Positioning

Her işletmenin kendine ait, sabit bir web adresi vardır. Menü içeriği veya görünümü değiştiğinde bu adres ve basılı QR kodunun hedefi değişmez. On hazır menü teması aynı içeriği farklı düzenlerle sunar.

## Operating Context

İşletme sahibi ana adresten kaydolur, işletmesine ayrılan adresten giriş yapar, menüsünü ve işletme bilgilerini düzenler. Menüde kullanılacak kategorileri, ürünleri, fiyatları, fotoğrafları ve tükenen ürün durumunu yönetir. Profil ve tanıtım sayfalarını yayımlayabilir. Panelde QR kodunu PNG veya SVG olarak indirip masada ya da girişte kullanabilir.

## Capabilities and Constraints

Ürün kapsamı [ana spesifikasyonda](docs/main_spec.md) tanımlıdır. MVP’de ödeme, sipariş, abonelik, fiyatlandırma, analitik veya stok takibi yoktur. Menüdeki “Tükendi” durumu stok takibi değildir. İşletmelerin verileri ve yönetim yetkileri birbirinden ayrıdır. Türkiye öncelikli pazardır; çoklu dil özelliği bu aşamada yoktur.

## Brand Commitments

Marka adı **Menuvilla**, görsel yazımı **menuvilla**, sloganı **Yeni nesil menü**. Türkçe metinler doğrudan, anlaşılır ve samimi olmalı; varsayılan hitap “siz”dir. Gastronomiye hizmet veren bir teknoloji ürünü olarak konuşur, restoran veya sipariş uygulaması gibi davranmaz. Kimliğin tek yetkili referansı [marka kılavuzudur](docs/brand-guidelines.md).

## Evidence on Hand

Marka varlıkları `public/logo/` dizinindedir. Ana sayfadaki on tema örneği gerçek Blade temalarından (kayıt defterindeki sıra ve açıklamayla, `landing/themes/` çekimleri); panel vitrini gerçek Inertia ürün yönetimi ekranından, hayalî Avlu işletmesinin örnek verisiyle alınmıştır. QR baskısı temsili bir metin kodlar; canlı bir menü adresi içermez. Üretilmiş kafe ve yemek görselleri kullanım ortamını gösterir; gerçek işletme veya müşteri fotoğrafı değildir. Ölçülmemiş sonuç, müşteri yorumu veya kullanım rakamı üretilmez.

## Product Principles

- İşletme sahibine menüsünü güncel tutabileceği tek bir yer sun.
- Misafir için taramadan menüye giden yolu kısa tut.
- Görünümü ve içeriği ayrı tut; tema değiştiğinde menü verisini değiştirme.
- Var olan ürün davranışını göster, henüz sunulmayan bir özellik veya ticari taahhüt verme.

## Accessibility & Inclusion

Temel ziyaretçi içeriği JavaScript olmadan okunabilmeli. Platform ana sayfasında WCAG AA metin kontrastı, görünür klavye odağı, anlamlı bağlantı adları ve dar ekranda yatay taşmasız gezinme hedeflenir.
