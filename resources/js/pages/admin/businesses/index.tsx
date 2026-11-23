import { Head, Link, usePage } from '@inertiajs/react';

import FormErrorSummary from '@/components/form-error-summary';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
            <h1 className="text-3xl font-semibold tracking-tight">
                İşletmeler
            </h1>
            <p className="mt-2 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                Kayıtlı işletmeleri görüntüleyin ve durumlarını yönetin.
            </p>

            {status ? (
                <p
                    role="status"
                    className="mt-6 text-sm font-medium text-foreground"
                >
                    {status}
                </p>
            ) : null}

            <div className="mt-6">
                <FormErrorSummary messages={messages} />
            </div>

            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>İşletme listesi</CardTitle>
                    <CardDescription>
                        {businesses.length === 0
                            ? 'Henüz kayıtlı işletme yok.'
                            : `${businesses.length} işletme.`}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {businesses.length === 0 ? (
                        <p className="text-sm leading-relaxed break-words text-muted-foreground">
                            Henüz kayıtlı işletme yok. Yeni işletmeler ana
                            domain üzerindeki kayıt formundan oluşur.
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {businesses.map((business) => (
                                <li
                                    key={business.id}
                                    className="flex flex-col gap-1 rounded-md border border-border p-2"
                                >
                                    <div className="flex min-w-0 flex-col gap-1 px-1 py-1">
                                        <span className="w-full text-sm font-medium break-words">
                                            {business.name}
                                        </span>
                                        <span className="text-xs break-all text-muted-foreground">
                                            {business.slug}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-1">
                                            {business.is_active ? (
                                                <Badge>Aktif</Badge>
                                            ) : (
                                                <Badge variant="secondary">
                                                    Pasif
                                                </Badge>
                                            )}
                                            <time
                                                dateTime={business.created_at}
                                                className="text-xs break-words text-muted-foreground"
                                            >
                                                {formatDateTime(
                                                    business.created_at,
                                                )}
                                            </time>
                                        </span>
                                    </div>
                                    <span className="flex items-center justify-end border-t border-border pt-1">
                                        <Link
                                            href={`/admin/isletmeler/${business.id}`}
                                            aria-label={`${business.name} detayını aç`}
                                            className="inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-3 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent"
                                        >
                                            Detay
                                        </Link>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </AdminLayout>
    );
}
