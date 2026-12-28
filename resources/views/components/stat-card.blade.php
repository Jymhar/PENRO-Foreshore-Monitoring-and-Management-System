@props(['label', 'value', 'icon', 'hint' => null, 'unit' => null])

<div class="min-w-0 rounded-2xl border border-line-200 bg-white p-3.5 shadow-sm sm:p-5">
    <div class="flex items-start justify-between gap-2 sm:gap-3">
        <p class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-ink-500 sm:text-[0.66rem] sm:tracking-[0.16em]">{{ $label }}</p>

        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200 sm:h-9 sm:w-9">
            <x-icon :name="$icon" :size="17" />
        </span>
    </div>

    <p class="mt-2.5 flex min-w-0 flex-wrap items-baseline gap-x-1 text-lg font-semibold leading-tight tabular-nums tracking-tight text-penro-900 sm:mt-3 sm:text-2xl xl:text-3xl">
        <span class="min-w-0 break-words">{{ $value }}</span>

        @if ($unit)
            <span class="text-sm font-medium text-ink-500">{{ $unit }}</span>
        @endif
    </p>

    @if ($hint)
        <p class="mt-1 text-[0.68rem] leading-snug text-ink-500 sm:text-xs">{{ $hint }}</p>
    @endif
</div>
