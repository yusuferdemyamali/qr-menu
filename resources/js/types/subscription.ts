/**
 * Faz 10.2 UI sözleşmesi — salt-okunur entitlement/kota tipleri.
 *
 * Backend (Faz 10.1): `PlanCatalog` tek kaynaktır; limitlerde `null`
 * sınırsız demektir (999999 gibi sentinel YOK). Standart: 75 ürün,
 * 10 kategori, 3 tema, sayfa yok, 250 MB. Plus: 300/30/10 tema/10 sayfa,
 * 1 GB. Premium: sınırsız ürün-kategori-sayfa, 10 tema + oluşturucu, 5 GB.
 *
 * Tüm alanlar opsiyoneldir: backend ilgili prop'u gönderene kadar
 * ekranlar mevcut davranışını korur, sahte veri üretilmez.
 */

/** Tek kaynak için sayaç: `limit: null` = sınırsız. */
export type QuotaSlice = {
    used: number;
    limit: number | null;
};

/**
 * Faz 10.3 sayfa sözleşmesi — kota dilimi (backend zengin alanlar da
 * gönderebilir: `remaining`, `unlimited`, `canCreate`). Fazladan alanlar
 * `QuotaSlice` ile uyumludur; limit yorumu değişmez: `null` = sınırsız,
 * `0` = pakette yok.
 */
export type QuotaDetail = QuotaSlice & {
    remaining?: number | null;
    unlimited?: boolean;
    canCreate?: boolean;
};

export type ResourceQuota = {
    products: QuotaSlice;
    categories: QuotaSlice;
};

/** Katalog (PlanCatalog) girdisi — fiyatın tek kaynağı. */
export type PlanEntry = {
    slug: string;
    plan: string;
    cycle: string;
    price_kurus: number;
    price_tl: string;
    yearly_savings_percent: number | null;
};

/** İlk-aktivasyon akışı yükü (dashboard `SubscriptionSection` ile ortak). */
export type SubscriptionPayload = {
    plan: string | null;
    plan_slug: string;
    cycle: string | null;
    starts_at: string | null;
    ends_at: string | null;
    remaining_days: number | null;
};

/**
 * Faz 10.3 sayfa aboneliği — kabul edilen fiyatla birlikte gelir.
 * `price_kurus` tamsayı kuruş (asla float değil), `price_tl` görünen metin.
 * Backend `overviewPayload()` alanlarıyla birebir nullable'dır; `null`
 * yalnızca "bilinmiyor" demektir, asla uydurma değer üretilmez.
 */
export type SubscriptionDetail = {
    plan: string | null;
    plan_slug: string;
    cycle: string | null;
    starts_at: string | null;
    ends_at: string | null;
    remaining_days: number | null;
    price_kurus: number | null;
    price_tl: string | null;
};

export type LastSubscription = {
    plan: string;
    plan_slug: string;
    cycle: string;
    starts_at: string;
    ends_at: string;
};

export type SubscriptionQuotas = {
    products: QuotaDetail;
    categories: QuotaDetail;
    pages: QuotaDetail;
};

export type SubscriptionEntitlements = ThemeEntitlements;

export type StorageDetail = StorageSlice;

export type ActivationMode = 'disabled' | 'simulated';

export type PageQuotaSlice = {
    used: number;
    limit: number | null;
    enabled: boolean;
};

export type ThemeEntitlements = {
    /** `null` = kısıtlama bilgisi yok (mevcut davranışı koru). */
    allowedThemes: string[] | null;
    customFonts: boolean;
    advancedColors: boolean;
    removeBranding: boolean;
    customThemeBuilder: boolean;
    /** Marka şu an ziyaretçilere görünüyor mu? Yoksa varsayılan `true`. */
    currentBranding?: boolean;
};

export type StorageSlice = {
    usedBytes: number;
    /** `null` = sınırsız. */
    limitBytes: number | null;
};

export type SubscriptionInfo = {
    plan: string | null;
    billingCycle: string | null;
    active: boolean;
};

/** Kota dolmuş mu? Sınırsız (`null`) asla dolmaz. `0` limit = pakette yok. */
export function isQuotaFull(slice: QuotaSlice | undefined): boolean {
    if (!slice || slice.limit === null) {
        return false;
    }
    return slice.used >= slice.limit;
}

/** Kota yüzdesi (0–100). Sınırsız ya da `0` limitte `null` döner. */
export function quotaPercent(slice: QuotaSlice | undefined): number | null {
    if (!slice || slice.limit === null || slice.limit <= 0) {
        return null;
    }
    return Math.min(100, Math.round((slice.used / slice.limit) * 100));
}

/** "62 / 75" ya da sınırsızda yalnız "142". */
export function quotaLabel(slice: QuotaSlice): string {
    if (slice.limit === null) {
        return `${slice.used}`;
    }
    return `${slice.used} / ${slice.limit}`;
}

/** Bayt → "184 MB", "1 GB" (tr-TR, tek ondalık en fazla). */
export function formatBytesTr(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes < 0) {
        return '—';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes / 1024;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit += 1;
    }
    const text = new Intl.NumberFormat('tr-TR', {
        maximumFractionDigits: value >= 100 ? 0 : 1,
    }).format(value);
    return `${text} ${units[unit]}`;
}

