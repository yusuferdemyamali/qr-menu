import { Head } from '@inertiajs/react';
import { useState } from 'react';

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

const ACTION_LINK_CLASS =
    'inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent';

export default function QrCodeIndex({ tenant, owner, qrCode }: QrCodeProps) {
    const [previewFailed, setPreviewFailed] = useState(false);

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title="QR Kod" />
            <h1 className="text-3xl font-semibold tracking-tight">QR Kod</h1>
            <p className="mt-2 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                Müşterilerinizin menüyü açacağı adres için QR kodu görüntüleyin
                ve indirin.
            </p>

            <section
                aria-labelledby="qr-onizleme-baslik"
                className="mt-8 border-t border-border pt-6"
            >
                <h2
                    id="qr-onizleme-baslik"
                    className="text-lg font-semibold tracking-tight"
                >
                    Önizleme
                </h2>
                <div className="mt-4 flex flex-col gap-6 sm:flex-row sm:items-start">
                    <div className="inline-block self-start rounded-lg border border-border bg-white p-4">
                        {previewFailed ? (
                            <p
                                role="alert"
                                className="max-w-[280px] text-sm leading-relaxed text-stone-700"
                            >
                                Önizleme yüklenemedi. PNG indirerek kontrol
                                edin.
                            </p>
                        ) : (
                            <img
                                src={qrCode.preview_url}
                                alt={`${tenant.name} menü adresi için QR kod`}
                                width={280}
                                height={280}
                                loading="eager"
                                onError={() => setPreviewFailed(true)}
                                className="block h-auto w-full max-w-[280px] rounded-sm"
                            />
                        )}
                    </div>
                    <div className="min-w-0 flex-1">
                        <dl className="flex flex-col gap-3">
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Menü adresi
                                </dt>
                                <dd className="mt-0.5 text-base break-all">
                                    {qrCode.public_url}
                                </dd>
                            </div>
                        </dl>
                        <p className="mt-3">
                            <a
                                href={qrCode.public_url}
                                className="underline underline-offset-4 active:opacity-70"
                            >
                                Yayınlanan menüyü aç
                            </a>
                        </p>
                        <div className="mt-4 flex flex-wrap gap-3">
                            <a
                                href={qrCode.png_url}
                                className={ACTION_LINK_CLASS}
                            >
                                PNG indir
                            </a>
                            <a
                                href={qrCode.svg_url}
                                className={ACTION_LINK_CLASS}
                            >
                                SVG indir
                            </a>
                        </div>
                        <p className="mt-4 max-w-[65ch] text-sm leading-relaxed text-muted-foreground">
                            İçerik, tema veya sayfa değişikliklerinde bu adres
                            değişmez; bastığınız QR kod geçerli kalır.
                        </p>
                    </div>
                </div>
            </section>
        </ManagementLayout>
    );
}
