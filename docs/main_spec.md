# QR Menü SaaS — Ana Ürün ve Teknik Spesifikasyon

> **Dosya:** `main_spec.md`  
> **Durum:** MVP geliştirme spesifikasyonu  
> **Dil:** Türkçe  
> **Örnek domain:** `qrmenu.com` (gerçek domain daha sonra yapılandırılabilir)  
> **Temel ilke:** Tek uygulama, çok sayıda işletme, işletmeye özel subdomain, içerik ve tema.

## 1. Ürün özeti

QR Menü; kafe, restoran ve benzeri işletmelerin kendi subdomain'leri üzerinde QR kodla erişilebilen dijital menülerini ve temel tanıtım sayfalarını oluşturup yönetmelerini sağlayan **multi-tenant SaaS** uygulamasıdır.

İşletme sahibi kayıt olur, benzersiz subdomain'ini seçer, hazır temalardan birini aktif eder, kategorilerini/ürünlerini ve sayfalarını yönetir; ardından müşterilerin açacağı QR kodu indirir.

**MVP'de ödeme, abonelik, paket, faturalandırma ve ücretli aktivasyon yoktur.** Kayıt tamamlandığında işletme ücretsiz ve doğrudan kullanıma açılır. Bu kararı değiştirecek herhangi bir ödeme kontrolü, abonelik durumu veya özellik kısıtlama sistemi uygulanmayacaktır.

### 1.1 Hedef kullanıcılar

- **Ziyaretçi:** QR kodu okutup işletmenin yayınlanmış menü ve sayfalarını görüntüler; hesap açmaz.
- **İşletme sahibi (tenant owner):** İşletmesini, ürünlerini, kategorilerini, sayfalarını, temasını ve QR kodunu yönetir.
- **Platform yöneticisi (platform admin):** Kayıtlı işletmeleri görüntüler ve gerektiğinde bir işletmeyi aktif/pasif yapar.

### 1.2 MVP hedefi

Aşağıdaki akışın uçtan uca çalışması yeterli ve zorunludur:

1. Bir işletme platformun ana domaininden kayıt olur.
2. Benzersiz subdomain'i tahsis edilir (`afirmasi.qrmenu.com`).
3. İşletme sahibi kendi subdomain'indeki yönetim paneline giriş yapar.
4. İşletme logosunu ve temel bilgilerini düzenler.
5. Kategori/ürün ekler ve düzenler.
6. On hazır temadan birini seçer; sınırlı görünüm ayarlarını değiştirir.
7. İsteğe bağlı tanıtım sayfaları oluşturur/düzenler.
8. QR kodunu PNG veya SVG olarak indirir.
9. QR kodu okutan ziyaretçi, işletmenin seçtiği tema ile yayınlanmış menüsünü görür.
10. Bir işletmenin verisi ve yönetim yetkileri diğer işletmelere kesinlikle sızmaz.

## 2. Kapsam

### 2.1 MVP'ye dahil

| Modül | Kapsam |
|---|---|
| Kimlik doğrulama | İşletme kaydı, giriş/çıkış, şifre sıfırlama |
| Tenant yönetimi | Subdomain tahsisi, host üzerinden tenant çözümleme, tenant izolasyonu |
| İşletme paneli | İşletme profili ve logo yönetimi |
| Menü yönetimi | Kategori ve ürün CRUD, sıralama, yayınlama/gizleme; isteğe bağlı içerik, alerjen ve porsiyon başına kalori |
| Tema sistemi | Kodda tanımlı **10 farklı hazır tema**, seçme, önizleme, temel görünüm ayarları |
| Sayfa yönetimi | İşletmeye ait ek sayfalar için CRUD, basit içerik blokları, yayın durumu ve menü navigasyonu |
| QR kod | İşletmenin herkese açık menü adresi için QR kod oluşturma ve PNG/SVG indirme |
| Genel site | Ana domain için sade tanıtım/kayıt/giriş ekranları |
| Platform yönetimi | İşletme listesi, işletme detayları, aktif/pasif durumu |
| Altyapı | Ortak veritabanı, medya saklama, temel cache, testler ve Dokploy dağıtımı |

### 2.2 MVP kapsamı dışında — kesin sınır

Aşağıdakileri **geliştirme, veri modeli veya arayüz modülü olarak ekleme**:

- **Ödeme alma**, ödeme geçidi, kredi kartı, havale, webhook ile ödeme doğrulama.
- **Abonelik, paket, ücretli plan, deneme süresi, kota, faturalandırma, finansal raporlama.**
- QR menü içinden sipariş, sepet, masa siparişi, online ödeme, garson çağırma, mutfak ekranı veya POS entegrasyonu.
- Masa bazlı QR'lar, QR tarama istatistikleri veya analitik dashboard.
- Çoklu işletme personel rolleri, davet sistemi, gelişmiş RBAC veya çoklu şube.
- Özel domain bağlama (ör. `menu.isletme.com`); yalnızca platform subdomain'i.
- Çoklu dil, para birimi dönüştürme, stok yönetimi, kampanya/kupon/indirim motoru.
- Sürükle-bırak sayfa oluşturucu, HTML/CSS/JS kod editörü, üçüncü taraf tema mağazası.
- Mobil native uygulama, microservice mimarisi, işletme başına ayrı deployment veya ayrı veritabanı.
- Gereksiz CRUD modülleri, demo özellikler veya özellik fikirleri; mevcut kapsamı tamamlamak önceliklidir.

