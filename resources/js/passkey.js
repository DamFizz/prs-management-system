import Webpass from '@laragear/webpass';

/** Remembered on this phone once fingerprint / Face ID works, so login can prompt by itself. */
const FLAG = 'prs.passkey-ready';

const remember = (on) => {
    try {
        on ? localStorage.setItem(FLAG, '1') : localStorage.removeItem(FLAG);
    } catch {
        /* private mode — the button still works */
    }
};

/** The account email on this phone, sent at login so the server can name the right key. */
const EMAIL = 'prs.passkey-email';

export const rememberEmail = (email) => {
    try {
        if (email) localStorage.setItem(EMAIL, String(email).trim().toLowerCase());
    } catch {
        /* ignore */
    }
};

const savedEmail = () => {
    try {
        return localStorage.getItem(EMAIL) || '';
    } catch {
        return '';
    }
};

const isRemembered = () => {
    try {
        return localStorage.getItem(FLAG) === '1';
    } catch {
        return false;
    }
};

const messageFrom = (result, fallback) => {
    const err = result?.error;
    if (err?.name === 'NotAllowedError') return 'Cancelled or timed out. Please try again.';
    if (err?.name === 'InvalidStateError') return 'This device is already set up for your account.';
    return err?.data?.message || err?.response?._data?.message || result?.data?.message || fallback;
};

/**
 * Fingerprint / Face ID (WebAuthn passkeys) using the device's built-in unlock.
 */
export function registerPasskeys(Alpine) {
    // Login page: prompts by itself on phones that are set up; one tap otherwise.
    Alpine.data('passkeyLogin', (urls) => ({
        supported: Webpass.isSupported(),
        busy: false,
        error: '',

        init() {
            if (this.supported && isRemembered() && !urls.skipAuto) {
                setTimeout(() => this.login(true), 250);
            }
        },

        async login(auto = false) {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            const email = savedEmail();
            const result = await Webpass.assert(email ? { path: urls.options, body: { email } } : urls.options, urls.login);
            this.busy = false;

            if (result.success) {
                remember(true);
                rememberEmail(result.user?.email);
                window.location.assign(result.user?.redirect || '/dashboard');
                return;
            }

            const cancelled = result?.error?.name === 'NotAllowedError';

            // The passkey was removed from the account or the phone: stop prompting automatically.
            if (!cancelled && result?.error) remember(false);

            // A cancelled automatic prompt is not an error — the form is right there.
            if (!(auto && cancelled)) {
                this.error = cancelled && !email
                    ? 'No fingerprint key found. Log in once with your email and password below — next time the fingerprint will work.'
                    : messageFrom(result, 'Fingerprint / Face ID login did not work. Use your email and password.');
            }
        },
    }));

    // Setup page (and "add this device" on the profile page).
    Alpine.data('passkeySetup', (urls) => ({
        state: 'checking', // checking | ready | unavailable | unsupported
        busy: false,
        error: '',
        done: false,

        async init() {
            if (!Webpass.isSupported()) {
                this.state = 'unsupported';
                return;
            }
            this.state = (await Webpass.isPlatformAuthenticator()) ? 'ready' : 'unavailable';
        },

        async enroll() {
            this.busy = true;
            this.error = '';
            const result = await Webpass.attest(urls.options, urls.register);
            this.busy = false;
            if (result.success) {
                remember(true);
                rememberEmail(result.credentials?.email);
                this.done = true;
                setTimeout(() => window.location.assign(urls.after || result.credentials?.redirect || '/dashboard'), 900);
            } else {
                this.error = messageFrom(result, 'Setup did not finish. Please try again.');
            }
        },
    }));
}
