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
    COMPARE_GROUPS,
    PACKAGE_AUDIENCE,
    PACKAGE_BULLETS,
    PACKAGE_TR,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import {
    formatMonthlyEquiv,
    formatWholeTl,
    planEntryFor,
    type PlanEntry,
} from '@/types/subscription';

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
    const [compareOpen, setCompareOpen] = useState(false);

    const savings = plans
        .map((p) => p.yearly_savings_percent)
        .filter((v): v is number => typeof v === 'number');

    return (
        <SectionCard
            title="Paketleri karşılaştır"
            description="Fiyatlar katalogdan gelir; seçim yalnızca önizleme içindir, bu ekranda değişiklik yapılmaz."
        >
            <fieldset>
                <legend className="mv-eyebrow">Periyot</legend>
                <div
                    role="radiogroup"
                    aria-label="Ödeme periyodu"
                    className="mt-2 inline-flex rounded-full border border-border bg-muted p-1"
                >
                    {(
                        [
                            { value: 'monthly', label: 'Aylık' },
                            { value: 'yearly', label: 'Yıllık' },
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
                                {opt.label}
                            </label>
                        );
                    })}
                </div>
                {billing === 'yearly' && savings.length > 0 ? (
                    <p className="mv-field-hint mt-2">
                        Yıllıkta %{Math.min(...savings)}–%
                        {Math.max(...savings)} avantajla peşin ödeme.
                    </p>
                ) : null}
            </fieldset>

            <fieldset className="mt-5">
                <legend className="mv-eyebrow">Paket seçin</legend>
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
                                        {PACKAGE_TR[key]}
                                    </span>
                                    {key === 'plus' ? (
                                        <Badge>Önerilen</Badge>
                                    ) : null}
                                    {isCurrent ? (
                                        <Badge variant="secondary">
                                            Mevcut paketiniz
                                        </Badge>
                                    ) : null}
                                    {checked && !isCurrent ? (
                                        <Badge variant="outline">
                                            <Check aria-hidden="true" />
                                            Seçili
                                        </Badge>
                                    ) : null}
                                </span>
                                <span className="mt-1 text-[13px] leading-relaxed text-muted-foreground">
                                    {PACKAGE_AUDIENCE[key]}
                                </span>
                                <span
                                    className="mv-price mv-sub-price mt-3 text-2xl font-extrabold tracking-tight"
                                    aria-live="polite"
                                >
                                    {entry
                                        ? formatWholeTl(entry.price_kurus)
                                        : '—'}
                                    <span className="ml-1 align-middle text-sm font-semibold text-muted-foreground">
                                        {billing === 'monthly' ? '/ay' : '/yıl'}
                                    </span>
                                </span>
                                <span className="mv-field-hint mt-1">
                                    {entry ? (
                                        billing === 'yearly' ? (
                                            <>
                                                Yıllık peşin · ayda{' '}
                                                {formatMonthlyEquiv(
                                                    entry.price_kurus,
                                                )}
                                                {entry.yearly_savings_percent !==
                                                null ? (
                                                    <>
                                                        {' '}
                                                        · %
                                                        {
                                                            entry.yearly_savings_percent
                                                        }{' '}
                                                        avantajlı
                                                    </>
                                                ) : null}
                                            </>
                                        ) : (
                                            'Aylık ödeme · KDV dahil'
                                        )
                                    ) : (
                                        'Fiyat bilgisi yok'
                                    )}
                                </span>
                                <span className="mt-3 border-t border-border pt-3">
                                    <ul className="flex flex-col gap-1.5 text-[13px] leading-relaxed">
                                        {PACKAGE_BULLETS[key].map((line) => (
                                            <li
                                                key={line}
                                                className="flex items-start gap-2"
                                            >
                                                <Check
                                                    className="mt-0.5 size-4 shrink-0 text-brand-success"
                                                    aria-hidden="true"
                                                />
                                                {line}
                                            </li>
                                        ))}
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
                        Tüm özellikleri karşılaştır
                    </Button>
                </CollapsibleTrigger>
                <CollapsibleContent className="mv-sub-compare">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Paket karşılaştırma tablosu — yatay kaydırılabilir"
                        className="mt-3 overflow-x-auto rounded-[12px] border border-border"
                    >
                        <table className="w-full min-w-[560px] border-collapse text-sm">
                            <caption className="sr-only">
                                Standart, Plus ve Premium paket karşılaştırması
                            </caption>
                            <thead>
                                <tr className="border-b border-border bg-muted">
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-left font-semibold"
                                    >
                                        <span className="sr-only">Özellik</span>
                                    </th>
                                    {PACKAGES.map((p) => (
                                        <th
                                            key={p}
                                            scope="col"
                                            className="px-3 py-2.5 text-center font-brand-display font-bold"
                                        >
                                            {PACKAGE_TR[p]}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            {COMPARE_GROUPS.map((g) => (
                                <tbody key={g.group}>
                                    <tr className="bg-muted/60">
                                        <th
                                            scope="rowgroup"
                                            colSpan={4}
                                            className="px-3 py-2 text-left text-xs font-bold tracking-wide text-muted-foreground uppercase"
                                        >
                                            {g.group}
                                        </th>
                                    </tr>
                                    {g.rows.map((row) => (
                                        <tr
                                            key={row.label}
                                            className="border-t border-border"
                                        >
                                            <th
                                                scope="row"
                                                className="px-3 py-2 text-left font-medium"
                                            >
                                                {row.label}
                                            </th>
                                            {row.values.map((v, i) => (
                                                <td
                                                    key={`${row.label}-${i}`}
                                                    className="px-3 py-2 text-center tabular-nums"
                                                >
                                                    {v}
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
