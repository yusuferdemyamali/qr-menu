import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEventHandler } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import InputError from '@/components/input-error';
import { PageHeader, SectionCard, StatusNote } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n/use-translation';
import ManagementLayout from '@/layouts/management-layout';
import { formatBytesTr, type StorageSlice } from '@/types/subscription';

type Profile = {
    name: string;
    description: string | null;
    slug: string;
    logo_url: string | null;
    cover_url: string | null;
};

type SettingsProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    profile: Profile;
    storage?: StorageSlice | null;
    status?: string;
};

type SettingsForm = {
    name: string;
    description: string;
    logo: File | null;
    cover: File | null;
    remove_logo: boolean;
    remove_cover: boolean;
    _method: string;
};

const FILE_ACCEPT = 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp';

export default function Settings({
    tenant,
    owner,
    profile,
    storage,
    status,
}: SettingsProps) {
    const { t } = useTranslation('business');
    const { t: tUi } = useTranslation('ui');
    const form = useForm<SettingsForm>({
        name: profile.name,
        description: profile.description ?? '',
        logo: null,
        cover: null,
        remove_logo: false,
        remove_cover: false,
        _method: 'patch',
    });
    const {
        data,
        setData,
        setDefaults,
        post,
        processing,
        errors,
        progress,
        isDirty,
    } = form;

    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {});

    const logoInputRef = useRef<HTMLInputElement>(null);
    const coverInputRef = useRef<HTMLInputElement>(null);
    const submittingRef = useRef(false);

    const [logoPreview, setLogoPreview] = useState<string | null>(null);
    const [coverPreview, setCoverPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!data.logo) {
            setLogoPreview(null);
            return;
        }
        const url = URL.createObjectURL(data.logo);
        setLogoPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.logo]);

    useEffect(() => {
        if (!data.cover) {
            setCoverPreview(null);
            return;
        }
        const url = URL.createObjectURL(data.cover);
        setCoverPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.cover]);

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
                    tUi('unsaved_leave', {
                        defaultValue:
                            'Kaydedilmemiş değişiklikler var. Sayfadan ayrılmak istiyor musunuz?',
                    }),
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
    }, [isDirty]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        submittingRef.current = true;
        post('/yonetim/isletme-ayarlari', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = (
                    page.props as unknown as {
                        profile: Profile;
                    }
                ).profile;
                const next: SettingsForm = {
                    name: fresh.name,
                    description: fresh.description ?? '',
                    logo: null,
                    cover: null,
                    remove_logo: false,
                    remove_cover: false,
                    _method: 'patch',
                };
                setDefaults(next);
                setData(next);
                if (logoInputRef.current) {
                    logoInputRef.current.value = '';
                }
                if (coverInputRef.current) {
                    coverInputRef.current.value = '';
                }
            },
            onFinish: () => {
                submittingRef.current = false;
            },
        });
    };

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head
                title={t('head_title', {
                    defaultValue: 'İşletme Ayarları',
                })}
            />
            <PageHeader
                eyebrow={t('header.eyebrow', { defaultValue: 'Yönetim' })}
                title={t('header.title', {
                    defaultValue: 'İşletme Ayarları',
                })}
                description={t('header.description', {
                    defaultValue:
                        'İşletme adını, açıklamasını ve görsellerini düzenleyin.',
                })}
            />

            {status ? (
                <div className="mt-5">
                    <StatusNote>{status}</StatusNote>
                </div>
            ) : null}

            <div className="mt-5">
                <FormErrorSummary messages={messages} />
            </div>

            <form
                onSubmit={submit}
                className="mt-6 flex min-w-0 flex-col gap-6"
                noValidate
            >
                <SectionCard
                    title={t('basic.title', {
                        defaultValue: 'Temel bilgiler',
                    })}
                    description={t('basic.description', {
                        defaultValue:
                            'Ad ve açıklama yayınlanan menüde görünür; adres değiştirilemez.',
                    })}
                >
                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="name">
                            {t('basic.name_label', {
                                defaultValue: 'İşletme adı',
                            })}
                        </Label>
                        <Input
                            id="name"
                            type="text"
                            autoComplete="organization"
                            maxLength={120}
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(errors.name)}
                            aria-describedby={
                                errors.name ? 'name-error' : 'name-help'
                            }
                            disabled={processing}
                            required
                        />
                        <p
                            id="name-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('basic.name_help', {
                                defaultValue: 'En fazla 120 karakter.',
                            })}
                        </p>
                        <InputError message={errors.name} id="name-error" />
                    </div>

                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="description">
                            {t('basic.desc_label', {
                                defaultValue: 'Açıklama',
                            })}
                        </Label>
                        <textarea
                            id="description"
                            rows={4}
                            maxLength={1000}
                            value={data.description}
                            onChange={(event) =>
                                setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(errors.description)}
                            aria-describedby={
                                errors.description
                                    ? 'description-error'
                                    : 'description-help'
                            }
                            disabled={processing}
                            className="flex min-h-[96px] w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm"
                        />
                        <p
                            id="description-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('basic.desc_help', {
                                count: data.description.length,
                                defaultValue: `İsteğe bağlı, en fazla 1000 karakter. (${data.description.length}/1000)`,
                            })}
                        </p>
                        <InputError
                            message={errors.description}
                            id="description-error"
                        />
                    </div>

                    <div className="flex min-w-0 flex-col gap-2">
                        <Label htmlFor="slug">
                            {t('basic.slug_label', {
                                defaultValue: 'İnternet adresi (subdomain)',
                            })}
                        </Label>
                        <Input
                            id="slug"
                            type="text"
                            value={profile.slug}
                            readOnly
                            aria-describedby="slug-help"
                            className="bg-muted"
                        />
                        <p
                            id="slug-help"
                            className="text-sm text-muted-foreground"
                        >
                            {t('basic.slug_help', {
                                defaultValue: 'Bu adres değiştirilemez.',
                            })}
                        </p>
                    </div>
                </SectionCard>

                <SectionCard
                    title={t('logo.title', { defaultValue: 'Logo' })}
                    description={t('logo.description', {
                        defaultValue:
                            'Menü başlığında görünür. JPG, PNG veya WebP; en fazla 2 MB.',
                    })}
                >
                    {storage ? (
                        <p className="mb-4 inline-flex items-center gap-1.5 rounded-full border border-border bg-muted px-3 py-1.5 text-[13px] text-muted-foreground tabular-nums">
                            <span
                                aria-hidden="true"
                                className="size-1.5 rounded-full bg-current opacity-60"
                            />
                            {t('storage.used', {
                                used: formatBytesTr(storage.usedBytes),
                                defaultValue: `Depolama: ${formatBytesTr(storage.usedBytes)}`,
                            })}
                            {storage.limitBytes === null ? (
                                <span>
                                    {' '}
                                    {t('storage.unlimited', {
                                        defaultValue: '· sınırsız',
                                    })}
                                </span>
                            ) : (
                                <span>
                                    {' '}
                                    / {formatBytesTr(storage.limitBytes)}
                                </span>
                            )}
                        </p>
                    ) : null}
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
                        <div className="shrink-0">
                            {logoPreview ? (
                                <img
                                    src={logoPreview}
                                    alt={t('logo.alt_new', {
                                        defaultValue:
                                            'Seçilen yeni logo önizlemesi',
                                    })}
                                    className="h-20 w-20 rounded-[12px] border border-border object-cover"
                                />
                            ) : profile.logo_url ? (
                                <img
                                    src={profile.logo_url}
                                    alt={t('logo.alt_saved', {
                                        defaultValue: 'Kayıtlı işletme logosu',
                                    })}
                                    className="h-20 w-20 rounded-[12px] border border-border object-cover"
                                />
                            ) : (
                                <p className="text-sm break-words text-muted-foreground">
                                    {t('logo.none', {
                                        defaultValue: 'Henüz logo eklenmedi.',
                                    })}
                                </p>
                            )}
                        </div>
                        <div className="flex min-w-0 flex-1 flex-col gap-2">
                            <Label htmlFor="logo">
                                {t('logo.file_label', {
                                    defaultValue: 'Logo dosyası',
                                })}
                            </Label>
                            <Input
                                id="logo"
                                ref={logoInputRef}
                                type="file"
                                accept={FILE_ACCEPT}
                                onChange={(event) => {
                                    const file =
                                        event.target.files?.[0] ?? null;
                                    setData('logo', file);
                                    if (file) {
                                        setData('remove_logo', false);
                                    }
                                }}
                                aria-invalid={Boolean(errors.logo)}
                                aria-describedby={
                                    errors.logo ? 'logo-error' : 'logo-help'
                                }
                                disabled={processing}
                            />
                            <p
                                id="logo-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('logo.help', {
                                    defaultValue:
                                        'JPG, PNG veya WebP. En fazla 2 MB, en fazla 4096x4096 piksel.',
                                })}
                            </p>
                            <InputError message={errors.logo} id="logo-error" />
                            {profile.logo_url ? (
                                <div className="flex min-h-[44px] items-center gap-2">
                                    <input
                                        id="remove_logo"
                                        type="checkbox"
                                        checked={data.remove_logo}
                                        onChange={(event) => {
                                            const checked =
                                                event.target.checked;
                                            setData('remove_logo', checked);
                                            if (checked) {
                                                setData('logo', null);
                                                if (logoInputRef.current) {
                                                    logoInputRef.current.value =
                                                        '';
                                                }
                                            }
                                        }}
                                        disabled={processing}
                                        className="size-4 shrink-0 accent-primary"
                                    />
                                    <Label htmlFor="remove_logo">
                                        {t('logo.remove', {
                                            defaultValue:
                                                'Mevcut logoyu kaldır',
                                        })}
                                    </Label>
                                </div>
                            ) : null}
                        </div>
                    </div>
                </SectionCard>

                <SectionCard
                    title={t('cover.title', {
                        defaultValue: 'Kapak görseli',
                    })}
                    description={t('cover.description', {
                        defaultValue:
                            'Menü başlığının üstünde geniş banner olarak görünür. JPG, PNG veya WebP; en fazla 5 MB.',
                    })}
                >
                    <div className="flex flex-col gap-4">
                        <div>
                            {coverPreview ? (
                                <img
                                    src={coverPreview}
                                    alt={t('cover.alt_new', {
                                        defaultValue:
                                            'Seçilen yeni kapak önizlemesi',
                                    })}
                                    className="h-28 w-full rounded-[12px] border border-border object-cover"
                                />
                            ) : profile.cover_url ? (
                                <img
                                    src={profile.cover_url}
                                    alt={t('cover.alt_saved', {
                                        defaultValue: 'Kayıtlı kapak görseli',
                                    })}
                                    className="h-28 w-full rounded-[12px] border border-border object-cover"
                                />
                            ) : (
                                <p className="text-sm break-words text-muted-foreground">
                                    {t('cover.none', {
                                        defaultValue:
                                            'Henüz kapak görseli eklenmedi.',
                                    })}
                                </p>
                            )}
                        </div>
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="cover">
                                {t('cover.file_label', {
                                    defaultValue: 'Kapak dosyası',
                                })}
                            </Label>
                            <Input
                                id="cover"
                                ref={coverInputRef}
                                type="file"
                                accept={FILE_ACCEPT}
                                onChange={(event) => {
                                    const file =
                                        event.target.files?.[0] ?? null;
                                    setData('cover', file);
                                    if (file) {
                                        setData('remove_cover', false);
                                    }
                                }}
                                aria-invalid={Boolean(errors.cover)}
                                aria-describedby={
                                    errors.cover ? 'cover-error' : 'cover-help'
                                }
                                disabled={processing}
                            />
                            <p
                                id="cover-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('cover.help', {
                                    defaultValue:
                                        'JPG, PNG veya WebP. En fazla 5 MB, en fazla 4096x4096 piksel.',
                                })}
                            </p>
                            <InputError
                                message={errors.cover}
                                id="cover-error"
                            />
                            {profile.cover_url ? (
                                <div className="flex min-h-[44px] items-center gap-2">
                                    <input
                                        id="remove_cover"
                                        type="checkbox"
                                        checked={data.remove_cover}
                                        onChange={(event) => {
                                            const checked =
                                                event.target.checked;
                                            setData('remove_cover', checked);
                                            if (checked) {
                                                setData('cover', null);
                                                if (coverInputRef.current) {
                                                    coverInputRef.current.value =
                                                        '';
                                                }
                                            }
                                        }}
                                        disabled={processing}
                                        className="size-4 shrink-0 accent-primary"
                                    />
                                    <Label htmlFor="remove_cover">
                                        {t('cover.remove', {
                                            defaultValue:
                                                'Mevcut kapağı kaldır',
                                        })}
                                    </Label>
                                </div>
                            ) : null}
                        </div>
                    </div>
                </SectionCard>

                {progress ? (
                    <p role="status" className="text-sm text-muted-foreground">
                        {tUi('upload_progress', {
                            percent: progress.percentage ?? 0,
                            defaultValue: `Yükleniyor: ${progress.percentage ?? 0}`,
                        })}
                    </p>
                ) : null}

                <div>
                    <Button type="submit" size="lg" disabled={processing}>
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : tUi('save_changes', {
                                  defaultValue: 'Değişiklikleri kaydet',
                              })}
                    </Button>
                </div>
            </form>
        </ManagementLayout>
    );
}
