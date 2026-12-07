/**
 * Abonelik seçim ekranındaki açıklayıcı metinler.
 *
 * Fiyat, tasarruf ve dönem bilgileri bu dosyada tutulmaz; tamamı
 * GET /yonetim/abonelik yanıtındaki `plans` dizisinden (PlanCatalog)
 * gelir. Buradaki sayılar yalnızca paket içerik farklarını anlatan
 * statik listedir ve PlanCatalog özellikleriyle birebir eşleşir:
 * Standart 75 ürün/10 kategori/3 tema, Plus 300/30/10 tema/10 sayfa,
 * Premium sınırsız/10 tema + oluşturucu. Değişiklikte katalog esas alınır.
 */

export type PackageKey = 'standard' | 'plus' | 'premium';
export type BillingCycle = 'monthly' | 'yearly';

export const PACKAGE_TR: Record<PackageKey, string> = {
    standard: 'Standart',
    plus: 'Plus',
    premium: 'Premium',
};

export const PACKAGE_AUDIENCE: Record<PackageKey, string> = {
    standard: 'Dijital menüye geçmek isteyen küçük işletmeler için.',
    plus: 'Dijital kimliğini güçlendirmek isteyen profesyoneller için.',
    premium: 'Tarzını ve marka kimliğini özgürce yansıtmak isteyenler için.',
};

export const PACKAGE_BULLETS: Record<PackageKey, string[]> = {
    standard: [
        '75 ürün · 10 kategori',
        '3 hazır tema (Canvas, Espresso, Noir)',
        'Temel renk özelleştirme',
        'Temanın varsayılan yazı tipi',
        '250 MB görsel depolama',
    ],
    plus: [
        '300 ürün · 30 kategori',
        '10 hazır tema',
        'Gelişmiş renk + tüm yazı tipleri',
        '10 tanıtım sayfası',
        'Menuvilla ibaresini kaldırma',
        '1 GB görsel depolama',
    ],
    premium: [
        'Sınırsız ürün ve kategori',
        '10 tema + kendi temanı oluşturma',
        'Gelişmiş renk + tüm yazı tipleri',
        'Sınırsız tanıtım sayfası',
        '5 GB görsel depolama · öncelikli destek',
    ],
};

export const COMPARE_GROUPS: {
    group: string;
    rows: { label: string; values: [string, string, string] }[];
}[] = [
    {
        group: 'Menü yönetimi',
        rows: [
            { label: 'Ürün limiti', values: ['75', '300', 'Sınırsız'] },
            { label: 'Kategori limiti', values: ['10', '30', 'Sınırsız'] },
            { label: 'Ürün görselleri', values: ['Var', 'Var', 'Var'] },
            {
                label: 'Alerjen / kalori / içerik bilgisi',
                values: ['Var', 'Var', 'Var'],
            },
        ],
    },
    {
        group: 'Tasarım ve özelleştirme',
        rows: [
            { label: 'Hazır tema', values: ['3', '10', '10'] },
            { label: 'Canlı tema önizleme', values: ['Var', 'Var', 'Var'] },
            {
                label: 'Renk özelleştirme',
                values: ['Temel', 'Gelişmiş', 'Gelişmiş'],
            },
            {
                label: 'Yazı tipi seçimi',
                values: [
                    'Temanın varsayılanı',
                    'Tüm yazı tipleri',
                    'Tüm yazı tipleri',
                ],
            },
            { label: 'Kendi temanı oluşturma', values: ['Yok', 'Yok', 'Var'] },
            {
                label: 'Menuvilla ibaresini kaldırma',
                values: ['Yok', 'Var', 'Var'],
            },
        ],
    },
    {
        group: 'İşletme web sitesi',
        rows: [
            {
                label: 'İşletmeye özel subdomain',
                values: ['Var', 'Var', 'Var'],
            },
            { label: 'Tanıtım sayfaları', values: ['Yok', '10', 'Sınırsız'] },
            { label: 'Görsel depolama', values: ['250 MB', '1 GB', '5 GB'] },
        ],
    },
    {
        group: 'QR kod',
        rows: [
            { label: 'PNG ve SVG QR indirme', values: ['Var', 'Var', 'Var'] },
            { label: 'Sınırsız QR okutma', values: ['Var', 'Var', 'Var'] },
            { label: 'Kalıcı QR adresi', values: ['Var', 'Var', 'Var'] },
        ],
    },
    {
        group: 'Teknik destek',
        rows: [
            {
                label: 'Teknik destek',
                values: ['Standart', 'Standart', 'Öncelikli'],
            },
        ],
    },
];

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
