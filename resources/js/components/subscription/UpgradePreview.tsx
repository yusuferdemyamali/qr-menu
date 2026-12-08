import { Info } from 'lucide-react';

import { SectionCard } from '@/components/panel';
import {
    PACKAGE_TR,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import {
    cycleTr,
    formatWholeTl,
    planDisplayName,
    type PlanEntry,
    type SubscriptionDetail,
} from '@/types/subscription';

type UpgradePreviewProps = {
    plans: PlanEntry[];
    subscription: SubscriptionDetail | null;
    active: boolean;
    legacy: boolean;
    pkg: PackageKey;
    billing: BillingCycle;
};

const HONESTY_NOTE =
    'Ödeme ve paket değişikliği bu ekranda yapılamaz. Bu önizleme yalnızca bilgi amaçlıdır; değişiklik işlemleri daha sonra eklenecektir.';

/**
 * Fark önizlemesi — salt bilgi. Satın alma CTA'sı yoktur; Faz 10.4
 * mutasyonları sahiplenir.
 */
export function UpgradePreview({
    plans,
    subscription,
    active,
    legacy,
    pkg,
    billing,
}: UpgradePreviewProps) {
    const selected = plans.find((p) => p.slug === `${pkg}-${billing}`) ?? null;

    if (legacy) {
        return (
            <SectionCard
                title="Paket değişikliği önizlemesi"
                description="Mevcut kullanımınız korunuyor; karşılaştırma bilgi amaçlıdır."
            >
                <PreviewNote text={HONESTY_NOTE} />
            </SectionCard>
        );
    }

    if (!active || subscription === null) {
        return (
            <SectionCard
                title="Paket değişikliği önizlemesi"
                description="Aktif bir aboneliğiniz yok; aşağıda seçtiğiniz paketin katalog karşılığı görünür."
            >
                {selected !== null ? (
                    <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt className="mv-eyebrow">Seçili paket</dt>
                            <dd className="mt-1 text-[15px] font-semibold">
                                {planDisplayName(selected.plan, PACKAGE_TR)} (
                                {cycleTr(selected.cycle)})
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">Katalog fiyatı</dt>
                            <dd className="mv-price mt-1 text-[15px] font-semibold">
                                {formatWholeTl(selected.price_kurus)}
                                {billing === 'monthly' ? ' /ay' : ' /yıl'} · KDV
                                dahil
                            </dd>
                        </div>
                    </dl>
                ) : (
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Seçili paket için katalog fiyatı bulunamadı.
                    </p>
                )}
                <div className="mt-4">
                    <PreviewNote text={HONESTY_NOTE} />
                </div>
            </SectionCard>
        );
    }

    const currentSlug = subscription.plan_slug;
    const samePlan = selected !== null && selected.slug === currentSlug;

    if (subscription.plan === 'premium' && samePlan) {
        return (
            <SectionCard
                title="Paket değişikliği önizlemesi"
                description="Mevcut seçiminizle aboneliğinizin farkı."
            >
                <p className="text-[15px] leading-relaxed">
                    En kapsamlı paket olan{' '}
                    <span className="font-semibold">Premium</span>
                    kullanıyorsunuz. Değişiklik gerekmiyor.
                </p>
                <div className="mt-4">
                    <PreviewNote text={HONESTY_NOTE} />
                </div>
            </SectionCard>
        );
    }

    const selectedName =
        selected !== null ? planDisplayName(selected.plan, PACKAGE_TR) : '—';
    const currentName = planDisplayName(subscription.plan, PACKAGE_TR);

    return (
        <SectionCard
            title="Paket değişikliği önizlemesi"
            description="Mevcut seçiminizle aboneliğinizin farkı."
        >
            {selected !== null ? (
                <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt className="mv-eyebrow">Mevcut paket</dt>
                        <dd className="mt-1 text-[15px] font-medium">
                            {currentName} ({cycleTr(subscription.cycle)})
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Seçili paket</dt>
                        <dd className="mt-1 text-[15px] font-semibold">
                            {selectedName} ({cycleTr(selected.cycle)})
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Abonelik fiyatı</dt>
                        <dd className="mv-price mt-1 text-[15px] font-medium tabular-nums">
                            {subscription.price_tl ?? '—'}
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Seçilinin katalog fiyatı</dt>
                        <dd className="mv-price mt-1 text-[15px] font-semibold tabular-nums">
                            {formatWholeTl(selected.price_kurus)}
                            {billing === 'monthly' ? ' /ay' : ' /yıl'}
                        </dd>
                    </div>
                </dl>
            ) : (
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Seçili paket için katalog fiyatı bulunamadı; fark
                    gösterilemiyor.
                </p>
            )}
            {samePlan ? (
                <p className="mt-4 text-[15px] leading-relaxed">
                    Seçili paket mevcut aboneliğinizle aynı.
                </p>
            ) : null}
            <div className="mt-4">
                <PreviewNote text={HONESTY_NOTE} />
            </div>
        </SectionCard>
    );
}

function PreviewNote({ text }: { text: string }) {
    return (
        <p
            role="note"
            className="flex items-start gap-2.5 rounded-[12px] border border-border bg-muted px-3.5 py-3 text-sm leading-relaxed text-muted-foreground"
        >
            <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            {text}
        </p>
    );
}
