<?php

namespace App\Modules\Menu\Support;

/**
 * Central EU-14 allergen catalog for product details (backend-owned).
 *
 * Keys are stable English slugs used in the `products.allergens` JSONB
 * column and the owner Inertia props. Labels are the Turkish display
 * strings shown in the public menu (via ::labels()) and the owner
 * `allergenOptions` prop (via ::options()).
 *
 * Storage contract: null = unknown/unset (never rendered as
 * "allergen-free"); non-null = explicit list of keys (possibly empty only
 * transiently — normalized to null on write). No automatic inference.
 */
final class ProductAllergens
{
    /**
     * @var array<int, array{key: string, label: string}>
     */
    private const array CATALOG = [
        ['key' => 'gluten', 'label' => 'Gluten içeren tahıllar'],
        ['key' => 'crustaceans', 'label' => 'Kabuklular'],
        ['key' => 'eggs', 'label' => 'Yumurta'],
        ['key' => 'fish', 'label' => 'Balık'],
        ['key' => 'peanut', 'label' => 'Yer fıstığı'],
        ['key' => 'soy', 'label' => 'Soya'],
        ['key' => 'milk', 'label' => 'Süt ve süt ürünleri'],
        ['key' => 'nuts', 'label' => 'Sert kabuklu meyveler'],
        ['key' => 'celery', 'label' => 'Kereviz'],
        ['key' => 'mustard', 'label' => 'Hardal'],
        ['key' => 'sesame', 'label' => 'Susam'],
        ['key' => 'sulphites', 'label' => 'Kükürt dioksit ve sülfitler'],
        ['key' => 'lupin', 'label' => 'Acı bakla'],
        ['key' => 'molluscs', 'label' => 'Yumuşakçalar'],
    ];

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function options(): array
    {
        return self::CATALOG;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_map(fn (array $row): string => $row['key'], self::CATALOG);
    }

    /**
     * Map stored keys to Turkish labels. Null/empty maps to [] (public
     * contract: unset renders as an empty list, never as "allergen-free").
     * Unknown keys are skipped defensively.
     *
     * @param  array<int, mixed>|null  $keys
     * @return list<string>
     */
    public static function labels(?array $keys): array
    {
        if ($keys === null || $keys === []) {
            return [];
        }

        $byKey = [];

        foreach (self::CATALOG as $row) {
            $byKey[$row['key']] = $row['label'];
        }

        $labels = [];

        foreach ($keys as $key) {
            if (is_string($key) && isset($byKey[$key])) {
                $labels[] = $byKey[$key];
            }
        }

        return $labels;
    }

    /**
     * Normalize validated input for storage: null/[] => null (unset),
     * otherwise unique keys in catalog order.
     *
     * @param  array<int, mixed>|null  $keys
     * @return list<string>|null
     */
    public static function normalizeForStorage(?array $keys): ?array
    {
        if ($keys === null || $keys === []) {
            return null;
        }

        $wanted = [];

        foreach ($keys as $key) {
            if (is_string($key)) {
                $wanted[$key] = true;
            }
        }

        if ($wanted === []) {
            return null;
        }

        $ordered = [];

        foreach (self::CATALOG as $row) {
            if (isset($wanted[$row['key']])) {
                $ordered[] = $row['key'];
            }
        }

        return $ordered === [] ? null : $ordered;
    }
}
