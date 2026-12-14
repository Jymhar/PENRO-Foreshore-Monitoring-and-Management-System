@props(['status', 'size' => 'md'])

@php
    $name = $status instanceof \App\Models\ApplicationStatus
        ? $status->name
        : (string) $status;

    $tone = match ($name) {
        'Completed' => 'bg-success-50 text-success-600 ring-success-600/20',
        'On Hold' => 'bg-warning-50 text-warning-600 ring-warning-600/20',
        'Returned / For Compliance' => 'bg-danger-50 text-danger-600 ring-danger-600/20',
        'Pending' => 'bg-gold-500/15 text-gold-600 ring-gold-600/25',
        default => 'bg-parchment-100 text-penro-800 ring-line-300',
    };

    $padding = $size === 'sm' ? 'px-2 py-0.5 text-[0.65rem]' : 'px-2.5 py-1 text-[0.68rem]';
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap rounded-full font-semibold ring-1 ring-inset {$padding} {$tone}"]) }}>
    <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
    {{ $name }}
</span>
