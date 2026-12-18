/**
 * Small things that make PRS feel quick and solid:
 *  - a thin plum bar along the top while the next page loads (Render can take a moment to wake up);
 *  - a submit button shows a spinner and can't be pressed twice.
 * Nothing here blocks the page: if a step fails, the page simply works as before.
 */
const BUSY_RESET_MS = 15000;

function progressBar() {
    const bar = document.createElement('div');
    bar.id = 'nav-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);

    let timer = null;
    const start = () => {
        // Only show it if the page is actually slow to arrive — a fast load stays clean.
        clearTimeout(timer);
        timer = setTimeout(() => bar.classList.add('is-loading'), 120);
    };
    const reset = () => {
        clearTimeout(timer);
        bar.classList.remove('is-loading');
    };

    return { start, reset };
}

function isPlainNavigation(event, link) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return false;
    }
    if (!link || link.target || link.hasAttribute('download') || link.origin !== location.origin) {
        return false;
    }
    // Same page, only the #part changes: nothing loads.
    return !(link.pathname === location.pathname && link.search === location.search && link.hash);
}

export function registerFeel() {
    const progress = progressBar();

    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href]');
        if (link && isPlainNavigation(event, link)) {
            progress.start();
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        // A form already on its way: ignore the second press.
        if (form.dataset.busy === '1') {
            event.preventDefault();
            return;
        }
        if (event.defaultPrevented || form.target || form.hasAttribute('data-no-busy')) {
            return;
        }

        const button = event.submitter || form.querySelector('button:not([type="button"]), input[type="submit"]');
        form.dataset.busy = '1';
        progress.start();

        // After the browser has read the form (so the button's own name/value is still sent).
        setTimeout(() => {
            if (button && !button.hasAttribute('formtarget')) {
                button.classList.add('is-busy');
                button.setAttribute('aria-busy', 'true');
            }
        }, 0);
        setTimeout(() => {
            delete form.dataset.busy;
            button?.classList.remove('is-busy');
            button?.removeAttribute('aria-busy');
            progress.reset();
        }, BUSY_RESET_MS);
    });

    // Coming back with the Back button shows the page from memory: clear any leftover state.
    window.addEventListener('pageshow', () => {
        progress.reset();
        document.querySelectorAll('form[data-busy]').forEach((f) => delete f.dataset.busy);
        document.querySelectorAll('.is-busy').forEach((b) => {
            b.classList.remove('is-busy');
            b.removeAttribute('aria-busy');
        });
    });
}
