import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEventHandler } from 'react';

import {
    AssignForm,
    CancelPendingAdminForm,
    ChangeForm,
    ExtendForm,
    MigrateLegacyForm,
    RenewAdminForm,
    ScheduleCancelAdminForm,
} from '@/components/admin/subscription-actions';
import FormErrorSummary from '@/components/form-error-summary';
import { PageHeader, SectionCard, StatusNote } from '@/components/panel';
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
import { formatDate } from '@/lib/i18n/format';
import {
    useTranslation,
    type UseTranslation,
} from '@/lib/i18n/use-translation';
import AdminLayout from '@/layouts/admin-layout';
import type {
    AdminBusinessDetail,
    AdminSubscriptionDetail,
    AdminSubscriptionHistoryRow,
    PlatformAdmin,
} from '@/types/platform';

type AdminBusinessShowProps = {
    admin: PlatformAdmin;
    business: AdminBusinessDetail;
    subscription: AdminSubscriptionDetail;
    subscription_history: AdminSubscriptionHistoryRow[];
    status?: string | null;
};

const DATETIME_OPTIONS: Intl.DateTimeFormatOptions = {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
};

function planName(t: UseTranslation['t'], plan: string | null): string {
    if (plan === 'standard') {
        return t('plan_standard', { defaultValue: 'Standart' });
    }
    if (plan === 'plus') {
        return t('plan_plus', { defaultValue: 'Plus' });
    }
    if (plan === 'premium') {
        return t('plan_premium', { defaultValue: 'Premium' });
    }
    return plan ?? '—';
}

