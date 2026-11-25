<script>
  // Company holidays / meeting days, shared by the queues and the calendar page. Quarters are 2h blocks
  // of the shift. These only mark time; nothing here prevents scheduling on it.
  const ccEventsOn = (events, day, scope) => (events || []).filter(e => e.start_date <= day && e.end_date >= day && (!scope || e['affects_' + scope]));
  const ccIsPartial = e => e.start_quarter > 0 || e.end_quarter < 3;
  const ccHours = e => ccIsPartial(e) ? `hours ${e.start_quarter * 2}–${(e.end_quarter + 1) * 2}` : 'all day';
  const ccText = e => e.name + (ccIsPartial(e) ? ` (${ccHours(e)})` : '');
  const ccIcon = e => ({ holiday: 'confetti', meeting: 'users-group' }[e.type] || 'calendar-event');
  const ccQuarterBlocked = (events, day, q, scope) => ccEventsOn(events, day, scope).some(e => q >= e.start_quarter && q <= e.end_quarter);
  // Hatched overlay for a cell whose width is one day: one strip per run of blocked quarters
  function ccStrips(events, day, scope) {
    let html = '';
    for (let q = 0; q < 4; q++) {
      if (!ccQuarterBlocked(events, day, q, scope)) continue;
      let end = q;
      while (end < 3 && ccQuarterBlocked(events, day, end + 1, scope)) end++;
      html += `<span class="cc-strip" style="left:${q * 25}%;width:${(end - q + 1) * 25}%"></span>`;
      q = end;
    }
    return html;
  }
</script>
<style>
  .cc-hatch.cc-hatch, .cc-strip { background-image:repeating-linear-gradient(135deg, rgba(174,62,201,.22) 0, rgba(174,62,201,.22) 4px, transparent 4px, transparent 9px); -webkit-print-color-adjust:exact; print-color-adjust:exact; }
  .cc-strip { position:absolute; top:0; bottom:0; pointer-events:none; }
  .cc-tag { display:block; font-size:.68rem; font-weight:600; line-height:1.2; color:#ae3ec9; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
</style>
