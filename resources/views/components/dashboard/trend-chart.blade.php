@props([
    'months' => [],
    'max' => 1,
    'currentMonth' => null,
])

@php
    $count = max(count($months), 1);
    $maxValue = max((int) $max, 1);
    $ticks = array_values(array_unique([0, (int) ceil($maxValue / 2), $maxValue]));

    $buildChart = function (int $width, int $height, int $padLeft, int $padRight, int $padTop, int $padBottom, bool $compact = false) use ($months, $count, $maxValue, $currentMonth): array {
        $innerW = $width - $padLeft - $padRight;
        $innerH = $height - $padTop - $padBottom;
        $step = $count > 1 ? $innerW / ($count - 1) : $innerW;
        $baselineY = $padTop + $innerH;

        $point = function (int $index, int $value) use ($padLeft, $padTop, $innerH, $step, $maxValue): array {
            $x = $padLeft + ($index * $step);
            $y = $padTop + $innerH - (($value / $maxValue) * $innerH);

            return ['x' => round($x, 2), 'y' => round($y, 2)];
        };

        $receivedPoints = [];
        $approvedPoints = [];

        foreach ($months as $index => $month) {
            $receivedPoints[] = $point($index, (int) ($month['received'] ?? 0));
            $approvedPoints[] = $point($index, (int) ($month['approved'] ?? 0));
        }

        $polyline = static fn (array $points): string => collect($points)->map(fn (array $p): string => $p['x'].','.$p['y'])->implode(' ');
        $area = '';

        if ($receivedPoints !== []) {
            $firstX = $receivedPoints[0]['x'];
            $lastX = $receivedPoints[count($receivedPoints) - 1]['x'];
            $area = $polyline($receivedPoints).' '.$lastX.','.$baselineY.' '.$firstX.','.$baselineY;
        }

        $current = null;

        if ($currentMonth !== null) {
            foreach ($months as $index => $month) {
                if ((int) ($month['month'] ?? 0) !== (int) $currentMonth) {
                    continue;
                }

                $x = round($padLeft + ($index * $step), 2);
                $labelWidth = $compact ? 34 : 56;
                $labelHeight = $compact ? 14 : 18;
                $labelX = max($padLeft, min($x - ($labelWidth / 2), $width - $padRight - $labelWidth));

                $current = [
                    'x' => $x,
                    'labelX' => round($labelX, 2),
                    'labelY' => $padTop + 2,
                    'labelWidth' => $labelWidth,
                    'labelHeight' => $labelHeight,
                    'labelCenterX' => round($labelX + ($labelWidth / 2), 2),
                    'labelCenterY' => round($padTop + 2 + ($labelHeight / 2) + ($compact ? 3 : 4), 2),
                    'labelFont' => $compact ? 8 : 10,
                    'label' => $compact ? 'Now' : 'Current month',
                ];

                break;
            }
        }

        return [
            'width' => $width,
            'height' => $height,
            'padLeft' => $padLeft,
            'padRight' => $padRight,
            'padTop' => $padTop,
            'padBottom' => $padBottom,
            'innerH' => $innerH,
            'baselineY' => $baselineY,
            'step' => $step,
            'receivedPoints' => $receivedPoints,
            'approvedPoints' => $approvedPoints,
            'receivedPolyline' => $polyline($receivedPoints),
            'approvedPolyline' => $polyline($approvedPoints),
            'receivedArea' => $area,
            'current' => $current,
            'compact' => $compact,
        ];
    };

    $desktop = $buildChart(760, 260, 42, 18, 18, 34);
    $mobile = $buildChart(360, 220, 28, 10, 14, 30, true);
@endphp

