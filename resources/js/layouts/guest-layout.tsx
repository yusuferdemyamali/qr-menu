import { usePage } from '@inertiajs/react';
import { useEffect, useRef, type ReactNode } from 'react';

import AlertError from '@/components/alert-error';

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
    const signature = messages.join('|');
    const summaryRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (signature) {
            summaryRef.current?.focus();
        }
    }, [signature]);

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
                {messages.length > 0 ? (
                    <div
                        ref={summaryRef}
                        tabIndex={-1}
                        className="mt-6 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        <AlertError
                            errors={messages}
                            title="Formu gönderemedik."
                        />
                    </div>
                ) : null}
                <div className="mt-6">{children}</div>
            </main>
        </div>
    );
}
