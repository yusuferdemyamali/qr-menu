import { Head, Link, usePage } from '@inertiajs/react';

import FormErrorSummary from '@/components/form-error-summary';
import {
    EmptyState,
    PageHeader,
    SectionCard,
    StatusNote,
} from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import AdminLayout from '@/layouts/admin-layout';
import type { AdminBusinessSummary, PlatformAdmin } from '@/types/platform';

type AdminBusinessesIndexProps = {
    admin: PlatformAdmin;
    businesses: AdminBusinessSummary[];
    status?: string | null;
};

function formatDateTime(value: string): string {
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return value;
    }
    return new Intl.DateTimeFormat('tr-TR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(parsed);
}

export default function AdminBusinessesIndex({
    admin,
    businesses,
    status,
}: AdminBusinessesIndexProps) {
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {}).filter(
        (message, index, all) => message && all.indexOf(message) === index,
    );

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

            <div className="mt-6">
                <SectionCard
                    title="İşletme listesi"
                    description={
                        businesses.length === 0
                            ? 'Henüz kayıtlı işletme yok.'
                            : `${businesses.length} işletme.`
                    }
                >
                    {businesses.length === 0 ? (
                        <EmptyState
                            title="Henüz kayıtlı işletme yok."
                            description="Yeni işletmeler ana domain üzerindeki kayıt formundan oluşur."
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
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                        {business.is_active ? (
                                            <Badge>Aktif</Badge>
                                        ) : (
                                            <Badge variant="secondary">
                                                Pasif
                                            </Badge>
                                        )}
                                        <time
                                            dateTime={business.created_at}
                                            className="mv-price text-xs whitespace-nowrap text-muted-foreground"
                                        >
                                            {formatDateTime(
                                                business.created_at,
                                            )}
                                        </time>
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
