import { Link } from '@inertiajs/react';
import { BadgeCheck, Check, History } from 'lucide-react';

import { SectionCard } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    PACKAGE_TR,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import {
    cycleTr,
    formatDateTr,
    LIFECYCLE_STATUS_TR,
    planDisplayName,
    type LastSubscription,
    type LifecycleStatus,
    type PendingChange,
    type SubscriptionDetail,
} from '@/types/subscription';

type SummaryProps = {
    active: boolean;
    legacy: boolean;
    simulated: boolean;
    subscription: SubscriptionDetail | null;
    lastSubscription: LastSubscription | null;
    status?: LifecycleStatus | null;
    cancellationScheduled?: boolean;
    pendingChange?: PendingChange | null;
};

function SimulationNote() {
    return (
        <p className="mv-field-hint mt-4">
            Bu bir simülasyondur; gerçek ödeme alınmadı.
        </p>
    );
}

function ActiveSummary({
    subscription,
    simulated,
}: {
    subscription: SubscriptionDetail;
    simulated: boolean;
}) {
    return (
        <>
            <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt className="mv-eyebrow">Aktif paket</dt>
                    <dd className="mt-1 text-[15px] font-semibold">
                        {planDisplayName(subscription.plan, PACKAGE_TR)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">Periyot</dt>
                    <dd className="mt-1 text-[15px] font-medium">
                        {cycleTr(subscription.cycle)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">Başlangıç</dt>
                    <dd className="mt-1 text-[15px] font-medium tabular-nums">
                        {formatDateTr(subscription.starts_at)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">Bitiş</dt>
                    <dd className="mt-1 text-[15px] font-medium tabular-nums">
                        {formatDateTr(subscription.ends_at)}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">Abonelik fiyatı</dt>
                    <dd className="mv-price mt-1 text-[15px] font-semibold">
                        {subscription.price_tl ?? '—'}
                        {subscription.price_tl !== null ? (
                            <span className="ml-1 text-[13px] font-normal text-muted-foreground">
                                · kabul edilen fiyat
                            </span>
                        ) : null}
                    </dd>
                </div>
                <div>
                    <dt className="mv-eyebrow">Geçerlilik</dt>
                    <dd className="mt-1 inline-flex items-center gap-1.5 text-[15px] font-medium">
                        <Check
                            className="size-4 text-brand-success"
                            aria-hidden="true"
                        />
                        {subscription.remaining_days !== null
                            ? `${subscription.remaining_days} gün kaldı`
                            : 'Geçerli'}
                    </dd>
                </div>
            </dl>
            {simulated ? <SimulationNote /> : null}
        </>
    );
}

export function SubscriptionSummary({
    active,
    legacy,
    simulated,
    subscription,
    lastSubscription,
    status = null,
    cancellationScheduled = false,
    pendingChange = null,
}: SummaryProps) {
    if (legacy) {
        const pkgName =
            subscription !== null
                ? planDisplayName(subscription.plan, PACKAGE_TR)
                : null;
        return (
            <SectionCard
                title="Mevcut durum"
                description="Aboneliğinizin güncel hali."
                actions={
                    simulated ? (
                        <Badge variant="secondary">Simülasyon</Badge>
                    ) : undefined
                }
            >
                <p
                    role="status"
                    className="mv-status-success inline-flex items-start gap-2.5 rounded-[12px] px-3.5 py-3 text-[15px] leading-relaxed"
                >
                    <BadgeCheck
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <span className="font-bold">
                            Mevcut kullanımınız korunuyor.
                        </span>{' '}
                        Eski koşullarla devam ediyorsunuz; paket ataması
                        yapılmadı
                        {pkgName !== null ? ` (görünen paket: ${pkgName})` : ''}
                        . Limit değişikliği yok.
                    </span>
                </p>
                {active && subscription !== null ? (
                    <div className="mt-4">
                        <ActiveSummary
                            subscription={subscription}
                            simulated={simulated}
                        />
                    </div>
                ) : (
                    simulated && <SimulationNote />
                )}
            </SectionCard>
        );
    }

    if (active && subscription !== null) {
        const statusLabel =
            status !== null && status in LIFECYCLE_STATUS_TR
                ? LIFECYCLE_STATUS_TR[status]
                : null;
        return (
            <SectionCard
                title="Mevcut durum"
                description="Paketiniz ve geçerlilik durumunuz."
                actions={
                    <span className="flex flex-wrap items-center gap-2">
                        {statusLabel !== null ? (
                            <Badge
                                variant={
                                    cancellationScheduled
                                        ? 'secondary'
                                        : 'outline'
                                }
                            >
                                {statusLabel}
                            </Badge>
                        ) : null}
                        {simulated ? (
                            <Badge variant="secondary">Simülasyon</Badge>
                        ) : undefined}
                    </span>
                }
            >
                {cancellationScheduled ? (
                    <p
                        role="status"
                        className="mv-status-warning mb-4 inline-flex items-start gap-2.5 rounded-[12px] px-3.5 py-3 text-[15px] leading-relaxed"
                    >
                        <History
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            <span className="font-bold">
                                Dönem sonunda bitecek.
                            </span>{' '}
                            Bitiş tarihi olan{' '}
                            {formatDateTr(subscription.ends_at)}
                            'e kadar kullanım sürer; içerik silinmez.
                        </span>
                    </p>
                ) : null}
                {pendingChange !== null ? (
                    <p
                        role="status"
                        className="mb-4 inline-flex items-start gap-2.5 rounded-[12px] border border-border bg-muted px-3.5 py-3 text-sm leading-relaxed text-muted-foreground"
                    >
                        Bekleyen değişiklik:{' '}
                        {formatDateTr(pendingChange.effective_at)} tarihinde
                        yürürlüğe girer. Ayrıntı aşağıdaki kartta.
                    </p>
                ) : null}
                <ActiveSummary
                    subscription={subscription}
                    simulated={simulated}
                />
            </SectionCard>
        );
    }

    if (!active && lastSubscription !== null) {
        const pkgName =
            lastSubscription.plan in PACKAGE_TR
                ? PACKAGE_TR[lastSubscription.plan as PackageKey]
                : lastSubscription.plan;
        return (
            <SectionCard
                title="Mevcut durum"
                description="Aboneliğinizin güncel hali."
                actions={
                    simulated ? (
                        <Badge variant="secondary">Simülasyon</Badge>
                    ) : undefined
                }
            >
                <p
                    role="status"
                    className="mv-status-warning inline-flex items-start gap-2.5 rounded-[12px] px-3.5 py-3 text-[15px] leading-relaxed"
                >
                    <History
                        className="mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <span className="font-bold">
                            {pkgName} aboneliğiniz sona erdi.
                        </span>{' '}
                        Aşağıdaki yenileme kartından aynı paketle yeni dönem
                        başlatabilirsiniz; yönetim çalışmaya devam eder.
                    </span>
                </p>
                <dl className="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt className="mv-eyebrow">Son paket</dt>
                        <dd className="mt-1 text-[15px] font-semibold">
                            {pkgName} ({cycleTr(lastSubscription.cycle)})
                        </dd>
                    </div>
                    <div>
                        <dt className="mv-eyebrow">Son geçerlilik</dt>
                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                            {formatDateTr(lastSubscription.starts_at)} –{' '}
                            {formatDateTr(lastSubscription.ends_at)}
                        </dd>
                    </div>
                </dl>
                {simulated ? <SimulationNote /> : null}
            </SectionCard>
        );
    }

    return (
        <SectionCard
            title="Mevcut durum"
            description="Henüz bir abonelik kaydı yok."
            actions={
                simulated ? (
                    <Badge variant="secondary">Simülasyon</Badge>
                ) : undefined
            }
        >
            <p className="max-w-[62ch] text-[15px] leading-relaxed">
                İhtiyacınıza uygun paketi seçin. Kayıt ve menü kullanımı
                etkilenmez; seçim yalnızca bir simülasyondur ve gerçek ödeme
                alınmaz.
            </p>
            <div className="mt-4">
                <Button asChild>
                    <Link href="/yonetim">
                        Genel Bakış&apos;ta aboneliği başlat
                    </Link>
                </Button>
            </div>
            {simulated ? <SimulationNote /> : null}
        </SectionCard>
    );
}
