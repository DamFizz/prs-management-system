<div class="card">
    <div class="flex items-center justify-between border-b border-line px-4 py-3 sm:px-5">
        <p class="card-title">Payment verification</p>
        <a href="{{ route('finance.index') }}" class="btn-ghost btn-sm">Open</a>
    </div>
    <div class="grid grid-cols-2 divide-x divide-y divide-line sm:grid-cols-4 sm:divide-y-0">
        <a href="{{ route('finance.index', ['status' => 'pending']) }}" class="p-4 hover:bg-surface/60">
            <p class="stat-label">Pending</p>
            <p class="stat-value text-amber-600">{{ $finance['pending'] }}</p>
        </a>
        <a href="{{ route('finance.index', ['status' => 'approved']) }}" class="p-4 hover:bg-surface/60">
            <p class="stat-label">Approved</p>
            <p class="stat-value text-emerald-600">{{ $finance['approved'] }}</p>
        </a>
        <a href="{{ route('finance.index', ['status' => 'rejected']) }}" class="p-4 hover:bg-surface/60">
            <p class="stat-label">Rejected</p>
            <p class="stat-value">{{ $finance['rejected'] }}</p>
        </a>
        <div class="p-4">
            <p class="stat-label">Verified collection</p>
            <p class="stat-value">RM {{ number_format($finance['collected'], 2) }}</p>
        </div>
    </div>
</div>
