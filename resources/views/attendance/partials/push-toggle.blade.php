<div x-data="pushToggle(@js($pushKey ?? null), @js(['store' => route('push.store'), 'destroy' => route('push.destroy')]))" class="flex items-center justify-between gap-3">
    <div class="min-w-0">
        <p class="text-sm font-medium text-ink">Phone notifications</p>
        <p class="text-xs text-muted">
            <span x-show="state === 'on'">On — you'll get roll calls and updates on this device.</span>
            <span x-show="state === 'off'">Get roll calls and updates even when PRS is closed.</span>
            <span x-show="state === 'denied'">Blocked in your browser settings for this site.</span>
            <span x-show="state === 'ios-install'">On iPhone: tap Share → "Add to Home Screen", then open PRS from there.</span>
            <span x-show="state === 'unsupported'">Not supported by this browser.</span>
            <span x-show="state === 'unconfigured'">Not set up on the server yet.</span>
            <span x-show="error" class="text-red-600" x-text="error"></span>
        </p>
    </div>
    <template x-if="state === 'off'"><button type="button" class="btn-secondary btn-sm shrink-0" @click="enable()" :disabled="busy">Turn on</button></template>
    <template x-if="state === 'on'"><button type="button" class="btn-ghost btn-sm shrink-0" @click="disable()" :disabled="busy">Turn off</button></template>
</div>
