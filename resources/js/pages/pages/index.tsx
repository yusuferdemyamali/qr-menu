import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronUp, Pencil, Plus, Trash2 } from 'lucide-react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    type FormEventHandler,
} from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import InputError from '@/components/input-error';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ManagementLayout from '@/layouts/management-layout';

type PageListItem = {
    id: number;
    title: string;
    slug: string;
    is_published: boolean;
    show_in_navigation: boolean;
    sort_order: number;
    blocks_count: number;
};

type PagesIndexProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    pages: PageListItem[];
    status?: string | null;
};

type PageForm = {
    title: string;
    slug: string;
    sort_order: number;
    is_published: boolean;
    show_in_navigation: boolean;
};

const PAGE_ERROR_KEYS = [
    'title',
    'slug',
    'sort_order',
    'is_published',
    'show_in_navigation',
];

const CONFIRM_CLOSE_MESSAGE =
    'Kaydedilmemiş değişiklikler var. Kapatmak istiyor musunuz?';

function useDirtyGuard(
    isDirty: boolean,
    submittingRef: {
        current: boolean;
    },
) {
    useEffect(() => {
        if (!isDirty) {
            return;
        }
        const stopNavigation = router.on('before', () => {
            if (submittingRef.current) {
                return;
            }
            if (
                !window.confirm(
                    'Kaydedilmemiş değişiklikler var. Sayfadan ayrılmak istiyor musunuz?',
                )
            ) {
                return false;
            }
        });
        const stopUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };
        window.addEventListener('beforeunload', stopUnload);
        return () => {
            stopNavigation();
            window.removeEventListener('beforeunload', stopUnload);
        };
    }, [isDirty, submittingRef]);
}

