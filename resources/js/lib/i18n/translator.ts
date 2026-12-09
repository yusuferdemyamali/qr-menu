/**
 * Saf, çerçevesiz çeviri çekirdeği (Phase 01 i18n bridge).
 *
 * - Bağımlılık yok: React/Inertia içermez, node ile de test edilebilir.
 * - Laravel tarzı yer tutucular: `:name`, `:Name` (ilk harf büyük),
 *   `:NAME` (tamamı büyük).
 * - Çoğul: 2 biçimli en/tr kuralı (`count === 1 ? tekil : çoğul`).
 * - Güvenli geri dönüş: birincil sözlük → yedek dil sözlüğü →
 *   `defaultValue` → ham anahtar. Ham anahtar yalnızca geliştirmede
 *   `console.warn` ile bildirilir; üretimde sessizdir.
 */

import type {
    AppLocale,
    TranslationMap,
    TranslationParams,
} from '@/types/i18n';

export type { AppLocale, TranslationMap, TranslationParams };

/** Çoğul biçim seçimi: en ve tr için 2 biçim yeterlidir. */
export function pickPluralForm(
    locale: AppLocale,
    count: number,
): 'one' | 'other' {
    void locale;
    return count === 1 ? 'one' : 'other';
}

function applyCase(variant: string, value: string): string {
    if (variant === variant.toUpperCase() && /[A-Z]/.test(variant)) {
        return value.toUpperCase();
    }
    const first = variant.charAt(0);
    if (first === first.toUpperCase() && /[A-Z]/i.test(first)) {
        return value.charAt(0).toUpperCase() + value.slice(1);
    }
    return value;
}

/** `:name` / `:Name` / `:NAME` yer tutucularını doldurur. */
export function interpolate(
    template: string,
    params: TranslationParams = {},
): string {
    return template.replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (match, name) => {
        const key = String(name);
        const lookup = key.toLowerCase();
        const entry = Object.entries(params).find(
            ([k]) => k.toLowerCase() === lookup,
        );
        if (!entry) {
            return match;
        }
        return applyCase(key, String(entry[1]));
    });
}

function lookupKey(
    dict: TranslationMap | undefined,
    namespace: string,
    key: string,
): string | undefined {
    return dict?.[namespace]?.[key];
}

function isProduction(): boolean {
    const metaEnv = (
        import.meta as unknown as {
            env?: { DEV?: boolean; MODE?: string; PROD?: boolean };
        }
    ).env;
    if (metaEnv) {
        if (metaEnv.PROD === true || metaEnv.MODE === 'production') {
            return true;
        }
        if (metaEnv.DEV === false) {
            return true;
        }
        return false;
    }
    const nodeEnv = (
        globalThis as unknown as {
            process?: { env?: Record<string, string | undefined> };
        }
    ).process?.env?.NODE_ENV;
    return nodeEnv === 'production';
}

function warnOnce(seen: Set<string>, message: string): void {
    if (seen.has(message) || isProduction()) {
        return;
    }
    seen.add(message);
    console.warn(message);
}

export type TranslatorOptions = {
    /** Bulunamayan anahtar için UI dostu yedek metin (önerilir). */
    defaultValue?: string;
};

export type Translator = {
    readonly locale: AppLocale;
    /** `t('menu.title')` ya da ad-alanı bağlıysa `t('title')`. */
    t: (key: string, params?: TranslationParams & TranslatorOptions) => string;
    /**
     * 2 biçimli çoğul: sözlükte `anahtar` boru (`|`) ile
     * `tekil|çoğul` biçiminde tutulur; yoksa `_one`/`_other`
     * sonekli anahtarlara bakılır.
     */
    tChoice: (
        key: string,
        count: number,
        params?: TranslationParams & TranslatorOptions,
    ) => string;
};

/**
 * `createTranslator(locale, translations, fallback)` — `fallback`
 * yalnızca yedek dil sözlüğüdür (örn. tr birincilse en yedeği).
 */
export function createTranslator(
    locale: AppLocale,
    translations: TranslationMap | undefined,
    fallback: TranslationMap | undefined,
): Translator {
    const seen = new Set<string>();

    function resolve(
        namespace: string,
        key: string,
    ): { text: string; found: boolean } {
        const primary = lookupKey(translations, namespace, key);
        if (primary !== undefined) {
            return { text: primary, found: true };
        }
        const secondary = lookupKey(fallback, namespace, key);
        if (secondary !== undefined) {
            return { text: secondary, found: true };
        }
        return { text: '', found: false };
    }

    function missing(
        fullKey: string,
        defaultValue: string | undefined,
    ): string {
        warnOnce(
            seen,
            `[i18n] missing translation: "${fullKey}" (locale: ${locale})`,
        );
        // Ham `namespace.key` UI'da gösterilmez: önce bilinçli yedek,
        // yoksa noktalı yolu değil son bölümü göster.
        if (defaultValue !== undefined) {
            return defaultValue;
        }
        const last = fullKey.split('.').pop() ?? fullKey;
        return last;
    }

    function splitKey(key: string): [string, string] {
        const dot = key.indexOf('.');
        if (dot === -1) {
            return ['', key];
        }
        return [key.slice(0, dot), key.slice(dot + 1)];
    }

    function t(
        key: string,
        params: TranslationParams & TranslatorOptions = {},
    ): string {
        const { defaultValue, ...values } = params;
        const [namespace, sub] = splitKey(key);
        const hit = resolve(namespace, sub);
        if (!hit.found) {
            return missing(key, defaultValue);
        }
        return interpolate(hit.text, values);
    }

    function tChoice(
        key: string,
        count: number,
        params: TranslationParams & TranslatorOptions = {},
    ): string {
        const { defaultValue, ...values } = params;
        const [namespace, sub] = splitKey(key);
        const withCount: TranslationParams = { count, ...values };

        const piped = resolve(namespace, sub);
        if (piped.found && piped.text.includes('|')) {
            const [one, other] = piped.text.split('|');
            const form =
                pickPluralForm(locale, count) === 'one' ? one : (other ?? one);
            return interpolate(form, withCount);
        }

        const suffix = pickPluralForm(locale, count);
        const suffixed = resolve(namespace, `${sub}_${suffix}`);
        if (suffixed.found) {
            return interpolate(suffixed.text, withCount);
        }
        if (piped.found) {
            return interpolate(piped.text, withCount);
        }
        return missing(key, defaultValue);
    }

    return { locale, t, tChoice };
}
