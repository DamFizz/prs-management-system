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
/**
 * How far a point is outside a drawn hall outline ([[lat, lng], ...]) in metres; 0 when inside.
 * Same maths as Geo::outside() on the server.
 */
export function outsideOutline(polygon, lat, lng) {
    if (!Array.isArray(polygon) || polygon.length < 3) return Infinity;
    const mLat = 111320;
    const mLng = 111320 * Math.cos((lat * Math.PI) / 180);
    const pts = polygon.map(([pLat, pLng]) => [(pLng - lng) * mLng, (pLat - lat) * mLat]);
    let inside = false;
    for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) {
        const [xi, yi] = pts[i];
        const [xj, yj] = pts[j];
        if (yi > 0 !== yj > 0 && 0 < ((xj - xi) * (0 - yi)) / (yj - yi || 1e-12) + xi) inside = !inside;
    }
    if (inside) return 0;
    let best = Infinity;
    for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) {
        const [ax, ay] = pts[j];
        const [bx, by] = pts[i];
        const dx = bx - ax;
        const dy = by - ay;
        const len = dx * dx + dy * dy;
        const t = len > 0 ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / len)) : 0;
        best = Math.min(best, Math.hypot(ax + t * dx, ay + t * dy));
    }
    return best;
}

export function distance(lat1, lng1, lat2, lng2) {
    const R = 6371000;
    const toRad = (d) => (d * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(a)));
}
