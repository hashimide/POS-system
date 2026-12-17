import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function useTranslations() {
    const { translations = {}, locale = 'en' } = usePage<SharedData>().props;

    function t(key: string, fallback?: string): string {
        return translations[key] ?? fallback ?? key;
    }

    return {
        t,
        locale,
        translations,
    };
}
