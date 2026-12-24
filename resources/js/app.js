import Alpine from 'alpinejs';
import sort from '@alpinejs/sort';
import collapse from '@alpinejs/collapse';
import { registerPunchCard } from './punch-card';
import { registerMonitor } from './monitor';
import { registerPush } from './push';
import { registerLocationPicker } from './location-picker';
import { registerTentative } from './tentative';
import { registerPasskeys, rememberEmail } from './passkey';
import { registerTheme } from './theme';
import { registerPaymentOrder } from './payment-order';
import { registerTableStack } from './table-stack';
import { registerLive } from './live';
import { registerFeel } from './feel';
import { registerConfirm } from './confirm';
import { registerLiveMap } from './live-map';
import { registerSheet } from './sheet';

Alpine.plugin(sort);
Alpine.plugin(collapse);
registerPunchCard(Alpine);
registerMonitor(Alpine);
registerPush(Alpine);
registerLocationPicker(Alpine);
registerTentative(Alpine);
registerPasskeys(Alpine);
registerTheme(Alpine);
registerPaymentOrder(Alpine);
registerLive(Alpine);
registerLiveMap(Alpine);
registerSheet(Alpine);

window.Alpine = Alpine;
window.prsRememberEmail = rememberEmail;
Alpine.start();
registerTableStack();
registerConfirm();
registerFeel();

// The service worker only exists so phones can install PRS and receive push notifications.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
