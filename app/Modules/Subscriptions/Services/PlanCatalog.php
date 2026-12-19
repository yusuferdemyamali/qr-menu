<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Enums\BillingCycle;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Themes\ThemeRegistry;

/**
 * Single source of truth for the commercial catalog (Faz 10.1).
 *
 * Three packages (standard/plus/premium) x two cycles (monthly/yearly) =
 * six plan slugs. Monthly and yearly variants of the same package share one
 * feature map by construction — prices and period lengths are the only
 * per-cycle differences.
 *
 * Money is integer kuruş everywhere in PHP (no floats). The package table
 * stores decimal TL, so the sync converts with pure integer math.
 * Unlimited is null (never a 999999-style sentinel); the stored form is the
 * string 'unlimited'.
 */
final class PlanCatalog
{
    public const string CURRENCY = 'TRY';

    private const array PRICES_KURUS = [
        'standard' => ['monthly' => 16900, 'yearly' => 149000],
        'plus' => ['monthly' => 29900, 'yearly' => 279000],
        'premium' => ['monthly' => 49900, 'yearly' => 479000],
    ];

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        $slugs = [];

        foreach (PlanKey::cases() as $key) {
            foreach (BillingCycle::cases() as $cycle) {
                $slugs[] = self::slugFor($key, $cycle);
            }
        }

