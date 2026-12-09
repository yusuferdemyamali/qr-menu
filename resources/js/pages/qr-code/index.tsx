import { Head } from '@inertiajs/react';
import { Check, Copy, Download, ExternalLink, Printer } from 'lucide-react';
import { useState } from 'react';

import { PageHeader, SectionCard } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTranslation } from '@/lib/i18n/use-translation';
import ManagementLayout from '@/layouts/management-layout';

type QrCodeProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    qrCode: {
        public_url: string;
        preview_url: string;
        png_url: string;
        svg_url: string;
    };
};

export default function QrCodeIndex({ tenant, owner, qrCode }: QrCodeProps) {
    const { t } = useTranslation('qr');
    const [previewFailed, setPreviewFailed] = useState(false);
    const [copiedText, copy] = useClipboard();
    const copied = copiedText === qrCode.public_url;

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title={t('head_title', { defaultValue: 'QR Kod' })} />
            <PageHeader
                eyebrow={t('header.eyebrow', { defaultValue: 'Yönetim' })}
                title={t('header.title', { defaultValue: 'QR Kod' })}
                description={t('header.description', {
                    defaultValue:
                        'Müşterilerinizin menüyü açacağı adres için QR kodu görüntüleyin ve indirin.',
                })}
                actions={
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                void copy(qrCode.public_url);
                            }}
                            aria-live="polite"
                        >
                            {copied ? <Check /> : <Copy />}
                            {copied
                                ? t('copied', { defaultValue: 'Kopyalandı' })
                                : t('copy_address', {
                                      defaultValue: 'Adresi kopyala',
                                  })}
                        </Button>
                        <Button variant="secondary" asChild>
                            <a href={qrCode.png_url}>
                                <Download />
                                {t('address.png', {
                                    defaultValue: 'PNG indir',
                                })}
                            </a>
                        </Button>
                    </>
                }
            />

            <div className="mt-6 grid items-start gap-6 md:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                <SectionCard
                    title={t('preview.title', {
                        defaultValue: 'Önizleme',
                    })}
                    description={t('preview.description', {
                        defaultValue:
                            'Bastırmadan önce kodun okunur olduğunu gözle kontrol edin.',
                    })}
                >
                    <div className="inline-block rounded-[16px] border border-border bg-white p-4 print:border-black print:shadow-none">
                        {previewFailed ? (
                            <p
                                role="alert"
                                className="max-w-[280px] text-sm leading-relaxed text-foreground"
                            >
                                {t('preview.failed', {
                                    defaultValue:
                                        'Önizleme yüklenemedi. Bağlantınızı kontrol edin ve PNG dosyasını indirerek devam edin.',
                                })}
                            </p>
                        ) : (
                            <img
                                src={qrCode.preview_url}
                                alt={t('preview.alt', {
                                    name: tenant.name,
                                    defaultValue: `${tenant.name} menü adresi için QR kod`,
                                })}
                                width={280}
                                height={280}
                                loading="eager"
                                onError={() => setPreviewFailed(true)}
                                className="block h-auto w-full max-w-[280px] rounded-sm"
                            />
                        )}
                    </div>
                </SectionCard>

                <SectionCard
                    title={t('address.title', {
                        defaultValue: 'Menü adresi',
                    })}
                    description={t('address.description', {
                        defaultValue:
                            'İçerik, tema veya sayfa değişikliklerinde bu adres değişmez; bastığınız QR kod geçerli kalır.',
                    })}
                >
                    <p
                        aria-label={t('address.label', {
                            defaultValue: 'Menü adresi',
                        })}
                        className="rounded-[12px] border border-border bg-muted px-3.5 py-3 text-[15px] break-all tabular-nums select-all"
                    >
                        {qrCode.public_url}
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2.5">
                        <Button variant="outline" asChild>
                            <a href={qrCode.public_url}>
                                <ExternalLink />
                                {t('address.open', {
                                    defaultValue: 'Yayınlanan menüyü aç',
                                })}
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={qrCode.png_url}>
                                <Download />
                                {t('address.png', {
                                    defaultValue: 'PNG indir',
                                })}
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={qrCode.svg_url}>
                                <Download />
                                {t('address.svg', {
                                    defaultValue: 'SVG indir',
                                })}
                            </a>
                        </Button>
                    </div>
                    <p className="mt-4 flex items-start gap-2 text-sm leading-relaxed text-muted-foreground">
                        <Printer
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        {t('address.print_hint', {
                            defaultValue:
                                'Yazdırma ipucu: PNG dosyasını indirip beyaz zeminde, en az 3×3 cm boyutunda yazdırın.',
                        })}
                    </p>
                </SectionCard>
            </div>
        </ManagementLayout>
    );
}
