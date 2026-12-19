import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

import { PageHeader, SectionCard } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { EntitlementList } from '@/components/subscription/EntitlementList';
import { PlanCompare } from '@/components/subscription/PlanCompare';
import {
    parsePlanQuery,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import { ResourceUsage } from '@/components/subscription/ResourceUsage';
import { SubscriptionSummary } from '@/components/subscription/SubscriptionSummary';
import { UpgradeHint } from '@/components/subscription/UpgradeHint';
import { UpgradePreview } from '@/components/subscription/UpgradePreview';
import { useTranslation } from '@/lib/i18n/use-translation';
import ManagementLayout from '@/layouts/management-layout';
import type {
    ActivationMode,
    LastSubscription,
    LifecycleStatus,
    PendingChange,
    PlanEntry,
    QuotaDetail,
    StorageDetail,
    SubscriptionDetail,
    SubscriptionEntitlements,
} from '@/types/subscription';

type SubscriptionPageProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    activation_mode?: ActivationMode | null;
    simulated?: boolean | null;
    active?: boolean | null;
    legacy?: boolean | null;
    subscription?: SubscriptionDetail | null;
    last_subscription?: LastSubscription | null;
    plans?: PlanEntry[] | null;
    quotas?: {
        products?: QuotaDetail | null;
        categories?: QuotaDetail | null;
        pages?: QuotaDetail | null;
    } | null;
    pagesEnabled?: boolean | null;
    entitlements?: SubscriptionEntitlements | null;
    storage?: StorageDetail | null;
    status?: LifecycleStatus | null;
    cancellation_scheduled?: boolean | null;
    pending_change?: PendingChange | null;
};

const PACKAGES: PackageKey[] = ['standard', 'plus', 'premium'];

function slugParts(slug: string): {
    pkg: PackageKey;
    cycle: BillingCycle;
} | null {
    const [pkg, cycle] = slug.split('-');
    if (
        (pkg === 'standard' || pkg === 'plus' || pkg === 'premium') &&
        (cycle === 'monthly' || cycle === 'yearly')
    ) {
        return { pkg, cycle };
    }
    return null;
}

export default function SubscriptionIndex(props: SubscriptionPageProps) {
    const { t } = useTranslation('subscription');
    const {
        tenant,
        owner,
        activation_mode,
        simulated,
        active,
        legacy,
        subscription,
        last_subscription,
        plans,
        quotas,
        pagesEnabled,
        entitlements,
        storage,
        status,
        cancellation_scheduled,
        pending_change,
    } = props;

    const planList = useMemo(
        () => (Array.isArray(plans) ? plans : []),
        [plans],
    );
    const slugs = useMemo(
        () => new Set(planList.map((p) => p.slug)),
        [planList],
    );

    const initial = useMemo(() => {
        if (subscription?.plan_slug && slugs.has(subscription.plan_slug)) {
            const parts = slugParts(subscription.plan_slug);
            if (parts !== null) {
                return parts;
            }
        }
        return { pkg: 'plus' as PackageKey, cycle: 'yearly' as BillingCycle };
    }, [subscription?.plan_slug, slugs]);

    const [pkg, setPkg] = useState<PackageKey>(initial.pkg);
    const [billing, setBilling] = useState<BillingCycle>(initial.cycle);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }
        const preset = parsePlanQuery(window.location.search);
        if (preset === null) {
            return;
        }
        // Allowlist: yalnızca katalogda gerçekten olan slug seçilir.
        const slug = `${preset.packageKey}-${preset.cycle}`;
        if (slugs.has(slug)) {
            setPkg(preset.packageKey);
            setBilling(preset.cycle);
        }
    }, [slugs]);

    const isActive = active === true;
    const isLegacy = legacy === true;
    const isSimulated = simulated === true || activation_mode === 'simulated';
    const isPremium =
        isActive &&
        subscription !== null &&
        subscription !== undefined &&
        subscription.plan === 'premium';
    const hasCatalog = planList.length > 0;

    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head
                title={t('head_title', {
                    defaultValue: 'Abonelik ve Paket',
                })}
            />
            <PageHeader
                eyebrow={t('header.eyebrow', {
                    defaultValue: 'Abonelik',
                })}
                title={t('header.title', {
                    defaultValue: 'Abonelik ve Paket',
                })}
                description={t('header.description', {
                    defaultValue:
                        'Paketiniz, kullanımınız ve paket karşılaştırması tek ekranda.',
                })}
                actions={
                    isSimulated ? (
                        <Badge variant="secondary">
                            {t('simulated', {
                                defaultValue: 'Simülasyon',
                            })}
                        </Badge>
                    ) : undefined
                }
            />

            <div className="mv-sub-enter mt-6 flex flex-col gap-4">
                <SubscriptionSummary
                    active={isActive}
                    legacy={isLegacy}
                    simulated={isSimulated}
                    subscription={subscription ?? null}
                    lastSubscription={last_subscription ?? null}
                    status={(status ?? null) as LifecycleStatus | null}
                    cancellationScheduled={cancellation_scheduled === true}
                    pendingChange={pending_change ?? null}
                />

                {hasCatalog ? (
                    <UpgradeHint
                        isPremium={isPremium}
                        products={quotas?.products ?? null}
                        categories={quotas?.categories ?? null}
                        pages={quotas?.pages ?? null}
                        pagesEnabled={pagesEnabled ?? false}
                    />
                ) : null}

                <ResourceUsage
                    products={quotas?.products ?? null}
                    categories={quotas?.categories ?? null}
                    pages={quotas?.pages ?? null}
                    pagesEnabled={pagesEnabled ?? false}
                    storage={storage ?? null}
                />

                <EntitlementList entitlements={entitlements ?? null} />

                {hasCatalog ? (
                    <div id="planlar" className="scroll-mt-24">
                        <PlanCompare
                            plans={planList}
                            currentPlanSlug={
                                isActive && subscription
                                    ? subscription.plan_slug
                                    : null
                            }
                            pkg={PACKAGES.includes(pkg) ? pkg : 'plus'}
                            billing={billing}
                            onChange={(nextPkg, nextBilling) => {
                                setPkg(nextPkg);
                                setBilling(nextBilling);
                            }}
                        />
                    </div>
                ) : (
                    <SectionCard
                        title={t('catalog_missing_title', {
                            defaultValue: 'Paketleri karşılaştır',
                        })}
                        description={t('catalog_missing_desc', {
                            defaultValue: 'Katalog bilgisi alınamadı.',
                        })}
                    >
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            {t('catalog_missing_body', {
                                defaultValue:
                                    'Paket listesi yüklenemedi. Bağlantınızı kontrol edip sayfayı yenileyin; fiyat uydurulmuyor.',
                            })}
                        </p>
                    </SectionCard>
                )}

                <UpgradePreview
                    plans={planList}
                    subscription={subscription ?? null}
                    active={isActive}
                    legacy={isLegacy}
                    pkg={PACKAGES.includes(pkg) ? pkg : 'plus'}
                    billing={billing}
                    status={(status ?? null) as LifecycleStatus | null}
                    cancellationScheduled={cancellation_scheduled === true}
                    pendingChange={pending_change ?? null}
                    simulated={isSimulated}
                />
            </div>
        </ManagementLayout>
    );
}
