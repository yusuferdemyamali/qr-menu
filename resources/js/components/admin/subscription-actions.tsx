import { useForm } from '@inertiajs/react';
import { useState, type FormEventHandler, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/i18n/use-translation';

const PLAN_OPTIONS = [
    {
        slug: 'standard-monthly',
        labelKey: 'plan_standard',
        cycleKey: 'monthly',
    },
    { slug: 'standard-yearly', labelKey: 'plan_standard', cycleKey: 'yearly' },
    { slug: 'plus-monthly', labelKey: 'plan_plus', cycleKey: 'monthly' },
    { slug: 'plus-yearly', labelKey: 'plan_plus', cycleKey: 'yearly' },
    { slug: 'premium-monthly', labelKey: 'plan_premium', cycleKey: 'monthly' },
    { slug: 'premium-yearly', labelKey: 'plan_premium', cycleKey: 'yearly' },
] as const;

function FieldError({ message }: { message?: string }) {
    if (message === undefined || message === '') {
        return null;
    }
    return (
        <p role="alert" className="text-sm leading-relaxed text-destructive">
            {message}
        </p>
    );
}

function ReasonInput({
    value,
    onChange,
    error,
    id,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    id: string;
}) {
    const { t } = useTranslation('admin');
    return (
        <label htmlFor={id} className="flex min-w-0 flex-col gap-1.5 text-sm">
            <span className="font-medium">
                {t('actions.reason', { defaultValue: 'Gerekçe' })}{' '}
                <span aria-hidden="true">·</span>{' '}
                <span className="font-normal text-muted-foreground">
                    {t('actions.reason_hint', {
                        defaultValue: 'zorunlu, en az 3 karakter',
                    })}
                </span>
            </span>
            <textarea
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                rows={2}
                maxLength={1000}
                required
                minLength={3}
                placeholder={t('actions.reason_placeholder', {
                    defaultValue: 'Örn. İşletme talebiyle paket düzeltme',
                })}
                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 py-2.5 text-[15px] leading-relaxed"
            />
            <FieldError message={error} />
        </label>
    );
}

function PlanSelect({
    value,
    onChange,
    error,
    id,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    id: string;
}) {
    const { t } = useTranslation('admin');
    return (
        <label htmlFor={id} className="flex min-w-0 flex-col gap-1.5 text-sm">
            <span className="font-medium">
                {t('actions.package', { defaultValue: 'Paket' })}
            </span>
            <select
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                required
                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
            >
                <option value="">
                    {t('actions.select', { defaultValue: 'Seçin' })}
                </option>
                {PLAN_OPTIONS.map((opt) => (
                    <option key={opt.slug} value={opt.slug}>
                        {t(opt.labelKey, { defaultValue: opt.slug })} ·{' '}
                        {t(opt.cycleKey, { defaultValue: opt.cycleKey })}
                    </option>
                ))}
            </select>
            <FieldError message={error} />
        </label>
    );
}

type ShellProps = {
    title: string;
    description: string;
    children: ReactNode;
};

function ActionShell({ title, description, children }: ShellProps) {
    return (
        <div className="rounded-[12px] border border-border bg-background px-4 py-4">
            <p className="text-[15px] font-bold">{title}</p>
            <p className="mt-0.5 text-[13px] leading-relaxed text-muted-foreground">
                {description}
            </p>
            <div className="mt-3 flex flex-col gap-3">{children}</div>
        </div>
    );
}

function useTenantAction(
    endpoint: string,
    tenantId: number,
    initial: Record<string, string | boolean>,
) {
    const form = useForm<Record<string, string | boolean | number>>({
        tenant_id: tenantId,
        ...initial,
    });
    return form;
}

export function AssignForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/ata',
        tenantId,
        { plan: '', reason: '' },
    );
    const [formError, setFormError] = useState<string | null>(null);
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        setFormError(null);
        post('/admin/abonelikler/ata', {
            preserveScroll: true,
            onError: () =>
                setFormError(
                    t('actions.form_error', {
                        defaultValue:
                            'İşlem kaydedilemedi. Alanları kontrol edin.',
                    }),
                ),
        });
    };
    return (
        <ActionShell
            title={t('actions.assign_title', {
                defaultValue: 'Paket ata',
            })}
            description={t('actions.assign_desc', {
                defaultValue:
                    'Yalnızca aboneliği olmayan işletmeye ilk paket tanımlanır.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <PlanSelect
                    id={`ata-plan-${tenantId}`}
                    value={String(data.plan ?? '')}
                    onChange={(value) => setData('plan', value)}
                    error={errors.plan}
                />
                <ReasonInput
                    id={`ata-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                {formError !== null ? <FieldError message={formError} /> : null}
                <div>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.assign', {
                                  defaultValue: 'Paketi ata',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function ChangeForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/degistir',
        tenantId,
        { plan: '', reason: '', confirm_pending: false as boolean },
    );
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/abonelikler/degistir', { preserveScroll: true });
    };
    return (
        <ActionShell
            title={t('actions.change_title', {
                defaultValue: 'Paketi değiştir',
            })}
            description={t('actions.change_desc', {
                defaultValue:
                    'Aktif abonelik hemen yeni pakete geçer. Bekleyen değişiklik ya da planlı iptal varsa açık onay gerekir.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <PlanSelect
                    id={`degistir-plan-${tenantId}`}
                    value={String(data.plan ?? '')}
                    onChange={(value) => setData('plan', value)}
                    error={errors.plan}
                />
                <ReasonInput
                    id={`degistir-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                <label className="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm leading-relaxed">
                    <input
                        type="checkbox"
                        checked={Boolean(data.confirm_pending)}
                        onChange={(event) =>
                            setData('confirm_pending', event.target.checked)
                        }
                        className="mt-1 size-4 shrink-0 accent-[#18251C]"
                    />
                    {t('actions.confirm_pending', {
                        defaultValue:
                            'Bekleyen değişiklik ya da planlı iptal varsa açık onayla değiştir',
                    })}
                </label>
                <FieldError message={errors.confirm_pending} />
                <div>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.change', {
                                  defaultValue: 'Paketi değiştir',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function ExtendForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/uzat',
        tenantId,
        { ends_at: '', reason: '' },
    );
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/abonelikler/uzat', { preserveScroll: true });
    };
    return (
        <ActionShell
            title={t('actions.extend_title', {
                defaultValue: 'Süreyi uzat',
            })}
            description={t('actions.extend_desc', {
                defaultValue:
                    'Bitiş tarihi en fazla 2 yıl ileriye alınabilir; mevcut bitişten sonra olmalı.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <label
                    htmlFor={`uzat-ends-${tenantId}`}
                    className="flex min-w-0 flex-col gap-1.5 text-sm"
                >
                    <span className="font-medium">
                        {t('actions.new_end', {
                            defaultValue: 'Yeni bitiş',
                        })}
                    </span>
                    <input
                        id={`uzat-ends-${tenantId}`}
                        type="datetime-local"
                        value={String(data.ends_at ?? '')}
                        onChange={(event) =>
                            setData('ends_at', event.target.value)
                        }
                        required
                        className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                    />
                    <FieldError message={errors.ends_at} />
                </label>
                <ReasonInput
                    id={`uzat-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                <div>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.extend', {
                                  defaultValue: 'Süreyi uzat',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function RenewAdminForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/yenile',
        tenantId,
        { cycle: '', reason: '' },
    );
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/abonelikler/yenile', { preserveScroll: true });
    };
    return (
        <ActionShell
            title={t('actions.renew_title', {
                defaultValue: 'Aboneliği yenile',
            })}
            description={t('actions.renew_desc', {
                defaultValue:
                    'Aktif abonelik uzar; süresi dolmuşsa aynı paketle yeni dönem başlar.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <label
                    htmlFor={`yenile-cycle-${tenantId}`}
                    className="flex min-w-0 flex-col gap-1.5 text-sm"
                >
                    <span className="font-medium">
                        {t('actions.cycle', { defaultValue: 'Periyot' })}{' '}
                        <span className="font-normal text-muted-foreground">
                            {t('actions.cycle_hint', {
                                defaultValue: '(boş = aynı periyot)',
                            })}
                        </span>
                    </span>
                    <select
                        id={`yenile-cycle-${tenantId}`}
                        value={String(data.cycle ?? '')}
                        onChange={(event) =>
                            setData('cycle', event.target.value)
                        }
                        className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
                    >
                        <option value="">
                            {t('actions.same_cycle', {
                                defaultValue: 'Aynı periyot',
                            })}
                        </option>
                        <option value="monthly">
                            {t('monthly', { defaultValue: 'Aylık' })}
                        </option>
                        <option value="yearly">
                            {t('yearly', { defaultValue: 'Yıllık' })}
                        </option>
                    </select>
                    <FieldError message={errors.cycle} />
                </label>
                <ReasonInput
                    id={`yenile-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.renew', {
                                  defaultValue: 'Aboneliği yenile',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function ScheduleCancelAdminForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/iptal-planla',
        tenantId,
        { reason: '' },
    );
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/abonelikler/iptal-planla', { preserveScroll: true });
    };
    return (
        <ActionShell
            title={t('actions.schedule_title', {
                defaultValue: 'Dönem sonu iptali planla',
            })}
            description={t('actions.schedule_desc', {
                defaultValue:
                    'İptal hemen uygulanmaz; mevcut dönem sonuna kadar kullanım sürer.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <ReasonInput
                    id={`iptal-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.schedule', {
                                  defaultValue: 'İptali planla',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function CancelPendingAdminForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/bekleyen-iptal',
        tenantId,
        { reason: '' },
    );
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/abonelikler/bekleyen-iptal', { preserveScroll: true });
    };
    return (
        <ActionShell
            title={t('actions.cancel_pending_title', {
                defaultValue: 'Bekleyen değişikliği iptal et',
            })}
            description={t('actions.cancel_pending_desc', {
                defaultValue:
                    'Dönem sonuna planlı geçiş kaldırılır; mevcut paket sürer.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <ReasonInput
                    id={`bekleyen-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.cancel_pending', {
                                  defaultValue: 'Bekleyeni iptal et',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function MigrateLegacyForm({ tenantId }: { tenantId: number }) {
    const { t } = useTranslation('admin');
    const { t: tUi } = useTranslation('ui');
    const { data, setData, post, processing, errors } = useTenantAction(
        '/admin/abonelikler/legacy-gecis',
        tenantId,
        { plan: '', reason: '' },
    );
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/abonelikler/legacy-gecis', { preserveScroll: true });
    };
    return (
        <ActionShell
            title={t('actions.migrate_title', {
                defaultValue: 'Korunan kullanımdan aboneliğe geçir',
            })}
            description={t('actions.migrate_desc', {
                defaultValue:
                    'Yalnızca korunan kullanım durumundaki işletmeler için yeni abonelik başlatır.',
            })}
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <PlanSelect
                    id={`gecis-plan-${tenantId}`}
                    value={String(data.plan ?? '')}
                    onChange={(value) => setData('plan', value)}
                    error={errors.plan}
                />
                <ReasonInput
                    id={`gecis-reason-${tenantId}`}
                    value={String(data.reason ?? '')}
                    onChange={(value) => setData('reason', value)}
                    error={errors.reason}
                />
                <div>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing
                            ? tUi('saving', {
                                  defaultValue: 'Kaydediliyor',
                              })
                            : t('actions.migrate', {
                                  defaultValue: 'Aboneliğe geçir',
                              })}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}
