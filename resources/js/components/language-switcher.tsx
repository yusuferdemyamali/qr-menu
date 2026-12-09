/**
 * Kompakt dil değiştirici (Phase 01 i18n bridge).
 *
 * - Aynı sayfada kalır: göreli URL'ye Inertia POST, `preserveState` +
 *   `preserveScroll`; tenant'lar arası gezinme YOK (göreli yol aynı
 *   host'ta kalır).
 * - Erişilebilir: `role="group"` + `aria-label`, `aria-pressed`,
 *   yerel düğmeler (klavye ile çalışır), işlem sırasında `disabled`.
 * - Tasarım sistemine uyar: mevcut `Button` varyantları + `cn`.
 *
 * UÇ NOKTA SÖZLEŞMESİ (backend bandına açık soru): POST gövdesi
 * `{ locale: 'tr' | 'en' }`, cookie'yi backend yazar
 * (`menuvilla_locale`), yanıt sonrası Inertia paylaşımlı prop'ları
 * (`locale`, `translations`) tazeler. Yol varsayılanı `/locale`;
 * backend farklı bir yol seçerse tek sabit güncellenir.
 */

import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { useTranslation } from '@/lib/i18n/use-translation';
import type { AppLocale } from '@/types/i18n';

/** Backend dil değiştirme ucu — backend bandıyla netleştirilecek. */
export const LOCALE_ENDPOINT = '/locale';

const LABEL: Record<AppLocale, string> = {
    tr: 'Türkçe',
    en: 'English',
};

const SHORT: Record<AppLocale, string> = {
    tr: 'TR',
    en: 'EN',
};

export default function LanguageSwitcher({
    className,
    available,
}: {
    className?: string;
    /** Belirtilmezse paylaşımlı `availableLocales` kullanılır. */
    available?: AppLocale[];
}) {
    const page = usePage();
    const props = page.props as unknown as {
        locale?: unknown;
        availableLocales?: unknown;
    };
    const locale: AppLocale = props.locale === 'tr' ? 'tr' : 'en';
    const locales: AppLocale[] = Array.isArray(props.availableLocales)
        ? (props.availableLocales.filter(
              (l): l is AppLocale => l === 'tr' || l === 'en',
          ) as AppLocale[])
        : (available ?? (['en', 'tr'] as AppLocale[]));
    const [pending, setPending] = useState<AppLocale | null>(null);
    const { t } = useTranslation('ui');

    if (locales.length < 2) {
        return null;
    }

    const switchTo = (next: AppLocale): void => {
        if (next === locale || pending !== null) {
            return;
        }
        setPending(next);
        router.post(
            LOCALE_ENDPOINT,
            { locale: next },
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setPending(null),
            },
        );
    };

    return (
        <div
            role="group"
            aria-label={t('language_switcher', {
                defaultValue: 'Dil / Language',
            })}
            className={cn(
                'inline-flex items-center gap-1 rounded-[12px] border border-border bg-card p-1',
                className,
            )}
        >
            <Languages
                className="ms-1 size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            {locales.map((code) => {
                const active = code === locale;
                const busy = pending === code;
                return (
                    <Button
                        key={code}
                        type="button"
                        variant={active ? 'default' : 'ghost'}
                        size="sm"
                        aria-pressed={active}
                        aria-label={LABEL[code]}
                        title={LABEL[code]}
                        disabled={pending !== null}
                        onClick={() => switchTo(code)}
                        className={cn(
                            'min-h-[32px] px-2.5 text-xs font-semibold',
                            busy && 'opacity-60',
                        )}
                    >
                        {SHORT[code]}
                    </Button>
                );
            })}
        </div>
    );
}
