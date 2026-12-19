/**
 * Paylaşımlı `locale` prop'una bağlı, yalnızca-görüntüleme Intl
 * yardımcıları (Phase 01 i18n bridge).
 *
 * KAPSAM NOTU: yalnızca görüntüleme. TRY korunur, dönüşüm YOK;
 * ayrıştırma/doğrulama mantığı YOK. Mevcut `lib/format.ts`
 * (`formatPriceTr`) ve `types/subscription.ts` biçimleyicileri
 * olduğu gibi durur (çıkarma bandı benimser).
 */

import type { AppLocale } from '@/types/i18n';

const LOCALE_TAG: Record<AppLocale, string> = {
    tr: 'tr-TR',
    en: 'en-GB',
};

export function intlTag(locale: AppLocale): string {
    return LOCALE_TAG[locale];
}

/** Sunucu ISO tarihi → yerelleştirilmiş tarih (geçersizde "—"). */
export function formatDate(
    locale: AppLocale,
    iso: string | null | undefined,
    options?: Intl.DateTimeFormatOptions,
): string {
    if (iso === null || iso === undefined) {
        return '—';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }
    return new Intl.DateTimeFormat(intlTag(locale), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        ...options,
    }).format(date);
}

/** Sayı → yerelleştirilmiş grup/basmaç (`1.234,5` / `1,234.5`). */
export function formatNumber(
    locale: AppLocale,
    value: number,
    options?: Intl.NumberFormatOptions,
): string {
    if (!Number.isFinite(value)) {
        return '—';
    }
    return new Intl.NumberFormat(intlTag(locale), options).format(value);
}

/**
 * Tutar (lira biriminde sayı) → yalnızca-görüntüleme para metni.
 * Para birimi her zaman TRY'dir; kur çevrimi yapılmaz.
 */
export function formatPrice(
    locale: AppLocale,
    amountTl: number,
    options?: Intl.NumberFormatOptions,
): string {
    if (!Number.isFinite(amountTl)) {
        return '—';
    }
    return new Intl.NumberFormat(intlTag(locale), {
        style: 'currency',
        currency: 'TRY',
        ...options,
    }).format(amountTl);
}
