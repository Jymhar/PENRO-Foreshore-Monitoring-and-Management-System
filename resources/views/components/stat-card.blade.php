@props(['label', 'value', 'icon', 'hint' => null, 'unit' => null])

<div class="rounded-2xl border border-line-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-3">
        <p class="text-[0.66rem] font-semibold uppercase tracking-[0.16em] text-ink-500">{{ $label }}</p>

        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
            <x-icon :name="$icon" :size="17" />
        </span>
    </div>

    <p class="mt-3 flex flex-wrap items-baseline gap-x-1 text-2xl font-semibold tabular-nums tracking-tight text-penro-900 sm:text-3xl">
        <span>{{ $value }}</span>

        @if ($unit)
            <span class="text-sm font-medium text-ink-500">{{ $unit }}</span>
        @endif
    </p>

    @if ($hint)
        <p class="mt-1 text-xs text-ink-500">{{ $hint }}</p>
    @endif
</div>