> **Geleceğe hazırlık:** Modülleri ayrıştırılmış kod yapısı tasarla; ancak MVP dışındaki özellikler için şimdiden tablo, servis, API veya panel alanı oluşturma.

## 3. Teknoloji ve mimari kararları

| Katman | Seçim | Not |
|---|---|---|
| Backend | **Laravel 13** (proje açılırken uyumlu güncel patch) | Tek backend ve uygulama |
| Yönetim UI | **React 19 + TypeScript + Inertia 3** | Laravel React starter kit |
| Stil/UI | **Tailwind CSS 4 + shadcn/ui** | Panelde tutarlı bileşenler |
| Ziyaretçiye açık menü/sayfalar | **Laravel Blade + Tailwind CSS** | SSR, hafif çıktı, hızlı ilk açılış |
| Veritabanı | **PostgreSQL** | Single database / shared schema |
| Multi-tenancy | **spatie/laravel-multitenancy** | Host çözümleme ve tenant bağlamı; izolasyon ayrıca uygulanır |
| Cache/queue altyapısı | **Redis** | Gerekli görülen menü cache'i ve iş kuyruğu altyapısı; ek özellik için kullanılmaz |
| Medya | **Laravel Storage (S3 uyumlu)** | Production için Cloudflare R2, local için yerel disk |
| QR oluşturma | Güvenilir bir PHP QR kütüphanesi | SVG/PNG üretimi sunucuda; haricî QR servisine bağımlılık yok |
| Build | **Vite** | React ve Blade asset'leri |
| Dağıtım | **Docker + Dokploy + Traefik** | Tek uygulama/tek deploy |
| DNS/SSL | **Cloudflare wildcard DNS** | `*.qrmenu.com` tek uygulamaya yönlenir |

**Mimari tarzı:** Modular Monolith. Frontend ve backend aynı repodadır. MVP için ayrı Next.js, NestJS, Node API, microservice veya tenant başına proje oluşturma.

**Not:** Laravel/Spatie paketlerinin sürümlerini birlikte uyumlu seç; major sürüm zorlamak yerine kurulumda resmi uyumluluk koşullarını doğrula. Belge tasarım kararını tarif eder; bağımlılık kilit dosyaları kurulum anında kesinleşir.

### 3.1 Önerilen sınırlar

```text
app/
  Modules/
    Tenancy/
    Auth/
    Business/
    Menu/
    Pages/
    Themes/
    QrCode/
    PlatformAdmin/
  Shared/

resources/
  js/                    # Inertia + React yönetim paneli
  views/
    public/              # Blade kamuya açık sayfalar
    themes/              # Ortak Blade menü/sayfa kabuğu ve bileşenleri

routes/
  web.php                # Ana domain / ortak başlangıç
  platform.php           # Platform yöneticisi route'ları
  tenant.php             # İşletme domainindeki route'lar
```

Bu klasör yapısı referanstır; Laravel convention'larını bozma. Modül sınırları net olsun fakat sırf modülerlik için yeni framework, karmaşık servis container katmanları veya gereksiz soyutlama ekleme.

## 4. Domain ve yönlendirme sözleşmesi

Örnek `BASE_DOMAIN=qrmenu.com` için:

| Host / yol | İşlev | Erişim |
|---|---|---|
| `https://qrmenu.com/` | Sade ürün tanıtım sayfası | Herkes |
| `https://qrmenu.com/kayit` | İşletme kaydı | Misafir |
| `https://qrmenu.com/giris` | İşletme slug'ı girilerek ilgili tenant giriş sayfasına yönlendirme | Misafir |
| `https://qrmenu.com/admin` | Merkezi platform paneli | Platform admin |
| `https://afirmasi.qrmenu.com/` | İşletmenin yayınlanmış QR menüsü | Herkes |
| `https://afirmasi.qrmenu.com/yonetim` | İşletme yönetim paneli | İşletme sahibi |
| `https://afirmasi.qrmenu.com/yonetim/giris` | İşletme girişi | Misafir |
| `https://afirmasi.qrmenu.com/{sayfa-slug}` | İşletmenin yayınlanmış ek sayfası | Herkes |

**Kurallar:**

