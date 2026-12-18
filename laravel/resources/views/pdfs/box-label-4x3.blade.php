<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  /* 4in wide x 3in tall (288 x 216pt) box label: name across the top, parts left, QR right. */
  @page { size: 288pt 216pt; margin: 0; }
  * { margin: 0; padding: 0; }
  body { font-family: DejaVu Sans, Helvetica, sans-serif; color: #000; }
  .page { position: relative; width: 264pt; height: 196pt; padding: 10pt 12pt; overflow: hidden; }
  .path { font-size: 8pt; height: 11pt; overflow: hidden; white-space: nowrap; }
  .name { font-weight: bold; line-height: 1; height: 34pt; overflow: hidden; white-space: nowrap; border-bottom: 2pt solid #000; padding-bottom: 3pt; }
  .list { position: absolute; left: 12pt; top: 62pt; width: 170pt; height: 144pt; overflow: hidden; }
  table.parts { width: 170pt; border-collapse: collapse; table-layout: fixed; }
  table.parts th { font-size: 7.5pt; text-align: left; border-bottom: 1pt solid #000; padding-bottom: 1pt; }
  table.parts td { font-size: 11pt; line-height: 1; padding: 2pt 0; border-bottom: .5pt solid #999; white-space: nowrap; overflow: hidden; }
  table.parts .qty { text-align: right; font-weight: bold; font-size: 9.5pt; overflow: visible; }
  .pack { font-size: 7pt; font-weight: normal; line-height: 1; }
  .more, .empty { font-size: 8.5pt; margin-top: 3pt; }
  .qr { position: absolute; right: 12pt; top: 66pt; width: 84pt; height: 84pt; }
  .scan { position: absolute; right: 12pt; top: 154pt; width: 84pt; font-size: 8pt; text-align: center; }
</style>
</head>
<body>
<div class="page">
  <div class="path">{{ $path }}</div>
  @php
    $size = max(11, min(30, 262 / (max(1, mb_strlen($name)) * 0.66)));
  @endphp
  <div class="name" style="font-size: {{ round($size, 1) }}pt;">{{ $name }}</div>

  <div class="list">
    @if (count($items))
      <table class="parts">
        <tr><th style="width: 108pt;">PART NUMBER</th><th class="qty" style="width: 62pt; font-size: 7.5pt;">QTY</th></tr>
        @foreach ($items as $it)
          <tr><td style="font-size: {{ round(max(6.5, min(11, 106 / (max(1, mb_strlen($it['sku'])) * 0.78))), 1) }}pt;">{{ $it['sku'] }}</td><td class="qty">{{ $it['qty'] }}@if (! empty($it['pack']))<div class="pack">({{ $it['pack'] }})</div>@endif</td></tr>
        @endforeach
      </table>
      @if ($more > 0)<div class="more">+ {{ $more }} more — scan for all</div>@endif
    @else
      <div class="empty">No parts listed for this box.</div>
    @endif
  </div>

  <img class="qr" src="{{ $qr }}">
  <div class="scan">Scan for contents<br>{{ $code }}</div>
</div>
</body>
</html>
