<?php

namespace App\Modules\Themes\Http\Controllers;

use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\PlanKey;
use App\Modules\Subscriptions\Exceptions\FeatureNotAvailableException;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Themes\ThemeRegistry;
use App\Modules\Themes\ThemeSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Owner appearance panel: pick a code-owned theme plus a primary color
 * and font from strict allowlists (Faz 10.2: the theme must also be in
 * the tenant's package — locked themes 403; custom fonts and branding
 * opt-out are silently stripped for unentitled tenants).
 *
 * Only theme_key + theme_settings{primary_color,font_key,hide_branding}
 * on the server's current tenant are ever written; everything else from
 * the request is rejected (server-owned fields) or ignored (unknown
 * fields, never persisted). Explicit attribute updates preserve
 * concurrent profile edits.
 */
class ThemeSettingsController
{
    /**
     * @var array<int, string>
     */
    private const array PROHIBITED = [
        'tenant_id',
        'slug',
        'theme_settings',
        'is_active',
        'role',
        'logo_path',
        'cover_path',
        'disk',
        'css',
        'style',
        'script',
        'font_url',
        'custom_css',
        'custom_js',
        'html',
    ];

    public function show(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();
        $entitlements = app(EntitlementService::class);

        return Inertia::render('themes/index', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'themes' => ThemeRegistry::themes(),
            'fonts' => ThemeRegistry::fonts(),
            'colors' => ThemeRegistry::colors(),
            'current' => ThemeSettings::resolve($tenant),
            // Faz 10.2 entitlement slice (EntitlementFlags shape +
            // currentBranding): allowedThemes, customFonts,
            // advancedColors, removeBranding, customThemeBuilder are
            // server-computed per request; the client must never compute
            // or trust its own flags. currentBranding reports whether the
            // Menuvilla mark currently renders for visitors.
            'entitlements' => [
                'allowedThemes' => $entitlements->allowedThemes($tenant),
                'customFonts' => $entitlements->allows($tenant, FeatureKey::CustomFonts),
                'advancedColors' => $entitlements->allows($tenant, FeatureKey::AdvancedColors),
                'removeBranding' => $entitlements->allows($tenant, FeatureKey::RemoveBranding),
                'customThemeBuilder' => $entitlements->allows($tenant, FeatureKey::CustomThemeBuilder),
                'currentBranding' => ThemeSettings::brandingVisible($tenant, $entitlements),
            ],
            'preview_url' => '/yonetim/gorunum/onizleme',
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // Server-owned or executable-content fields: present means rejected
        // (422 semantics), never silently persisted.
        $forbidden = [];

        foreach (self::PROHIBITED as $field) {
            if ($request->has($field)) {
                $forbidden[$field] = __('validation.forbidden');
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'theme_key' => ['required', 'string', Rule::in(ThemeRegistry::themeKeys())],
            'font_key' => ['required', 'string', Rule::in(ThemeRegistry::fontKeys())],
            'primary_color' => [
                'required',
                'string',
                'regex:/^#[0-9A-Fa-f]{6}$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! ThemeRegistry::isColor($value)) {
                        $fail(__('validation.theme.color_not_allowed'));
                    }
                },
            ],
            'hide_branding' => ['sometimes', 'boolean'],
        ], [
            'theme_key.required' => __('validation.theme.theme_required'),
            'theme_key.in' => __('validation.theme.theme_invalid'),
            'font_key.required' => __('validation.theme.font_required'),
            'font_key.in' => __('validation.theme.font_invalid'),
            'primary_color.required' => __('validation.theme.color_required'),
            'primary_color.regex' => __('validation.theme.color_regex'),
            'hide_branding.boolean' => __('validation.theme.branding_boolean'),
        ]);

        $tenant = TenantContext::require();
        $entitlements = app(EntitlementService::class);

        // Faz 10.2 gating: the theme must be in the tenant's package.
        // Never plan names, never client flags — EntitlementService only.
        // Locked themes answer 403 FEATURE_NOT_AVAILABLE (JSON) with a
        // Turkish message naming the entry package.
        $themeKey = (string) $validated['theme_key'];

        if (! in_array($themeKey, $entitlements->allowedThemes($tenant), true)) {
            throw new FeatureNotAvailableException(
                FeatureKey::AllowedThemes->value,
                PlanKey::Plus->value,
                __('errors.feature.theme_locked')
            );
        }

        // Stored preferences survive entitlement loss (Faz 10.4 §8): the
        // render layer falls back while unentitled, and upgrading restores
        // the saved choice. Read once here for the font/branding branches.
        $rawStoredSettings = $tenant->getAttribute('theme_settings');
        $storedSettings = is_array($rawStoredSettings) ? $rawStoredSettings : [];

        // Custom (family) fonts need the CustomFonts entitlement. Faz 10.4
        // §8: an unentitled choice never destroys the stored preference —
        // keep the stored key (render falls back to the theme default),
        // so upgrading restores the previous font.
        $fontKey = (string) $validated['font_key'];

        if (ThemeSettings::isCustomFont($fontKey) && ! $entitlements->allows($tenant, FeatureKey::CustomFonts)) {
            $storedFont = $storedSettings['font_key'] ?? null;
            $fontKey = is_string($storedFont) && in_array($storedFont, ThemeRegistry::fontKeys(), true)
                ? $storedFont
                : ThemeRegistry::defaultFontKey($themeKey);
        }

        // Colors: primary_color is BASIC (every package). Advanced color
        // fields do not exist yet (ThemeSettings::advancedColorKeys()
        // documents the undeveloped-commercial state), so there is nothing
        // to strip; unknown color-ish fields are never persisted
        // (silent-strip, same as every other unknown field).
        // ($storedSettings was read above for the font/branding branches.)
        $hideBranding = array_key_exists('hide_branding', $validated)
            ? (bool) $validated['hide_branding']
            : (bool) ($storedSettings['hide_branding'] ?? false);

        // Unentitled tenants keep their stored branding preference (Faz 10.4
        // §8): the render layer forces the mark visible while standard, and
        // upgrading restores the saved choice. Storage never downgrades it.
        if (! $entitlements->allows($tenant, FeatureKey::RemoveBranding)) {
            $hideBranding = (bool) ($storedSettings['hide_branding'] ?? false);
        }

        $color = ThemeRegistry::normalizeColor($validated['primary_color']);

        $settings = [
            'primary_color' => $color,
            'font_key' => $fontKey,
        ];

        if ($hideBranding) {
            $settings['hide_branding'] = true;
        }

        $tenantId = (int) $tenant->getKey();

        DB::transaction(function () use ($tenantId, $themeKey, $settings): void {
            $fresh = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            // Explicit allowlist: concurrent profile edits (name,
            // description, media) are left untouched.
            $fresh->setAttribute('theme_key', $themeKey);
            $fresh->setAttribute('theme_settings', $settings);
            $fresh->save();
        });

        return redirect()->to('/yonetim/gorunum', 303)->with('status', __('notifications.appearance_saved'));
    }
}
