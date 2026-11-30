/**
 * Live notifications inside the app: every open page checks for new notifications every 20 s
 * (and right away when the phone comes back to the page). New ones pop up as a toast, the bell
 * count updates, and the phone vibrates — like a real app. When PRS is closed, phone push
 * notifications (service worker) take over.
 */
const EVERY_MS = 20000;
const DISMISS_KEY = 'prs.push-prompt-dismissed';

export function registerLive(Alpine) {
    Alpine.store('notif', { unread: 0 });

    Alpine.data('liveNotifications', (url, unread, now) => ({
        toasts: [],
        since: now,
        timer: null,
        seen: new Set(),

        init() {
            Alpine.store('notif').unread = unread;
            this.timer = setInterval(() => this.check(), EVERY_MS);
            document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && this.check());
            window.addEventListener('focus', () => this.check());
        },

        async check() {
            if (document.visibilityState !== 'visible' || !navigator.onLine) return;
            try {
                const res = await fetch(`${url}?since=${this.since}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!res.ok) return;
                const data = await res.json();
                Alpine.store('notif').unread = data.unread;
                this.since = data.now;
                const fresh = data.items.filter((n) => !this.seen.has(n.id)).reverse();
                fresh.forEach((n) => {
                    this.seen.add(n.id);
                    this.show(n);
                });
                if (fresh.length && 'vibrate' in navigator) navigator.vibrate?.([60, 40, 60]);
            } catch {
                /* offline for a moment: try again next round */
            }
        },

        show(n) {
            const toast = { ...n, key: n.id + Date.now() };
            this.toasts = [toast, ...this.toasts].slice(0, 3);
            setTimeout(() => this.close(toast.key), 7000);
        },

        close(key) {
            this.toasts = this.toasts.filter((t) => t.key !== key);
        },
    }));

    // A friendly nudge to turn on phone notifications, shown until it's on or dismissed.
    Alpine.data('pushPrompt', () => ({
        visible: false,

        init() {
            let dismissed = 0;
            try {
                dismissed = Number(localStorage.getItem(DISMISS_KEY) || 0);
            } catch {
                /* private mode */
            }
            if (Date.now() - dismissed < 7 * 864e5) return;
            // Wait for the pushToggle on this element to work out the phone's state.
            this.$watch('state', (s) => (this.visible = s === 'off' || s === 'ios-install'));
        },

        dismiss() {
            this.visible = false;
            try {
                localStorage.setItem(DISMISS_KEY, String(Date.now()));
            } catch {
                /* private mode */
            }
        },
    }));
}
