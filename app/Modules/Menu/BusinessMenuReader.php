<?php

namespace App\Modules\Menu;

use App\Modules\Business\BusinessProfileReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Support\CalorieInput;
use App\Modules\Menu\Support\PriceInput;
use App\Modules\Menu\Support\ProductAllergens;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaStorage;

/**
 * Single read point for the public menu (Phase 04).
 *
 * Resolves the current tenant from the trusted host context, eager-loads
 * visible categories with their visible products (deterministic
 * sort_order,id ordering, no N+1), and excludes categories left without
 * visible products. No caching by deliberate choice (revisited in Phase 09).
 */
final class BusinessMenuReader
{
    public static function forCurrent(): BusinessMenuViewData
    {
        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        $profile = BusinessProfileReader::current()->toArray();

        $categories = Category::query()
            ->where('is_visible', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with(['products' => function ($query): void {
                $query->where('is_visible', true)
                    ->orderBy('sort_order')
                    ->orderBy('id');
            }])
            ->get();

        // One directory listing + membership instead of N exists() calls.
        $existing = TenantMediaStorage::existingProductPaths($tenantId);

        /** @var array<int, array{id: int, name: string, products: array<int, array{id: int, name: string, description: string|null, ingredients: string|null, allergens: list<string>, calories: string|null, price: string, price_formatted: string, image_url: string|null, is_available: bool}>}> $visible */
        $visible = [];

        foreach ($categories as $category) {
            /** @var array<int, array{id: int, name: string, description: string|null, ingredients: string|null, allergens: list<string>, calories: string|null, price: string, price_formatted: string, image_url: string|null, is_available: bool}> $products */
            $products = [];

            foreach ($category->products as $product) {
                $allergens = $product->getAttribute('allergens');
                $products[] = [
                    'id' => (int) $product->getKey(),
                    'name' => (string) $product->getAttribute('name'),
                    'description' => $product->getAttribute('description') !== null
                        ? (string) $product->getAttribute('description')
                        : null,
                    'ingredients' => $product->getAttribute('ingredients') !== null
                        ? (string) $product->getAttribute('ingredients')
                        : null,
                    'allergens' => ProductAllergens::labels(is_array($allergens) ? $allergens : null),
                    'calories' => CalorieInput::stored($product->getAttribute('calories')),
                    'price' => PriceInput::stored($product->getAttribute('price')),
                    'price_formatted' => PriceInput::formatTr(
                        PriceInput::stored($product->getAttribute('price'))
                    ),
                    'image_url' => self::publicImageUrl(
                        $product->getAttribute('image_path'),
                        (int) $product->getKey(),
                        $tenantId,
                        $existing
                    ),
                    'is_available' => (bool) $product->getAttribute('is_available'),
                ];
            }

            if ($products === []) {
                continue;
            }

            $visible[] = [
                'id' => (int) $category->getKey(),
                'name' => (string) $category->getAttribute('name'),
                'products' => $products,
            ];
        }

        return new BusinessMenuViewData(
            business: [
                'name' => $profile['name'],
                'description' => $profile['description'],
                'slug' => $profile['slug'],
                'logo_url' => $profile['logo_url'],
                'cover_url' => $profile['cover_url'],
            ],
            categories: $visible,
            isEmpty: $visible === [],
        );
    }

    /**
     * @param  array<string, true>  $existing
     */
    public static function publicImageUrl(
        mixed $path,
        int $productId,
        int $tenantId,
        array $existing,
    ): ?string {
        if (! is_string($path) || ! TenantMediaStorage::isProductOwnedBy($path, $tenantId)) {
            return null;
        }

        if (! isset($existing[$path])) {
            return null;
        }

        return '/medya/urun/'.$productId.'?v='.sha1($path);
    }

    public static function managementImageUrl(mixed $path, int $productId, int $tenantId): ?string
    {
        if (! is_string($path) || ! TenantMediaStorage::isProductOwnedBy($path, $tenantId)) {
            return null;
        }

        try {
            if (! TenantMediaStorage::disk()->exists($path)) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return '/yonetim/menu/urunler/'.$productId.'/gorsel?v='.sha1($path);
    }
}
