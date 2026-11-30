<x-layouts.app title="Audit log">
    <x-page-header title="Audit log" subtitle="Who did what, and when." />

    <div class="card">
        <form class="flex flex-col gap-2 border-b border-line p-4 sm:flex-row">
            <select name="module" class="input w-auto py-1.5" onchange="this.form.submit()">
                <option value="">All modules</option>
                @foreach ($modules as $m) <option value="{{ $m }}" @selected(request('module') === $m)>{{ ucfirst($m) }}</option> @endforeach
            </select>
            <input name="q" value="{{ request('q') }}" placeholder="Search description" class="input py-1.5 sm:w-64">
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>When</th><th>User</th><th>Module</th><th>What happened</th><th class="hidden md:table-cell">IP</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap text-muted">{{ $log->created_at->format('j M, g:i:s A') }}</td>
                            <td class="whitespace-nowrap">{{ $log->user?->name ?? 'System' }}</td>
                            <td><x-badge tone="purple">{{ $log->module }}</x-badge></td>
                            <td>{{ $log->description }}</td>
                            <td class="hidden font-mono text-xs text-muted md:table-cell">{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty icon="history" title="No entries" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-line p-4">{{ $logs->links() }}</div>
    </div>
</x-layouts.app>
