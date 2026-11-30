<div class="grid gap-4 sm:grid-cols-6">
    <div class="sm:col-span-2">
        <label class="label">Date</label>
        <input type="date" name="date" class="input" required value="{{ $activity ? $f['date'] : old('date', $f['date']) }}"
               min="{{ $program->start_date->toDateString() }}" max="{{ $program->end_date->toDateString() }}">
    </div>
    <div class="sm:col-span-2">
        <label class="label">Start</label>
        <input type="time" name="start_time" class="input" required value="{{ $activity ? $f['start'] : old('start_time', $f['start']) }}">
    </div>
    <div class="sm:col-span-2">
        <label class="label">End</label>
        <input type="time" name="end_time" class="input" required value="{{ $activity ? $f['end'] : old('end_time', $f['end']) }}">
    </div>
    <div class="sm:col-span-3">
        <label class="label">Activity name</label>
        <input name="name" class="input" required maxlength="150" value="{{ $activity?->name ?? old('name') }}">
    </div>
    <div class="sm:col-span-3">
        <label class="label">Person / committee in charge</label>
        <input name="person_in_charge" class="input" maxlength="150" value="{{ $activity?->person_in_charge ?? old('person_in_charge') }}">
    </div>
    <div class="sm:col-span-3">
        <label class="label">Venue</label>
        <input name="venue" class="input" maxlength="150" value="{{ $activity?->venue ?? old('venue', $program->venue) }}">
    </div>
    <div class="sm:col-span-3">
        <label class="label">Notes</label>
        <input name="notes" class="input" maxlength="2000" value="{{ $activity?->notes ?? old('notes') }}">
    </div>
    <div class="sm:col-span-6">
        <label class="label">Description</label>
        <textarea name="description" rows="2" class="input" maxlength="2000">{{ $activity?->description ?? old('description') }}</textarea>
    </div>
</div>
