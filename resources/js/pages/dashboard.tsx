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
import { useTranslation } from '@/lib/i18n/use-translation';
import ManagementLayout from '@/layouts/management-layout';

type DashboardProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
};

const QUICK_ACTIONS = [
    {
        href: '/yonetim/menu',
        labelKey: 'quick.menu_label',
        descKey: 'quick.menu_desc',
        labelFallback: 'Menüyü yönet',
        descFallback: 'Kategori, ürün, fiyat ve görünürlük',
        icon: UtensilsCrossed,
    },
    {
        href: '/yonetim/sayfalar',
        labelKey: 'quick.pages_label',
        descKey: 'quick.pages_desc',
        labelFallback: 'Sayfaları yönet',
        descFallback: 'Tanıtım sayfaları ve içerik blokları',
        icon: FileText,
    },
    {
        href: '/yonetim/gorunum',
        labelKey: 'quick.appearance_label',
        descKey: 'quick.appearance_desc',
        labelFallback: 'Görünümü düzenle',
        descFallback: 'Tema, renk ve yazı tipi',
        icon: Palette,
    },
    {
        href: '/yonetim/qr-kod',
        labelKey: 'quick.qr_label',
        descKey: 'quick.qr_desc',
        labelFallback: 'QR kodu indir',
        descFallback: 'PNG ve SVG baskı dosyaları',
        icon: QrCode,
    },
] as const;

export default function Dashboard({ tenant, owner }: DashboardProps) {
    const { t } = useTranslation('dashboard');
    const { t: tUi } = useTranslation('ui');
    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title={t('head_title', { defaultValue: 'Genel Bakış' })} />
            <PageHeader
                eyebrow={t('header.eyebrow', {
                    defaultValue: 'İşletme paneli',
                })}
                title={t('header.title', { defaultValue: 'Genel Bakış' })}
                description={t('header.description', {
                    defaultValue:
                        'Menünüzü güncel tutmak için buradan başlayın. Yayınlanan menünüz her zaman aynı adreste kalır.',
                })}
                actions={
                    <Button asChild>
                        <a href="/">
                            {tUi('view_published_menu', {
                                defaultValue: 'Yayınlanan menüyü gör',
                            })}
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
                    title={t('business_card.title', {
                        defaultValue: 'İşletme',
                    })}
                    description={t('business_card.description', {
                        defaultValue: 'Ziyaretçilerin gördüğü ad ve adres.',
                    })}
                >
                    <dl className="flex flex-col gap-3">
                        <div>
                            <dt id="isletme-baslik" className="mv-eyebrow">
                                {t('business_card.name_label', {
                                    defaultValue: 'Adı',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium break-words">
                                {tenant.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('business_card.url_label', {
                                    defaultValue: 'İnternet adresi',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium break-all tabular-nums">
                                {tenant.slug}
                            </dd>
                        </div>
                        <div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/yonetim/isletme-ayarlari">
                                    {t('business_card.settings', {
                                        defaultValue: 'İşletme ayarları',
                                    })}
                                </Link>
                            </Button>
                        </div>
                    </dl>
                </SectionCard>

                <SectionCard
                    labelledBy="hesap-baslik"
                    title={t('account_card.title', {
                        defaultValue: 'Hesap',
                    })}
                    description={t('account_card.description', {
                        defaultValue: 'Bu panele giriş yapan sahip.',
                    })}
                >
                    <dl className="flex flex-col gap-3">
                        <div>
                            <dt id="hesap-baslik" className="mv-eyebrow">
                                {t('account_card.name_label', {
                                    defaultValue: 'Adınız',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium break-words">
                                {owner.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('account_card.email_label', {
                                    defaultValue: 'E-posta',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium break-all">
                                {owner.email}
                            </dd>
                        </div>
                    </dl>
                </SectionCard>
            </div>

            <SectionCard
                labelledBy="hizli-islemler"
                title={t('quick.title', {
                    defaultValue: 'Hızlı işlemler',
                })}
                description={t('quick.description', {
                    defaultValue:
                        'Günlük işlerin çoğu bu dört alandan birinde biter.',
                })}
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
                                            {t(action.labelKey, {
                                                defaultValue:
                                                    action.labelFallback,
                                            })}
                                            <ArrowUpRight
                                                className="size-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span className="mt-0.5 block text-sm text-muted-foreground">
                                            {t(action.descKey, {
                                                defaultValue:
                                                    action.descFallback,
                                            })}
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
                        {t('subscription_link', {
                            defaultValue: 'Aboneliğimi görüntüle',
                        })}
                    </Link>
                </p>
            </div>
        </ManagementLayout>
    );
}
