import { useCallback, useEffect, useMemo, useState } from 'react';
import type { FormEventHandler } from 'react';
import { ArrowLeft, BadgeCheck, Check } from 'lucide-react';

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
    parsePlanQuery,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';

type PlanEntry = {
    slug: string;
    plan: string;
    cycle: string;
    price_kurus: number;
    price_tl: string;
    yearly_savings_percent: number | null;
};

type SubscriptionPayload = {
    plan: string | null;
    plan_slug: string;
    cycle: string | null;
    starts_at: string | null;
    ends_at: string | null;
    remaining_days: number | null;
};

type StatusResponse = {
    activation_mode: string;
    simulated: boolean;
    active: boolean;
    subscription: SubscriptionPayload | null;
    plans: PlanEntry[];
};

type Phase = 'loading' | 'active' | 'select' | 'confirm' | 'result';

const PACKAGES: PackageKey[] = ['standard', 'plus', 'premium'];

function xsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const parts = document.cookie.split(';');
    for (const part of parts) {
        const [name, ...rest] = part.trim().split('=');
        if (name === 'XSRF-TOKEN') {
            try {
                return decodeURIComponent(rest.join('='));
            } catch {
                return rest.join('=');
            }
        }
    }
    return null;
}

function formatWholeTl(priceKurus: number): string {
    const tl = priceKurus / 100;
    return `${new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 0 }).format(tl)} ₺`;
}

function formatMonthlyEquiv(yearlyKurus: number): string {
    const perMonth = yearlyKurus / 100 / 12;
    return `${new Intl.NumberFormat('tr-TR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(perMonth)} ₺`;
}

