import { SectionCard } from '@/components/panel';
import { useTranslation } from '@/lib/i18n/use-translation';
import {
    formatBytesTr,
    quotaLabel,
    quotaPercent,
    type QuotaDetail,
    type StorageDetail,
} from '@/types/subscription';

function Meter({
    id,
    percent,
    label,
}: {
    id: string;
    percent: number;
    label: string;
}) {
    return (
        <div
            id={id}
            role="progressbar"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={percent}
            aria-label={label}
            className="mv-sub-meter h-2 overflow-hidden rounded-full bg-muted"
        >
            <div
                aria-hidden="true"
                className="mv-sub-meter-fill h-full rounded-full"
                style={{ width: `${percent}%` }}
            />
        </div>
    );
}

function UsageRow({
    title,
    counter,
    meterId,
    percent,
    hint,
    missing,
    unlimited,
}: {
    title: string;
    counter: string;
    meterId: string;
    percent: number | null;
    hint?: string;
    missing?: boolean;
    unlimited?: boolean;
}) {
    const { t } = useTranslation('subscription');
    return (
        <li className="rounded-[12px] border border-border bg-card p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="text-[15px] font-semibold">{title}</p>
                {missing ? (
                    <p className="text-sm font-medium text-muted-foreground">
                        {t('usage.not_in_package', {
                            defaultValue: 'Paketinizde yok',
                        })}
                    </p>
                ) : (
                    <p className="mv-price text-sm font-medium tabular-nums">
                        {counter}
                        {unlimited ? (
                            <span className="ml-1 font-normal text-muted-foreground">
                                {t('unlimited_suffix', {
                                    defaultValue: '· sınırsız',
                                })}
                            </span>
                        ) : null}
                    </p>
                )}
            </div>
            {percent !== null && !missing ? (
                <div className="mt-2.5">
                    <Meter
                        id={meterId}
                        percent={percent}
                        label={t('usage.meter_label', {
                            title,
                            counter,
                            defaultValue: `${title} kullanımı: ${counter}`,
                        })}
                    />
                    <p className="mv-field-hint mt-1.5">
                        {t('usage.percent_full', {
                            percent,
                            defaultValue: `%${percent} dolu`,
                        })}
                    </p>
                </div>
            ) : null}
            {hint ? <p className="mv-field-hint mt-1.5">{hint}</p> : null}
        </li>
    );
}

type ResourceUsageProps = {
    products: QuotaDetail | null;
    categories: QuotaDetail | null;
    pages: QuotaDetail | null;
    pagesEnabled: boolean;
    storage: StorageDetail | null;
};

export function ResourceUsage({
    products,
    categories,
    pages,
    pagesEnabled,
    storage,
}: ResourceUsageProps) {
    const { t } = useTranslation('subscription');
    const pagesMissing =
        !pagesEnabled || pages === null || (pages.limit ?? 1) <= 0;
    const productsPercent = products ? quotaPercent(products) : null;
    const categoriesPercent = categories ? quotaPercent(categories) : null;
    const pagesPercent = pagesMissing || !pages ? null : quotaPercent(pages);
    const storageUnlimited = storage !== null && storage.limitBytes === null;
    const storagePercent =
        storage !== null &&
        storage.limitBytes !== null &&
        storage.limitBytes > 0
            ? Math.min(
                  100,
                  Math.round((storage.usedBytes / storage.limitBytes) * 100),
              )
            : null;

    return (
        <SectionCard
            title={t('usage.title', { defaultValue: 'Kullanım' })}
            description={t('usage.description', {
                defaultValue: 'Paket limitlerine göre güncel tüketiminiz.',
            })}
        >
            <ul className="grid gap-3 sm:grid-cols-2">
                <UsageRow
                    title={t('usage.products', { defaultValue: 'Ürün' })}
                    counter={
                        products
                            ? quotaLabel(products)
                            : t('usage.no_info', {
                                  defaultValue: 'Bilgi yok',
                              })
                    }
                    meterId="kullanim-urun"
                    percent={productsPercent}
                    unlimited={products?.limit === null}
                />
                <UsageRow
                    title={t('usage.categories', {
                        defaultValue: 'Kategori',
                    })}
                    counter={
                        categories
                            ? quotaLabel(categories)
                            : t('usage.no_info', {
                                  defaultValue: 'Bilgi yok',
                              })
                    }
                    meterId="kullanim-kategori"
                    percent={categoriesPercent}
                    unlimited={categories?.limit === null}
                />
                <UsageRow
                    title={t('usage.pages', {
                        defaultValue: 'Tanıtım sayfası',
                    })}
                    counter={pages && !pagesMissing ? quotaLabel(pages) : ''}
                    meterId="kullanim-sayfa"
                    percent={pagesPercent}
                    missing={pagesMissing}
                    unlimited={!pagesMissing && pages?.limit === null}
                    hint={
                        pagesMissing
                            ? t('usage.pages_hint', {
                                  defaultValue:
                                      'Plus ve Premium paketlerde açılır.',
                              })
                            : undefined
                    }
                />
                <UsageRow
                    title={t('usage.storage', {
                        defaultValue: 'Görsel depolama',
                    })}
                    counter={
                        storage
                            ? storageUnlimited
                                ? formatBytesTr(storage.usedBytes)
                                : `${formatBytesTr(storage.usedBytes)} / ${formatBytesTr(storage.limitBytes ?? 0)}`
                            : t('usage.no_info', {
                                  defaultValue: 'Bilgi yok',
                              })
                    }
                    meterId="kullanim-depolama"
                    percent={storagePercent}
                    unlimited={storageUnlimited}
                />
            </ul>
        </SectionCard>
    );
}
