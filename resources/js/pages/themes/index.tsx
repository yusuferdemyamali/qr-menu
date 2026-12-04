import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, ExternalLink, Monitor, Smartphone } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import InputError from '@/components/input-error';
import { PageHeader, SectionCard, StatusNote } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import ManagementLayout from '@/layouts/management-layout';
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
    status?: string | null;
};

type AppearanceForm = {
    theme_key: string;
    primary_color: string;
    font_key: string;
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
    status,
}: AppearanceProps) {
    const form = useForm<AppearanceForm>({
        theme_key: current.theme_key,
        primary_color: current.primary_color,
        font_key: current.font_key,
    });
    const { data, setData, patch, processing, errors, isDirty } = form;

    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = [
        pageErrors?.theme_key,
        pageErrors?.primary_color,
        pageErrors?.font_key,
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
                    'Kaydedilmemiş görünüm değişiklikleri var. Sayfadan ayrılmak istiyor musunuz?',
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
            primary_color: colorWasDefault
                ? nextTheme.default_primary_color
                : data.primary_color,
            font_key: fontWasDefault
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
            <Head title="Görünüm" />
            <PageHeader
                eyebrow="Yönetim"
                title="Görünüm"
                description="Temanızı seçin, rengini ve yazı tipini ayarlayın. Önizleme anında güncellenir; yayınlamak için kaydedin."
                actions={
                    <Button variant="outline" asChild>
                        <a href="/">
                            <ExternalLink />
                            Menüyü aç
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
                        title="Canlı önizleme"
                        description="Gerçek menü sayfasıdır; kaydetmeden yayınlanan menü değişmez."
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
                                {mobilePreviewOpen ? 'Gizle' : 'Göster'}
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
                                aria-label="Önizleme genişliği"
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
                                    Telefon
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
                                    Geniş
                                </Button>
                            </div>
                            <p className="mb-3 text-[13px] text-muted-foreground">
                                Telefon dar görünüm, Geniş panel genişliğidir.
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
                                            Önizleme yükleniyor
                                        </p>
                                    ) : null}
                                    <iframe
                                        ref={previewRef}
                                        key={debouncedSrc}
                                        src={debouncedSrc}
                                        title="Seçili görünümün önizlemesi"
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
                        title="Tema"
                        description="Hazır temalar aynı içeriği farklı yerleşimle gösterir. Seçmek için karta dokunun."
                    >
                        <fieldset disabled={processing}>
                            <legend className="sr-only">Tema</legend>
                            <div className="grid gap-3 min-[360px]:grid-cols-2 xl:grid-cols-3">
                                {themes.map((theme) => {
                                    const selected =
                                        data.theme_key === theme.key;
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
                                                    aria-describedby={`tema-aciklama-${theme.key}`}
                                                    className="size-4 shrink-0 accent-primary"
                                                />
                                                <span
                                                    className="min-w-0 flex-1 truncate text-[15px] font-semibold"
                                                    title={theme.label}
                                                >
                                                    {theme.label}
                                                </span>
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
                                                        Yayında
                                                    </Badge>
                                                ) : null}
                                            </span>
                                            <span
                                                id={`tema-aciklama-${theme.key}`}
                                                className="text-[13px] leading-relaxed break-words text-muted-foreground"
                                            >
                                                {theme.description}
                                            </span>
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
                        title="Vurgu rengi"
                        description={`Seçili: ${colorLabel(data.primary_color)} (${data.primary_color})`}
                    >
                        <div
                            role="radiogroup"
                            aria-label="Vurgu rengi"
                            aria-disabled={processing}
                            className="flex flex-wrap gap-3"
                        >
                            {visibleColors.map((color) => {
                                const selected =
                                    data.primary_color === color.value;
                                const isNative =
                                    selectedTheme?.default_primary_color ===
                                    color.value;
                                return (
                                    <label
                                        key={color.value}
                                        title={`${color.label} (${color.value})${isNative ? ' — Tema varsayılanı' : ''}`}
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
                                            aria-label={`${color.label} (${color.value})${isNative ? ' — Tema varsayılanı' : ''}`}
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
                                            {isNative ? ' • Tema' : ''}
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

                    <SectionCard title="Yazı tipi">
                        <Label htmlFor="font_key">Yazı tipi</Label>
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
                                                      fontFamily: optionFamily,
                                                  }
                                                : undefined
                                        }
                                    >
                                        {font.label}
                                        {isThemeDefault
                                            ? ' (Temanın yazı tipi)'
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
                            Örnek: Çay, kahve ve tatlı — 135,00 ₺
                        </p>
                        <p
                            id="font_key-help"
                            className="text-sm text-muted-foreground"
                        >
                            Temanın yazı tipi, seçili tasarımın başlık ve metin
                            yazı tiplerini kullanır.
                        </p>
                        <InputError
                            message={errors.font_key}
                            id="font_key-error"
                        />
                    </SectionCard>

                    {selectedTheme ? (
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyThemeDefaults}
                                disabled={processing}
                                className="min-h-[44px] active:scale-[0.98]"
                            >
                                Tema varsayılanlarını kullan (
                                {colorLabel(
                                    selectedTheme.default_primary_color,
                                )}
                                )
                            </Button>
                        </div>
                    ) : null}

                    {isDirty ? (
                        <p
                            aria-live="polite"
                            className="text-sm font-medium text-foreground"
                        >
                            Kaydedilmemiş değişiklikler var. Önizleme güncel
                            seçimi gösterir; yayınlamak için kaydedin.
                        </p>
                    ) : null}

                    <div>
                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing || !isDirty}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            {processing ? 'Kaydediliyor' : 'Görünümü kaydet'}
                        </Button>
                    </div>
                </form>
            </div>
        </ManagementLayout>
    );
}