function formatDateTr(iso: string | null): string {
    if (iso === null) {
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

function planEntryFor(
    plans: PlanEntry[],
    pkg: PackageKey,
    cycle: BillingCycle,
): PlanEntry | null {
    return plans.find((p) => p.slug === `${pkg}-${cycle}`) ?? null;
}

function cycleTr(cycle: string | null): string {
    return cycle === 'monthly' ? 'Aylık' : 'Yıllık';
}

export function SubscriptionSection() {
    const [phase, setPhase] = useState<Phase>('loading');
    const [status, setStatus] = useState<StatusResponse | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [activated, setActivated] = useState<SubscriptionPayload | null>(
        null,
    );

    const [pkg, setPkg] = useState<PackageKey>('plus');
    const [billing, setBilling] = useState<BillingCycle>('yearly');
    const [compareOpen, setCompareOpen] = useState(false);

    useEffect(() => {
        if (typeof window !== 'undefined') {
            const preset = parsePlanQuery(window.location.search);
            if (preset !== null) {
                setPkg(preset.packageKey);
                setBilling(preset.cycle);
            }
        }
    }, []);

    const fetchStatus = useCallback(async () => {
        setLoadError(null);
        try {
            const response = await fetch('/yonetim/abonelik', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const data = (await response.json()) as StatusResponse;
            setStatus(data);
            setPhase(data.active ? 'active' : 'select');
        } catch {
            setLoadError(
                'Abonelik bilgisi alınamadı. Bağlantınızı kontrol edip tekrar deneyin.',
            );
            setPhase('select');
        }
    }, []);

    useEffect(() => {
        void fetchStatus();
    }, [fetchStatus]);

    const selectedEntry = useMemo(
        () => (status ? planEntryFor(status.plans, pkg, billing) : null),
        [status, pkg, billing],
    );

    const simulated = status?.simulated ?? false;
    const activationOpen =
        (status?.activation_mode ?? 'disabled') === 'simulated';

    const activate: FormEventHandler = (event) => {
        event.preventDefault();
        if (processing || selectedEntry === null) {
            return;
        }
        setProcessing(true);
        setActionError(null);

        const token = xsrfToken();
        fetch('/yonetim/abonelik/ilk-aktivasyon', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(token ? { 'X-XSRF-TOKEN': token } : {}),
            },
            body: JSON.stringify({ plan: selectedEntry.slug }),
        })
            .then(async (response) => {
                const data = (await response.json().catch(() => null)) as {
                    subscription?: SubscriptionPayload;
                    message?: string;
                    errors?: { plan?: string[] };
                } | null;
                if (!response.ok || !data?.subscription) {
                    const message =
                        data?.errors?.plan?.[0] ??
                        data?.message ??
                        'Etkinleştirme tamamlanamadı. Tekrar deneyin.';
                    throw new Error(message);
                }
                setActivated(data.subscription);
                setPhase('result');
                // Sunucudaki güncel durumu sessizce tazele.
                void fetch('/yonetim/abonelik', {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                })
                    .then((r) => (r.ok ? r.json() : null))
                    .then((fresh) => {
                        if (fresh !== null) {
                            setStatus(fresh as StatusResponse);
                        }
                    })
                    .catch(() => undefined);
            })
            .catch((error: unknown) => {
                setActionError(
                    error instanceof Error
                        ? error.message
                        : 'Etkinleştirme tamamlanamadı. Tekrar deneyin.',
                );
            })
            .finally(() => {
                setProcessing(false);
            });
    };

    const continueToPanel = () => {
        void fetchStatus().then(() => {
            if (typeof window !== 'undefined') {
                window.scrollTo({ top: 0, behavior: 'auto' });
            }
        });
    };

    if (phase === 'loading') {
        return (
            <SectionCard
                title="Abonelik"
                description="Paketiniz ve geçerlilik durumunuz yükleniyor."
            >
                <div
                    aria-busy="true"
                    aria-label="Abonelik bilgisi yükleniyor"
                    className="grid gap-3 sm:grid-cols-3"
                >
                    {[0, 1, 2].map((i) => (
                        <div
                            key={i}
                            className="h-44 rounded-[12px] border border-border bg-muted motion-safe:animate-pulse"
                        />
                    ))}
                </div>
            </SectionCard>
        );
    }

    if (phase === 'active' && status?.subscription) {
        const sub = status.subscription;
        const pkgName =
            sub.plan !== null && sub.plan in PACKAGE_TR
                ? PACKAGE_TR[sub.plan as PackageKey]
                : (sub.plan ?? '—');
        return (
            <SectionCard
                title="Abonelik"
                description="Paketiniz ve geçerlilik durumunuz."
                actions={
                    simulated ? (
                        <Badge variant="secondary">Simülasyon</Badge>
                    ) : undefined
                }
            >
                {loadError ? (
                    <p role="alert" className="mb-4 text-sm text-destructive">
                        {loadError}
                    </p>
                ) : null}
                <dl className="mv-sub-enter grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt className="mv-eyebrow">Aktif paket</dt>
                        <dd className="mt-1 text-[15px] font-semibold">
                            {pkgName}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Periyot</dt>
                        <dd className="mt-1 text-[15px] font-medium">
                            {cycleTr(sub.cycle)}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Başlangıç</dt>
                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                            {formatDateTr(sub.starts_at)}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Bitiş</dt>
                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                            {formatDateTr(sub.ends_at)}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Geçerlilik</dt>
                        <dd className="mt-1 inline-flex items-center gap-1.5 text-[15px] font-medium">
                            <Check
                                className="size-4 text-brand-success"
                                aria-hidden="true"
                            />
                            {sub.remaining_days !== null
                                ? `${sub.remaining_days} gün kaldı`
                                : 'Geçerli'}
                        </dd>
                    </div>
                </dl>
                {simulated ? (
                    <p className="mv-field-hint mt-4">
                        Bu bir simülasyondur; gerçek ödeme alınmadı.
                    </p>
                ) : null}
            </SectionCard>
        );
    }

    if (phase === 'result' && activated !== null) {
        const pkgName =
            activated.plan !== null && activated.plan in PACKAGE_TR
                ? PACKAGE_TR[activated.plan as PackageKey]
                : (activated.plan ?? 'Paket');
        const entry = status
            ? (status.plans.find((p) => p.slug === activated.plan_slug) ?? null)
            : null;
        return (
            <SectionCard
                title="Abonelik etkinleştirildi"
                description="Seçtiğiniz paket panelinize tanımlandı."
            >
                <div className="mv-sub-enter flex flex-col gap-4">
                    <p
                        role="status"
                        className="inline-flex items-start gap-2.5 rounded-[12px] border border-border bg-muted px-3.5 py-3 text-[15px] leading-relaxed"
                    >
                        <BadgeCheck
                            className="mt-0.5 size-5 shrink-0 text-brand-success"
                            aria-hidden="true"
                        />
                        <span>
                            <span className="font-bold">
                                {pkgName} aboneliğiniz etkinleştirildi.
                            </span>{' '}
                            Bu bir simülasyondur; gerçek ödeme alınmadı.
                        </span>
                    </p>
                    <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt className="mv-eyebrow">Paket</dt>
                            <dd className="mt-1 text-[15px] font-semibold">
                                {pkgName} ({cycleTr(activated.cycle)})
                            </dd>
                        </div>
                        {entry ? (
                            <div>
                                <dt className="mv-eyebrow">Fiyat</dt>
                                <dd className="mv-price mt-1 text-[15px] font-semibold">
                                    {formatWholeTl(entry.price_kurus)}
                                    {activated.cycle === 'monthly'
                                        ? ' /ay'
                                        : ' /yıl'}{' '}
                                    · KDV dahil
                                </dd>
                            </div>
                        ) : null}
                        <div>
                            <dt className="mv-eyebrow">Başlangıç</dt>
                            <dd className="mt-1 text-[15px] font-medium tabular-nums">
                                {formatDateTr(activated.starts_at)}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">Bitiş</dt>
                            <dd className="mt-1 text-[15px] font-medium tabular-nums">
                                {formatDateTr(activated.ends_at)}
                            </dd>
                        </div>
                    </dl>
                    <div>
                        <Button type="button" onClick={continueToPanel}>
                            Panele devam et
                        </Button>
                    </div>
                </div>
            </SectionCard>
        );
    }

    if (phase === 'confirm' && selectedEntry !== null) {
        return (
            <SectionCard
                title="Seçimi onaylayın"
                description="Etkinleştirmeden önce özeti kontrol edin."
                actions={
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            setActionError(null);
                            setPhase('select');
                        }}
                    >
                        <ArrowLeft aria-hidden="true" />
                        Geri dön
                    </Button>
                }
            >
                <form
                    onSubmit={activate}
                    className="mv-sub-enter flex flex-col gap-4"
                >
                    <dl className="grid gap-x-8 gap-y-4 rounded-[12px] border border-border bg-muted px-4 py-4 sm:grid-cols-2">
                        <div>
                            <dt className="mv-eyebrow">Paket</dt>
                            <dd className="mt-1 text-[15px] font-semibold">
                                {PACKAGE_TR[pkg]}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">Periyot</dt>
                            <dd className="mt-1 text-[15px] font-medium">
                                {billing === 'monthly' ? 'Aylık' : 'Yıllık'}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">Fiyat</dt>
                            <dd
                                className="mv-price mv-sub-price mt-1 text-[15px] font-semibold"
                                aria-live="polite"
                            >
                                {formatWholeTl(selectedEntry.price_kurus)}
                                {billing === 'monthly' ? ' /ay' : ' /yıl'} · KDV
                                dahil
                                {billing === 'yearly' &&
                                selectedEntry.yearly_savings_percent !== null
                                    ? ` · %${selectedEntry.yearly_savings_percent} avantajlı`
                                    : ''}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">Başlangıç / bitiş</dt>
                            <dd className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                Etkinleştirme sırasında sunucu tarafından
                                oluşturulur.
                            </dd>
                        </div>
                    </dl>
                    <p className="rounded-[12px] border border-border bg-card px-3.5 py-3 text-sm leading-relaxed text-muted-foreground">
                        Gerçek ödeme alınmaz ve kart bilgisi istenmez. Bu işlem
                        yalnızca bir simülasyondur.
                    </p>
                    {actionError ? (
                        <p role="alert" className="text-sm text-destructive">
                            {actionError}
                        </p>
                    ) : null}
                    <div className="flex flex-wrap gap-2.5">
                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing || !activationOpen}
                        >
                            {processing
                                ? 'Etkinleştiriliyor'
                                : 'Aboneliği etkinleştir'}
                        </Button>
                    </div>
                    {!activationOpen ? (
                        <p
                            role="note"
                            className="text-sm text-muted-foreground"
                        >
                            Etkinleştirme şu anda kapalı; tekrar deneyin.
                        </p>
                    ) : null}
                </form>
            </SectionCard>
        );
    }

    // Seçim aşaması (varsayılan): paket + periyot, gerçek fiyat/tasarruf.
    return (
        <SectionCard
            title="Abonelik"
            description="İhtiyacınıza uygun paketi seçin. Kayıt ve menü kullanımı etkilenmez; bu seçim yalnızca bir simülasyondur."
            actions={
                simulated ? (
                    <Badge variant="secondary">Simülasyon</Badge>
                ) : undefined
            }
        >
            {loadError ? (
                <p role="alert" className="mb-4 text-sm text-destructive">
                    {loadError} Fiyatlar yüklenemezse seçim yapılamaz;{' '}
                    <button
                        type="button"
                        className="underline underline-offset-4"
                        onClick={() => void fetchStatus()}
                    >
                        tekrar deneyin
                    </button>
                    .
                </p>
            ) : null}

            <div className="mv-sub-enter flex flex-col gap-5">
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
                                        name="subscription-billing"
                                        value={opt.value}
                                        checked={checked}
                                        onChange={() => setBilling(opt.value)}
                                        className="sr-only"
                                    />
                                    {opt.label}
                                </label>
                            );
                        })}
                    </div>
                    {billing === 'yearly' && status ? (
                        <p className="mv-field-hint mt-2">
                            {(() => {
                                const savings = status.plans
                                    .map((p) => p.yearly_savings_percent)
                                    .filter(
                                        (v): v is number =>
                                            typeof v === 'number',
                                    );
                                if (savings.length === 0) {
                                    return 'Yıllıkta peşin ödeme indirimi.';
                                }
                                return `Yıllıkta %${Math.min(...savings)}–%${Math.max(...savings)} avantajla peşin ödeme.`;
                            })()}
                        </p>
                    ) : null}
                </fieldset>

                <fieldset>
                    <legend className="mv-eyebrow">Paket seçin</legend>
                    <div className="mt-3 grid gap-3 lg:grid-cols-3">
                        {PACKAGES.map((key) => {
                            const checked = pkg === key;
                            const entry = status
                                ? planEntryFor(status.plans, key, billing)
                                : null;
                            const isPlus = key === 'plus';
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
                                        name="subscription-package"
                                        value={key}
                                        checked={checked}
                                        onChange={() => setPkg(key)}
                                        className="peer sr-only"
                                    />
                                    <span className="flex items-center gap-2">
                                        <span className="font-brand-display text-lg font-bold">
                                            {PACKAGE_TR[key]}
                                        </span>
                                        {isPlus ? (
                                            <Badge>Önerilen</Badge>
                                        ) : null}
                                        {checked ? (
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
                                            {billing === 'monthly'
                                                ? '/ay'
                                                : '/yıl'}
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
                                            'Fiyat yükleniyor'
                                        )}
                                    </span>
                                    <span className="mt-3 border-t border-border pt-3">
                                        <ul className="flex flex-col gap-1.5 text-[13px] leading-relaxed">
                                            {PACKAGE_BULLETS[key].map(
                                                (line) => (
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
                                                ),
                                            )}
                                        </ul>
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                </fieldset>

                <Collapsible open={compareOpen} onOpenChange={setCompareOpen}>
                    <CollapsibleTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            aria-expanded={compareOpen}
                            className="w-fit"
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
                                    Standart, Plus ve Premium paket
                                    karşılaştırması
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted">
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-left font-semibold"
                                        >
                                            <span className="sr-only">
                                                Özellik
                                            </span>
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

                <p className="rounded-[12px] border border-border bg-muted px-3.5 py-3 text-sm leading-relaxed text-muted-foreground">
                    Simülasyon: gerçek ödeme alınmaz ve kart bilgisi istenmez.
                    Paket değişikliği veya iptal bu ekranda yoktur.
                </p>

                {actionError ? (
                    <p role="alert" className="text-sm text-destructive">
                        {actionError}
                    </p>
                ) : null}

                <div className="flex flex-wrap gap-2.5">
                    <Button
                        type="button"
                        size="lg"
                        disabled={status === null || !activationOpen}
                        onClick={() => {
                            setActionError(null);
                            setPhase('confirm');
                        }}
                    >
                        Devam et
                    </Button>
                </div>
                {!activationOpen && status !== null ? (
                    <p role="note" className="text-sm text-muted-foreground">
                        Etkinleştirme şu anda kapalı; seçim kaydedilmez.
                    </p>
                ) : null}
            </div>
        </SectionCard>
    );
}
