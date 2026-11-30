import Alpine from 'alpinejs';
import sort from '@alpinejs/sort';
import { registerPunchCard } from './punch-card';
import { registerMonitor } from './monitor';
import { registerPush } from './push';
import { registerLocationPicker } from './location-picker';
import { registerTentative } from './tentative';
import { registerPasskeys, rememberEmail } from './passkey';
import { registerTheme } from './theme';
import { registerPaymentOrder } from './payment-order';

Alpine.plugin(sort);
registerPunchCard(Alpine);
registerMonitor(Alpine);
registerPush(Alpine);
registerLocationPicker(Alpine);
registerTentative(Alpine);
registerPasskeys(Alpine);
registerTheme(Alpine);
registerPaymentOrder(Alpine);

window.Alpine = Alpine;
window.prsRememberEmail = rememberEmail;
Alpine.start();

// The service worker only exists so phones can install PRS and receive push notifications.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
