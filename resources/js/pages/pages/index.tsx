import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronUp, Lock, Plus, Trash2 } from 'lucide-react';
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
import { useTranslation } from '@/lib/i18n/use-translation';
import { QuotaCounter, QuotaLimitNote } from '@/components/subscription/quota';
import { isQuotaFull, type QuotaSlice } from '@/types/subscription';
import {
    EmptyState,
    PageHeader,
    SectionCard,
    StatusNote,
} from '@/components/panel';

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
    pagesEnabled?: boolean;
    quotas?: { pages?: QuotaSlice | null } | null;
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

function useDirtyGuard(
    isDirty: boolean,
    submittingRef: {
        current: boolean;
    },
    leaveMessage: string,
) {
    useEffect(() => {
        if (!isDirty) {
            return;
        }
        const stopNavigation = router.on('before', () => {
            if (submittingRef.current) {
                return;
            }
            if (!window.confirm(leaveMessage)) {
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
    const { t } = useTranslation('pages');
    const { t: tUi } = useTranslation('ui');
    const form = useForm<PageForm>({
        title: initial?.title ?? '',
        slug: initial?.slug ?? '',
        sort_order: initial?.sort_order ?? nextOrder,
        is_published: initial?.is_published ?? false,
        show_in_navigation: initial?.show_in_navigation ?? true,
    });
    const { data, setData, post, patch, processing, errors, isDirty } = form;
    const submittingRef = useRef(false);
    useDirtyGuard(
        isDirty,
        submittingRef,
        tUi('unsaved_leave', {
            defaultValue:
                'Kaydedilmemiş değişiklikler var. Sayfadan ayrılmak istiyor musunuz?',
        }),
    );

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
            if (
                !window.confirm(
                    tUi('confirm_close', {
                        defaultValue:
                            'Kaydedilmemiş değişiklikler var. Kapatmak istiyor musunuz?',
                    }),
                )
            ) {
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
                        {initial
                            ? t('dialog.edit', {
                                  defaultValue: 'Sayfayı düzenle',
                              })
                            : t('dialog.new', {
                                  defaultValue: 'Yeni sayfa',
                              })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('dialog.description', {
                            defaultValue:
                                'Sayfa menüden ayrı bir tanıtım sayfasıdır; kök menü değişmez.',
                        })}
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
                        <Label htmlFor="page-title">
                            {t('dialog.title_label', {
                                defaultValue: 'Sayfa başlığı',
                            })}
                        </Label>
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
                            {t('dialog.title_help', {
                                max: 160,
                                count: data.title.length,
                                defaultValue: `En fazla 160 karakter. (${data.title.length}/160)`,
                            })}
                        </p>
                        <InputError
                            message={errors.title}
                            id="page-title-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="page-slug">
                            {t('dialog.slug_label', {
                                defaultValue: 'Sayfa adresi',
                            })}
                        </Label>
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
                            {t('dialog.slug_help', {
                                max: 60,
                                count: data.slug.length,
                                defaultValue: `Küçük harf, rakam ve tire; en fazla 60 karakter. "yonetim" gibi sistem yolları kullanılamaz. (${data.slug.length}/60)`,
                            })}
                        </p>
                        <InputError
                            message={errors.slug}
                            id="page-slug-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="page-order">
                            {t('order.label', {
                                defaultValue: 'Sıralama',
                            })}
                        </Label>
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
                            {t('order.help', {
                                defaultValue: 'Küçük sayı üstte görünür.',
                            })}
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
                                {t('dialog.published', {
                                    defaultValue:
                                        'Yayınlansın (kapalıysa yalnızca panelde görünür)',
                                })}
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
                                {t('dialog.in_nav', {
                                    defaultValue:
                                        'Menü navigasyonunda gösterilsin',
                                })}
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
                            {tUi('cancel', { defaultValue: 'Vazgeç' })}
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            {processing
                                ? tUi('saving', {
                                      defaultValue: 'Kaydediliyor',
                                  })
                                : initial
                                  ? tUi('save_changes', {
                                        defaultValue: 'Değişiklikleri kaydet',
                                    })
                                  : t('dialog.create', {
                                        defaultValue: 'Sayfayı oluştur',
                                    })}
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
    const { t: tUi } = useTranslation('ui');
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
                        {tUi('cancel', { defaultValue: 'Vazgeç' })}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={onConfirm}
                        disabled={pending}
                        className="min-h-[44px]"
                    >
                        {pending
                            ? tUi('deleting', { defaultValue: 'Siliniyor' })
                            : tUi('yes_delete', {
                                  defaultValue: 'Evet, sil',
                              })}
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
    pagesEnabled,
    quotas,
    status,
}: PagesIndexProps) {
    const { t, tChoice } = useTranslation('pages');
    const { t: tSub } = useTranslation('subscription');
    const { t: tUi } = useTranslation('ui');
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
    const pagesLocked = pagesEnabled === false;
    const pageFull = !pagesLocked && isQuotaFull(quotas?.pages ?? undefined);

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

    if (pagesLocked) {
        return (
            <ManagementLayout tenant={tenant} owner={owner}>
                <Head title={t('head_title', { defaultValue: 'Sayfalar' })} />
                <PageHeader
                    eyebrow={t('header.eyebrow', {
                        defaultValue: 'Yönetim',
                    })}
                    title={t('header.title', { defaultValue: 'Sayfalar' })}
                    description={t('header.description', {
                        defaultValue:
                            'Menüden ayrı tanıtım sayfaları oluşturun. Yayınlanan sayfalar aynı tema ile görünür; taslaklar yalnızca panelde kalır.',
                    })}
                />

                {status ? (
                    <div className="mt-5">
                        <StatusNote>{status}</StatusNote>
                    </div>
                ) : null}

                <div className="mt-6">
                    <SectionCard
                        title={t('locked.title', {
                            defaultValue: 'Tanıtım sayfaları',
                        })}
                        description={t('locked.description', {
                            defaultValue:
                                'Hakkımızda, iletişim ve duyuru sayfalarıyla işletmenizi anlatın.',
                        })}
                    >
                        <EmptyState
                            title={t('locked.empty_title', {
                                defaultValue:
                                    'Sayfa özelliği paketinizde kapalı',
                            })}
                            description={t('locked.empty_desc', {
                                defaultValue:
                                    'Tanıtım sayfalarıyla hikâyenizi, menü dışı duyurularınızı ve iletişim bilgilerinizi aynı temanızla yayınlayabilirsiniz. Bu özellik Plus ve Premium paketlerde açıktır.',
                            })}
                        >
                            <span
                                aria-hidden="true"
                                className="grid size-11 place-items-center rounded-full bg-brand-forest text-brand-lime"
                            >
                                <Lock className="size-5" />
                            </span>
                            <Button type="button" variant="outline" asChild>
                                <Link href="/yonetim/abonelik#planlar">
                                    {tSub('view_in_subscription_short', {
                                        defaultValue:
                                            'Abonelik durumunu Abonelik ekranında gör',
                                    })}
                                </Link>
                            </Button>
                        </EmptyState>
                    </SectionCard>
                </div>
            </ManagementLayout>
        );
    }

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title={t('head_title', { defaultValue: 'Sayfalar' })} />
            <PageHeader
                eyebrow={t('header.eyebrow', { defaultValue: 'Yönetim' })}
                title={t('header.title', { defaultValue: 'Sayfalar' })}
                description={t('header.description', {
                    defaultValue:
                        'Menüden ayrı tanıtım sayfaları oluşturun. Yayınlanan sayfalar aynı tema ile görünür; taslaklar yalnızca panelde kalır.',
                })}
                actions={
                    <Button
                        type="button"
                        onClick={() =>
                            setPageDialog({ open: true, initial: null })
                        }
                        disabled={mutationBusy || pageFull}
                        aria-describedby={
                            pageFull ? 'sayfa-limit-notu' : undefined
                        }
                        className="active:scale-[0.98]"
                    >
                        <Plus />
                        {t('dialog.new', { defaultValue: 'Yeni sayfa' })}
                    </Button>
                }
            />

            {status ? (
                <div className="mt-5">
                    <StatusNote>{status}</StatusNote>
                </div>
            ) : null}

            {anyModalOpen ? null : (
                <div className="mt-5">
                    <FormErrorSummary messages={messages} />
                </div>
            )}

            <div className="mt-6">
                <SectionCard
                    title={t('list.title', {
                        defaultValue: 'Sayfa listesi',
                    })}
                    description={
                        sortedPages.length === 0
                            ? t('list.empty', {
                                  defaultValue: 'Henüz sayfa yok.',
                              })
                            : tChoice('list.count', sortedPages.length, {
                                  count: sortedPages.length,
                                  defaultValue: `${sortedPages.length} sayfa. Sıralama yukarı/aşağı ile değişir.`,
                              })
                    }
                >
                    <div className="mb-3 flex flex-col gap-1">
                        <QuotaCounter
                            slice={quotas?.pages ?? null}
                            noun={t('list.quota_noun', {
                                defaultValue: 'sayfa',
                            })}
                        />
                        <QuotaLimitNote
                            slice={quotas?.pages ?? null}
                            noun={t('list.quota_noun_capital', {
                                defaultValue: 'Sayfa',
                            })}
                            describedById="sayfa-limit-notu"
                        />
                    </div>
                    {sortedPages.length === 0 ? (
                        <EmptyState
                            title={t('list.empty_title', {
                                defaultValue: 'Henüz sayfa yok',
                            })}
                            description={t('list.empty_desc', {
                                defaultValue:
                                    'Örneğin Hakkımızda veya İletişim sayfası oluşturun. İçerik bloklarını düzenleme ekranında ekleyeceksiniz.',
                            })}
                        >
                            <Button
                                type="button"
                                onClick={() =>
                                    setPageDialog({ open: true, initial: null })
                                }
                                disabled={mutationBusy || pageFull}
                                aria-describedby={
                                    pageFull ? 'sayfa-limit-notu' : undefined
                                }
                                className="active:scale-[0.98]"
                            >
                                <Plus />
                                {t('dialog.new', {
                                    defaultValue: 'Yeni sayfa',
                                })}
                            </Button>
                        </EmptyState>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {sortedPages.map((page, position) => (
                                <li
                                    key={page.id}
                                    className="flex flex-col gap-3 rounded-[12px] border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="text-[15px] font-semibold break-words">
                                            {page.title}
                                        </p>
                                        <p className="mt-0.5 text-[13px] break-all text-muted-foreground tabular-nums">
                                            /{page.slug}
                                        </p>
                                        <p className="mt-2 flex flex-wrap items-center gap-1.5">
                                            {page.is_published ? (
                                                <Badge>
                                                    {t('badges.published', {
                                                        defaultValue: 'Yayında',
                                                    })}
                                                </Badge>
                                            ) : (
                                                <Badge variant="secondary">
                                                    {t('badges.draft', {
                                                        defaultValue: 'Taslak',
                                                    })}
                                                </Badge>
                                            )}
                                            {page.show_in_navigation ? (
                                                <Badge variant="outline">
                                                    {t('badges.in_nav', {
                                                        defaultValue:
                                                            'Navigasyonda',
                                                    })}
                                                </Badge>
                                            ) : null}
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {tChoice(
                                                    'badges.blocks',
                                                    page.blocks_count,
                                                    {
                                                        count: page.blocks_count,
                                                        defaultValue: `${page.blocks_count} blok`,
                                                    },
                                                )}
                                            </span>
                                        </p>
                                    </div>
                                    <span className="flex flex-wrap items-center gap-1 border-t border-border pt-3 sm:justify-end sm:border-t-0 sm:pt-0">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t('aria.page_up', {
                                                title: page.title,
                                                defaultValue: `${page.title} sayfasını yukarı taşı`,
                                            })}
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
                                            aria-label={t('aria.page_down', {
                                                title: page.title,
                                                defaultValue: `${page.title} sayfasını aşağı taşı`,
                                            })}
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
                                            variant="outline"
                                            size="sm"
                                            asChild
                                            className="min-h-[44px]"
                                        >
                                            <Link
                                                href={`/yonetim/sayfalar/${page.id}`}
                                                aria-label={t(
                                                    'aria.page_edit',
                                                    {
                                                        title: page.title,
                                                        defaultValue: `${page.title} sayfasını düzenle`,
                                                    },
                                                )}
                                            >
                                                {tUi('edit', {
                                                    defaultValue: 'Düzenle',
                                                })}
                                            </Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t('aria.page_delete', {
                                                title: page.title,
                                                defaultValue: `${page.title} sayfasını sil`,
                                            })}
                                            onClick={() => setDeleting(page)}
                                            disabled={mutationBusy}
                                            className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>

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
                title={t('delete.title', {
                    defaultValue: 'Sayfayı sil',
                })}
                description={t('delete.description', {
                    title: deleting?.title ?? '',
                    defaultValue: `“${deleting?.title}” sayfasını ve tüm bloklarını silmek istiyor musunuz? Bu işlem geri alınamaz.`,
                })}
                pending={deletePending}
                onConfirm={confirmDelete}
            />
        </ManagementLayout>
    );
}
