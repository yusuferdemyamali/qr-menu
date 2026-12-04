<?php

namespace App\Modules\Menu;

/**
 * Normalized public menu view data (Phase 04).
 *
 * Built ONLY by BusinessMenuReader: tenant filtering, visibility rules and
 * ordering live in the reader, never in Blade. Empty categories (no visible
 * products) are excluded so the empty state stays accurate.
 *
 * Product details: `ingredients` is nullable text independent of
 * `description`; `allergens` is a list of Turkish labels (empty list when
 * unset — unset never implies allergen-free); `calories` is a nullable
 * exact decimal string ("0.00" is valid, null means unset).
 */
final class BusinessMenuViewData
{
    /**
     * @param  array{name: string, description: string|null, slug: string, logo_url: string|null, cover_url: string|null}  $business
     * @param  array<int, array{id: int, name: string, products: array<int, array{id: int, name: string, description: string|null, ingredients: string|null, allergens: list<string>, calories: string|null, price: string, price_formatted: string, image_url: string|null, is_available: bool}>}>  $categories
     */
    public function __construct(
        public readonly array $business,
        public readonly array $categories,
        public readonly bool $isEmpty,
    ) {}

    /**
     * @return array{business: array<string, mixed>, categories: array<int, array<string, mixed>>, is_empty: bool}
     */
    public function toArray(): array
    {
        return [
            'business' => $this->business,
            'categories' => $this->categories,
            'is_empty' => $this->isEmpty,
        ];
    }
}