- `BASE_DOMAIN` ve uygulama URL'leri `.env` ile yapılandırılabilir; kodda `qrmenu.com` sabitlenmez.
- Tenant, gelen **güvenilir host** üzerinden belirlenir; query string veya kullanıcı tarafından sağlanan `tenant_id` üzerinden değil.
- Sadece tam olarak `BASE_DOMAIN` veya `{slug}.{BASE_DOMAIN}` desenindeki host'lar beklenen route'lara erişebilir. Tanınmayan host/tenant `404` döndürür.
- `www`, `admin`, `api`, `app`, `mail`, `support`, `static`, `assets`, `yonetim`, `login`, `register` gibi sistem için ayrılan adlar tenant slug olarak kullanılamaz. Rezerv liste tek yerde tutulur.
- Tenant slug: küçük harfli ASCII harf/rakam/tire, 3–40 karakter; başta/sonda tire yok; benzersizlik DB seviyesinde sağlanır. Türkçe karakter ve boşluk normalize edilebilir fakat son değer kullanıcıya gösterilip doğrulanır.
- Slug MVP'de işletme oluşturulduktan sonra **değiştirilemez**, böylece basılmış QR kodlar bozulmaz.
- Aynı anda iki kayıt aynı slug'ı talep ederse işlem atomik yürütülür; yalnızca biri başarılı olur, diğeri anlaşılır doğrulama hatası alır.
- Yönetim yolu `yonetim` ve uygulamaya ayrılmış diğer yollar sayfa slug'ı olarak kullanılamaz.
- `*.qrmenu.com` wildcard DNS, SSL ve Traefik route konfigürasyonları deployment dokümanında yer alır. Wildcard SSL'nin yalnızca edge'de değil origin'e kadar doğru çalıştığı doğrulanır.

### 4.1 Kimlik doğrulama sınırı

- İşletme kaydı ana domainde yapılır. Başarılı kayıt sonrası ilgili işletmenin giriş ekranına yönlendirilir. Ana domain `/giris` ekranı işletme slug'ını alıp doğru tenant giriş ekranına yönlendirir; kullanıcı adı/şifre ile oturum açma işlemi tenant host'unda yapılır. **Subdomain'ler arası session paylaşımı zorunlu değildir**.
- İşletme oturumları tenant host'una bağlı tutulur; yetkisiz kullanıcı başka tenant'ın `/yonetim` alanını açamaz.
- Platform admin giriş ve yetkileri tenant-owner yetkilerinden ayrı kontrol edilir; admin'in tenant verisini düzenlemesini sağlayan taklit/impersonation mekanizması MVP'de yoktur.
- Güvenli şifre hashleme, CSRF, rate limiting, güvenli oturum çerezi, HTTPS ve temel auth korumaları zorunludur.

## 5. Multi-tenant veri mimarisi

### 5.1 Strateji

**Single Database + Shared Schema:** Bütün işletmeler aynı PostgreSQL veritabanında yer alır. Tenant'a ait tüm içerik tablolarında `tenant_id` zorunludur. İşletme verileri tenant bağlamı dışında okunamaz veya yazılamaz.

Örnek:

```text
tenants:   id=1, slug=afirmasi
           id=2, slug=bcafe

products:  id=101, tenant_id=1, name=Latte
           id=102, tenant_id=2, name=Latte
```

### 5.2 İzolasyonun uygulanması

- Request başında host'tan tenant çözümle; tenant mevcut değilse veya pasifse kamuya açık sayfayı sunma.
- İlgili tüm sorguları tenant bağlamında sınırla: `tenant_id` filtrelemesi + model/policy/service kontrolü.
- `tenant_id` formlardan isteme/kabul etme; sunucuda mevcut tenant bağlamından ata.
- `product_id`, `category_id`, `page_id` gibi ID tahminleriyle çapraz tenant okuma/güncelleme/silme önlenir.
- İlişkili kayıtların **aynı tenant'a ait olması** zorunludur (ürün kategorisi, sayfa blokları vb.). Mümkün olduğunda birleşik DB kısıtları kullan.
- Cache anahtarlarında tenant kimliği bulunur; bir tenant'ın menü cache'i diğerininkiyle çakışmaz.
- Yüklenen medyayı `tenants/{tenant_id}/...` altında ayır; dosyaya erişim politikalarını tenant bağlamına göre uygula.
- Queue/job kullanılıyorsa tenant-aware çalışmalı; tenant bağlamını kaybetmiş job sessizce başka tenant üzerinde işlem yapmamalı.
- Kayıt silinmesi, eşzamanlı istekler, route-model binding ve URL manipülasyonlarında izolasyon testleri yaz.
- **Önemli:** Spatie multitenancy tenant bağlamı sağlar; otomatik ve eksiksiz veri izolasyonu garantisi olarak kabul edilmez.

## 6. Fonksiyonel gereksinimler

### 6.1 İşletme kaydı ve başlangıç

**Kayıt alanları:** İşletme adı, istenen subdomain (`slug`), işletme sahibi adı, işletme sahibi e-posta adresi, şifre ve şifre onayı.

**Akış:**

1. Kullanıcı ana domaindeki kayıt formunu doldurur.
2. Slug sunucuda normalize/validate edilir; benzersizlik kontrol edilir.
3. Tek transaction içinde `tenant` ve `tenant_owner` hesabı oluşturulur.
4. Başlangıç teması `minimal` seçilir, işletme `active` olur; örnek ürün eklenmez.
5. Kullanıcı kendi tenant yönetim paneline giriş yaparak kurulumu tamamlar.

**Koşullar:**

- Başlangıçta bir tenant'ın bir sahibi vardır; çalışan/personel hesapları yoktur.
- Sahip e-posta adresi sistem genelinde benzersizdir; MVP'de bir hesap bir işletmeye bağlıdır.
- Başarılı kayıt için ödeme, paket seçimi veya abonelik adımı aranmaz.
- Başarısız kayıt transaction'ı yarım tenant bırakmaz.
- Şifre sıfırlama mevcut Laravel auth mekanizmalarıyla çalışır.

