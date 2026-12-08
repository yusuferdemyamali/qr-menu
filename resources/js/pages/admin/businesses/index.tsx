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
import AdminLayout from '@/layouts/admin-layout';
import type {
    AdminBusinessSummary,
    AdminSubscriptionFilters,
    AdminSubscriptionSummary,
    PlatformAdmin,
} from '@/types/platform';
import { ADMIN_SUBSCRIPTION_STATUS_TR } from '@/types/platform';

type AdminBusinessRow = AdminBusinessSummary & {
    subscription: AdminSubscriptionSummary;
};

type AdminBusinessesIndexProps = {
    admin: PlatformAdmin;
    businesses: AdminBusinessRow[];
    filters: AdminSubscriptionFilters;
    status?: string | null;
};

function formatDateTime(value: string | null): string {
    if (value === null) {
        return '—';
    }
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return '—';
    }
    return new Intl.DateTimeFormat('tr-TR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(parsed);
}

function planLabel(row: AdminBusinessRow): string {
    if (row.subscription.plan === null) {
        return row.subscription.legacy ? 'Mevcut kullanım korunuyor' : '—';
    }
    const cycle = row.subscription.cycle === 'monthly' ? 'Aylık' : 'Yıllık';
    const name =
        row.subscription.plan === 'standard'
            ? 'Standart'
            : row.subscription.plan === 'plus'
              ? 'Plus'
              : row.subscription.plan === 'premium'
                ? 'Premium'
                : row.subscription.plan;
    return `${name} · ${cycle}`;
}

export default function AdminBusinessesIndex({
    admin,
    businesses,
    filters,
    status,
}: AdminBusinessesIndexProps) {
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
            <Head title="İşletmeler" />
            <PageHeader
                eyebrow="Platform"
                title="İşletmeler"
                description="Kayıtlı işletmeleri görüntüleyin ve durumlarını yönetin."
            />

            {status ? <StatusNote>{status}</StatusNote> : null}

            <div className="mt-6">
                <FormErrorSummary messages={messages} />
            </div>

            <div className="mt-6 flex flex-col gap-5">
                <SectionCard
                    title="Süzgeçler"
                    description="Plan, durum, periyot ve kullanım tipine göre listeleyin."
                >
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">Paket</span>
                            <select
                                value={plan}
                                onChange={(event) =>
                                    setPlan(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">Tümü</option>
                                <option value="standard">Standart</option>
                                <option value="plus">Plus</option>
                                <option value="premium">Premium</option>
                                <option value="none">Aboneliksiz</option>
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">Durum</span>
                            <select
                                value={statusFilter}
                                onChange={(event) =>
                                    setStatusFilter(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">Tümü</option>
                                <option value="active">Aktif</option>
                                <option value="cancellation_scheduled">
                                    Dönem sonunda bitecek
                                </option>
                                <option value="expired">Süresi dolmuş</option>
                                <option value="legacy">
                                    Mevcut kullanım korunuyor
                                </option>
                                <option value="no_subscription">
                                    Abonelik yok
                                </option>
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">Periyot</span>
                            <select
                                value={cycle}
                                onChange={(event) =>
                                    setCycle(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">Tümü</option>
                                <option value="monthly">Aylık</option>
                                <option value="yearly">Yıllık</option>
                            </select>
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm">
                            <span className="font-medium">Kullanım tipi</span>
                            <select
                                value={legacy}
                                onChange={(event) =>
                                    setLegacy(event.target.value)
                                }
                                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                            >
                                <option value="">Tümü</option>
                                <option value="1">Yalnızca korunuyor</option>
                                <option value="0">Korunuyor hariç</option>
                            </select>
                        </label>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2.5">
                        <Button
                            type="button"
                            onClick={applyFilters}
                            className="min-h-[44px]"
                        >
                            Süzgeçleri uygula
                        </Button>
                        {hasFilter ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={clearFilters}
                                className="min-h-[44px]"
                            >
                                Temizle
                            </Button>
                        ) : null}
                    </div>
                </SectionCard>

                <SectionCard
                    title="İşletme listesi"
                    description={
                        businesses.length === 0
                            ? hasFilter
                                ? 'Süzgeçlere uyan işletme yok.'
                                : 'Henüz kayıtlı işletme yok.'
                            : `${businesses.length} işletme.`
                    }
                >
                    {businesses.length === 0 ? (
                        <EmptyState
                            title={
                                hasFilter
                                    ? 'Sonuç bulunamadı.'
                                    : 'Henüz kayıtlı işletme yok.'
                            }
                            description={
                                hasFilter
                                    ? 'Süzgeçleri temizleyip tekrar deneyin.'
                                    : 'Yeni işletmeler ana domain üzerindeki kayıt formundan oluşur.'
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
                                                {
                                                    ADMIN_SUBSCRIPTION_STATUS_TR[
                                                        business.subscription
                                                            .status
                                                    ]
                                                }
                                            </Badge>
                                            <span className="text-muted-foreground">
                                                {planLabel(business)}
                                            </span>
                                            {business.subscription.pending !==
                                            null ? (
                                                <span className="text-muted-foreground">
                                                    · Bekleyen geçiş:{' '}
                                                    {business.subscription
                                                        .pending
                                                        .target_plan_slug ??
                                                        '—'}
                                                </span>
                                            ) : null}
                                        </p>
                                        <p className="mv-price mt-1 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                            Bitiş:{' '}
                                            {formatDateTime(
                                                business.subscription.ends_at,
                                            )}{' '}
                                            ·{' '}
                                            {formatDateTime(
                                                business.created_at,
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                        {business.is_active ? (
                                            <Badge>Aktif</Badge>
                                        ) : (
                                            <Badge variant="secondary">
                                                Pasif
                                            </Badge>
                                        )}
                                        <Link
                                            href={`/admin/isletmeler/${business.id}`}
                                            aria-label={`${business.name} detayını aç`}
                                            className="inline-flex min-h-[44px] items-center rounded-[12px] border border-input bg-card px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-muted"
                                        >
                                            Detay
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