function PageDialog({
    open,
    onOpenChange,
    initial,
    nextOrder,
    locked,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initial: PageListItem | null;
    nextOrder: number;
    locked: boolean;
}) {
    const form = useForm<PageForm>({
        title: initial?.title ?? '',
        slug: initial?.slug ?? '',
        sort_order: initial?.sort_order ?? nextOrder,
        is_published: initial?.is_published ?? false,
        show_in_navigation: initial?.show_in_navigation ?? true,
    });
    const { data, setData, post, patch, processing, errors, isDirty } = form;
    const submittingRef = useRef(false);
    useDirtyGuard(isDirty, submittingRef);

    const dialogErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const dialogMessages = PAGE_ERROR_KEYS.map(
        (key) => dialogErrors?.[key],
    ).filter((message): message is string => Boolean(message));

    const requestClose = () => {
        if (processing || submittingRef.current) {
            return;
        }
        if (isDirty) {
            if (!window.confirm(CONFIRM_CLOSE_MESSAGE)) {
                return;
            }
        }
        onOpenChange(false);
    };

    const handleOpenChange = (next: boolean) => {
        if (!next) {
            requestClose();
            return;
        }
        onOpenChange(true);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        submittingRef.current = true;
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
            onFinish: () => {
                submittingRef.current = false;
            },
        } as const;
        if (initial) {
            patch(`/yonetim/sayfalar/${initial.id}`, options);
        } else {
            post('/yonetim/sayfalar', options);
        }
    };

    const busy = processing || locked;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {initial ? 'Sayfayı düzenle' : 'Yeni sayfa'}
                    </DialogTitle>
                    <DialogDescription>
                        Sayfa menüden ayrı bir tanıtım sayfasıdır; kök menü
                        değişmez.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    {dialogMessages.length > 0 ? (
                        <FormErrorSummary messages={dialogMessages} />
                    ) : null}
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="page-title">Sayfa başlığı</Label>
                        <Input
                            id="page-title"
                            type="text"
                            maxLength={160}
                            value={data.title}
                            onChange={(event) =>
                                setData('title', event.target.value)
                            }
                            aria-invalid={Boolean(errors.title)}
                            aria-describedby={
                                errors.title
                                    ? 'page-title-help page-title-error'
                                    : 'page-title-help'
                            }
                            disabled={busy}
                            required
                            className="min-h-[44px]"
                        />
                        <p
                            id="page-title-help"
                            className="text-sm text-muted-foreground"
                        >
                            En fazla 160 karakter. ({data.title.length}/160)
                        </p>
                        <InputError
                            message={errors.title}
                            id="page-title-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="page-slug">Sayfa adresi</Label>
                        <Input
                            id="page-slug"
                            type="text"
                            autoCapitalize="none"
                            autoCorrect="off"
                            spellCheck={false}
                            maxLength={60}
                            value={data.slug}
                            onChange={(event) =>
                                setData('slug', event.target.value)
                            }
                            aria-invalid={Boolean(errors.slug)}
                            aria-describedby={
                                errors.slug
                                    ? 'page-slug-help page-slug-error'
                                    : 'page-slug-help'
                            }
                            disabled={busy}
                            required
                            className="min-h-[44px]"
                        />
                        <p
                            id="page-slug-help"
                            className="text-sm text-muted-foreground"
                        >
                            Küçük harf, rakam ve tire; en fazla 60 karakter.
                            "yonetim" gibi sistem yolları kullanılamaz. (
                            {data.slug.length}/60)
                        </p>
                        <InputError
                            message={errors.slug}
                            id="page-slug-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="page-order">Sıralama</Label>
                        <Input
                            id="page-order"
                            type="number"
                            min={0}
                            step={1}
                            value={data.sort_order}
                            onChange={(event) =>
                                setData(
                                    'sort_order',
                                    Number(event.target.value),
                                )
                            }
                            aria-invalid={Boolean(errors.sort_order)}
                            aria-describedby={
                                errors.sort_order
                                    ? 'page-order-help page-order-error'
                                    : 'page-order-help'
                            }
                            disabled={busy}
                            className="min-h-[44px]"
                        />
                        <p
                            id="page-order-help"
                            className="text-sm text-muted-foreground"
                        >
                            Küçük sayı üstte görünür.
                        </p>
                        <InputError
                            message={errors.sort_order}
                            id="page-order-error"
                        />
                    </div>
                    <div className="flex flex-col gap-2">
                        <div className="flex min-h-[44px] items-center gap-2">
                            <input
                                id="page-published"
                                type="checkbox"
                                checked={data.is_published}
                                onChange={(event) =>
                                    setData(
                                        'is_published',
                                        event.target.checked,
                                    )
                                }
                                aria-describedby={
                                    errors.is_published
                                        ? 'page-published-error'
                                        : undefined
                                }
                                disabled={busy}
                                className="size-4 shrink-0 accent-primary"
                            />
                            <Label htmlFor="page-published">
                                Yayınlansın (kapalıysa yalnızca panelde görünür)
                            </Label>
                        </div>
                        <InputError
                            message={errors.is_published}
                            id="page-published-error"
                        />
                        <div className="flex min-h-[44px] items-center gap-2">
                            <input
                                id="page-nav"
                                type="checkbox"
                                checked={data.show_in_navigation}
                                onChange={(event) =>
                                    setData(
                                        'show_in_navigation',
                                        event.target.checked,
                                    )
                                }
                                aria-describedby={
                                    errors.show_in_navigation
                                        ? 'page-nav-error'
                                        : undefined
                                }
                                disabled={busy}
                                className="size-4 shrink-0 accent-primary"
                            />
                            <Label htmlFor="page-nav">
                                Menü navigasyonunda gösterilsin
                            </Label>
                        </div>
                        <InputError
                            message={errors.show_in_navigation}
                            id="page-nav-error"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={requestClose}
                            disabled={busy}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            Vazgeç
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            {processing
                                ? 'Kaydediliyor'
                                : initial
                                  ? 'Değişiklikleri kaydet'
                                  : 'Sayfayı oluştur'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteConfirm({
    open,
    onOpenChange,
    title,
    description,
    pending,
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    pending: boolean;
    onConfirm: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={pending}
                        className="min-h-[44px]"
                    >
                        Vazgeç
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={onConfirm}
                        disabled={pending}
                        className="min-h-[44px]"
                    >
                        {pending ? 'Siliniyor' : 'Evet, sil'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function PagesIndex({
    tenant,
    owner,
    pages,
    status,
}: PagesIndexProps) {
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {}).filter(
        (message, index, all) => message && all.indexOf(message) === index,
    );

    const sortedPages = useMemo(
        () =>
            [...pages].sort(
                (a, b) => a.sort_order - b.sort_order || a.id - b.id,
            ),
        [pages],
    );

    const [pageDialog, setPageDialog] = useState<{
        open: boolean;
        initial: PageListItem | null;
    }>({ open: false, initial: null });
    const [deleting, setDeleting] = useState<PageListItem | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [reordering, setReordering] = useState<string | null>(null);

    const mutationBusy = deletePending || reordering !== null;
    const anyModalOpen = pageDialog.open || deleting !== null;

    const nextOrder =
        sortedPages.length === 0
            ? 0
            : Math.max(...sortedPages.map((page) => page.sort_order)) + 1;

    const confirmDelete = () => {
        if (!deleting) {
            return;
        }
        router.delete(`/yonetim/sayfalar/${deleting.id}`, {
            preserveScroll: true,
            onStart: () => setDeletePending(true),
            onSuccess: () => setDeleting(null),
            onFinish: () => setDeletePending(false),
        });
    };

    const movePage = (id: number, direction: -1 | 1) => {
        const index = sortedPages.findIndex((page) => page.id === id);
        const target = index + direction;
        if (index < 0 || target < 0 || target >= sortedPages.length) {
            return;
        }
        const ids = sortedPages.map((page) => page.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.patch(
            '/yonetim/sayfalar/siralama',
            { ids },
            {
                preserveScroll: true,
                onStart: () => setReordering(`page-${id}`),
                onFinish: () => setReordering(null),
            },
        );
    };

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title="Sayfalar" />
            <h1 className="text-3xl font-semibold tracking-tight">Sayfalar</h1>
            <p className="mt-2 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                Menüden ayrı tanıtım sayfaları oluşturun. Yayınlanan sayfalar
                aynı tema ile görünür; taslaklar yalnızca panelde kalır.
            </p>

            {status ? (
                <p
                    role="status"
                    className="mt-6 text-sm font-medium text-foreground"
                >
                    {status}
                </p>
            ) : null}

            {anyModalOpen ? null : (
                <div className="mt-6">
                    <FormErrorSummary messages={messages} />
                </div>
            )}

            <Card className="mt-6">
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <CardTitle>Sayfa listesi</CardTitle>
                            <CardDescription>
                                {sortedPages.length === 0
                                    ? 'Henüz sayfa yok.'
                                    : `${sortedPages.length} sayfa. Sıralama yukarı/aşağı ile değişir.`}
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() =>
                                setPageDialog({ open: true, initial: null })
                            }
                            disabled={mutationBusy}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            <Plus />
                            Yeni sayfa
                        </Button>
                    </div>
                </CardHeader>
                <CardContent>
                    {sortedPages.length === 0 ? (
                        <p className="text-sm leading-relaxed break-words text-muted-foreground">
                            Henüz sayfa yok. Yeni sayfa düğmesiyle örneğin
                            Hakkımızda veya İletişim sayfası oluşturun. İçerik
                            bloklarını bir sonraki ekranda ekleyeceksiniz.
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {sortedPages.map((page, position) => (
                                <li
                                    key={page.id}
                                    className="flex flex-col gap-1 rounded-md border border-border p-2"
                                >
                                    <div className="flex min-w-0 flex-col gap-1 px-1 py-1">
                                        <span className="w-full text-sm font-medium break-words">
                                            {page.title}
                                        </span>
                                        <span className="text-xs break-words text-muted-foreground">
                                            /{page.slug}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-1">
                                            {page.is_published ? (
                                                <Badge>Yayında</Badge>
                                            ) : (
                                                <Badge variant="secondary">
                                                    Taslak
                                                </Badge>
                                            )}
                                            {page.show_in_navigation ? (
                                                <Badge variant="outline">
                                                    Navigasyonda
                                                </Badge>
                                            ) : null}
                                            <span className="text-xs text-muted-foreground">
                                                {page.blocks_count} blok
                                            </span>
                                        </span>
                                    </div>
                                    <span className="flex flex-wrap items-center justify-end gap-1 border-t border-border pt-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${page.title} sayfasını yukarı taşı`}
                                            onClick={() =>
                                                movePage(page.id, -1)
                                            }
                                            disabled={
                                                mutationBusy || position === 0
                                            }
                                            className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                        >
                                            <ChevronUp />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${page.title} sayfasını aşağı taşı`}
                                            onClick={() => movePage(page.id, 1)}
                                            disabled={
                                                mutationBusy ||
                                                position ===
                                                    sortedPages.length - 1
                                            }
                                            className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                        >
                                            <ChevronDown />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${page.title} sayfasını düzenle`}
                                            onClick={() =>
                                                setPageDialog({
                                                    open: true,
                                                    initial: page,
                                                })
                                            }
                                            disabled={mutationBusy}
                                            className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                        >
                                            <Pencil />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${page.title} sayfasını sil`}
                                            onClick={() => setDeleting(page)}
                                            disabled={mutationBusy}
                                            className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                        >
                                            <Trash2 />
                                        </Button>
                                        <a
                                            href={`/yonetim/sayfalar/${page.id}`}
                                            aria-label={`${page.title} içeriğini düzenle`}
                                            className="inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-3 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent"
                                        >
                                            İçerik
                                        </a>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            {pageDialog.open ? (
                <PageDialog
                    key={pageDialog.initial?.id ?? 'new'}
                    open={pageDialog.open}
                    onOpenChange={(open) =>
                        setPageDialog((current) => ({ ...current, open }))
                    }
                    initial={pageDialog.initial}
                    nextOrder={nextOrder}
                    locked={mutationBusy}
                />
            ) : null}

            <DeleteConfirm
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeleting(null);
                    }
                }}
                title="Sayfayı sil"
                description={`“${deleting?.title}” sayfasını ve tüm bloklarını silmek istiyor musunuz? Bu işlem geri alınamaz.`}
                pending={deletePending}
                onConfirm={confirmDelete}
            />
        </ManagementLayout>
    );
}
