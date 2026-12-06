<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $doc['title'] }}</title>
    <style>
        @page { margin: 0.45in 0.45in 0.5in; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #111; margin: 0; }
        .head { border-bottom: 2px solid #000; padding-bottom: 6px; margin-bottom: 8px; }
        .head h1 { font-size: 20px; margin: 0; }
        .head .job { font-size: 12px; font-weight: bold; margin-top: 1px; }
        .facts { margin-top: 5px; }
        .facts span { display: inline-block; margin: 0 14px 2px 0; }
        .facts b { font-size: 7.5px; color: #555; font-weight: normal; text-transform: uppercase; letter-spacing: .3px; }
        .notes { margin: 0 0 8px; padding: 5px 7px; border: 1px solid #bbb; white-space: pre-line; }
        h2 { font-size: 12px; margin: 12px 0 4px; padding-bottom: 2px; border-bottom: 1px solid #000; }
        h2 .sub { font-size: 9px; font-weight: normal; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th { font-size: 7.5px; font-weight: normal; color: #555; text-align: left; padding: 2px 6px 2px 0; border-bottom: 1px solid #999; white-space: nowrap; }
        td { padding: 3px 6px 3px 0; border-bottom: 1px solid #ddd; vertical-align: top; }
        .r { text-align: right; }
        .num { white-space: nowrap; font-weight: bold; }
        .box { display: inline-block; width: 10px; height: 10px; border: 1.2px solid #000; }
        .profile td { font-weight: bold; background: #eee; padding: 4px 6px; border-bottom: 1px solid #999; }
        .profile .sub { font-weight: normal; color: #444; }
        .cutlist { page-break-before: always; }
        .cutlist.first { page-break-before: auto; }
        .muted { color: #666; }
        .footer { position: fixed; bottom: -0.3in; left: 0; right: 0; font-size: 7.5px; color: #777; }
    </style>
</head>
<body>
    <div class="footer">{{ $doc['title'] }}{{ $doc['job'] ? ' · '.$doc['job'] : '' }} · printed {{ now()->format('M j, Y g:i A') }}</div>

    <div class="head">
        <h1>{{ $doc['title'] }}</h1>
        @if ($doc['job'])<div class="job">{{ $doc['job'] }}</div>@endif
        @if ($doc['facts'])
            <div class="facts">
                @foreach ($doc['facts'] as $label => $value)
                    <span><b>{{ $label }}</b><br>{{ $value }}</span>
                @endforeach
            </div>
        @endif
    </div>

    @if (!empty($doc['notes']))
        <div class="notes">{{ $doc['notes'] }}</div>
    @endif

    @isset($doc['elevations'])
        <h2>Elevations <span class="sub">({{ count($doc['elevations']) }})</span></h2>
        @if ($doc['elevations'])
            <table>
                <thead><tr><th style="width:14px"></th><th>Tag</th><th>Type</th><th class="r">Qty</th><th>Scope</th><th>Notes</th><th>Completed</th></tr></thead>
                <tbody>
                    @foreach ($doc['elevations'] as $e)
                        <tr>
                            <td><span class="box"></span></td>
                            <td class="num">{{ $e['tag'] }}</td>
                            <td>{{ $e['type'] }}</td>
                            <td class="r">{{ $e['qty'] }}</td>
                            <td>{{ $e['scope'] }}</td>
                            <td>{{ $e['notes'] }}</td>
                            <td class="muted">{{ $e['done'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="muted">No elevations.</p>
        @endif
    @endisset

    @foreach ($doc['cut_lists'] as $i => $list)
        <div class="cutlist {{ $i === 0 && !isset($doc['elevations']) ? 'first' : '' }}">
            <h2>Cut list — {{ $list['name'] }} <span class="sub">({{ $list['pieces'] }} pieces)</span></h2>
            @if ($list['groups'])
                <table>
                    <thead><tr><th style="width:14px"></th><th class="r" style="width:30px">Qty</th><th class="r" style="width:70px">Length</th><th style="width:70px">Angles</th><th style="width:90px">Tag</th><th>Description</th></tr></thead>
                    @foreach ($list['groups'] as $g)
                        <tbody style="page-break-inside: avoid">
                            <tr class="profile"><td colspan="6">{{ $g['name'] }}@if ($g['finish']) <span class="sub">· {{ $g['finish'] }}</span>@endif <span class="sub">· {{ $g['pieces'] }} pcs</span></td></tr>
                            @foreach ($g['rows'] as $r)
                                <tr>
                                    <td><span class="box"></span></td>
                                    <td class="r num">{{ $r['qty'] }}</td>
                                    <td class="r num">{{ $r['length'] }}</td>
                                    <td>{{ $r['angles'] }}</td>
                                    <td>{{ $r['tag'] }}</td>
                                    <td>{{ $r['description'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            @else
                <p class="muted">No items.</p>
            @endif
        </div>
    @endforeach

    @if (isset($doc['elevations']) && !$doc['cut_lists'])
        <h2>Cut lists</h2>
        <p class="muted">No cut lists are linked to this work order.</p>
    @endif
</body>
</html>
