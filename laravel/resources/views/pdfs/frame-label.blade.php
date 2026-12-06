<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@php
  // 4in wide label stock, 3in or 6in tall. Same look as the door labels: fill vs outline shows the hand.
  $tall = $height > 216;
  $perColumn = $tall ? 10 : 5;
  $rowHeight = $tall ? 25 : 17;

  $items = $label['items'];
  if (count($items) > $perColumn * 2) {
      $more = count($items) - ($perColumn * 2 - 1);
      $items = [...array_slice($items, 0, $perColumn * 2 - 1), ['text' => "+ {$more} more", 'detail' => 'see the frame sheet']];
  }
  $columns = count($items) > $perColumn ? 2 : 1;
  $rows = (int) ceil(count($items) / $columns);
  $textWidth = $columns === 2 ? 113 : 245;
  $textSize = $tall && $columns === 1 ? 12 : 8.5;

  // Bold caps run ~0.8em wide: shrink to fit one line, then fall back to wrapped small text.
  $fit = 130 / (max(1, mb_strlen($label['tag'])) * 0.8);
  $tagSize = $fit >= 16 ? min(40, $fit) : 15;
@endphp
<style>
  @page { size: 288pt {{ $height }}pt; margin: 0; }
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: DejaVu Sans, Helvetica, sans-serif; color: #000; }
  .page { position: relative; width: 264pt; height: {{ $height - 20 }}pt; padding: 10pt 12pt; overflow: hidden; }
  .job { border-bottom: 1.5pt solid #000; padding-bottom: 3pt; height: 15pt; overflow: hidden; white-space: nowrap; }
  table.id { width: 264pt; margin-top: 2pt; border-collapse: collapse; table-layout: fixed; }
  table.id td { height: 48pt; vertical-align: middle; overflow: hidden; }
  .tag { font-weight: bold; }
  td.hand { width: 126pt; text-align: right; }
  .badge { display: inline-block; border: 2.5pt solid #000; padding: 1pt 8pt 3pt; font-weight: bold; line-height: 1.1; white-space: nowrap; }
  .badge.l { background: #000; color: #fff; }
  .note { font-size: 10pt; font-weight: bold; }
  table.chk { width: 264pt; margin-top: 2pt; border-collapse: collapse; }
  table.chk td { height: {{ $rowHeight }}pt; vertical-align: middle; border-bottom: .5pt solid #999; white-space: nowrap; overflow: hidden; line-height: 1; }
  .text { font-size: {{ $textSize }}pt; font-weight: bold; }
  .detail { font-size: 7pt; }
  .sq { display: inline-block; width: 11pt; height: 11pt; border: 1.75pt solid #000; }
  .sign { position: absolute; left: 12pt; bottom: 8pt; font-size: 11pt; }
  .line { display: inline-block; width: 218pt; border-bottom: 1.5pt solid #000; height: 12pt; }
</style>
</head>
<body>
  <div class="page">
    <div class="job" style="font-size: {{ round(max(7, min(10, 262 / (max(1, mb_strlen($label['job'])) * 0.6))), 1) }}pt;">{{ $label['job'] }}</div>
    <table class="id">
      <tr>
        <td><div class="tag" style="font-size: {{ round($tagSize, 1) }}pt; {{ $fit >= 16 ? 'line-height: 1; white-space: nowrap;' : 'line-height: 1.05;' }}">{{ $label['tag'] }}</div></td>
        <td class="hand">
          <span class="badge {{ $label['solid'] ? 'l' : '' }}" style="font-size: {{ round(min(21, 100 / (max(1, mb_strlen($label['badge'])) * 0.75)), 1) }}pt;">{{ $label['badge'] }}</span>
          @if ($label['note'])<div class="note">{{ $label['note'] }}</div>@endif
        </td>
      </tr>
    </table>
    @if ($items)
      <table class="chk">
        @for ($r = 0; $r < $rows; $r++)
          <tr>
            @for ($c = 0; $c < $columns; $c++)
              @php $item = $items[$r + $c * $rows] ?? null; @endphp
              {{-- dompdf only honors column widths set inline on every cell. --}}
              <td style="width: 19pt;">@if ($item)<span class="sq"></span>@endif</td>
              <td style="width: {{ $textWidth }}pt;">@if ($item)<div class="text">{{ mb_strimwidth($item['text'], 0, (int) ($textWidth / ($textSize * 0.68)), '…') }}</div><div class="detail">{{ mb_strimwidth($item['detail'], 0, (int) ($textWidth / 4.3), '…') }}</div>@endif</td>
            @endfor
          </tr>
        @endfor
      </table>
    @endif
    <div class="sign">Initial <span class="line"></span></div>
  </div>
</body>
</html>
