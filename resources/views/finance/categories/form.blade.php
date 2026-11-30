<x-layouts.app :title="$category->exists ? 'Edit category' : 'New category'">
    <x-page-header :title="$category->exists ? 'Edit '.$category->name : 'New payment category'" :back="route('finance.categories.index')" />

    <form method="POST" enctype="multipart/form-data" action="{{ $category->exists ? route('finance.categories.update', $category) : route('finance.categories.store') }}" class="card card-body max-w-2xl space-y-4">
        @csrf
        @if ($category->exists) @method('PUT') @endif
        <div>
            <label class="label" for="name">Name</label>
            <input id="name" name="name" class="input" required value="{{ old('name', $category->name) }}" placeholder="e.g. Yuran Orientasi">
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="amount">Base amount (RM)</label>
                <input id="amount" name="amount" type="number" step="0.01" min="0" class="input" required value="{{ old('amount', $category->amount ?? 0) }}">
                <p class="hint">With options below, each choice's price is added to this. Put 0 if the first option sets the price.</p>
                @error('amount') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="due_date">Due date <span class="font-normal text-muted">(optional)</span></label>
                <input id="due_date" name="due_date" type="date" class="input" value="{{ old('due_date', $category->due_date?->toDateString()) }}">
            </div>
        </div>
        <div>
            <label class="label" for="description">Description</label>
            <textarea id="description" name="description" rows="2" class="input">{{ old('description', $category->description) }}</textarea>
        </div>
        {{-- Shopee-style options --}}
        <div class="-mx-1 rounded-lg border border-line p-3 sm:mx-0 sm:p-4" x-data="optionEditor(@js(['groups' => old('options') ? array_values(array_map(fn ($g) => ['name' => $g['name'] ?? '', 'choices' => array_values($g['choices'] ?? [])], old('options'))) : $category->optionGroups(), 'template' => \App\Models\PaymentCategory::shirtTemplate()]))">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="card-title">Options <span class="font-normal text-muted">(optional)</span></p>
                    <p class="text-xs text-muted">e.g. Type: Long sleeve RM40 / Short sleeve RM35, Size: S–3XL +RM0, 4XL +RM5.</p>
                </div>
                <button type="button" class="btn-secondary btn-sm" @click="useShirtTemplate()"><x-icon name="tag" class="size-4" /> Use shirt template</button>
            </div>

            <template x-for="(group, g) in groups" :key="g">
                <div class="mt-4 rounded-lg bg-surface p-2 sm:p-3">
                    <div class="flex items-center gap-2">
                        <input class="input flex-1" :name="`options[${g}][name]`" x-model="group.name" placeholder="Option name, e.g. Size" maxlength="40">
                        <button type="button" class="btn-ghost btn-sm !px-2 text-red-600" @click="removeGroup(g)" title="Remove option"><x-icon name="trash" class="size-4" /></button>
                    </div>
                    <div class="mt-2 space-y-2">
                        <template x-for="(choice, c) in group.choices" :key="c">
                            <div class="flex items-center gap-2">
                                <input class="input min-w-0 flex-1 px-2.5" :name="`options[${g}][choices][${c}][label]`" x-model="choice.label" placeholder="Choice, e.g. XL" maxlength="40">
                                <div class="relative w-24 shrink-0">
                                    <span class="pointer-events-none absolute inset-y-0 left-2 flex items-center text-[11px] text-muted">+RM</span>
                                    <input class="input pl-9 pr-2 text-right" type="number" step="0.01" min="0" :name="`options[${g}][choices][${c}][price]`" x-model="choice.price">
                                </div>
                                <button type="button" class="btn-ghost btn-sm !px-2 text-muted" @click="removeChoice(g, c)" title="Remove choice"><x-icon name="x" class="size-4" /></button>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="btn-ghost btn-sm mt-2" @click="addChoice(g)"><x-icon name="plus" class="size-4" /> Add choice</button>
                </div>
            </template>

            <button type="button" class="btn-ghost btn-sm mt-3" @click="addGroup()" x-show="groups.length < 4"><x-icon name="plus" class="size-4" /> Add option</button>

            <label class="mt-3 flex items-center gap-2 border-t border-line pt-3 text-sm">
                <input type="hidden" name="allow_quantity" value="0">
                <input type="checkbox" name="allow_quantity" value="1" class="checkbox" @checked(old('allow_quantity', $category->allow_quantity))> Let people choose a quantity (and order more than one item)
            </label>
        </div>

        <div>
            <label class="label" for="qr">Payment QR code (DuitNow / bank QR image)</label>
            @if ($category->qr_file_id)
                <img src="{{ route('payments.qr', $category) }}" alt="Current QR" class="mb-2 w-32 rounded-md border border-line">
            @endif
            <input id="qr" name="qr" type="file" accept="image/png,image/jpeg" class="block w-full text-sm text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700">
            <p class="hint">PNG or JPG, max 4 MB. {{ $category->qr_file_id ? 'Uploading a new image replaces the current QR.' : '' }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="checkbox" @checked(old('is_active', $category->is_active))> Open for payment (visible to facilitators)
        </label>
        <div class="border-t border-line pt-4">
            <button class="btn-primary">{{ $category->exists ? 'Save changes' : 'Create category' }}</button>
        </div>
    </form>

    @if ($category->exists)
        <form method="POST" action="{{ route('finance.categories.destroy', $category) }}" class="mt-4" onsubmit="return confirm('Delete this category? If it has submissions it will be closed instead.')">
            @csrf @method('DELETE')
            <button class="btn-ghost btn-sm text-red-600"><x-icon name="trash" class="size-4" /> Delete category</button>
        </form>
    @endif
</x-layouts.app>
