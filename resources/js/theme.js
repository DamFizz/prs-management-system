const KEY = 'prs.theme';
const media = window.matchMedia('(prefers-color-scheme: dark)');

const read = () => {
    try {
        return localStorage.getItem(KEY) || 'system';
    } catch {
        return 'system';
    }
};

const apply = (choice) => {
    const dark = choice === 'dark' || (choice === 'system' && media.matches);
    document.documentElement.classList.toggle('dark', dark);
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#130d1c' : '#35145C');
};

/**
 * Light / dark / follow-the-phone theme switch, remembered on this device.
 */
export function registerTheme(Alpine) {
    apply(read());
    media.addEventListener?.('change', () => read() === 'system' && apply('system'));

    Alpine.data('themeToggle', () => ({
        choice: read(),

        get label() {
            return { light: 'Light theme', dark: 'Dark theme', system: 'Same as device' }[this.choice];
        },

        cycle() {
            this.choice = { light: 'dark', dark: 'system', system: 'light' }[this.choice];
            try {
                localStorage.setItem(KEY, this.choice);
            } catch {
                /* not remembered in private mode */
            }
            apply(this.choice);
        },
    }));
}
