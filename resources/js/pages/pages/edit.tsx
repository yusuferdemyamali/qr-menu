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

type BlockType = 'heading' | 'text' | 'image' | 'gallery';

type PageBlock = {
    id: number;
    type: BlockType;
    data: {
        text?: string;
        level?: number;
        alt?: string;
        caption?: string | null;
        items?: { alt: string; caption?: string | null }[];
    };
    sort_order: number;
    image_urls: string[];
};

type PageDetail = {
    id: number;
    title: string;
    slug: string;
    is_published: boolean;
    show_in_navigation: boolean;
    sort_order: number;
    blocks: PageBlock[];
};

type PageEditProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    page: PageDetail;
    status?: string | null;
};

type PageMetaForm = {
    title: string;
    slug: string;
    sort_order: number;
    is_published: boolean;
    show_in_navigation: boolean;
};

type BlockDataPayload =
    | { text: string; level: number }
    | { text: string }
    | { alt: string; caption: string }
    | { items: { alt: string; caption: string }[] };

type BlockRequestForm = {
    type: BlockType;
    sort_order: number;
    data: BlockDataPayload;
    image: File | null;
    images: File[];
    _method: string;
};

const FILE_ACCEPT = 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp';

const CONFIRM_CLOSE_MESSAGE =
    'Kaydedilmemiş değişiklikler var. Kapatmak istiyor musunuz?';

const SELECT_CLASS =
    'flex min-h-[44px] w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm';

const TEXTAREA_CLASS =
    'flex min-h-[96px] w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm';

const BLOCK_LABELS: Record<BlockType, string> = {
    heading: 'Başlık',
    text: 'Metin',
    image: 'Görsel',
    gallery: 'Galeri',
};

