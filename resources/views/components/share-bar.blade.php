@props([
    'value' => null,
    'total' => null,
    'tone' => 'penro',
])

@php
    $numericValue = is_numeric($value) ? (float) $value : null;
    $numericTotal = is_numeric($total) ? (float) $total : null;
    $percent = ($numericValue !== null && $numericTotal !== null && $numericTotal > 0)
        ? max(0, min(100, ($numericValue / $numericTotal) * 100))
        : null;

    $fillClasses = match ($tone) {
        'gold' => 'bg-gold-500',
        default => 'bg-penro-800',
    };
@endphp

<div {{ $attributes->class('h-1.5 w-full overflow-hidden rounded-full bg-parchment-200/90 ring-1 ring-inset ring-line-200/70') }} aria-hidden="true">
    <div class="{{ $fillClasses }} h-full rounded-full transition-[width] duration-300 ease-out" style="width: {{ $percent === null ? 0 : $percent }}%"></div>
</div>
