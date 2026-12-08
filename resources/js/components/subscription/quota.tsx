import { Link } from '@inertiajs/react';

import { quotaLabel, type QuotaSlice } from '@/types/subscription';
import { cn } from '@/lib/utils';

function QuotaCount({
    slice,
    noun,
    className,
}: {
    slice: QuotaSlice;
    noun: string;
    className?: string;
}) {
    const unlimited = slice.limit === null;
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 text-[13px] text-muted-foreground tabular-nums',
                className,
            )}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current opacity-60"
            />
            <span>
                {quotaLabel(slice)} {noun}
                {unlimited ? (
                    <span className="ml-1 text-muted-foreground">
                        · sınırsız
                    </span>
                ) : null}
            </span>
        </span>
    );
}

function LimitNote({
    reason,
    describedById,
}: {
    reason: string;
    describedById: string;
}) {
    return (
        <p
            id={describedById}
            className="text-[13px] leading-relaxed text-muted-foreground"
        >
            {reason}{' '}
            <Link
                href="/yonetim/abonelik#planlar"
                className="font-medium text-foreground underline underline-offset-4 hover:text-brand-forest"
            >
                Abonelik durumunuzu Abonelik ekranında görebilirsiniz
            </Link>
            .
        </p>
    );
}

export function QuotaCounter({
    slice,
    noun,
    className,
}: {
    slice?: QuotaSlice | null;
    noun: string;
    className?: string;
}) {
    if (!slice) {
        return null;
    }
    return <QuotaCount slice={slice} noun={noun} className={className} />;
}

export function QuotaLimitNote({
    slice,
    noun,
    describedById,
}: {
    slice?: QuotaSlice | null;
    noun: string;
    describedById: string;
}) {
    if (!slice || slice.limit === null || slice.used < slice.limit) {
        return null;
    }
    return (
        <LimitNote
            reason={`${noun} limitine ulaşıldı (${slice.used} / ${slice.limit}); yeni ekleme kapalı.`}
            describedById={describedById}
        />
    );
}
