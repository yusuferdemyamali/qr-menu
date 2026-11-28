import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';

export function PageHeader({
    eyebrow,
    title,
    description,
    actions,
}: {
    eyebrow: string;
    title: string;
    description?: string;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="max-w-[62ch] min-w-0">
                <p className="mv-eyebrow">{eyebrow}</p>
                <h1 className="mt-1.5 font-brand-display text-3xl font-extrabold tracking-tight text-balance sm:text-4xl">
                    {title}
                </h1>
                {description ? (
                    <p className="mt-2 text-[15px] leading-relaxed text-muted-foreground">
                        {description}
                    </p>
                ) : null}
            </div>
            {actions ? (
                <div className="flex flex-wrap items-center gap-2.5">
                    {actions}
                </div>
            ) : null}
        </div>
    );
}

export function SectionCard({
    title,
    description,
    actions,
    children,
    className,
    labelledBy,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
    labelledBy?: string;
}) {
    return (
        <section
            aria-labelledby={labelledBy}
            className={cn('mv-surface-card p-5 sm:p-6', className)}
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="font-brand-display text-lg font-bold tracking-tight">
                        {title}
                    </h2>
                    {description ? (
                        <p className="mt-1 max-w-[62ch] text-sm leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    ) : null}
                </div>
                {actions ? (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                ) : null}
            </div>
            <div className="mt-4">{children}</div>
        </section>
    );
}

export function EmptyState({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children?: ReactNode;
}) {
    return (
        <div className="rounded-[12px] border border-dashed border-border bg-background px-5 py-10 text-center">
            <p className="font-brand-display text-[15px] font-bold">{title}</p>
            {description ? (
                <p className="mx-auto mt-1.5 max-w-[52ch] text-sm leading-relaxed text-muted-foreground">
                    {description}
                </p>
            ) : null}
            {children ? (
                <div className="mt-4 flex flex-wrap items-center justify-center gap-2.5">
                    {children}
                </div>
            ) : null}
        </div>
    );
}

export function StatusNote({ children }: { children: ReactNode }) {
    return (
        <p
            role="status"
            className="mv-status-success mt-5 inline-flex items-center gap-2 rounded-[12px] px-3.5 py-2.5 text-sm font-medium"
        >
            <span
                aria-hidden="true"
                className="size-2 rounded-full bg-current"
            />
            {children}
        </p>
    );
}
