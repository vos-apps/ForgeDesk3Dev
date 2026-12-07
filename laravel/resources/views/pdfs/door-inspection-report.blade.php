@php
    $resultLabel = ['pass' => 'Pass', 'fail' => 'FAIL', 'na' => 'N/A'];
    $fmt = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('Y-m-d H:i') : '';
    $verifyLabel = fn ($i) => match ($i['verify_result'] ?? null) { 'ok' => 'OK — '.($i['verified_by'] ?? ''), 'issue' => 'ISSUE — '.($i['verified_by'] ?? ''), default => '' };
    // Detail pages: every point for one door or one work order; a job report keeps to the exceptions.
    $detailed = $scope !== 'job';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Door Inspections — {{ $title }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 9px; margin: 18px; color: #222; }
        .header { border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 12px; }
        .header h1 { margin: 0 0 3px 0; font-size: 16px; }
        .header .sub { font-size: 10px; color: #555; }
        h2 { font-size: 12px; margin: 14px 0 5px; border-bottom: 1px solid #999; padding-bottom: 2px; }
        h3 { font-size: 10.5px; margin: 12px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #555; color: #fff; padding: 3px 5px; text-align: left; font-size: 8px; border: 1px solid #444; }
        td { padding: 3px 5px; border: 1px solid #d5d5d5; font-size: 8.5px; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #f6f6f6; }
        .totals td { border: none; padding: 2px 14px 2px 0; font-size: 10px; background: none !important; }
        .totals b { font-size: 13px; }
        .fail { color: #b00020; font-weight: bold; }
        .ok { color: #1a7f37; font-weight: bold; }
        .muted { color: #777; }
        .num { white-space: nowrap; font-weight: bold; }
        .line { page-break-inside: avoid; }
        .note { font-style: italic; }
        .footer { margin-top: 16px; padding-top: 6px; border-top: 1px solid #ccc; font-size: 7px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>DOOR INSPECTION REPORT — {{ $title }}</h1>
        <div class="sub">
            @if ($job) Job {{ $job->job_number }} {{ $job->job_name }} · @endif
            Generated {{ now()->format('F j, Y H:i') }}
        </div>
    </div>

    <table class="totals"><tr>
        <td><b>{{ $totals['lines'] }}</b><br>lines</td>
        <td><b>{{ $totals['signed_off'] }}</b><br>signed off</td>
        <td><b>{{ $totals['outstanding'] }}</b><br>outstanding</td>
        <td><b>{{ $totals['corrected'] }}</b><br>failed &amp; corrected</td>
        <td><b>{{ $totals['verified'] }}</b><br>supervisor checked</td>
        <td><b>{{ $totals['issues'] }}</b><br>supervisor issues</td>
    </tr></table>

    @if ($scope === 'job' && $byWorkOrder->count() > 1)
        <h2>By work order</h2>
        <table>
            <thead><tr><th>Work Order</th><th>Lines</th><th>Signed Off</th><th>Outstanding</th><th>Failed &amp; Corrected</th><th>Supervisor Checked</th><th>Issues</th></tr></thead>
            <tbody>
            @foreach ($byWorkOrder as $woLines)
                @php
                    $woRows = $rows->whereIn('elevation_id', $woLines->pluck('id'));
                @endphp
                <tr>
                    <td>{{ $woLines->first()->workOrder?->releaseLabel() }}</td>
                    <td>{{ $woRows->count() }}</td>
                    <td>{{ $woRows->where('status', 'signed_off')->count() }}</td>
                    <td>{{ $woRows->where('status', '!=', 'signed_off')->count() }}</td>
                    <td>{{ $woRows->filter(fn ($r) => ($r['inspection']['corrected'] ?? 0) > 0)->count() }}</td>
                    <td>{{ $woRows->filter(fn ($r) => ($r['inspection']['verify_result'] ?? null) !== null)->count() }}</td>
                    <td>{{ $woRows->filter(fn ($r) => ($r['inspection']['verify_result'] ?? null) === 'issue')->count() }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($scope !== 'door')
        <h2>Lines</h2>
        <table>
            <thead><tr>@if ($scope === 'job')<th>Work Order</th>@endif<th>Tag</th><th>Type</th><th>Status</th><th>Points</th><th>Signed Off</th><th>Supervisor Check</th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php $i = $r['inspection']; @endphp
                <tr>
                    @if ($scope === 'job')<td>{{ $r['work_order'] }}</td>@endif
                    <td>{{ $r['tag'] }}</td>
                    <td>{{ $r['kind'] }}</td>
                    <td class="{{ $r['status'] === 'signed_off' ? 'ok' : '' }}">{{ $r['status_label'] }}</td>
                    <td>
                        @if ($i){{ $i['checked'] }}/{{ $i['total'] }}@if ($i['failed']) <span class="fail">· {{ $i['failed'] }} failing</span>@endif @if ($i['corrected']) · {{ $i['corrected'] }} corrected @endif @else <span class="muted">—</span>@endif
                    </td>
                    <td>@if ($i && $i['signed_off_by']){{ $i['signed_off_by'] }}<br><span class="muted">{{ $fmt($i['signed_off_at']) }}</span>@endif</td>
                    <td class="{{ ($i['verify_result'] ?? null) === 'issue' ? 'fail' : '' }}">{{ $i ? $verifyLabel($i) : '' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($detailed)
        <h2>{{ $scope === 'door' ? 'Inspection points' : 'Inspection points by line' }}</h2>
        @foreach ($lines as $line)
            @php $insp = $line->doorInspection; @endphp
            <div class="line">
                <h3>{{ $line->elevationType?->name }} {{ $line->elevation_tag }}@if ($insp?->sheet_title) <span class="muted">— {{ $insp->sheet_title }}</span>@endif</h3>
                @if (! $insp || $insp->items->isEmpty())
                    <div class="muted">{{ $insp ? 'No inspection points on this sheet.' : 'Not opened on the shop floor yet.' }}</div>
                @else
                    <table>
                        <thead><tr><th style="width:44%">Check</th><th>Should Be</th><th>Result</th><th>Checked By</th><th>When</th><th>Note</th></tr></thead>
                        <tbody>
                        @foreach ($insp->items as $item)
                            <tr>
                                <td>{{ $item->label }}</td>
                                <td class="num">{{ $item->expected }}</td>
                                <td class="{{ $item->result === 'fail' ? 'fail' : ($item->result === 'pass' ? 'ok' : '') }}">
                                    {{ $resultLabel[$item->result] ?? '—' }}@if ($item->ever_failed && $item->result !== 'fail') <span class="muted">(failed earlier)</span>@endif
                                </td>
                                <td>{{ $item->checkedBy?->name }}</td>
                                <td>{{ $item->checked_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</td>
                                <td class="note">{{ $item->note }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div style="margin-top:3px">
                        @if ($insp->isSignedOff())
                            Signed off by <b>{{ $insp->signedOffBy?->name }}</b> {{ $insp->signed_off_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}.
                        @else
                            <span class="muted">Not signed off ({{ $insp->checked_count }}/{{ $insp->total_count }} checked).</span>
                        @endif
                        @if ($insp->verify_result)
                            Supervisor check: <span class="{{ $insp->verify_result === 'issue' ? 'fail' : 'ok' }}">{{ $insp->verify_result === 'issue' ? 'ISSUE' : 'OK' }}</span>
                            by {{ $insp->verifierName() }} {{ $insp->verified_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}@if ($insp->verify_note) — <span class="note">{{ $insp->verify_note }}</span>@endif
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    @else
        @php
            $exceptions = $lines->flatMap(fn ($line) => ($line->doorInspection?->items ?? collect())
                ->filter(fn ($item) => $item->ever_failed || $item->result === 'fail' || $item->note)
                ->map(fn ($item) => ['line' => $line, 'item' => $item]));
            $issues = $lines->filter(fn ($line) => $line->doorInspection?->verify_result === 'issue');
        @endphp
        <h2>Exceptions</h2>
        @if ($exceptions->isEmpty() && $issues->isEmpty())
            <div class="muted">No failed points, notes or supervisor issues.</div>
        @else
            @if ($exceptions->isNotEmpty())
                <table>
                    <thead><tr><th>Work Order</th><th>Tag</th><th style="width:38%">Check</th><th>Should Be</th><th>Result</th><th>Checked By</th><th>Note</th></tr></thead>
                    <tbody>
                    @foreach ($exceptions as $x)
                        <tr>
                            <td>{{ $x['line']->workOrder?->releaseLabel() }}</td>
                            <td>{{ $x['line']->elevationType?->name }} {{ $x['line']->elevation_tag }}</td>
                            <td>{{ $x['item']->label }}</td>
                            <td class="num">{{ $x['item']->expected }}</td>
                            <td class="{{ $x['item']->result === 'fail' ? 'fail' : '' }}">{{ $resultLabel[$x['item']->result] ?? '—' }}@if ($x['item']->ever_failed && $x['item']->result !== 'fail') (failed earlier)@endif</td>
                            <td>{{ $x['item']->checkedBy?->name }}</td>
                            <td class="note">{{ $x['item']->note }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @foreach ($issues as $line)
                <div style="margin-top:4px"><span class="fail">Supervisor issue</span> — {{ $line->workOrder?->releaseLabel() }} {{ $line->elevationType?->name }} {{ $line->elevation_tag }}:
                    <span class="note">{{ $line->doorInspection->verify_note }}</span> ({{ $line->doorInspection->verifierName() }})</div>
            @endforeach
        @endif
    @endif

    <div class="footer">ForgeDesk · Door inspections are recorded on the shop floor display; the fabricator's sign-off is final.</div>
</body>
</html>
