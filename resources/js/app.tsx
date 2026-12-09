import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { useEffect } from 'react';

const appName = import.meta.env.VITE_APP_NAME || 'QR Menü';

/**
 * Paylaşımlı `locale` prop'unu `<html lang>` ile eşler (Faz 11 bridge).
 * Başlık davranışı değişmez; tam yeniden-render hilesi YOK.
 *
 * NOT: `withApp` Inertia provider'ının DIŞINDA çalışır, bu yüzden burada
 * `usePage()` çağrılamaz (tüm React ağacını patlatır). Onun yerine
 * sunucunun bastığı `<html lang>` + Inertia `navigate` olayı kullanılır.
 */
function HtmlLangSync() {
    useEffect(() => {
        const apply = (locale: unknown) => {
            document.documentElement.setAttribute(
                'lang',
                locale === 'tr' ? 'tr' : 'en',
            );
        };

        apply(document.documentElement.getAttribute('lang'));

        return router.on('navigate', (event) => {
            const page = (
                event.detail as unknown as {
                    page?: { props?: { locale?: unknown } };
                }
            )?.page;
            apply(page?.props?.locale);
        });
    }, []);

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
