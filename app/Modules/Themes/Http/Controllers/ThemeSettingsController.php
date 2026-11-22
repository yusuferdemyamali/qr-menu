<?php

namespace App\Modules\Themes\Http\Controllers;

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
 * Owner appearance panel (Phase 05): pick one of the three code-owned
 * themes plus a primary color and font from strict allowlists.
 *
 * Only theme_key + theme_settings{primary_color,font_key} on the server's
 * current tenant are ever written; everything else from the request is
 * rejected (server-owned fields) or ignored (unknown fields, never
 * persisted). Explicit attribute updates preserve concurrent profile edits.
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
                $forbidden[$field] = 'Bu alan değiştirilemez.';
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
                        $fail('İzin verilmeyen renk.');
                    }
                },
            ],
        ], [
            'theme_key.required' => 'Tema seçimi zorunludur.',
            'theme_key.in' => 'Geçersiz tema.',
            'font_key.required' => 'Yazı tipi seçimi zorunludur.',
            'font_key.in' => 'Geçersiz yazı tipi.',
            'primary_color.required' => 'Ana renk seçimi zorunludur.',
            'primary_color.regex' => 'Renk 6 haneli HEX biçiminde olmalıdır.',
        ]);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        $color = ThemeRegistry::normalizeColor($validated['primary_color']);

        DB::transaction(function () use ($tenantId, $validated, $color): void {
            $fresh = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            // Explicit allowlist: concurrent profile edits (name,
            // description, media) are left untouched.
            $fresh->setAttribute('theme_key', $validated['theme_key']);
            $fresh->setAttribute('theme_settings', [
                'primary_color' => $color,
                'font_key' => $validated['font_key'],
            ]);
            $fresh->save();
        });

        return redirect()->to('/yonetim/gorunum', 303)->with('status', 'Görünüm kaydedildi.');
    }
}
