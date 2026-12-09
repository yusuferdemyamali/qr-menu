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
import { PageHeader } from '@/components/panel';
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
import { formatPrice } from '@/lib/i18n/format';
import { useTranslation } from '@/lib/i18n/use-translation';
import { QuotaCounter, QuotaLimitNote } from '@/components/subscription/quota';
import { isQuotaFull, type ResourceQuota } from '@/types/subscription';
import ManagementLayout from '@/layouts/management-layout';

type Category = {
    id: number;
    name: string;
    sort_order: number;
    is_visible: boolean;
    products_count: number;
};

type Product = {
    id: number;
    category_id: number;
    name: string;
    description: string | null;
    ingredients: string | null;
    allergens: string[] | null;
    calories: string | null;
    price: string;
    image_url: string | null;
    sort_order: number;
    is_visible: boolean;
    is_available: boolean;
};

type AllergenOption = {
    key: string;
    label: string;
};

type MenuProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    categories: Category[];
    products: Product[];
    allergenOptions: AllergenOption[];
    quotas?: ResourceQuota | null;
    status?: string | null;
};

type CategoryForm = {
    name: string;
    sort_order: number;
    is_visible: boolean;
};

type ProductForm = {
    category_id: number;
    name: string;
    description: string;
    ingredients: string;
    allergens: string[] | null;
    calories: string;
    price: string;
    sort_order: number;
    is_visible: boolean;
    is_available: boolean;
    image: File | null;
    remove_image: boolean;
    _method: string;
};

const FILE_ACCEPT = 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp';

const CATEGORY_ERROR_KEYS = ['name', 'sort_order', 'is_visible'];

const PRODUCT_ERROR_KEYS = [
    'category_id',
    'name',
    'description',
    'ingredients',
    'allergens',
    'calories',
    'price',
    'sort_order',
    'is_visible',
    'is_available',
    'image',
];

const SELECT_CLASS =
    'flex min-h-[44px] w-full min-w-0 rounded-[12px] border border-input bg-card px-3.5 py-2.5 text-[15px] shadow-[0_2px_8px_rgb(24_37_28/0.04)] transition-all duration-150 outline-none hover:border-ring/60 focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50 md:text-sm';

const TEXTAREA_CLASS =
    'flex min-h-[96px] w-full min-w-0 rounded-[12px] border border-input bg-card px-3.5 py-2.5 text-[15px] shadow-[0_2px_8px_rgb(24_37_28/0.04)] transition-all duration-150 outline-none placeholder:text-muted-foreground hover:border-ring/60 focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50 md:text-sm';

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

