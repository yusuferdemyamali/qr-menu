import { useForm } from '@inertiajs/react';
import type { FormEventHandler, ReactNode } from 'react';

import { Button } from '@/components/ui/button';

type ManagementLayoutProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    children: ReactNode;
};

export default function ManagementLayout({
    tenant,
    owner,
    children,
}: ManagementLayoutProps) {
    const { post, processing } = useForm({});

    const logout: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/cikis');
    };

    return (
        <div className="min-h-[100dvh] bg-background text-foreground">
            <header className="border-b border-border">
                <div className="mx-auto flex w-full max-w-3xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="min-w-0">
                        <p className="text-sm font-semibold tracking-tight break-words">
                            {tenant.name}
                        </p>
                        <p className="text-sm break-words text-muted-foreground">
                            {tenant.slug}
                        </p>
                    </div>
                    <div className="flex items-center gap-3">
                        <span className="hidden text-sm text-muted-foreground sm:inline">
                            {owner.email}
                        </span>
                        <form onSubmit={logout}>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                            >
                                {processing ? 'Çıkış yapılıyor' : 'Çıkış yap'}
                            </Button>
                        </form>
                    </div>
                </div>
            </header>
            <main className="mx-auto w-full max-w-3xl px-4 py-8 md:py-12">
                {children}
            </main>
        </div>
    );
}
