<button type="button" x-data="themeToggle" @click="cycle()" :title="label" :aria-label="label"
        {{ $attributes->merge(['class' => 'rounded-lg p-2 text-muted hover:bg-surface hover:text-ink']) }}>
    <span x-show="choice === 'light'"><x-icon name="sun" /></span>
    <span x-show="choice === 'dark'" x-cloak><x-icon name="moon" /></span>
    <span x-show="choice === 'system'" x-cloak><x-icon name="monitor" /></span>
</button>