<div {{ $attributes }}>
    <div class="hidden sm:block">
        <svg viewBox="0 0 {{ $desktop['width'] }} {{ $desktop['height'] }}" class="h-64 w-full" role="img" aria-label="Monthly received and approved appraisal counts">
            <defs>
                <linearGradient id="trend-received-fill-desktop" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#315c49" stop-opacity="0.22" />
                    <stop offset="100%" stop-color="#315c49" stop-opacity="0.02" />
                </linearGradient>
            </defs>

            @foreach ($ticks as $tick)
                @php
                    $y = $desktop['padTop'] + $desktop['innerH'] - (($tick / $maxValue) * $desktop['innerH']);
                @endphp
                <line x1="{{ $desktop['padLeft'] }}" y1="{{ $y }}" x2="{{ $desktop['width'] - $desktop['padRight'] }}" y2="{{ $y }}" stroke="#e7e4d9" stroke-dasharray="4 4" />
                <text x="{{ $desktop['padLeft'] - 10 }}" y="{{ $y + 4 }}" text-anchor="end" font-size="11" fill="#727b75">{{ $tick }}</text>
            @endforeach

            @foreach ($months as $index => $month)
                @php $x = $desktop['padLeft'] + ($index * $desktop['step']); @endphp
                <text x="{{ $x }}" y="{{ $desktop['height'] - 8 }}" text-anchor="middle" font-size="11" fill="#727b75">{{ $month['label'] }}</text>
            @endforeach

            @if ($desktop['current'] !== null)
                <line x1="{{ $desktop['current']['x'] }}" y1="{{ $desktop['padTop'] }}" x2="{{ $desktop['current']['x'] }}" y2="{{ $desktop['baselineY'] }}" stroke="#c5a66a" stroke-dasharray="4 4" />
                <rect x="{{ $desktop['current']['labelX'] }}" y="{{ $desktop['current']['labelY'] }}" width="{{ $desktop['current']['labelWidth'] }}" height="{{ $desktop['current']['labelHeight'] }}" rx="9" fill="#f4f2eb" stroke="#d7d2c4" />
                <text x="{{ $desktop['current']['labelCenterX'] }}" y="{{ $desktop['current']['labelCenterY'] }}" text-anchor="middle" font-size="{{ $desktop['current']['labelFont'] }}" fill="#6f786f">{{ $desktop['current']['label'] }}</text>
            @endif

            @if ($desktop['receivedArea'] !== '')
                <polygon points="{{ $desktop['receivedArea'] }}" fill="url(#trend-received-fill-desktop)" />
            @endif

            <polyline fill="none" stroke="#315c49" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="{{ $desktop['receivedPolyline'] }}" />
            <polyline fill="none" stroke="#c5a66a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="{{ $desktop['approvedPolyline'] }}" />

            @foreach ($desktop['receivedPoints'] as $index => $point)
                <g>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="10" fill="transparent">
                        <title>{{ $months[$index]['label'] }} received: {{ $months[$index]['received'] }}</title>
                    </circle>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3.5" fill="#fff" stroke="#315c49" stroke-width="2" />
                </g>
            @endforeach

            @foreach ($desktop['approvedPoints'] as $index => $point)
                <g>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="10" fill="transparent">
                        <title>{{ $months[$index]['label'] }} approved: {{ $months[$index]['approved'] }}</title>
                    </circle>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3.5" fill="#fff" stroke="#c5a66a" stroke-width="2" />
                </g>
            @endforeach
        </svg>
    </div>

    <div class="sm:hidden">
        <svg viewBox="0 0 {{ $mobile['width'] }} {{ $mobile['height'] }}" class="h-52 w-full" role="img" aria-label="Monthly received and approved appraisal counts">
            <defs>
                <linearGradient id="trend-received-fill-mobile" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#315c49" stop-opacity="0.22" />
                    <stop offset="100%" stop-color="#315c49" stop-opacity="0.02" />
                </linearGradient>
            </defs>

            @foreach ($ticks as $tick)
                @php
                    $y = $mobile['padTop'] + $mobile['innerH'] - (($tick / $maxValue) * $mobile['innerH']);
                @endphp
                <line x1="{{ $mobile['padLeft'] }}" y1="{{ $y }}" x2="{{ $mobile['width'] - $mobile['padRight'] }}" y2="{{ $y }}" stroke="#ece9df" stroke-dasharray="4 4" />
                <text x="{{ $mobile['padLeft'] - 6 }}" y="{{ $y + 3 }}" text-anchor="end" font-size="9" fill="#7a837d">{{ $tick }}</text>
            @endforeach

            @foreach ($months as $index => $month)
                @php $x = $mobile['padLeft'] + ($index * $mobile['step']); @endphp
                @if ($index % 2 === 0 || $index === $count - 1)
                    <text x="{{ $x }}" y="{{ $mobile['height'] - 6 }}" text-anchor="middle" font-size="9" fill="#727b75">{{ $month['label'] }}</text>
                @endif
            @endforeach

            @if ($mobile['current'] !== null)
                <line x1="{{ $mobile['current']['x'] }}" y1="{{ $mobile['padTop'] }}" x2="{{ $mobile['current']['x'] }}" y2="{{ $mobile['baselineY'] }}" stroke="#d4bc85" stroke-dasharray="3 4" />
            @endif

            @if ($mobile['receivedArea'] !== '')
                <polygon points="{{ $mobile['receivedArea'] }}" fill="url(#trend-received-fill-mobile)" />
            @endif

            <polyline fill="none" stroke="#315c49" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $mobile['receivedPolyline'] }}" />
            <polyline fill="none" stroke="#c5a66a" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" points="{{ $mobile['approvedPolyline'] }}" />

            @foreach ($mobile['receivedPoints'] as $index => $point)
                <g>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="9" fill="transparent">
                        <title>{{ $months[$index]['label'] }} received: {{ $months[$index]['received'] }}</title>
                    </circle>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3" fill="#fff" stroke="#315c49" stroke-width="1.8" />
                </g>
            @endforeach

            @foreach ($mobile['approvedPoints'] as $index => $point)
                <g>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="9" fill="transparent">
                        <title>{{ $months[$index]['label'] }} approved: {{ $months[$index]['approved'] }}</title>
                    </circle>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3" fill="#fff" stroke="#c5a66a" stroke-width="1.8" />
                </g>
            @endforeach
        </svg>

        <p class="mt-1 text-center text-[0.68rem] text-ink-500">Monthly totals (Jan–Dec). Tap a point to see values.</p>
    </div>

    <table class="sr-only">
        <caption>Monthly received and approved appraisal counts</caption>
        <thead>
            <tr>
                <th scope="col">Month</th>
                <th scope="col">Received</th>
                <th scope="col">Approved appraisal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($months as $month)
                <tr>
                    <th scope="row">{{ $month['label'] }}</th>
                    <td>{{ $month['received'] }}</td>
                    <td>{{ $month['approved'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
