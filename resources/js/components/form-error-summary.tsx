import { useEffect, useRef } from 'react';

import AlertError from '@/components/alert-error';
import { useTranslation } from '@/lib/i18n/use-translation';

export default function FormErrorSummary({ messages }: { messages: string[] }) {
    const { t } = useTranslation('ui');
    const summaryRef = useRef<HTMLDivElement>(null);
    const signature = messages.join('|');

    useEffect(() => {
        if (signature) {
            summaryRef.current?.focus();
        }
    }, [signature]);

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            ref={summaryRef}
            tabIndex={-1}
            className="rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
        >
            <AlertError
                errors={messages}
                title={t('form_error_title', {
                    defaultValue: 'Formu gönderemedik.',
                })}
            />
        </div>
    );
}
