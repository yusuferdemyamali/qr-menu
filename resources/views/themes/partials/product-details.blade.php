{{-- Shared product details dialog (all 10 variants). Rendered once per
     menu page. Content comes from the per-product card DOM (name, price,
     description via textContent) and a deep clone of its server-rendered
     [data-product-full] fallback subtree (large image, calories,
     ingredients, allergen tags, status): single SSR source, no duplicated
     long fields. No-JS fallback is the <details> body itself, so this
     dialog only opens when the bound initializer runs (Vite module
     resources/js/public/product-details.ts on the public menu;
     parent-bound to the iframe document on the owner preview, whose
     iframe blocks its own scripts). No inline script here and no empty
     img src anywhere: the dialog carries no static image element. --}}
<dialog id="mv-product-dialog" class="mv-dialog" data-product-dialog closedby="any" aria-labelledby="mv-dialog-title">
<div class="mv-dialog-card">
<div class="mv-dialog-actions mv-dialog-actions--top"><button type="button" class="mv-dialog-close" data-dialog-close autofocus>{{ __('themes.dialog_close') }}</button></div>
<div class="mv-dialog-body">
<h1 id="mv-dialog-title" class="mv-dialog-title" data-dialog-title></h1>
<p class="mv-dialog-price menu-price" data-dialog-price></p>
<p class="mv-dialog-desc" data-dialog-desc></p>
<div class="mv-dialog-extra" data-dialog-body></div>
</div>
</div>
</dialog>