### 6.2 İşletme ayarları

Panelden düzenlenebilen alanlar:

- İşletme görünen adı.
- Kısa tanıtım/açıklama.
- Logo görseli.
- İsteğe bağlı kapak görseli.

Subdomain slug alanı **salt okunur** gösterilir. Kaydedilen değişiklikler kamuya açık menü ve sayfalara yansır.

### 6.3 Kategori yönetimi

- Kategori oluştur, listele, düzenle, sil.
- Alanlar: `name`, `sort_order`, `is_visible`.
- Kategoriler işletme içinde tanımlanır.
- Sıralama panelden değiştirilebilir (basit yukarı/aşağı veya sıralama kontrolü yeterli).
- Bir kategoriye bağlı ürün varsa kategori silme işlemini reddet ve anlaşılır hata göster; ürünleri sessizce silme/taşıma.
- Gizli kategoriler ve bunların ürünleri ziyaretçi menüsünde gösterilmez.

### 6.4 Ürün yönetimi

- Ürün oluştur, listele, düzenle, sil.
- Alanlar: `category_id`, `name`, `description` (opsiyonel), `price`, `image_path` (opsiyonel), `sort_order`, `is_visible`, `is_available`.
- **İçerik ve Besin Bilgileri** bölümünde açıklamadan bağımsız çok satırlı `ingredients`, Türk Gıda Kodeksi Ek-1'deki 14 gruptan çoklu `allergens` seçimi ve porsiyon başına `calories` (kcal) düzenlenir. Grup anahtarlarını sunucu doğrular ve Türkçe etiketlere dönüştürür.
- Üç alan da isteğe bağlı ve temizlenebilir. Kalori negatif olamaz; `0` geçerlidir. Boş değerler otomatik doldurulmaz, alerjen yokluğu beyanı sayılmaz ve yayını engellemez.
- Para birimi MVP'de **TRY**; fiyat sayısal/decimal saklanır, frontend'den gelen biçimlendirilmiş metin doğrudan kaydedilmez.
- Fiyat `>= 0` olmalı; görüntüleme Türkçe para formatını kullanır.
- Ürün yalnızca kendi tenant'ının kategorisine bağlanabilir.
- `is_visible=false` ürün ziyaretçiye hiç gösterilmez.
- `is_available=false` ürün tema içinde **"Tükendi"** benzeri bir durumla gösterilir; sipariş özelliği olmadığı için başka işlem yapılmaz.
- Görsel dosya türü/boyutu sunucuda doğrulanır; güvenli dosya adı oluşturulur. SVG upload kabul edilmez; JPG/PNG/WebP kabul edilir.
- Görseli olmayan ürünler düzgün görünür; kırık görsel gösterilmez.
- Ürün değişiklikleri yayınlanmış menüye yansır. Mevcut menü okuyucusu her istekte güncel tenant verisini alır, menü verisi cache'lenmez; ileride cache eklenirse yalnızca değişen tenant'ın kaydı temizlenir.

### 6.5 Tema sistemi

Koleksiyonda **10 dahili tema** bulunur: Canvas, Espresso, Noir, Riviera, Botanica, Street, Sakura, Patisserie, Azure ve Bistro. Mevcut seçimlerle geriye uyumluluk için Canvas `minimal`, Espresso `cafe`, Noir `premium` anahtarıyla saklanır. Varsayılan anahtar `minimal` kalır. Diğer yedi tema adı küçük harfle anahtar olarak kullanılır. Tasarım ve doğrulama ayrıntıları [tema koleksiyonu belgesindedir](theme-collection.md).

**Temel gereksinimler:**

- Temalar veritabanında kullanıcı tarafından yazılan HTML/CSS değil, **uygulama kodundaki güvenilir Blade component/layout yapıları** olarak tanımlanır.
- İşletme panelinde tema kartları ve bir önizleme alanı bulunur.
- Tema seçiminde menü, ürün ve sayfa verileri değiştirilmez veya kopyalanmaz.
- Temalar gerçek layout farkları göstermeli; yalnızca farklı renkleri olan aynı ekran olmamalı.
- Tüm temalar mobil öncelikli ve erişilebilir olmalı.
- Tema ayarları en az `primary_color` ve desteklenen sınırlı `font_key` seçeneklerini içerir; logo ortak işletme profilinden gelir.
- Tema ayarları allowlist ile doğrulanır; serbest CSS veya script çalıştırmaya izin verilmez.
- Önizleme, gerçek kamuya açık renderer'ı ve ürün detay bileşenini kullanmalı; panelde ayrı bir sahte React tema implementasyonu oluşturulmamalı. Boş menü için yalnızca yetkili canlı önizlemede örnek ürün detayları gösterilebilir; örnekler kaydedilmez ve kamuya açık menüye girmez.
- Tema veya ayar değişikliği kaydedildiğinde kamuya açık görünümde etkinleşir; diğer işletmeler etkilenmez.
- Geçersiz tema anahtarları güvenli biçimde reddedilir/varsayılan temaya düşürülür.

**Tema arayüz sözleşmesi:** Her tema aynı normalize `BusinessMenuViewData` / `PageViewData` verilerini alır. Veri hazırlama ve tenant filtreleme temanın içinde değil, ortak application/service katmanında yapılır. Böylece yeni tema eklemek için ürün CRUD'una dokunmak gerekmez.

