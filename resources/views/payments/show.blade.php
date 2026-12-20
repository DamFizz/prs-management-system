<x-layouts.app :title="$category->name">
    @php
        $meta = \App\Models\PaymentSubmission::FOR_PAYER[$status];
        $isOrder = $category->isOrder();
        $groups = $category->optionGroups();
        $canPay = in_array($status, ['unpaid', 'rejected'], true);
        $n = 0;
    @endphp
    <x-page-header :title="$category->name" :back="route('payments.index')" :subtitle="$category->description" />

    <div class="mx-auto max-w-xl space-y-4"
         x-data="paymentOrder(@js(['base' => (float) $category->amount, 'groups' => $groups, 'allowQty' => (bool) $category->allow_quantity, 'maxItems' => $category->allow_quantity ? \App\Models\PaymentCategory::MAX_ITEMS : 1, 'maxQty' => \App\Models\PaymentCategory::MAX_QTY]))">
        <div class="card card-body flex items-center justify-between gap-3">
            <div class="min-w-0">
                @if ($isOrder && $canPay)
                    <p class="stat-label" x-text="ready ? 'Total to pay' : 'Price'">Price</p>
                    <p class="text-3xl font-semibold text-ink tabular-nums" x-text="ready ? money(total) : 'From RM {{ number_format($category->startingPrice(), 2) }}'">From RM {{ number_format($category->startingPrice(), 2) }}</p>
                    <p class="text-xs text-muted" x-show="ready" x-cloak>From RM {{ number_format($category->startingPrice(), 2) }} per item</p>
                @elseif ($submission && $submission->items && ! $canPay)
                    <p class="stat-label">Amount paid</p>
                    <p class="text-3xl font-semibold text-brand-900">RM {{ number_format((float) $submission->amount, 2) }}</p>
                @else
                    <p class="stat-label">{{ $recordedPaid > 0 && $canPay ? 'Balance to pay' : 'Amount to pay' }}</p>
                    <p class="text-3xl font-semibold text-brand-900">RM {{ number_format($canPay ? (float) $outstanding : (float) $category->amount, 2) }}</p>
                    @if ($recordedPaid > 0 && $canPay) <p class="text-xs text-muted">RM {{ number_format($recordedPaid, 2) }} of RM {{ number_format((float) $category->amount, 2) }} already recorded by the finance team</p> @endif
                @endif
                @if ($category->due_date) <p class="text-xs text-muted">Due {{ $category->due_date->format('j M Y') }}</p> @endif
            </div>
            <x-badge :tone="$meta['tone']" class="shrink-0 !text-sm">{{ $meta['label'] }}</x-badge>
        </div>

        @if ($submission?->items && ! $canPay)
            <div class="card card-body">
                <p class="card-title mb-2">Your order</p>
                @include('payments.partials.items', ['items' => $submission->items])
            </div>
        @endif

        @if ($status === 'pending')
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                Your receipt was submitted on {{ $submission->submitted_at->format('j M Y, g:i A') }} and is waiting for verification by the finance team.
                <a href="{{ route('payments.receipt', $submission) }}" target="_blank" class="font-medium underline">View receipt</a>
            </div>
        @elseif ($status === 'approved' && (! $submission || $submission->status !== 'approved'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                The finance team has recorded this as paid. Thank you!
            </div>
        @elseif ($status === 'approved')
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                Payment approved{{ $submission->verifier ? ' by '.$submission->verifier->name : '' }} on {{ $submission->verified_at?->format('j M Y') }}. Thank you!
            </div>
        @elseif ($status === 'rejected')
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                Your previous submission was rejected: <b>{{ $submission->rejection_reason }}</b>. Please pay again or upload the correct receipt.
            </div>
        @endif

        @if ($canPay)
            <form method="POST" action="{{ route('payments.submit', $category) }}" enctype="multipart/form-data" class="space-y-4" x-data="{ fileName: '' }">
                @csrf

                @if ($isOrder)
                    {{-- Step: choose --}}
                    <div class="card card-body">
                        <div class="mb-3 flex items-center gap-2">
                            <span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-semibold text-on-primary">{{ ++$n }}</span>
                            <p class="card-title">Choose your order</p>
                        </div>

                        <div class="space-y-4">
                            <template x-for="(item, i) in items" :key="i">
                                <div class="rounded-lg border border-line p-3">
                                    <div class="mb-2 flex items-center justify-between" x-show="items.length > 1">
                                        <p class="text-[13px] font-medium text-muted">Item <span x-text="i + 1"></span></p>
                                        <button type="button" class="text-xs font-medium text-red-600" @click="remove(i)">Remove</button>
                                    </div>

                                    <template x-for="(group, g) in groups" :key="g">
                                        <div class="mb-3">
                                            <p class="mb-1.5 text-sm text-muted" x-text="group.name"></p>
                                            <div class="flex flex-wrap gap-2">
                                                <template x-for="(choice, c) in group.choices" :key="c">
                                                    <button type="button" @click="pick(item, g, c)"
                                                            class="rounded-lg border px-3 py-1.5 text-sm transition"
                                                            :class="item.sel[g] === c ? 'border-primary bg-brand-100 font-medium text-brand-900 ring-1 ring-primary' : 'border-line bg-card text-ink hover:border-brand-500'">
                                                        <span x-text="choice.label"></span>
                                                        <span class="text-xs" :class="item.sel[g] === c ? 'text-brand-700' : 'text-muted'" x-show="priceTag(g, c)" x-text="priceTag(g, c)"></span>
                                                    </button>
                                                </template>
                                            </div>
                                            <input type="hidden" :name="`items[${i}][options][${g}]`" :value="item.sel[g] ?? ''">
                                        </div>
                                    </template>

                                    <div class="flex items-center justify-between gap-3 border-t border-line pt-3">
                                        <div x-show="allowQty" class="flex items-center gap-2">
                                            <span class="text-sm text-muted">Qty</span>
                                            <div class="flex items-center rounded-lg border border-line">
                                                <button type="button" class="px-3 py-1 text-lg leading-none text-ink disabled:opacity-40" @click="step(item, -1)" :disabled="item.qty <= 1" aria-label="Less">−</button>
                                                <span class="w-8 text-center text-sm font-medium" x-text="item.qty"></span>
                                                <button type="button" class="px-3 py-1 text-lg leading-none text-ink disabled:opacity-40" @click="step(item, 1)" :disabled="item.qty >= maxQty" aria-label="More">+</button>
                                            </div>
                                        </div>
                                        <input type="hidden" :name="`items[${i}][qty]`" :value="item.qty">
                                        <p class="ml-auto text-sm">
                                            <span class="text-amber-700" x-show="!complete(item)" x-text="missing(item)"></span>
                                            <span class="font-semibold text-ink" x-show="complete(item)" x-text="money(subtotal(item))"></span>
                                        </p>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <button type="button" class="btn-ghost btn-sm mt-3" x-show="items.length < maxItems" @click="add()"><x-icon name="plus" class="size-4" /> Add another item</button>
                        @error('items') <p class="error">{{ $message }}</p> @enderror
                    </div>
                @endif

                @if ($online)
                    {{-- Online banking: approved automatically, no receipt needed --}}
                    <div class="card card-body space-y-3">
                        <div class="flex items-center gap-2">
                            <span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-semibold text-on-primary">{{ ++$n }}</span>
                            <p class="card-title">Pay online <span class="font-normal text-muted">— {{ $qrOnline ? 'online banking or DuitNow QR' : 'FPX online banking' }}</span></p>
                        </div>
                        <p class="text-sm text-muted">{{ $qrOnline ? 'Pay with online banking, or scan the DuitNow QR with any banking / e-wallet app.' : 'Pay with your online banking.' }} It is approved automatically — no receipt, no waiting.</p>
                        @error('online') <p class="error">{{ $message }}</p> @enderror
                        @if ($needsPhone)
                            <div>
                                <label class="label" for="phone">Your phone number</label>
                                <input id="phone" name="phone" type="tel" inputmode="tel" class="input" value="{{ old('phone') }}" placeholder="0123456789" autocomplete="tel">
                                @error('phone') <p class="error">{{ $message }}</p> @else <p class="hint">Needed once, for the bank's receipt.</p> @enderror
                            </div>
                        @endif
                        <button formaction="{{ route('payments.online', $category) }}" formnovalidate class="btn-primary w-full py-2.5" @if ($isOrder) :disabled="!ready" @endif>
                            <x-icon name="wallet" class="size-4" />
                            @if ($isOrder)
                                <span x-show="ready">Pay <span x-text="money(total)"></span> online</span>
                                <span x-show="!ready">Choose your order first</span>
                            @else
                                Pay RM {{ number_format((float) $outstanding, 2) }} online
                            @endif
                        </button>
                        <p class="text-center text-xs text-muted">You'll go to {{ $online->label() }} to choose your bank, then come back here.@if ($sandbox) <b class="text-amber-700">Test mode — no real money.</b>@endif</p>
                    </div>

                    @if ($category->qrOn())
                        <div class="flex items-center gap-3 px-1 text-xs text-muted"><span class="h-px flex-1 bg-line"></span>or pay by QR and upload the receipt<span class="h-px flex-1 bg-line"></span></div>
                    @endif
                @endif

                @if (! $online && ! $category->qrOn())
                    <div class="card card-body text-sm text-muted">Payment isn't open yet — the finance team hasn't set up a way to pay. Please check again later.</div>
                @endif

                @if ($category->qrOn())
                {{-- Step: QR --}}
                <div class="card card-body">
                    <div class="mb-3 flex items-center gap-2">
                        <span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-semibold text-on-primary">{{ ++$n }}</span>
                        <p class="card-title">Scan the QR with your banking app</p>
                    </div>
                    @if ($category->qrFile)
                        <div class="mx-auto w-64 max-w-full rounded-xl border border-line bg-white p-3">
                            <img src="{{ route('payments.qr', $category) }}" alt="Payment QR code for {{ $category->name }}" class="w-full">
                        </div>
                        <div class="mt-4 grid gap-2 sm:grid-cols-2">
                            <a href="{{ route('payments.qr', [$category, 'download' => 1]) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Save QR</a>
                            <button type="button" class="btn-primary" @click="$refs.upload.scrollIntoView({ behavior: 'smooth' })">I've paid — upload receipt</button>
                        </div>
                        <p class="mt-3 text-xs text-muted">Tip: save the QR, then in your banking app choose “Scan QR → from gallery”.
                            Pay exactly @if ($isOrder)<b x-text="money(total)"></b>@else<b>RM {{ number_format((float) $outstanding, 2) }}</b>@endif.</p>
                    @else
                        <p class="text-sm text-muted">The finance team hasn't uploaded the payment QR yet. Please check again later.</p>
                    @endif
                </div>

                {{-- Step: receipt --}}
                <div class="card card-body space-y-4" x-ref="upload">
                    <div class="flex items-center gap-2">
                        <span class="grid size-6 place-items-center rounded-full bg-primary text-xs font-semibold text-on-primary">{{ ++$n }}</span>
                        <p class="card-title">Upload your receipt</p>
                    </div>
                    <label class="flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed border-line px-4 py-6 text-center hover:border-brand-500">
                        <x-icon name="upload" class="size-6 text-brand-700" />
                        <span class="text-sm font-medium text-ink" x-text="fileName || 'Choose screenshot or PDF'"></span>
                        <span class="text-xs text-muted">JPG, JPEG, PNG or PDF · max 5 MB</span>
                        <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required class="sr-only" @change="fileName = $event.target.files[0]?.name ?? ''">
                    </label>
                    @error('receipt') <p class="error">{{ $message }}</p> @enderror
                    <div>
                        <label class="label" for="reference">Payment reference <span class="font-normal text-muted">(optional)</span></label>
                        <input id="reference" name="reference" class="input" maxlength="100" value="{{ old('reference') }}" placeholder="Transaction ID from your bank">
                    </div>
                    @if ($isOrder)
                        <button class="btn-accent w-full" :disabled="!ready">
                            <span x-show="ready">Submit <span x-text="money(total)"></span> for verification</span>
                            <span x-show="!ready">Choose your order first</span>
                        </button>
                    @else
                        <button class="btn-accent w-full">Submit for verification</button>
                    @endif
                    <p class="text-xs text-muted">Uploading a receipt does not mark the payment as paid. The finance team will verify it first.</p>
                </div>
                @endif
            </form>
        @endif
    </div>
</x-layouts.app>
