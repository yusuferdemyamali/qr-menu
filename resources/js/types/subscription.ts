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

export type ResourceQuota = {
    products: QuotaSlice;
    categories: QuotaSlice;
};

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

/** Kota dolmuş mu? Sınırsız (`null`) asla dolmaz. */
export function isQuotaFull(slice: QuotaSlice | undefined): boolean {
    if (!slice || slice.limit === null) {
        return false;
    }
    return slice.used >= slice.limit;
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
