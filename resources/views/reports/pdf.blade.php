<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report['label'] }} - PENRO Foreshore</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2a26; margin: 24px; }
        h1 { margin: 0; font-size: 20px; color: #183d32; }
        .meta { margin-top: 6px; color: #55605c; font-size: 10px; }
        .filters { margin: 14px 0; padding: 10px 12px; background: #f7f5ee; border: 1px solid #e2e4dd; }
        .filters span { display: inline-block; margin: 2px 10px 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { border: 1px solid #d8ddd6; padding: 6px 7px; text-align: left; vertical-align: top; }
        th { background: #eef2ec; color: #183d32; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; }
        .empty { margin-top: 18px; padding: 16px; border: 1px dashed #d8ddd6; color: #55605c; }
        .footer { margin-top: 14px; font-size: 9px; color: #727b75; }
    </style>
</head>
<body>
    <h1>{{ $report['label'] }}</h1>
    <p class="meta">{{ $report['description'] }}</p>
    <p class="meta">Generated: {{ $generatedAt->format('M j, Y g:i A') }}@if ($generatedBy) · By: {{ $generatedBy }}@endif · Rows: {{ number_format(count($report['rows'])) }}</p>

    <div class="filters">
        @foreach ($filters as $filter)
            <span>{{ $filter }}</span>
        @endforeach
    </div>

    @if (count($report['rows']) === 0)
        <div class="empty">{{ $report['empty'] }}</div>
    @else
        <table>
            <thead>
                <tr>
                    @foreach ($report['headings'] as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        @foreach ($report['headings'] as $heading)
                            <td>{{ $row[$heading] ?? '—' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="footer">PENRO Foreshore Monitoring and Management System · For official use only</p>
</body>
</html>
