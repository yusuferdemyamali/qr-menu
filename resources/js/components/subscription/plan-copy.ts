/**
 * Abonelik seçim ekranındaki açıklayıcı metinler — ANAHTAR başvuruları.
 *
 * Bu dosya ARTIK Türkçe metin içermez: tüm görünen metinler
 * `lang/{tr,en}/subscription.php` içindeki anahtarlara çözülür
 * (`subscription` ad alanı). Bileşenler `t()` ile çözer; Adres
 * defteri:
 *
 * - `PACKAGE_KEY` → paket adı anahtarı (`package_standard` …)
 * - `PACKAGE_AUDIENCE_KEY` → kitle cümlesi anahtarı
 * - `PACKAGE_BULLETS_KEYS` → madde listesi anahtar dizisi
 * - `COMPARE_GROUPS_KEYS` → karşılaştırma tablosu (grup/satır/değer
 *   anahtarları). Sayısal değerler (`75`, `300`, `250 MB`…) çevrilemez
 *   değişmezdir; Türkçe sözcükler anahtardır.
 *
 * Fiyat, tasarruf ve dönem bilgileri bu dosyada tutulmaz; tamamı
 * GET /yonetim/abonelik yanıtındaki `plans` dizisinden (PlanCatalog)
 * gelir. `parsePlanQuery` URL ayrıştırma mantığıdır, metin içermez.
 */

export type PackageKey = 'standard' | 'plus' | 'premium';
export type BillingCycle = 'monthly' | 'yearly';

/** subscription ad alanındaki paket adı anahtarı. */
export const PACKAGE_KEY: Record<PackageKey, string> = {
    standard: 'package_standard',
    plus: 'package_plus',
    premium: 'package_premium',
};

/** subscription ad alanındaki kitle cümlesi anahtarı. */
export const PACKAGE_AUDIENCE_KEY: Record<PackageKey, string> = {
    standard: 'package_audience_standard',
    plus: 'package_audience_plus',
    premium: 'package_audience_premium',
};

/** subscription ad alanındaki madde anahtarları (sıralama korunur). */
export const PACKAGE_BULLETS_KEYS: Record<PackageKey, string[]> = {
    standard: [
        'package_bullet_standard_1',
        'package_bullet_standard_2',
        'package_bullet_standard_3',
        'package_bullet_standard_4',
        'package_bullet_standard_5',
    ],
    plus: [
        'package_bullet_plus_1',
        'package_bullet_plus_2',
        'package_bullet_plus_3',
        'package_bullet_plus_4',
        'package_bullet_plus_5',
        'package_bullet_plus_6',
    ],
    premium: [
        'package_bullet_premium_1',
        'package_bullet_premium_2',
        'package_bullet_premium_3',
        'package_bullet_premium_4',
        'package_bullet_premium_5',
    ],
};

export type CompareValueKey =
    | { kind: 'literal'; value: string }
    | { kind: 'key'; key: string };

export type CompareRowKeys = {
    labelKey: string;
    values: [CompareValueKey, CompareValueKey, CompareValueKey];
};

export type CompareGroupKeys = {
    groupKey: string;
    rows: CompareRowKeys[];
};

const k = (key: string): CompareValueKey => ({ kind: 'key', key });
const v = (value: string): CompareValueKey => ({ kind: 'literal', value });

