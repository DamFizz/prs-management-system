const KEY = 'prs.theme';

const read = () => {
    try {
        // White by default; dark only when someone picks it.
        return localStorage.getItem(KEY) === 'dark' ? 'dark' : 'light';
    } catch {
        return 'light';
    }
};

const apply = (choice) => {
    const dark = choice === 'dark';
    document.documentElement.classList.toggle('dark', dark);
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#000000' : '#f2f2f7');
};

/**
 * Light / dark / follow-the-phone theme switch, remembered on this device.
 */
export function registerTheme(Alpine) {
    apply(read());

    Alpine.data('themeToggle', () => ({
        choice: read(),

        get label() {
            return this.choice === 'dark' ? 'Dark theme (tap for white)' : 'White theme (tap for dark)';
        },

        cycle() {
            this.choice = this.choice === 'dark' ? 'light' : 'dark';
            try {
                localStorage.setItem(KEY, this.choice);
            } catch {
                /* not remembered in private mode */
            }
            apply(this.choice);
        },
    }));
}