/**
 * Sunucu ISO tarihi → "12 Mart 2026". Geçersiz/boş girişte "—"; asla
 * uydurma tarih üretilmez.
 */
export function formatDateTr(iso: string | null | undefined): string {
    if (iso === null || iso === undefined) {
        return '—';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }
    return new Intl.DateTimeFormat('tr-TR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(date);
}

/** Kuruş → "1.290 ₺" (tam lira, tr-TR). */
export function formatWholeTl(priceKurus: number): string {
    const tl = priceKurus / 100;
    return `${new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 0 }).format(tl)} ₺`;
}

/** Yıllık tutar → "ayda 107,50 ₺" karşılığı. */
export function formatMonthlyEquiv(yearlyKurus: number): string {
    const perMonth = yearlyKurus / 100 / 12;
    return `${new Intl.NumberFormat('tr-TR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(perMonth)} ₺`;
}

/** Katalog slug'ından paket adı: "plus-yearly" → "Plus". Bilinmeyende ham ad. */
export function planDisplayName(
    plan: string | null,
    tr: Record<string, string>,
): string {
    if (plan !== null && plan in tr) {
        return tr[plan];
    }
    return plan ?? '—';
}

/** "monthly" → "Aylık", diğer her şey → "Yıllık". */
export function cycleTr(cycle: string | null | undefined): string {
    return cycle === 'monthly' ? 'Aylık' : 'Yıllık';
}

/** Katalogdan slug eşleşmesi (`plus-yearly` gibi). */
export function planEntryFor(
    plans: PlanEntry[],
    pkg: string,
    cycle: string,
): PlanEntry | null {
    return plans.find((p) => p.slug === `${pkg}-${cycle}`) ?? null;
}

/**
 * Faz 10.4 yaşam döngüsü sözleşmesi — Inertia `subscription/index` prop'ları.
 * Backend `status`, `cancellation_scheduled`, `pending_change` ekler; eski
 * prop'lar değişmez. `null` = bilinmiyor, asla uydurma değer üretilmez.
 */
export type LifecycleStatus =
    | 'no_subscription'
    | 'legacy'
    | 'active'
    | 'cancellation_scheduled'
    | 'expired';

export type PendingChange = {
    kind: string;
    target_plan_slug: string;
    effective_at: string | null;
    status: string;
    price_kurus: number;
};

export type UpgradeServerPreview = {
    type: 'upgrade';
    current_plan_slug: string;
    target_plan_slug: string;
    price_kurus: number;
    price_tl: string;
    immediate: boolean;
    remaining_not_carried: boolean;
    no_real_charge: boolean;
    current_ends_at: string | null;
};

export type DowngradePreviewDetail = {
    target_plan: string;
    target_plan_slug: string;
    effective_at: string | null;
    current_plan: string | null;
    lost_features: string[];
    new_limits: Record<string, number | null>;
    usage: Record<string, number>;
    over_quota: Record<string, boolean>;
    public_notes: string[];
};

export type DowngradeServerPreview = {
    type: 'downgrade' | 'cycle';
    preview: DowngradePreviewDetail;
    no_real_charge: boolean;
};

export type LifecycleServerPreview =
    | UpgradeServerPreview
    | DowngradeServerPreview;

export const LIFECYCLE_STATUS_TR: Record<LifecycleStatus, string> = {
    no_subscription: 'Abonelik yok',
    legacy: 'Mevcut kullanım korunuyor',
    active: 'Aktif',
    cancellation_scheduled: 'Dönem sonunda bitecek',
    expired: 'Süresi dolmuş',
};

/** Paket ticari sırası: standard (0) < plus (1) < premium (2). */
export function planRank(plan: string | null | undefined): number {
    if (plan === 'plus') {
        return 1;
    }
    if (plan === 'premium') {
        return 2;
    }
    return 0;
}

const FEATURE_TR_FALLBACK: Record<string, string> = {
    products_limit: 'Ürün limiti',
    categories_limit: 'Kategori limiti',
    allowed_themes: 'Kullanılabilir temalar',
    pages_enabled: 'Tanıtım sayfaları',
    pages_limit: 'Sayfa limiti',
    custom_fonts: 'Özel yazı tipleri',
    advanced_colors: 'Gelişmiş renkler',
    custom_theme_builder: 'Kendi temanı oluşturma',
    remove_branding: 'Marka ibaresini kaldırma',
    storage_limit_bytes: 'Görsel depolama',
    priority_support: 'Öncelikli destek',
};

/** Sunucu `lost_features` anahtarı → Türkçe ad. Bilinmeyende ham anahtar. */
export function featureTr(key: string): string {
    return FEATURE_TR_FALLBACK[key] ?? key;
}

/** Kalan süre taşınmaz uyarısı — yükseltme onayı öncesi zorunlu metin. */
export const REMAINING_NOT_CARRIED_NOTE =
    'Yükseltme hemen başlar; kalan süreniz yeni döneme eklenmez.';

/** Dönem sonu uyarısı — düşürme/periyot değişikliği onayı öncesi zorunlu metin. */
export const PERIOD_END_NOTE =
    'Değişiklik dönem sonunda yürürlüğe girer; o tarihe kadar mevcut haklarınız aynen sürer.';

/** Her ücretli işlemde gösterilen dürüst simülasyon notu. */
export const SIMULATION_CHARGE_NOTE = 'Gerçek ödeme alınmaz (simülasyon).';
