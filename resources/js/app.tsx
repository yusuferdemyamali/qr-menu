import { createInertiaApp, usePage } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { useEffect } from 'react';
import type { AppLocale } from '@/types/i18n';

const appName = import.meta.env.VITE_APP_NAME || 'QR Menü';

/**
 * Paylaşımlı `locale` prop'unu `<html lang>` ile eşler (Faz 11 bridge).
 * Başlık davranışı değişmez; tam yeniden-render hilesi YOK.
 */
function HtmlLangSync() {
    const { props } = usePage();
    const locale = (props as unknown as { locale?: unknown }).locale;
    const lang: AppLocale = locale === 'tr' ? 'tr' : 'en';

    useEffect(() => {
        document.documentElement.setAttribute('lang', lang);
    }, [lang]);

    return null;
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: () => null,
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                <HtmlLangSync />
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
