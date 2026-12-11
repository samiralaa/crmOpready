/**
 * "منذ 5 دقائق" style relative time.
 */
export function timeAgo(value: string | null | undefined, locale: string): string {
    if (!value) {
        return '';
    }

    const seconds = Math.round((new Date(value).getTime() - Date.now()) / 1000);
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto', style: 'short' });

    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['year', 31536000],
        ['month', 2592000],
        ['week', 604800],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return format.format(Math.round(seconds / size), unit);
        }
    }

    return format.format(0, 'second');
}

export function fullDate(value: string | null | undefined, locale: string): string {
    return value ? new Date(value).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' }) : '';
}

/**
 * Two-letter initials for avatar circles.
 */
export function initials(name: string | null | undefined): string {
    if (!name) {
        return '؟';
    }

    // Skip the Arabic article so "مدير النظام" gives "من", not "ما".
    const parts = name
        .trim()
        .split(/\s+/)
        .map((part) => (part.startsWith('ال') && part.length > 2 ? part.slice(2) : part));

    return parts.length > 1 ? `${parts[0]!.charAt(0)}${parts[1]!.charAt(0)}` : (parts[0] ?? '').slice(0, 2);
}

/**
 * 12,500 style numbers in the current language (no decimals unless needed).
 */
export function money(value: unknown, locale: string, digits = 0): string {
    const number = Number(value ?? 0);

    return new Intl.NumberFormat(locale, { minimumFractionDigits: digits, maximumFractionDigits: Math.max(digits, 2) }).format(Number.isFinite(number) ? number : 0);
}
