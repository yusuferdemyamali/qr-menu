{{-- Shared structured page blocks (Phase 06). Receives only the
      backend-verified $blocks array ([{id,type,data,sort_order,image_urls}]).
      All text is escaped with {{ }}; no raw HTML or script ever renders.
      Heading level is allowlisted to 2/3 only; missing media renders a
      neutral placeholder instead of a broken image. Params: $blocks. --}}
@foreach((($blocks ?? [])) as $block)
@php
  $blockType = $block['type'] ?? null;
  $blockData = is_array($block['data'] ?? null) ? $block['data'] : [];
  $blockUrls = is_array($block['image_urls'] ?? null) ? $block['image_urls'] : [];
@endphp
@if($blockType === 'heading')
  @php
    $headingText = is_string($blockData['text'] ?? null) ? $blockData['text'] : '';
    $headingLevel = ($blockData['level'] ?? 2) === 3 ? 3 : 2;
  @endphp
  @if($headingText !== '')
    @if($headingLevel === 3)
    <h3 class="mt-6 text-lg font-semibold tracking-tight break-words">{{ $headingText }}</h3>
    @else
    <h2 class="mt-8 text-xl font-semibold tracking-tight break-words first:mt-0">{{ $headingText }}</h2>
    @endif
  @endif
@elseif($blockType === 'text')
  @php
    $bodyText = is_string($blockData['text'] ?? null) ? $blockData['text'] : '';
  @endphp
  @if($bodyText !== '')
  <p class="mt-3 leading-relaxed break-words whitespace-pre-line">{{ $bodyText }}</p>
  @endif
@elseif($blockType === 'image')
  @php
    $imageUrl = $blockUrls[0] ?? null;
    $imageAlt = is_string($blockData['alt'] ?? null) ? $blockData['alt'] : '';
    $imageCaption = is_string($blockData['caption'] ?? null) ? $blockData['caption'] : '';
  @endphp
  <figure class="mt-6 overflow-hidden">
    @if(is_string($imageUrl) && $imageUrl !== '')
    <img src="{{ $imageUrl }}{{ str_contains($imageUrl, '?') ? '&' : '?' }}w=768" alt="{{ $imageAlt }}" loading="lazy" decoding="async" class="h-auto w-full rounded-xl object-cover">
    @else
    <div aria-hidden="true" class="flex h-24 w-full items-center justify-center rounded-xl px-4 text-center text-sm">{{ __('themes.no_image') }}</div>
    <span class="sr-only">{{ $imageAlt }}</span>
    @endif
    @if($imageCaption !== '')
    <figcaption class="mt-2 text-sm break-words">{{ $imageCaption }}</figcaption>
    @endif
  </figure>
@elseif($blockType === 'gallery')
  @php
    $rawItems = is_array($blockData['items'] ?? null) ? $blockData['items'] : [];
    $galleryCount = max(count($blockUrls), count($rawItems));
  @endphp
  @if($galleryCount > 0)
  <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
    @for($galleryIndex = 0; $galleryIndex < $galleryCount; $galleryIndex++)
      @php
        $galleryUrl = $blockUrls[$galleryIndex] ?? null;
        $galleryItem = $rawItems[$galleryIndex] ?? null;
        $galleryAlt = is_string($galleryItem['alt'] ?? null) ? $galleryItem['alt'] : '';
        $galleryCaption = is_string($galleryItem['caption'] ?? null) ? $galleryItem['caption'] : '';
      @endphp
      <figure class="min-w-0 overflow-hidden">
        @if(is_string($galleryUrl) && $galleryUrl !== '')
        <img src="{{ $galleryUrl }}{{ str_contains($galleryUrl, '?') ? '&' : '?' }}w=768" alt="{{ $galleryAlt }}" loading="lazy" decoding="async" class="h-48 w-full rounded-xl object-cover">
        @else
        <div aria-hidden="true" class="flex h-32 w-full items-center justify-center rounded-xl px-4 text-center text-sm">{{ __('themes.no_image') }}</div>
        <span class="sr-only">{{ $galleryAlt }}</span>
        @endif
        @if($galleryCaption !== '')
        <figcaption class="mt-2 text-sm break-words">{{ $galleryCaption }}</figcaption>
        @endif
      </figure>
    @endfor
  </div>
  @endif
@endif
@endforeach
