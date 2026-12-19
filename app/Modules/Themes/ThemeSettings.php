<?php

namespace App\Modules\Themes;

use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;

/**
 * Server-side theme resolution.
 *
 * Stored or preview values outside the ThemeRegistry allowlist fall back
 * per field to the saved value, then to the theme default. Resolution is
 * pure (no persistence, no redirects) so both the public menu and the
 * owner preview share it safely. Legacy stored keys (minimal/cafe/premium),
 * fonts (sans/serif/rounded) and colors resolve exactly as before.
 */
final class ThemeSettings
{
    /**
     * @param  list<string>|null  $allowedThemes  Entitled theme keys; a stored key outside the list renders as the default theme.
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function resolve(Tenant $tenant, ?array $allowedThemes = null): array
    {
        $rawKey = $tenant->getAttribute('theme_key');
        $themeKey = ThemeRegistry::isTheme($rawKey) ? $rawKey : ThemeRegistry::defaultTheme();

        if ($allowedThemes !== null && ! in_array($themeKey, $allowedThemes, true)) {
            // Entitled-safe render (Faz 10.2): a stored theme outside the
            // tenant's package falls back to the default theme for RENDER
            // only. The stored setting is never deleted here, so a
            // downgrade keeps data and a re-upgrade restores the theme.
            $themeKey = ThemeRegistry::defaultTheme();
        }

        $settings = $tenant->getAttribute('theme_settings');
        $settings = is_array($settings) ? $settings : [];

        $rawColor = $settings['primary_color'] ?? null;
        $primaryColor = ThemeRegistry::normalizeColor($rawColor) ?? ThemeRegistry::defaultPrimaryColor($themeKey);

        $rawFont = $settings['font_key'] ?? null;
        $fontKey = ThemeRegistry::isFont($rawFont) ? $rawFont : ThemeRegistry::defaultFontKey($themeKey);

        return [
            'theme_key' => $themeKey,
            'primary_color' => $primaryColor,
            'font_key' => $fontKey,
        ];
    }

    /**
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function current(): array
    {
        return self::resolve(TenantContext::require());
    }

    /**
     * Entitled resolution for public rendering (Faz 10.2 + 10.4 §8).
     *
     * Same pure triple as resolve(), but a stored theme the tenant's
     * package does not grant renders as the default theme, and a stored
     * CUSTOM font without the CustomFonts entitlement renders as the
     * theme default. Stored preferences are never deleted here, so a
     * downgrade keeps data and a re-upgrade restores everything.
     * Read-only: never persists, never redirects. The owner preview does
     * NOT use this — locked themes stay previewable read-only demo.
     *
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function resolveEntitled(Tenant $tenant, ?EntitlementService $entitlements = null): array
    {
        $entitlements ??= app(EntitlementService::class);

        $resolved = self::resolve($tenant, $entitlements->allowedThemes($tenant));

        if (self::isCustomFont($resolved['font_key']) && ! $entitlements->allows($tenant, FeatureKey::CustomFonts)) {
            $resolved['font_key'] = ThemeRegistry::defaultFontKey($resolved['theme_key']);
        }

        return $resolved;
    }

    /**
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function currentEntitled(): array
    {
        $tenant = TenantContext::require();

        return self::resolveEntitled($tenant);
    }

    // ------------------------------------------------------------------
    // Faz 10.2 commercial split: BASIC vs gated settings.
    // ------------------------------------------------------------------

    /**
     * BASIC color fields: settable on every package (no entitlement).
     *
     * Today the only color field in the repo is primary_color (one
     * allowlisted HEX), so every package keeps the existing color picker.
     *
     * @return list<string>
     */
    public static function basicColorKeys(): array
    {
        return ['primary_color'];
    }

    /**
     * ADVANCED color fields: settable only with the AdvancedColors
     * entitlement; unentitled tenants get them stripped on save.
     *
     * UNDEVELOPED-COMMERCIAL: no advanced color fields exist in the repo
     * yet (no accent/background keys, no second color editor anywhere —
     * verified by searching theme_settings usage). The list is therefore
     * intentionally EMPTY and the update path strips nothing today. Do
     * NOT build a new color editor in this lane; when the product ships
     * one, register its field names here and the existing gating +
     * tests cover it.
     *
     * @return list<string>
     */
    public static function advancedColorKeys(): array
    {
        return [];
    }

    /**
     * BASIC font keys: generic system stacks (no CSS file), settable on
     * every package. Derived from the registry (css === null), so the
     * split stays in sync when the catalog evolves.
     *
     * @return list<string>
     */
    public static function basicFontKeys(): array
    {
        return array_values(array_filter(
            ThemeRegistry::fontKeys(),
            fn (string $key): bool => ThemeRegistry::fontCssFor($key) === null
        ));
    }

