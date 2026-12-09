import { Link } from '@inertiajs/react';
import { BadgeCheck, Check, History } from 'lucide-react';

import { SectionCard } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/i18n/format';
import {
    useTranslation,
    type UseTranslation,
} from '@/lib/i18n/use-translation';
import {
    PACKAGE_KEY,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import {
    type LastSubscription,
    type LifecycleStatus,
    type PendingChange,
    type SubscriptionDetail,
} from '@/types/subscription';

type SummaryProps = {
    active: boolean;
    legacy: boolean;
    simulated: boolean;
    subscription: SubscriptionDetail | null;
    lastSubscription: LastSubscription | null;
    status?: LifecycleStatus | null;
    cancellationScheduled?: boolean;
    pendingChange?: PendingChange | null;
};

const PACKAGE_TR_FALLBACK: Record<PackageKey, string> = {
    standard: 'Standart',
    plus: 'Plus',
    premium: 'Premium',
};

/** Paket anahtarı → yerelleştirilmiş ad; bilinmeyende ham değer, boşta "—". */
function packageName(t: UseTranslation['t'], plan: string | null): string {
    if (plan === 'standard' || plan === 'plus' || plan === 'premium') {
        return t(PACKAGE_KEY[plan], {
            defaultValue: PACKAGE_TR_FALLBACK[plan],
        });
    }
    return plan ?? '—';
}

/** "monthly" → yerelleştirilmiş Aylık, diğer her şey → Yıllık. */
function cycleName(
    t: UseTranslation['t'],
    cycle: string | null | undefined,
): string {
    return cycle === 'monthly'
        ? t('monthly', { defaultValue: 'Aylık' })
        : t('yearly', { defaultValue: 'Yıllık' });
}

function SimulationNote({ text }: { text: string }) {
    return <p className="mv-field-hint mt-4">{text}</p>;
}

function ActiveSummary({
    subscription,
    simulated,
    t,
    tChoice,
    locale,
}: {
    subscription: SubscriptionDetail;
    simulated: boolean;
    t: UseTranslation['t'];
    tChoice: UseTranslation['tChoice'];
    locale: UseTranslation['locale'];
}) {
    return (
        <>
            <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt className="mv-eyebrow">
                        {t('summary.active_package', {
                            defaultValue: 'Aktif paket',
                        })}
                    </dt>
                    <dd className="mt-1 text-[15px] font-semibold">
                        {packageName(t, subscription.plan)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">
                        {t('summary.period', { defaultValue: 'Periyot' })}
                    </dt>
                    <dd className="mt-1 text-[15px] font-medium">
                        {cycleName(t, subscription.cycle)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">
                        {t('summary.start', { defaultValue: 'Başlangıç' })}
                    </dt>
                    <dd className="mt-1 text-[15px] font-medium tabular-nums">
                        {formatDate(locale, subscription.starts_at)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">
                        {t('summary.end', { defaultValue: 'Bitiş' })}
                    </dt>
                    <dd className="mt-1 text-[15px] font-medium tabular-nums">
                        {formatDate(locale, subscription.ends_at)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">
                        {t('summary.price', {
                            defaultValue: 'Abonelik fiyatı',
                        })}
                    </dt>
                    <dd className="mv-price mt-1 text-[15px] font-semibold">
                        {subscription.price_tl ?? '—'}
                        {subscription.price_tl !== null ? (
                            <span className="ml-1 text-[13px] font-normal text-muted-foreground">
                                {t('summary.accepted_price', {
                                    defaultValue: '· kabul edilen fiyat',
                                })}
                            </span>
                        ) : null}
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
                        {subscription.remaining_days !== null
                            ? tChoice(
                                  'summary.days_left',
                                  subscription.remaining_days,
                                  {
                                      count: subscription.remaining_days,
                                      defaultValue: `${subscription.remaining_days} gün kaldı`,
                                  },
                              )
                            : t('summary.valid_now', {
                                  defaultValue: 'Geçerli',
                              })}
                    </dd>
                </div>
            </dl>
            {simulated ? (
                <SimulationNote
                    text={t('summary.sim_note', {
                        defaultValue:
                            'Bu bir simülasyondur; gerçek ödeme alınmadı.',
                    })}
                />
            ) : null}
        </>
    );
}

export function SubscriptionSummary({
    active,
    legacy,
    simulated,
    subscription,
    lastSubscription,
    status = null,
    cancellationScheduled = false,
    pendingChange = null,
}: SummaryProps) {
    const { t, tChoice, locale } = useTranslation('subscription');
    const simNote = t('summary.sim_note', {
        defaultValue: 'Bu bir simülasyondur; gerçek ödeme alınmadı.',
    });
    if (legacy) {
        const pkgName =
            subscription !== null ? packageName(t, subscription.plan) : null;
        return (
            <SectionCard
                title={t('summary.title', {
                    defaultValue: 'Mevcut durum',
                })}
                description={t('summary.desc_default', {
                    defaultValue: 'Aboneliğinizin güncel hali.',
                })}
                actions={
                    simulated ? (
                        <Badge variant="secondary">
                            {t('simulated', { defaultValue: 'Simülasyon' })}
                        </Badge>
                    ) : undefined
                }
            >
                <p
                    role="status"
                    className="mv-status-success inline-flex items-start gap-2.5 rounded-[12px] px-3.5 py-3 text-[15px] leading-relaxed"
                >
                    <BadgeCheck
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <span className="font-bold">
                            {t('summary.legacy_kept', {
                                defaultValue: 'Mevcut kullanımınız korunuyor.',
                            })}
                        </span>{' '}
                        {t('summary.legacy_desc', {
                            visible:
                                pkgName !== null
                                    ? t('summary.legacy_visible', {
                                          name: pkgName,
                                          defaultValue: ` (görünen paket: ${pkgName})`,
                                      })
                                    : '',
                            defaultValue: `Eski koşullarla devam ediyorsunuz; paket ataması yapılmadı${pkgName !== null ? ` (görünen paket: ${pkgName})` : ''}. Limit değişikliği yok.`,
                        })}
                    </span>
                </p>
                {active && subscription !== null ? (
                    <div className="mt-4">
                        <ActiveSummary
                            subscription={subscription}
                            simulated={simulated}
                            t={t}
                            tChoice={tChoice}
                            locale={locale}
                        />
                    </div>
                ) : (
                    simulated && <SimulationNote text={simNote} />
                )}
            </SectionCard>
        );
    }

    if (active && subscription !== null) {
        const statusLabel =
            status !== null &&
            (status === 'no_subscription' ||
                status === 'legacy' ||
                status === 'active' ||
                status === 'cancellation_scheduled' ||
                status === 'expired')
                ? t(`status_${status}`, {
                      defaultValue: status,
                  })
                : null;
        return (
            <SectionCard
                title={t('summary.title', {
                    defaultValue: 'Mevcut durum',
                })}
                description={t('summary.desc_active', {
                    defaultValue: 'Paketiniz ve geçerlilik durumunuz.',
                })}
                actions={
                    <span className="flex flex-wrap items-center gap-2">
                        {statusLabel !== null ? (
                            <Badge
                                variant={
                                    cancellationScheduled
                                        ? 'secondary'
                                        : 'outline'
                                }
                            >
                                {statusLabel}
                            </Badge>
                        ) : null}
                        {simulated ? (
                            <Badge variant="secondary">
                                {t('simulated', {
                                    defaultValue: 'Simülasyon',
                                })}
                            </Badge>
                        ) : undefined}
                    </span>
                }
            >
                {cancellationScheduled ? (
                    <p
                        role="status"
                        className="mv-status-warning mb-4 inline-flex items-start gap-2.5 rounded-[12px] px-3.5 py-3 text-[15px] leading-relaxed"
                    >
                        <History
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            <span className="font-bold">
                                {t('summary.cancel_soon', {
                                    defaultValue: 'Dönem sonunda bitecek.',
                                })}
                            </span>{' '}
                            {t('summary.cancel_soon_body', {
                                date: formatDate(locale, subscription.ends_at),
                                defaultValue: `Bitiş tarihi olan ${formatDate(locale, subscription.ends_at)} tarihine kadar kullanım sürer; içerik silinmez.`,
                            })}
                        </span>
                    </p>
                ) : null}
                {pendingChange !== null ? (
                    <p
                        role="status"
                        className="mb-4 inline-flex items-start gap-2.5 rounded-[12px] border border-border bg-muted px-3.5 py-3 text-sm leading-relaxed text-muted-foreground"
                    >
                        {t('summary.pending_change', {
                            date: formatDate(
                                locale,
                                pendingChange.effective_at,
                            ),
                            defaultValue: `Bekleyen değişiklik: ${formatDate(locale, pendingChange.effective_at)} tarihinde yürürlüğe girer. Ayrıntı aşağıdaki kartta.`,
                        })}
                    </p>
                ) : null}
                <ActiveSummary
                    subscription={subscription}
                    simulated={simulated}
                    t={t}
                    tChoice={tChoice}
                    locale={locale}
                />
            </SectionCard>
        );
    }

    if (!active && lastSubscription !== null) {
        const pkgName = packageName(t, lastSubscription.plan);
        return (
            <SectionCard
                title={t('summary.title', {
                    defaultValue: 'Mevcut durum',
                })}
                description={t('summary.desc_default', {
                    defaultValue: 'Aboneliğinizin güncel hali.',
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
                <p
                    role="status"
                    className="mv-status-warning inline-flex items-start gap-2.5 rounded-[12px] px-3.5 py-3 text-[15px] leading-relaxed"
                >
                    <History
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <span className="font-bold">
                            {t('summary.expired_title', {
                                name: pkgName,
                                defaultValue: `${pkgName} aboneliğiniz sona erdi.`,
                            })}
                        </span>{' '}
                        {t('summary.expired_body', {
                            defaultValue:
                                'Aşağıdaki yenileme kartından aynı paketle yeni dönem başlatabilirsiniz; yönetim çalışmaya devam eder.',
                        })}
                    </span>
                </p>
                <dl className="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt className="mv-eyebrow">
                            {t('summary.last_package', {
                                defaultValue: 'Son paket',
                            })}
                        </dt>
                        <dd className="mt-1 text-[15px] font-semibold">
                            {pkgName} ({cycleName(t, lastSubscription.cycle)})
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">
                            {t('summary.last_validity', {
                                defaultValue: 'Son geçerlilik',
                            })}
                        </dt>
                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                            {formatDate(locale, lastSubscription.starts_at)} –{' '}
                            {formatDate(locale, lastSubscription.ends_at)}
                        </dd>
                    </div>
                </dl>
                {simulated ? <SimulationNote text={simNote} /> : null}
            </SectionCard>
        );
    }

    return (
        <SectionCard
            title={t('summary.title', { defaultValue: 'Mevcut durum' })}
            description={t('summary.desc_none', {
                defaultValue: 'Henüz bir abonelik kaydı yok.',
            })}
            actions={
                simulated ? (
                    <Badge variant="secondary">
                        {t('simulated', { defaultValue: 'Simülasyon' })}
                    </Badge>
                ) : undefined
            }
        >
            <p className="max-w-[62ch] text-[15px] leading-relaxed">
                {t('summary.none_body', {
                    defaultValue:
                        'İhtiyacınıza uygun paketi seçin. Kayıt ve menü kullanımı etkilenmez; seçim yalnızca bir simülasyondur ve gerçek ödeme alınmaz.',
                })}
            </p>
            <div className="mt-4">
                <Button asChild>
                    <Link href="/yonetim">
                        {t('summary.start_in_overview', {
                            defaultValue: 'Genel Bakış’ta aboneliği başlat',
                        })}
                    </Link>
                </Button>
            </div>
            {simulated ? <SimulationNote text={simNote} /> : null}
        </SectionCard>
    );
}
