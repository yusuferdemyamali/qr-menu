import { router } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, Info, RefreshCw } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEventHandler } from 'react';

import { SectionCard } from '@/components/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    PACKAGE_KEY,
    type BillingCycle,
    type PackageKey,
} from '@/components/subscription/plan-copy';
import { formatDate, formatPrice } from '@/lib/i18n/format';
import {
    useTranslation,
    type UseTranslation,
} from '@/lib/i18n/use-translation';
import {
    planRank,
    type DowngradeServerPreview,
    type LifecycleServerPreview,
    type LifecycleStatus,
    type PendingChange,
    type PlanEntry,
    type SubscriptionDetail,
    type UpgradeServerPreview,
} from '@/types/subscription';

type UpgradePreviewProps = {
    plans: PlanEntry[];
    subscription: SubscriptionDetail | null;
    active: boolean;
    legacy: boolean;
    pkg: PackageKey;
    billing: BillingCycle;
    status?: LifecycleStatus | null;
    cancellationScheduled?: boolean;
    pendingChange?: PendingChange | null;
    simulated?: boolean;
};

function xsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const parts = document.cookie.split(';');
    for (const part of parts) {
        const [name, ...rest] = part.trim().split('=');
        if (name === 'XSRF-TOKEN') {
            try {
                return decodeURIComponent(rest.join('='));
            } catch {
                return rest.join('=');
            }
        }
    }
    return null;
}

function targetSlug(pkg: PackageKey, billing: BillingCycle): string {
    return `${pkg}-${billing}`;
}

function packageOfSlug(t: UseTranslation['t'], slug: string | null): string {
    if (slug === null) {
        return '—';
    }
    const head = slug.split('-')[0] ?? slug;
    if (head === 'standard' || head === 'plus' || head === 'premium') {
        return t(PACKAGE_KEY[head], { defaultValue: head });
    }
    return head;
}

function cycleName(
    t: UseTranslation['t'],
    cycle: string | null | undefined,
): string {
    return cycle === 'monthly'
        ? t('monthly', { defaultValue: 'Aylık' })
        : t('yearly', { defaultValue: 'Yıllık' });
}

function featureName(t: UseTranslation['t'], key: string): string {
    return t(`feature_${key}`, { defaultValue: key });
}

function SimulationLine({ text }: { text?: string }) {
    const { t } = useTranslation('subscription');
    return (
        <p className="mv-field-hint mt-3 flex items-start gap-2">
            <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            {text ??
                t('preview.sim_line', {
                    defaultValue: 'Gerçek ödeme alınmaz (simülasyon).',
                })}
        </p>
    );
}

function FieldError({ message }: { message: string | null }) {
    if (message === null) {
        return null;
    }
    return (
        <p role="alert" className="text-sm leading-relaxed text-destructive">
            {message}
        </p>
    );
}

async function postLifecycle(
    t: UseTranslation['t'],
    path: string,
    body: Record<string, unknown>,
    extraHeaders: Record<string, string> = {},
): Promise<{ ok: boolean; message: string }> {
    const token = xsrfToken();
    const response = await fetch(path, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(token ? { 'X-XSRF-TOKEN': token } : {}),
            ...extraHeaders,
        },
        body: JSON.stringify(body),
    });
    const data = (await response.json().catch(() => null)) as {
        message?: string;
        errors?: Record<string, string[]>;
    } | null;
    if (!response.ok) {
        const firstError =
            data?.errors !== undefined
                ? Object.values(data.errors).flat()[0]
                : undefined;
        throw new Error(
            firstError ??
                data?.message ??
                t('preview.action_failed', {
                    defaultValue: 'İşlem tamamlanamadı. Tekrar deneyin.',
                }),
        );
    }
    return {
        ok: true,
        message:
            data?.message ??
            t('preview.saved', { defaultValue: 'Kaydedildi.' }),
    };
}

/**
 * Faz 10.4 yaşam döngüsü arayüzü — önizleme + onay tek akışta.
 * PlanCompare seçimini (`pkg`/`billing`) okur, sunucu önizlemesini getirir,
 * bekleyen değişiklik / yenileme / iptal kartlarını aynı dilde sunar.
 * Tehditkâr metin yoktur; tüm ücretli adımlarda simülasyon notu sabittir.
 */
