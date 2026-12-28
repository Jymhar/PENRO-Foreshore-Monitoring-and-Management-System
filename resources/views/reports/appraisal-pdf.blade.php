<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report['label'] }} - PENRO Foreshore</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #1f2a26; margin: 18px; }
        .annex { font-size: 10px; font-weight: 700; margin: 0 0 10px; }
        .title { margin: 0; font-size: 15px; color: #183d32; text-align: center; font-weight: 700; text-decoration: underline; }
        .subtitle { margin: 4px 0 10px; font-size: 13px; color: #183d32; text-align: center; font-weight: 700; text-decoration: underline; }
        .meta { margin: 4px 0; color: #55605c; font-size: 9px; }
        .filters { margin: 10px 0; padding: 8px 10px; background: #f7f5ee; border: 1px solid #e2e4dd; }
        .filters span { display: inline-block; margin: 2px 10px 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #8a948d; padding: 4px 5px; vertical-align: top; }
        th { background: #f3f6f2; color: #183d32; font-size: 8px; text-transform: none; text-align: center; }
        td.num { text-align: right; white-space: nowrap; }
        td.center { text-align: center; }
        .empty { margin-top: 12px; padding: 14px; border: 1px dashed #d8ddd6; color: #55605c; }
        .footer { margin-top: 10px; font-size: 8px; color: #727b75; }
        .section { page-break-inside: avoid; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <p class="annex">Annex A</p>
    <p class="meta">Generated: {{ $generatedAt->format('M j, Y g:i A') }}@if ($generatedBy) · By: {{ $generatedBy }}@endif · Rows: {{ number_format(count($report['rows'])) }}</p>
    <div class="filters">
        @foreach ($filters as $filter)
            <span>{{ $filter }}</span>
        @endforeach
    </div>

    @foreach ($report['sheets'] as $sheet)
        <div class="section {{ $loop->first ? '' : 'page-break' }}">
            <h1 class="title">Report on the Approved Appraisal of Foreshore Areas</h1>
            <p class="subtitle">{{ $sheet['year_label'] }}</p>

            @if (count($sheet['rows']) === 0)
                <div class="empty">No records match the selected filters.</div>
            @else
                <table>
                    <thead>
                        <tr>
                            <th rowspan="2" style="width:28px;">No.</th>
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
        </div>
    @endforeach

    <p class="footer">PENRO Foreshore Monitoring and Management System · For official use only</p>
</body>
</html>
