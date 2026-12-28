<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report['label'] }} - PENRO Foreshore</title>
    <style>
        :root { --ink:#1f2a26; --muted:#55605c; --line:#8a948d; --brand:#183d32; --paper:#f7f5ee; }
        * { box-sizing: border-box; }
        body { margin: 24px; font-family: "Inter", Arial, sans-serif; font-size: 11px; color: var(--ink); background: #fff; }
        .top { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; margin-bottom: 14px; }
        .eyebrow { margin:0 0 4px; font-size:10px; font-weight:700; letter-spacing:.18em; text-transform:uppercase; color: var(--muted); }
        .annex { margin:0 0 8px; font-size: 12px; font-weight: 700; }
        h1 { margin: 0; font-size: 22px; color: var(--brand); text-align:center; text-decoration: underline; }
        .subtitle { margin: 6px 0 0; font-size: 18px; color: var(--brand); text-align:center; font-weight: 700; text-decoration: underline; }
        .meta { margin: 6px 0 0; color: var(--muted); }
        .actions { display:flex; gap:8px; flex-wrap:wrap; }
        .btn { border:1px solid #b9c6bf; background:#fff; color:var(--brand); padding:9px 12px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; text-decoration:none; }
        .btn.primary { background:var(--brand); color:#fff; border-color:var(--brand); }
        .filters { margin: 14px 0; padding: 10px 12px; background: var(--paper); border: 1px solid #e2e4dd; border-radius:10px; }
        .filters span { display:inline-block; margin:2px 10px 2px 0; color: var(--muted); }
        table { width:100%; border-collapse:collapse; margin-top: 10px; font-size: 10px; }
        th, td { border: 1px solid var(--line); padding: 5px 6px; text-align:left; vertical-align:top; }
        th { background:#f3f6f2; color:var(--brand); font-size:9px; text-align:center; vertical-align:middle; }
        td.num { text-align:right; white-space:nowrap; }
        td.center { text-align:center; }
        .empty { margin-top:14px; padding:16px; border:1px dashed var(--line); border-radius:10px; color:var(--muted); }
        .footer { margin-top:14px; font-size:10px; color:#727b75; }
        .section + .section { margin-top: 28px; page-break-before: always; }
        @media print { .actions { display:none !important; } body { margin: 0.25in; } .section + .section { page-break-before: always; } }
    </style>
</head>
<body>
    <div class="top">
        <div>
            <p class="eyebrow">PENRO Foreshore Monitoring</p>
            <p class="annex">Annex A</p>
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

    @foreach ($report['sheets'] as $sheet)
        <section class="section">
            <h1>Report on the Approved Appraisal of Foreshore Areas</h1>
            <p class="subtitle">{{ $sheet['year_label'] }}</p>

            @if (count($sheet['rows']) === 0)
                <div class="empty">No records match the selected filters.</div>
            @else
                <table>
                    <thead>
                        <tr>
                            <th rowspan="2" style="width:32px;">No.</th>
                            <th rowspan="2">Foreshore/<br>Miscellaneous Lease<br>Application No.</th>
                            <th rowspan="2">Actual Use</th>
                            <th rowspan="2">Actual Occupant/<br>Lessee/<br>Permitee</th>
                            <th rowspan="2">Total Land Area<br>(sq. m.)</th>
                            <th colspan="3">Location</th>
                            @if (in_array('Source Year', $sheet['headings'], true))
                                <th rowspan="2">Source<br>Year</th>
                            @endif
                            <th rowspan="2">Date of Application<br>mm-dd-yyyy</th>
                            <th rowspan="2">Date Received by PENRO<br>mm-dd-yyyy</th>
                            <th rowspan="2">Date Released from PENRO<br>mm-dd-yyyy</th>
                            <th rowspan="2">Date Received by RO<br>mm-dd-yyyy</th>
                            <th rowspan="2">Date Approved Appraisal<br>mm-dd-yyyy</th>
                            <th rowspan="2">Approved<br>Provisional Permit</th>
                            <th rowspan="2">Provisional<br>Permit No.</th>
                            <th rowspan="2">Annual Rental</th>
                            <th rowspan="2">Remarks</th>
                        </tr>
                        <tr>
                            <th>Barangay</th>
                            <th>Municipality</th>
                            <th>CENRO</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sheet['rows'] as $row)
                            <tr>
                                <td class="center">{{ $loop->iteration }}</td>
                                <td>{{ in_array(($row['Application No.'] ?? ''), ['-','—',''], true) ? '' : $row['Application No.'] }}</td>
                                <td>{{ in_array(($row['Actual Use'] ?? ''), ['-','—',''], true) ? '' : $row['Actual Use'] }}</td>
                                <td>{{ in_array(($row['Actual Occupant/Lessee/Permitee'] ?? ''), ['-','—',''], true) ? '' : $row['Actual Occupant/Lessee/Permitee'] }}</td>
                                <td class="num">{{ in_array(($row['Total Land Area (sq.m.)'] ?? ''), ['-','—',''], true) ? '' : $row['Total Land Area (sq.m.)'] }}</td>
                                <td>{{ in_array(($row['Barangay'] ?? ''), ['-','—',''], true) ? '' : $row['Barangay'] }}</td>
                                <td>{{ in_array(($row['Municipality'] ?? ''), ['-','—',''], true) ? '' : $row['Municipality'] }}</td>
                                <td>{{ in_array(($row['CENRO'] ?? ''), ['-','—',''], true) ? '' : $row['CENRO'] }}</td>
                                @if (in_array('Source Year', $sheet['headings'], true))
                                    <td class="center">{{ in_array(($row['Source Year'] ?? ''), ['-','—',''], true) ? '' : $row['Source Year'] }}</td>
                                @endif
                                <td class="center">{{ in_array(($row['Date of Application'] ?? ''), ['-','—',''], true) ? '' : $row['Date of Application'] }}</td>
                                <td class="center">{{ in_array(($row['Date Received by PENRO'] ?? ''), ['-','—',''], true) ? '' : $row['Date Received by PENRO'] }}</td>
                                <td class="center">{{ in_array(($row['Date Released from PENRO'] ?? ''), ['-','—',''], true) ? '' : $row['Date Released from PENRO'] }}</td>
                                <td class="center">{{ in_array(($row['Date Received by RO'] ?? ''), ['-','—',''], true) ? '' : $row['Date Received by RO'] }}</td>
                                <td class="center">{{ in_array(($row['Date Approved Appraisal'] ?? ''), ['-','—',''], true) ? '' : $row['Date Approved Appraisal'] }}</td>
                                <td class="center">{{ in_array(($row['Approved Provisional Permit'] ?? ''), ['-','—',''], true) ? '' : $row['Approved Provisional Permit'] }}</td>
                                <td>{{ in_array(($row['Provisional Permit No.'] ?? ''), ['-','—',''], true) ? '' : $row['Provisional Permit No.'] }}</td>
                                <td class="num">{{ in_array(($row['Annual Rental'] ?? ''), ['-','—',''], true) ? '' : $row['Annual Rental'] }}</td>
                                <td>{{ in_array(($row['Remarks'] ?? ''), ['-','—',''], true) ? '' : $row['Remarks'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endforeach

    <p class="footer">PENRO Foreshore Monitoring and Management System · For official use only</p>
</body>
</html>
