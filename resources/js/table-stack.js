/**
 * On phones, a table that doesn't fit becomes a list of small cards (CSS: .table-stack), so no one
 * has to scroll sideways. Each cell gets its column name as a label; the first cell is the card
 * title and a last cell holding only buttons becomes the card's action row.
 *
 * Tables marked data-keep (e.g. a grid that must stay a grid) are left alone.
 */
const PHONE = window.matchMedia('(max-width: 767.98px)');

// Keep a cell's text, badges and notes together as one block next to its label.
function wrap(td) {
    if (td.querySelector(':scope > .cell-v')) {
        return;
    }

    const span = document.createElement('span');
    span.className = 'cell-v';
    while (td.firstChild) {
        span.appendChild(td.firstChild);
    }
    td.appendChild(span);
}

function label(table) {
    const heads = [...table.querySelectorAll('thead th')].map((th) => th.textContent.replace(/\s+/g, ' ').trim());

    table.querySelectorAll('tbody tr').forEach((tr) => {
        const cells = [...tr.children].filter((c) => c.tagName === 'TD');
        let col = 0;
        let titled = false;

        cells.forEach((td, i) => {
            const span = parseInt(td.getAttribute('colspan') || '1', 10);
            const head = heads[col] || '';
            col += span;

            if (span > 1 || td.dataset.role) {
                return;
            }

            const visibleOnPhone = !td.classList.contains('hidden');
            const onlyControls = td.querySelector('a, button, form, input, select') && td.textContent.trim().length < 40
                && ![...td.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 0);

            // A cell that is just a tick box (pick rows for bulk actions) sits in the card's corner.
            if (td.querySelector('input[type="checkbox"]') && td.textContent.trim() === '' && td.querySelectorAll('input, a, button').length === 1) {
                td.dataset.role = 'select';
            } else if (!titled && visibleOnPhone && !td.querySelector('input[type="checkbox"]') && i < cells.length - 1) {
                td.dataset.role = 'title';
                titled = true;
                wrap(td);
            } else if (i === cells.length - 1 && onlyControls) {
                td.dataset.role = 'actions';
            } else {
                if (head && !td.dataset.label) {
                    td.dataset.label = head;
                }
                wrap(td);
            }
        });
    });
}

function fit(table) {
    const box = table.closest(".table-wrap") || table.parentElement;

    if (!PHONE.matches) {
        table.classList.remove('table-stack');

        return;
    }

    if (table.classList.contains('table-stack')) {
        return;
    }

    if (table.scrollWidth > box.clientWidth + 2) {
        label(table);
        table.classList.add('table-stack');
    }
}

// Rows drawn later (live monitor, filters) get the same card treatment as soon as they appear.
const watched = new WeakSet();
function watch(table) {
    const body = table.tBodies[0];
    if (!body || watched.has(table)) {
        return;
    }
    watched.add(table);
    let queued = false;
    new MutationObserver(() => {
        if (queued) {
            return;
        }
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            if (table.classList.contains('table-stack')) {
                label(table);
            } else {
                fit(table);
            }
        });
    }).observe(body, { childList: true });
}

function run() {
    document.querySelectorAll('table.table:not([data-keep])').forEach((table) => {
        fit(table);
        watch(table);
    });
}

export function registerTableStack() {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }

    PHONE.addEventListener?.('change', run);
    window.addEventListener('prs:content', run); // pages that add rows later
}
