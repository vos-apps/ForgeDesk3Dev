<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $kind === 'fai' ? 'First Article Inspection' : 'QC Inspection' }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 9.5px; margin: 22px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .sub { color: #666; font-size: 9px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        .hdr td { border: 1px solid #999; padding: 6px 5px; height: 14px; }
        .hdr .k { width: 16%; background: #f1f1f1; font-weight: bold; font-size: 8.5px; }
        .sheet th { background: #555; color: #fff; padding: 4px; font-size: 8px; text-align: left; border: 1px solid #444; }
        .sheet td { border: 1px solid #aaa; padding: 6px 4px; vertical-align: top; }
        .sec td { background: #e9e9e9; font-weight: bold; font-size: 8.5px; padding: 3px 4px; }
        .box { display: inline-block; width: 9px; height: 9px; border: 1px solid #333; margin-right: 2px; vertical-align: middle; }
        .crit { color: #b42318; font-weight: bold; font-size: 7.5px; }
        .sign td { border: 1px solid #999; padding: 16px 5px 4px; font-size: 8px; color: #555; }
        .foot { margin-top: 10px; font-size: 7.5px; color: #777; }
    </style>
</head>
<body>
    <h1>{{ $kind === 'fai' ? 'FIRST ARTICLE INSPECTION' : 'FINISHED ELEVATION QC INSPECTION' }}{{ $type ? ' — '.$type->name : '' }}</h1>
    <div class="sub">
        @if ($kind === 'fai')
            Validates the first part cut from a CNC program the first time it runs on a job. Do not run production until it passes.
        @else
            For a line picked for QC. It cannot ship until this inspection passes.
        @endif
        Paper backup: enter the results in ForgeDesk afterwards.
    </div>

    <table class="hdr">
        @if ($kind === 'fai')
            <tr><td class="k">Program #</td><td></td><td class="k">Revision</td><td></td><td class="k">Machine</td><td></td></tr>
            <tr><td class="k">Job</td><td></td><td class="k">Work order</td><td></td><td class="k">Elevation</td><td></td></tr>
            <tr><td class="k">Part / profile</td><td></td><td class="k">Finish</td><td></td><td class="k">Operator</td><td></td></tr>
        @else
            <tr><td class="k">Job</td><td></td><td class="k">Work order</td><td></td><td class="k">Elevation</td><td></td></tr>
            <tr><td class="k">Type</td><td>{{ $type?->name }}</td><td class="k">Quantity</td><td></td><td class="k">Unit checked</td><td></td></tr>
        @endif
    </table>
    <br>

    <table class="sheet">
        <thead><tr><th style="width:38%">Check</th><th style="width:22%">Nominal / Actual</th><th style="width:16%">Result</th><th>Comment (required on a fail)</th></tr></thead>
        <tbody>
        @foreach ($criteria->groupBy(fn ($c) => $c->section ?: 'General') as $section => $rows)
            <tr class="sec"><td colspan="4">{{ $section }}</td></tr>
            @foreach ($rows as $c)
                <tr>
                    <td>{{ $c->label }} @if ($c->critical)<span class="crit">CRITICAL</span>@endif @if ($c->photo_required)<span class="crit">PHOTO</span>@endif</td>
                    <td>
                        @if ($c->input_type === 'measurement')
                            Nom ______ Act ______ {{ $c->unit }}<br><span style="font-size:7.5px;color:#666">Tol +{{ rtrim(rtrim(number_format((float) $c->tol_plus, 4), '0'), '.') }} / −{{ rtrim(rtrim(number_format((float) ($c->tol_minus ?? $c->tol_plus), 4), '0'), '.') }}</span>
                        @elseif ($c->input_type === 'text')
                            ____________________
                        @endif
                    </td>
                    <td><span class="box"></span>Pass &nbsp;<span class="box"></span>Fail &nbsp;<span class="box"></span>N/A</td>
                    <td></td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
    <br>
    <table class="sign">
        <tr><td style="width:34%">Overall: <span class="box"></span> PASS &nbsp; <span class="box"></span> FAIL</td><td>Inspector (print)</td><td>Signature</td><td style="width:18%">Date / time</td></tr>
    </table>
    <div class="foot">ForgeDesk · printed {{ now()->format('M j, Y') }}</div>
</body>
</html>
