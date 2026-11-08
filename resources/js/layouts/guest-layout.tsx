import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

import FormErrorSummary from '@/components/form-error-summary';

type GuestLayoutProps = {
    title: string;
    description?: string;
    children: ReactNode;
};

export default function GuestLayout({
    title,
    description,
    children,
}: GuestLayoutProps) {
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {});

    return (
        <div className="min-h-[100dvh] bg-background text-foreground">
            <header className="mx-auto flex h-16 w-full max-w-3xl items-center px-4">
                <span className="text-sm font-semibold tracking-tight">
                    QR Menü
                </span>
            </header>
            <main className="mx-auto w-full max-w-md px-4 pt-8 pb-16 md:pt-12">
                <h1 className="text-3xl font-semibold tracking-tight">
                    {title}
                </h1>
                {description ? (
                    <p className="mt-2 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                        {description}
                    </p>
                ) : null}
                <div className="mt-6">
                    <FormErrorSummary messages={messages} />
                </div>
                <div className="mt-6">{children}</div>
            </main>
        </div>
    );
}