export const COMPARE_GROUPS_KEYS: CompareGroupKeys[] = [
    {
        groupKey: 'compare_group_menu',
        rows: [
            {
                labelKey: 'compare_row_product_limit',
                values: [v('75'), v('300'), k('compare_unlimited')],
            },
            {
                labelKey: 'compare_row_category_limit',
                values: [v('10'), v('30'), k('compare_unlimited')],
            },
            {
                labelKey: 'compare_row_product_images',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
            {
                labelKey: 'compare_row_nutrition',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
        ],
    },
    {
        groupKey: 'compare_group_design',
        rows: [
            {
                labelKey: 'compare_row_ready_themes',
                values: [v('3'), v('10'), v('10')],
            },
            {
                labelKey: 'compare_row_live_preview',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
            {
                labelKey: 'compare_row_color',
                values: [
                    k('compare_value_basic'),
                    k('compare_value_advanced'),
                    k('compare_value_advanced'),
                ],
            },
            {
                labelKey: 'compare_row_font',
                values: [
                    k('compare_value_theme_default'),
                    k('compare_value_all_fonts'),
                    k('compare_value_all_fonts'),
                ],
            },
            {
                labelKey: 'compare_row_custom_builder',
                values: [k('compare_no'), k('compare_no'), k('compare_yes')],
            },
            {
                labelKey: 'compare_row_remove_branding',
                values: [k('compare_no'), k('compare_yes'), k('compare_yes')],
            },
        ],
    },
    {
        groupKey: 'compare_group_site',
        rows: [
            {
                labelKey: 'compare_row_subdomain',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
            {
                labelKey: 'compare_row_promo_pages',
                values: [k('compare_no'), v('10'), k('compare_unlimited')],
            },
            {
                labelKey: 'compare_row_storage',
                values: [v('250 MB'), v('1 GB'), v('5 GB')],
            },
        ],
    },
    {
        groupKey: 'compare_group_qr',
        rows: [
            {
                labelKey: 'compare_row_qr_download',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
            {
                labelKey: 'compare_row_qr_unlimited',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
            {
                labelKey: 'compare_row_qr_stable',
                values: [k('compare_yes'), k('compare_yes'), k('compare_yes')],
            },
        ],
    },
    {
        groupKey: 'compare_group_support',
        rows: [
            {
                labelKey: 'compare_row_support',
                values: [
                    k('compare_value_standard'),
                    k('compare_value_standard'),
                    k('compare_value_priority'),
                ],
            },
        ],
    },
];

/**
 * Karşılaştırma değeri çözümü: `literal` olduğu gibi çizilir
 * (sayı/birim; tenant verisi değildir, çevrilemez değişmez),
 * `key` ise `t()` ile çözülür (çağıran bileşen çözer).
 */
export function resolveCompareValue(
    t: (key: string, params?: Record<string, string | number>) => string,
    value: CompareValueKey,
): string {
    if (value.kind === 'literal') {
        return value.value;
    }
    return t(value.key);
}

export function parsePlanQuery(search: string): {
    packageKey: PackageKey;
    cycle: BillingCycle;
} | null {
    const params = new URLSearchParams(
        search.startsWith('?') ? search : `?${search}`,
    );
    const rawPlan = (params.get('plan') ?? '').trim().toLowerCase();
    const rawCycle = (params.get('cycle') ?? '').trim().toLowerCase();

    const matchPackage = (value: string): PackageKey | null => {
        if (value === 'standard' || value === 'standart') return 'standard';
        if (value === 'plus') return 'plus';
        if (value === 'premium') return 'premium';
        return null;
    };

    let pkg: PackageKey | null = null;
    let cycle: BillingCycle | null = null;

    if (rawPlan !== '') {
        const parts = rawPlan.split('-');
        const maybe = matchPackage(parts[0] ?? '');
        if (maybe !== null) {
            pkg = maybe;
            const tail = parts.slice(1).join('-');
            if (tail === 'monthly' || tail === 'aylik') cycle = 'monthly';
            if (tail === 'yearly' || tail === 'yillik' || tail === 'yıllık')
                cycle = 'yearly';
        }
    }
    if (rawCycle === 'monthly' || rawCycle === 'aylik') cycle = 'monthly';
    if (rawCycle === 'yearly' || rawCycle === 'yillik' || rawCycle === 'yıllık')
        cycle = 'yearly';

    if (pkg === null) return null;
    return { packageKey: pkg, cycle: cycle ?? 'yearly' };
}
