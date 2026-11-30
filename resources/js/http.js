const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export class HttpError extends Error {
    constructor(message, status, network = false) {
        super(message);
        this.status = status;
        this.network = network;
    }
}

/**
 * JSON request to the Laravel backend (same-origin session cookie + CSRF), returning parsed JSON
 * or throwing an HttpError carrying the first validation message.
 */
export async function request(url, { method = 'GET', body = undefined } = {}) {
    let res;
    try {
        res = await fetch(url, {
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch (e) {
        throw new HttpError('No internet connection. Your data will be sent when you are back online.', 0, true);
    }

    if (res.status === 401 || res.status === 419) {
        window.location.reload();
        throw new HttpError('Your session expired. Reloading…', res.status);
    }

    const data = await res.json().catch(() => ({}));

    if (!res.ok) {
        const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        const fallback = res.status === 429 ? 'Too many attempts. Please wait a minute.' : 'Something went wrong. Please try again.';
        throw new HttpError(first || data.message || fallback, res.status);
    }

    return data;
}

export const post = (url, body) => request(url, { method: 'POST', body });

/** Distance in meters between two coordinates (same Haversine formula as the server). */
export function distance(lat1, lng1, lat2, lng2) {
    const R = 6371000;
    const toRad = (d) => (d * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(a)));
}
