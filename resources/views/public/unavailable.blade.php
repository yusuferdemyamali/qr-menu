<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('errors.unavailable.title') }}</title>
@vite(['resources/css/app.css'])
</head>
<body class="bg-background font-sans text-foreground antialiased">
<main class="mx-auto flex min-h-[100dvh] w-full max-w-md flex-col justify-center px-4 py-16">
<h1 class="text-3xl font-semibold tracking-tight break-words">{{ __('errors.unavailable.heading') }}</h1>
<p class="mt-2 max-w-[65ch] text-base leading-relaxed break-words text-muted-foreground">{{ __('errors.unavailable.message') }}</p>
</main>
</body>
</html>
