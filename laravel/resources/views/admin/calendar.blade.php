{{-- Admin section: Company Calendar (holidays / meeting days; pane markup + script) --}}
                    <div class="tab-pane" id="tab-calendar" role="tabpanel">
                      <div class="d-flex align-items-center mb-3">
                        <h3 class="mb-0">Company Calendar</h3>
                        <button class="btn ms-auto me-2" data-permission="calendar.manage" onclick="calAddHolidays()"
                          title="New Year's Day, Memorial Day, July 4th, Labor Day, Thanksgiving and Christmas; Saturday holidays are observed Friday, Sunday ones Monday. This year's and next year's are added automatically."><i class="ti ti-calendar-star me-1"></i>Add holidays for <span id="calHolidayYear"></span></button>
                        <button class="btn btn-primary" data-permission="calendar.manage" onclick="calForm(null)"><i class="ti ti-plus me-1"></i>Add day</button>
                      </div>
      <div class="card">
        <div class="card-header gap-2 flex-wrap">
          <select class="form-select w-auto" id="calYear" onchange="calRender()" aria-label="Year"></select>
          <select class="form-select w-auto" id="calType" onchange="calRender()" aria-label="Type">
            <option value="">All types</option><option value="holiday">Holidays</option><option value="meeting">Meetings</option><option value="other">Other</option>
          </select>
          <span class="text-secondary small">These days are shaded on the Work Queue schedule and Shipping Queue. Work and shipments can still be scheduled on them.</span>
        </div>
        <div class="table-responsive">
          <table class="table card-table table-vcenter">
            <thead><tr><th>Date</th><th>Name</th><th>Type</th><th>Time</th><th>Marked on</th><th>Notes</th><th></th></tr></thead>
            <tbody id="calRows"><tr><td colspan="7" class="text-center text-muted py-4">Loading…</td></tr></tbody>
          </table>
        </div>
      </div>
                    </div>

