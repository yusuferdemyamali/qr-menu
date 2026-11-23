import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEventHandler, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import type { PlatformAdmin } from '@/types/platform';

type AdminLayoutProps = {
    admin: PlatformAdmin;
    children: ReactNode;
};

export default function AdminLayout({ admin, children }: AdminLayoutProps) {
    const { post, processing } = useForm({});
    const { url } = usePage();
    const isBusinesses =
        url === '/admin' || url.startsWith('/admin/isletmeler');

    const logout: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/cikis');
    };

    return (
        <div className="min-h-[100dvh] bg-background text-foreground">
            <header className="border-b border-border">
                <div className="mx-auto flex w-full max-w-3xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="min-w-0">
                        <p className="text-sm font-semibold tracking-tight break-words">
                            Platform Yönetimi
                        </p>
                        <p className="text-sm break-words text-muted-foreground">
                            {admin.email}
                        </p>
                    </div>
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
                <nav aria-label="Platform" className="border-t border-border">
                    <div className="mx-auto flex w-full max-w-3xl gap-1 px-4">
                        <Link
                            href="/admin"
                            aria-current={isBusinesses ? 'page' : undefined}
                            className={`inline-flex min-h-[44px] items-center rounded-sm px-2 text-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent ${
                                isBusinesses
                                    ? 'font-medium text-foreground'
                                    : 'text-muted-foreground'
                            }`}
                        >
                            İşletmeler
                        </Link>
                    </div>
                </nav>
            </header>
            <main className="mx-auto w-full max-w-3xl px-4 py-8 md:py-12">
                {children}
            </main>
        </div>
    );
}
