import type { Auth } from '@/types/auth';
import type { AppLocale, AvailableLocales, TranslationMap } from '@/types/i18n';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            /** Faz 11: backend bandı ekleyene dek opsiyonel. */
            locale?: AppLocale;
            availableLocales?: AvailableLocales;
            translations?: TranslationMap;
            [key: string]: unknown;
        };
    }
}
