import { request } from './http';

const toUint8 = (base64) => {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
};

/**
 * "Turn on phone notifications" toggle. On iPhone this only works after PRS is added to the
 * Home Screen (iOS 16.4+); the component explains that instead of failing silently.
 */
export function registerPush(Alpine) {
    Alpine.data('pushToggle', (publicKey, urls) => ({
        state: 'checking',
        busy: false,
        error: '',

        async init() {
            const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
            const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);

            if (!publicKey) return (this.state = 'unconfigured');
            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !window.isSecureContext) {
                return (this.state = ios && !standalone ? 'ios-install' : 'unsupported');
            }
            if (Notification.permission === 'denied') return (this.state = 'denied');

            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();
            this.state = sub ? 'on' : 'off';
        },

        async enable() {
            this.busy = true;
            this.error = '';
            try {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    this.state = permission === 'denied' ? 'denied' : 'off';
                    return;
                }
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toUint8(publicKey) });
                await request(urls.store, { method: 'POST', body: sub.toJSON() });
                this.state = 'on';
            } catch (e) {
                this.error = e.message || 'Could not turn on notifications.';
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;
            try {
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.getSubscription();
                if (sub) {
                    await request(urls.destroy, { method: 'DELETE', body: { endpoint: sub.endpoint } });
                    await sub.unsubscribe();
                }
                this.state = 'off';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
    }));
}
