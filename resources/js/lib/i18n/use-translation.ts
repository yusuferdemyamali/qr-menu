/**
 * Inertia paylaşımlı props'larından dile erişen hook (Phase 01 i18n bridge).
 *
 * Backend `locale`, `availableLocales`, `translations` paylaşana kadar
 * (ya da rota sözlüğü boşken) zararsız varsayılanlarla çalışır:
 * `en` + boş sözlük. Hiçbir zaman sahte çeviri üretilmez.
 *
 * Kullanım:
 * ```tsx
 * const { t, tChoice, locale } = useTranslation('menu');
 * t('title');                    // menu.title
 * tChoice('product_count', 5);    // menu.product_count
 *
 * const { t } = useTranslation(); // ad-alanısız
 * t('menu.title', { name: 'Ada' });
 * ```
 */

import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';

import { createTranslator, type Translator } from '@/lib/i18n/translator';
import type {
    AppLocale,
    AvailableLocales,
    TranslationMap,
    TranslationParams,
} from '@/types/i18n';

const DEFAULT_LOCALE: AppLocale = 'en';
const DEFAULT_AVAILABLE: AvailableLocales = ['en', 'tr'];

function isLocale(value: unknown): value is AppLocale {
    return value === 'tr' || value === 'en';
}

export type UseTranslation = Translator & {
    readonly availableLocales: AvailableLocales;
    readonly hasDictionary: boolean;
};

export function useTranslation(namespace?: string): UseTranslation {
    const props = usePage().props as unknown as {
        locale?: unknown;
        availableLocales?: unknown;
        translations?: unknown;
    };

    return useMemo<UseTranslation>(() => {
        const locale: AppLocale = isLocale(props.locale)
            ? props.locale
            : DEFAULT_LOCALE;
        const availableLocales: AvailableLocales = Array.isArray(
            props.availableLocales,
        )
            ? (props.availableLocales.filter(isLocale) as AvailableLocales)
            : DEFAULT_AVAILABLE;
        const translations: TranslationMap =
            typeof props.translations === 'object' &&
            props.translations !== null
                ? (props.translations as TranslationMap)
                : {};

        // Yedek sözlük backend'den gelmiyor; birincil sözlük boşken
        // translator zaten zararsız yedeğe düşer.
        const core = createTranslator(locale, translations, undefined);

        const prefix = namespace ? `${namespace}.` : '';
        const t = (
            key: string,
            params?: TranslationParams & { defaultValue?: string },
        ): string => core.t(`${prefix}${key}`, params);
        const tChoice = (
            key: string,
            count: number,
            params?: TranslationParams & { defaultValue?: string },
        ): string => core.tChoice(`${prefix}${key}`, count, params);

        return {
            locale: core.locale,
            availableLocales,
            hasDictionary: Object.keys(translations).length > 0,
            t,
            tChoice,
        };
    }, [props, namespace]);
}
