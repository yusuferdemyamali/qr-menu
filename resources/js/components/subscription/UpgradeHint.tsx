import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';

import { isQuotaFull, type QuotaDetail } from '@/types/subscription';

type UpgradeHintProps = {
    isPremium: boolean;
    products: QuotaDetail | null;
    categories: QuotaDetail | null;
    pages: QuotaDetail | null;
    pagesEnabled: boolean;
};

/**
 * Dolan limit ya da pakette olmayan sayfa için tek satırlık yönlendirme.
 * Premium'da (en üst paket) upsell yoktur: hiçbir şey çizilmez.
 */
export function UpgradeHint({
    isPremium,
    products,
    categories,
    pages,
    pagesEnabled,
}: UpgradeHintProps) {
    if (isPremium) {
        return null;
    }

    const reasons: string[] = [];
    if (products && isQuotaFull(products)) {
        reasons.push(
            `Ürün limiti doldu (${products.used} / ${products.limit})`,
        );
    }
    if (categories && isQuotaFull(categories)) {
        reasons.push(
            `Kategori limiti doldu (${categories.used} / ${categories.limit})`,
        );
    }
    if (!pagesEnabled || (pages !== null && (pages.limit ?? 1) <= 0)) {
        reasons.push('Tanıtım sayfaları paketinizde yok');
    } else if (pages && isQuotaFull(pages)) {
        reasons.push(`Sayfa limiti doldu (${pages.used} / ${pages.limit})`);
    }

    if (reasons.length === 0) {
        return null;
    }

    return (
        <p
            role="note"
            className="mv-status-warning inline-flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-[12px] px-3.5 py-2.5 text-sm leading-relaxed"
        >
            <span>{reasons.join(' · ')}.</span>
            <Link
                href="/yonetim/abonelik#planlar"
                className="inline-flex min-h-[44px] items-center gap-1 font-semibold underline underline-offset-4"
            >
                Paketleri karşılaştır
                <ArrowUpRight className="size-4" aria-hidden="true" />
            </Link>
        </p>
    );
}
