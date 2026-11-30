<x-layouts.app title="Import payment list">
    <x-page-header title="Import payment list" subtitle="Paste the list exactly as you have it in WhatsApp — PRS sorts out who paid in full, who paid half and who hasn't paid." :back="route('finance.categories.index')" />

    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('finance.roster.preview') }}" class="card card-body space-y-4 lg:col-span-2">
            @csrf
            <div>
                <label class="label" for="category_id">For which payment?</label>
                <select id="category_id" name="category_id" class="input">
                    <option value="">New category (name and amount are read from the list)</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected(old('category_id', $selected) == $c->id)>{{ $c->name }} — {{ $c->priceLabel() }}{{ $c->is_active ? '' : ' (closed)' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="text">The list</label>
                <textarea id="text" name="text" rows="16" class="input font-mono text-xs" required placeholder="YURAN PRS 2026 ( RM 20 )

TAHUN 2 SVM
1. AHMAD ALI : *RM 20 full✅*
2. SITI AMINAH
3. MUHAMMAD HAKIM : *RM10✅half*">{{ old('text') }}</textarea>
                @error('text') <p class="error">{{ $message }}</p> @enderror
            </div>
            <button class="btn-primary">Preview</button>
            <p class="text-xs text-muted">Nothing is saved until you confirm on the next page.</p>
        </form>

        <div class="card card-body space-y-3 text-sm">
            <p class="card-title">How the list is read</p>
            <ul class="list-disc space-y-1.5 pl-5 text-muted">
                <li><b class="text-ink">Numbered lines</b> are people: <span class="font-mono text-xs">1. NAME</span></li>
                <li><b class="text-ink">RM20 ✅ / full</b> → paid. <b class="text-ink">RM10 ✅ half</b> → partly paid. <b class="text-ink">Nothing</b> after the name → not paid.</li>
                <li>An amount on the line below a name belongs to that name.</li>
                <li><b class="text-ink">Heading lines</b> such as <span class="font-mono text-xs">TAHUN 2 SVM</span> or <span class="font-mono text-xs">1S KPD</span> become the class / group.</li>
                <li>The first line with an amount, e.g. <span class="font-mono text-xs">YURAN PRS 2026 ( RM 20 )</span>, gives the name and amount for a new category.</li>
                <li>Lines starting with "-" are notes and are skipped. WhatsApp bold (*…*) is fine.</li>
                <li>Importing again updates the same people — nobody is duplicated, and paid stays paid.</li>
            </ul>
        </div>
    </div>
</x-layouts.app>