### 6.6 Sayfa yönetimi (basit CMS)

İşletme sahibi QR menüsü dışında basit tanıtım sayfaları oluşturabilmelidir (ör. "Hakkımızda", "İletişim").

- Sayfa oluştur, listele, düzenle, sil.
- Alanlar: `title`, `slug`, `is_published`, `show_in_navigation`, `sort_order`.
- İçerik için sınırlı, yapılandırılmış bloklar: `heading`, `text`, `image`, `gallery`.
- Blok oluşturma, düzenleme, silme ve sıralama desteklenir.
- İçerik editörü serbest HTML/JavaScript çalıştırmaz; metin güvenli render edilir.
- Taslak sayfalar kamuya açık erişime kapalıdır; direkt URL üzerinden de açılmaz.
- Yayınlanmış ve navigasyonda gösterilen sayfalar aktif temanın üst/alt menüsünde görünür.
- Sayfa slug'ı tenant içinde benzersizdir; sistem yollarıyla çakışamaz.
- Ziyaretçi sayfaları da seçili tema ile aynı marka kimliği ve navigasyonu kullanır.
- **Menünün kendisi ayrı bir çekirdek ekran** (`/`) olarak kalır; silinebilir genel amaçlı sayfa değildir.
- Sürükle-bırak canvas, kod editörü, karmaşık rich-text widget'ları veya sayfa başına farklı tema MVP'de yoktur.

### 6.7 Kamuya açık QR menü

- `https://{slug}.{BASE_DOMAIN}/` adresi doğrudan herkese açık menüyü gösterir.
- Yalnızca aktif tenant'ın görünür kategorileri ve görünür ürünleri gösterilir.
- Ürünler kategori ve ürün sıralamasına göre sunulur.
- Görsel, ürün adı, açıklama (varsa), TRY fiyatı ve stokta yok durumu gösterilir.
- Görünür her ürün, tükenmiş olsa da, tema renk ve fontlarını kullanan ortak ürün detay modalını açar. Görsel varsa karttakinden büyük gösterilir; açıklama, içindekiler, alerjen ve kalori yalnızca mevcutsa gösterilir. Sıfır kalori gösterilir; boş alan alerjen yokluğu veya sıfır kalori anlamına gelmez.
- Detay bilgileri Blade ile sunucuda güvenli biçimde render edilir; JavaScript olmadığında HTML üzerinden erişilebilir. Modal klavye ve odak yönetimini, görünür kapatmayı, Escape ve arka plana tıklayarak kapatmayı, iç kaydırmayı ve azaltılmış hareket tercihini destekler.
- İşletmenin logosu/adı ve temaya uygun navigasyon yer alır.
- Menü mobil, tablet ve masaüstünde düzgün çalışır; QR ile açılan mobil deneyim önceliklidir.
- İlk açılış için sunucuda render edilen HTML kullanılır; ziyaretçinin içeriği görmek için React hydration beklemesi gerekmez.
- Gerekli meta title/description, sayfa başlığı ve semantik HTML bulunur; SEO için ayrıca gelişmiş modül geliştirilmez.
- İşletmede ürün yoksa boş durum gösterilir; örnek ürünle yanıltıcı menü yayınlanmaz.

### 6.8 QR kod üretimi

- Her tenant'ın kamuya açık menü URL'si için QR kodu üretilir.
- Panelden **PNG ve SVG** indirilebilir.
- QR kod tarandığında doğrudan `https://{slug}.{BASE_DOMAIN}/` açılır.
- QR üretimi harici ücretli servise dayanmaz.
- Subdomain MVP'de sabit kaldığından QR hedefi kalıcıdır; ürün veya tema değişikliklerinde yeniden QR basmak gerekmez.
- QR çıktısının pratik telefon okuyucularıyla çalıştığı test edilir.

### 6.9 Platform yönetimi

Platform admin yalnızca ana domain üzerinde korumalı admin paneline erişebilir.

Gereken ekranlar:

- İşletme listesi: ad, slug, oluşturulma tarihi, aktif/pasif durumu.
- İşletme detayı: kayıtlı temel bilgiler, kamuya açık menü linki.
- İşletmeyi aktif/pasif yapma.

**Pasif tenant davranışı:** Kamuya açık menü ve sayfaları işletmenin geçici olarak kullanılamadığını belirten tarafsız bir ekran/yanıt gösterir; tenant owner içerik yönetimine erişemez. Platform admin erişimi sürer. Tekrar aktif edilince kayıtlı içerik korunur.

Platform admin başka işletmelerin paneline otomatik olarak giriş yapamaz; tenant içeriğini düzenleme özelliği yoktur.

## 7. Veri modeli (asgari)

Alan adları nihai kodda Laravel conventions'a uygun düzenlenebilir; temel ilişkiler ve kısıtlar değiştirilemez.

### 7.1 `tenants`

- `id` (PK)
- `name` (işletme görünen adı)
- `slug` (unique, immutable)
- `description` (nullable)
- `logo_path` (nullable)
- `cover_path` (nullable)
- `theme_key` (default: `minimal`)
- `theme_settings` (JSONB; varsayılan boş nesne)
- `is_active` (boolean; default true)
- timestamps

