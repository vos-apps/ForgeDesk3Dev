<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  /* 4in wide x 3in tall (288 x 216pt), one door leaf per page. Hand = fill vs outline so it reads on thermal. */
  @page { size: 288pt 216pt; margin: 0; }
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: DejaVu Sans, Helvetica, sans-serif; color: #000; }
  .page { position: relative; width: 264pt; height: 196pt; padding: 10pt 12pt; page-break-after: always; overflow: hidden; }
  .page.last { page-break-after: auto; }
  .job { font-size: 10pt; border-bottom: 1.5pt solid #000; padding-bottom: 3pt; height: 15pt; overflow: hidden; white-space: nowrap; }
  table.id { width: 264pt; margin-top: 4pt; border-collapse: collapse; table-layout: fixed; }
  table.id td { height: 50pt; vertical-align: middle; overflow: hidden; }
  .tag { font-weight: bold; line-height: 1; }
  td.hand { width: 126pt; text-align: right; }
  .badge { display: inline-block; border: 2.5pt solid #000; padding: 1pt 8pt 3pt; font-size: 21pt; font-weight: bold; line-height: 1.1; white-space: nowrap; }
  .badge.l { background: #000; color: #fff; }
  .badge.r { background: #fff; color: #000; }
  .inswing { font-size: 10pt; font-weight: bold; }
  table.chk { width: 264pt; margin-top: 4pt; border-collapse: collapse; }
  table.chk td { height: 21pt; font-size: 11.5pt; vertical-align: middle; border-bottom: .5pt solid #999; white-space: nowrap; overflow: hidden; }
  .sq { display: inline-block; width: 11pt; height: 11pt; border: 1.75pt solid #000; }
  .sign { position: absolute; left: 12pt; bottom: 10pt; font-size: 11pt; }
  .line { display: inline-block; width: 218pt; border-bottom: 1.5pt solid #000; height: 12pt; }
</style>
</head>
<body>
@foreach ($labels as $l)
  <div class="page {{ $loop->last ? 'last' : '' }}">
    {{-- The WO number is at the end, so shrink long job lines rather than cut them off. --}}
    <div class="job" style="font-size: {{ round(max(7, min(10, 262 / (max(1, mb_strlen($l['job'])) * 0.6))), 1) }}pt;">{{ $l['job'] }}</div>
    @php
      // Bold caps run ~0.8em wide: shrink to fit one line, then fall back to wrapped small text.
      $hasHand = $l['hand'] || $l['inswing'];
      $fit = ($hasHand ? 130 : 262) / (max(1, mb_strlen($l['door'])) * 0.8);
      $tagSize = $fit >= 16 ? min(40, $fit) : 15;
    @endphp
    <table class="id">
      <tr>
        <td><div class="tag" style="font-size: {{ round($tagSize, 1) }}pt; {{ $fit >= 16 ? 'white-space: nowrap;' : 'line-height: 1.05;' }}">{{ $l['door'] }}</div></td>
        @if ($hasHand)
          <td class="hand">
            @if ($l['hand'])
              <span class="badge {{ strtolower($l['side']) }}">{{ $l['hand'] }}{{ $l['pair'] ? '-PAIR' : '' }}</span>
            @endif
            @if ($l['inswing'])<div class="inswing">INSWING</div>@endif
          </td>
        @endif
      </tr>
    </table>
    {{-- Two columns, read down then across: the longest list (8 items) takes four rows. --}}
    @php $rows = (int) ceil(count($l['items']) / 2); @endphp
    <table class="chk">
      @for ($r = 0; $r < $rows; $r++)
        <tr>
          @foreach ([$l['items'][$r] ?? null, $l['items'][$r + $rows] ?? null] as $item)
            {{-- dompdf only honors column widths set inline on every cell. --}}
            <td style="width: 19pt;">@if ($item)<span class="sq"></span>@endif</td><td style="width: 113pt;">{{ $item }}</td>
          @endforeach
        </tr>
      @endfor
    </table>
    <div class="sign">Initial <span class="line"></span></div>
  </div>
@endforeach
</body>
</html>
