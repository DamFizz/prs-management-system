<x-layouts.app :title="$program->exists ? 'Edit program' : 'New program'">
    <x-page-header :title="$program->exists ? 'Edit program' : 'New program'" :back="$program->exists ? route('tentative.show', $program) : route('tentative.index')" />

    <form method="POST" action="{{ $program->exists ? route('tentative.update', $program) : route('tentative.store') }}" class="card card-body max-w-2xl space-y-4">
        @csrf
        @if ($program->exists) @method('PUT') @endif
        <div>
            <label class="label" for="title">Program title</label>
            <input id="title" name="title" class="input" required value="{{ old('title', $program->title) }}" placeholder="e.g. Minggu Orientasi Pelajar Baharu 2027">
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="start_date">Start date</label><input id="start_date" type="date" name="start_date" class="input" required value="{{ old('start_date', $program->start_date?->toDateString()) }}"></div>
            <div><label class="label" for="end_date">End date</label><input id="end_date" type="date" name="end_date" class="input" required value="{{ old('end_date', $program->end_date?->toDateString()) }}"></div>
        </div>
        <div>
            <label class="label" for="venue">Main venue</label>
            <input id="venue" name="venue" class="input" value="{{ old('venue', $program->venue) }}">
        </div>
        <div>
            <label class="label" for="description">Description</label>
            <textarea id="description" name="description" rows="3" class="input">{{ old('description', $program->description) }}</textarea>
        </div>
        <div>
            <label class="label">Visibility</label>
            <div class="flex gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="status" value="draft" class="text-brand-700" @checked(old('status', $program->status) === 'draft')> Draft (staff only)</label>
                <label class="flex items-center gap-2"><input type="radio" name="status" value="published" class="text-brand-700" @checked(old('status', $program->status) === 'published')> Published (everyone)</label>
            </div>
        </div>
        <div class="flex items-center justify-between border-t border-line pt-4">
            <button class="btn-primary">{{ $program->exists ? 'Save changes' : 'Create program' }}</button>
        </div>
    </form>

    @if ($program->exists)
        <form method="POST" action="{{ route('tentative.destroy', $program) }}" class="mt-4 max-w-2xl" onsubmit="return confirm('Delete this program and its whole schedule permanently? This cannot be undone.')">
            @csrf @method('DELETE')
            <button class="btn-ghost btn-sm text-red-600"><x-icon name="trash" class="size-4" /> Delete program</button>
        </form>
    @endif
</x-layouts.app>
