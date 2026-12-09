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
     * @var array<string, string>
     */
    private const array LABELS_EN = [
        'gluten' => 'Cereals containing gluten',
        'crustaceans' => 'Crustaceans',
        'eggs' => 'Eggs',
        'fish' => 'Fish',
        'peanut' => 'Peanuts',
        'soy' => 'Soy',
        'milk' => 'Milk and dairy products',
        'nuts' => 'Tree nuts',
        'celery' => 'Celery',
        'mustard' => 'Mustard',
        'sesame' => 'Sesame',
        'sulphites' => 'Sulphur dioxide and sulphites',
        'lupin' => 'Lupin',
        'molluscs' => 'Molluscs',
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
     * The real tenant path stays intentionally Turkish-unconditional
     * (stored tenant data renders untouched); locale-aware demo content
     * goes through ::labelsFor().
     *
     * @param  array<int, mixed>|null  $keys
     * @return list<string>
     */
    public static function labels(?array $keys): array
    {
        return self::labelsFor($keys, 'tr');
    }

    /**
     * Map stored keys to display labels for the given locale (i18n Phase
     * 01: 'en' or 'tr', anything else falls back to 'tr').
     *
     * Used by locale-aware demo content (live preview) only; the real
     * tenant menu keeps ::labels(). Unknown keys are skipped
     * defensively, exactly like ::labels().
     *
     * @param  array<int, mixed>|null  $keys
     * @return list<string>
     */
    public static function labelsFor(?array $keys, ?string $locale = null): array
    {
        if ($keys === null || $keys === []) {
            return [];
        }

        $locale = is_string($locale) ? strtolower(trim($locale)) : '';

        if ($locale !== 'en' && $locale !== 'tr') {
            $locale = strtolower(trim((string) app()->getLocale()));
        }

        $byKey = [];

        if ($locale === 'en') {
            $byKey = self::LABELS_EN;
        } else {
            foreach (self::CATALOG as $row) {
                $byKey[$row['key']] = $row['label'];
            }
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