function useDirtyGuard(
    isDirty: boolean,
    submittingRef: { current: boolean },
    message = 'Kaydedilmemiş değişiklikler var. Sayfadan ayrılmak istiyor musunuz?',
) {
    useEffect(() => {
        if (!isDirty) {
            return;
        }
        const stopNavigation = router.on('before', () => {
            if (submittingRef.current) {
                return;
            }
            if (!window.confirm(message)) {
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
    }, [isDirty, submittingRef, message]);
}

function defaultDataForType(type: BlockType): BlockDataPayload {
    if (type === 'heading') {
        return { text: '', level: 2 };
    }
    if (type === 'text') {
        return { text: '' };
    }
    if (type === 'image') {
        return { alt: '', caption: '' };
    }
    return { items: [{ alt: '', caption: '' }] };
}

function strippedDataForEdit(block: PageBlock): BlockDataPayload {
    const data = block.data ?? {};
    if (block.type === 'heading') {
        return {
            text: typeof data.text === 'string' ? data.text : '',
            level: data.level === 3 ? 3 : 2,
        };
    }
    if (block.type === 'text') {
        return { text: typeof data.text === 'string' ? data.text : '' };
    }
    if (block.type === 'image') {
        return {
            alt: typeof data.alt === 'string' ? data.alt : '',
            caption: typeof data.caption === 'string' ? data.caption : '',
        };
    }
    const rawItems = Array.isArray(data.items) ? data.items : [];
    let items = rawItems.slice(0, 12).map((item) => ({
        alt: typeof item?.alt === 'string' ? item.alt : '',
        caption: typeof item?.caption === 'string' ? item.caption : '',
    }));
    if (items.length === 0 && block.image_urls.length > 0) {
        items = block.image_urls
            .slice(0, 12)
            .map(() => ({ alt: '', caption: '' }));
    }
    if (items.length === 0) {
        items = [{ alt: '', caption: '' }];
    }
    return { items };
}

function blockSummary(block: PageBlock): string {
    const data = block.data ?? {};
    if (block.type === 'heading') {
        const text = typeof data.text === 'string' ? data.text : '';
        return text === '' ? 'Boş başlık' : text.slice(0, 120);
    }
    if (block.type === 'text') {
        const text = typeof data.text === 'string' ? data.text : '';
        return text === '' ? 'Boş metin' : text.slice(0, 120);
    }
    if (block.type === 'image') {
        const alt = typeof data.alt === 'string' ? data.alt : '';
        return alt === '' ? 'Alt metni yok' : alt.slice(0, 120);
    }
    const items = Array.isArray(data.items) ? data.items : [];
    const storedCount = block.image_urls.filter((url) => url !== '').length;
    return `${storedCount} görsel, ${items.length} açıklama`;
}

function BlockDialog({
    open,
    onOpenChange,
    pageId,
    initial,
    defaultType,
    nextOrder,
    locked,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    pageId: number;
    initial: PageBlock | null;
    defaultType: BlockType;
    nextOrder: number;
    locked: boolean;
}) {
    const isEdit = initial !== null;
    const resolvedType: BlockType = initial?.type ?? defaultType;

    const form = useForm<BlockRequestForm>({
        type: resolvedType,
        sort_order: initial?.sort_order ?? nextOrder,
        data: initial
            ? strippedDataForEdit(initial)
            : defaultDataForType(resolvedType),
        image: null,
        images: [],
        _method: initial ? 'patch' : 'post',
    });
    const { data, setData, post, processing, errors, isDirty } = form;
    const submittingRef = useRef(false);
    const imageRef = useRef<HTMLInputElement>(null);
    const galleryRef = useRef<HTMLInputElement>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const [galleryPreviews, setGalleryPreviews] = useState<string[]>([]);
    useDirtyGuard(isDirty, submittingRef);

    const dialogErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const dialogMessages = Object.entries(dialogErrors ?? {})
        .filter(
            ([key]) =>
                key === 'type' ||
                key.startsWith('data') ||
                key === 'sort_order' ||
                key === 'image' ||
                key.startsWith('images'),
        )
        .map(([, message]) => message)
        .filter(
            (message, index, all) => message && all.indexOf(message) === index,
        );

    useEffect(() => {
        if (!data.image) {
            setImagePreview(null);
            return;
        }
        const url = URL.createObjectURL(data.image);
        setImagePreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.image]);

    useEffect(() => {
        if (data.images.length === 0) {
            setGalleryPreviews([]);
            return;
        }
        const urls = data.images.map((file) => URL.createObjectURL(file));
        setGalleryPreviews(urls);
        return () => {
            urls.forEach((url) => URL.revokeObjectURL(url));
        };
    }, [data.images]);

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

    const changeType = (next: BlockType) => {
        setData('type', next);
        setData('data', defaultDataForType(next));
        setData('image', null);
        setData('images', []);
        if (imageRef.current) {
            imageRef.current.value = '';
        }
        if (galleryRef.current) {
            galleryRef.current.value = '';
        }
    };

    const galleryItems = useMemo(() => {
        const raw = (
            data.data as { items?: { alt: string; caption: string }[] }
        )?.items;
        return Array.isArray(raw) ? raw : [];
    }, [data.data]);

    const setGalleryItems = (items: { alt: string; caption: string }[]) => {
        setData('data', { items });
    };

    const savedImageUrls = useMemo(
        () =>
            (initial?.image_urls ?? []).filter(
                (url): url is string => typeof url === 'string' && url !== '',
            ),
        [initial],
    );

    const headingText =
        typeof (data.data as { text?: unknown })?.text === 'string'
            ? String((data.data as { text: string }).text)
            : '';
    const headingLevel =
        (data.data as { level?: unknown })?.level === 3 ? 3 : 2;
    const textBody =
        typeof (data.data as { text?: unknown })?.text === 'string'
            ? String((data.data as { text: string }).text)
            : '';
    const imageAlt =
        typeof (data.data as { alt?: unknown })?.alt === 'string'
            ? String((data.data as { alt: string }).alt)
            : '';
    const imageCaption =
        typeof (data.data as { caption?: unknown })?.caption === 'string'
            ? String((data.data as { caption: string }).caption)
            : '';

    const galleryCountMismatch =
        data.type === 'gallery' &&
        data.images.length > 0 &&
        data.images.length !== galleryItems.length;

    const galleryUploadErrors = Object.entries(dialogErrors ?? {})
        .filter(([key]) => key.startsWith('images.'))
        .map(([, message]) => message);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        submittingRef.current = true;
        const url = initial
            ? `/yonetim/sayfalar/${pageId}/bloklar/${initial.id}`
            : `/yonetim/sayfalar/${pageId}/bloklar`;
        post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
            onFinish: () => {
                submittingRef.current = false;
            },
        });
    };

    const busy = processing || locked;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {initial
                            ? `${BLOCK_LABELS[initial.type]} bloğunu düzenle`
                            : 'Yeni içerik bloğu'}
                    </DialogTitle>
                    <DialogDescription>
                        Başlık, metin, görsel veya galeri ekleyin. Bloklar
                        yukarı/aşağı düğmeleriyle sıralanır.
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

                    {isEdit && initial ? (
                        <p className="text-sm break-words text-muted-foreground">
                            Tür:{' '}
                            <Badge variant="secondary">
                                {BLOCK_LABELS[initial.type]}
                            </Badge>{' '}
                            Tür sonradan değiştirilemez.
                        </p>
                    ) : (
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="block-type">Blok türü</Label>
                            <select
                                id="block-type"
                                value={data.type}
                                onChange={(event) =>
                                    changeType(event.target.value as BlockType)
                                }
                                aria-invalid={Boolean(errors.type)}
                                aria-describedby={
                                    errors.type
                                        ? 'block-type-error'
                                        : 'block-type-help'
                                }
                                disabled={busy}
                                className={SELECT_CLASS}
                            >
                                <option value="heading">Başlık</option>
                                <option value="text">Metin</option>
                                <option value="image">Görsel</option>
                                <option value="gallery">Galeri</option>
                            </select>
                            <p
                                id="block-type-help"
                                className="text-sm text-muted-foreground"
                            >
                                Görsel ve galeri için dosya yüklenir; metin
                                alanlarında HTML çalışmaz.
                            </p>
                            <InputError
                                message={errors.type}
                                id="block-type-error"
                            />
                        </div>
                    )}

                    {data.type === 'heading' ? (
                        <>
                            <div className="flex min-w-0 flex-col gap-2">
                                <Label htmlFor="block-heading-text">
                                    Başlık metni
                                </Label>
                                <Input
                                    id="block-heading-text"
                                    type="text"
                                    maxLength={200}
                                    value={headingText}
                                    onChange={(event) =>
                                        setData('data', {
                                            text: event.target.value,
                                            level: headingLevel,
                                        })
                                    }
                                    aria-invalid={Boolean(errors['data.text'])}
                                    aria-describedby={
                                        errors['data.text']
                                            ? 'block-heading-help block-heading-error'
                                            : 'block-heading-help'
                                    }
                                    disabled={busy}
                                    required
                                    className="min-h-[44px]"
                                />
                                <p
                                    id="block-heading-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    En fazla 200 karakter. ({headingText.length}
                                    /200)
                                </p>
                                <InputError
                                    message={errors['data.text']}
                                    id="block-heading-error"
                                />
                            </div>
                            <div className="flex min-w-0 flex-col gap-2">
                                <Label htmlFor="block-heading-level">
                                    Başlık düzeyi
                                </Label>
                                <select
                                    id="block-heading-level"
                                    value={headingLevel}
                                    onChange={(event) =>
                                        setData('data', {
                                            text: headingText,
                                            level: Number(event.target.value),
                                        })
                                    }
                                    aria-invalid={Boolean(errors['data.level'])}
                                    aria-describedby={
                                        errors['data.level']
                                            ? 'block-heading-level-error'
                                            : undefined
                                    }
                                    disabled={busy}
                                    className={SELECT_CLASS}
                                >
                                    <option value={2}>
                                        H2 — bölüm başlığı
                                    </option>
                                    <option value={3}>H3 — alt başlık</option>
                                </select>
                                <InputError
                                    message={errors['data.level']}
                                    id="block-heading-level-error"
                                />
                            </div>
                        </>
                    ) : null}

                    {data.type === 'text' ? (
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="block-text-body">Metin</Label>
                            <textarea
                                id="block-text-body"
                                rows={5}
                                maxLength={5000}
                                value={textBody}
                                onChange={(event) =>
                                    setData('data', {
                                        text: event.target.value,
                                    })
                                }
                                aria-invalid={Boolean(errors['data.text'])}
                                aria-describedby={
                                    errors['data.text']
                                        ? 'block-text-help block-text-error'
                                        : 'block-text-help'
                                }
                                disabled={busy}
                                placeholder="Sayfa metnini yazın"
                                className={TEXTAREA_CLASS}
                            />
                            <p
                                id="block-text-help"
                                className="text-sm text-muted-foreground"
                            >
                                En fazla 5000 karakter. ({textBody.length}/5000)
                                Satır sonları korunur, HTML çalışmaz.
                            </p>
                            <InputError
                                message={errors['data.text']}
                                id="block-text-error"
                            />
                        </div>
                    ) : null}

                    {data.type === 'image' ? (
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="block-image-alt">
                                Alternatif metin
                            </Label>
                            <Input
                                id="block-image-alt"
                                type="text"
                                maxLength={200}
                                value={imageAlt}
                                onChange={(event) =>
                                    setData('data', {
                                        alt: event.target.value,
                                        caption: imageCaption,
                                    })
                                }
                                aria-invalid={Boolean(errors['data.alt'])}
                                aria-describedby={
                                    errors['data.alt']
                                        ? 'block-image-alt-help block-image-alt-error'
                                        : 'block-image-alt-help'
                                }
                                disabled={busy}
                                required
                                className="min-h-[44px]"
                            />
                            <p
                                id="block-image-alt-help"
                                className="text-sm text-muted-foreground"
                            >
                                En fazla 200 karakter. ({imageAlt.length}/200)
                            </p>
                            <InputError
                                message={errors['data.alt']}
                                id="block-image-alt-error"
                            />
                            <Label htmlFor="block-image-caption">
                                Açıklama (isteğe bağlı)
                            </Label>
                            <Input
                                id="block-image-caption"
                                type="text"
                                maxLength={300}
                                value={imageCaption}
                                onChange={(event) =>
                                    setData('data', {
                                        alt: imageAlt,
                                        caption: event.target.value,
                                    })
                                }
                                aria-invalid={Boolean(errors['data.caption'])}
                                aria-describedby={
                                    errors['data.caption']
                                        ? 'block-image-caption-help block-image-caption-error'
                                        : 'block-image-caption-help'
                                }
                                disabled={busy}
                                className="min-h-[44px]"
                            />
                            <p
                                id="block-image-caption-help"
                                className="text-sm text-muted-foreground"
                            >
                                En fazla 300 karakter. ({imageCaption.length}
                                /300)
                            </p>
                            <InputError
                                message={errors['data.caption']}
                                id="block-image-caption-error"
                            />
                            {imagePreview ? (
                                <img
                                    src={imagePreview}
                                    alt="Seçilen yeni görsel önizlemesi"
                                    className="h-24 w-full rounded-md border border-border object-cover"
                                />
                            ) : savedImageUrls[0] ? (
                                <img
                                    src={savedImageUrls[0]}
                                    alt="Kayıtlı blok görseli"
                                    className="h-24 w-full rounded-md border border-border object-cover"
                                />
                            ) : (
                                <p className="text-sm break-words text-muted-foreground">
                                    Henüz görsel yok.
                                </p>
                            )}
                            <Label htmlFor="block-image-file">
                                Görsel dosyası
                            </Label>
                            <Input
                                id="block-image-file"
                                ref={imageRef}
                                type="file"
                                accept={FILE_ACCEPT}
                                onChange={(event) => {
                                    const file =
                                        event.target.files?.[0] ?? null;
                                    setData('image', file);
                                }}
                                aria-invalid={Boolean(errors.image)}
                                aria-describedby="block-image-file-help"
                                disabled={busy}
                            />
                            <p
                                id="block-image-file-help"
                                className="text-sm text-muted-foreground"
                            >
                                JPG, PNG veya WebP. En fazla 2 MB.
                                {isEdit
                                    ? ' Yeni dosya seçmezseniz mevcut görsel korunur.'
                                    : ' Oluştururken görsel zorunludur.'}
                            </p>
                            <InputError message={errors.image} />
                        </div>
                    ) : null}

                    {data.type === 'gallery' ? (
                        <div className="flex min-w-0 flex-col gap-2">
                            <p className="rounded-md border border-border bg-muted px-3 py-2 text-sm leading-relaxed break-words text-muted-foreground">
                                Galeri değişimi tüm görselleri değiştirir: yeni
                                dosya seçerseniz kayıtlı galerinin tamamı
                                silinir ve seçtikleriniz kaydedilir. Dosya
                                seçmezseniz mevcut galeri aynen korunur. Öğe
                                sayısı ile dosya sayısı eşleşmelidir.
                            </p>
                            {savedImageUrls.length > 0 ? (
                                <div className="flex flex-wrap gap-2">
                                    {savedImageUrls.slice(0, 6).map((url) => (
                                        <img
                                            key={url}
                                            src={url}
                                            alt=""
                                            className="h-14 w-14 rounded-md border border-border object-cover"
                                        />
                                    ))}
                                    {savedImageUrls.length > 6 ? (
                                        <span className="inline-flex h-14 min-w-[44px] items-center justify-center rounded-md border border-border px-2 text-xs text-muted-foreground">
                                            +{savedImageUrls.length - 6}
                                        </span>
                                    ) : null}
                                </div>
                            ) : null}
                            {galleryPreviews.length > 0 ? (
                                <div className="flex flex-wrap gap-2">
                                    {galleryPreviews.map((url, index) => (
                                        <img
                                            key={`${url}-${index}`}
                                            src={url}
                                            alt={`Seçilen yeni galeri görseli ${index + 1}`}
                                            className="h-14 w-14 rounded-md border border-border object-cover"
                                        />
                                    ))}
                                </div>
                            ) : null}
                            <Label htmlFor="block-gallery-files">
                                Galeri dosyaları
                            </Label>
                            <Input
                                id="block-gallery-files"
                                ref={galleryRef}
                                type="file"
                                accept={FILE_ACCEPT}
                                multiple
                                onChange={(event) => {
                                    const files = event.target.files
                                        ? Array.from(event.target.files)
                                        : [];
                                    setData('images', files);
                                }}
                                aria-invalid={Boolean(
                                    errors.images ||
                                    errors['data.items'] ||
                                    galleryUploadErrors.length > 0,
                                )}
                                aria-describedby={
                                    errors.images ||
                                    errors['data.items'] ||
                                    galleryUploadErrors.length > 0
                                        ? 'block-gallery-files-help block-gallery-files-error block-gallery-items-error'
                                        : 'block-gallery-files-help'
                                }
                                disabled={busy}
                            />
                            <p
                                id="block-gallery-files-help"
                                className="text-sm text-muted-foreground"
                            >
                                En fazla 12 görsel; her biri JPG, PNG veya WebP,
                                en fazla 2 MB.
                                {isEdit
                                    ? ''
                                    : ' Oluştururken en az bir görsel zorunludur.'}
                            </p>
                            <InputError
                                message={errors.images}
                                id="block-gallery-files-error"
                            />
                            <InputError
                                message={errors['data.items']}
                                id="block-gallery-items-error"
                            />
                            {galleryUploadErrors.map((message, position) => (
                                <p
                                    key={position}
                                    role="alert"
                                    className="text-sm text-red-600 dark:text-red-400"
                                >
                                    {message}
                                </p>
                            ))}
                            {galleryCountMismatch ? (
                                <p
                                    role="alert"
                                    className="text-sm text-red-600 dark:text-red-400"
                                >
                                    Seçilen dosya sayısı ({data.images.length})
                                    öğe sayısıyla ({galleryItems.length})
                                    eşleşmeli.
                                </p>
                            ) : null}
                            <div className="flex flex-col gap-3">
                                {galleryItems.map((item, index) => {
                                    const itemAltError =
                                        dialogErrors?.[
                                            `data.items.${index}.alt`
                                        ];
                                    const itemCaptionError =
                                        dialogErrors?.[
                                            `data.items.${index}.caption`
                                        ];
                                    return (
                                        <div
                                            key={index}
                                            className="flex min-w-0 flex-col gap-2 rounded-md border border-border p-2"
                                        >
                                            <p className="text-sm font-medium">
                                                {index + 1}. öğe
                                            </p>
                                            <Label
                                                htmlFor={`gallery-alt-${index}`}
                                            >
                                                Alternatif metin
                                            </Label>
                                            <Input
                                                id={`gallery-alt-${index}`}
                                                type="text"
                                                maxLength={200}
                                                value={item.alt}
                                                onChange={(event) => {
                                                    const next = [
                                                        ...galleryItems,
                                                    ];
                                                    next[index] = {
                                                        ...next[index],
                                                        alt: event.target.value,
                                                    };
                                                    setGalleryItems(next);
                                                }}
                                                aria-invalid={Boolean(
                                                    itemAltError,
                                                )}
                                                aria-describedby={
                                                    itemAltError
                                                        ? `gallery-alt-${index}-error`
                                                        : undefined
                                                }
                                                disabled={busy}
                                                required
                                                className="min-h-[44px]"
                                            />
                                            <InputError
                                                message={itemAltError}
                                                id={`gallery-alt-${index}-error`}
                                            />
                                            <Label
                                                htmlFor={`gallery-caption-${index}`}
                                            >
                                                Açıklama (isteğe bağlı)
                                            </Label>
                                            <Input
                                                id={`gallery-caption-${index}`}
                                                type="text"
                                                maxLength={300}
                                                value={item.caption}
                                                onChange={(event) => {
                                                    const next = [
                                                        ...galleryItems,
                                                    ];
                                                    next[index] = {
                                                        ...next[index],
                                                        caption:
                                                            event.target.value,
                                                    };
                                                    setGalleryItems(next);
                                                }}
                                                aria-invalid={Boolean(
                                                    itemCaptionError,
                                                )}
                                                aria-describedby={
                                                    itemCaptionError
                                                        ? `gallery-caption-${index}-error`
                                                        : undefined
                                                }
                                                disabled={busy}
                                                className="min-h-[44px]"
                                            />
                                            <InputError
                                                message={itemCaptionError}
                                                id={`gallery-caption-${index}-error`}
                                            />
                                            <div>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setGalleryItems(
                                                            galleryItems.filter(
                                                                (_, position) =>
                                                                    position !==
                                                                    index,
                                                            ),
                                                        )
                                                    }
                                                    disabled={
                                                        busy ||
                                                        galleryItems.length <= 1
                                                    }
                                                    className="min-h-[44px]"
                                                >
                                                    Öğeyi kaldır
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        if (galleryItems.length >= 12) {
                                            return;
                                        }
                                        setGalleryItems([
                                            ...galleryItems,
                                            { alt: '', caption: '' },
                                        ]);
                                    }}
                                    disabled={busy || galleryItems.length >= 12}
                                    className="min-h-[44px] active:scale-[0.98]"
                                >
                                    <Plus />
                                    Açıklama satırı ekle ({galleryItems.length}
                                    /12)
                                </Button>
                            </div>
                        </div>
                    ) : null}

                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="block-order">Sıralama</Label>
                        <Input
                            id="block-order"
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
                                    ? 'block-order-help block-order-error'
                                    : 'block-order-help'
                            }
                            disabled={busy}
                            className="min-h-[44px]"
                        />
                        <p
                            id="block-order-help"
                            className="text-sm text-muted-foreground"
                        >
                            Küçük sayı üstte görünür.
                        </p>
                        <InputError
                            message={errors.sort_order}
                            id="block-order-error"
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
                                  : 'Bloğu ekle'}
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

