import { useForm } from '@inertiajs/react';
import { useState, type FormEventHandler, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';

const PLAN_OPTIONS = [
    { slug: 'standard-monthly', label: 'Standart · Aylık' },
    { slug: 'standard-yearly', label: 'Standart · Yıllık' },
    { slug: 'plus-monthly', label: 'Plus · Aylık' },
    { slug: 'plus-yearly', label: 'Plus · Yıllık' },
    { slug: 'premium-monthly', label: 'Premium · Aylık' },
    { slug: 'premium-yearly', label: 'Premium · Yıllık' },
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
    return (
        <label htmlFor={id} className="flex min-w-0 flex-col gap-1.5 text-sm">
            <span className="font-medium">
                Gerekçe <span aria-hidden="true">·</span>{' '}
                <span className="font-normal text-muted-foreground">
                    zorunlu, en az 3 karakter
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
                placeholder="Örn. İşletme talebiyle paket düzeltme"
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
    return (
        <label htmlFor={id} className="flex min-w-0 flex-col gap-1.5 text-sm">
            <span className="font-medium">Paket</span>
            <select
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                required
                className="min-h-[44px] rounded-[12px] border border-input bg-card px-3 text-[15px]"
            >
                <option value="">Seçin</option>
                {PLAN_OPTIONS.map((opt) => (
                    <option key={opt.slug} value={opt.slug}>
                        {opt.label}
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
                setFormError('İşlem kaydedilemedi. Alanları kontrol edin.'),
        });
    };
    return (
        <ActionShell
            title="Paket ata"
            description="Yalnızca aboneliği olmayan işletmeye ilk paket tanımlanır."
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
                        {processing ? 'Kaydediliyor' : 'Paketi ata'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function ChangeForm({ tenantId }: { tenantId: number }) {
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
            title="Paketi değiştir"
            description="Aktif abonelik hemen yeni pakete geçer. Bekleyen değişiklik ya da planlı iptal varsa açık onay gerekir."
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
                    Bekleyen değişiklik ya da planlı iptal varsa açık onayla
                    değiştir
                </label>
                <FieldError message={errors.confirm_pending} />
                <div>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="min-h-[44px]"
                    >
                        {processing ? 'Kaydediliyor' : 'Paketi değiştir'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function ExtendForm({ tenantId }: { tenantId: number }) {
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
            title="Süreyi uzat"
            description="Bitiş tarihi en fazla 2 yıl ileriye alınabilir; mevcut bitişten sonra olmalı."
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <label
                    htmlFor={`uzat-ends-${tenantId}`}
                    className="flex min-w-0 flex-col gap-1.5 text-sm"
                >
                    <span className="font-medium">Yeni bitiş</span>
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
                        {processing ? 'Kaydediliyor' : 'Süreyi uzat'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function RenewAdminForm({ tenantId }: { tenantId: number }) {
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
            title="Aboneliği yenile"
            description="Aktif abonelik uzar; süresi dolmuşsa aynı paketle yeni dönem başlar."
        >
            <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
                <label
                    htmlFor={`yenile-cycle-${tenantId}`}
                    className="flex min-w-0 flex-col gap-1.5 text-sm"
                >
                    <span className="font-medium">
                        Periyot{' '}
                        <span className="font-normal text-muted-foreground">
                            (boş = aynı periyot)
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
                        <option value="">Aynı periyot</option>
                        <option value="monthly">Aylık</option>
                        <option value="yearly">Yıllık</option>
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
                        {processing ? 'Kaydediliyor' : 'Aboneliği yenile'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function ScheduleCancelAdminForm({ tenantId }: { tenantId: number }) {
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
            title="Dönem sonu iptali planla"
            description="İptal hemen uygulanmaz; mevcut dönem sonuna kadar kullanım sürer."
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
                        {processing ? 'Kaydediliyor' : 'İptali planla'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function CancelPendingAdminForm({ tenantId }: { tenantId: number }) {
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
            title="Bekleyen değişikliği iptal et"
            description="Dönem sonuna planlı geçiş kaldırılır; mevcut paket sürer."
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
                        {processing ? 'Kaydediliyor' : 'Bekleyeni iptal et'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}

export function MigrateLegacyForm({ tenantId }: { tenantId: number }) {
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
            title="Korunan kullanımdan aboneliğe geçir"
            description="Yalnızca korunan kullanım durumundaki işletmeler için yeni abonelik başlatır."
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
                        {processing ? 'Kaydediliyor' : 'Aboneliğe geçir'}
                    </Button>
                </div>
            </form>
        </ActionShell>
    );
}
