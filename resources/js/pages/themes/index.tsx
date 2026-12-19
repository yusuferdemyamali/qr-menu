import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, ExternalLink, Lock, Monitor, Smartphone } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import InputError from '@/components/input-error';
import { PageHeader, SectionCard, StatusNote } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n/use-translation';
import ManagementLayout from '@/layouts/management-layout';
import type { ThemeEntitlements } from '@/types/subscription';
import { initProductDetails } from '../../public/product-details';

type ThemeOption = {
    key: string;
    label: string;
    description: string;
    default_primary_color: string;
    default_font_key: string;
    default_display_font?: string;
    preview_image: string;
};

type FontOption = {
    key: string;
    label: string;
    family?: string;
};

type ColorOption = {
    value: string;
    label: string;
    is_theme_default: boolean;
};

type AppearanceProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    themes: ThemeOption[];
    fonts: FontOption[];
    colors: ColorOption[];
    current: { theme_key: string; primary_color: string; font_key: string };
    preview_url: string;
    entitlements?: ThemeEntitlements | null;
    status?: string | null;
};

type AppearanceForm = {
    theme_key: string;
    primary_color: string;
    font_key: string;
    hide_branding?: boolean;
};

const SELECT_CLASS =
    'flex min-h-[44px] w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm';

export default function AppearanceIndex({
    tenant,
    owner,
    themes,
    fonts,
    colors,
    current,
    preview_url,
    entitlements,
    status,
}: AppearanceProps) {
    const { t } = useTranslation('themes');
    const { t: tSub } = useTranslation('subscription');
    const { t: tUi } = useTranslation('ui');
    const brandingOptOutAllowed = entitlements?.removeBranding === true;
    const form = useForm<AppearanceForm>({
        theme_key: current.theme_key,
        primary_color: current.primary_color,
        font_key: current.font_key,
        ...(brandingOptOutAllowed
            ? { hide_branding: entitlements?.currentBranding === false }
            : {}),
    });
    const { data, setData, patch, processing, errors, isDirty } = form;

    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = [
        pageErrors?.theme_key,
        pageErrors?.primary_color,
        pageErrors?.font_key,
        pageErrors?.hide_branding,
    ].filter((message): message is string => Boolean(message));

    const submittingRef = useRef(false);
    const [device, setDevice] = useState<'mobile' | 'wide'>('mobile');
    const [mobilePreviewOpen, setMobilePreviewOpen] = useState(false);
    const [previewLoaded, setPreviewLoaded] = useState(false);
    const previewRef = useRef<HTMLIFrameElement>(null);

    const previewSrc = useMemo(() => {
        const params = new URLSearchParams({
            theme_key: data.theme_key,
            primary_color: data.primary_color,
            font_key: data.font_key,
        });
        return `${preview_url}?${params.toString()}`;
    }, [preview_url, data.theme_key, data.primary_color, data.font_key]);

    const [debouncedSrc, setDebouncedSrc] = useState(previewSrc);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setDebouncedSrc(previewSrc);
        }, 250);
        return () => window.clearTimeout(timer);
    }, [previewSrc]);

    useEffect(() => {
        setPreviewLoaded(false);
    }, [debouncedSrc]);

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
                    t('unsaved_leave', {
                        defaultValue:
                            'Kaydedilmemiş görünüm değişiklikleri var. Sayfadan ayrılmak istiyor musunuz?',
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

    const selectedTheme = themes.find((theme) => theme.key === data.theme_key);
    const allowedThemeKeys = entitlements?.allowedThemes ?? null;
    const isThemeLocked = (key: string) =>
        allowedThemeKeys !== null && !allowedThemeKeys.includes(key);
    const selectedThemeLocked = isThemeLocked(data.theme_key);
    const customFontsAllowed = !entitlements || entitlements.customFonts;
    const advancedColorsAllowed = !entitlements || entitlements.advancedColors;
    const selectedDisplayFont = selectedTheme?.default_display_font ?? null;
    const selectedFont = fonts.find((font) => font.key === data.font_key);
    const sampleFamily =
        selectedFont?.family &&
        selectedFont.key !== 'theme' &&
        selectedFont.family.trim() !== ''
            ? `'${selectedFont.family}', system-ui, sans-serif`
            : 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
    const colorLabel = (value: string) =>
        colors.find((color) => color.value === value)?.label ?? value;

    const visibleColors = useMemo(
        () =>
            colors.filter(
                (color) =>
                    !color.is_theme_default ||
                    color.value === selectedTheme?.default_primary_color ||
                    color.value === data.primary_color,
            ),
        [colors, selectedTheme?.default_primary_color, data.primary_color],
    );

    const effectiveColors = useMemo(() => {
        if (!advancedColorsAllowed && selectedTheme) {
            return colors.filter(
                (color) => color.value === selectedTheme.default_primary_color,
            );
        }
        return visibleColors;
    }, [advancedColorsAllowed, colors, selectedTheme, visibleColors]);

    const displayColor =
        !advancedColorsAllowed && selectedTheme
            ? selectedTheme.default_primary_color
            : data.primary_color;

    const handleThemeSelect = (nextKey: string) => {
        if (nextKey === data.theme_key) {
            return;
        }
        const previousTheme = themes.find(
            (theme) => theme.key === data.theme_key,
        );
        const nextTheme = themes.find((theme) => theme.key === nextKey);
        if (!previousTheme || !nextTheme) {
            return;
        }
        const colorWasDefault =
            data.primary_color === previousTheme.default_primary_color;
        const fontWasDefault = data.font_key === previousTheme.default_font_key;
        setData({
            theme_key: nextKey,
            primary_color:
                !advancedColorsAllowed || colorWasDefault
                    ? nextTheme.default_primary_color
                    : data.primary_color,
            font_key:
                !customFontsAllowed || fontWasDefault
                    ? nextTheme.default_font_key
                    : data.font_key,
        });
    };

    const applyThemeDefaults = () => {
        if (!selectedTheme) {
            return;
        }
        setData({
            theme_key: data.theme_key,
            primary_color: selectedTheme.default_primary_color,
            font_key: selectedTheme.default_font_key,
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        if (selectedThemeLocked) {
            return;
        }
        submittingRef.current = true;
        patch('/yonetim/gorunum', {
            preserveScroll: true,
            onFinish: () => {
                submittingRef.current = false;
            },
        });
    };

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title={t('head_title', { defaultValue: 'Görünüm' })} />
            <PageHeader
                eyebrow={t('header.eyebrow', {
                    defaultValue: 'Yönetim',
                })}
                title={t('header.title', { defaultValue: 'Görünüm' })}
                description={t('header.description', {
                    defaultValue:
                        'Temanızı seçin, rengini ve yazı tipini ayarlayın. Önizleme anında güncellenir; yayınlamak için kaydedin.',
                })}
                actions={
                    <Button variant="outline" asChild>
                        <a href="/">
                            <ExternalLink />
                            {t('open_menu', {
                                defaultValue: 'Menüyü aç',
                            })}
                        </a>
                    </Button>
                }
            />

            {status ? (
                <div className="mt-5">
                    <StatusNote>{status}</StatusNote>
                </div>
            ) : null}

            <div className="mt-5">
                <FormErrorSummary messages={messages} />
            </div>

            <div className="mt-6 grid items-start gap-6 lg:grid-cols-[400px_minmax(0,1fr)]">
                <div
                    id="canli-onizleme"
                    className="order-1 scroll-mt-24 lg:sticky lg:top-24"
                >
                    <SectionCard
                        title={t('preview.title', {
                            defaultValue: 'Canlı önizleme',
                        })}
                        description={t('preview.description', {
                            defaultValue:
                                'Gerçek menü sayfasıdır; kaydetmeden yayınlanan menü değişmez.',
                        })}
                        actions={
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setMobilePreviewOpen((open) => !open)
                                }
                                aria-expanded={mobilePreviewOpen}
                                aria-controls="canli-onizleme-govde"
                                className="min-h-[44px] active:scale-[0.98] lg:hidden"
                            >
                                {mobilePreviewOpen
                                    ? t('preview.hide', {
                                          defaultValue: 'Gizle',
                                      })
                                    : t('preview.show', {
                                          defaultValue: 'Göster',
                                      })}
                            </Button>
                        }
                    >
                        <div
                            id="canli-onizleme-govde"
                            className={
                                mobilePreviewOpen ? 'block' : 'hidden lg:block'
                            }
                        >
                            <div
                                role="group"
                                aria-label={t('preview.width_label', {
                                    defaultValue: 'Önizleme genişliği',
                                })}
                                className="mb-3 flex gap-2"
                            >
                                <Button
                                    type="button"
                                    variant={
                                        device === 'mobile'
                                            ? 'default'
                                            : 'outline'
                                    }
                                    size="sm"
                                    onClick={() => setDevice('mobile')}
                                    aria-pressed={device === 'mobile'}
                                    className="min-h-[44px] active:scale-[0.98]"
                                >
                                    <Smartphone />
                                    {t('preview.phone', {
                                        defaultValue: 'Telefon',
                                    })}
                                </Button>
                                <Button
                                    type="button"
                                    variant={
                                        device === 'wide'
                                            ? 'default'
                                            : 'outline'
                                    }
                                    size="sm"
                                    onClick={() => setDevice('wide')}
                                    aria-pressed={device === 'wide'}
                                    className="min-h-[44px] active:scale-[0.98]"
                                >
                                    <Monitor />
                                    {t('preview.wide', {
                                        defaultValue: 'Geniş',
                                    })}
                                </Button>
                            </div>
                            <p className="mb-3 text-[13px] text-muted-foreground">
                                {t('preview.hint', {
                                    defaultValue:
                                        'Telefon dar görünüm, Geniş panel genişliğidir.',
                                })}
                            </p>
                            <div
                                className={`mx-auto w-full transition-[max-width] duration-200 ${
                                    device === 'mobile'
                                        ? 'max-w-[390px]'
                                        : 'max-w-full'
                                }`}
                            >
                                <div className="relative overflow-hidden rounded-[12px] border border-border">
                                    {!previewLoaded ? (
                                        <p
                                            role="status"
                                            className="absolute inset-0 flex items-center justify-center bg-muted text-sm text-muted-foreground"
                                        >
                                            {t('preview.loading', {
                                                defaultValue:
                                                    'Önizleme yükleniyor',
                                            })}
                                        </p>
                                    ) : null}
                                    <iframe
                                        ref={previewRef}
                                        key={debouncedSrc}
                                        src={debouncedSrc}
                                        title={t('preview.frame_title', {
                                            defaultValue:
                                                'Seçili görünümün önizlemesi',
                                        })}
                                        sandbox="allow-same-origin"
                                        onLoad={() => {
                                            setPreviewLoaded(true);
                                            // Preview iframe blocks its own
                                            // scripts; bind the shared
                                            // dialog initializer from the
                                            // parent (same-origin access).
                                            const doc =
                                                previewRef.current
                                                    ?.contentDocument;
                                            if (doc) initProductDetails(doc);
                                        }}
                                        className="h-[500px] w-full border-0 bg-white sm:h-[560px] md:h-[680px]"
                                    />
                                </div>
                            </div>
                        </div>
                    </SectionCard>
                </div>

                <form
                    onSubmit={submit}
                    className="order-2 flex min-w-0 flex-col gap-6"
                    noValidate
                >
                    <SectionCard
                        title={t('theme.title', { defaultValue: 'Tema' })}
                        description={t('theme.description', {
                            defaultValue:
                                'Hazır temalar aynı içeriği farklı yerleşimle gösterir. Seçmek için karta dokunun.',
                        })}
                    >
                        <fieldset disabled={processing}>
                            <legend className="sr-only">
                                {t('theme.legend', { defaultValue: 'Tema' })}
                            </legend>
                            <div className="grid gap-3 min-[360px]:grid-cols-2 xl:grid-cols-3">
                                {themes.map((theme) => {
                                    const selected =
                                        data.theme_key === theme.key;
                                    const locked = isThemeLocked(theme.key);
                                    return (
                                        <label
                                            key={theme.key}
                                            className={`flex min-h-[44px] flex-col gap-2.5 rounded-[16px] border p-3 transition-colors duration-150 focus-within:outline-2 focus-within:outline-offset-3 focus-within:outline-ring ${
                                                processing
                                                    ? 'cursor-not-allowed opacity-60'
                                                    : 'cursor-pointer'
                                            } ${
                                                selected
                                                    ? 'border-primary bg-accent'
                                                    : 'border-border hover:bg-accent/50'
                                            }`}
                                        >
                                            <span className="flex min-w-0 items-center gap-2">
                                                <input
                                                    type="radio"
                                                    name="theme_key"
                                                    value={theme.key}
                                                    checked={selected}
                                                    onChange={() =>
                                                        handleThemeSelect(
                                                            theme.key,
                                                        )
                                                    }
                                                    aria-describedby={
                                                        locked
                                                            ? `tema-aciklama-${theme.key} tema-kilit-${theme.key}`
                                                            : `tema-aciklama-${theme.key}`
                                                    }
                                                    className="size-4 shrink-0 accent-primary"
                                                />
                                                <span
                                                    className="min-w-0 flex-1 truncate text-[15px] font-semibold"
                                                    title={theme.label}
                                                >
                                                    {theme.label}
                                                </span>
                                                {locked ? (
                                                    <Badge
                                                        variant="outline"
                                                        className="shrink-0 gap-1 border-brand-control-border text-brand-forest"
                                                    >
                                                        <Lock
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        {t('theme.locked', {
                                                            defaultValue:
                                                                'Kilitli',
                                                        })}
                                                    </Badge>
                                                ) : null}
                                            </span>
                                            <span className="relative block">
                                                <img
                                                    src={theme.preview_image}
                                                    alt=""
                                                    loading="lazy"
                                                    decoding="async"
                                                    className="aspect-[3/4] w-full rounded-[10px] border border-border bg-muted object-cover object-top"
                                                />
                                                {current.theme_key ===
                                                theme.key ? (
                                                    <Badge className="absolute top-2 right-2 shadow-sm">
                                                        {t('theme.live', {
                                                            defaultValue:
                                                                'Yayında',
                                                        })}
                                                    </Badge>
                                                ) : null}
                                            </span>
                                            <span
                                                id={`tema-aciklama-${theme.key}`}
                                                className="text-[13px] leading-relaxed break-words text-muted-foreground"
                                            >
                                                {theme.description}
                                            </span>
                                            {locked ? (
                                                <span
                                                    id={`tema-kilit-${theme.key}`}
                                                    className="text-[13px] leading-relaxed break-words text-muted-foreground"
                                                >
                                                    {t('theme.locked_note', {
                                                        defaultValue:
                                                            'Plus ve Premium paketlerde.',
                                                    })}{' '}
                                                    <Link
                                                        href="/yonetim/abonelik#planlar"
                                                        className="font-medium text-foreground underline underline-offset-4 hover:text-brand-forest"
                                                    >
                                                        {tSub(
                                                            'view_in_subscription',
                                                            {
                                                                defaultValue:
                                                                    'Abonelik durumunuzu Abonelik ekranında görebilirsiniz',
                                                            },
                                                        )}
                                                    </Link>
                                                    .
                                                </span>
                                            ) : null}
                                        </label>
                                    );
                                })}
                            </div>
                            <InputError
                                message={errors.theme_key}
                                id="theme_key-error"
                            />
                        </fieldset>
                    </SectionCard>

                    <SectionCard
                        title={t('color.title', {
                            defaultValue: 'Vurgu rengi',
                        })}
                        description={t('color.selected', {
                            color: colorLabel(displayColor),
                            value: displayColor,
                            defaultValue: `Seçili: ${colorLabel(displayColor)} (${displayColor})`,
                        })}
                    >
                        {!advancedColorsAllowed ? (
                            <p className="mb-3 text-[13px] leading-relaxed text-muted-foreground">
                                {t('color.basic_note', {
                                    defaultValue:
                                        'Temel renk kullanılıyor. Gelişmiş renkler Plus ve Premium paketlerde.',
                                })}{' '}
                                <Link
                                    href="/yonetim/abonelik#planlar"
                                    className="font-medium text-foreground underline underline-offset-4 hover:text-brand-forest"
                                >
                                    {tSub('view_in_subscription', {
                                        defaultValue:
                                            'Abonelik durumunuzu Abonelik ekranında görebilirsiniz',
                                    })}
                                </Link>
                                .
                            </p>
                        ) : null}
                        <div
                            role="radiogroup"
                            aria-label={t('color.group_label', {
                                defaultValue: 'Vurgu rengi',
                            })}
                            aria-disabled={processing}
                            className="flex flex-wrap gap-3"
                        >
                            {effectiveColors.map((color) => {
                                const selected = displayColor === color.value;
                                const isNative =
                                    selectedTheme?.default_primary_color ===
                                    color.value;
                                return (
                                    <label
                                        key={color.value}
                                        title={t('color.option_title', {
                                            label: color.label,
                                            value: color.value,
                                            native: isNative
                                                ? t('color.native_suffix', {
                                                      defaultValue:
                                                          ' — Tema varsayılanı',
                                                  })
                                                : '',
                                            defaultValue: `${color.label} (${color.value})${isNative ? ' — Tema varsayılanı' : ''}`,
                                        })}
                                        className={`flex min-h-[44px] min-w-[44px] flex-col items-center gap-1 rounded-lg p-1 focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 focus-within:ring-offset-background focus-within:outline-none ${
                                            processing
                                                ? 'cursor-not-allowed opacity-60'
                                                : 'cursor-pointer'
                                        } ${selected ? 'bg-accent' : ''}`}
                                    >
                                        <input
                                            type="radio"
                                            name="primary_color"
                                            value={color.value}
                                            checked={selected}
                                            onChange={() =>
                                                setData(
                                                    'primary_color',
                                                    color.value,
                                                )
                                            }
                                            aria-label={t(
                                                'color.option_title',
                                                {
                                                    label: color.label,
                                                    value: color.value,
                                                    native: isNative
                                                        ? t(
                                                              'color.native_suffix',
                                                              {
                                                                  defaultValue:
                                                                      ' — Tema varsayılanı',
                                                              },
                                                          )
                                                        : '',
                                                    defaultValue: `${color.label} (${color.value})${isNative ? ' — Tema varsayılanı' : ''}`,
                                                },
                                            )}
                                            disabled={processing}
                                            className="sr-only"
                                        />
                                        <span
                                            aria-hidden="true"
                                            style={{
                                                backgroundColor: color.value,
                                            }}
                                            className={`flex size-11 items-center justify-center rounded-full border border-black/10 ${
                                                selected
                                                    ? 'ring-2 ring-ring ring-offset-2 ring-offset-background'
                                                    : ''
                                            }`}
                                        >
                                            {selected ? (
                                                <span className="flex size-6 items-center justify-center rounded-full bg-white ring-1 ring-black/60">
                                                    <Check
                                                        className="size-4 text-black"
                                                        strokeWidth={3.5}
                                                    />
                                                </span>
                                            ) : null}
                                        </span>
                                        <span className="max-w-[72px] text-center text-xs break-words text-muted-foreground">
                                            {color.label}
                                            {isNative
                                                ? t('color.native_short', {
                                                      defaultValue: ' • Tema',
                                                  })
                                                : ''}
                                        </span>
                                    </label>
                                );
                            })}
                        </div>
                        <InputError
                            message={errors.primary_color}
                            id="primary_color-error"
                        />
                    </SectionCard>

                    <SectionCard
                        title={t('font.title', {
                            defaultValue: 'Yazı tipi',
                        })}
                    >
                        {customFontsAllowed ? (
                            <>
                                <Label htmlFor="font_key">
                                    {t('font.label', {
                                        defaultValue: 'Yazı tipi',
                                    })}
                                </Label>
                                <select
                                    id="font_key"
                                    value={data.font_key}
                                    onChange={(event) =>
                                        setData('font_key', event.target.value)
                                    }
                                    aria-invalid={Boolean(errors.font_key)}
                                    aria-describedby={
                                        errors.font_key
                                            ? 'font_key-error'
                                            : 'font_key-help'
                                    }
                                    disabled={processing}
                                    className={SELECT_CLASS}
                                >
                                    {fonts.map((font) => {
                                        const isThemeDefault =
                                            selectedDisplayFont !== null &&
                                            font.key !== 'theme' &&
                                            font.key === selectedDisplayFont;
                                        const optionFamily =
                                            font.family &&
                                            font.key !== 'theme' &&
                                            font.family.trim() !== ''
                                                ? `'${font.family}', system-ui, sans-serif`
                                                : undefined;
                                        return (
                                            <option
                                                key={font.key}
                                                value={font.key}
                                                style={
                                                    optionFamily
                                                        ? {
                                                              fontFamily:
                                                                  optionFamily,
                                                          }
                                                        : undefined
                                                }
                                            >
                                                {font.label}
                                                {isThemeDefault
                                                    ? t('font.theme_default', {
                                                          defaultValue:
                                                              ' (Temanın yazı tipi)',
                                                      })
                                                    : ''}
                                            </option>
                                        );
                                    })}
                                </select>
                                <p
                                    aria-live="polite"
                                    style={{ fontFamily: sampleFamily }}
                                    className="text-base leading-relaxed break-words text-foreground"
                                >
                                    {t('font.sample', {
                                        defaultValue:
                                            'Örnek: Çay, kahve ve tatlı — 135,00 ₺',
                                    })}
                                </p>
                                <p
                                    id="font_key-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    {t('font.help', {
                                        defaultValue:
                                            'Temanın yazı tipi, seçili tasarımın başlık ve metin yazı tiplerini kullanır.',
                                    })}
                                </p>
                                <InputError
                                    message={errors.font_key}
                                    id="font_key-error"
                                />
                            </>
                        ) : (
                            <>
                                <p className="text-[15px] font-medium">
                                    {t('font.locked_title', {
                                        defaultValue:
                                            'Temanın yazı tipi kullanılıyor',
                                    })}
                                </p>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {t('font.locked_note', {
                                        defaultValue:
                                            'Özel yazı tipleri Plus ve Premium paketlerde.',
                                    })}{' '}
                                    <Link
                                        href="/yonetim/abonelik#planlar"
                                        className="font-medium text-foreground underline underline-offset-4 hover:text-brand-forest"
                                    >
                                        {tSub('view_in_subscription', {
                                            defaultValue:
                                                'Abonelik durumunuzu Abonelik ekranında görebilirsiniz',
                                        })}
                                    </Link>
                                    .
                                </p>
                            </>
                        )}
                    </SectionCard>

                    {brandingOptOutAllowed ? (
                        <SectionCard
                            title={t('branding.title', {
                                defaultValue: 'Marka ibaresi',
                            })}
                        >
                            <div className="flex min-h-[44px] items-center gap-2.5">
                                <Checkbox
                                    id="hide_branding"
                                    checked={data.hide_branding ?? false}
                                    onCheckedChange={(checked) =>
                                        setData(
                                            'hide_branding',
                                            checked === true,
                                        )
                                    }
                                    disabled={processing}
                                    aria-describedby={
                                        errors.hide_branding
                                            ? 'hide_branding-error'
                                            : 'hide_branding-help'
                                    }
                                />
                                <Label htmlFor="hide_branding">
                                    {t('branding.hide', {
                                        defaultValue:
                                            'menuvilla ibaresini gizle',
                                    })}
                                </Label>
                            </div>
                            <p
                                id="hide_branding-help"
                                className="text-sm text-muted-foreground"
                            >
                                {t('branding.help', {
                                    defaultValue:
                                        'Seçiliyken yayınlanan menüde menuvilla ibaresi görünmez.',
                                })}
                            </p>
                            <InputError
                                message={errors.hide_branding}
                                id="hide_branding-error"
                            />
                        </SectionCard>
                    ) : null}

                    {selectedTheme ? (
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyThemeDefaults}
                                disabled={processing}
                                className="min-h-[44px] active:scale-[0.98]"
                            >
                                {t('use_defaults', {
                                    color: colorLabel(
                                        selectedTheme.default_primary_color,
                                    ),
                                    defaultValue: `Tema varsayılanlarını kullan (${colorLabel(selectedTheme.default_primary_color)})`,
                                })}
                            </Button>
                        </div>
                    ) : null}

                    {isDirty ? (
                        <p
                            aria-live="polite"
                            className="text-sm font-medium text-foreground"
                        >
                            {t('unsaved_note', {
                                defaultValue:
                                    'Kaydedilmemiş değişiklikler var. Önizleme güncel seçimi gösterir; yayınlamak için kaydedin.',
                            })}
                        </p>
                    ) : null}

                    <div>
                        {selectedThemeLocked ? (
                            <p
                                role="note"
                                id="kilitli-tema-notu"
                                className="mb-3 text-sm leading-relaxed text-muted-foreground"
                            >
                                {t('locked_note', {
                                    defaultValue:
                                        'Seçili tema paketinizde kapalı; önizlemeyi inceleyebilirsiniz. Kaydetme bu tema için kapalı.',
                                })}{' '}
                                <Link
                                    href="/yonetim/abonelik#planlar"
                                    className="font-medium text-foreground underline underline-offset-4 hover:text-brand-forest"
                                >
                                    {tSub('view_in_subscription', {
                                        defaultValue:
                                            'Abonelik durumunuzu Abonelik ekranında görebilirsiniz',
                                    })}
                                </Link>
                                .
                            </p>
                        ) : null}
                        <Button
                            type="submit"
                            size="lg"
                            disabled={
                                processing || !isDirty || selectedThemeLocked
                            }
                            aria-describedby={
                                selectedThemeLocked
                                    ? 'kilitli-tema-notu'
                                    : undefined
                            }
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            {processing
                                ? tUi('saving', {
                                      defaultValue: 'Kaydediliyor',
                                  })
                                : t('save', {
                                      defaultValue: 'Görünümü kaydet',
                                  })}
                        </Button>
                    </div>
                </form>
            </div>
        </ManagementLayout>
    );
}
