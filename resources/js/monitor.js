import { request } from './http';

/**
 * Live attendance board for teachers/MT. Refreshes every 15 s; each refresh also makes the server
 * re-check absence thresholds, so suspected ponteng is detected even if phones are asleep.
 */
export function registerMonitor(Alpine) {
    Alpine.data('liveMonitor', (url) => ({
        data: null,
        error: '',
        filter: 'all',
        timer: null,

        init() {
            this.load();
            this.timer = setInterval(() => {
                if (document.visibilityState === 'visible') this.load();
            }, 15000);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') this.load();
            });
        },

        async load() {
            try {
                this.data = await request(url);
                this.error = '';
                window.dispatchEvent(new CustomEvent('prs:monitor', { detail: this.data }));
                if (!this.data.session) clearInterval(this.timer);
            } catch (e) {
                this.error = e.message;
            }
        },

        get rows() {
            if (!this.data?.records) return [];
            const groups = {
                present: ['present', 'returned'],
                away: ['outside', 'temporary_absence'],
                ponteng: ['suspected_ponteng'],
                signal: ['signal_lost'],
                out: ['clocked_out'],
            };
            return this.filter === 'all' ? this.data.records : this.data.records.filter((r) => groups[this.filter]?.includes(r.state));
        },
    }));
}
