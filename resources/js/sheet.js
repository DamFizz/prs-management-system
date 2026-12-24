/**
 * Dragging the "More" menu down with a finger. While the finger is down the menu is glued to it
 * and the dimming follows; on release it either closes or slides back. A quick flick closes it
 * too, however short. Dragging only starts when the list is already at its top, so scrolling
 * the menu never fights with closing it.
 */
const CLOSE_DISTANCE = 0.35; // of the menu's height
const FLICK = 0.5; // px per ms, measured over the last moves only
const SLOP = 6; // px before a touch counts as a drag

export function registerSheet(Alpine) {
    Alpine.data('dragSheet', () => ({
        from: null,
        dy: 0,
        moves: [],

        grab(e) {
            this.from = e.touches.length === 1 && this.$el.scrollTop <= 0 ? e.touches[0].clientY : null;
            this.dy = 0;
            this.moves = [];
        },

        drag(e) {
            if (this.from === null) return;
            const y = e.touches[0].clientY;
            const pulled = y - this.from - SLOP;
            // Going up: that is a scroll, let the browser have it.
            if (pulled <= 0 && this.dy === 0) {
                if (y < this.from - SLOP) this.from = null;
                return;
            }
            this.dy = Math.max(0, pulled);
            this.moves = [...this.moves, { y, t: e.timeStamp }].slice(-5);
            this.$el.style.transition = 'none';
            this.$el.style.transform = `translateY(${this.dy}px)`;
            const dim = this.$el.previousElementSibling;
            dim.style.transition = 'none';
            dim.style.opacity = String(1 - Math.min(1, this.dy / this.$el.offsetHeight));
        },

        letGo() {
            if (this.from === null && this.dy === 0) return;
            const first = this.moves[0];
            const last = this.moves.at(-1);
            const speed = first && last.t > first.t ? (last.y - first.y) / (last.t - first.t) : 0;
            const close = this.dy > 0 && speed > -0.1 && (this.dy > this.$el.offsetHeight * CLOSE_DISTANCE || speed > FLICK);

            const dim = this.$el.previousElementSibling;
            for (const el of [this.$el, dim]) el.style.transition = '';
            if (close) this.sheet = false;
            this.$el.style.transform = '';
            dim.style.opacity = '';
            this.from = null;
            this.dy = 0;
        },
    }));
}
