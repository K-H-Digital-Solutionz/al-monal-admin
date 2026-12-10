<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }} · Al Monal</title>
    <style>
        @page { margin: 30pt 30pt 37pt; }
        body { font: 9pt "DejaVu Sans", sans-serif; color: #143027; }
        .masthead { padding: 17pt 19pt; background: #173a34; color: #fff; }
        .brand { color: #b9e4d5; font-size: 9pt; font-weight: bold; }
        h1 { font-size: 23pt; margin: 3pt 0 0; }
        .details { width: 100%; background: #e6f2ee; border-collapse: collapse; }
        .details td { padding: 9pt 12pt; vertical-align: top; }
        .details strong { display: block; font-size: 8pt; color: #3b5a50; }
        .basis { color: #405360; line-height: 1.5; margin: 11pt 0; }
        .data { border-collapse: collapse; width: 100%; table-layout: fixed; }
        thead { display: table-header-group; }
        .data th { background: #146557; color: #fff; padding: 6pt; text-align: left; font-size: 8pt; }
        .data td { border-bottom: .5pt solid #c7d5d3; padding: 6pt; overflow-wrap: break-word; vertical-align: top; }
        .data th.number, .data td.number { text-align: right; }
        .data tr:nth-child(even) td { background: #f2f7f5; }
        .data tr { page-break-inside: avoid; }
        .data .period-total td { background: #e6f2ee; font-weight: bold; }
        .footer { position: fixed; bottom: -24pt; border-top: .5pt solid #c7d5d3; padding-top: 4pt; color: #405360; font-size: 8pt; width: 100%; }
    </style>
</head>
<body>
    <footer class="footer">Al Monal · {{ now()->format('d M Y, H:i T') }}</footer>
    <div class="masthead">
        <div class="brand">AL MONAL</div>
        <h1>{{ $report['title'] }}</h1>
    </div>
    <table class="details"><tr>
        @foreach($details as $label => $value)
            <td><strong>{{ $label }}</strong>{{ $value }}</td>
        @endforeach
    </tr></table>
    <p class="basis">{{ $report['basis'] }}</p>
    <table class="data">
        <thead><tr>
            @foreach($report['columns'] as $index => $column)
                <th scope="col" @class(['number' => in_array($index, $report['numeric'], true)])>{{ $column }}</th>
            @endforeach
        </tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($row as $index => $value)
                        @php($money = in_array($index, $report['money'], true))
                        <td @class(['number' => in_array($index, $report['numeric'], true)])>{{ $money ? number_format($value, 2) : $value }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($report['columns']) }}">No records match the selected filters.</td></tr>
            @endforelse
            @foreach($totals as [$currency, $delivered, $value, $online, $cod])
                <tr class="period-total">
                    <td>Period total</td>
                    <td>{{ $currency }}</td>
                    <td class="number">{{ $delivered }}</td>
                    <td class="number">{{ number_format($value, 2) }}</td>
                    <td class="number">{{ number_format($online, 2) }}</td>
                    <td class="number">{{ number_format($cod, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
