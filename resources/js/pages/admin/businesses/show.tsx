import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEventHandler } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import AdminLayout from '@/layouts/admin-layout';
import type { AdminBusinessDetail, PlatformAdmin } from '@/types/platform';

type AdminBusinessShowProps = {
    admin: PlatformAdmin;
    business: AdminBusinessDetail;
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

export default function AdminBusinessShow({
    admin,
    business,
    status,
}: AdminBusinessShowProps) {
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {}).filter(
        (message, index, all) => message && all.indexOf(message) === index,
    );

    const targetActive = !business.is_active;
    const [confirmOpen, setConfirmOpen] = useState(false);

    const { patch, processing, transform } = useForm<{ is_active: boolean }>({
        is_active: targetActive,
    });

    const submitStatus: FormEventHandler = (event) => {
        event.preventDefault();
        transform(() => ({ is_active: !business.is_active }));
        patch(`/admin/isletmeler/${business.id}/durum`, {
            preserveScroll: true,
            onSuccess: () => setConfirmOpen(false),
        });
    };

    return (
        <AdminLayout admin={admin}>
            <Head title={`${business.name} — İşletme detayı`} />
            <Link
                href="/admin"
                className="inline-flex min-h-[44px] items-center text-sm underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:opacity-70"
            >
                ← İşletme listesine dön
            </Link>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight break-words">
                {business.name}
            </h1>
            <p className="mt-2 text-base break-all text-muted-foreground">
                {business.slug}
            </p>
            <p className="mt-2 flex flex-wrap items-center gap-1">
                {business.is_active ? (
                    <Badge>Aktif</Badge>
                ) : (
                    <Badge variant="secondary">Pasif</Badge>
                )}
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

            <section
                aria-labelledby="isletme-bilgi-baslik"
                className="mt-6 border-t border-border pt-6"
            >
                <h2
                    id="isletme-bilgi-baslik"
                    className="text-lg font-semibold tracking-tight"
                >
                    İşletme bilgileri
                </h2>
                <dl className="mt-3 flex flex-col gap-3">
                    <div>
                        <dt className="text-sm text-muted-foreground">Adı</dt>
                        <dd className="mt-0.5 text-base break-words">
                            {business.name}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            İnternet adresi
                        </dt>
                        <dd className="mt-0.5 text-base break-all">
                            {business.slug}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Açıklama
                        </dt>
                        <dd className="mt-0.5 text-base leading-relaxed break-words">
                            {business.description &&
                            business.description.trim() !== ''
                                ? business.description
                                : 'Açıklama eklenmemiş.'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Oluşturulma
                        </dt>
                        <dd className="mt-0.5 text-base break-words">
                            <time dateTime={business.created_at}>
                                {formatDateTime(business.created_at)}
                            </time>
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">Durum</dt>
                        <dd className="mt-0.5 text-base">
                            {business.is_active ? 'Aktif' : 'Pasif'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Yayınlanan menü
                        </dt>
                        <dd className="mt-0.5 min-w-0 text-base">
                            <span className="block break-all">
                                {business.public_url}
                            </span>
                            <span className="mt-2 block">
                                <a
                                    href={business.public_url}
                                    className="underline underline-offset-4 active:opacity-70"
                                >
                                    Yayınlanan menüyü aç
                                </a>
                            </span>
                        </dd>
                    </div>
                </dl>
            </section>

            <Card className="mt-8">
                <CardHeader>
                    <CardTitle>Durum yönetimi</CardTitle>
                    <CardDescription>
                        {business.is_active
                            ? 'Bu işletme şu anda aktif.'
                            : 'Bu işletme şu anda pasif.'}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <p className="text-sm leading-relaxed break-words text-muted-foreground">
                        {business.is_active
                            ? 'Pasif yaptığınızda menü ve sayfalar yayından kalkar, işletme sahibinin yönetim paneline erişimi kapanır. İçerik silinmez; yeniden aktif ettiğinizde erişim açılır.'
                            : 'Yeniden aktif ettiğinizde menü ve sayfalar yayınlanır, işletme sahibinin yönetim paneline erişimi açılır. Kayıtlı içerik korunur.'}
                    </p>
                    <div className="mt-4">
                        <Button
                            type="button"
                            variant={
                                business.is_active ? 'destructive' : 'default'
                            }
                            onClick={() => setConfirmOpen(true)}
                            disabled={processing}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            {business.is_active
                                ? 'Pasif yap'
                                : 'Yeniden aktif et'}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {business.is_active
                                ? 'İşletmeyi pasif yap'
                                : 'İşletmeyi yeniden aktif et'}
                        </DialogTitle>
                        <DialogDescription>
                            {business.is_active
                                ? 'Menü ve sayfalar yayından kalkacak, işletme sahibinin yönetim paneline erişimi kapanacak. İçerik silinmeyecek.'
                                : 'Menü ve sayfalar yayınlanacak, işletme sahibinin yönetim paneline erişimi açılacak. Kayıtlı içerik korunacak.'}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitStatus}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        {messages.length > 0 ? (
                            <FormErrorSummary messages={messages} />
                        ) : null}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConfirmOpen(false)}
                                disabled={processing}
                                className="min-h-[44px]"
                            >
                                Vazgeç
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    business.is_active
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={processing}
                                className="min-h-[44px]"
                            >
                                {processing
                                    ? 'Kaydediliyor'
                                    : business.is_active
                                      ? 'Pasif yapmayı onayla'
                                      : 'Aktif etmeyi onayla'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