### 7.2 `users`

- `id` (PK)
- `tenant_id` (nullable FK; yalnızca platform admin için null)
- `name`, `email` (unique), `password`
- `role` (`tenant_owner` veya `platform_admin`)
- Laravel auth alanları ve timestamps

**Kısıt:** `tenant_owner` için tenant zorunlu, `platform_admin` için tenant boş. MVP'de her tenant için tek owner. İlk platform admin hesabı **korumalı CLI/seed mekanizmasıyla** oluşturulur; herkesin kayıt olabildiği admin registration ekranı yoktur.

### 7.3 `categories`

- `id`, `tenant_id` (FK), `name`, `sort_order`, `is_visible`, timestamps
- `tenant_id` üzerinden indeks; sıralama tenant bazlıdır.

### 7.4 `products`

- `id`, `tenant_id` (FK), `category_id` (FK), `name`
- `description` (nullable), `price` (`NUMERIC(12,2)`, nonnegative)
- `ingredients` (nullable text), `allergens` (nullable JSONB; izin verilen grup anahtarları), `calories` (nullable `NUMERIC(8,2)`, nonnegative kcal/porsiyon)
- `image_path` (nullable), `sort_order`, `is_visible`, `is_available`, timestamps
- `(tenant_id, category_id)` indeksi ve aynı tenant kategorisine bağlama kuralı.

### 7.5 `pages`

- `id`, `tenant_id` (FK), `title`, `slug`, `is_published`, `show_in_navigation`, `sort_order`, timestamps
- `UNIQUE(tenant_id, slug)`.

### 7.6 `page_blocks`

- `id`, `tenant_id` (FK), `page_id` (FK), `type` (`heading|text|image|gallery`), `data` (JSONB), `sort_order`, timestamps
- `page_id` ile `tenant_id` uyumu hem uygulama doğrulamasında hem mümkünse DB kısıtında garanti edilir.
- Blok verisi tip bazında şemaya göre doğrulanır; keyfi HTML ve script saklanmaz.

### 7.7 Ek tablo politikası

Yeni tablo yalnızca yukarıdaki MVP senaryolarını gerçekleştirmek için gerçekten gerekiyorsa eklenebilir. `subscriptions`, `payments`, `plans`, `invoices`, `orders`, `tables` ve benzeri gelecekteki özellik tabloları oluşturulmaz.

## 8. Panel ekranları

### 8.1 İşletme paneli (`{tenant}/yonetim`)

**Navigasyonun minimal kalması önemli.** Önerilen sayfalar:

1. **Genel Bakış:** İşletme adı, yayınlanan menü bağlantısı, QR'a ve ana yönetim ekranlarına hızlı erişim.
2. **Menü Yönetimi:** Kategori ve ürünleri aynı ana alanda yönetebilme; kullanıcıyı gereksiz ekranlar arasında dolaştırmama.
3. **Sayfalar:** Sayfa listesi, sayfa editörü, yayın durumu.
4. **Görünüm:** On hazır tema, canlı önizleme ve temel tema ayarları.
5. **QR Kod:** Görüntüleme ve PNG/SVG indirme.
6. **İşletme Ayarları:** Ad, açıklama, logo, kapak, sabit subdomain.

Panel responsive olmalı; durumlar (yükleniyor, hata, boş, başarılı) net olmalı. Kaydedilmemiş veri, backend validation hataları ve dosya yükleme hataları kullanıcıya anlaşılır şekilde bildirilmelidir.

### 8.2 Platform paneli (`BASE_DOMAIN/admin`)

Yalnızca işletme listesi/detayı ve durum yönetimi. MVP kapsamı dışında yönetim dashboard'ları, faturalandırma ve grafikler eklenmeyecek.

## 9. Tasarım ve kullanıcı deneyimi ilkeleri

- Yönetim paneli sade, modern ve erişilebilir; düzenli boşluklar, tutarlı form elemanları, net hiyerarşi.
- Kullanıcının en sık yaptığı işler (kategori/ürün ekleme ve düzenleme) az adımda tamamlanır.
- Temalarda responsive davranış ve dokunmatik hedef boyutlarına öncelik verilir.
- Menünün tamamı ziyaretçiye **giriş yapmadan** erişilebilir.
- Tema değişimi işletme verilerini etkilemez; seçim öncesi önizleme ve kaydetme kontrolü bulunur.
- Görseller uygun ölçekte sunulur; eksik medya durumunda sayfa bozulmaz.
- Kullanıcıya ödeme, abonelik veya paket seçimiyle ilgili hiçbir ekran, uyarı, placeholder ya da kapalı menü gösterilmez.

## 10. Güvenlik ve veri bütünlüğü

Zorunlu gereksinimler:

