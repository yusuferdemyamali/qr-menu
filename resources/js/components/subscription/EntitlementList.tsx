import { Check, Minus } from 'lucide-react';

import { SectionCard } from '@/components/panel';
import type { SubscriptionEntitlements } from '@/types/subscription';

function Row({
    label,
    value,
    included,
}: {
    label: string;
    value: string;
    included: boolean | null;
}) {
    const Icon = included === false ? Minus : Check;
    return (
        <li className="flex items-start gap-2.5 rounded-[12px] border border-border bg-card px-3.5 py-3">
            <span
                aria-hidden="true"
                className={
                    included === false
                        ? 'mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground'
                        : 'mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-brand-success-surface text-brand-success'
                }
            >
                <Icon className="size-3.5" />
            </span>
            <span className="min-w-0">
                <span className="block text-sm font-semibold">{label}</span>
                <span className="mt-0.5 block text-[13px] leading-relaxed text-muted-foreground">
                    {value}
                </span>
            </span>
        </li>
    );
}

export function EntitlementList({
    entitlements,
}: {
    entitlements: SubscriptionEntitlements | null;
}) {
    if (entitlements === null) {
        return (
            <SectionCard
                title="Paket özellikleri"
                description="Bu paketle gelen tasarım ve içerik hakları."
            >
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Özellik bilgisi alınamadı. Bağlantınızı kontrol edip sayfayı
                    yenileyin.
                </p>
            </SectionCard>
        );
    }

    const themeValue =
        entitlements.allowedThemes === null
            ? 'Bilgi alınamadı'
            : `${entitlements.allowedThemes.length} hazır tema`;

    return (
        <SectionCard
            title="Paket özellikleri"
            description="Bu paketle gelen tasarım ve içerik hakları."
        >
            <ul className="grid gap-2.5 sm:grid-cols-2">
                <Row
                    label="Hazır tema"
                    value={
                        entitlements.allowedThemes === null
                            ? themeValue
                            : `${themeValue} kullanılabilir`
                    }
                    included={entitlements.allowedThemes === null ? null : true}
                />
                <Row
                    label="Yazı tipi"
                    value={
                        entitlements.customFonts
                            ? 'Tüm yazı tipleri seçilebilir'
                            : 'Temanın varsayılan yazı tipi'
                    }
                    included={entitlements.customFonts}
                />
                <Row
                    label="Renk özelleştirme"
                    value={
                        entitlements.advancedColors
                            ? 'Gelişmiş renk seçenekleri'
                            : 'Temel renk'
                    }
                    included={entitlements.advancedColors}
                />
                <Row
                    label="Marka ibaresi"
                    value={
                        entitlements.removeBranding
                            ? entitlements.currentBranding
                                ? 'Kaldırılabilir (şu an menüde görünüyor)'
                                : 'Kaldırılmış'
                            : 'Menüde görünüyor'
                    }
                    included={entitlements.removeBranding}
                />
                <Row
                    label="Kendi temanı oluşturma"
                    value={
                        entitlements.customThemeBuilder
                            ? 'Açık'
                            : 'Bu pakette kapalı'
                    }
                    included={entitlements.customThemeBuilder}
                />
            </ul>
        </SectionCard>
    );
}
