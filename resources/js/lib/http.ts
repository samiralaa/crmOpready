/**
 * JSON requests outside Inertia (imports, notifications), with Laravel's
 * CSRF protection: the XSRF-TOKEN cookie goes back as a header.
 */
export async function postJson<T>(url: string, body: unknown): Promise<T> {
    const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        const data = (await response.json().catch(() => ({}))) as { message?: string };
        throw new Error(data.message || `HTTP ${response.status}`);
    }

    return (await response.json()) as T;
}