1. **Tenant isolation:** Tüm tenant verisi ve ilişkileri tenant bağlamında yetkilendirilir.
2. **Authorization:** Tenant owner yalnızca kendi tenant'ında; platform admin yalnızca platform panelinde işlem yapar.
3. **Host güvenliği:** İzin verilen host'ları doğrula; proxy'lerden gelen host başlıklarına yalnızca güvenilen proxy konfigürasyonuyla güven.
4. **Dosya güvenliği:** MIME/uzantı/limit doğrulaması, güvenli path, erişim sınırları; kullanıcıdan script/SVG yükleme yok.
5. **İçerik güvenliği:** XSS'ye karşı escape/sanitize; bloklardan raw HTML/JS çalıştırılmaması.
6. **Form/oturum:** CSRF, güvenli cookie, login rate limiting, password hashing.
7. **DB:** Foreign key, unique constraint, transaction, uygun indeksler; çapraz tenant ilişki engeli.
8. **Cache:** Tenant'a özel anahtar; güncelleme/silmede ilgili cache invalidation.
9. **Hata ayrımı:** Yetkisiz işlemlerde veri içeriğini ifşa eden hata mesajları gösterme.
10. **Sır yönetimi:** R2/DB anahtarları ve diğer sırlar git'e konulmaz; ortam değişkenlerinde tutulur.

## 11. Performans ve operasyon

