# Menuvilla — Logo ve favicon paketi

- `logo-primary.svg`: açık zemin, sloganlı ana logo.
- `logo-wordmark.svg`: açık zemin, slogansız logo.
- `*-dark.svg`: koyu zemin varyantları.
- `icon-digital-scan.svg`: şeffaf zeminli referans ikon.
- `favicon.svg`, `favicon.ico`, `favicon-16x16.png`, `favicon-32x32.png`, `favicon-48x48.png`: tarayıcı ikonları.
- `apple-touch-icon.png`: 180×180. `icon-192.png`, `icon-512.png`: ek kare ikonlar.
- SVG logolar raster görsel ya da font bağımlılığı içermez; tüm yazılar vektör yollardır. Kaynak konseptin harf biçimleri izlenmiştir; özgün yazı tipi kesin olarak belirlenmemiştir.
- Favicon küçük boyutlarda kontrast için koyu yeşil zemin ve açık renkli M ile uyarlanmıştır.

## HTML

```html
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
```