function CategoryDialog({
    open,
    onOpenChange,
    initial,
    nextOrder,
    locked,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initial: Category | null;
    nextOrder: number;
    locked: boolean;
}) {
    const { t } = useTranslation('menu');
    const { t: tUi } = useTranslation('ui');
    const form = useForm<CategoryForm>({
        name: initial?.name ?? '',
        sort_order: initial?.sort_order ?? nextOrder,
        is_visible: initial?.is_visible ?? true,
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
    const dialogMessages = CATEGORY_ERROR_KEYS.map(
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
            patch(`/yonetim/menu/kategoriler/${initial.id}`, options);
        } else {
            post('/yonetim/menu/kategoriler', options);
        }
    };

    const busy = processing || locked;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {initial
                            ? t('categories.edit', {
                                  defaultValue: 'Kategoriyi düzenle',
                              })
                            : t('categories.new', {
                                  defaultValue: 'Yeni kategori',
                              })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('categories.description', {
                            defaultValue:
                                'Kategori adı menüde başlık olarak görünür.',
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
                        <Label htmlFor="category-name">
                            {t('categories.name_label', {
                                defaultValue: 'Kategori adı',
                            })}
                        </Label>
                        <Input
                            id="category-name"
                            type="text"
                            maxLength={120}
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(errors.name)}
                            aria-describedby={
                                errors.name
                                    ? 'category-name-error'
                                    : 'category-name-help'
                            }
                            disabled={busy}
                            required
                            className="min-h-[44px]"
                        />
                        <p
                            id="category-name-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('categories.name_help', {
                                max: 120,
                                count: data.name.length,
                                defaultValue: `En fazla 120 karakter. (${data.name.length}/120)`,
                            })}
                        </p>
                        <InputError
                            message={errors.name}
                            id="category-name-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="category-order">
                            {t('order.label', {
                                defaultValue: 'Sıralama',
                            })}
                        </Label>
                        <Input
                            id="category-order"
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
                                    ? 'category-order-help category-order-error'
                                    : 'category-order-help'
                            }
                            disabled={busy}
                            className="min-h-[44px]"
                        />
                        <p
                            id="category-order-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('order.help', {
                                defaultValue: 'Küçük sayı üstte görünür.',
                            })}
                        </p>
                        <InputError
                            message={errors.sort_order}
                            id="category-order-error"
                        />
                    </div>
                    <div className="flex min-h-[44px] items-center gap-2">
                        <input
                            id="category-visible"
                            type="checkbox"
                            checked={data.is_visible}
                            onChange={(event) =>
                                setData('is_visible', event.target.checked)
                            }
                            aria-describedby={
                                errors.is_visible
                                    ? 'category-visible-error'
                                    : undefined
                            }
                            disabled={busy}
                            className="size-4 shrink-0 accent-primary"
                        />
                        <Label htmlFor="category-visible">
                            {t('visible', {
                                defaultValue: 'Menüde görünsün',
                            })}
                        </Label>
                    </div>
                    <InputError
                        message={errors.is_visible}
                        id="category-visible-error"
                    />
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
                                  : t('categories.add', {
                                        defaultValue: 'Kategoriyi ekle',
                                    })}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ProductDialog({
    open,
    onOpenChange,
    initial,
    categories,
    allergenOptions,
    defaultCategoryId,
    nextOrder,
    locked,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initial: Product | null;
    categories: Category[];
    allergenOptions: AllergenOption[];
    defaultCategoryId: number | null;
    nextOrder: number;
    locked: boolean;
}) {
    const { t } = useTranslation('menu');
    const { t: tUi } = useTranslation('ui');
    const form = useForm<ProductForm>({
        category_id: initial?.category_id ?? defaultCategoryId ?? 0,
        name: initial?.name ?? '',
        description: initial?.description ?? '',
        ingredients: initial?.ingredients ?? '',
        allergens: initial?.allergens ?? [],
        calories: initial?.calories ?? '',
        price: initial?.price ?? '',
        sort_order: initial?.sort_order ?? nextOrder,
        is_visible: initial?.is_visible ?? true,
        is_available: initial?.is_available ?? true,
        image: null,
        remove_image: false,
        _method: initial ? 'patch' : 'post',
    });
    const { data, setData, post, processing, errors, progress, isDirty } = form;
    const submittingRef = useRef(false);
    const fileRef = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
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
    const dialogMessages = PRODUCT_ERROR_KEYS.map(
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

    useEffect(() => {
        if (!data.image) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(data.image);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.image]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        submittingRef.current = true;
        const url = initial
            ? `/yonetim/menu/urunler/${initial.id}`
            : '/yonetim/menu/urunler';
        // FormData drops empty arrays entirely, so an emptied allergen
        // list would arrive as "missing" instead of "cleared". Map [] to
        // explicit null (serialized as a present empty value) so clearing
        // is deliberate. Idempotent: a previous transform may already have
        // set null, which stays null.
        form.transform((payload) => ({
            ...payload,
            allergens:
                payload.allergens !== null && payload.allergens.length === 0
                    ? null
                    : payload.allergens,
        }));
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
                            ? t('products.edit', {
                                  defaultValue: 'Ürünü düzenle',
                              })
                            : t('products.new', {
                                  defaultValue: 'Yeni ürün',
                              })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('products.description', {
                            defaultValue:
                                'Fiyat, açıklama ve görsel menüde aynen görünür.',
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
                        <Label htmlFor="product-category">
                            {t('products.category_label', {
                                defaultValue: 'Kategori',
                            })}
                        </Label>
                        <select
                            id="product-category"
                            value={data.category_id}
                            onChange={(event) =>
                                setData(
                                    'category_id',
                                    Number(event.target.value),
                                )
                            }
                            aria-invalid={Boolean(errors.category_id)}
                            aria-describedby={
                                errors.category_id
                                    ? 'product-category-error'
                                    : undefined
                            }
                            disabled={busy}
                            className={SELECT_CLASS}
                        >
                            {categories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.name}
                                </option>
                            ))}
                        </select>
                        <InputError
                            message={errors.category_id}
                            id="product-category-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="product-name">
                            {t('products.name_label', {
                                defaultValue: 'Ürün adı',
                            })}
                        </Label>
                        <Input
                            id="product-name"
                            type="text"
                            maxLength={160}
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(errors.name)}
                            aria-describedby={
                                errors.name
                                    ? 'product-name-help product-name-error'
                                    : 'product-name-help'
                            }
                            disabled={busy}
                            required
                            className="min-h-[44px]"
                        />
                        <p
                            id="product-name-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('products.name_help', {
                                max: 160,
                                count: data.name.length,
                                defaultValue: `En fazla 160 karakter. (${data.name.length}/160)`,
                            })}
                        </p>
                        <InputError
                            message={errors.name}
                            id="product-name-error"
                        />
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="product-description">
                            {t('products.desc_label', {
                                defaultValue: 'Açıklama',
                            })}
                        </Label>
                        <textarea
                            id="product-description"
                            rows={3}
                            maxLength={2000}
                            value={data.description}
                            onChange={(event) =>
                                setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(errors.description)}
                            aria-describedby={
                                errors.description
                                    ? 'product-description-help product-description-error'
                                    : 'product-description-help'
                            }
                            disabled={busy}
                            placeholder={t('products.optional', {
                                defaultValue: 'İsteğe bağlı',
                            })}
                            className={TEXTAREA_CLASS}
                        />
                        <p
                            id="product-description-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('products.desc_help', {
                                max: 2000,
                                count: data.description.length,
                                defaultValue: `İsteğe bağlı, en fazla 2000 karakter. (${data.description.length}/2000)`,
                            })}
                        </p>
                        <InputError
                            message={errors.description}
                            id="product-description-error"
                        />
                    </div>
                    <fieldset
                        id="product-nutrition"
                        className="flex min-w-0 flex-col gap-4 rounded-[12px] border border-border bg-muted/40 p-3.5"
                    >
                        <legend className="px-1 text-sm font-semibold">
                            {t('products.nutrition', {
                                defaultValue: 'İçerik ve Besin Bilgileri',
                            })}
                        </legend>
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="product-calories">
                                {t('products.calories', {
                                    defaultValue: 'Kalori',
                                })}
                            </Label>
                            <span className="flex min-w-0 items-center gap-2">
                                <Input
                                    id="product-calories"
                                    type="text"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    placeholder={t(
                                        'products.calories_example',
                                        {
                                            defaultValue: 'örn. 650',
                                        },
                                    )}
                                    value={data.calories}
                                    onChange={(event) =>
                                        setData('calories', event.target.value)
                                    }
                                    aria-invalid={Boolean(errors.calories)}
                                    aria-describedby={
                                        errors.calories
                                            ? 'product-calories-help product-calories-unit product-calories-error'
                                            : 'product-calories-help product-calories-unit'
                                    }
                                    disabled={busy}
                                    className="min-h-[44px]"
                                />
                                <span
                                    id="product-calories-unit"
                                    aria-hidden="true"
                                    className="shrink-0 text-sm font-medium text-muted-foreground"
                                >
                                    kcal
                                </span>
                            </span>
                            <p
                                id="product-calories-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('products.calories_help', {
                                    defaultValue:
                                        'Bir porsiyon ürünün toplam enerji değerini giriniz.',
                                })}
                            </p>
                            <InputError
                                message={errors.calories}
                                id="product-calories-error"
                            />
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="product-ingredients">
                                {t('products.ingredients', {
                                    defaultValue: 'İçindekiler',
                                })}
                            </Label>
                            <textarea
                                id="product-ingredients"
                                rows={3}
                                maxLength={2000}
                                value={data.ingredients}
                                onChange={(event) =>
                                    setData('ingredients', event.target.value)
                                }
                                aria-invalid={Boolean(errors.ingredients)}
                                aria-describedby={
                                    errors.ingredients
                                        ? 'product-ingredients-help product-ingredients-error'
                                        : 'product-ingredients-help'
                                }
                                disabled={busy}
                                placeholder={t('products.optional', {
                                    defaultValue: 'İsteğe bağlı',
                                })}
                                className={TEXTAREA_CLASS}
                            />
                            <p
                                id="product-ingredients-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('products.desc_help', {
                                    max: 2000,
                                    count: data.ingredients.length,
                                    defaultValue: `İsteğe bağlı, en fazla 2000 karakter. (${data.ingredients.length}/2000)`,
                                })}
                            </p>
                            <InputError
                                message={errors.ingredients}
                                id="product-ingredients-error"
                            />
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <span
                                id="product-allergens-label"
                                className="text-sm font-medium"
                            >
                                {t('products.allergens', {
                                    defaultValue: 'Alerjenler',
                                })}
                            </span>
                            {allergenOptions.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('products.allergens_empty', {
                                        defaultValue:
                                            'Alerjen listesi yüklenemedi.',
                                    })}
                                </p>
                            ) : (
                                <span
                                    role="group"
                                    aria-labelledby="product-allergens-label"
                                    aria-describedby="product-allergens-help"
                                    className="grid gap-1 sm:grid-cols-2"
                                >
                                    {allergenOptions.map((option) => {
                                        const checked = (
                                            data.allergens ?? []
                                        ).includes(option.key);
                                        return (
                                            <label
                                                key={option.key}
                                                className="flex min-h-[44px] min-w-0 cursor-pointer items-center gap-2 rounded-[8px] px-1 text-sm break-words"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name="allergens"
                                                    value={option.key}
                                                    checked={checked}
                                                    onChange={(event) => {
                                                        const current =
                                                            data.allergens ??
                                                            [];
                                                        const next =
                                                            event.target
                                                                .checked;
                                                        setData(
                                                            'allergens',
                                                            next
                                                                ? [
                                                                      ...current,
                                                                      option.key,
                                                                  ]
                                                                : current.filter(
                                                                      (key) =>
                                                                          key !==
                                                                          option.key,
                                                                  ),
                                                        );
                                                    }}
                                                    aria-describedby={
                                                        errors.allergens
                                                            ? 'product-allergens-error'
                                                            : undefined
                                                    }
                                                    disabled={busy}
                                                    className="size-4 shrink-0 accent-primary"
                                                />
                                                {option.label}
                                            </label>
                                        );
                                    })}
                                </span>
                            )}
                            <p
                                id="product-allergens-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('products.allergens_help', {
                                    defaultValue:
                                        'Üründe bulunan alerjenleri işaretleyin. Seçim yapılmazsa menüde alerjen bilgisi gösterilmez.',
                                })}
                            </p>
                            <InputError
                                message={errors.allergens}
                                id="product-allergens-error"
                            />
                        </div>
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="product-price">
                                {t('products.price_label', {
                                    defaultValue: 'Fiyat (₺)',
                                })}
                            </Label>
                            <Input
                                id="product-price"
                                type="text"
                                inputMode="decimal"
                                autoComplete="off"
                                placeholder={t('products.price_example', {
                                    defaultValue: 'örn. 120 veya 89,50',
                                })}
                                value={data.price}
                                onChange={(event) =>
                                    setData('price', event.target.value)
                                }
                                aria-invalid={Boolean(errors.price)}
                                aria-describedby={
                                    errors.price
                                        ? 'product-price-help product-price-error'
                                        : 'product-price-help'
                                }
                                disabled={busy}
                                required
                                className="min-h-[44px]"
                            />
                            <p
                                id="product-price-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('products.price_help', {
                                    defaultValue:
                                        'Nokta veya virgül, en fazla 2 ondalık.',
                                })}
                            </p>
                            <InputError
                                message={errors.price}
                                id="product-price-error"
                            />
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="product-order">
                                {t('order.label', {
                                    defaultValue: 'Sıralama',
                                })}
                            </Label>
                            <Input
                                id="product-order"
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
                                        ? 'product-order-help product-order-error'
                                        : 'product-order-help'
                                }
                                disabled={busy}
                                className="min-h-[44px]"
                            />
                            <p
                                id="product-order-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('order.help', {
                                    defaultValue: 'Küçük sayı üstte görünür.',
                                })}
                            </p>
                            <InputError
                                message={errors.sort_order}
                                id="product-order-error"
                            />
                        </div>
                    </div>
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="product-image">
                            {t('products.image_label', {
                                defaultValue: 'Görsel',
                            })}
                        </Label>
                        {preview ? (
                            <img
                                src={preview}
                                alt={t('products.image_alt_new', {
                                    defaultValue:
                                        'Seçilen yeni ürün görseli önizlemesi',
                                })}
                                className="h-20 w-20 rounded-md border border-border object-cover"
                            />
                        ) : initial?.image_url ? (
                            <img
                                src={initial.image_url}
                                alt={t('products.image_alt_saved', {
                                    defaultValue: 'Kayıtlı ürün görseli',
                                })}
                                className="h-20 w-20 rounded-md border border-border object-cover"
                            />
                        ) : (
                            <p className="text-sm break-words text-muted-foreground">
                                {t('products.image_none', {
                                    defaultValue: 'Henüz görsel eklenmedi.',
                                })}
                            </p>
                        )}
                        <Input
                            id="product-image"
                            ref={fileRef}
                            type="file"
                            accept={FILE_ACCEPT}
                            onChange={(event) => {
                                const file = event.target.files?.[0] ?? null;
                                setData('image', file);
                                if (file) {
                                    setData('remove_image', false);
                                }
                            }}
                            aria-invalid={Boolean(errors.image)}
                            aria-describedby={
                                errors.image
                                    ? 'product-image-help product-image-error'
                                    : 'product-image-help'
                            }
                            disabled={busy}
                        />
                        <p
                            id="product-image-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('products.image_help', {
                                defaultValue:
                                    'JPG, PNG veya WebP. En fazla 2 MB, en fazla 4096x4096 piksel.',
                            })}
                        </p>
                        <InputError
                            message={errors.image}
                            id="product-image-error"
                        />
                        {initial?.image_url ? (
                            <div className="flex min-h-[44px] items-center gap-2">
                                <input
                                    id="product-remove-image"
                                    type="checkbox"
                                    checked={data.remove_image}
                                    onChange={(event) => {
                                        const checked = event.target.checked;
                                        setData('remove_image', checked);
                                        if (checked) {
                                            setData('image', null);
                                            if (fileRef.current) {
                                                fileRef.current.value = '';
                                            }
                                        }
                                    }}
                                    disabled={busy}
                                    className="size-4 shrink-0 accent-primary"
                                />
                                <Label htmlFor="product-remove-image">
                                    {t('products.remove_image', {
                                        defaultValue: 'Mevcut görseli kaldır',
                                    })}
                                </Label>
                            </div>
                        ) : null}
                    </div>
                    <div className="flex flex-col gap-2">
                        <div className="flex min-h-[44px] items-center gap-2">
                            <input
                                id="product-visible"
                                type="checkbox"
                                checked={data.is_visible}
                                onChange={(event) =>
                                    setData('is_visible', event.target.checked)
                                }
                                aria-describedby={
                                    errors.is_visible
                                        ? 'product-visible-error'
                                        : undefined
                                }
                                disabled={busy}
                                className="size-4 shrink-0 accent-primary"
                            />
                            <Label htmlFor="product-visible">
                                {t('visible', {
                                    defaultValue: 'Menüde görünsün',
                                })}
                            </Label>
                        </div>
                        <InputError
                            message={errors.is_visible}
                            id="product-visible-error"
                        />
                        <div className="flex min-h-[44px] items-center gap-2">
                            <input
                                id="product-available"
                                type="checkbox"
                                checked={data.is_available}
                                onChange={(event) =>
                                    setData(
                                        'is_available',
                                        event.target.checked,
                                    )
                                }
                                aria-describedby={
                                    errors.is_available
                                        ? 'product-available-error'
                                        : undefined
                                }
                                disabled={busy}
                                className="size-4 shrink-0 accent-primary"
                            />
                            <Label htmlFor="product-available">
                                {t('products.available', {
                                    defaultValue:
                                        'Stokta var (kapalıysa Tükendi görünür)',
                                })}
                            </Label>
                        </div>
                        <InputError
                            message={errors.is_available}
                            id="product-available-error"
                        />
                    </div>
                    {progress ? (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {tUi('upload_progress', {
                                percent: progress.percentage ?? 0,
                                defaultValue: `Yükleniyor: ${progress.percentage ?? 0}`,
                            })}
                        </p>
                    ) : null}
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
                                  : t('products.add', {
                                        defaultValue: 'Ürünü ekle',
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
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const serverMessage = pageErrors?.category;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                {serverMessage ? (
                    <p
                        role="alert"
                        className="rounded-[12px] border border-destructive/30 bg-destructive/10 px-3.5 py-2.5 text-sm font-medium text-destructive"
                    >
                        {serverMessage}
                    </p>
                ) : null}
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

export default function MenuIndex({
    tenant,
    owner,
    categories,
    products,
    allergenOptions,
    quotas,
    status,
}: MenuProps) {
    const { t, tChoice, locale } = useTranslation('menu');
    const { t: tUi } = useTranslation('ui');
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {}).filter(
        (message, index, all) => message && all.indexOf(message) === index,
    );

    const sortedCategories = useMemo(
        () =>
            [...categories].sort(
                (a, b) => a.sort_order - b.sort_order || a.id - b.id,
            ),
        [categories],
    );

    const [rawSelected, setRawSelected] = useState<number | null>(null);
    const categoryFull = isQuotaFull(quotas?.categories ?? undefined);
    const productFull = isQuotaFull(quotas?.products ?? undefined);
    const selectedId =
        rawSelected !== null &&
        sortedCategories.some((category) => category.id === rawSelected)
            ? rawSelected
            : (sortedCategories[0]?.id ?? null);

    const selectedCategory =
        sortedCategories.find((category) => category.id === selectedId) ?? null;

    const selectedProducts = useMemo(
        () =>
            products
                .filter((product) => product.category_id === selectedId)
                .sort((a, b) => a.sort_order - b.sort_order || a.id - b.id),
        [products, selectedId],
    );

    const [categoryDialog, setCategoryDialog] = useState<{
        open: boolean;
        initial: Category | null;
    }>({ open: false, initial: null });
    const [productDialog, setProductDialog] = useState<{
        open: boolean;
        initial: Product | null;
    }>({ open: false, initial: null });
    const [deleting, setDeleting] = useState<{
        kind: 'category' | 'product';
        id: number;
        name: string;
    } | null>(null);
    const [deletePending, setDeletePending] = useState(false);
    const [reordering, setReordering] = useState<string | null>(null);

    const mutationBusy = deletePending || reordering !== null;
    const anyModalOpen =
        categoryDialog.open || productDialog.open || deleting !== null;

    const nextCategoryOrder = useMemo(
        () =>
            sortedCategories.length === 0
                ? 0
                : Math.max(
                      ...sortedCategories.map(
                          (category) => category.sort_order,
                      ),
                  ) + 1,
        [sortedCategories],
    );
    const nextProductOrder =
        selectedProducts.length === 0
            ? 0
            : Math.max(
                  ...selectedProducts.map((product) => product.sort_order),
              ) + 1;

    const confirmDelete = () => {
        if (!deleting) {
            return;
        }
        const url =
            deleting.kind === 'category'
                ? `/yonetim/menu/kategoriler/${deleting.id}`
                : `/yonetim/menu/urunler/${deleting.id}`;
        router.delete(url, {
            preserveScroll: true,
            onStart: () => setDeletePending(true),
            onSuccess: () => setDeleting(null),
            onFinish: () => setDeletePending(false),
        });
    };

    const moveCategory = (id: number, direction: -1 | 1) => {
        const index = sortedCategories.findIndex(
            (category) => category.id === id,
        );
        const target = index + direction;
        if (index < 0 || target < 0 || target >= sortedCategories.length) {
            return;
        }
        const ids = sortedCategories.map((category) => category.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.patch(
            '/yonetim/menu/kategoriler/siralama',
            { ids },
            {
                preserveScroll: true,
                onStart: () => setReordering(`category-${id}`),
                onFinish: () => setReordering(null),
            },
        );
    };

    const moveProduct = (id: number, direction: -1 | 1) => {
        if (selectedId === null) {
            return;
        }
        const index = selectedProducts.findIndex(
            (product) => product.id === id,
        );
        const target = index + direction;
        if (index < 0 || target < 0 || target >= selectedProducts.length) {
            return;
        }
        const ids = selectedProducts.map((product) => product.id);
        [ids[index], ids[target]] = [ids[target], ids[index]];
        router.patch(
            '/yonetim/menu/urunler/siralama',
            { category_id: selectedId, ids },
            {
                preserveScroll: true,
                onStart: () => setReordering(`product-${id}`),
                onFinish: () => setReordering(null),
            },
        );
    };

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head
                title={t('head_title', {
                    defaultValue: 'Menü Yönetimi',
                })}
            />
            <PageHeader
                eyebrow={t('header.eyebrow', {
                    defaultValue: 'Menü yönetimi',
                })}
                title={t('header.title', {
                    defaultValue: 'Menü Yönetimi',
                })}
                description={t('header.description', {
                    defaultValue:
                        'Kategorileri ve ürünleri aynı alanda yönetin. Gizli öğeler ve tükenen ürünler yayında doğru görünür.',
                })}
                actions={
                    <Button asChild variant="outline">
                        <a href="/">
                            {tUi('view_published_menu', {
                                defaultValue: 'Yayınlanan menüyü gör',
                            })}{' '}
                            ↗
                        </a>
                    </Button>
                }
            />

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

            <div className="mt-6 grid items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                <Card className="overflow-hidden">
                    <CardHeader className="border-b border-border bg-muted/40">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <CardTitle>
                                    {t('categories.title', {
                                        defaultValue: 'Kategoriler',
                                    })}
                                </CardTitle>
                                <CardDescription>
                                    {sortedCategories.length === 0
                                        ? t('categories.empty', {
                                              defaultValue:
                                                  'Henüz kategori yok.',
                                          })
                                        : tChoice(
                                              'categories.count',
                                              sortedCategories.length,
                                              {
                                                  count: sortedCategories.length,
                                                  defaultValue: `${sortedCategories.length} kategori. Sıralama yukarı/aşağı ile değişir.`,
                                              },
                                          )}
                                </CardDescription>
                                <QuotaCounter
                                    slice={quotas?.categories ?? null}
                                    noun={t('categories.quota_noun', {
                                        defaultValue: 'kategori',
                                    })}
                                    className="mt-1.5"
                                />
                                <QuotaLimitNote
                                    slice={quotas?.categories ?? null}
                                    noun={t('categories.quota_noun_capital', {
                                        defaultValue: 'Kategori',
                                    })}
                                    describedById="kategori-limit-notu"
                                />
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    setCategoryDialog({
                                        open: true,
                                        initial: null,
                                    })
                                }
                                disabled={mutationBusy || categoryFull}
                                aria-describedby={
                                    categoryFull
                                        ? 'kategori-limit-notu'
                                        : undefined
                                }
                                className="min-h-[44px] active:scale-[0.98]"
                            >
                                <Plus />
                                {t('categories.new', {
                                    defaultValue: 'Yeni kategori',
                                })}
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {sortedCategories.length === 0 ? (
                            <p className="text-sm leading-relaxed break-words text-muted-foreground">
                                {t('categories.list_empty', {
                                    defaultValue:
                                        'Henüz kategori yok. Önce kategori ekleyin, sonra ürün ekleyebilirsiniz.',
                                })}
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {sortedCategories.map((category, position) => {
                                    const active = category.id === selectedId;
                                    return (
                                        <li
                                            key={category.id}
                                            className={`flex flex-col gap-1 rounded-md border p-2 ${
                                                active
                                                    ? 'border-primary bg-accent'
                                                    : 'border-border'
                                            }`}
                                        >
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setRawSelected(category.id)
                                                }
                                                aria-current={
                                                    active ? 'true' : undefined
                                                }
                                                className="flex min-h-[44px] w-full min-w-0 flex-col items-start justify-center gap-1 rounded-sm px-1 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent/70"
                                            >
                                                <span className="w-full text-sm font-medium break-words">
                                                    {category.name}
                                                </span>
                                                <span className="flex flex-wrap items-center gap-1">
                                                    {!category.is_visible ? (
                                                        <Badge variant="secondary">
                                                            {t(
                                                                'badges.hidden',
                                                                {
                                                                    defaultValue:
                                                                        'Gizli',
                                                                },
                                                            )}
                                                        </Badge>
                                                    ) : null}
                                                    <span className="text-xs text-muted-foreground">
                                                        {tChoice(
                                                            'categories.product_count',
                                                            category.products_count,
                                                            {
                                                                count: category.products_count,
                                                                defaultValue: `${category.products_count} ürün`,
                                                            },
                                                        )}
                                                    </span>
                                                </span>
                                            </button>
                                            <span className="flex items-center justify-end gap-1 border-t border-border pt-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={t(
                                                        'aria.category_up',
                                                        {
                                                            name: category.name,
                                                            defaultValue: `${category.name} kategorisini yukarı taşı`,
                                                        },
                                                    )}
                                                    onClick={() =>
                                                        moveCategory(
                                                            category.id,
                                                            -1,
                                                        )
                                                    }
                                                    disabled={
                                                        mutationBusy ||
                                                        position === 0
                                                    }
                                                    className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                                >
                                                    <ChevronUp />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={t(
                                                        'aria.category_down',
                                                        {
                                                            name: category.name,
                                                            defaultValue: `${category.name} kategorisini aşağı taşı`,
                                                        },
                                                    )}
                                                    onClick={() =>
                                                        moveCategory(
                                                            category.id,
                                                            1,
                                                        )
                                                    }
                                                    disabled={
                                                        mutationBusy ||
                                                        position ===
                                                            sortedCategories.length -
                                                                1
                                                    }
                                                    className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                                >
                                                    <ChevronDown />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={t(
                                                        'aria.category_edit',
                                                        {
                                                            name: category.name,
                                                            defaultValue: `${category.name} kategorisini düzenle`,
                                                        },
                                                    )}
                                                    onClick={() =>
                                                        setCategoryDialog({
                                                            open: true,
                                                            initial: category,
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
                                                    aria-label={t(
                                                        'aria.category_delete',
                                                        {
                                                            name: category.name,
                                                            defaultValue: `${category.name} kategorisini sil`,
                                                        },
                                                    )}
                                                    onClick={() =>
                                                        setDeleting({
                                                            kind: 'category',
                                                            id: category.id,
                                                            name: category.name,
                                                        })
                                                    }
                                                    disabled={mutationBusy}
                                                    className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card className="overflow-hidden">
                    <CardHeader className="border-b border-border bg-muted/40">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <CardTitle>
                                    {t('products.title', {
                                        defaultValue: 'Ürünler',
                                    })}
                                </CardTitle>
                                <CardDescription>
                                    {selectedCategory
                                        ? t('products.in_category', {
                                              name: selectedCategory.name,
                                              defaultValue: `${selectedCategory.name} kategorisindeki ürünler.`,
                                          })
                                        : t('products.no_category', {
                                              defaultValue:
                                                  'Ürün eklemek için önce kategori seçin.',
                                          })}
                                </CardDescription>
                                <QuotaCounter
                                    slice={quotas?.products ?? null}
                                    noun={t('products.quota_noun', {
                                        defaultValue: 'ürün',
                                    })}
                                    className="mt-1.5"
                                />
                                <QuotaLimitNote
                                    slice={quotas?.products ?? null}
                                    noun={t('products.quota_noun_capital', {
                                        defaultValue: 'Ürün',
                                    })}
                                    describedById="urun-limit-notu"
                                />
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    setProductDialog({
                                        open: true,
                                        initial: null,
                                    })
                                }
                                disabled={
                                    mutationBusy ||
                                    selectedId === null ||
                                    productFull
                                }
                                aria-describedby={
                                    productFull ? 'urun-limit-notu' : undefined
                                }
                                className="min-h-[44px] active:scale-[0.98]"
                            >
                                <Plus />
                                {t('products.new', {
                                    defaultValue: 'Yeni ürün',
                                })}
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {selectedId === null ? (
                            <p className="text-sm leading-relaxed break-words text-muted-foreground">
                                {t('products.no_category_yet', {
                                    defaultValue:
                                        'Henüz kategori yok. Ürün eklemeden önce kategori oluşturun.',
                                })}
                            </p>
                        ) : selectedProducts.length === 0 ? (
                            <p className="text-sm leading-relaxed break-words text-muted-foreground">
                                {t('products.none', {
                                    defaultValue:
                                        'Bu kategoride henüz ürün yok. Yeni ürün düğmesiyle ekleyin.',
                                })}
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {selectedProducts.map((product, position) => (
                                    <li
                                        key={product.id}
                                        className="flex flex-col gap-2 rounded-md border border-border p-2"
                                    >
                                        <div className="flex min-w-0 items-center gap-2">
                                            {product.image_url ? (
                                                <img
                                                    src={product.image_url}
                                                    alt=""
                                                    className="h-12 w-12 shrink-0 rounded-md border border-border object-cover"
                                                />
                                            ) : (
                                                <span
                                                    aria-hidden="true"
                                                    className="flex h-12 w-12 shrink-0 items-center justify-center rounded-md border border-border bg-muted text-xs text-muted-foreground"
                                                >
                                                    {t('badges.no_image', {
                                                        defaultValue: 'Yok',
                                                    })}
                                                </span>
                                            )}
                                            <span className="flex min-w-0 flex-1 flex-col gap-1">
                                                <span className="truncate text-sm font-medium">
                                                    {product.name}
                                                </span>
                                                <span className="flex flex-wrap items-center gap-1.5">
                                                    <span className="mv-price text-sm font-semibold tabular-nums">
                                                        {(() => {
                                                            const normalized =
                                                                Number(
                                                                    product.price.replace(
                                                                        ',',
                                                                        '.',
                                                                    ),
                                                                );
                                                            return Number.isFinite(
                                                                normalized,
                                                            )
                                                                ? formatPrice(
                                                                      locale,
                                                                      normalized,
                                                                  )
                                                                : product.price;
                                                        })()}
                                                    </span>
                                                    {!product.is_visible ? (
                                                        <Badge variant="secondary">
                                                            {t(
                                                                'badges.hidden',
                                                                {
                                                                    defaultValue:
                                                                        'Gizli',
                                                                },
                                                            )}
                                                        </Badge>
                                                    ) : null}
                                                    {!product.is_available ? (
                                                        <Badge variant="destructive">
                                                            {t(
                                                                'badges.sold_out',
                                                                {
                                                                    defaultValue:
                                                                        'Tükendi',
                                                                },
                                                            )}
                                                        </Badge>
                                                    ) : null}
                                                </span>
                                            </span>
                                        </div>
                                        <span className="flex items-center justify-end gap-1 border-t border-border pt-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t(
                                                    'aria.product_up',
                                                    {
                                                        name: product.name,
                                                        defaultValue: `${product.name} ürününü yukarı taşı`,
                                                    },
                                                )}
                                                onClick={() =>
                                                    moveProduct(product.id, -1)
                                                }
                                                disabled={
                                                    mutationBusy ||
                                                    reordering ===
                                                        `product-${product.id}` ||
                                                    position === 0
                                                }
                                                className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                            >
                                                <ChevronUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t(
                                                    'aria.product_down',
                                                    {
                                                        name: product.name,
                                                        defaultValue: `${product.name} ürününü aşağı taşı`,
                                                    },
                                                )}
                                                onClick={() =>
                                                    moveProduct(product.id, 1)
                                                }
                                                disabled={
                                                    mutationBusy ||
                                                    reordering ===
                                                        `product-${product.id}` ||
                                                    position ===
                                                        selectedProducts.length -
                                                            1
                                                }
                                                className="min-h-[44px] min-w-[44px] active:scale-[0.92]"
                                            >
                                                <ChevronDown />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t(
                                                    'aria.product_edit',
                                                    {
                                                        name: product.name,
                                                        defaultValue: `${product.name} ürününü düzenle`,
                                                    },
                                                )}
                                                onClick={() =>
                                                    setProductDialog({
                                                        open: true,
                                                        initial: product,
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
                                                aria-label={t(
                                                    'aria.product_delete',
                                                    {
                                                        name: product.name,
                                                        defaultValue: `${product.name} ürününü sil`,
                                                    },
                                                )}
                                                onClick={() =>
                                                    setDeleting({
                                                        kind: 'product',
                                                        id: product.id,
                                                        name: product.name,
                                                    })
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
            </div>

            {categoryDialog.open ? (
                <CategoryDialog
                    key={categoryDialog.initial?.id ?? 'new'}
                    open={categoryDialog.open}
                    onOpenChange={(open) =>
                        setCategoryDialog((current) => ({
                            ...current,
                            open,
                        }))
                    }
                    initial={categoryDialog.initial}
                    nextOrder={nextCategoryOrder}
                    locked={mutationBusy}
                />
            ) : null}

            {productDialog.open && selectedId !== null ? (
                <ProductDialog
                    key={productDialog.initial?.id ?? 'new'}
                    open={productDialog.open}
                    onOpenChange={(open) =>
                        setProductDialog((current) => ({
                            ...current,
                            open,
                        }))
                    }
                    initial={productDialog.initial}
                    categories={sortedCategories}
                    allergenOptions={allergenOptions}
                    defaultCategoryId={selectedId}
                    nextOrder={nextProductOrder}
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
                title={
                    deleting?.kind === 'category'
                        ? t('delete.category_title', {
                              defaultValue: 'Kategoriyi sil',
                          })
                        : t('delete.product_title', {
                              defaultValue: 'Ürünü sil',
                          })
                }
                description={
                    deleting?.kind === 'category'
                        ? t('delete.category_description', {
                              name: deleting?.name ?? '',
                              defaultValue: `“${deleting?.name}” kategorisini silmek istiyor musunuz? Ürünü olan kategori silinemez.`,
                          })
                        : t('delete.product_description', {
                              name: deleting?.name ?? '',
                              defaultValue: `“${deleting?.name}” ürününü silmek istiyor musunuz? Bu işlem geri alınamaz.`,
                          })
                }
                pending={deletePending}
                onConfirm={confirmDelete}
            />
        </ManagementLayout>
    );
}
