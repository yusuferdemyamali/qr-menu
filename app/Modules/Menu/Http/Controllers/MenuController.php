<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\Support\CalorieInput;
use App\Modules\Menu\Support\PriceInput;
use App\Modules\Menu\Support\ProductAllergens;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Owner menu overview (Phase 04): categories with product counts plus the
 * flat product list ordered by category order, then product order.
 */
class MenuController
{
    public function index(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();
        $tenantId = (int) $tenant->getKey();

        $categories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->withCount('products')
            ->get();

        // Flat products ordered by their category's order, then their own.
        $products = Product::query()
            ->join('categories', function ($join) use ($tenantId): void {
                $join->on('products.category_id', '=', 'categories.id')
                    ->where('categories.tenant_id', '=', $tenantId);
            })
            ->orderBy('categories.sort_order')
            ->orderBy('categories.id')
            ->orderBy('products.sort_order')
            ->orderBy('products.id')
            ->select('products.*')
            ->get();

        return Inertia::render('menu/index', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'categories' => $categories->map(fn (Category $category): array => [
                'id' => (int) $category->getKey(),
                'name' => (string) $category->getAttribute('name'),
                'sort_order' => (int) $category->getAttribute('sort_order'),
                'is_visible' => (bool) $category->getAttribute('is_visible'),
                'products_count' => (int) $category->getAttribute('products_count'),
            ])->all(),
            'products' => $products->map(function (Product $product) use ($tenantId): array {
                $allergens = $product->getAttribute('allergens');

                return [
                    'id' => (int) $product->getKey(),
                    'category_id' => (int) $product->getAttribute('category_id'),
                    'name' => (string) $product->getAttribute('name'),
                    'description' => $product->getAttribute('description') !== null
                        ? (string) $product->getAttribute('description')
                        : null,
                    'ingredients' => $product->getAttribute('ingredients') !== null
                        ? (string) $product->getAttribute('ingredients')
                        : null,
                    'allergens' => is_array($allergens) ? array_values($allergens) : null,
                    'calories' => CalorieInput::stored($product->getAttribute('calories')),
                    'price' => PriceInput::stored($product->getAttribute('price')),
                    'image_url' => BusinessMenuReader::managementImageUrl(
                        $product->getAttribute('image_path'),
                        (int) $product->getKey(),
                        $tenantId
                    ),
                    'sort_order' => (int) $product->getAttribute('sort_order'),
                    'is_visible' => (bool) $product->getAttribute('is_visible'),
                    'is_available' => (bool) $product->getAttribute('is_available'),
                ];
            })->all(),
            'allergenOptions' => ProductAllergens::options(),
            'status' => $request->session()->get('status'),
        ]);
    }
}
