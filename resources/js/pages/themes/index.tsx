import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, Monitor, Smartphone } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import ManagementLayout from '@/layouts/management-layout';

type ThemeOption = {
    key: string;
    label: string;
    description: string;
    default_primary_color: string;
    default_font_key: string;
};

type FontOption = {
    key: string;
    label: string;
};

type ColorOption = {
    value: string;
    label: string;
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

function ThemeSchematic({ themeKey }: { themeKey: string }) {
    if (themeKey === 'premium') {
        return (
            <div
                aria-hidden="true"
                className="flex h-20 flex-col gap-1.5 rounded-lg bg-stone-950 p-2"
            >
                <div className="mx-auto h-2.5 w-2/3 rounded-full bg-stone-600" />
                <div className="grid flex-1 grid-cols-2 gap-1.5">
                    <div className="rounded bg-stone-800" />
                    <div className="rounded bg-stone-800" />
                </div>
            </div>
        );
    }
    if (themeKey === 'cafe') {
        return (
            <div
                aria-hidden="true"
                className="flex h-20 flex-col gap-1.5 rounded-lg bg-orange-100 p-2"
            >
                <div className="h-9 rounded-xl bg-orange-300/70" />
                <div className="flex items-center gap-1.5">
                    <div className="h-2 w-1/2 rounded-full bg-stone-500" />
                    <div className="h-4 w-10 rounded-full bg-stone-700" />
                </div>
            </div>
        );
    }
    return (
        <div
            aria-hidden="true"
            className="flex h-20 flex-col justify-center gap-1.5 rounded-lg bg-stone-100 p-2"
        >
            <div className="flex items-center gap-1.5">
                <div className="size-5 shrink-0 rounded bg-stone-300" />
                <div className="h-2 flex-1 rounded-full bg-stone-400" />
            </div>
            <div className="flex items-center gap-1.5">
                <div className="size-5 shrink-0 rounded bg-stone-300" />
                <div className="h-2 flex-1 rounded-full bg-stone-400" />
            </div>
            <div className="flex items-center gap-1.5">
                <div className="size-5 shrink-0 rounded bg-stone-300" />
                <div className="h-2 w-2/3 rounded-full bg-stone-400" />
            </div>
        </div>
    );
}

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
    const [device, setDevice] = useState<'mobile' | 'desktop'>('mobile');
    const [previewLoaded, setPreviewLoaded] = useState(false);

    const previewSrc = useMemo(() => {
        const params = new URLSearchParams({
            theme_key: data.theme_key,
            primary_color: data.primary_color,
            font_key: data.font_key,
        });
        return `${preview_url}?${params.toString()}`;
    }, [preview_url, data.theme_key, data.primary_color, data.font_key]);

    useEffect(() => {
        setPreviewLoaded(false);
    }, [previewSrc]);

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
    const colorLabel = (value: string) =>
        colors.find((color) => color.value === value)?.label ?? value;

    const applyThemeDefaults = () => {
        if (!selectedTheme) {
            return;
        }
        setData('primary_color', selectedTheme.default_primary_color);
        setData('font_key', selectedTheme.default_font_key);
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
            <h1 className="text-3xl font-semibold tracking-tight">Görünüm</h1>
            <p className="mt-2 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                Temanızı seçin, rengini ve yazı tipini ayarlayın. Önizleme
                anında güncellenir; yayınlamak için kaydedin. Yayınlanan menüyü
                görmek için{' '}
                <a
                    href="/"
                    className="underline underline-offset-4 active:opacity-70"
                >
                    menüyü açın
                </a>
                .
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

            <form
                onSubmit={submit}
                className="mt-6 flex flex-col gap-6"
                noValidate
            >
                <fieldset disabled={processing}>
                    <legend className="text-lg font-semibold tracking-tight">
                        Tema
                    </legend>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Üç tema da aynı menü içeriğini farklı yerleşimle
                        gösterir.
                    </p>
                    <div className="mt-3 grid gap-3 sm:grid-cols-3">
                        {themes.map((theme) => {
                            const selected = data.theme_key === theme.key;
                            return (
                                <label
                                    key={theme.key}
                                    className={`flex min-h-[44px] flex-col gap-2 rounded-xl border p-3 transition-colors focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 focus-within:ring-offset-background focus-within:outline-none ${
                                        processing
                                            ? 'cursor-not-allowed opacity-60'
                                            : 'cursor-pointer'
                                    } ${
                                        selected
                                            ? 'border-primary bg-accent'
                                            : 'border-border hover:bg-accent/50'
                                    }`}
                                >
                                    <span className="flex items-center gap-2">
                                        <input
                                            type="radio"
                                            name="theme_key"
                                            value={theme.key}
                                            checked={selected}
                                            onChange={() =>
                                                setData('theme_key', theme.key)
                                            }
                                            aria-describedby={`tema-aciklama-${theme.key}`}
                                            className="size-4 shrink-0 accent-primary"
                                        />
                                        <span className="text-base font-medium">
                                            {theme.label}
                                        </span>
                                        {current.theme_key === theme.key ? (
                                            <span className="ml-auto rounded-full bg-primary px-2 py-0.5 text-xs font-medium text-primary-foreground">
                                                Yayında
                                            </span>
                                        ) : null}
                                    </span>
                                    <ThemeSchematic themeKey={theme.key} />
                                    <span
                                        id={`tema-aciklama-${theme.key}`}
                                        className="text-sm leading-relaxed break-words text-muted-foreground"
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

                <div className="flex min-w-0 flex-col gap-2">
                    <span
                        id="renk-baslik"
                        className="text-lg font-semibold tracking-tight"
                    >
                        Vurgu rengi
                    </span>
                    <div
                        role="radiogroup"
                        aria-labelledby="renk-baslik"
                        aria-disabled={processing}
                        className="flex flex-wrap gap-3"
                    >
                        {colors.map((color) => {
                            const selected = data.primary_color === color.value;
                            return (
                                <label
                                    key={color.value}
                                    title={`${color.label} (${color.value})`}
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
                                        aria-label={`${color.label} (${color.value})`}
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
                                            <Check
                                                className="size-5 text-white"
                                                strokeWidth={3}
                                            />
                                        ) : null}
                                    </span>
                                    <span className="max-w-[72px] text-center text-xs break-words text-muted-foreground">
                                        {color.label}
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Seçili: {colorLabel(data.primary_color)} (
                        {data.primary_color})
                    </p>
                    <InputError
                        message={errors.primary_color}
                        id="primary_color-error"
                    />
                </div>

                <div className="flex min-w-0 flex-col gap-2">
                    <Label htmlFor="font_key">Yazı tipi</Label>
                    <select
                        id="font_key"
                        value={data.font_key}
                        onChange={(event) =>
                            setData('font_key', event.target.value)
                        }
                        aria-invalid={Boolean(errors.font_key)}
                        aria-describedby={
                            errors.font_key ? 'font_key-error' : 'font_key-help'
                        }
                        disabled={processing}
                        className={SELECT_CLASS}
                    >
                        {fonts.map((font) => (
                            <option key={font.key} value={font.key}>
                                {font.label}
                            </option>
                        ))}
                    </select>
                    <p
                        id="font_key-help"
                        className="text-sm text-muted-foreground"
                    >
                        Sistem yazı tipleri kullanılır; ek yükleme yapılmaz.
                    </p>
                    <InputError message={errors.font_key} id="font_key-error" />
                </div>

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
                            {colorLabel(selectedTheme.default_primary_color)})
                        </Button>
                    </div>
                ) : null}

                {isDirty ? (
                    <p
                        aria-live="polite"
                        className="text-sm font-medium text-foreground"
                    >
                        Kaydedilmemiş değişiklikler var. Önizleme güncel seçimi
                        gösterir; yayınlamak için kaydedin.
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

            <section aria-labelledby="onizleme-baslik" className="mt-10">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2
                        id="onizleme-baslik"
                        className="text-lg font-semibold tracking-tight"
                    >
                        Canlı önizleme
                    </h2>
                    <div
                        role="group"
                        aria-label="Önizleme genişliği"
                        className="flex gap-2"
                    >
                        <Button
                            type="button"
                            variant={
                                device === 'mobile' ? 'default' : 'outline'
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
                                device === 'desktop' ? 'default' : 'outline'
                            }
                            size="sm"
                            onClick={() => setDevice('desktop')}
                            aria-pressed={device === 'desktop'}
                            className="min-h-[44px] active:scale-[0.98]"
                        >
                            <Monitor />
                            Masaüstü
                        </Button>
                    </div>
                </div>
                <p className="mt-1 text-sm text-muted-foreground">
                    Gerçek menü sayfasıdır; kaydetmeden yayınlanan menü
                    değişmez.
                </p>
                <Card className="mt-3 overflow-hidden">
                    <CardHeader className="sr-only">
                        <CardTitle>Önizleme çerçevesi</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div
                            className={`mx-auto w-full transition-[max-width] ${
                                device === 'mobile'
                                    ? 'max-w-[390px]'
                                    : 'max-w-full'
                            }`}
                        >
                            <div className="relative">
                                {!previewLoaded ? (
                                    <p
                                        role="status"
                                        className="absolute inset-0 flex items-center justify-center bg-muted text-sm text-muted-foreground"
                                    >
                                        Önizleme yükleniyor
                                    </p>
                                ) : null}
                                <iframe
                                    key={previewSrc}
                                    src={previewSrc}
                                    title="Seçili görünümün önizlemesi"
                                    sandbox=""
                                    onLoad={() => setPreviewLoaded(true)}
                                    className="h-[560px] w-full border-0 bg-white md:h-[680px]"
                                />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </section>
        </ManagementLayout>
    );
}