    /**
     * Gated family fonts: code-owned CSS under
     * resources/css/theme-fonts/<slug>.css, settable only with the
     * CustomFonts entitlement. Unentitled tenants sending one get it
     * stripped to the theme default on save (never 500, never persisted).
     *
     * @return list<string>
     */
    public static function customFontKeys(): array
    {
        return array_values(array_filter(
            ThemeRegistry::fontKeys(),
            fn (string $key): bool => ThemeRegistry::fontCssFor($key) !== null
        ));
    }

    public static function isCustomFont(mixed $fontKey): bool
    {
        return is_string($fontKey) && in_array($fontKey, self::customFontKeys(), true);
    }

    /**
     * Opt-out flag storage: theme_settings['hide_branding'] bool.
     *
     * Smallest safe choice — no migration, no new tenant column. resolve()
     * only reads known color/font keys, so old rows without the key read
     * as false (branding shown). Only true is ever persisted; false is
     * stored by OMISSION (keeps existing rows byte-identical).
     */
    public static function hidesBranding(Tenant $tenant): bool
    {
        $settings = $tenant->getAttribute('theme_settings');

        return is_array($settings) && ($settings['hide_branding'] ?? false) === true;
    }

    /**
     * Branding visibility: the Menuvilla mark shows UNLESS the tenant is
     * both entitled (RemoveBranding) AND opted out. Unentitled tenants
     * always show it, even when forcing hide_branding=true (stripped on
     * save, so this is a second fail-visible layer, never fail-hidden).
     */
    public static function brandingVisible(Tenant $tenant, ?EntitlementService $entitlements = null): bool
    {
        if (! self::hidesBranding($tenant)) {
            return true;
        }

        $entitlements ??= app(EntitlementService::class);

        return ! $entitlements->allows($tenant, FeatureKey::RemoveBranding);
    }

    /**
     * Preview resolution: each query field is used only when it is a plain
     * string inside the allowlist. Anything else (missing, array, hostile
     * markup, off-catalog value) falls back per field — to the saved value
     * when the theme itself was not overridden, otherwise to the resolved
     * theme's default. Never throws, never redirects.
     *
     * @return array{theme_key: string, primary_color: string, font_key: string}
     */
    public static function forPreview(Tenant $tenant, mixed $themeKey, mixed $primaryColor, mixed $fontKey): array
    {
        $saved = self::resolve($tenant);

        $key = ThemeRegistry::isTheme($themeKey) ? $themeKey : $saved['theme_key'];
        $keyOverridden = $key !== $saved['theme_key'];

        $color = ThemeRegistry::normalizeColor($primaryColor);
        if ($color === null) {
            $color = $keyOverridden ? ThemeRegistry::defaultPrimaryColor($key) : $saved['primary_color'];
        }

        $font = ThemeRegistry::isFont($fontKey) ? $fontKey : null;
        if ($font === null) {
            $font = $keyOverridden ? ThemeRegistry::defaultFontKey($key) : $saved['font_key'];
        }

        return [
            'theme_key' => $key,
            'primary_color' => $color,
            'font_key' => $font,
        ];
    }

    /**
     * @param  array{theme_key: string, primary_color: string, font_key: string}  $resolved
     * @return array{key: string, label: string, variant: string, primary_color: string, font_key: string, font_stack: string, font_css: string|null, view: string, is_preview: bool, is_custom_color: bool}
     */
    public static function themePayload(array $resolved, bool $isPreview = false): array
    {
        $themeKey = $resolved['theme_key'];
        $primaryColor = $resolved['primary_color'];

        return [
            'key' => $themeKey,
            'label' => ThemeRegistry::labelFor($themeKey),
            // Explicit backend variant slug (minimal → canvas, cafe →
            // espresso, premium → noir; new keys map to themselves). The
            // stored legacy key stays in 'key' so body[data-theme] keeps its
            // legacy values and existing selections keep resolving.
            'variant' => ThemeRegistry::variantFor($themeKey),
            // Raw canonical color is always exposed; resolved contrast lives
            // in CSS only (designers' lane, keyed off data-custom-color).
            'primary_color' => $primaryColor,
            'font_key' => $resolved['font_key'],
            'font_stack' => ThemeRegistry::fontStackFor($resolved['font_key']),
            // Trusted registry CSS path (or null for the generic keys).
            'font_css' => ThemeRegistry::fontCssFor($resolved['font_key']),
            'view' => ThemeRegistry::viewFor($themeKey),
            'is_preview' => $isPreview,
            'is_custom_color' => $primaryColor !== ThemeRegistry::defaultPrimaryColor($themeKey),
        ];
    }
}