export function UpgradePreview({
    plans,
    subscription,
    active,
    legacy,
    pkg,
    billing,
    status = null,
    cancellationScheduled = false,
    pendingChange = null,
    simulated = false,
}: UpgradePreviewProps) {
    const { t, locale } = useTranslation('subscription');
    const { t: tUi } = useTranslation('ui');
    const selectedSlug = targetSlug(pkg, billing);
    const currentSlug = subscription?.plan_slug ?? null;
    const currentPlan = subscription?.plan ?? null;

    const rankNow = planRank(currentPlan);
    const rankNext = planRank(pkg);
    const sameSlug = currentSlug !== null && currentSlug === selectedSlug;

    const mode: 'upgrade' | 'downgrade' | 'cycle' | 'same' | 'none' =
        !active || subscription === null || legacy
            ? 'none'
            : sameSlug
              ? 'same'
              : rankNext > rankNow
                ? 'upgrade'
                : rankNext < rankNow
                  ? 'downgrade'
                  : 'cycle';

    const [preview, setPreview] = useState<LifecycleServerPreview | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [previewError, setPreviewError] = useState<string | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [confirmReplace, setConfirmReplace] = useState(false);
    const [busy, setBusy] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);
    const [actionDone, setActionDone] = useState<string | null>(null);

    const [renewOpen, setRenewOpen] = useState(false);
    const [renewCycle, setRenewCycle] = useState<'same' | 'monthly' | 'yearly'>(
        'same',
    );
    const [renewConfirmPending, setRenewConfirmPending] = useState(false);
    const [renewBusy, setRenewBusy] = useState(false);
    const [renewError, setRenewError] = useState<string | null>(null);

    const [cancelOpen, setCancelOpen] = useState(false);
    const [cancelDropPending, setCancelDropPending] = useState(false);
    const [cancelBusy, setCancelBusy] = useState(false);
    const [cancelError, setCancelError] = useState<string | null>(null);

    const [simpleBusy, setSimpleBusy] = useState<string | null>(null);
    const [simpleError, setSimpleError] = useState<string | null>(null);

    const previewType =
        mode === 'upgrade'
            ? 'upgrade'
            : mode === 'downgrade'
              ? 'downgrade'
              : mode === 'cycle'
                ? 'cycle'
                : null;

    useEffect(() => {
        setPreview(null);
        setPreviewError(null);
        setActionError(null);
        setActionDone(null);
        setConfirmReplace(false);
        if (previewType === null || currentSlug === null) {
            return;
        }
        let cancelled = false;
        setPreviewLoading(true);
        const url = `/yonetim/abonelik/onizleme?type=${previewType}&plan=${encodeURIComponent(selectedSlug)}`;
        fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then(async (response) => {
                const data = (await response
                    .json()
                    .catch(() => null)) as LifecycleServerPreview & {
                    message?: string;
                };
                if (!response.ok) {
                    throw new Error(
                        (data as { message?: string })?.message ??
                            t('preview.preview_failed', {
                                defaultValue:
                                    'Önizleme alınamadı. Tekrar deneyin.',
                            }),
                    );
                }
                return data;
            })
            .then((data) => {
                if (!cancelled) {
                    setPreview(data);
                }
            })
            .catch((error: unknown) => {
                if (!cancelled) {
                    setPreviewError(
                        error instanceof Error
                            ? error.message
                            : t('preview.preview_failed', {
                                  defaultValue:
                                      'Önizleme alınamadı. Tekrar deneyin.',
                              }),
                    );
                }
            })
            .finally(() => {
                if (!cancelled) {
                    setPreviewLoading(false);
                }
            });
        return () => {
            cancelled = true;
        };
    }, [t, previewType, selectedSlug, currentSlug]);

    const isExpired = status === 'expired';
    const showRenew = (active && subscription !== null && !legacy) || isExpired;
    const showCancel = active && subscription !== null && !legacy && !isExpired;

    const selectedEntry = useMemo(
        () => plans.find((p) => p.slug === selectedSlug) ?? null,
        [plans, selectedSlug],
    );

    const upgradePreview =
        preview !== null && preview.type === 'upgrade'
            ? (preview as UpgradeServerPreview)
            : null;
    const periodPreview =
        preview !== null && preview.type !== 'upgrade'
            ? (preview as DowngradeServerPreview)
            : null;

    const needsReplaceAck = pendingChange !== null;

    const confirmTitle =
        mode === 'upgrade'
            ? t('preview.confirm_upgrade', {
                  defaultValue: 'Yükseltmeyi onayla',
              })
            : mode === 'downgrade'
              ? t('preview.confirm_downgrade', {
                    defaultValue: 'Düşürmeyi planla',
                })
              : t('preview.confirm_cycle', {
                    defaultValue: 'Periyot değişikliğini planla',
                });

    const submitChange: FormEventHandler = (event) => {
        event.preventDefault();
        if (busy || previewType === null) {
            return;
        }
        if (needsReplaceAck && !confirmReplace) {
            setActionError(
                t('preview.need_replace_ack', {
                    defaultValue:
                        'Bekleyen bir değişiklik var. Devam etmek için açık onayı işaretleyin.',
                }),
            );
            return;
        }
        setBusy(true);
        setActionError(null);
        const path =
            mode === 'upgrade'
                ? '/yonetim/abonelik/yukselt'
                : mode === 'downgrade'
                  ? '/yonetim/abonelik/downgrade-planla'
                  : '/yonetim/abonelik/periyot-degistir';
        const body: Record<string, unknown> =
            mode === 'upgrade'
                ? { plan: selectedSlug }
                : { plan: selectedSlug, confirm_replace: confirmReplace };
        postLifecycle(t, path, body)
            .then(() => {
                setActionDone(
                    mode === 'upgrade'
                        ? t('preview.upgraded_done', {
                              defaultValue: 'Paket hemen yükseltildi.',
                          })
                        : t('preview.planned_done', {
                              defaultValue:
                                  'Değişiklik dönem sonuna planlandı.',
                          }),
                );
                setConfirmOpen(false);
                router.reload({
                    only: [
                        'subscription',
                        'active',
                        'status',
                        'pending_change',
                    ] as never,
                });
            })
            .catch((error: unknown) => {
                setActionError(
                    error instanceof Error
                        ? error.message
                        : t('preview.action_failed', {
                              defaultValue:
                                  'İşlem tamamlanamadı. Tekrar deneyin.',
                          }),
                );
            })
            .finally(() => {
                setBusy(false);
            });
    };

    const submitRenew: FormEventHandler = (event) => {
        event.preventDefault();
        if (renewBusy) {
            return;
        }
        if (pendingChange !== null && !renewConfirmPending) {
            setRenewError(
                t('preview.pending_carry_error', {
                    defaultValue:
                        'Bekleyen değişiklik dönem sonuna taşınacak. Devam etmek için açık onayı işaretleyin.',
                }),
            );
            return;
        }
        setRenewBusy(true);
        setRenewError(null);
        const idempotencyKey =
            typeof crypto !== 'undefined' && 'randomUUID' in crypto
                ? crypto.randomUUID()
                : `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
        postLifecycle(
            t,
            '/yonetim/abonelik/yenile',
            {
                ...(renewCycle === 'same' ? {} : { cycle: renewCycle }),
                confirm_pending: renewConfirmPending,
                idempotency_key: idempotencyKey,
            },
            { 'X-Idempotency-Key': idempotencyKey },
        )
            .then(() => {
                setRenewOpen(false);
                router.reload({
                    only: ['subscription', 'active', 'status'] as never,
                });
            })
            .catch((error: unknown) => {
                setRenewError(
                    error instanceof Error
                        ? error.message
                        : t('preview.renew_failed', {
                              defaultValue:
                                  'Yenileme tamamlanamadı. Tekrar deneyin.',
                          }),
                );
            })
            .finally(() => {
                setRenewBusy(false);
            });
    };

    const submitCancel: FormEventHandler = (event) => {
        event.preventDefault();
        if (cancelBusy) {
            return;
        }
        if (pendingChange !== null && !cancelDropPending) {
            setCancelError(
                t('preview.cancel_pending_error', {
                    defaultValue:
                        'Bekleyen bir değişiklik var. İptal onu kaldırmaz; devam etmek için açık onayı işaretleyin.',
                }),
            );
            return;
        }
        setCancelBusy(true);
        setCancelError(null);
        postLifecycle(t, '/yonetim/abonelik/iptal-planla', {
            confirm_drop_pending: cancelDropPending,
        })
            .then(() => {
                setCancelOpen(false);
                router.reload({ only: ['subscription', 'status'] as never });
            })
            .catch((error: unknown) => {
                setCancelError(
                    error instanceof Error
                        ? error.message
                        : t('preview.cancel_failed', {
                              defaultValue:
                                  'İptal planlanamadı. Tekrar deneyin.',
                          }),
                );
            })
            .finally(() => {
                setCancelBusy(false);
            });
    };

    const submitSimple = (path: string, key: string) => {
        if (simpleBusy !== null) {
            return;
        }
        setSimpleBusy(key);
        setSimpleError(null);
        postLifecycle(t, path, {})
            .then(() => {
                router.reload();
            })
            .catch((error: unknown) => {
                setSimpleError(
                    error instanceof Error
                        ? error.message
                        : t('preview.action_failed', {
                              defaultValue:
                                  'İşlem tamamlanamadı. Tekrar deneyin.',
                          }),
                );
                setSimpleBusy(null);
            });
    };

    if (legacy) {
        return (
            <SectionCard
                title={t('preview.title', {
                    defaultValue: 'Paket değişikliği önizlemesi',
                })}
                description={t('preview.legacy_desc', {
                    defaultValue:
                        'Mevcut kullanımınız korunuyor; karşılaştırma bilgi amaçlıdır.',
                })}
            >
                <p
                    role="note"
                    className="flex items-start gap-2.5 rounded-[12px] border border-border bg-muted px-3.5 py-3 text-sm leading-relaxed text-muted-foreground"
                >
                    <Info
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {t('preview.legacy_note', {
                        defaultValue:
                            'Eski koşullarla devam ediyorsunuz; bu ekranda paket değişikliği yapılmaz.',
                    })}
                </p>
            </SectionCard>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            {/* Bekleyen değişiklik — kompakt kart */}
            {pendingChange !== null ? (
                <SectionCard
                    title={t('preview.pending_title', {
                        defaultValue: 'Bekleyen değişiklik',
                    })}
                    description={t('preview.pending_desc', {
                        defaultValue:
                            'Dönem sonunda yürürlüğe girecek planlı geçiş.',
                    })}
                    actions={
                        <Badge variant="secondary">
                            {t('preview.planned', {
                                defaultValue: 'Planlandı',
                            })}
                        </Badge>
                    }
                >
                    <div className="mv-sub-card rounded-[12px] border border-border bg-background px-4 py-3.5">
                        <p className="flex flex-wrap items-center gap-2 text-[15px] font-semibold">
                            <span>
                                {packageOfSlug(t, currentSlug)} →{' '}
                                {packageOfSlug(
                                    t,
                                    pendingChange.target_plan_slug,
                                )}
                            </span>
                            <ArrowRight
                                className="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span className="mv-price font-normal text-muted-foreground tabular-nums">
                                {t('preview.valid_on', {
                                    date: formatDate(
                                        locale,
                                        pendingChange.effective_at,
                                    ),
                                    defaultValue: `${formatDate(locale, pendingChange.effective_at)} tarihinde geçerli`,
                                })}
                            </span>
                        </p>
                        <p className="mv-field-hint mt-1.5">
                            {t('preview.rights_continue', {
                                defaultValue:
                                    'O tarihe kadar mevcut haklarınız aynen sürer; içerik korunur.',
                            })}
                        </p>
                        <div className="mt-3 flex flex-wrap gap-2.5">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={simpleBusy !== null}
                                onClick={() =>
                                    submitSimple(
                                        '/yonetim/abonelik/bekleyen-iptal',
                                        'pending-cancel',
                                    )
                                }
                            >
                                {simpleBusy === 'pending-cancel'
                                    ? t('preview.removing', {
                                          defaultValue: 'Kaldırılıyor',
                                      })
                                    : t('preview.remove_pending', {
                                          defaultValue:
                                              'Bekleyen değişikliği kaldır',
                                      })}
                            </Button>
                        </div>
                    </div>
                    <FieldError message={simpleError} />
                </SectionCard>
            ) : null}

            {/* Süresi dolmuş — yönetim açık, yenileme burada */}
            {isExpired ? (
                <SectionCard
                    title={t('preview.expired_title', {
                        defaultValue: 'Süresi dolmuş',
                    })}
                    description={t('preview.expired_desc', {
                        defaultValue:
                            'Son paketiniz sona erdi. Menü ve sayfa yönetimi çalışmaya devam eder.',
                    })}
                    actions={
                        <Badge variant="secondary">
                            {t('preview.expired_title', {
                                defaultValue: 'Süresi dolmuş',
                            })}
                        </Badge>
                    }
                >
                    <p className="max-w-[62ch] text-[15px] leading-relaxed">
                        {t('preview.expired_body', {
                            defaultValue:
                                'Dilerseniz aynı paketle yenileyebilirsiniz. Yenileme yeni bir dönem başlatır; geçmiş içerik korunur.',
                        })}
                    </p>
                    <SimulationLine
                        text={t('preview.expired_renew_note', {
                            defaultValue:
                                'Gerçek ödeme alınmaz (simülasyon). Yenileme yeni dönem başlatır.',
                        })}
                    />
                </SectionCard>
            ) : null}

            {/* Önizleme + onay */}
            <SectionCard
                title={t('preview.title', {
                    defaultValue: 'Paket değişikliği önizlemesi',
                })}
                description={
                    mode === 'none'
                        ? t('preview.desc_none', {
                              defaultValue:
                                  'Aktif bir aboneliğiniz yok; aşağıda seçtiğiniz paketin katalog karşılığı görünür.',
                          })
                        : mode === 'same'
                          ? t('preview.desc_same', {
                                defaultValue:
                                    'Mevcut seçiminizle aboneliğinizin farkı.',
                            })
                          : t('preview.desc_selected', {
                                defaultValue:
                                    'Seçtiğiniz paketin sunucu önizlemesi ve onayı.',
                            })
                }
            >
                {mode === 'none' ? (
                    <>
                        {selectedEntry !== null ? (
                            <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                                <div>
                                    <dt className="mv-eyebrow">
                                        {t('preview.selected_package', {
                                            defaultValue: 'Seçili paket',
                                        })}
                                    </dt>
                                    <dd className="mt-1 text-[15px] font-semibold">
                                        {packageOfSlug(
                                            t,
                                            `${selectedEntry.plan}-${selectedEntry.cycle}`,
                                        )}{' '}
                                        ({cycleName(t, selectedEntry.cycle)})
                                    </dd>
                                </div>
                                <div>
                                    <dt className="mv-eyebrow">
                                        {t('preview.catalog_price', {
                                            defaultValue: 'Katalog fiyatı',
                                        })}
                                    </dt>
                                    <dd className="mv-price mt-1 text-[15px] font-semibold">
                                        {formatPrice(
                                            locale,
                                            selectedEntry.price_kurus / 100,
                                        )}
                                        {billing === 'monthly'
                                            ? t('per_month', {
                                                  defaultValue: ' /ay',
                                              })
                                            : t('per_year', {
                                                  defaultValue: ' /yıl',
                                              })}{' '}
                                        {t('preview.fee_suffix', {
                                            defaultValue: '· KDV dahil',
                                        })}
                                    </dd>
                                </div>
                            </dl>
                        ) : (
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                {t('preview.catalog_missing', {
                                    defaultValue:
                                        'Seçili paket için katalog fiyatı bulunamadı.',
                                })}
                            </p>
                        )}
                        <p className="mt-4 max-w-[62ch] text-sm leading-relaxed text-muted-foreground">
                            {t('preview.first_in_overview', {
                                defaultValue:
                                    'İlk abonelik Genel Bakış ekranından başlatılır; bu ekranda değişiklik yapılmaz.',
                            })}
                        </p>
                    </>
                ) : mode === 'same' ? (
                    <p className="text-[15px] leading-relaxed">
                        {t('preview.same_msg', {
                            package: packageOfSlug(t, currentSlug),
                            cycle: cycleName(t, subscription?.cycle),
                            defaultValue: `Seçili paket mevcut aboneliğinizle aynı (${packageOfSlug(t, currentSlug)} · ${cycleName(t, subscription?.cycle)}). Farklı bir paket ya da periyot seçtiğinizde sunucu önizlemesi burada görünür.`,
                        })}
                    </p>
                ) : (
                    <div className="flex flex-col gap-4">
                        <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                            <div>
                                <dt className="mv-eyebrow">
                                    {t('preview.current_package', {
                                        defaultValue: 'Mevcut paket',
                                    })}
                                </dt>
                                <dd className="mt-1 text-[15px] font-medium">
                                    {packageOfSlug(t, currentSlug)} (
                                    {cycleName(t, subscription?.cycle)})
                                </dd>
                            </div>
                            <div>
                                <dt className="mv-eyebrow">
                                    {t('preview.selected_package', {
                                        defaultValue: 'Seçili paket',
                                    })}
                                </dt>
                                <dd className="mt-1 text-[15px] font-semibold">
                                    {t(PACKAGE_KEY[pkg], {
                                        defaultValue: pkg,
                                    })}{' '}
                                    ({cycleName(t, billing)})
                                </dd>
                            </div>
                        </dl>

                        {previewLoading ? (
                            <p
                                aria-busy="true"
                                className="text-sm text-muted-foreground"
                            >
                                {t('preview.fetching', {
                                    defaultValue: 'Sunucu önizlemesi alınıyor…',
                                })}
                            </p>
                        ) : null}
                        <FieldError message={previewError} />

                        {upgradePreview !== null ? (
                            <div
                                aria-live="polite"
                                className="rounded-[12px] border border-border bg-background px-4 py-3.5"
                            >
                                <dl className="grid gap-x-8 gap-y-3 sm:grid-cols-2">
                                    <div>
                                        <dt className="mv-eyebrow">
                                            {t('preview.new_price', {
                                                defaultValue: 'Yeni fiyat',
                                            })}
                                        </dt>
                                        <dd className="mv-price mt-1 text-[15px] font-semibold tabular-nums">
                                            {formatPrice(
                                                locale,
                                                upgradePreview.price_kurus /
                                                    100,
                                            )}
                                            {billing === 'monthly'
                                                ? t('per_month', {
                                                      defaultValue: ' /ay',
                                                  })
                                                : t('per_year', {
                                                      defaultValue: ' /yıl',
                                                  })}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="mv-eyebrow">
                                            {t('preview.current_end', {
                                                defaultValue: 'Mevcut bitiş',
                                            })}
                                        </dt>
                                        <dd className="mt-1 text-[15px] font-medium tabular-nums">
                                            {formatDate(
                                                locale,
                                                upgradePreview.current_ends_at,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                                <p className="mt-3 flex items-start gap-2 text-sm leading-relaxed">
                                    <AlertTriangle
                                        className="mt-0.5 size-4 shrink-0 text-brand-warning"
                                        aria-hidden="true"
                                    />
                                    {t('preview.remaining_note', {
                                        defaultValue:
                                            'Yükseltme hemen başlar; kalan süreniz yeni döneme eklenmez.',
                                    })}{' '}
                                    {t('preview.remaining_suffix', {
                                        defaultValue:
                                            'Yeni dönem onay anında başlar.',
                                    })}
                                </p>
                                <SimulationLine />
                            </div>
                        ) : null}

                        {periodPreview !== null ? (
                            <div
                                aria-live="polite"
                                className="rounded-[12px] border border-border bg-background px-4 py-3.5"
                            >
                                <p className="text-[15px] font-semibold">
                                    {packageOfSlug(
                                        t,
                                        periodPreview.preview.current_plan !==
                                            null
                                            ? `${periodPreview.preview.current_plan}-x`
                                            : currentSlug,
                                    )}{' '}
                                    →{' '}
                                    {t(PACKAGE_KEY[pkg], { defaultValue: pkg })}{' '}
                                    ·{' '}
                                    <span className="font-normal text-muted-foreground">
                                        {t('preview.valid_on', {
                                            date: formatDate(
                                                locale,
                                                periodPreview.preview
                                                    .effective_at,
                                            ),
                                            defaultValue: `${formatDate(locale, periodPreview.preview.effective_at)} tarihinde geçerli`,
                                        })}
                                    </span>
                                </p>
                                {periodPreview.preview.lost_features.length >
                                0 ? (
                                    <div className="mt-3">
                                        <p className="mv-eyebrow">
                                            {t('preview.lost_rights', {
                                                defaultValue: 'Değişen haklar',
                                            })}
                                        </p>
                                        <ul className="mt-1.5 flex flex-col gap-1 text-sm leading-relaxed">
                                            {periodPreview.preview.lost_features.map(
                                                (key) => (
                                                    <li
                                                        key={key}
                                                        className="flex items-start gap-2"
                                                    >
                                                        <span
                                                            aria-hidden="true"
                                                            className="mt-[7px] size-1.5 shrink-0 rounded-full bg-muted-foreground"
                                                        />
                                                        {featureName(t, key)}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                ) : (
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {t('preview.no_lost', {
                                            defaultValue:
                                                'Kaybedilen özellik yok; limitler aşağıda.',
                                        })}
                                    </p>
                                )}
                                <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                    {(
                                        [
                                            ['products', 'limit_products'],
                                            ['categories', 'limit_categories'],
                                            ['pages', 'limit_pages'],
                                            ['storage_bytes', 'limit_storage'],
                                        ] as const
                                    ).map(([key, labelKey]) => {
                                        const limit =
                                            periodPreview.preview.new_limits[
                                                key
                                            ] ?? null;
                                        const used =
                                            periodPreview.preview.usage[key] ??
                                            0;
                                        const over =
                                            periodPreview.preview.over_quota[
                                                key
                                            ] === true;
                                        return (
                                            <p
                                                key={key}
                                                className="rounded-[10px] border border-border bg-card px-3 py-2 text-[13px] leading-relaxed"
                                            >
                                                <span className="font-semibold">
                                                    {t(`preview.${labelKey}`, {
                                                        defaultValue: labelKey,
                                                    })}
                                                    :
                                                </span>{' '}
                                                <span className="mv-price tabular-nums">
                                                    {used}
                                                    {limit === null
                                                        ? t(
                                                              'unlimited_suffix',
                                                              {
                                                                  defaultValue:
                                                                      ' · sınırsız',
                                                              },
                                                          )
                                                        : ` / ${limit}`}
                                                </span>
                                                {over ? (
                                                    <span className="mt-0.5 block text-muted-foreground">
                                                        {t(
                                                            'preview.over_quota',
                                                            {
                                                                defaultValue:
                                                                    'Limit üstü kullanım korunur; yenisi eklenemez.',
                                                            },
                                                        )}
                                                    </span>
                                                ) : null}
                                            </p>
                                        );
                                    })}
                                </div>
                                {periodPreview.preview.public_notes.length >
                                0 ? (
                                    <ul className="mt-3 flex flex-col gap-1.5 text-sm leading-relaxed text-muted-foreground">
                                        {periodPreview.preview.public_notes.map(
                                            (note) => (
                                                <li
                                                    key={note}
                                                    className="flex items-start gap-2"
                                                >
                                                    <Info
                                                        className="mt-0.5 size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    {note}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                ) : null}
                                <p className="mt-3 flex items-start gap-2 text-sm leading-relaxed">
                                    <AlertTriangle
                                        className="mt-0.5 size-4 shrink-0 text-brand-warning"
                                        aria-hidden="true"
                                    />
                                    {t('preview.period_note', {
                                        defaultValue:
                                            'Değişiklik dönem sonunda yürürlüğe girer; o tarihe kadar mevcut haklarınız aynen sürer.',
                                    })}
                                </p>
                                <SimulationLine
                                    text={t('preview.defer_note', {
                                        defaultValue:
                                            'Şimdi ödeme alınmaz; yeni dönem fiyatı dönem başında geçerli olur. Gerçek ödeme alınmaz (simülasyon).',
                                    })}
                                />
                            </div>
                        ) : null}

                        {actionDone !== null ? (
                            <p
                                role="status"
                                className="text-sm font-medium text-brand-success"
                            >
                                {actionDone}
                            </p>
                        ) : null}
                        <FieldError message={actionError} />

                        <div className="flex flex-wrap gap-2.5">
                            <Button
                                type="button"
                                disabled={
                                    previewLoading || preview === null || busy
                                }
                                onClick={() => {
                                    setActionError(null);
                                    setConfirmOpen(true);
                                }}
                            >
                                {mode === 'upgrade'
                                    ? t('preview.review_upgrade', {
                                          defaultValue:
                                              'Yükseltmeyi gözden geçir',
                                      })
                                    : mode === 'downgrade'
                                      ? t('preview.review_downgrade', {
                                            defaultValue:
                                                'Düşürmeyi gözden geçir',
                                        })
                                      : t('preview.review_cycle', {
                                            defaultValue:
                                                'Periyot değişikliğini gözden geçir',
                                        })}
                            </Button>
                        </div>
                    </div>
                )}
            </SectionCard>

            {/* Yenileme */}
            {showRenew ? (
                <SectionCard
                    title={t('preview.renew_title', {
                        defaultValue: 'Yenileme',
                    })}
                    description={
                        isExpired
                            ? t('preview.renew_desc_expired', {
                                  defaultValue:
                                      'Aynı paketle yeni dönem başlatın.',
                              })
                            : t('preview.renew_desc_active', {
                                  defaultValue:
                                      'Mevcut paketi bir dönem uzatın. Kalan süre korunur.',
                              })
                    }
                    actions={
                        simulated ? (
                            <Badge variant="secondary">
                                {t('simulated', {
                                    defaultValue: 'Simülasyon',
                                })}
                            </Badge>
                        ) : undefined
                    }
                >
                    <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt className="mv-eyebrow">
                                {t('preview.renew_package', {
                                    defaultValue: 'Paket',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-semibold">
                                {isExpired
                                    ? packageOfSlug(
                                          t,
                                          subscription?.plan_slug ?? null,
                                      )
                                    : packageOfSlug(t, currentSlug)}{' '}
                                ({cycleName(t, subscription?.cycle)})
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('preview.renew_end', {
                                    defaultValue: 'Mevcut bitiş',
                                })}
                            </dt>
                            <dd className="mt-1 text-[15px] font-medium tabular-nums">
                                {formatDate(locale, subscription?.ends_at)}
                            </dd>
                        </div>
                        <div>
                            <dt className="mv-eyebrow">
                                {t('preview.renew_price', {
                                    defaultValue: 'Kabul edilen fiyat',
                                })}
                            </dt>
                            <dd className="mv-price mt-1 text-[15px] font-semibold tabular-nums">
                                {subscription?.price_tl ?? '—'}
                            </dd>
                        </div>
                    </dl>
                    <SimulationLine />
                    <div className="mt-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setRenewError(null);
                                setRenewOpen(true);
                            }}
                        >
                            <RefreshCw aria-hidden="true" />
                            {t('preview.review_renew', {
                                defaultValue: 'Yenilemeyi gözden geçir',
                            })}
                        </Button>
                    </div>
                </SectionCard>
            ) : null}

            {/* İptal / geri alma */}
            {showCancel ? (
                <SectionCard
                    title={t('preview.cancel_title', {
                        defaultValue: 'Dönem sonu iptali',
                    })}
                    description={
                        cancellationScheduled
                            ? t('preview.cancel_desc_planned', {
                                  defaultValue:
                                      'İptal dönem sonuna planlı; o tarihe kadar her şey çalışır.',
                              })
                            : t('preview.cancel_desc_open', {
                                  defaultValue:
                                      'Aboneliği dönem sonunda bitirin. İçerik silinmez.',
                              })
                    }
                    actions={
                        cancellationScheduled ? (
                            <Badge variant="secondary">
                                {t('preview.cancel_planned', {
                                    defaultValue: 'İptal planlı',
                                })}
                            </Badge>
                        ) : undefined
                    }
                >
                    {cancellationScheduled ? (
                        <div className="flex flex-col gap-3">
                            <p className="max-w-[62ch] text-[15px] leading-relaxed">
                                {t('preview.end_date', {
                                    defaultValue: 'Bitiş tarihi:',
                                })}{' '}
                                <span className="mv-price font-semibold tabular-nums">
                                    {formatDate(locale, subscription?.ends_at)}
                                </span>
                                .{' '}
                                {t('preview.keep_going', {
                                    defaultValue:
                                        'Vazgeçerseniz abonelik aynen sürer.',
                                })}
                            </p>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={simpleBusy !== null}
                                    onClick={() =>
                                        submitSimple(
                                            '/yonetim/abonelik/iptal-geri-al',
                                            'revoke',
                                        )
                                    }
                                >
                                    {simpleBusy === 'revoke'
                                        ? t('preview.revoking', {
                                              defaultValue: 'Geri alınıyor',
                                          })
                                        : t('preview.revoke_cancel', {
                                              defaultValue: 'İptali geri al',
                                          })}
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-3">
                            <p className="max-w-[62ch] text-[15px] leading-relaxed">
                                {t('preview.cancel_open_body', {
                                    defaultValue:
                                        'İptal hemen uygulanmaz; mevcut dönem sonuna kadar kullanım sürer.',
                                })}
                            </p>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setCancelError(null);
                                        setCancelOpen(true);
                                    }}
                                >
                                    {t('preview.review_cancel', {
                                        defaultValue: 'İptali gözden geçir',
                                    })}
                                </Button>
                            </div>
                        </div>
                    )}
                    <FieldError message={simpleError} />
                </SectionCard>
            ) : null}

            {/* Değişiklik onay diyaloğu */}
            <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{confirmTitle}</DialogTitle>
                        <DialogDescription>
                            {mode === 'upgrade'
                                ? t('preview.dialog_upgrade_desc', {
                                      defaultValue:
                                          'Yükseltme onay anında başlar. Devam etmeden önce özeti kontrol edin.',
                                  })
                                : t('preview.dialog_other_desc', {
                                      defaultValue:
                                          'Değişiklik dönem sonunda yürürlüğe girer. Devam etmeden önce özeti kontrol edin.',
                                  })}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitChange}
                        className="flex flex-col gap-4"
                    >
                        <dl className="grid gap-x-6 gap-y-3 rounded-[12px] border border-border bg-muted px-4 py-3.5 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="mv-eyebrow">
                                    {t('preview.current', {
                                        defaultValue: 'Mevcut',
                                    })}
                                </dt>
                                <dd className="mt-0.5 font-medium">
                                    {packageOfSlug(t, currentSlug)} (
                                    {cycleName(t, subscription?.cycle)})
                                </dd>
                            </div>
                            <div>
                                <dt className="mv-eyebrow">
                                    {t('preview.new', {
                                        defaultValue: 'Yeni',
                                    })}
                                </dt>
                                <dd className="mt-0.5 font-semibold">
                                    {t(PACKAGE_KEY[pkg], {
                                        defaultValue: pkg,
                                    })}{' '}
                                    ({cycleName(t, billing)})
                                </dd>
                            </div>
                            {upgradePreview !== null ? (
                                <div className="sm:col-span-2">
                                    <dt className="mv-eyebrow">
                                        {t('preview.fee', {
                                            defaultValue: 'Ücret',
                                        })}
                                    </dt>
                                    <dd className="mv-price mt-0.5 font-semibold tabular-nums">
                                        {formatPrice(
                                            locale,
                                            upgradePreview.price_kurus / 100,
                                        )}{' '}
                                        {t('preview.fee_suffix', {
                                            defaultValue: '· KDV dahil',
                                        })}{' '}
                                        ·{' '}
                                        {t('preview.sim_line', {
                                            defaultValue:
                                                'Gerçek ödeme alınmaz (simülasyon).',
                                        })}
                                    </dd>
                                </div>
                            ) : null}
                        </dl>
                        <p className="flex items-start gap-2 text-sm leading-relaxed">
                            <AlertTriangle
                                className="mt-0.5 size-4 shrink-0 text-brand-warning"
                                aria-hidden="true"
                            />
                            {mode === 'upgrade'
                                ? t('preview.remaining_note', {
                                      defaultValue:
                                          'Yükseltme hemen başlar; kalan süreniz yeni döneme eklenmez.',
                                  })
                                : t('preview.period_note', {
                                      defaultValue:
                                          'Değişiklik dönem sonunda yürürlüğe girer; o tarihe kadar mevcut haklarınız aynen sürer.',
                                  })}
                        </p>
                        {mode !== 'upgrade' ? (
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                {t('preview.now_no_charge', {
                                    defaultValue: 'Şimdi ödeme alınmaz.',
                                })}{' '}
                                {t('preview.sim_line', {
                                    defaultValue:
                                        'Gerçek ödeme alınmaz (simülasyon).',
                                })}
                            </p>
                        ) : null}
                        {needsReplaceAck ? (
                            <label className="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm leading-relaxed">
                                <input
                                    type="checkbox"
                                    checked={confirmReplace}
                                    onChange={(event) =>
                                        setConfirmReplace(event.target.checked)
                                    }
                                    className="mt-1 size-4 shrink-0 accent-[#18251C]"
                                />
                                {t('preview.replace_ack', {
                                    defaultValue:
                                        'Bekleyen değişikliği açık onayla değiştiriyorum.',
                                })}
                            </label>
                        ) : null}
                        <FieldError message={actionError} />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => setConfirmOpen(false)}
                            >
                                {tUi('cancel', { defaultValue: 'Vazgeç' })}
                            </Button>
                            <Button type="submit" disabled={busy}>
                                {busy
                                    ? tUi('saving', {
                                          defaultValue: 'Kaydediliyor',
                                      })
                                    : tUi('confirm', {
                                          defaultValue: 'Onayla',
                                      })}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Yenileme diyaloğu */}
            <Dialog open={renewOpen} onOpenChange={setRenewOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {t('preview.renew_dialog_title', {
                                defaultValue: 'Yenilemeyi onayla',
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {isExpired
                                ? t('preview.renew_desc_same', {
                                      defaultValue:
                                          'Yeni dönem şimdi başlar; aynı paket korunur.',
                                  })
                                : t('preview.renew_desc_extend', {
                                      defaultValue:
                                          'Yeni bitiş mevcut bitişe bir dönem eklenerek uzar.',
                                  })}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitRenew}
                        className="flex flex-col gap-4"
                    >
                        <fieldset>
                            <legend className="mv-eyebrow">
                                {t('preview.renew_period', {
                                    defaultValue: 'Yenileme periyodu',
                                })}
                            </legend>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {(
                                    [
                                        [
                                            'same',
                                            'preview.same_period',
                                            'Aynı periyot',
                                        ],
                                        ['monthly', 'monthly', 'Aylık'],
                                        ['yearly', 'yearly', 'Yıllık'],
                                    ] as const
                                ).map(([value, key, fallback]) => (
                                    <label
                                        key={value}
                                        className={`inline-flex min-h-[44px] cursor-pointer items-center rounded-full border px-4 text-sm font-medium ${
                                            renewCycle === value
                                                ? 'border-brand-forest bg-brand-lime text-brand-forest'
                                                : 'border-border bg-card'
                                        }`}
                                    >
                                        <input
                                            type="radio"
                                            name="renew-cycle"
                                            value={value}
                                            checked={renewCycle === value}
                                            onChange={() =>
                                                setRenewCycle(value)
                                            }
                                            className="sr-only"
                                        />
                                        {t(key, { defaultValue: fallback })}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            {t('preview.sim_line', {
                                defaultValue:
                                    'Gerçek ödeme alınmaz (simülasyon).',
                            })}{' '}
                            {t('preview.renew_note', {
                                defaultValue:
                                    'Yenileme yeni bir dönem başlatır ya da uzatır; geçmiş fiyatlar değişmez.',
                            })}
                        </p>
                        {pendingChange !== null ? (
                            <label className="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm leading-relaxed">
                                <input
                                    type="checkbox"
                                    checked={renewConfirmPending}
                                    onChange={(event) =>
                                        setRenewConfirmPending(
                                            event.target.checked,
                                        )
                                    }
                                    className="mt-1 size-4 shrink-0 accent-[#18251C]"
                                />
                                {t('preview.pending_carry_ack', {
                                    defaultValue:
                                        'Bekleyen değişikliğin yeni bitişe taşınmasını onaylıyorum.',
                                })}
                            </label>
                        ) : null}
                        <FieldError message={renewError} />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={renewBusy}
                                onClick={() => setRenewOpen(false)}
                            >
                                {tUi('cancel', { defaultValue: 'Vazgeç' })}
                            </Button>
                            <Button type="submit" disabled={renewBusy}>
                                {renewBusy
                                    ? t('preview.renewing', {
                                          defaultValue: 'Yenileniyor',
                                      })
                                    : t('preview.renew_now', {
                                          defaultValue: 'Yenilemeyi onayla',
                                      })}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* İptal diyaloğu */}
            <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {t('preview.cancel_dialog_title', {
                                defaultValue: 'Dönem sonu iptalini onayla',
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {t('preview.cancel_dialog_desc', {
                                defaultValue:
                                    'İptal hemen uygulanmaz; mevcut dönem sonuna kadar kullanım sürer. İçerik silinmez.',
                            })}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitCancel}
                        className="flex flex-col gap-4"
                    >
                        {pendingChange !== null ? (
                            <label className="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm leading-relaxed">
                                <input
                                    type="checkbox"
                                    checked={cancelDropPending}
                                    onChange={(event) =>
                                        setCancelDropPending(
                                            event.target.checked,
                                        )
                                    }
                                    className="mt-1 size-4 shrink-0 accent-[#18251C]"
                                />
                                {t('preview.cancel_pending_ack', {
                                    defaultValue:
                                        'Bekleyen değişiklik varken iptal için açık onay veriyorum.',
                                })}
                            </label>
                        ) : null}
                        <FieldError message={cancelError} />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={cancelBusy}
                                onClick={() => setCancelOpen(false)}
                            >
                                {tUi('cancel', { defaultValue: 'Vazgeç' })}
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={cancelBusy}
                            >
                                {cancelBusy
                                    ? tUi('saving', {
                                          defaultValue: 'Kaydediliyor',
                                      })
                                    : t('preview.end_at_end', {
                                          defaultValue: 'Dönem sonunda bitir',
                                      })}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
