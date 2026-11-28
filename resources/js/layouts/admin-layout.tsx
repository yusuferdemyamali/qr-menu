import { Link, useForm, usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import type { FormEventHandler, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import type { PlatformAdmin } from '@/types/platform';
import { cn } from '@/lib/utils';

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
        <div className="mv-app min-h-[100dvh] bg-background text-foreground">
            <header className="border-b border-border bg-card">
                <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                    <span className="flex min-w-0 items-center gap-2.5">
                        <img
                            src="/logo/logo-wordmark.svg"
                            alt="menuvilla"
                            width={148}
                            height={34}
                            className="h-8 w-auto shrink-0"
                        />
                        <span className="rounded-[6px] bg-brand-forest px-1.5 py-0.5 text-[11px] font-bold tracking-wide text-brand-lime">
                            PLATFORM
                        </span>
                        <span className="hidden truncate text-xs text-muted-foreground sm:inline">
                            {admin.email}
                        </span>
                    </span>
                    <div className="ms-auto flex items-center gap-3">
                        <nav aria-label="Platform">
                            <Link
                                href="/admin"
                                aria-current={isBusinesses ? 'page' : undefined}
                                className={cn(
                                    'inline-flex min-h-[44px] items-center gap-2 rounded-[12px] px-3 text-sm font-medium underline-offset-4 transition-colors',
                                    isBusinesses
                                        ? 'bg-brand-forest font-semibold text-brand-lime'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <Building2
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                İşletmeler
                            </Link>
                        </nav>
                        <form onSubmit={logout}>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                                className="min-h-[40px]"
                            >
                                {processing ? 'Çıkış yapılıyor' : 'Çıkış yap'}
                            </Button>
                        </form>
                    </div>
                </div>
            </header>
            <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6 md:py-10">
                {children}
            </main>
            <footer className="border-t border-border">
                <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-4 text-[13px] text-muted-foreground sm:px-6">
                    <span>Platform yönetimi · menuvilla</span>
                    <span>
                        Tenant taklidi ve içerik düzenleme bu panelde yoktur.
                    </span>
                </div>
            </footer>
        </div>
    );
}
