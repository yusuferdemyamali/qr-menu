import { Head } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

export default function Welcome() {
    return (
        <>
            <Head title="QR Menü - Kafe ve restoranlar için sade başlangıç">
                <meta
                    name="description"
                    content="Kafe ve restoranlar için sade QR menü altyapısı. Bu sayfa kurulum durumunu gösterir."
                />
            </Head>
            <div
                id="top"
                className="min-h-[100dvh] bg-background text-foreground"
            >
                <a
                    href="#icerik"
                    className="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:text-primary-foreground"
                >
                    İçeriğe atla
                </a>
                <header className="mx-auto flex h-16 w-full max-w-3xl items-center justify-between px-4">
                    <a
                        href="#top"
                        className="inline-flex min-h-[44px] items-center rounded-sm text-sm font-semibold tracking-tight focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        QR Menü
                    </a>
                    <nav aria-label="Sayfa içi">
                        <a
                            href="#durum"
                            className="inline-flex min-h-[44px] items-center rounded-sm px-1 text-sm text-muted-foreground underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Durum
                        </a>
                    </nav>
                </header>
                <main id="icerik" className="mx-auto w-full max-w-3xl px-4">
                    <section
                        aria-labelledby="hero-baslik"
                        className="pt-16 pb-12 md:pt-20"
                    >
                        <h1
                            id="hero-baslik"
                            className="max-w-xl text-4xl leading-[1.1] font-semibold tracking-tight md:text-5xl"
                        >
                            Kafe ve restoranlar için sade QR menü temeli
                        </h1>
                        <p className="mt-4 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                            QR Menü'nün başlangıç ekranındasınız. Bu sürümde
                            kayıt ve yönetim ekranları henüz kullanıma açık
                            değil.
                        </p>
                        <div className="mt-6">
                            <Button asChild size="lg">
                                <a href="#nedir">Temel bilgiyi gör</a>
                            </Button>
                        </div>
                    </section>
                    <section
                        id="nedir"
                        aria-labelledby="nedir-baslik"
                        className="scroll-mt-16 border-t border-border py-16"
                    >
                        <h2
                            id="nedir-baslik"
                            className="text-2xl font-semibold tracking-tight"
                        >
                            Başlangıç durumu
                        </h2>
                        <p className="mt-3 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                            Temel uygulama, veritabanı ve sayfa iskeleti hazır.
                            Bu erken sürümde içerik yönetimi henüz açık değil.
                        </p>
                    </section>
                </main>
                <footer
                    id="durum"
                    className="mx-auto w-full max-w-3xl scroll-mt-16 border-t border-border px-4 py-8"
                >
                    <p className="max-w-[65ch] text-sm leading-relaxed text-muted-foreground">
                        Bu sayfa bilgilendirme amaçlıdır.
                    </p>
                    <div className="mt-4 flex items-center justify-between gap-4">
                        <span className="text-sm text-muted-foreground">
                            © 2026 QR Menü
                        </span>
                        <a
                            href="#top"
                            className="inline-flex min-h-[44px] items-center rounded-sm px-1 text-sm text-muted-foreground underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Başa dön
                        </a>
                    </div>
                </footer>
            </div>
        </>
    );
}
