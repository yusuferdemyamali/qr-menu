<?php

namespace App\Modules\Subscriptions\Enums;

/**
 * Every entitlement the platform knows about (Faz 10.1: read-only).
 *
 * Values double as the stored feature slugs (features.plan_id + slug is
 * unique), so they must never be renamed while plans reference them.
 *
 * Limit keys (queried via EntitlementService::limit): products_limit,
 * categories_limit, pages_limit, storage_limit_bytes. null means unlimited;
 * there is deliberately no 999999-style sentinel.
 */
enum FeatureKey: string
{
    case ProductsLimit = 'products_limit';
    case CategoriesLimit = 'categories_limit';
    case AllowedThemes = 'allowed_themes';
    case ThemePreview = 'theme_preview';
    case PagesEnabled = 'pages_enabled';
    case PagesLimit = 'pages_limit';
    case CustomFonts = 'custom_fonts';
    case AdvancedColors = 'advanced_colors';
    case CustomThemeBuilder = 'custom_theme_builder';
    case RemoveBranding = 'remove_branding';
    case StorageLimitBytes = 'storage_limit_bytes';
    case PrioritySupport = 'priority_support';
    case ProductImages = 'product_images';
    case Allergens = 'allergens';
    case Calories = 'calories';
    case Ingredients = 'ingredients';
    case BusinessLogo = 'business_logo';
    case BusinessCover = 'business_cover';
    case BusinessSubdomain = 'business_subdomain';
    case QrPngDownload = 'qr_png_download';
    case QrSvgDownload = 'qr_svg_download';
    case UnlimitedQrScans = 'unlimited_qr_scans';
    case PermanentQrUrl = 'permanent_qr_url';

    /**
     * @return list<self>
     */
    public static function limits(): array
    {
        return [
            self::ProductsLimit,
            self::CategoriesLimit,
            self::PagesLimit,
            self::StorageLimitBytes,
        ];
    }
}
