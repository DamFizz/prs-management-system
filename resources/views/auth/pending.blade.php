<x-layouts.guest title="Waiting for approval">
    <div class="text-center">
        <div class="mx-auto mb-4 grid size-12 place-items-center rounded-full bg-accent-50 text-accent-600"><x-icon name="clock" class="size-6" /></div>
        <h1 class="text-xl font-semibold text-ink">Your account is waiting for approval</h1>
        <p class="muted mt-2">A PRS admin needs to approve new accounts before you can use the system. Please check back later.</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-8">
            @csrf
            <button class="btn-secondary">Log out</button>
        </form>
    </div>
</x-layouts.guest>
