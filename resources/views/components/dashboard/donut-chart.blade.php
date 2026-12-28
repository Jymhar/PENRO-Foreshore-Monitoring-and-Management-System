@props([
    'items' => [],
    'total' => 0,
])

@php
    $radius = 58;
    $circumference = 2 * pi() * $radius;
    $offset = 0;
    $segments = [];
    $gap = $total > 0 ? 5 : 0;
    $visibleCount = collect($items)->filter(fn (array $item): bool => ((int) ($item['count'] ?? 0)) > 0)->count();

    foreach ($items as $item) {
        $count = (int) ($item['count'] ?? 0);
        $rawLength = $total > 0 ? ($count / $total) * $circumference : 0;
        $length = $visibleCount > 1 && $count > 0 ? max($rawLength - $gap, 0) : $rawLength;
        $segments[] = [
            'color' => $item['color'] ?? '#727b75',
            'length' => $length,
            'offset' => $offset,
            'name' => $item['name'] ?? '',
            'count' => $count,
        ];
        $offset += $rawLength;
    }
@endphp

<div {{ $attributes->class('flex flex-col items-center') }}>
    <svg viewBox="0 0 160 160" class="h-40 w-40 sm:h-48 sm:w-48" role="img" aria-label="Application status distribution">
        <circle cx="80" cy="80" r="{{ $radius }}" fill="none" stroke="#ece8dc" stroke-width="18" />
        @foreach ($segments as $segment)
            @if ($segment['length'] > 0)
                <circle
                    cx="80"
                    cy="80"
                    r="{{ $radius }}"
                    fill="none"
                    stroke="{{ $segment['color'] }}"
                    stroke-width="18"
                    stroke-linecap="butt"
                    stroke-dasharray="{{ $segment['length'] }} {{ max($circumference - $segment['length'], 0) }}"
                    stroke-dashoffset="{{ -$segment['offset'] }}"
                    transform="rotate(-90 80 80)">
                    <title>{{ $segment['name'] }}: {{ $segment['count'] }}</title>
                </circle>
            @endif
        @endforeach
        <circle cx="80" cy="80" r="44" fill="#fcfbf7" />
        <text x="80" y="76" text-anchor="middle" font-size="24" font-weight="700" fill="#183d32">{{ number_format($total) }}</text>
        <text x="80" y="94" text-anchor="middle" font-size="10" fill="#727b75">Total</text>
    </svg>
</div>
