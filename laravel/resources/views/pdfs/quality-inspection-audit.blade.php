<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Inspection Compliance Audit</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 9px; margin: 20px; color: #333; }
        .header { text-align: center; margin-bottom: 14px; border-bottom: 2px solid #333; padding-bottom: 8px; }
        .header h1 { margin: 0 0 4px 0; font-size: 17px; color: #1a1a1a; }
        .header h2 { margin: 0; font-size: 11px; color: #666; font-weight: normal; }
        h3 { font-size: 11px; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #999; }
        p.note { color: #666; margin: 0 0 6px; font-size: 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        th { background: #666; color: #fff; padding: 3px 4px; text-align: left; font-size: 7.5px; border: 1px solid #555; }
        td { padding: 3px 4px; border: 1px solid #dee2e6; font-size: 8px; vertical-align: top; }
        tbody tr:nth-child(even) { background: #f8f9fa; }
        .num { text-align: right; }
        .bad { color: #b42318; font-weight: bold; }
        .ok { color: #067647; }
        .tiles td { border: 1px solid #ccc; text-align: center; padding: 6px; }
        .tiles .v { font-size: 15px; font-weight: bold; display: block; }
        .tiles .l { font-size: 7.5px; color: #666; }
        .footer { margin-top: 16px; padding-top: 6px; border-top: 1px solid #dee2e6; font-size: 7px; color: #6c757d; text-align: center; }
    </style>
</head>
<body>
@php
    $s = $sampling['totals'];
    $breaches = collect($shipped_without_pass)->where('breach', true);
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
@endphp

<div class="header">
    <h1>FABRICATION INSPECTION COMPLIANCE AUDIT</h1>
    <h2>{{ \Carbon\Carbon::parse($from)->format('M j, Y') }} – {{ \Carbon\Carbon::parse($to)->format('M j, Y') }} &nbsp;|&nbsp; Generated {{ now()->format('M j, Y g:i A') }}</h2>
</div>

<table class="tiles">
    <tr>
        <td><span class="v">{{ $s['selected'] }} / {{ $s['drawn'] }}</span><span class="l">Elevations picked for QC / drawn</span></td>
        <td><span class="v">{{ $s['passed'] }}</span><span class="l">QC passed</span></td>
        <td><span class="v {{ $breaches->count() ? 'bad' : 'ok' }}">{{ $breaches->count() }}</span><span class="l">Shipped without a passed QC (no override)</span></td>
        <td><span class="v">{{ count($overrides) }}</span><span class="l">Shipping holds overridden</span></td>
        <td><span class="v {{ $fai['totals']['ran_before_fai'] ? 'bad' : 'ok' }}">{{ $fai['totals']['ran_before_fai'] }}</span><span class="l">Programs run before first article passed</span></td>
    </tr>
</table>

<h3>1. Finished elevation QC sampling</h3>
<p class="note">Lines are drawn when the work order is uploaded. Each type picks one random line in every block of round(100 ÷ rate) lines, so the share matches the rate over time.</p>
<table>
    <thead><tr><th>Type</th><th class="num">Target</th><th class="num">Drawn</th><th class="num">Picked</th><th class="num">Actual</th><th class="num">Not complete</th><th class="num">Awaiting</th><th class="num">Passed</th><th class="num">1st time</th><th class="num">Failed (open)</th><th class="num">Overridden</th><th class="num">Voided</th><th class="num">Avg hrs to pass</th></tr></thead>
    <tbody>
    @forelse ($sampling['by_type'] as $r)
        <tr>
            <td>{{ $r['type'] }}</td><td class="num">{{ $r['target_rate'] }}%</td><td class="num">{{ $r['drawn'] }}</td><td class="num">{{ $r['selected'] }}</td>
            <td class="num">{{ $pct($r['selected_pct']) }}</td><td class="num">{{ $r['not_complete'] }}</td><td class="num">{{ $r['awaiting'] }}</td>
            <td class="num">{{ $r['passed'] }}</td><td class="num">{{ $r['passed_first_time'] }}</td>
            <td class="num {{ $r['failed_open'] ? 'bad' : '' }}">{{ $r['failed_open'] }}</td><td class="num">{{ $r['overridden'] }}</td>
            <td class="num">{{ $r['voided'] }}</td><td class="num">{{ $r['avg_hours_to_pass'] ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="13">No elevations were drawn in this period.</td></tr>
    @endforelse
    </tbody>
</table>

<h3>2. Picked elevations shipped without a passed QC inspection</h3>
<table>
    <thead><tr><th>Shipped</th><th>Shipment</th><th>Elevation</th><th>Status</th><th>Override by</th><th>Reason</th></tr></thead>
    <tbody>
    @forelse ($shipped_without_pass as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r['shipped_at'])->format('M j, Y') }}</td><td>{{ $r['shipment_number'] }}</td><td>{{ $r['elevation_label'] }}</td>
            <td class="{{ $r['breach'] ? 'bad' : '' }}">{{ $r['breach'] ? 'NOT INSPECTED ('.$r['status'].')' : 'Overridden' }}</td>
            <td>{{ $r['override_by'] }}</td><td>{{ $r['override_reason'] }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="ok">None. Every picked elevation that shipped had passed its QC inspection.</td></tr>
    @endforelse
    </tbody>
</table>

<h3>3. Shipping hold override register</h3>
<table>
    <thead><tr><th>When</th><th>Elevation</th><th>Type</th><th>By</th><th>Reason</th></tr></thead>
    <tbody>
    @forelse ($overrides as $o)
        <tr><td>{{ \Carbon\Carbon::parse($o['at'])->format('M j, Y g:i A') }}</td><td>{{ $o['elevation'] }}</td><td>{{ $o['type'] }}</td><td>{{ $o['by'] }}</td><td>{{ $o['reason'] }}</td></tr>
    @empty
        <tr><td colspan="5">No overrides.</td></tr>
    @endforelse
    </tbody>
</table>

<h3>4. First article inspections</h3>
<p class="note">A CNC program needs a first article inspection the first time it runs on each job. "Ran before FAI" means a production step on a line using the program was completed before its first article passed.
    Opened {{ $fai['totals']['opened'] }}, passed {{ $fai['totals']['passed'] }}, open {{ $fai['totals']['open'] }}, waived {{ $fai['totals']['waived'] }}, first-pass yield {{ $pct($fai['totals']['first_pass_yield']) }}.</p>
<table>
    <thead><tr><th>Program</th><th>Machine</th><th>Job</th><th>Status</th><th>Opened</th><th>Passed</th><th class="num">Attempts</th><th>Production started</th><th>Ran before FAI</th></tr></thead>
    <tbody>
    @forelse ($fai['rows'] as $r)
        <tr>
            <td>{{ $r['program'] }}</td><td>{{ $r['machine'] }}</td><td>{{ $r['job'] }}</td>
            <td>{{ ucfirst($r['status']) }}@if ($r['status'] === 'waived') ({{ $r['waived_by'] }}: {{ $r['waive_reason'] }})@endif</td>
            <td>{{ \Carbon\Carbon::parse($r['opened_at'])->format('M j') }}</td>
            <td>{{ $r['passed_at'] ? \Carbon\Carbon::parse($r['passed_at'])->format('M j g:i A') : '—' }}</td>
            <td class="num">{{ $r['attempts'] }}</td>
            <td>{{ $r['production_started_at'] ? \Carbon\Carbon::parse($r['production_started_at'])->format('M j g:i A') : '—' }}</td>
            <td class="{{ $r['ran_before_fai'] ? 'bad' : '' }}">{{ $r['ran_before_fai'] ? 'YES' : 'No' }}</td>
        </tr>
    @empty
        <tr><td colspan="9">No first article inspections were opened in this period.</td></tr>
    @endforelse
    </tbody>
</table>
@if (count($fai['programs_not_recorded']))
    <p class="note bad">{{ count($fai['programs_not_recorded']) }} line(s) finished programming with no program recorded, so their first article could not be tracked:
        {{ collect($fai['programs_not_recorded'])->map(fn ($r) => trim(($r['job_number'] ?? '').' '.$r['elevation_tag']))->implode(', ') }}</p>
@endif

<h3>5. Inspections recorded</h3>
<p class="note">{{ $inspections['total'] }} inspections ({{ $inspections['qc'] }} QC, {{ $inspections['fai'] }} first article), {{ $inspections['failed'] }} failed.
    Self-inspections (the inspector worked on the line): {{ $inspections['self_inspected'] }} ({{ $pct($inspections['self_inspected_pct']) }} of QC).</p>
<table>
    <thead><tr><th>Inspector</th><th class="num">Total</th><th class="num">QC</th><th class="num">First article</th><th class="num">Failed</th><th class="num">Self-inspected</th></tr></thead>
    <tbody>
    @foreach ($inspections['by_inspector'] as $r)
        <tr><td>{{ $r['inspector'] }}</td><td class="num">{{ $r['total'] }}</td><td class="num">{{ $r['qc'] }}</td><td class="num">{{ $r['fai'] }}</td><td class="num">{{ $r['failed'] }}</td><td class="num">{{ $r['self_inspected'] }}</td></tr>
    @endforeach
    </tbody>
</table>

<h3>6. Nonconformances</h3>
<table>
    <thead><tr><th>#</th><th>When</th><th>Kind</th><th>What</th><th>Inspector</th><th>Failed items</th><th>Resolved</th><th>QR #</th></tr></thead>
    <tbody>
    @forelse ($nonconformances as $n)
        <tr>
            <td>{{ $n['id'] }}</td><td>{{ \Carbon\Carbon::parse($n['inspected_at'])->format('M j g:i A') }}</td><td>{{ $n['kind'] === 'fai' ? 'First article' : 'QC' }}</td>
            <td>{{ $n['what'] }}</td><td>{{ $n['inspector'] }}</td><td>{{ implode('; ', $n['failed_items']) }}</td>
            <td class="{{ $n['resolved'] ? 'ok' : 'bad' }}">{{ $n['resolved'] ? 'Yes' : 'No' }}</td><td>{{ $n['quality_report_id'] }}</td>
        </tr>
    @empty
        <tr><td colspan="8">No failed inspections.</td></tr>
    @endforelse
    </tbody>
</table>

<h3>7. Configuration at time of printing</h3>
<p class="note">Sampling rates: {{ $types->filter(fn ($t) => $t->inspection_rate > 0)->map(fn ($t) => $t->name.' '.$t->inspection_rate.'%')->implode(', ') ?: 'none' }}.
    Check sheets: {{ $criteria->where('kind', 'fai')->count() }} first article lines, {{ $criteria->where('kind', 'elevation')->count() }} QC lines. Door / frame lines with a configured packet are checked against the packet's own inspection points.
    Each inspection stores a copy of the lines it was asked, so past records show the sheet as it was.</p>

<div class="footer">ForgeDesk · Fabrication inspection compliance audit · {{ $from }} to {{ $to }}</div>
</body>
</html>
