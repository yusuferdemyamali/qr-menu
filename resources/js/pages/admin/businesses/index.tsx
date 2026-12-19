import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import {
    EmptyState,
    PageHeader,
    SectionCard,
    StatusNote,
} from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/i18n/format';
import {
    useTranslation,
    type UseTranslation,
} from '@/lib/i18n/use-translation';
import AdminLayout from '@/layouts/admin-layout';
import type {
    AdminBusinessSummary,
    AdminSubscriptionFilters,
    AdminSubscriptionSummary,
    PlatformAdmin,
} from '@/types/platform';

type AdminBusinessRow = AdminBusinessSummary & {
    subscription: AdminSubscriptionSummary;
};

type AdminBusinessesIndexProps = {
    admin: PlatformAdmin;
    businesses: AdminBusinessRow[];
    filters: AdminSubscriptionFilters;
    status?: string | null;
};

const DATETIME_OPTIONS: Intl.DateTimeFormatOptions = {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
};

function planLabel(t: UseTranslation['t'], row: AdminBusinessRow): string {
    if (row.subscription.plan === null) {
        return row.subscription.legacy
            ? t('plan_legacy_kept', {
                  defaultValue: 'Mevcut kullanım korunuyor',
              })
            : '—';
    }
    const cycle =
        row.subscription.cycle === 'monthly'
            ? t('monthly', { defaultValue: 'Aylık' })
            : t('yearly', { defaultValue: 'Yıllık' });
    const plan =
        row.subscription.plan === 'standard'
            ? t('plan_standard', { defaultValue: 'Standart' })
            : row.subscription.plan === 'plus'
              ? t('plan_plus', { defaultValue: 'Plus' })
              : row.subscription.plan === 'premium'
                ? t('plan_premium', { defaultValue: 'Premium' })
                : row.subscription.plan;
    return `${plan} · ${cycle}`;
}

