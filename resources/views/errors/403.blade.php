<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('errors.403.title') }} {{ __('errors.title_suffix') }}</title>
<link rel="icon" href="/logo/favicon.ico" sizes="any">
<style>
:root{--forest:#18251c;--lime:#c5f36b;--lime-hover:#b5e655;--ivory:#f7f8f2;--sage:#68736c;--border:#dce2d8;--inverse-muted:#d1dad0}
*{box-sizing:border-box}
body{margin:0;background:var(--ivory);color:var(--forest);font-family:'Inter',system-ui,-apple-system,'Segoe UI',sans-serif;-webkit-font-smoothing:antialiased}
main{display:flex;align-items:center;justify-content:center;min-height:100dvh;padding:20px}
.panel{width:100%;max-width:520px;overflow:hidden;background:#fff;border:1px solid var(--border);border-radius:16px;box-shadow:0 2px 8px rgb(24 37 28/.06)}
.band{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--forest);color:var(--inverse-muted);padding:18px 28px}
.band .wordmark{color:var(--ivory);font-family:'Manrope','Inter',system-ui,sans-serif;font-size:18px;font-weight:800;letter-spacing:-.02em}
.band .code{font-size:13px;font-weight:600;font-variant-numeric:tabular-nums}
.body{padding:28px}
h1{margin:0;font-family:'Manrope','Inter',system-ui,sans-serif;font-size:28px;line-height:1.2;font-weight:800;letter-spacing:-.02em;text-wrap:balance}
p.text{margin:8px 0 0;color:var(--sage);font-size:15px;line-height:1.6}
.actions{display:flex;flex-wrap:wrap;align-items:center;gap:16px;margin-top:24px}
.primary{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 28px;border-radius:12px;background:var(--lime);color:var(--forest);font-size:15px;font-weight:600;text-decoration:none}
.primary:hover{background:var(--lime-hover)}
.primary:focus-visible{outline:2px solid var(--forest);outline-offset:3px}
.secondary{display:inline-flex;align-items:center;min-height:44px;color:var(--forest);font-size:14px;font-weight:500;text-underline-offset:4px}
.secondary:focus-visible{outline:2px solid var(--forest);outline-offset:3px;border-radius:6px}
</style>
</head>
<body>
<main>
<div class="panel">
<div class="band"><img src="/logo/logo-wordmark-dark.svg" alt="menuvilla" width="124" height="28" style="height:26px;width:auto"><span class="code">403</span></div>
<div class="body">
<h1>{{ __('errors.403.heading') }}</h1>
<p class="text">{{ __('errors.403.message') }}</p>
@php($isPlatform = request()->getHost() === (string) config('app.base_domain'))
<div class="actions"><a class="primary" href="/">{{ __('errors.home') }}</a>@if($isPlatform)<a class="secondary" href="/admin/giris">{{ __('errors.platform_login') }}</a>@else<a class="secondary" href="/yonetim/giris">{{ __('errors.login') }}</a>@endif</div>
</div>
</div>
</main>
</body>
</html>
