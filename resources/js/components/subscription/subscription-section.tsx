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
    COMPARE_GROUPS_KEYS,
    PACKAGE_AUDIENCE_KEY,
    PACKAGE_BULLETS_KEYS,
    PACKAGE_KEY,
    resolveCompareValue,
    parsePlanQuery,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';

import { formatDate, formatNumber, formatPrice } from '@/lib/i18n/format';
import { useTranslation } from '@/lib/i18n/use-translation';
import {
    planEntryFor,
    type PlanEntry,
    type SubscriptionPayload,
} from '@/types/subscription';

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

export function SubscriptionSection() {
    const { t, tChoice, locale } = useTranslation('subscription');
    const { t: tUi } = useTranslation('ui');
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
                t('flow.load_error', {
                    defaultValue:
                        'Abonelik bilgisi alınamadı. Bağlantınızı kontrol edip tekrar deneyin.',
                }),
            );
            setPhase('select');
        }
    }, [t]);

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
                        t('flow.activation_failed', {
                            defaultValue:
                                'Etkinleştirme tamamlanamadı. Tekrar deneyin.',
                        });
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
                        : t('flow.activation_failed', {
                              defaultValue:
                                  'Etkinleştirme tamamlanamadı. Tekrar deneyin.',
                          }),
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
                title={t('flow.loading_title', {
                    defaultValue: 'Abonelik',
                })}
                description={t('flow.loading_desc', {
                    defaultValue:
                        'Paketiniz ve geçerlilik durumunuz yükleniyor.',
                })}
            >
                <div
                    aria-busy="true"
                    aria-label={t('flow.loading_aria', {
                        defaultValue: 'Abonelik bilgisi yükleniyor',
                    })}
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
            sub.plan !== null &&
            (sub.plan === 'standard' ||
                sub.plan === 'plus' ||
                sub.plan === 'premium')
                ? t(PACKAGE_KEY[sub.plan], {
                      defaultValue:
                          sub.plan === 'standard'
                              ? 'Standart'
                              : sub.plan === 'plus'
                                ? 'Plus'
                                : 'Premium',
                  })
                : (sub.plan ?? '—');
        return (
            <SectionCard
                title={t('flow.title', { defaultValue: 'Abonelik' })}
                description={t('flow.active_desc', {
                    defaultValue: 'Paketiniz ve geçerlilik durumunuz.',
                })}
                actions={
                    simulated ? (
                        <Badge variant="secondary">
                            {t('simulated', {
                                defaultValue: 'Simülasyon',
                            })}
                        </Badge>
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
                        <dt className="mv-eyebrow">
                            {t('flow.package', { defaultValue: 'Aktif paket' })}
                        </dt>
                        <dd className="mt-1 text-[15px] font-semibold">
                            {pkgName}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">
                            {t('flow.period', { defaultValue: 'Periyot' })}
                        </dt>
                        <dd className="mt-1 text-[15px] font-medium">
                            {sub.cycle === 'monthly'
                                ? t('monthly', { defaultValue: 'Aylık' })
                                : t('yearly', { defaultValue: 'Yıllık' })}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">
                            {t('summary.start', {
                                defaultValue: 'Başlangıç',
                            })}
                        </dt>
                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                            {formatDate(locale, sub.starts_at)}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">
                            {t('summary.end', { defaultValue: 'Bitiş' })}
                        </dt>
                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                            {formatDate(locale, sub.ends_at)}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">
                            {t('summary.validity', {
                                defaultValue: 'Geçerlilik',
                            })}
                        </dt>
                        <dd className="mt-1 inline-flex items-center gap-1.5 text-[15px] font-medium">
                            <Check
                                className="size-4 text-brand-success"
                                aria-hidden="true"
                            />
                            {sub.remaining_days !== null
                                ? tChoice(
                                      'summary.days_left',
                                      sub.remaining_days,
                                      {
                                          count: sub.remaining_days,
                                          defaultValue: `${sub.remaining_days} gün kaldı`,
                                      },
                                  )
                                : t('summary.valid_now', {
                                      defaultValue: 'Geçerli',
                                  })}
                        </dd>
                    </div>
                </dl>
                {simulated ? (
                    <p className="mv-field-hint mt-4">
                        {t('summary.sim_note', {
                            defaultValue:
                                'Bu bir simülasyondur; gerçek ödeme alınmadı.',
                        })}
                    </p>
                ) : null}
            </SectionCard>
        );
    }

    if (phase === 'result' && activated !== null) {
        const pkgName =
            activated.plan !== null &&
            (activated.plan === 'standard' ||
                activated.plan === 'plus' ||
                activated.plan === 'premium')
                ? t(PACKAGE_KEY[activated.plan], {
                      defaultValue: activated.plan,
                  })
                : (activated.plan ??
                  t('flow.package_none', { defaultValue: 'Paket' }));
        const entry = status
            ? (status.plans.find((p) => p.slug === activated.plan_slug) ?? null)
            : null;
        return (
            <SectionCard
                title={t('flow.result_title', {
                    defaultValue: 'Abonelik etkinleştirildi',
                })}
                description={t('flow.result_desc', {
                    defaultValue: 'Seçtiğiniz paket panelinize tanımlandı.',
                })}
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
                                {t('flow.activated', {
                                    name: pkgName,
                                    defaultValue: `${pkgName} aboneliğiniz etkinleştirildi.`,
                                })}
                            </span>{' '}
                            {t('flow.sim_only', {
                                defaultValue:
                                    'Bu bir simülasyondur; gerçek ödeme alınmadı.',
                            })}
                        </span>
                    </p>
                    <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt className="mv-eyebrow">
                                {t('flow.package', {
                                    defaultValue: 'Paket',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-semibold">
                                {pkgName} (
                                {activated.cycle === 'monthly'
                                    ? t('monthly', { defaultValue: 'Aylık' })
                                    : t('yearly', {
                                          defaultValue: 'Yıllık',
                                      })}
                                )
                            </dd>
                        </div>
                        {entry ? (
                            <div>
                                <dt className="mv-eyebrow">
                                    {t('flow.price', { defaultValue: 'Fiyat' })}
                                </dt>
                                <dd className="mv-price mt-1 text-[15px] font-semibold">
                                    {formatPrice(
                                        locale,
                                        entry.price_kurus / 100,
                                    )}
                                    {activated.cycle === 'monthly'
                                        ? t('per_month', {
                                              defaultValue: ' /ay',
                                          })
                                        : t('per_year', {
                                              defaultValue: ' /yıl',
                                          })}{' '}
                                    ·{' '}
                                    {t('vat_included', {
                                        defaultValue: 'KDV dahil',
                                    })}
                                </dd>
                            </div>
                        ) : null}
                        <div>
                            <dt className="mv-eyebrow">
                                {t('summary.start', {
                                    defaultValue: 'Başlangıç',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium tabular-nums">
                                {formatDate(locale, activated.starts_at)}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('summary.end', { defaultValue: 'Bitiş' })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium tabular-nums">
                                {formatDate(locale, activated.ends_at)}
                            </dd>
                        </div>
                    </dl>
                    <div>
                        <Button type="button" onClick={continueToPanel}>
                            {t('flow.continue_panel', {
                                defaultValue: 'Panele devam et',
                            })}
                        </Button>
                    </div>
                </div>
            </SectionCard>
        );
    }

    if (phase === 'confirm' && selectedEntry !== null) {
        return (
            <SectionCard
                title={t('flow.confirm_title', {
                    defaultValue: 'Seçimi onaylayın',
                })}
                description={t('flow.confirm_desc', {
                    defaultValue: 'Etkinleştirmeden önce özeti kontrol edin.',
                })}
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
                        {tUi('back', { defaultValue: 'Geri dön' })}
                    </Button>
                }
            >
                <form
                    onSubmit={activate}
                    className="mv-sub-enter flex flex-col gap-4"
                >
                    <dl className="grid gap-x-8 gap-y-4 rounded-[12px] border border-border bg-muted px-4 py-4 sm:grid-cols-2">
                        <div>
                            <dt className="mv-eyebrow">
                                {t('flow.package', { defaultValue: 'Paket' })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-semibold">
                                {t(PACKAGE_KEY[pkg], { defaultValue: pkg })}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('flow.period', { defaultValue: 'Periyot' })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium">
                                {billing === 'monthly'
                                    ? t('monthly', { defaultValue: 'Aylık' })
                                    : t('yearly', {
                                          defaultValue: 'Yıllık',
                                      })}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('flow.price', { defaultValue: 'Fiyat' })}
                            </dt>
                            <dd
                                className="mv-price mv-sub-price mt-1 text-[15px] font-semibold"
                                aria-live="polite"
                            >
                                {formatPrice(
                                    locale,
                                    selectedEntry.price_kurus / 100,
                                )}
                                {billing === 'monthly'
                                    ? t('per_month', {
                                          defaultValue: ' /ay',
                                      })
                                    : t('per_year', {
                                          defaultValue: ' /yıl',
                                      })}{' '}
                                ·{' '}
                                {t('vat_included', {
                                    defaultValue: 'KDV dahil',
                                })}
                                {billing === 'yearly' &&
                                selectedEntry.yearly_savings_percent !== null
                                    ? t('advantage', {
                                          percent:
                                              selectedEntry.yearly_savings_percent,
                                          defaultValue: ` · %${selectedEntry.yearly_savings_percent} avantajlı`,
                                      })
                                    : ''}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('flow.start_end', {
                                    defaultValue: 'Başlangıç / bitiş',
                                })}
                            </dt>
                            <dd className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                {t('flow.server_generated', {
                                    defaultValue:
                                        'Etkinleştirme sırasında sunucu tarafından oluşturulur.',
                                })}
                            </dd>
                        </div>
                    </dl>
                    <p className="rounded-[12px] border border-border bg-card px-3.5 py-3 text-sm leading-relaxed text-muted-foreground">
                        {t('flow.no_charge', {
                            defaultValue:
                                'Gerçek ödeme alınmaz ve kart bilgisi istenmez. Bu işlem yalnızca bir simülasyondur.',
                        })}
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
                                ? t('flow.activating', {
                                      defaultValue: 'Etkinleştiriliyor',
                                  })
                                : t('flow.activate', {
                                      defaultValue: 'Aboneliği etkinleştir',
                                  })}
                        </Button>
                    </div>
                    {!activationOpen ? (
                        <p
                            role="note"
                            className="text-sm text-muted-foreground"
                        >
                            {t('flow.activation_closed_retry', {
                                defaultValue:
                                    'Etkinleştirme şu anda kapalı; tekrar deneyin.',
                            })}
                        </p>
                    ) : null}
                </form>
            </SectionCard>
        );
    }

    // Seçim aşaması (varsayılan): paket + periyot, gerçek fiyat/tasarruf.
    return (
        <SectionCard
            title={t('flow.title', { defaultValue: 'Abonelik' })}
            description={t('flow.desc_none', {
                defaultValue:
                    'İhtiyacınıza uygun paketi seçin. Kayıt ve menü kullanımı etkilenmez; bu seçim yalnızca bir simülasyondur.',
            })}
            actions={
                simulated ? (
                    <Badge variant="secondary">
                        {t('simulated', { defaultValue: 'Simülasyon' })}
                    </Badge>
                ) : undefined
            }
        >
            {loadError ? (
                <p role="alert" className="mb-4 text-sm text-destructive">
                    {loadError}{' '}
                    {t('flow.load_error_retry', {
                        defaultValue: 'Fiyatlar yüklenemezse seçim yapılamaz;',
                    })}{' '}
                    <button
                        type="button"
                        className="underline underline-offset-4"
                        onClick={() => void fetchStatus()}
                    >
                        {tUi('retry', { defaultValue: 'tekrar deneyin' })}
                    </button>
                    .
                </p>
            ) : null}

            <div className="mv-sub-enter flex flex-col gap-5">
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
                                { value: 'monthly', fallback: 'Aylık' },
                                { value: 'yearly', fallback: 'Yıllık' },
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
                                    {opt.value === 'monthly'
                                        ? t('monthly', {
                                              defaultValue: opt.fallback,
                                          })
                                        : t('yearly', {
                                              defaultValue: opt.fallback,
                                          })}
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
                                    return t('yearly_discount', {
                                        defaultValue:
                                            'Yıllıkta peşin ödeme indirimi.',
                                    });
                                }
                                return t('savings_range', {
                                    min: Math.min(...savings),
                                    max: Math.max(...savings),
                                    defaultValue: `Yıllıkta %${Math.min(...savings)}–%${Math.max(...savings)} avantajla peşin ödeme.`,
                                });
                            })()}
                        </p>
                    ) : null}
                </fieldset>

                <fieldset>
                    <legend className="mv-eyebrow">
                        {t('compare.package_legend', {
                            defaultValue: 'Paket seçin',
                        })}
                    </legend>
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
                                            {t(PACKAGE_KEY[key], {
                                                defaultValue: key,
                                            })}
                                        </span>
                                        {isPlus ? (
                                            <Badge>
                                                {t('compare.recommended', {
                                                    defaultValue: 'Önerilen',
                                                })}
                                            </Badge>
                                        ) : null}
                                        {checked ? (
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
                                                        defaultValue: `Yıllık peşin · ayda ${entry.price_kurus}`,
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
                                            t('price_loading', {
                                                defaultValue:
                                                    'Fiyat yükleniyor',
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
                                                            defaultValue:
                                                                bulletKey,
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

                <Collapsible open={compareOpen} onOpenChange={setCompareOpen}>
                    <CollapsibleTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            aria-expanded={compareOpen}
                            className="w-fit"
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
                                                        defaultValue:
                                                            row.labelKey,
                                                    })}
                                                </th>
                                                {row.values.map((v, i) => (
                                                    <td
                                                        key={`${row.labelKey}-${i}`}
                                                        className="px-3 py-2 text-center tabular-nums"
                                                    >
                                                        {resolveCompareValue(
                                                            t,
                                                            v,
                                                        )}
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
                    {t('flow.sim_banner', {
                        defaultValue:
                            'Simülasyon: gerçek ödeme alınmaz ve kart bilgisi istenmez. Paket değişikliği veya iptal bu ekranda yoktur.',
                    })}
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
                        {tUi('continue', { defaultValue: 'Devam et' })}
                    </Button>
                </div>
                {!activationOpen && status !== null ? (
                    <p role="note" className="text-sm text-muted-foreground">
                        {t('flow.activation_closed_no_save', {
                            defaultValue:
                                'Etkinleştirme şu anda kapalı; seçim kaydedilmez.',
                        })}
                    </p>
                ) : null}
            </div>
        </SectionCard>
    );
}