export default function AdminBusinessShow({
    admin,
    business,
    subscription,
    subscription_history,
    status,
}: AdminBusinessShowProps) {
    const { t, tChoice, locale } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {}).filter(
        (message, index, all) => message && all.indexOf(message) === index,
    );

    const targetActive = !business.is_active;
    const [confirmOpen, setConfirmOpen] = useState(false);

    const { patch, processing, transform } = useForm<{ is_active: boolean }>({
        is_active: targetActive,
    });

    const submitStatus: FormEventHandler = (event) => {
        event.preventDefault();
        transform(() => ({ is_active: !business.is_active }));
        patch(`/admin/isletmeler/${business.id}/durum`, {
            preserveScroll: true,
            onSuccess: () => setConfirmOpen(false),
        });
    };

    const history = Array.isArray(subscription_history)
        ? subscription_history
        : [];

    return (
        <AdminLayout admin={admin}>
            <Head
                title={t('show.head_title', {
                    name: business.name,
                    defaultValue: `${business.name} — İşletme detayı`,
                })}
            />
            <Link
                href="/admin"
                className="inline-flex min-h-[44px] items-center text-sm font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:opacity-70"
            >
                {t('show.back', {
                    defaultValue: '← İşletme listesine dön',
                })}
            </Link>
            <div className="mt-2">
                <PageHeader
                    eyebrow={t('show.eyebrow', {
                        defaultValue: 'Platform · İşletme detayı',
                    })}
                    title={business.name}
                />
            </div>

            {status ? <StatusNote>{status}</StatusNote> : null}

            <div className="mt-6">
                <FormErrorSummary messages={messages} />
            </div>

            <div className="mt-6 flex flex-col gap-5">
                <SectionCard
                    title={t('show.info_title', {
                        defaultValue: 'İşletme bilgileri',
                    })}
                >
                    <dl className="flex flex-col gap-4">
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.name', { defaultValue: 'Adı' })}
                            </dt>
                            <dd className="mt-0.5 text-[15px] break-words">
                                {business.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.description', {
                                    defaultValue: 'Açıklama',
                                })}
                            </dt>
                            <dd className="mt-0.5 text-[15px] leading-relaxed break-words">
                                {business.description &&
                                business.description.trim() !== ''
                                    ? business.description
                                    : t('show.no_description', {
                                          defaultValue: 'Açıklama eklenmemiş.',
                                      })}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.created', {
                                    defaultValue: 'Oluşturulma',
                                })}
                            </dt>
                            <dd className="mt-0.5 text-[15px]">
                                <time
                                    dateTime={business.created_at}
                                    className="mv-price"
                                >
                                    {formatDate(
                                        locale,
                                        business.created_at,
                                        DATETIME_OPTIONS,
                                    )}
                                </time>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.url', {
                                    defaultValue: 'İnternet adresi',
                                })}
                            </dt>
                            <dd className="mt-0.5 min-w-0 text-[15px]">
                                <span className="block break-all">
                                    {business.public_url}
                                </span>
                                <a
                                    href={business.public_url}
                                    className="mt-1.5 inline-flex min-h-[44px] items-center text-sm font-medium underline underline-offset-4 hover:text-foreground active:opacity-70"
                                >
                                    {t('show.open_menu', {
                                        defaultValue: 'Yayınlanan menüyü aç',
                                    })}
                                </a>
                            </dd>
                        </div>
                    </dl>
                </SectionCard>

                <SectionCard
                    title={t('show.sub_title', {
                        defaultValue: 'Abonelik durumu',
                    })}
                    description={t('show.sub_desc', {
                        defaultValue:
                            'Paket, dönem ve planlı geçişler. Bu panelde pazarlama içeriği yoktur.',
                    })}
                    actions={
                        <Badge
                            variant={
                                subscription.status === 'active'
                                    ? 'default'
                                    : 'secondary'
                            }
                        >
                            {t(`status.${subscription.status}`, {
                                defaultValue: subscription.status,
                            })}
                        </Badge>
                    }
                >
                    <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.package', { defaultValue: 'Paket' })}
                            </dt>
                            <dd className="mt-0.5 text-[15px] font-semibold">
                                {subscription.plan_slug ??
                                    subscription.last_plan_slug ??
                                    (subscription.legacy
                                        ? t('show.kept', {
                                              defaultValue: 'Korunan kullanım',
                                          })
                                        : '—')}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.package_name', {
                                    defaultValue: 'Paket adı',
                                })}
                            </dt>
                            <dd className="mt-0.5 text-[15px]">
                                {planName(t, subscription.plan)} ·{' '}
                                {subscription.cycle === 'monthly'
                                    ? t('monthly', { defaultValue: 'Aylık' })
                                    : subscription.cycle === 'yearly'
                                      ? t('yearly', {
                                            defaultValue: 'Yıllık',
                                        })
                                      : '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.start', {
                                    defaultValue: 'Başlangıç',
                                })}
                            </dt>
                            <dd className="mv-price mt-0.5 text-[15px] tabular-nums">
                                {formatDate(
                                    locale,
                                    subscription.starts_at,
                                    DATETIME_OPTIONS,
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.end', { defaultValue: 'Bitiş' })}
                            </dt>
                            <dd className="mv-price mt-0.5 text-[15px] tabular-nums">
                                {formatDate(
                                    locale,
                                    subscription.ends_at,
                                    DATETIME_OPTIONS,
                                )}
                            </dd>
                        </div>
                        {subscription.canceled_at !== null ? (
                            <div>
                                <dt className="text-[13px] font-medium text-muted-foreground">
                                    {t('show.cancel_plan', {
                                        defaultValue: 'İptal planı',
                                    })}
                                </dt>
                                <dd className="mv-price mt-0.5 text-[15px] tabular-nums">
                                    {t('show.cancel_plan_value', {
                                        date: formatDate(
                                            locale,
                                            subscription.canceled_at,
                                            DATETIME_OPTIONS,
                                        ),
                                        defaultValue: `Dönem sonunda bitecek · ${formatDate(locale, subscription.canceled_at, DATETIME_OPTIONS)}`,
                                    })}
                                </dd>
                            </div>
                        ) : null}
                        <div>
                            <dt className="text-[13px] font-medium text-muted-foreground">
                                {t('show.usage_type', {
                                    defaultValue: 'Kullanım tipi',
                                })}
                            </dt>
                            <dd className="mt-0.5 text-[15px]">
                                {subscription.legacy
                                    ? t('show.usage_legacy', {
                                          defaultValue:
                                              'Korunan kullanım (legacy)',
                                      })
                                    : t('show.usage_standard', {
                                          defaultValue: 'Standart abonelik',
                                      })}
                            </dd>
                        </div>
                    </dl>
                    {subscription.pending !== null ? (
                        <p
                            role="status"
                            className="mt-4 inline-flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-[12px] border border-border bg-muted px-3.5 py-2.5 text-sm leading-relaxed"
                        >
                            <span className="font-semibold">
                                {t('show.pending_label', {
                                    defaultValue: 'Bekleyen geçiş:',
                                })}
                            </span>
                            <span className="mv-price tabular-nums">
                                {subscription.pending.target_plan_slug} ·{' '}
                                {formatDate(
                                    locale,
                                    subscription.pending.effective_at,
                                    DATETIME_OPTIONS,
                                )}
                            </span>
                        </p>
                    ) : (
                        <p className="mt-4 text-sm leading-relaxed text-muted-foreground">
                            {t('show.no_pending', {
                                defaultValue: 'Bekleyen geçiş yok.',
                            })}
                        </p>
                    )}
                </SectionCard>

                <SectionCard
                    title={t('show.actions_title', {
                        defaultValue: 'Abonelik işlemleri',
                    })}
                    description={t('show.actions_desc', {
                        defaultValue:
                            'Her işlem gerekçe ister ve denetim kaydına yazılır. İşletme açık/kapalı durumu değişmez.',
                    })}
                >
                    <div className="grid gap-3 lg:grid-cols-2">
                        <AssignForm tenantId={business.id} />
                        <ChangeForm tenantId={business.id} />
                        <ExtendForm tenantId={business.id} />
                        <RenewAdminForm tenantId={business.id} />
                        <ScheduleCancelAdminForm tenantId={business.id} />
                        <CancelPendingAdminForm tenantId={business.id} />
                        {subscription.legacy ? (
                            <MigrateLegacyForm tenantId={business.id} />
                        ) : null}
                    </div>
                    {!subscription.legacy ? (
                        <p className="mv-field-hint mt-4">
                            {t('show.legacy_only_note', {
                                defaultValue:
                                    'Korunan kullanımda olmayan işletmelerde geçiş formu gösterilmez.',
                            })}
                        </p>
                    ) : null}
                </SectionCard>

                <SectionCard
                    title={t('show.history_title', {
                        defaultValue: 'İşlem geçmişi',
                    })}
                    description={
                        history.length === 0
                            ? t('show.history_empty', {
                                  defaultValue: 'Kayıtlı abonelik işlemi yok.',
                              })
                            : tChoice('show.history_count', history.length, {
                                  count: history.length,
                                  defaultValue: `Son ${history.length} kayıt.`,
                              })
                    }
                >
                    {history.length === 0 ? (
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            {t('show.history_none', {
                                defaultValue:
                                    'Bu işletme için denetim kaydı bulunamadı.',
                            })}
                        </p>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label={t('show.history_region', {
                                defaultValue:
                                    'Abonelik işlem geçmişi — yatay kaydırılabilir',
                            })}
                            className="overflow-x-auto rounded-[12px] border border-border"
                        >
                            <table className="w-full min-w-[640px] border-collapse text-sm">
                                <caption className="sr-only">
                                    {t('show.history_caption', {
                                        defaultValue:
                                            'Abonelik denetim kayıtları',
                                    })}
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted">
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-left font-semibold"
                                        >
                                            {t('show.th_date', {
                                                defaultValue: 'Tarih',
                                            })}
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-left font-semibold"
                                        >
                                            {t('show.th_event', {
                                                defaultValue: 'Olay',
                                            })}
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-left font-semibold"
                                        >
                                            {t('show.th_actor', {
                                                defaultValue: 'Aktör',
                                            })}
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-left font-semibold"
                                        >
                                            {t('show.th_transition', {
                                                defaultValue: 'Geçiş',
                                            })}
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-left font-semibold"
                                        >
                                            {t('show.th_reason', {
                                                defaultValue: 'Gerekçe',
                                            })}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {history.map((row, index) => (
                                        <tr
                                            key={`${row.created_at ?? ''}-${row.event}-${index}`}
                                            className="border-t border-border"
                                        >
                                            <td className="mv-price px-3 py-2 whitespace-nowrap tabular-nums">
                                                {formatDate(
                                                    locale,
                                                    row.created_at,
                                                    DATETIME_OPTIONS,
                                                )}
                                            </td>
                                            <td className="px-3 py-2 font-medium">
                                                {row.event}
                                            </td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {row.actor}
                                            </td>
                                            <td className="px-3 py-2 break-all">
                                                {row.from_plan ?? '—'} →{' '}
                                                {row.to_plan ?? '—'}
                                            </td>
                                            <td className="max-w-[280px] px-3 py-2 leading-relaxed break-words text-muted-foreground">
                                                {row.reason &&
                                                row.reason.trim() !== ''
                                                    ? row.reason
                                                    : '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </SectionCard>

                <SectionCard
                    title={t('show.status_title', {
                        defaultValue: 'Durum',
                    })}
                    description={
                        business.is_active
                            ? t('show.status_active_desc', {
                                  defaultValue: 'Bu işletme şu anda aktif.',
                              })
                            : t('show.status_passive_desc', {
                                  defaultValue: 'Bu işletme şu anda pasif.',
                              })
                    }
                >
                    <div className="flex flex-wrap items-center gap-2.5">
                        {business.is_active ? (
                            <Badge>
                                {t('badges.active', {
                                    defaultValue: 'Aktif',
                                })}
                            </Badge>
                        ) : (
                            <Badge variant="secondary">
                                {t('badges.passive', {
                                    defaultValue: 'Pasif',
                                })}
                            </Badge>
                        )}
                    </div>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                        {business.is_active
                            ? t('show.status_active_body', {
                                  defaultValue:
                                      'Pasif yaptığınızda menü ve sayfalar yayından kalkar, işletme sahibinin yönetim paneline erişimi kapanır. İçerik silinmez; yeniden aktif ettiğinizde erişim açılır.',
                              })
                            : t('show.status_passive_body', {
                                  defaultValue:
                                      'Yeniden aktif ettiğinizde menü ve sayfalar yayınlanır, işletme sahibinin yönetim paneline erişimi açılır. Kayıtlı içerik korunur.',
                              })}
                    </p>
                    <div className="mt-4">
                        <Button
                            type="button"
                            variant={
                                business.is_active ? 'destructive' : 'default'
                            }
                            onClick={() => setConfirmOpen(true)}
                            disabled={processing}
                            className="min-h-[44px]"
                        >
                            {business.is_active
                                ? t('show.deactivate', {
                                      defaultValue: 'Pasif yap',
                                  })
                                : t('show.reactivate', {
                                      defaultValue: 'Yeniden aktif et',
                                  })}
                        </Button>
                    </div>
                </SectionCard>
            </div>

            <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {business.is_active
                                ? t('show.dialog_deactivate_title', {
                                      defaultValue: 'İşletmeyi pasif yap',
                                  })
                                : t('show.dialog_reactivate_title', {
                                      defaultValue:
                                          'İşletmeyi yeniden aktif et',
                                  })}
                        </DialogTitle>
                        <DialogDescription>
                            {business.is_active
                                ? t('show.dialog_deactivate_desc', {
                                      defaultValue:
                                          'Menü ve sayfalar yayından kalkacak, işletme sahibinin yönetim paneline erişimi kapanacak. İçerik silinmeyecek.',
                                  })
                                : t('show.dialog_reactivate_desc', {
                                      defaultValue:
                                          'Menü ve sayfalar yayınlanacak, işletme sahibinin yönetim paneline erişimi açılacak. Kayıtlı içerik korunacak.',
                                  })}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitStatus}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        {messages.length > 0 ? (
                            <FormErrorSummary messages={messages} />
                        ) : null}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConfirmOpen(false)}
                                disabled={processing}
                                className="min-h-[44px]"
                            >
                                {tUi('cancel', { defaultValue: 'Vazgeç' })}
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    business.is_active
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={processing}
                                className="min-h-[44px]"
                            >
                                {processing
                                    ? tUi('saving', {
                                          defaultValue: 'Kaydediliyor',
                                      })
                                    : business.is_active
                                      ? t('show.confirm_deactivate', {
                                            defaultValue:
                                                'Pasif yapmayı onayla',
                                        })
                                      : t('show.confirm_reactivate', {
                                            defaultValue: 'Aktif etmeyi onayla',
                                        })}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
