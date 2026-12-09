/**
 * Faz 11 (i18n) frontend sözleşme tipleri — Phase 01 bridge.
 *
 * Backend bandı (HandleInertiaRequests) bu üç paylaşımlı prop'u ekler:
 * `locale`, `availableLocales`, `translations`. Henüz eklenene kadar
 * hepsi opsiyoneldir; hook ve translator eksik/boş sözlüğü zararsız
 * karşılar (mevcut davranış korunur, sahte çeviri üretilmez).
 */

/** Desteklenen uygulama dilleri. Yeni dil eklenirse backend + burası birlikte güncellenir. */
export type AppLocale = 'en' | 'tr';

/** Backend'in paylaştığı dil listesi (sıralama görünüm sırasıdır). */
export type AvailableLocales = AppLocale[];

/**
 * Ad-alanı → (anahtar → metin) sözlüğü; rota başına kapsamlıdır
 * (bazı sayfalarda boş nesne olabilir — normaldir).
 */
export type TranslationMap = Record<string, Record<string, string>>;

/** `t('namespace.key', params?)` imzasındaki yer tutucu değerleri. */
export type TranslationParams = Record<string, string | number>;

/** Dil değiştirme POST gövdesi (cookie'yi backend yazar). */
export type LocaleSwitchPayload = {
    locale: AppLocale;
};
