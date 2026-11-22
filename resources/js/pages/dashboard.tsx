import { Head, Link } from '@inertiajs/react';

import ManagementLayout from '@/layouts/management-layout';

type DashboardProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
};

export default function Dashboard({ tenant, owner }: DashboardProps) {
    return (
        <ManagementLayout tenant={tenant} owner={owner}>
            <Head title="Genel Bakış" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Genel Bakış
            </h1>
            <p className="mt-2 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                İşletmenizin güncel bilgileri burada görünür.
            </p>

            <section
                aria-labelledby="isletme-baslik"
                className="mt-8 border-t border-border pt-6"
            >
                <h2
                    id="isletme-baslik"
                    className="text-lg font-semibold tracking-tight"
                >
                    İşletme
                </h2>
                <dl className="mt-3 flex flex-col gap-3">
                    <div>
                        <dt className="text-sm text-muted-foreground">Adı</dt>
                        <dd className="mt-0.5 text-base break-words">
                            {tenant.name}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            İnternet adresi
                        </dt>
                        <dd className="mt-0.5 text-base break-words">
                            {tenant.slug}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                aria-labelledby="menu-baslik"
                className="mt-8 border-t border-border pt-6"
            >
                <h2
                    id="menu-baslik"
                    className="text-lg font-semibold tracking-tight"
                >
                    Menü
                </h2>
                <div className="mt-3 flex flex-wrap gap-3">
                    <Link
                        href="/yonetim/menu"
                        className="inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent"
                    >
                        Menüyü yönet
                    </Link>
                    <Link
                        href="/yonetim/qr-kod"
                        className="inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent"
                    >
                        QR kodu indir
                    </Link>
                    <a
                        href="/"
                        className="inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent"
                    >
                        Yayınlanan menüyü gör
                    </a>
                    <Link
                        href="/yonetim/sayfalar"
                        className="inline-flex min-h-[44px] items-center rounded-md border border-input bg-background px-4 text-sm font-medium underline-offset-4 shadow-xs hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:bg-accent"
                    >
                        Sayfaları yönet
                    </Link>
                </div>
            </section>

            <section
                aria-labelledby="hesap-baslik"
                className="mt-8 border-t border-border pt-6"
            >
                <h2
                    id="hesap-baslik"
                    className="text-lg font-semibold tracking-tight"
                >
                    Hesap
                </h2>
                <dl className="mt-3 flex flex-col gap-3">
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Adınız
                        </dt>
                        <dd className="mt-0.5 text-base break-words">
                            {owner.name}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            E-posta
                        </dt>
                        <dd className="mt-0.5 text-base break-words">
                            {owner.email}
                        </dd>
                    </div>
                </dl>
            </section>
        </ManagementLayout>
    );
}
