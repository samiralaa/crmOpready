import { usePage } from '@inertiajs/vue3';

import type { SharedProps } from '@/types';

/**
 * Translate a UI string from lang/{locale}.json (shared by the server).
 * Placeholders use Laravel's :name syntax.
 */
export function useT() {
    const page = usePage<SharedProps>();

    return (key: string, params: Record<string, string | number> = {}): string => {
        const text = page.props.translations?.[key] ?? key;

        // Replace whole placeholder names only (":to" must not eat ":total").
        return text.replace(/:([a-z_]+)/gi, (match, name: string) => (name in params ? String(params[name]) : match));
    };
}
