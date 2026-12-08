import { Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    FileText,
    Palette,
    QrCode,
    UtensilsCrossed,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { PageHeader, SectionCard } from '@/components/panel';
import { SubscriptionSection } from '@/components/subscription/subscription-section';
import ManagementLayout from '@/layouts/management-layout';

type DashboardProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
};

const QUICK_ACTIONS = [
    {
        href: '/yonetim/menu',
        label: 'Menüyü yönet',
        description: 'Kategori, ürün, fiyat ve görünürlük',
        icon: UtensilsCrossed,
    },
    {
        href: '/yonetim/sayfalar',
        label: 'Sayfaları yönet',
        description: 'Tanıtım sayfaları ve içerik blokları',
        icon: FileText,
    },
    {
        href: '/yonetim/gorunum',
        label: 'Görünümü düzenle',
        description: 'Tema, renk ve yazı tipi',
        icon: Palette,
    },
    {
        href: '/yonetim/qr-kod',
        label: 'QR kodu indir',
        description: 'PNG ve SVG baskı dosyaları',
        icon: QrCode,
    },
] as const;

export default function Dashboard({ tenant, owner }: DashboardProps) {
    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title="Genel Bakış" />
            <PageHeader
                eyebrow="İşletme paneli"
                title="Genel Bakış"
                description="Menünüzü güncel tutmak için buradan başlayın. Yayınlanan menünüz her zaman aynı adreste kalır."
                actions={
                    <Button asChild>
                        <a href="/">
                            Yayınlanan menüyü gör
                            <ArrowUpRight
                                className="size-4"
                                aria-hidden="true"
                            />
                        </a>
                    </Button>
                }
            />

            <div className="mt-6 grid gap-4 sm:grid-cols-2">
                <SectionCard
                    labelledBy="isletme-baslik"
                    title="İşletme"
                    description="Ziyaretçilerin gördüğü ad ve adres."
                >
                    <dl className="flex flex-col gap-3">
                        <div>
                            <dt id="isletme-baslik" className="mv-eyebrow">
                                Adı
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium break-words">
                                {tenant.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">İnternet adresi</dt>
                            <dd className="mt-1 text-[15px] font-medium break-all tabular-nums">
                                {tenant.slug}
                            </dd>
                        </div>
                        <div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/yonetim/isletme-ayarlari">
                                    İşletme ayarları
                                </Link>
                            </Button>
                        </div>
                    </dl>
                </SectionCard>

                <SectionCard
                    labelledBy="hesap-baslik"
                    title="Hesap"
                    description="Bu panele giriş yapan sahip."
                >
                    <dl className="flex flex-col gap-3">
                        <div>
                            <dt id="hesap-baslik" className="mv-eyebrow">
                                Adınız
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium break-words">
                                {owner.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">E-posta</dt>
                            <dd className="mt-1 text-[15px] font-medium break-all">
                                {owner.email}
                            </dd>
                        </div>
                    </dl>
                </SectionCard>
            </div>

            <SectionCard
                labelledBy="hizli-islemler"
                title="Hızlı işlemler"
                description="Günlük işlerin çoğu bu dört alandan birinde biter."
                className="mt-4"
            >
                <ul id="hizli-islemler" className="grid gap-3 sm:grid-cols-2">
                    {QUICK_ACTIONS.map((action) => {
                        const Icon = action.icon;
                        return (
                            <li key={action.href}>
                                <Link
                                    href={action.href}
                                    className="group flex items-start gap-3 rounded-[12px] border border-border bg-background p-4 transition-all duration-150 hover:-translate-y-0.5 hover:border-ring/50 hover:shadow-[0_2px_8px_rgb(24_37_28/0.08)] motion-reduce:hover:translate-y-0"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="grid size-10 shrink-0 place-items-center rounded-[12px] bg-brand-forest text-brand-lime"
                                    >
                                        <Icon className="size-5" />
                                    </span>
                                    <span className="min-w-0">
                                        <span className="flex items-center gap-1 font-brand-display text-[15px] font-bold">
                                            {action.label}
                                            <ArrowUpRight
                                                className="size-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span className="mt-0.5 block text-sm text-muted-foreground">
                                            {action.description}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </SectionCard>

            <div className="mt-4">
                <SubscriptionSection />
                <p className="mt-3 text-sm">
                    <Link
                        href="/yonetim/abonelik"
                        className="font-medium underline underline-offset-4 hover:text-brand-forest"
                    >
                        Aboneliğimi görüntüle
                    </Link>
                </p>
            </div>
        </ManagementLayout>
    );
}
