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