export default function AdminBusinessesIndex({
    admin,
    businesses,
    filters,
    status,
}: AdminBusinessesIndexProps) {
    const { t, tChoice, locale } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {}).filter(
        (message, index, all) => message && all.indexOf(message) === index,
    );

    const [plan, setPlan] = useState(filters.plan ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.status ?? '');
    const [cycle, setCycle] = useState(filters.cycle ?? '');
    const [legacy, setLegacy] = useState(filters.legacy ?? '');

    const applyFilters = () => {
        router.get(
            '/admin',
            {
                ...(plan !== '' ? { plan } : {}),
                ...(statusFilter !== '' ? { status: statusFilter } : {}),
                ...(cycle !== '' ? { cycle } : {}),
                ...(legacy !== '' ? { legacy } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const clearFilters = () => {
        setPlan('');
        setStatusFilter('');
        setCycle('');
        setLegacy('');
        router.get('/admin', {}, { preserveState: false });
    };

    const hasFilter =
        plan !== '' || statusFilter !== '' || cycle !== '' || legacy !== '';

    return (
        <AdminLayout admin={admin}>
            <Head title={t('head_title', { defaultValue: 'İşletmeler' })} />
            <PageHeader
                eyebrow={t('header.eyebrow', {
                    defaultValue: 'Platform',
                })}
                title={t('header.title', {
                    defaultValue: 'İşletmeler',
                })}
                description={t('header.description', {
                    defaultValue:
                        'Kayıtlı işletmeleri görüntüleyin ve durumlarını yönetin.',
                })}
            />

            {status ? <StatusNote>{status}</StatusNote> : null}

            <div className="mt-6">
                <FormErrorSummary messages={messages} />
            </div>

            <div className="mt-6 flex flex-col gap-5">
                <SectionCard
                    title={t('filters.title', {
                        defaultValue: 'Süzgeçler',
                    })}
                    description={t('filters.description', {
                        defaultValue:
                            'Plan, durum, periyot ve kullanım tipine göre listeleyin.',
                    })}
                >
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">
                                {t('filters.plan', { defaultValue: 'Paket' })}
                            </span>
                            <select
                                value={plan}
                                onChange={(event) =>
                                    setPlan(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">
                                    {t('filters.all', {
                                        defaultValue: 'Tümü',
                                    })}
                                </option>
                                <option value="standard">
                                    {t('plan_standard', {
                                        defaultValue: 'Standart',
                                    })}
                                </option>
                                <option value="plus">
                                    {t('plan_plus', { defaultValue: 'Plus' })}
                                </option>
                                <option value="premium">
                                    {t('plan_premium', {
                                        defaultValue: 'Premium',
                                    })}
                                </option>
                                <option value="none">
                                    {t('filters.no_plan', {
                                        defaultValue: 'Aboneliksiz',
                                    })}
                                </option>
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">
                                {t('filters.status', {
                                    defaultValue: 'Durum',
                                })}
                            </span>
                            <select
                                value={statusFilter}
                                onChange={(event) =>
                                    setStatusFilter(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">
                                    {t('filters.all', {
                                        defaultValue: 'Tümü',
                                    })}
                                </option>
                                <option value="active">
                                    {t('status.active', {
                                        defaultValue: 'Aktif',
                                    })}
                                </option>
                                <option value="cancellation_scheduled">
                                    {t('status.cancellation_scheduled', {
                                        defaultValue: 'Dönem sonunda bitecek',
                                    })}
                                </option>
                                <option value="expired">
                                    {t('status.expired', {
                                        defaultValue: 'Süresi dolmuş',
                                    })}
                                </option>
                                <option value="legacy">
                                    {t('status.legacy', {
                                        defaultValue:
                                            'Mevcut kullanım korunuyor',
                                    })}
                                </option>
                                <option value="no_subscription">
                                    {t('status.no_subscription', {
                                        defaultValue: 'Abonelik yok',
                                    })}
                                </option>
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">
                                {t('filters.cycle', {
                                    defaultValue: 'Periyot',
                                })}
                            </span>
                            <select
                                value={cycle}
                                onChange={(event) =>
                                    setCycle(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">
                                    {t('filters.all', {
                                        defaultValue: 'Tümü',
                                    })}
                                </option>
                                <option value="monthly">
                                    {t('monthly', { defaultValue: 'Aylık' })}
                                </option>
                                <option value="yearly">
                                    {t('yearly', { defaultValue: 'Yıllık' })}
                                </option>
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">
                                {t('filters.legacy', {
                                    defaultValue: 'Kullanım tipi',
                                })}
                            </span>
                            <select
                                value={legacy}
                                onChange={(event) =>
                                    setLegacy(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">
                                    {t('filters.all', {
                                        defaultValue: 'Tümü',
                                    })}
                                </option>
                                <option value="1">
                                    {t('filters.only_legacy', {
                                        defaultValue: 'Yalnızca korunuyor',
                                    })}
                                </option>
                                <option value="0">
                                    {t('filters.exclude_legacy', {
                                        defaultValue: 'Korunuyor hariç',
                                    })}
                                </option>
                            </select>
                        </label>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2.5">
                        <Button
                            type="button"
                            onClick={applyFilters}
                            className="min-h-[44px]"
                        >
                            {t('filters.apply', {
                                defaultValue: 'Süzgeçleri uygula',
                            })}
                        </Button>
                        {hasFilter ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={clearFilters}
                                className="min-h-[44px]"
                            >
                                {tUi('clear', { defaultValue: 'Temizle' })}
                            </Button>
                        ) : null}
                    </div>
                </SectionCard>

                <SectionCard
                    title={t('list.title', {
                        defaultValue: 'İşletme listesi',
                    })}
                    description={
                        businesses.length === 0
                            ? hasFilter
                                ? t('list.empty_filtered', {
                                      defaultValue:
                                          'Süzgeçlere uyan işletme yok.',
                                  })
                                : t('list.empty_default', {
                                      defaultValue:
                                          'Henüz kayıtlı işletme yok.',
                                  })
                            : tChoice('list.count', businesses.length, {
                                  count: businesses.length,
                                  defaultValue: `${businesses.length} işletme.`,
                              })
                    }
                >
                    {businesses.length === 0 ? (
                        <EmptyState
                            title={
                                hasFilter
                                    ? t('list.empty_title_filtered', {
                                          defaultValue: 'Sonuç bulunamadı.',
                                      })
                                    : t('list.empty_title_default', {
                                          defaultValue:
                                              'Henüz kayıtlı işletme yok.',
                                      })
                            }
                            description={
                                hasFilter
                                    ? t('list.empty_desc_filtered', {
                                          defaultValue:
                                              'Süzgeçleri temizleyip tekrar deneyin.',
                                      })
                                    : t('list.empty_desc_default', {
                                          defaultValue:
                                              'Yeni işletmeler ana domain üzerindeki kayıt formundan oluşur.',
                                      })
                            }
                        />
                    ) : (
                        <ul className="flex flex-col gap-2.5">
                            {businesses.map((business) => (
                                <li
                                    key={business.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-[12px] border border-border bg-background px-4 py-3.5"
                                >
                                    <div className="min-w-0 flex-1 basis-48">
                                        <p className="truncate text-[15px] font-semibold">
                                            {business.name}
                                        </p>
                                        <p className="mt-0.5 text-[13px] break-all text-muted-foreground">
                                            {business.slug}
                                        </p>
                                        <p className="mt-1.5 flex flex-wrap items-center gap-2 text-[13px]">
                                            <Badge
                                                variant={
                                                    business.subscription
                                                        .status === 'active'
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {t(
                                                    `status.${business.subscription.status}`,
                                                    {
                                                        defaultValue:
                                                            business
                                                                .subscription
                                                                .status,
                                                    },
                                                )}
                                            </Badge>
                                            <span className="text-muted-foreground">
                                                {planLabel(t, business)}
                                            </span>
                                            {business.subscription.pending !==
                                            null ? (
                                                <span className="text-muted-foreground">
                                                    {t('list.pending', {
                                                        slug:
                                                            business
                                                                .subscription
                                                                .pending
                                                                .target_plan_slug ??
                                                            '—',
                                                        defaultValue: `· Bekleyen geçiş: ${business.subscription.pending.target_plan_slug ?? '—'}`,
                                                    })}
                                                </span>
                                            ) : null}
                                        </p>
                                        <p className="mv-price mt-1 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                            {t('list.ends', {
                                                defaultValue: 'Bitiş:',
                                            })}{' '}
                                            {formatDate(
                                                locale,
                                                business.subscription.ends_at,
                                                DATETIME_OPTIONS,
                                            )}{' '}
                                            ·{' '}
                                            {formatDate(
                                                locale,
                                                business.created_at,
                                                DATETIME_OPTIONS,
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                        {business.is_active ? (
                                            <Badge>
                                                {t('badges.active', {
                                                    defaultValue: 'Aktif',
                                                })}
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">
                                                {t('badges.passive', {
                                                    defaultValue: 'Pasif',
                                                })}
                                            </Badge>
                                        )}
                                        <Link
                                            href={`/admin/isletmeler/${business.id}`}
                                            aria-label={t('list.open_detail', {
                                                name: business.name,
                                                defaultValue: `${business.name} detayını aç`,
                                            })}
                                            className="inline-flex min-h-[44px] items-center rounded-[12px] border border-input bg-card px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-muted"
                                        >
                                            {t('list.detail', {
                                                defaultValue: 'Detay',
                                            })}
                                        </Link>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </AdminLayout>
    );
}
