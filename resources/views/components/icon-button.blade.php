@props([
    'icon',
    'label',
    'variant' => 'neutral',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
])

@php
    $sizes = [
        'xs' => 'h-7 w-7',
        'sm' => 'h-8 w-8',
        'md' => 'h-9 w-9',
        'lg' => 'h-10 w-10',
    ];

    $iconSizes = [
        'xs' => 13,
        'sm' => 15,
        'md' => 16,
        'lg' => 18,
    ];

    $variants = [
        'neutral' => 'border-line-300 bg-white text-ink-600 hover:border-penro-800/30 hover:bg-parchment-50 hover:text-penro-900',
        'danger' => 'border-danger-600/25 bg-danger-50 text-danger-600 hover:border-danger-600 hover:bg-danger-600 hover:text-white',
        'primary' => 'border-penro-900 bg-penro-900 text-white hover:bg-penro-800',
    ];

    $classes = 'inline-flex shrink-0 items-center justify-center rounded-lg border shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-70 '
        .($sizes[$size] ?? $sizes['md']).' '
        .($variants[$variant] ?? $variants['neutral']);
@endphp

@if ($href)
    <a
        href="{{ $href }}"
        title="{{ $label }}"
        aria-label="{{ $label }}"
        {{ $attributes->merge(['class' => $classes]) }}
    >
        <x-icon :name="$icon" :size="$iconSizes[$size] ?? 16" />
        <span class="sr-only">{{ $label }}</span>
    </a>
@else
    <button
        type="{{ $type }}"
        title="{{ $label }}"
        aria-label="{{ $label }}"
        {{ $attributes->merge(['class' => $classes]) }}
    >
        <x-icon :name="$icon" :size="$iconSizes[$size] ?? 16" />
        <span class="sr-only">{{ $label }}</span>
    </button>
@endif