- Public menü için SSR; kritik içerik JavaScript'e bağımlı olmamalı.
- Menü verisini kategori/ürün ilişkileriyle verimli yükle; N+1 sorgularını önle.
- Sık ziyaret edilen yayınlanmış menüler için Redis cache kullanılabilir; tenant ve içerik versiyonuna göre anahtarlandır, içerik değişince temizle.
- Resim yüklemesinde dosya sınırları ve uygun görsel sunumu uygula.
- Local geliştirmede fake subdomain host testleri mümkün olmalı (`afirmasi.localhost` veya yapılandırılabilen test host'ları).
- Production'da tek uygulama deploy edilir; wildcard DNS + HTTPS + Traefik route'ları belgelenir.
- Temel uygulama logları tenant kimliğini (gerekiyorsa) içerir; şifre, token ve hassas veri loglanmaz.

## 12. Test gereksinimleri

### 12.1 Feature/integration

- İşletme kaydı, aynı slug çakışması, reserved slug, geçersiz slug.
- Kayıt sonrası varsayılan tema ve aktif işletme oluşumu.
- Host'tan doğru tenant çözümleme; bulunamayan tenant 404.
- İşletme sahibinin oturum/yetki sınırı.
- Kategori CRUD, silme kısıtı, gizleme ve sıralama.
- Ürün CRUD, fiyat validasyonu, başka tenant kategorisi reddi.
- Başka tenant ürün/sayfa ID'sine erişimde izolasyon.
- Yayınlanmamış sayfanın herkese açık URL'den erişilememesi.
- Sayfa bloklarında tip/şema validasyonu, XSS güvenliği.
- Tema değişince ürün/içerik verilerinin aynen kalması.
- QR'ın doğru HTTPS tenant URL'sini içermesi; PNG/SVG indirilebilirliği.
- Pasif tenant'ın kamuya açık ve owner erişiminin kapanması; yeniden aktifleştirilince içerik korunması.
- Platform admin yetkisiz girişlerin engellenmesi.
- Tenant bazlı cache değişimlerinin diğer tenant'ı etkilememesi.

### 12.2 Tarayıcı / görsel doğrulama

- On tema için en az mobil ve masaüstü ekran kontrolü.
- Menü, ürün ve sayfaların tüm temalarda sorunsuz render edilmesi.
- Kategori/ürün ekleme, tema seçme, sayfa yayınlama ve QR indirme uçtan uca akışı.
- Boş menü, eksik görsel, uzun ürün adı, çok sayıda kategori ve küçük ekran davranışı.

## 13. Acceptance criteria (tamamlanma koşulları)

MVP ancak **tüm** kriterler sağlanınca tamamlanmış kabul edilir:

- [ ] **AC-01** — Ana domainden işletme adı, slug, e-posta ve şifre ile kayıt olunabiliyor; kayıt için ödeme veya abonelik gerekmiyor.
- [ ] **AC-02** — Yeni işletmeye benzersiz `{slug}.{BASE_DOMAIN}` atanıyor; rezerv isimler ve çakışmalar reddediliyor.
- [ ] **AC-03** — Her tenant aynı kod tabanından hizmet alıyor, tenant başına ayrı deployment/veritabanı oluşturmuyor.
- [ ] **AC-04** — Tenant owner yalnızca kendi yönetim paneline erişebiliyor; başka tenant'ın ID'si/URL'si ile veri okuyamıyor veya değiştiremiyor.
- [ ] **AC-05** — İşletme adı, açıklaması, logo ve kapak görseli düzenlenip kamuya açık alanda görülebiliyor.
- [ ] **AC-06** — Kategori oluşturma, düzenleme, silme, gizleme ve sıralama sorunsuz çalışıyor; ürünlü kategori yanlışlıkla silinmiyor.
- [ ] **AC-07** — Ürün CRUD, kategori ilişkisi, TRY fiyatı, görsel, görünürlük, stokta yok durumu ve sıralama çalışıyor.
- [ ] **AC-08** — **On gerçek ve farklı** tema bulunuyor; her biri mobilde kullanılabiliyor. `minimal`, `premium` ve `cafe` kayıtları korunuyor.
- [ ] **AC-09** — Tema seçimi ve temel ayarları uygulanıyor; tema değişikliği hiçbir ürün, kategori veya sayfa verisini silmiyor/değiştirmiyor.
- [ ] **AC-10** — İşletme ek sayfa oluşturabiliyor, içerik bloklarını düzenleyebiliyor, sıralayabiliyor, yayınlayabiliyor ve navigasyona ekleyebiliyor.
- [ ] **AC-11** — Taslak sayfalar ve gizli ürün/kategoriler kamuya açık alanda gösterilmiyor; doğrudan URL erişimi de engelleniyor.
- [ ] **AC-12** — Ziyaretçi, giriş yapmadan subdomain'in kök URL'sinde seçilen tema ile doğru menüyü görüyor.
- [ ] **AC-13** — İşletme panelinden indirilen PNG/SVG QR kod, doğru ve kalıcı HTTPS menü URL'sini açıyor.
- [ ] **AC-14** — Platform admin işletmeleri listeleyebiliyor, detaylarını görebiliyor ve aktif/pasif yapabiliyor; tenant paneli yetkileriyle karışmıyor.
- [ ] **AC-15** — Pasif tenant ziyaretçilere menü yayınlamıyor ve owner içerik yönetimi yapamıyor; tekrar aktif olduğunda içerikler duruyor.
- [ ] **AC-16** — Tenant izolasyonu ürün, kategori, sayfa, medya erişimi ve cache düzeyinde otomatik testlerle doğrulanıyor.
- [ ] **AC-17** — Mobil/masaüstü arayüzlerde temel akışlar başarılı; hatalı formlar ve boş durumlar düzgün yönetiliyor.
- [ ] **AC-18** — Uygulama Docker/Dokploy üzerinde tek deployment olarak wildcard host ve geçerli HTTPS ile çalıştırılabiliyor.
- [ ] **AC-19** — Kod tabanında veya panelde ödeme, abonelik, plan seçimi, ödeme sağlayıcısı entegrasyonu ya da bunlara bağlı erişim kontrolü **bulunmuyor**.
- [ ] **AC-20** — Kurulum, `.env` gereksinimleri, migration/seed, local subdomain testi, deploy ve test komutları README'de belgeleniyor.

## 14. Uygulama sırası

Sıralama bağımlılıklara göredir; her fazın sonunda ilgili testler çalıştırılmalı.

1. **Foundation:** Laravel React starter, PostgreSQL/Redis, auth, temel uygulama iskeleti.
2. **Tenancy:** Tenant modeli, kayıt/slug tahsisi, host resolver, route/middleware, izolasyon testleri.
3. **Business + Menu:** İşletme ayarları, medya, kategori/ürün CRUD ve public temel menü.
4. **Themes:** Tema registry, Blade tema koleksiyonu, görünüm ayarları, gerçek renderer üzerinden önizleme.
5. **Pages:** Sayfa CRUD, yapılandırılmış bloklar, navigasyon, taslak/yayın yönetimi.
6. **QRCode + PlatformAdmin:** QR indirme, merkezi işletme listesi/detayı/aktif-pasif.
7. **Hardening:** Yetki/güvenlik testleri, responsive kontroller, cache, deployment dokümantasyonu.

## 15. Coding agent için çalışma kuralları

- Bu belge **MVP için tek ürün kapsamı referansıdır**. İstenmeyen özellik ekleme.
- Önce mevcut repo ve mimariyi incele; repo mevcutsa gereksiz yeniden kurulum veya toplu refactor yapma.
- Yeni kod yazmadan önce mevcut Laravel/Inertia convention'larını ve sürüm uyumluluğunu doğrula.
- Multi-tenancy erişim denetimi tasarımın merkezinde olsun; yalnızca frontend'de tenant filtrelemek kabul edilmez.
- Backend validation ve authorization frontend kontrollerinden bağımsız uygulanmalı.
- Tema içerikten ayrılmalı; aynı veriler koleksiyonun tamamında gösterilmeli.
- UI kararlarında mobil menü deneyimini ve sade yönetim panelini önceliklendir.
- Her modül tamamlanırken feature test ekle; kritik senaryoları manuel doğrula.
- Belirsiz ayrıntılarda **en küçük, güvenli ve MVP sınırları içinde kalan** çözümü seç; kapsamı büyüten varsayımlar yapma.
- Çalışma sonunda uygulanan modülleri, çalıştırılan testleri, eksik kalan acceptance criteria'ları ve varsa riskleri açıkça raporla.

## 16. Resmî teknik referanslar

- Laravel 13 React starter kit: https://laravel.com/docs/13.x/starter-kits
- Spatie Laravel Multitenancy: https://spatie.be/docs/laravel-multitenancy/v4/introduction
- Spatie tek veritabanı yaklaşımı: https://spatie.be/docs/laravel-multitenancy/v4/installation/using-a-single-database
- Cloudflare wildcard DNS: https://developers.cloudflare.com/dns/manage-dns-records/reference/wildcard-dns-records/
- Cloudflare Universal SSL: https://developers.cloudflare.com/ssl/edge-certificates/universal-ssl/

---

**MVP'nin özeti:** Kayıt ol → subdomain al → ürünlerini, kategorilerini ve sayfalarını yönet → on temadan birini seç → QR kodunu indir → müşteriler menünü görsün. **Ödeme ve abonelik yok.**