@push('scripts')
@include('fleet._js')
@include('partials.company-calendar-js')
<script>
  let calEvents = [];
  const CAL_TYPES = { holiday: ['Holiday', 'purple'], meeting: ['Meeting', 'blue'], other: ['Other', 'secondary'] };
  const calYmd = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const calNice = s => new Date(s + 'T00:00:00').toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });

  async function calLoad() {
    calEvents = await flApi('/calendar-events');
    const sel = document.getElementById('calYear'), now = String(new Date().getFullYear());
    const keep = sel.value || now;
    const years = [...new Set([now, String(Number(now) + 1), ...calEvents.flatMap(e => [e.start_date.slice(0, 4), e.end_date.slice(0, 4)])])].sort();
    sel.innerHTML = flOpts(years, years.includes(keep) ? keep : now);
    calRender();
  }

  // Adds the year's observed company holidays; ones already listed, or deleted by hand, are skipped.
  async function calAddHolidays() {
    const year = Number(document.getElementById('calYear').value);
    const r = await flApi('/calendar-events/holidays', 'POST', { year });
    showNotification(r.added ? `Added ${r.added} holiday${r.added === 1 ? '' : 's'} for ${year}.` : `${year}'s holidays are already listed.`, 'success');
    await calLoad();
  }

  function calRender() {
    const year = document.getElementById('calYear').value, type = document.getElementById('calType').value;
    document.getElementById('calHolidayYear').textContent = year;
    const today = calYmd(new Date());
    const rows = calEvents.filter(e => e.start_date.slice(0, 4) <= year && e.end_date.slice(0, 4) >= year && (!type || e.type === type));
    document.getElementById('calRows').innerHTML = rows.map(e => `<tr class="${e.end_date < today ? 'text-secondary' : ''}">
      <td class="text-nowrap">${esc(calNice(e.start_date))}${e.end_date !== e.start_date ? ' – ' + esc(calNice(e.end_date)) : ''}</td>
      <td><i class="ti ti-${ccIcon(e)} me-1"></i>${esc(e.name)}</td>
      <td>${flBadge(...CAL_TYPES[e.type])}</td>
      <td class="text-nowrap">${ccIsPartial(e) ? 'Partial: ' + esc(ccHours(e)) : 'All day'}</td>
      <td>${[e.affects_work && 'Work queue', e.affects_shipping && 'Shipping queue'].filter(Boolean).join(', ') || '<span class="text-muted">List only</span>'}</td>
      <td class="text-wrap">${esc(e.notes || '')}</td>
      <td class="text-end text-nowrap" data-permission="calendar.manage">
        <button class="btn btn-sm btn-ghost-secondary" title="Edit" onclick="calForm(${e.id})"><i class="ti ti-edit"></i></button>
        <button class="btn btn-sm btn-ghost-secondary" title="Copy to next year" onclick="calForm(${e.id}, true)"><i class="ti ti-copy"></i></button>
        <button class="btn btn-sm btn-ghost-danger" title="Delete" onclick="calDelete(${e.id})"><i class="ti ti-trash"></i></button>
      </td></tr>`).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">Nothing listed for this year.</td></tr>';
    if (typeof applyActionPermissions === 'function') applyActionPermissions();
  }

  // Same date one year on (Feb 29 rolls to Mar 1). Floating holidays need their date adjusted.
  function calNextYear(s) { const d = new Date(s + 'T00:00:00'); d.setFullYear(d.getFullYear() + 1); return calYmd(d); }

  function calForm(id, copy = false) {
    const src = calEvents.find(e => e.id === id);
    const ev = src ? { ...src } : { name: '', type: 'holiday', start_date: '', end_date: '', start_quarter: 0, end_quarter: 3, affects_work: true, affects_shipping: true, notes: '' };
    if (copy) { ev.start_date = calNextYear(ev.start_date); ev.end_date = calNextYear(ev.end_date); }
    const isNew = !src || copy;
    const quarterOpts = (labels, sel) => labels.map((l, i) => `<option value="${i}" ${i === sel ? 'selected' : ''}>${l}</option>`).join('');
    const check = (name, label) => `<label class="form-check form-check-inline"><input type="checkbox" class="form-check-input" name="${name}" ${ev[name] ? 'checked' : ''}><span class="form-check-label">${label}</span></label>`;

    const form = flModal(isNew ? 'Add day' : 'Edit day',
      flField('name', 'Name', ev.name, 'text', 'maxlength="120" required', 'col-md-8') +
      flSelect('type', 'Type', Object.entries(CAL_TYPES).map(([k, v]) => `<option value="${k}" ${k === ev.type ? 'selected' : ''}>${v[0]}</option>`).join(''), 'col-md-4') +
      `<div class="col-12"><label class="form-check form-switch mb-0"><input type="checkbox" class="form-check-input" name="partial" ${ccIsPartial(ev) ? 'checked' : ''}><span class="form-check-label">Partial day</span></label></div>` +
      flField('start_date', 'Date', ev.start_date, 'date', 'required') +
      `<div class="col-md-6" data-full><label class="form-label">Through (optional)</label><input type="date" class="form-control" name="end_date" value="${ev.end_date !== ev.start_date ? ev.end_date : ''}"></div>` +
      `<div class="col-md-3" data-part><label class="form-label">From</label><select class="form-select" name="start_quarter">${quarterOpts(['Start of shift', 'After 2h', 'After 4h', 'After 6h'], ev.start_quarter)}</select></div>` +
      `<div class="col-md-3" data-part><label class="form-label">To</label><select class="form-select" name="end_quarter">${quarterOpts(['After 2h', 'After 4h', 'After 6h', 'End of shift'], ccIsPartial(ev) ? ev.end_quarter : 0)}</select></div>` +
      `<div class="col-12"><div class="form-label">Shade on</div>${check('affects_work', 'Work queue')}${check('affects_shipping', 'Shipping queue')}</div>` +
      flText('notes', 'Notes (e.g. actual meeting time)', ev.notes || '', 2),
      async f => {
        const d = flFormData(f), partial = d.partial;
        delete d.partial;
        d.end_date = partial ? d.start_date : (d.end_date || d.start_date);
        d.start_quarter = partial ? +d.start_quarter : 0;
        d.end_quarter = partial ? +d.end_quarter : 3;
        await flApi(isNew ? '/calendar-events' : `/calendar-events/${id}`, isNew ? 'POST' : 'PATCH', d);
        document.getElementById('calYear').value = d.start_date.slice(0, 4);
        await calLoad();
      });
    const toggle = () => {
      const partial = form.elements.partial.checked;
      form.querySelectorAll('[data-part]').forEach(x => x.classList.toggle('d-none', !partial));
      form.querySelectorAll('[data-full]').forEach(x => x.classList.toggle('d-none', partial));
    };
    form.elements.partial.addEventListener('change', toggle);
    toggle();
  }

  function calDelete(id) {
    const e = calEvents.find(x => x.id === id);
    flConfirm(`Delete "${e.name}" on ${calNice(e.start_date)}?`, async () => { await flApi(`/calendar-events/${id}`, 'DELETE'); await calLoad(); });
  }

  document.addEventListener('DOMContentLoaded', () => { calLoad().catch(() => {}); });
</script>
@endpush
