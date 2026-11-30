import { post } from './http';

/**
 * Drag-and-drop (desktop) and up/down buttons (phone) for reordering one day's activities.
 */
export function registerTentative(Alpine) {
    Alpine.data('dayOrder', (url) => ({
        saving: false,
        saved: false,
        error: '',

        ids() {
            return [...this.$refs.list.querySelectorAll('[data-activity-id]')].map((el) => Number(el.dataset.activityId));
        },

        move(el, direction) {
            const item = el.closest('[data-activity-id]');
            const sibling = direction < 0 ? item.previousElementSibling : item.nextElementSibling;
            if (!sibling) return;
            direction < 0 ? sibling.before(item) : sibling.after(item);
            this.save();
        },

        async save() {
            this.saving = true;
            this.error = '';
            try {
                await post(url, { order: this.ids() });
                this.saved = true;
                setTimeout(() => (this.saved = false), 1500);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.saving = false;
            }
        },
    }));
}