        return $slugs;
    }

    public static function slugFor(PlanKey $key, BillingCycle $cycle): string
    {
        return $key->value.'-'.$cycle->value;
    }

    public static function isValidSlug(string $slug): bool
    {
        return in_array($slug, self::slugs(), true);
    }

    public static function planKeyFor(string $slug): ?PlanKey
    {
        foreach (PlanKey::cases() as $key) {
            foreach (BillingCycle::cases() as $cycle) {
                if ($slug === self::slugFor($key, $cycle)) {
                    return $key;
                }
            }
        }

        return null;
    }

    public static function cycleFor(string $slug): ?BillingCycle
    {
        foreach (BillingCycle::cases() as $cycle) {
            if (str_ends_with($slug, '-'.$cycle->value) && self::planKeyFor($slug) !== null) {
                return $cycle;
            }
        }

        return null;
    }

    public static function priceKurus(PlanKey $key, BillingCycle $cycle): int
    {
        return self::PRICES_KURUS[$key->value][$cycle->value];
    }

    /**
     * Decimal TL string for the numeric(8,2) plan column. Integer math only.
     */
    public static function priceTl(PlanKey $key, BillingCycle $cycle): string
    {
        $kurus = self::priceKurus($key, $cycle);

        return intdiv($kurus, 100).'.'.str_pad((string) ($kurus % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Yearly discount vs 12x monthly, truncated down (matches the landing
     * page's published 26/22/20 figures exactly).
     */
    public static function yearlySavingsPercent(PlanKey $key): int
    {
        $monthly = self::priceKurus($key, BillingCycle::Monthly);
        $yearly = self::priceKurus($key, BillingCycle::Yearly);

        return (int) floor((($monthly * 12) - $yearly) / ($monthly * 12) * 100);
    }

    /**
     * Feature map for a package. Monthly and yearly share this by
     * construction: there is exactly one map per package, never per slug.
     *
     * Types: limits int|null (null = unlimited), flags bool,
     * allowed_themes list<string>.
     *
     * @return array<string, int|bool|list<string>|null>
     */
    public static function features(PlanKey $key): array
    {
        $common = [
            FeatureKey::ThemePreview->value => true,
            FeatureKey::ProductImages->value => true,
            FeatureKey::Allergens->value => true,
            FeatureKey::Calories->value => true,
            FeatureKey::Ingredients->value => true,
            FeatureKey::BusinessLogo->value => true,
            FeatureKey::BusinessCover->value => true,
            FeatureKey::BusinessSubdomain->value => true,
            FeatureKey::QrPngDownload->value => true,
            FeatureKey::QrSvgDownload->value => true,
            FeatureKey::UnlimitedQrScans->value => true,
            FeatureKey::PermanentQrUrl->value => true,
        ];

        return match ($key) {
            PlanKey::Standard => $common + [
                FeatureKey::ProductsLimit->value => 75,
                FeatureKey::CategoriesLimit->value => 10,
                FeatureKey::AllowedThemes->value => [
                    ThemeRegistry::THEME_MINIMAL,
                    ThemeRegistry::THEME_CAFE,
                    ThemeRegistry::THEME_PREMIUM,
                ],
                FeatureKey::PagesEnabled->value => false,
                FeatureKey::PagesLimit->value => 0,
                FeatureKey::CustomFonts->value => false,
                FeatureKey::AdvancedColors->value => false,
                FeatureKey::CustomThemeBuilder->value => false,
                FeatureKey::RemoveBranding->value => false,
                FeatureKey::StorageLimitBytes->value => 250 * 1024 * 1024,
                FeatureKey::PrioritySupport->value => false,
            ],
            PlanKey::Plus => $common + [
                FeatureKey::ProductsLimit->value => 300,
                FeatureKey::CategoriesLimit->value => 30,
                FeatureKey::AllowedThemes->value => ThemeRegistry::themeKeys(),
                FeatureKey::PagesEnabled->value => true,
                FeatureKey::PagesLimit->value => 10,
                FeatureKey::CustomFonts->value => true,
                FeatureKey::AdvancedColors->value => true,
                FeatureKey::CustomThemeBuilder->value => false,
                FeatureKey::RemoveBranding->value => true,
                FeatureKey::StorageLimitBytes->value => 1024 * 1024 * 1024,
                FeatureKey::PrioritySupport->value => false,
            ],
            PlanKey::Premium => $common + [
                FeatureKey::ProductsLimit->value => null,
                FeatureKey::CategoriesLimit->value => null,
                FeatureKey::AllowedThemes->value => ThemeRegistry::themeKeys(),
                FeatureKey::PagesEnabled->value => true,
                FeatureKey::PagesLimit->value => null,
                FeatureKey::CustomFonts->value => true,
                FeatureKey::AdvancedColors->value => true,
                FeatureKey::CustomThemeBuilder->value => true,
                FeatureKey::RemoveBranding->value => true,
                FeatureKey::StorageLimitBytes->value => 5 * 1024 * 1024 * 1024,
                FeatureKey::PrioritySupport->value => true,
            ],
        };
    }

    /**
     * @return int|bool|list<string>|null
     */
    public static function featureValue(PlanKey $key, FeatureKey $feature): int|bool|array|null
    {
        return self::features($key)[$feature->value] ?? null;
    }

    /**
     * Encode a catalog value for the package's string `features.value`.
     * Callers only pass typed lists for theme sets, so the JSON is always
     * an array, never an object.
     *
     * @param  int|bool|list<string>|null  $value
     */
    public static function toStorageValue(int|bool|array|null $value): string
    {
        if ($value === null) {
            return 'unlimited';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return (string) json_encode($value);
        }

        return (string) $value;
    }

    /**
     * Decode a stored feature value back to its typed form.
     *
     * @return int|bool|list<string>|null
     */
    public static function fromStorageValue(FeatureKey $feature, string $stored): int|bool|array|null
    {
        if ($feature === FeatureKey::AllowedThemes) {
            $decoded = json_decode($stored, true);

            if (! is_array($decoded)) {
                return [];
            }

            return array_values(array_filter($decoded, is_string(...)));
        }

        if ($stored === 'unlimited') {
            return null;
        }

        if ($stored === 'true') {
            return true;
        }

        if ($stored === 'false') {
            return false;
        }

        return ctype_digit($stored) ? (int) $stored : 0;
    }

    public static function invoiceInterval(BillingCycle $cycle): string
    {
        return $cycle === BillingCycle::Monthly ? 'month' : 'year';
    }

    /**
     * Compact JSON-safe catalog for the status endpoint (designer lane).
     *
     * @return list<array{slug: string, plan: string, cycle: string, price_kurus: int, price_tl: string, yearly_savings_percent: int|null}>
     */
    public static function publicList(): array
    {
        $out = [];

        foreach (PlanKey::cases() as $key) {
            foreach (BillingCycle::cases() as $cycle) {
                $out[] = [
                    'slug' => self::slugFor($key, $cycle),
                    'plan' => $key->value,
                    'cycle' => $cycle->value,
                    'price_kurus' => self::priceKurus($key, $cycle),
                    'price_tl' => self::priceTl($key, $cycle),
                    'yearly_savings_percent' => $cycle === BillingCycle::Yearly
                        ? self::yearlySavingsPercent($key)
                        : null,
                ];
            }
        }

        return $out;
    }

    /**
     * @return array{tr: string, en: string}
     */
    public static function planName(PlanKey $key, BillingCycle $cycle): array
    {
        $tr = match ($key) {
            PlanKey::Standard => 'Standart',
            PlanKey::Plus => 'Plus',
            PlanKey::Premium => 'Premium',
        };

        $en = match ($key) {
            PlanKey::Standard => 'Standard',
            PlanKey::Plus => 'Plus',
            PlanKey::Premium => 'Premium',
        };

        $suffix = $cycle === BillingCycle::Monthly ? ['tr' => 'Aylık', 'en' => 'Monthly'] : ['tr' => 'Yıllık', 'en' => 'Yearly'];

        return ['tr' => $tr.' ('.$suffix['tr'].')', 'en' => $en.' ('.$suffix['en'].')'];
    }

    /**
     * @return array{tr: string, en: string}
     */
    public static function planDescription(PlanKey $key, BillingCycle $cycle): array
    {
        $period = $cycle === BillingCycle::Monthly
            ? ['tr' => 'aylık', 'en' => 'monthly']
            : ['tr' => 'yıllık', 'en' => 'yearly'];

        $name = self::planName($key, $cycle);

        return [
            'tr' => $name['tr'].' paketi, '.$period['tr'].' dönem, KDV dahil.',
            'en' => $name['en'].' package, '.$period['en'].' billing, VAT included.',
        ];
    }

    /**
     * @return array{tr: string, en: string}
     */
    public static function featureName(FeatureKey $feature): array
    {
        return match ($feature) {
            FeatureKey::ProductsLimit => ['tr' => 'Ürün limiti', 'en' => 'Product limit'],
            FeatureKey::CategoriesLimit => ['tr' => 'Kategori limiti', 'en' => 'Category limit'],
            FeatureKey::AllowedThemes => ['tr' => 'Kullanılabilir temalar', 'en' => 'Available themes'],
            FeatureKey::ThemePreview => ['tr' => 'Canlı tema önizleme', 'en' => 'Live theme preview'],
            FeatureKey::PagesEnabled => ['tr' => 'Tanıtım sayfaları', 'en' => 'Promo pages'],
            FeatureKey::PagesLimit => ['tr' => 'Sayfa limiti', 'en' => 'Page limit'],
            FeatureKey::CustomFonts => ['tr' => 'Özel yazı tipleri', 'en' => 'Custom fonts'],
            FeatureKey::AdvancedColors => ['tr' => 'Gelişmiş renkler', 'en' => 'Advanced colors'],
            FeatureKey::CustomThemeBuilder => ['tr' => 'Kendi temanı oluşturma', 'en' => 'Custom theme builder'],
            FeatureKey::RemoveBranding => ['tr' => 'Menuvilla ibaresini kaldırma', 'en' => 'Remove branding'],
            FeatureKey::StorageLimitBytes => ['tr' => 'Görsel depolama', 'en' => 'Image storage'],
            FeatureKey::PrioritySupport => ['tr' => 'Öncelikli destek', 'en' => 'Priority support'],
            FeatureKey::ProductImages => ['tr' => 'Ürün görselleri', 'en' => 'Product images'],
            FeatureKey::Allergens => ['tr' => 'Alerjen bilgisi', 'en' => 'Allergen info'],
            FeatureKey::Calories => ['tr' => 'Kalori bilgisi', 'en' => 'Calorie info'],
            FeatureKey::Ingredients => ['tr' => 'İçerik bilgisi', 'en' => 'Ingredient info'],
            FeatureKey::BusinessLogo => ['tr' => 'İşletme logosu', 'en' => 'Business logo'],
            FeatureKey::BusinessCover => ['tr' => 'Kapak görseli', 'en' => 'Cover image'],
            FeatureKey::BusinessSubdomain => ['tr' => 'İşletmeye özel subdomain', 'en' => 'Dedicated subdomain'],
            FeatureKey::QrPngDownload => ['tr' => 'PNG QR indirme', 'en' => 'PNG QR download'],
            FeatureKey::QrSvgDownload => ['tr' => 'SVG QR indirme', 'en' => 'SVG QR download'],
            FeatureKey::UnlimitedQrScans => ['tr' => 'Sınırsız QR okutma', 'en' => 'Unlimited QR scans'],
            FeatureKey::PermanentQrUrl => ['tr' => 'Kalıcı QR adresi', 'en' => 'Permanent QR URL'],
        };
    }

    /**
     * Commercial rank: standard (0) < plus (1) < premium (2).
     */
    public static function rank(PlanKey $key): int
    {
        return match ($key) {
            PlanKey::Standard => 0,
            PlanKey::Plus => 1,
            PlanKey::Premium => 2,
        };
    }

    public static function isUpgrade(PlanKey $from, PlanKey $to): bool
    {
        return self::rank($to) > self::rank($from);
    }

    public static function isDowngrade(PlanKey $from, PlanKey $to): bool
    {
        return self::rank($to) < self::rank($from);
    }
}