export default function PageEdit({
    tenant,
    owner,
    page,
    status,
}: PageEditProps) {
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const metaMessages = [
        pageErrors?.title,
        pageErrors?.slug,
        pageErrors?.sort_order,
        pageErrors?.is_published,
        pageErrors?.show_in_navigation,
    ].filter((message): message is string => Boolean(message));

    const meta = useForm<PageMetaForm>({
        title: page.title,
        slug: page.slug,
        sort_order: page.sort_order,
        is_published: page.is_published,
        show_in_navigation: page.show_in_navigation,
    });
    const metaSubmittingRef = useRef(false);
    useDirtyGuard(
        meta.isDirty,
        metaSubmittingRef,
        'Kaydedilmemiş sayfa bilgileri var. Devam ederseniz bu değişiklikler kaybolur. Devam edilsin mi?',
    );

    const sortedBlocks = useMemo(
        () =>
            [...page.blocks].sort(
                (a, b) => a.sort_order - b.sort_order || a.id - b.id,
            ),
        [page.blocks],
    );

    const [blockDialog, setBlockDialog] = useState<{
        open: boolean;
        initial: PageBlock | null;
        defaultType: BlockType;
    }>({ open: false, initial: null, defaultType: 'heading' });
    const [deletingBlock, setDeletingBlock] = useState<PageBlock | null>(null);
    const [confirmDeletePage, setConfirmDeletePage] = useState(false);
    const [deletePending, setDeletePending] = useState(false);
    const [reordering, setReordering] = useState<string | null>(null);

    const mutationBusy =
        meta.processing || deletePending || reordering !== null;
    const nextBlockOrder =
        sortedBlocks.length === 0
            ? 0
            : Math.max(...sortedBlocks.map((block) => block.sort_order)) + 1;

    const submitMeta: FormEventHandler = (event) => {
        event.preventDefault();
        metaSubmittingRef.current = true;
        meta.patch(`/yonetim/sayfalar/${page.id}`, {
            preserveScroll: true,
            onSuccess: (response) => {
                const fresh = (
                    response.props as unknown as {
                        page: PageDetail;
                    }
                ).page;
                const next: PageMetaForm = {
                    title: fresh.title,
                    slug: fresh.slug,
                    sort_order: fresh.sort_order,
                    is_published: fresh.is_published,
                    show_in_navigation: fresh.show_in_navigation,
                };
                meta.setDefaults(next);
                meta.setData(next);
            },
            onFinish: () => {
                metaSubmittingRef.current = false;
            },
        });
    };

    const confirmDeleteBlock = () => {
        if (!deletingBlock) {
            return;
        }
        router.delete(
            `/yonetim/sayfalar/${page.id}/bloklar/${deletingBlock.id}`,
            {
                preserveScroll: true,
                onStart: () => setDeletePending(true),
                onSuccess: () => setDeletingBlock(null),
                onFinish: () => setDeletePending(false),
            },
        );
    };

    const confirmDeleteCurrentPage = () => {
        router.delete(`/yonetim/sayfalar/${page.id}`, {
            preserveScroll: true,
            onStart: () => setDeletePending(true),
            onFinish: () => setDeletePending(false),
        });
    };

    const moveBlock = (id: number, direction: -1 | 1) => {
        const index = sortedBlocks.findIndex((block) => block.id === id);
        const target = index + direction;
        if (index < 0 || target < 0 || target >= sortedBlocks.length) {
            return;
        }
        const ids = sortedBlocks.map((block) => block.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.patch(
            `/yonetim/sayfalar/${page.id}/bloklar/siralama`,
            { ids },
            {
                preserveScroll: true,
                onStart: () => setReordering(`block-${id}`),
                onFinish: () => setReordering(null),
            },
        );
    };

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title={`${page.title} — Sayfa düzenle`} />
            <a
                href="/yonetim/sayfalar"
                className="inline-flex min-h-[44px] items-center text-sm underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:opacity-70"
            >
                ← Sayfa listesine dön
            </a>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight break-words">
                {page.title}
            </h1>
            <p className="mt-2 max-w-[65ch] text-base leading-relaxed break-words text-muted-foreground">
                /{page.slug}{' '}
                {page.is_published ? (
                    <>
                        Yayında.{' '}
                        <a
                            href={`/${page.slug}`}
                            className="underline underline-offset-4 active:opacity-70"
                        >
                            Yayınlanan sayfayı gör
                        </a>
                    </>
                ) : (
                    'Taslak — yayınlanınca bu adreste görünür.'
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
                <FormErrorSummary messages={metaMessages} />
            </div>

            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>Sayfa bilgileri</CardTitle>
                    <CardDescription>
                        Başlık ve adres yayınlanan sayfada görünür.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={submitMeta}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="edit-title">Sayfa başlığı</Label>
                            <Input
                                id="edit-title"
                                type="text"
                                maxLength={160}
                                value={meta.data.title}
                                onChange={(event) =>
                                    meta.setData('title', event.target.value)
                                }
                                aria-invalid={Boolean(pageErrors?.title)}
                                aria-describedby={
                                    pageErrors?.title
                                        ? 'edit-title-error'
                                        : undefined
                                }
                                disabled={mutationBusy}
                                required
                                className="min-h-[44px]"
                            />
                            <InputError
                                message={pageErrors?.title}
                                id="edit-title-error"
                            />
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="edit-slug">Sayfa adresi</Label>
                            <Input
                                id="edit-slug"
                                type="text"
                                autoCapitalize="none"
                                autoCorrect="off"
                                spellCheck={false}
                                maxLength={60}
                                value={meta.data.slug}
                                onChange={(event) =>
                                    meta.setData('slug', event.target.value)
                                }
                                aria-invalid={Boolean(pageErrors?.slug)}
                                aria-describedby="edit-slug-help"
                                disabled={mutationBusy}
                                required
                                className="min-h-[44px]"
                            />
                            <p
                                id="edit-slug-help"
                                className="text-sm text-muted-foreground"
                            >
                                Küçük harf, rakam ve tire; en fazla 60 karakter.
                                "yonetim" gibi sistem yolları kullanılamaz.
                            </p>
                            <InputError
                                message={pageErrors?.slug}
                                id="edit-slug-error"
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex min-w-0 flex-col gap-2">
                                <Label htmlFor="edit-order">Sıralama</Label>
                                <Input
                                    id="edit-order"
                                    type="number"
                                    min={0}
                                    step={1}
                                    value={meta.data.sort_order}
                                    onChange={(event) =>
                                        meta.setData(
                                            'sort_order',
                                            Number(event.target.value),
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        pageErrors?.sort_order,
                                    )}
                                    aria-describedby={
                                        pageErrors?.sort_order
                                            ? 'edit-order-error'
                                            : undefined
                                    }
                                    disabled={mutationBusy}
                                    className="min-h-[44px]"
                                />
                                <InputError
                                    message={pageErrors?.sort_order}
                                    id="edit-order-error"
                                />
                            </div>
                            <div className="flex flex-col justify-end gap-2">
                                <div className="flex min-h-[44px] items-center gap-2">
                                    <input
                                        id="edit-published"
                                        type="checkbox"
                                        checked={meta.data.is_published}
                                        onChange={(event) =>
                                            meta.setData(
                                                'is_published',
                                                event.target.checked,
                                            )
                                        }
                                        disabled={mutationBusy}
                                        className="size-4 shrink-0 accent-primary"
                                    />
                                    <Label htmlFor="edit-published">
                                        Yayınlansın
                                    </Label>
                                </div>
                                <div className="flex min-h-[44px] items-center gap-2">
                                    <input
                                        id="edit-nav"
                                        type="checkbox"
                                        checked={meta.data.show_in_navigation}
                                        onChange={(event) =>
                                            meta.setData(
                                                'show_in_navigation',
                                                event.target.checked,
                                            )
                                        }
                                        disabled={mutationBusy}
                                        className="size-4 shrink-0 accent-primary"
                                    />
                                    <Label htmlFor="edit-nav">
                                        Navigasyonda gösterilsin
                                    </Label>
                                </div>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-3">
                            <Button
                                type="submit"
                                disabled={mutationBusy || !meta.isDirty}
                                className="min-h-[44px] active:scale-[0.98]"
                            >
                                {meta.processing
                                    ? 'Kaydediliyor'
                                    : 'Sayfa bilgisini kaydet'}
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() => setConfirmDeletePage(true)}
                                disabled={mutationBusy}
                                className="min-h-[44px]"
                            >
                                Sayfayı sil
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card className="mt-6">
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <CardTitle>İçerik blokları</CardTitle>
                            <CardDescription>
                                {sortedBlocks.length === 0
                                    ? 'Henüz blok yok.'
                                    : `${sortedBlocks.length} blok. Sıralama yukarı/aşağı ile değişir.`}
                            </CardDescription>
                        </div>
                    </div>
                    <div className="mt-3 flex flex-wrap gap-2">
                        {(
                            [
                                'heading',
                                'text',
                                'image',
                                'gallery',
                            ] as BlockType[]
                        ).map((type) => (
                            <Button
                                key={type}
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setBlockDialog({
                                        open: true,
                                        initial: null,
                                        defaultType: type,
                                    })
                                }
                                disabled={mutationBusy}
                                className="min-h-[44px] active:scale-[0.98]"
                            >
                                <Plus />
                                {BLOCK_LABELS[type]} ekle
                            </Button>
                        ))}
                    </div>
                </CardHeader>
                <CardContent>
                    {sortedBlocks.length === 0 ? (
                        <p className="text-sm leading-relaxed break-words text-muted-foreground">
                            Henüz blok yok. Yukarıdaki düğmelerle başlık, metin,
                            görsel veya galeri ekleyin. Bloklar kaydedilince
                            aynı sırada yayınlanır.
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {sortedBlocks.map((block, position) => (
                                <li
                                    key={block.id}
                                    className="flex flex-col gap-2 rounded-md border border-border p-2"
                                >
                                    <div className="flex min-w-0 items-center gap-2 px-1">
                                        {block.image_urls[0] ? (
                                            <img
                                                src={block.image_urls[0]}
                                                alt=""
                                                className="h-12 w-12 shrink-0 rounded-md border border-border object-cover"
                                            />
                                        ) : (
                                            <span
                                                aria-hidden="true"
                                                className="flex h-12 w-12 shrink-0 items-center justify-center rounded-md border border-border bg-muted px-1 text-center text-xs text-muted-foreground"
                                            >
                                                {BLOCK_LABELS[block.type]}
                                            </span>
                                        )}
                                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                                            <span className="flex flex-wrap items-center gap-1">
                                                <Badge variant="secondary">
                                                    {BLOCK_LABELS[block.type]}
                                                </Badge>
                                            </span>
                                            <span className="truncate text-sm break-words text-muted-foreground">
                                                {blockSummary(block)}
                                            </span>
                                        </span>
                                    </div>
                                    <span className="flex items-center justify-end gap-1 border-t border-border pt-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${BLOCK_LABELS[block.type]} bloğunu yukarı taşı`}
                                            onClick={() =>
                                                moveBlock(block.id, -1)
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
                                            aria-label={`${BLOCK_LABELS[block.type]} bloğunu aşağı taşı`}
                                            onClick={() =>
                                                moveBlock(block.id, 1)
                                            }
                                            disabled={
                                                mutationBusy ||
                                                position ===
                                                    sortedBlocks.length - 1
                                            }
                                            className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                        >
                                            <ChevronDown />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${BLOCK_LABELS[block.type]} bloğunu düzenle`}
                                            onClick={() =>
                                                setBlockDialog({
                                                    open: true,
                                                    initial: block,
                                                    defaultType: block.type,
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
                                            aria-label={`${BLOCK_LABELS[block.type]} bloğunu sil`}
                                            onClick={() =>
                                                setDeletingBlock(block)
                                            }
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
                </CardContent>
            </Card>

            {blockDialog.open ? (
                <BlockDialog
                    key={
                        blockDialog.initial?.id ??
                        `new-${blockDialog.defaultType}`
                    }
                    open={blockDialog.open}
                    onOpenChange={(open) =>
                        setBlockDialog((current) => ({ ...current, open }))
                    }
                    pageId={page.id}
                    initial={blockDialog.initial}
                    defaultType={blockDialog.defaultType}
                    nextOrder={nextBlockOrder}
                    locked={mutationBusy}
                />
            ) : null}

            <DeleteConfirm
                open={deletingBlock !== null}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setDeletingBlock(null);
                    }
                }}
                title="Bloğu sil"
                description="Bu içerik bloğunu silmek istiyor musunuz? Bu işlem geri alınamaz."
                pending={deletePending}
                onConfirm={confirmDeleteBlock}
            />

            <DeleteConfirm
                open={confirmDeletePage}
                onOpenChange={(open) => {
                    if (!open && !deletePending) {
                        setConfirmDeletePage(false);
                    }
                }}
                title="Sayfayı sil"
                description={`“${page.title}” sayfasını ve tüm bloklarını silmek istiyor musunuz? Bu işlem geri alınamaz.`}
                pending={deletePending}
                onConfirm={confirmDeleteCurrentPage}
            />
        </ManagementLayout>
    );
}
