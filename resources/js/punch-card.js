import { post, request, distance, outsideOutline, HttpError } from './http';

const QUEUE_KEY = 'prs.pending-readings';
const MAX_QUEUE = 60;

const readQueue = () => {
    try {
        return JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]');
    } catch {
        return [];
    }
};

const writeQueue = (items) => {
    try {
        localStorage.setItem(QUEUE_KEY, JSON.stringify(items.slice(-MAX_QUEUE)));
    } catch {
        /* storage unavailable (private mode) — readings are then only sent live */
    }
};

/**
 * Punch card for facilitators: GPS clock in/out and location heartbeats while clocked in.
 *
 * Browsers only provide GPS while this page is open and the screen is on, so the page keeps the
 * screen awake (optional), re-checks the moment it becomes visible again, and queues readings
 * taken while offline. GPS itself needs no Wi-Fi; internet is only needed to send the readings.
 */
export function registerPunchCard(Alpine) {
    Alpine.data('punchCard', (initial, urls) => ({
        status: initial,
        busy: false,
        error: '',
        message: '',
        permission: 'unknown',
        fix: null,
        selfie: null,
        recent: [],
        locating: false,
        watchId: null,
        heartbeatTimer: null,
        statusTimer: null,
        wakeLock: null,
        keepAwake: false,
        online: navigator.onLine,
        queued: readQueue().length,
        lastSync: null,
        geoSupported: 'geolocation' in navigator,
        isIOS: /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1),

        get session() {
            return this.status.session;
        },
        get record() {
            return this.status.record;
        },
        get tracking() {
            return !!(this.record && this.record.open && this.session);
        },
        get distanceToHall() {
            if (!this.fix || !this.session) return null;
            // Drawn hall outline: metres outside it (0 inside). Circle: metres from the centre.
            if (this.session.boundary) return Math.round(outsideOutline(this.session.boundary, this.fix.latitude, this.fix.longitude));
            return Math.round(distance(this.fix.latitude, this.fix.longitude, this.session.latitude, this.session.longitude));
        },
        get insideNow() {
            return this.distanceToHall !== null && this.distanceToHall <= this.session.radius + 20;
        },
        // The selfie comes first; until then the clock-in button is dimmed.
        get waiting() {
            return !!urls.requireSelfie && !this.selfie;
        },
        get accuracyOk() {
            return this.fix && this.session && this.fix.accuracy <= this.session.max_accuracy;
        },

        init() {
            this.watchPermission();
            if (this.tracking) this.startTracking();

            this.statusTimer = setInterval(() => this.refreshStatus(), 30000);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState !== 'visible') return;
                this.refreshStatus();
                if (this.tracking) {
                    this.acquireWakeLock();
                    this.heartbeat();
                }
            });
            window.addEventListener('online', () => {
                this.online = true;
                if (this.tracking) this.heartbeat();
            });
            window.addEventListener('offline', () => (this.online = false));
        },

        async watchPermission() {
            if (!navigator.permissions?.query) return;
            try {
                const result = await navigator.permissions.query({ name: 'geolocation' });
                this.permission = result.state;
                result.onchange = () => {
                    this.permission = result.state;
                    if (result.state === 'denied' && this.tracking) {
                        this.sendPing({ permissionDenied: true });
                    }
                };
            } catch {
                /* Safari without Permissions API support */
            }
        },

        /**
         * Waits for a GPS fix at least as precise as `target`, or returns the best one after `timeout`.
         */
        getFix(target = 50, timeout = 20000) {
            return new Promise((resolve, reject) => {
                if (!this.geoSupported) {
                    reject(new Error('This browser cannot access GPS. Use Chrome or Safari on your phone.'));
                    return;
                }
                this.locating = true;
                let best = null;
                let done = false;
                let settle = null;
                const finish = (fn, value) => {
                    if (done) return;
                    done = true;
                    navigator.geolocation.clearWatch(id);
                    clearTimeout(timer);
                    clearTimeout(settle);
                    this.locating = false;
                    fn(value);
                };
                const id = navigator.geolocation.watchPosition(
                    (pos) => {
                        const fix = {
                            latitude: pos.coords.latitude,
                            longitude: pos.coords.longitude,
                            accuracy: pos.coords.accuracy,
                            recorded_at: pos.timestamp || Date.now(),
                        };
                        if (!best || fix.accuracy < best.accuracy) best = fix;
                        this.fix = best;
                        this.permission = 'granted';
                        if (fix.accuracy <= 15) {
                            finish(resolve, best);
                        } else if (fix.accuracy <= target && !settle) {
                            // Good enough — but the first fix is often rough, so give GPS a few
                            // more seconds to sharpen before sending the best reading.
                            settle = setTimeout(() => finish(resolve, best), 4000);
                        }
                    },
                    (err) => {
                        if (err.code === 1) {
                            this.permission = 'denied';
                            finish(reject, new Error(this.deniedMessage()));
                        } else if (!best && err.code !== 3) {
                            finish(reject, new Error(this.isIOS
                                ? 'Could not get your location. On iPhone: Settings → Privacy & Security → Location Services must be ON, and Safari Websites set to "While Using".'
                                : 'Could not get your location. Turn on GPS / Location and try again.'));
                        }
                    },
                    { enableHighAccuracy: true, maximumAge: 0, timeout },
                );
                const timer = setTimeout(() => {
                    if (best) finish(resolve, best);
                    else finish(reject, new Error('GPS took too long. Move near a window or outdoors and try again.'));
                }, timeout);
            });
        },

        deniedMessage() {
            return this.isIOS
                ? 'Location is blocked for this site. On iPhone: Settings → Privacy & Security → Location Services → Safari Websites → "While Using the App" and turn on Precise Location. Then in Safari tap "aA" → Website Settings → Location → Allow, and reload.'
                : 'Location is blocked for this site. Tap the lock icon next to the address → Permissions → Location → Allow, then reload.';
        },

        async clockIn() {
            await this.punch('in');
        },

        /** Front camera photo, shrunk on the phone to about 480 px so it uploads fast on mobile data. */
        async takeSelfie(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            try {
                const bitmap = await createImageBitmap(file);
                const scale = Math.min(1, 480 / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                this.selfie = canvas.toDataURL('image/jpeg', 0.72);
                this.error = '';
            } catch {
                this.error = 'Could not read that photo. Try again.';
            }
        },

        async clockOut() {
            if (!(await window.prsConfirm('Clock out now? You cannot clock in again for this session.', { ok: 'Clock out', tone: 'danger' }))) return;
            await this.punch('out');
        },

        async punch(action) {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            this.message = '';
            try {
                if (action === 'in' && urls.requireSelfie && !this.selfie) {
                    throw new Error('Take a selfie first, then clock in.');
                }
                const fix = await this.getFix(this.session.max_accuracy, 20000);
                const { challenge } = await post(urls.begin, { action });
                const data = await post(action === 'in' ? urls.clockIn : urls.clockOut, { challenge, ...fix, ...(action === 'in' && this.selfie ? { selfie: this.selfie } : {}) });
                if (action === 'in') this.selfie = null;
                this.status = data.status;
                this.message = data.message;
                if (action === 'in') {
                    writeQueue([]);
                    this.queued = 0;
                    this.startTracking();
                } else {
                    this.stopTracking();
                }
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        /**
         * The position to send: rough fixes (Wi-Fi / cell, often 100 m+ off) are dropped when good
         * GPS fixes exist, and the good ones from the last 45 s are blended, weighted by accuracy,
         * so one jumpy reading can't make someone look outside.
         */
        steadyFix() {
            const now = Date.now();
            this.recent = (this.recent ?? []).filter((f) => now - f.recorded_at < 90000);
            if (!this.recent.length) return null;
            const limit = Math.max(30, this.session?.max_accuracy ?? 50);
            const good = this.recent.filter((f) => f.accuracy <= limit && now - f.recorded_at < 45000);
            if (!good.length) return this.recent.reduce((a, b) => (b.accuracy < a.accuracy ? b : a));
            let w = 0, lat = 0, lng = 0;
            for (const f of good) {
                const k = 1 / (f.accuracy * f.accuracy);
                w += k;
                lat += f.latitude * k;
                lng += f.longitude * k;
            }
            return {
                latitude: lat / w,
                longitude: lng / w,
                accuracy: Math.max(3, Math.min(...good.map((f) => f.accuracy))),
                recorded_at: Math.max(...good.map((f) => f.recorded_at)),
            };
        },

        startTracking() {
            if (!this.geoSupported || this.watchId !== null) return;
            this.recent = [];
            this.watchId = navigator.geolocation.watchPosition(
                (pos) => {
                    this.recent.push({
                        latitude: pos.coords.latitude,
                        longitude: pos.coords.longitude,
                        accuracy: pos.coords.accuracy,
                        recorded_at: pos.timestamp || Date.now(),
                    });
                    this.fix = this.steadyFix();
                    this.permission = 'granted';
                },
                (err) => {
                    if (err.code === 1) {
                        this.permission = 'denied';
                        this.sendPing({ permissionDenied: true });
                    }
                },
                { enableHighAccuracy: true, maximumAge: 5000, timeout: 30000 },
            );
            const every = Math.max(20, this.session?.heartbeat ?? 60) * 1000;
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = setInterval(() => this.heartbeat(), every);
            setTimeout(() => this.heartbeat(), 4000);
            if (this.keepAwake) this.acquireWakeLock();
        },

        stopTracking() {
            if (this.watchId !== null) navigator.geolocation.clearWatch(this.watchId);
            this.watchId = null;
            clearInterval(this.heartbeatTimer);
            this.releaseWakeLock();
        },

        async heartbeat() {
            if (!this.tracking) return;
            const maxAge = Math.max(20, this.session.heartbeat) * 2000;
            if (!this.fix || Date.now() - this.fix.recorded_at > maxAge) {
                try {
                    await this.getFix(this.session.max_accuracy, 15000);
                } catch {
                    return;
                }
            }
            await this.sendPing({});
        },

        async sendPing({ rollCallId = null, permissionDenied = false }) {
            const queue = readQueue();
            const readings = [...queue.map((r) => ({ ...r, queued: true }))];
            if (this.fix && !permissionDenied) readings.push({ ...this.fix, queued: false });

            if (!navigator.onLine) {
                if (this.fix) writeQueue([...queue, this.fix]);
                this.queued = readQueue().length;
                return false;
            }

            try {
                const data = await post(urls.ping, {
                    readings,
                    roll_call_id: rollCallId,
                    permission_denied: permissionDenied,
                });
                writeQueue([]);
                this.queued = 0;
                this.status = data.status;
                this.lastSync = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                if (!data.tracking) this.stopTracking();
                return true;
            } catch (e) {
                if (e instanceof HttpError && e.network && this.fix) {
                    writeQueue([...queue, this.fix]);
                    this.queued = readQueue().length;
                } else if (!(e instanceof HttpError && e.network)) {
                    this.error = e.message;
                }
                return false;
            }
        },

        async confirmRollCall() {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            try {
                await this.getFix(this.session.max_accuracy, 15000);
                const ok = await this.sendPing({ rollCallId: this.status.roll_call.id });
                if (ok) this.message = 'Location confirmed. Thank you!';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async refreshStatus() {
            try {
                const wasTracking = this.tracking;
                this.status = await request(urls.status);
                if (this.tracking && !wasTracking) this.startTracking();
                if (!this.tracking && wasTracking) this.stopTracking();
            } catch {
                /* offline — try again on the next tick */
            }
        },

        async toggleKeepAwake() {
            this.keepAwake = !this.keepAwake;
            if (this.keepAwake) await this.acquireWakeLock();
            else this.releaseWakeLock();
        },

        async acquireWakeLock() {
            if (!this.keepAwake || !('wakeLock' in navigator) || document.visibilityState !== 'visible') return;
            try {
                this.wakeLock = await navigator.wakeLock.request('screen');
                this.wakeLock.addEventListener('release', () => (this.wakeLock = null));
            } catch {
                this.wakeLock = null;
            }
        },

        releaseWakeLock() {
            this.wakeLock?.release?.();
            this.wakeLock = null;
        },
    }));
}
