/**
 * PRS's own "are you sure?" dialog, in place of the browser's grey confirm() box.
 *
 *   <form data-confirm="Delete this announcement?" ...>        asks before the form is sent
 *   <button data-confirm="Approve this payment?" ...>          asks before this button submits
 *   await window.prsConfirm('Clock out now?', { ok: 'Clock out' })   from scripts
 *
 * The first sentence is the title, the rest the explanation. Risky actions (delete, remove,
 * disconnect, end, clear, turn off) get a red button and the focus starts on Cancel.
 */
const RISKY = /\b(delete|remove|disconnect|end the|clear|turn off|erase|permanent)/i;

const OK_LABELS = [
    [/^delete\b/i, 'Delete'], [/^remove\b/i, 'Remove'], [/^disconnect\b/i, 'Disconnect'], [/^turn off\b/i, 'Turn off'],
    [/^end\b/i, 'End it'], [/^clear\b/i, 'Clear'], [/^approve\b/i, 'Approve'], [/^send\b/i, 'Send'], [/^generate\b/i, 'Generate'],
    [/^make a new link\b/i, 'Make new link'], [/^put this role back\b/i, 'Reset'], [/^clock out\b/i, 'Clock out'],
    [/^replace\b/i, 'Replace'], [/^suspend\b/i, 'Suspend'], [/^activate\b/i, 'Activate'], [/^reactivate\b/i, 'Reactivate'],
];

let dialog = null;

function build() {
    const root = document.createElement('div');
    root.className = 'prs-dialog';
    root.hidden = true;
    root.innerHTML = `
        <div class="prs-dialog-dim" data-cancel></div>
        <div class="prs-dialog-panel" role="alertdialog" aria-modal="true" aria-labelledby="prs-dialog-title" aria-describedby="prs-dialog-body">
            <p class="prs-dialog-title" id="prs-dialog-title"></p>
            <p class="prs-dialog-body" id="prs-dialog-body"></p>
            <div class="prs-dialog-actions">
                <button type="button" class="btn-secondary" data-cancel>Cancel</button>
                <button type="button" class="btn-primary" data-ok>Continue</button>
            </div>
        </div>`;
    document.body.appendChild(root);

    return {
        root,
        title: root.querySelector('.prs-dialog-title'),
        body: root.querySelector('.prs-dialog-body'),
        ok: root.querySelector('[data-ok]'),
        cancel: root.querySelector('button[data-cancel]'),
    };
}

function split(message) {
    const text = String(message).trim();
    const cut = text.search(/[?.!](\s|$)/);
    if (cut === -1 || cut === text.length - 1) {
        return [text, ''];
    }

    return [text.slice(0, cut + 1), text.slice(cut + 1).trim()];
}

function okLabel(title) {
    const found = OK_LABELS.find(([re]) => re.test(title));

    return found ? found[1] : 'Continue';
}

export function prsConfirm(message, options = {}) {
    dialog ??= build();
    const [title, body] = split(message);
    const risky = options.tone ? options.tone === 'danger' : RISKY.test(message);
    const { root } = dialog;

    dialog.title.textContent = title;
    dialog.body.textContent = body;
    dialog.body.hidden = body === '';
    dialog.ok.textContent = options.ok || okLabel(title);
    dialog.ok.className = risky ? 'btn-danger-solid' : 'btn-primary';

    const opener = document.activeElement;
    root.hidden = false;
    requestAnimationFrame(() => root.classList.add('is-open'));
    (risky ? dialog.cancel : dialog.ok).focus();

    return new Promise((resolve) => {
        const close = (answer) => {
            root.classList.remove('is-open');
            root.removeEventListener('click', onClick);
            document.removeEventListener('keydown', onKey, true);
            setTimeout(() => {
                root.hidden = true;
            }, 160);
            opener?.focus?.({ preventScroll: true });
            resolve(answer);
        };
        const onClick = (e) => {
            if (e.target.closest('[data-ok]')) close(true);
            else if (e.target.closest('[data-cancel]')) close(false);
        };
        const onKey = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                close(false);
            } else if (e.key === 'Tab') {
                // Keep the keyboard inside the dialog.
                const [first, last] = [dialog.cancel, dialog.ok];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        };
        root.addEventListener('click', onClick);
        document.addEventListener('keydown', onKey, true);
    });
}

export function registerConfirm() {
    window.prsConfirm = prsConfirm;

    // Forms (or the button that sends them) marked data-confirm ask first. Runs before anything
    // else listening, so nothing starts until the answer is yes.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        const submitter = event.submitter;
        const message = submitter?.dataset.confirm || form?.dataset?.confirm;
        if (!message) {
            return;
        }
        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        prsConfirm(message).then((yes) => {
            if (yes) {
                form.dataset.confirmed = '1';
                form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            }
        });
    }, true);

    // Links marked data-confirm (rare): follow only after a yes.
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[data-confirm]');
        if (!link || link.dataset.confirmed === '1') {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        prsConfirm(link.dataset.confirm).then((yes) => {
            if (yes) {
                link.dataset.confirmed = '1';
                link.click();
                delete link.dataset.confirmed;
            }
        });
    }, true);
}
