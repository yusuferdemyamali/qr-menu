export type PlatformAdmin = {
    name: string;
    email: string;
};

export type AdminBusinessSummary = {
    id: number;
    name: string;
    slug: string;
    created_at: string;
    is_active: boolean;
};

export type AdminBusinessDetail = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    created_at: string;
    is_active: boolean;
    public_url: string;
};

/**
 * Faz 10.4 admin abonelik sözleşmesi — `admin/businesses` sayfa prop'ları.
 * Backend tek kaynaktır; `null` = bilinmiyor, sahte değer üretilmez.
 */
export type AdminSubscriptionStatus =
    | 'no_subscription'
    | 'legacy'
    | 'active'
    | 'cancellation_scheduled'
    | 'expired';

export type AdminSubscriptionSummary = {
    plan: string | null;
    plan_slug: string | null;
    cycle: string | null;
    status: AdminSubscriptionStatus;
    ends_at: string | null;
    legacy: boolean;
    pending: {
        kind: string;
        target_plan_slug: string | null;
        effective_at: string | null;
    } | null;
};

export type AdminSubscriptionFilters = {
    plan: string;
    status: string;
    cycle: string;
    legacy: string;
};

export type AdminSubscriptionDetail = {
    status: AdminSubscriptionStatus;
    legacy: boolean;
    plan_slug: string | null;
    plan: string | null;
    cycle: string | null;
    starts_at: string | null;
    ends_at: string | null;
    canceled_at: string | null;
    last_plan_slug: string | null;
    pending: {
        kind: string;
        target_plan_slug: string;
        effective_at: string | null;
    } | null;
};

export type AdminSubscriptionHistoryRow = {
    event: string;
    actor: string;
    from_plan: string | null;
    to_plan: string | null;
    created_at: string | null;
    reason: string | null;
};

export const ADMIN_SUBSCRIPTION_STATUS_TR: Record<
    AdminSubscriptionStatus,
    string
> = {
    no_subscription: 'Abonelik yok',
    legacy: 'Mevcut kullanım korunuyor',
    active: 'Aktif',
    cancellation_scheduled: 'Dönem sonunda bitecek',
    expired: 'Süresi dolmuş',
};
