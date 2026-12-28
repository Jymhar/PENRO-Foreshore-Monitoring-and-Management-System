<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report['label'] }} - PENRO Foreshore</title>
    <style>
        :root { --ink:#1f2a26; --muted:#55605c; --line:#d8ddd6; --brand:#183d32; --paper:#f7f5ee; }
        * { box-sizing: border-box; }
        body { margin: 24px; font-family: "Inter", Arial, sans-serif; font-size: 12px; color: var(--ink); background: #fff; }
        .top { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; margin-bottom: 16px; }
        .eyebrow { margin:0 0 4px; font-size:10px; font-weight:700; letter-spacing:.18em; text-transform:uppercase; color: var(--muted); }
        h1 { margin: 0; font-size: 24px; color: var(--brand); }
        .meta { margin: 6px 0 0; color: var(--muted); }
        .actions { display:flex; gap:8px; }
        .btn { border:1px solid #b9c6bf; background:#fff; color:var(--brand); padding:9px 12px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; text-decoration:none; }
        .btn.primary { background:var(--brand); color:#fff; border-color:var(--brand); }
        .filters { margin: 14px 0; padding: 10px 12px; background: var(--paper); border: 1px solid #e2e4dd; border-radius:10px; }
        .filters span { display:inline-block; margin:2px 10px 2px 0; color: var(--muted); }
        table { width:100%; border-collapse:collapse; margin-top: 14px; }
        th, td { border: 1px solid var(--line); padding: 7px 8px; text-align:left; vertical-align:top; }
        th { background:#eef2ec; color:var(--brand); font-size:10px; text-transform:uppercase; letter-spacing:.04em; }
        .empty { margin-top:18px; padding:18px; border:1px dashed var(--line); border-radius:10px; color:var(--muted); }
        .footer { margin-top:16px; font-size:10px; color:#727b75; }
        @media print { .actions { display:none !important; } body { margin: 0.35in; } }
    </style>
</head>
<body>
    <div class="top">
        <div>
            <p class="eyebrow">PENRO Foreshore Monitoring</p>
            <h1>{{ $report['label'] }}</h1>
            <p class="meta">{{ $report['description'] }}</p>
            <p class="meta">Generated: {{ $generatedAt->format('M j, Y g:i A') }}@if ($generatedBy) · By: {{ $generatedBy }}@endif · Rows: {{ number_format(count($report['rows'])) }}</p>
        </div>
        <div class="actions">
            <button type="button" class="btn primary" onclick="window.print()">Print / Save PDF</button>
            <button type="button" class="btn" onclick="window.close()">Close</button>
        </div>
    </div>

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
