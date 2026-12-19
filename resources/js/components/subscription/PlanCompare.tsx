import { useState } from 'react';
import { Check } from 'lucide-react';

import { SectionCard } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    COMPARE_GROUPS_KEYS,
    PACKAGE_AUDIENCE_KEY,
    PACKAGE_BULLETS_KEYS,
    PACKAGE_KEY,
    resolveCompareValue,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import { formatNumber, formatPrice } from '@/lib/i18n/format';
import { useTranslation } from '@/lib/i18n/use-translation';
import { planEntryFor, type PlanEntry } from '@/types/subscription';

export const PACKAGES: PackageKey[] = ['standard', 'plus', 'premium'];

type PlanCompareProps = {
    plans: PlanEntry[];
    currentPlanSlug: string | null;
    pkg: PackageKey;
    billing: BillingCycle;
    onChange: (pkg: PackageKey, billing: BillingCycle) => void;
};

export function PlanCompare({
    plans,
    currentPlanSlug,
    pkg,
    billing,
    onChange,
}: PlanCompareProps) {
    const { t, locale } = useTranslation('subscription');
    const [compareOpen, setCompareOpen] = useState(false);

    const savings = plans
        .map((p) => p.yearly_savings_percent)
        .filter((v): v is number => typeof v === 'number');

    return (
        <SectionCard
            title={t('compare.title', {
                defaultValue: 'Paketleri karşılaştır',
            })}
            description={t('compare.description', {
                defaultValue:
                    'Fiyatlar katalogdan gelir; seçim yalnızca önizleme içindir, bu ekranda değişiklik yapılmaz.',
            })}
        >
            <fieldset>
                <legend className="mv-eyebrow">
                    {t('compare.period', { defaultValue: 'Periyot' })}
                </legend>
                <div
                    role="radiogroup"
                    aria-label={t('compare.billing_label', {
                        defaultValue: 'Ödeme periyodu',
                    })}
                    className="mt-2 inline-flex rounded-full border border-border bg-muted p-1"
                >
                    {(
                        [
                            { value: 'monthly', labelKey: 'monthly' },
                            { value: 'yearly', labelKey: 'yearly' },
                        ] as const
                    ).map((opt) => {
                        const checked = billing === opt.value;
                        return (
                            <label
                                key={opt.value}
                                className={`mv-sub-toggle inline-flex min-h-[44px] min-w-[120px] cursor-pointer items-center justify-center rounded-full px-5 text-sm font-semibold transition-colors duration-200 ${
                                    checked
                                        ? 'bg-brand-lime text-brand-forest shadow-[0_2px_8px_rgb(24_37_28/0.12)]'
                                        : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="plan-compare-billing"
                                    value={opt.value}
                                    checked={checked}
                                    onChange={() => onChange(pkg, opt.value)}
                                    className="sr-only"
                                />
                                {t(opt.labelKey, {
                                    defaultValue:
                                        opt.value === 'monthly'
                                            ? 'Aylık'
                                            : 'Yıllık',
                                })}
                            </label>
                        );
                    })}
                </div>
                {billing === 'yearly' && savings.length > 0 ? (
                    <p className="mv-field-hint mt-2">
                        {t('savings_range', {
                            min: Math.min(...savings),
                            max: Math.max(...savings),
                            defaultValue: `Yıllıkta %${Math.min(...savings)}–%${Math.max(...savings)} avantajla peşin ödeme.`,
                        })}
                    </p>
                ) : null}
            </fieldset>

            <fieldset className="mt-5">
                <legend className="mv-eyebrow">
                    {t('compare.package_legend', {
                        defaultValue: 'Paket seçin',
                    })}
                </legend>
                <div className="mt-3 grid gap-3 lg:grid-cols-3">
                    {PACKAGES.map((key) => {
                        const checked = pkg === key;
                        const entry = planEntryFor(plans, key, billing);
                        const isCurrent =
                            entry !== null &&
                            currentPlanSlug !== null &&
                            entry.slug === currentPlanSlug;
                        return (
                            <label
                                key={key}
                                className={`mv-sub-card relative flex cursor-pointer flex-col rounded-[16px] border bg-card p-5 text-left transition-all duration-200 ${
                                    checked
                                        ? 'border-brand-forest shadow-[0_2px_8px_rgb(24_37_28/0.10)] ring-2 ring-brand-lime'
                                        : 'border-border shadow-[0_2px_8px_rgb(24_37_28/0.06)] hover:border-ring/60'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="plan-compare-package"
                                    value={key}
                                    checked={checked}
                                    onChange={() => onChange(key, billing)}
                                    className="peer sr-only"
                                />
                                <span className="flex flex-wrap items-center gap-2">
                                    <span className="font-brand-display text-lg font-bold">
                                        {t(PACKAGE_KEY[key], {
                                            defaultValue:
                                                key === 'standard'
                                                    ? 'Standart'
                                                    : key === 'plus'
                                                      ? 'Plus'
                                                      : 'Premium',
                                        })}
                                    </span>
                                    {key === 'plus' ? (
                                        <Badge>
                                            {t('compare.recommended', {
                                                defaultValue: 'Önerilen',
                                            })}
                                        </Badge>
                                    ) : null}
                                    {isCurrent ? (
                                        <Badge variant="secondary">
                                            {t('compare.current_package', {
                                                defaultValue:
                                                    'Mevcut paketiniz',
                                            })}
                                        </Badge>
                                    ) : null}
                                    {checked && !isCurrent ? (
                                        <Badge variant="outline">
                                            <Check aria-hidden="true" />
                                            {t('compare.selected', {
                                                defaultValue: 'Seçili',
                                            })}
                                        </Badge>
                                    ) : null}
                                </span>
                                <span className="mt-1 text-[13px] leading-relaxed text-muted-foreground">
                                    {t(PACKAGE_AUDIENCE_KEY[key], {
                                        defaultValue: key,
                                    })}
                                </span>
                                <span
                                    className="mv-price mv-sub-price mt-3 text-2xl font-extrabold tracking-tight"
                                    aria-live="polite"
                                >
                                    {entry
                                        ? formatPrice(
                                              locale,
                                              entry.price_kurus / 100,
                                          )
                                        : '—'}
                                    <span className="ml-1 align-middle text-sm font-semibold text-muted-foreground">
                                        {billing === 'monthly'
                                            ? t('per_month', {
                                                  defaultValue: '/ay',
                                              })
                                            : t('per_year', {
                                                  defaultValue: '/yıl',
                                              })}
                                    </span>
                                </span>
                                <span className="mv-field-hint mt-1">
                                    {entry ? (
                                        billing === 'yearly' ? (
                                            <>
                                                {t('yearly_prepaid', {
                                                    amount: formatNumber(
                                                        locale,
                                                        entry.price_kurus /
                                                            100 /
                                                            12,
                                                        {
                                                            minimumFractionDigits: 2,
                                                            maximumFractionDigits: 2,
                                                        },
                                                    ),
                                                    defaultValue: `Yıllık peşin · ayda ${entry.price_kurus} · avantajlı`,
                                                })}
                                                {entry.yearly_savings_percent !==
                                                null ? (
                                                    <>
                                                        {' '}
                                                        {t('advantage', {
                                                            percent:
                                                                entry.yearly_savings_percent,
                                                            defaultValue: `· %${entry.yearly_savings_percent} avantajlı`,
                                                        })}
                                                    </>
                                                ) : null}
                                            </>
                                        ) : (
                                            t('monthly_payment', {
                                                defaultValue:
                                                    'Aylık ödeme · KDV dahil',
                                            })
                                        )
                                    ) : (
                                        t('no_price', {
                                            defaultValue: 'Fiyat bilgisi yok',
                                        })
                                    )}
                                </span>
                                <span className="mt-3 border-t border-border pt-3">
                                    <ul className="flex flex-col gap-1.5 text-[13px] leading-relaxed">
                                        {PACKAGE_BULLETS_KEYS[key].map(
                                            (bulletKey) => (
                                                <li
                                                    key={bulletKey}
                                                    className="flex items-start gap-2"
                                                >
                                                    <Check
                                                        className="mt-0.5 size-4 shrink-0 text-brand-success"
                                                        aria-hidden="true"
                                                    />
                                                    {t(bulletKey, {
                                                        defaultValue: bulletKey,
                                                    })}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </span>
                            </label>
                        );
                    })}
                </div>
            </fieldset>

            <Collapsible
                open={compareOpen}
                onOpenChange={setCompareOpen}
                className="mt-5"
            >
                <CollapsibleTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        aria-expanded={compareOpen}
                        className="min-h-[44px] w-fit"
                    >
                        {t('compare.compare_all', {
                            defaultValue: 'Tüm özellikleri karşılaştır',
                        })}
                    </Button>
                </CollapsibleTrigger>
                <CollapsibleContent className="mv-sub-compare">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label={t('compare.region', {
                            defaultValue:
                                'Paket karşılaştırma tablosu — yatay kaydırılabilir',
                        })}
                        className="mt-3 overflow-x-auto rounded-[12px] border border-border"
                    >
                        <table className="w-full min-w-[560px] border-collapse text-sm">
                            <caption className="sr-only">
                                {t('compare.caption', {
                                    defaultValue:
                                        'Standart, Plus ve Premium paket karşılaştırması',
                                })}
                            </caption>
                            <thead>
                                <tr className="border-b border-border bg-muted">
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-left font-semibold"
                                    >
                                        <span className="sr-only">
                                            {t('compare.feature_col', {
                                                defaultValue: 'Özellik',
                                            })}
                                        </span>
                                    </th>
                                    {PACKAGES.map((p) => (
                                        <th
                                            key={p}
                                            scope="col"
                                            className="px-3 py-2.5 text-center font-brand-display font-bold"
                                        >
                                            {t(PACKAGE_KEY[p], {
                                                defaultValue: p,
                                            })}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            {COMPARE_GROUPS_KEYS.map((g) => (
                                <tbody key={g.groupKey}>
                                    <tr className="bg-muted/60">
                                        <th
                                            scope="rowgroup"
                                            colSpan={4}
                                            className="px-3 py-2 text-left text-xs font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            {t(g.groupKey, {
                                                defaultValue: g.groupKey,
                                            })}
                                        </th>
                                    </tr>
                                    {g.rows.map((row) => (
                                        <tr
                                            key={row.labelKey}
                                            className="border-t border-border"
                                        >
                                            <th
                                                scope="row"
                                                className="px-3 py-2 text-left font-medium"
                                            >
                                                {t(row.labelKey, {
                                                    defaultValue: row.labelKey,
                                                })}
                                            </th>
                                            {row.values.map((v, i) => (
                                                <td
                                                    key={`${row.labelKey}-${i}`}
                                                    className="px-3 py-2 text-center tabular-nums"
                                                >
                                                    {resolveCompareValue(t, v)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            ))}
                        </table>
                    </div>
                </CollapsibleContent>
            </Collapsible>
        </SectionCard>
    );
}
