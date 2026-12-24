import { request } from './http';

const GROUPS = {
    present: { title: 'Inside', states: ['present', 'returned'], ring: '#16a34a' },
    away: { title: 'Outside', states: ['outside', 'temporary_absence'], ring: '#f59e0b' },
    ponteng: { title: 'Suspected ponteng', states: ['suspected_ponteng'], ring: '#e5484d' },
    signal: { title: 'No signal', states: ['signal_lost'], ring: '#8b8799' },
    out: { title: 'Clocked out', states: ['clocked_out'], ring: '#c9c5d6' },
};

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

        // Tap a number to see who; tap it again for everyone.
        pick(key) {
            this.filter = this.filter === key ? 'all' : key;
        },

        get rows() {
            if (!this.data?.records) return [];
            return this.filter === 'all' ? this.data.records : this.data.records.filter((r) => GROUPS[this.filter]?.states.includes(r.state));
        },

        get heading() {
            return GROUPS[this.filter]?.title ?? 'Everyone who clocked in';
        },

        ring(r) {
            return Object.values(GROUPS).find((g) => g.states.includes(r.state))?.ring ?? '#8b8799';
        },

        // The one or two facts that matter for this person right now.
        line(r) {
            if (r.state === 'clocked_out') return `${r.clock_in} – ${r.clock_out ?? '—'}`;
            const facts = [];
            if (r.outside_min > 0) facts.push(`outside ${r.outside_text}`);
            if (r.state === 'signal_lost') facts.push(`last seen ${r.last_seen}`);
            else if (r.distance !== null && !['present', 'returned'].includes(r.state)) facts.push(`${r.distance} m away`);
            return facts.length ? facts.join(' · ') : `in since ${r.clock_in}`;
        },
    }));
}
