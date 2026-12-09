{{-- Canonical public page (10 variants). Shell, data attributes, head,
     header and footer come from themes.layout (trusted $theme payload).
     $page is the verified array, $business the profile, $navigation the
     ordered published pages. No queries here. --}}
@extends('themes.layout')
@section('shell-nav')
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'menu-category-nav mv-cats', 'listClass' => 'mv-wrap mv-cats-row', 'linkClass' => 'mv-cat-link', 'showHome' => true, 'currentSlug' => (is_array($page ?? null) ? ($page['slug'] ?? null) : null)])
@endsection
@section('shell-main')
@php
  $pageData = is_array($page ?? null) ? $page : [];
  $pageTitle = $pageData['title'] ?? __('themes.default_page_title');
  $pageBlocks = isset($pageData['blocks']) && is_array($pageData['blocks']) ? $pageData['blocks'] : [];
@endphp
<article class="mv-article">
<h1 class="mv-page-title">{{ $pageTitle }}</h1>
@include('themes.partials.page-blocks', ['blocks' => $pageBlocks])
</article>
@endsection
