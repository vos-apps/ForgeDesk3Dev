@extends('layouts.app')

@section('title', 'Shipping Queue - ForgeDesk')

@section('styles')
.sq-grid { display:grid; grid-template-columns:repeat(7, minmax(150px, 1fr)); gap:6px; min-width:1100px; }
.sq-head { text-align:center; font-weight:600; padding:.25rem; background:var(--tblr-bg-surface-secondary); border-radius:var(--tblr-border-radius-sm); }
.sq-head.today { background:var(--tblr-primary-lt); }
.sq-day { min-height:9rem; padding:4px; border:1px solid var(--tblr-border-color); border-radius:var(--tblr-border-radius-sm); background:var(--tblr-bg-surface); }
.sq-day.weekend { background:var(--tblr-bg-surface-secondary); }
.sq-day.today { background:var(--tblr-primary-lt); }
.sq-day.past { background:var(--tblr-bg-surface-secondary); }
.sq-event { margin-bottom:4px; padding:.15rem .35rem; border:1px solid #ae3ec9; border-radius:var(--tblr-border-radius-sm); background-color:var(--tblr-bg-surface); font-size:.75rem; font-weight:600; line-height:1.2; }
.sq-day.drop-hover, .sq-panel.drop-hover { outline:2px dashed var(--tblr-primary); outline-offset:-2px; background:var(--tblr-primary-lt); }
.sq-card { display:block; padding:.3rem .45rem; margin-bottom:4px; border:1px solid var(--tblr-border-color); border-left:4px solid var(--tblr-secondary); border-radius:var(--tblr-border-radius-sm); background:var(--tblr-bg-surface); color:inherit; text-decoration:none; font-size:.8rem; line-height:1.25; }
.sq-card[draggable=true] { cursor:grab; }
/* An elevation on the load is still waiting on a QC inspection: orange hash marks (shipping is not held) */
.sq-card.qc-pending { background-image:repeating-linear-gradient(135deg, rgba(247,103,7,.22) 0 6px, transparent 6px 12px); box-shadow: inset 0 0 0 1px rgba(247,103,7,.55); }
.sq-card.dragging { opacity:.35; }
.sq-marker { height:3px; margin:-1px 0 2px; border-radius:2px; background:var(--tblr-primary); pointer-events:none; }
.sq-card.st-draft { border-left-color:var(--tblr-secondary); }
.sq-card.st-pre_check_done { border-left-color:var(--tblr-blue); }
.sq-card.st-shipped { border-left-color:var(--tblr-cyan); }
.sq-card.st-awaiting_verification { border-left-color:var(--tblr-orange); }
.sq-card.st-delivered { border-left-color:var(--tblr-success); }
.sq-card.st-delivered_issues { border-left-color:var(--tblr-danger); }
.sq-card.late { background:var(--tblr-danger-lt); }
/* Collected by the customer or another carrier: not our truck, so it reads differently at a glance. */
.sq-card.pickup { border-style:dashed; border-left-style:solid; border-left-color:var(--tblr-teal); background:var(--tblr-teal-lt); }
.sq-card.pickup .sq-pickup { color:var(--tblr-teal); font-weight:600; }
.sq-card.late.pickup { background:var(--tblr-danger-lt); }
.sq-card strong, .sq-card small { display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.sq-card small { color:var(--tblr-secondary-color); }
.sq-card.req { border-style:dashed; border-left-style:dashed; border-left-color:var(--tblr-yellow); background:var(--tblr-yellow-lt); cursor:context-menu; }
.sq-card.req[draggable=true] { cursor:grab; }
.sq-ctx { position:fixed; z-index:2000; min-width:12rem; padding:.25rem 0; background:var(--tblr-bg-surface); border:1px solid var(--tblr-border-color); border-radius:var(--tblr-border-radius); box-shadow:var(--tblr-box-shadow-dropdown, 0 4px 16px rgba(0,0,0,.2)); }
.sq-ctx a { display:block; padding:.35rem .9rem; color:inherit; text-decoration:none; font-size:.875rem; }
.sq-ctx a:hover { background:var(--tblr-bg-surface-secondary); }
.sq-panel { padding:.5rem; border:1px dashed var(--tblr-border-color); border-radius:var(--tblr-border-radius-sm); margin-bottom:.75rem; }
.sq-panel .cards { display:flex; flex-wrap:wrap; gap:6px; }
.sq-panel .cards .sq-card { width:14rem; margin:0; }
@endsection

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Shipping</div>
          <h2 class="page-title">Shipping Queue</h2>
        </div>
        <div class="col-auto ms-auto d-flex gap-2 align-items-center">
          <span class="text-muted small" id="sq-updated"></span>
          <a class="btn btn-outline-secondary" href="/shipments"><i class="ti ti-list me-1"></i>All shipments</a>
          <button class="btn btn-primary" data-permission="shipments.manage" onclick="shipmentForm(null)"><i class="ti ti-plus me-1"></i>New shipment</button>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
        <button class="btn btn-sm btn-outline-secondary" onclick="sqShift(-7)"><i class="ti ti-chevron-left"></i></button>
        <input type="date" id="sq-start" class="form-control form-control-sm" style="width:auto" onchange="sqLoad()">
        <button class="btn btn-sm btn-outline-secondary" onclick="sqShift(7)"><i class="ti ti-chevron-right"></i></button>
        <button class="btn btn-sm btn-outline-secondary" onclick="sqToday()">Today</button>
        <input type="text" id="sq-search" class="form-control form-control-sm" style="width:14rem" placeholder="Search shipment, job, WO, destination…" oninput="sqRender(); sqRemember()" autocomplete="off">
        <span class="text-secondary small ms-2">Drag a shipment onto a day to set its ship date, or onto "Not scheduled" to clear it. Drag up or down within a day to set the order. Shipments that have left can only be reordered within their day. Right-click a day to request a shipment; dashed yellow cards are requests awaiting approval. <span id="sq-help-approval" class="d-none">Your date changes are sent to a manager or admin for approval; drag a pending move back to its original spot to cancel it.</span> Purple marks holidays and meetings.</span>
      </div>
    </div>
  </div>

  <div class="page-body">
    <div class="container-xl">
      <div id="sq-late"></div>
      <div id="sq-unsched"></div>
      <div class="table-responsive"><div id="sq-body"></div></div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
@include('fleet._js')
@include('shipments._js')
@include('partials.company-calendar-js')
<script>
let sqRows = [], sqReqs = [], sqEvents = [];
let sqDragId = null;
let sqBeforeId = null;    // card the dragged one would land ahead of; null = end of the day

const ymd = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const parseYmd = s => new Date(s + 'T00:00:00');
function mondayOf(d) { const x = new Date(d); x.setHours(0, 0, 0, 0); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; }
function sqShift(n) { const el = document.getElementById('sq-start'); const d = parseYmd(el.value); d.setDate(d.getDate() + n); el.value = ymd(d); sqLoad(); }
function sqToday() { document.getElementById('sq-start').value = ymd(mondayOf(new Date())); sqLoad(); }
function sqDays() { const m = parseYmd(document.getElementById('sq-start').value); return Array.from({ length: 14 }, (_, i) => { const d = new Date(m); d.setDate(d.getDate() + i); return ymd(d); }); }

/**
 * The week shown and the search live in the URL (?start=YYYY-MM-DD&q=…), so reloading, sharing the link, or
 * coming back from a shipment opens the queue where it was. The shipment page's "Back to queue" uses the URL
 * kept here for this tab.
 */
function sqRemember() {
  const params = new URLSearchParams();
  const start = document.getElementById('sq-start').value;
  const q = document.getElementById('sq-search').value.trim();
  if (start && start !== ymd(mondayOf(new Date()))) params.set('start', start);
  if (q) params.set('q', q);
  const url = location.pathname + (params.toString() ? '?' + params : '');
  history.replaceState(null, '', url);
  try { sessionStorage.setItem('fd.shippingQueueUrl', url); } catch (e) { /* storage off: the link falls back to the shipment's week */ }
}
(function sqRestore() {
  const params = new URLSearchParams(location.search);
  const start = params.get('start');
  if (start && /^\d{4}-\d{2}-\d{2}$/.test(start)) document.getElementById('sq-start').value = start;
  if (params.get('q')) document.getElementById('sq-search').value = params.get('q');
})();

async function sqLoad(fromPoll) {
  if (fromPoll === true && sqDragId) return;       // never redraw mid-drag
  const el = document.getElementById('sq-start');
  if (!el.value) el.value = ymd(mondayOf(new Date()));
  if (fromPoll !== true) sqRemember();
  const days = sqDays();
  try {
    const d = await authenticatedFetch(`/shipments/queue?from=${days[0]}&to=${days[13]}`);
    sqRows = d.shipments;
    try { sqReqs = await authenticatedFetch('/shipment-requests?status=pending'); } catch (e) { sqReqs = []; }
    try { sqEvents = await authenticatedFetch(`/calendar-events?from=${days[0]}&to=${days[13]}`); } catch (e) { sqEvents = []; }
    document.getElementById('sq-updated').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    sqRender();
  } catch (e) { console.error(e); }
}

function sqVisible(r) {
  const q = document.getElementById('sq-search').value.trim();
  return fdSearch.match(q, r.shipment_number, r.jobs.map(j => j.job_name + ' ' + j.job_number).concat(r.custom_jobs || []), r.work_orders, r.destination, r.dropoff_name, r.loads.map(l => l.type.name));
}

function sqCard(r, late) {
  const move = sqMoveFor(r.id);
  const checks = [r.pre_result ? `<i class="ti ti-clipboard-check ${r.pre_result === 'fail' ? 'text-danger' : 'text-success'}" title="Pre-check ${r.pre_result}"></i>` : '',
    r.post_result ? `<i class="ti ti-truck-delivery ${r.post_result === 'pass' ? 'text-success' : 'text-danger'}" title="Delivery check ${r.post_result}"></i>` : ''].join(' ');
  // Dated cards can always be dragged to re-sequence their day; only movable ones can change date.
  const inDay = r.ship_date && !late;
  const draggable = sqNeedsApproval() ? (r.movable && (!move || move.mine)) || (inDay && sqCanMove()) : (r.movable || inDay) && sqCanMove();
  // Only here when the requested date is off screen; otherwise the pending card on that date stands in for this one.
  const pickup = r.pickup_by_others || r.status === 'picked_up';
  return `<a class="sq-card st-${r.status}${pickup ? ' pickup' : ''}${late ? ' late' : ''}${move ? ' req' : ''}${r.qc_pending ? ' qc-pending' : ''}" data-id="${r.id}" href="/shipments/${r.id}" ${draggable ? sqDragAttrs(r.id) : ''}${move ? ` oncontextmenu="sqReqMenu(event, ${move.id})"` : ''}
      title="${esc(r.shipment_number)} — ${esc(sqName(r) || 'No job')}${r.destination ? ' — ' + esc(r.destination) : ''}${r.qc_pending ? ` — ${r.qc_pending} elevation${r.qc_pending > 1 ? 's' : ''} waiting on QC inspection` : ''}">
    <strong>${esc(sqTitle(r))}${r.trip ? ' · ' + esc(r.trip) : ''} <span class="float-end">${checks}</span></strong>
    <small>${r.loads.map(l => esc(l.type.name)).join(', ')}${r.destination ? ' · ' + esc(r.destination) : ''}</small>
    ${pickup
      ? `<small class="sq-pickup"><i class="ti ti-building-store me-1"></i>${r.status === 'picked_up' ? 'Picked up' + (r.picked_up_by ? ' by ' + esc(r.picked_up_by) : ' by others') : 'Pickup by others' + (r.picked_up_by ? ': ' + esc(r.picked_up_by) : '')}</small>`
      : `<small>${shStatusText(r.status)}</small>`}${move ? `<small class="fw-bold"><i class="ti ti-hourglass-high me-1"></i>Move to ${esc(sqShortDate(move.requested_date))} pending</small>` : ''}</a>`;
}
// Card title: "WO# - Job name" (job names, or the custom delivery name, else the drop-off); the SHP # only when there's nothing.
const sqNames = r => (r.jobs || []).map(j => j.job_name).concat(r.custom_jobs || []);
const sqName = r => sqNames(r).join(', ') || r.dropoff_name || '';
const sqTitle = r => [(r.work_orders || []).join(', '), sqName(r)].filter(Boolean).join(' - ') || r.shipment_number;
const sqDragAttrs = id => `draggable="true" ondragstart="sqDragStart(event, ${id})" ondragend="sqDragEnd(event)"`;
const sqShortDate = d => d ? parseYmd(d).toLocaleDateString([], { month: 'short', day: 'numeric' }) : 'not scheduled';
const shStatusText = s => (SH.STATUS[s] || [s])[0];
const sqCanMove = () => typeof hasPermission !== 'function' || hasPermission('shipments.manage');
// Can request shipments but not approve them: every date change is a request.
const sqNeedsApproval = () => sqCan('shipments.request') && !sqCan('shipments.approve');
const sqMoveFor = id => sqReqs.find(q => q.kind === 'reschedule' && q.shipment_id === id);
// A pending move whose new date is on screen is drawn there instead of where the shipment still sits.
const sqMovedAway = r => sqDays().includes(sqMoveFor(r.id)?.requested_date);

function sqRender() {
  const todayStr = ymd(new Date());
  const days = sqDays();
  const rows = sqRows.filter(r => sqVisible(r) && !sqMovedAway(r));
  document.getElementById('sq-help-approval').classList.toggle('d-none', !sqNeedsApproval());
  const late = rows.filter(r => r.ship_date && r.ship_date < days[0]);
  const unsched = rows.filter(r => !r.ship_date);
  const unschedReqs = sqReqs.filter(r => r.kind !== 'reschedule' && !r.requested_date && sqReqVisible(r));
  const byDay = {};
  rows.filter(r => r.ship_date && r.ship_date >= days[0]).forEach(r => (byDay[r.ship_date] ||= []).push(r));

  document.getElementById('sq-late').innerHTML = late.length ? `<div class="sq-panel border-danger"><div class="subheader text-danger mb-1">Past due — not shipped (${late.length}) · drag onto a day to reschedule</div><div class="cards">${late.map(r => sqCard(r, true)).join('')}</div></div>` : '';
  document.getElementById('sq-unsched').innerHTML = `<div class="sq-panel" ondragover="sqOver(event)" ondragleave="sqLeave(event)" ondrop="sqDrop(event, null)">
    <div class="subheader mb-1">Not scheduled (${unsched.length + unschedReqs.length}) <span class="text-secondary fw-normal">· drop here to clear the ship date</span></div>
    <div class="cards">${unsched.map(r => sqCard(r)).join('') + unschedReqs.map(sqReqCard).join('') || '<span class="text-muted small">Nothing waiting for a date.</span>'}</div></div>`;

  const dayLabel = d => { const dt = parseYmd(d); return `${dt.toLocaleDateString([], { weekday: 'short' })} <span class="fw-normal">${dt.toLocaleDateString([], { month: 'short', day: 'numeric' })}</span>`; };
  // Holidays / meetings: all-day ones hatch the whole day, partial ones only their label. Days stay usable.
  const dayEvents = d => ccEventsOn(sqEvents, d, 'shipping');
  const eventTags = d => dayEvents(d).map(e => `<div class="sq-event${ccIsPartial(e) ? ' cc-hatch' : ''}" title="${esc(ccText(e) + (e.notes ? ' — ' + e.notes : ''))}"><i class="ti ti-${ccIcon(e)} me-1"></i>${esc(ccText(e))}</div>`).join('');
  const week = (ds, n) => `<div class="sq-grid mb-3">${ds.map(d => `<div class="sq-head${d === todayStr ? ' today' : ''}">${n === 0 && d === ds[0] ? 'This ' : ''}${dayLabel(d)}</div>`).join('')}${ds.map(d => {
    const wk = [0, 6].includes(parseYmd(d).getDay());
    const closed = dayEvents(d).some(e => !ccIsPartial(e));
    return `<div data-day="${d}" class="sq-day${closed ? ' cc-hatch' : ''}${wk ? ' weekend' : ''}${d === todayStr ? ' today' : d < todayStr ? ' past' : ''}" ondragover="sqOver(event)" ondragleave="sqLeave(event)" ondrop="sqDrop(event, '${d}')" oncontextmenu="sqDayMenu(event, '${d}')">${eventTags(d)}${(byDay[d] || []).map(r => sqCard(r)).join('')}${reqsOn(d).map(sqReqCard).join('')}</div>`;
  }).join('')}</div>`;
  document.getElementById('sq-body').innerHTML = week(days.slice(0, 7), 0) + week(days.slice(7), 1);
  if (typeof applyActionPermissions === 'function') applyActionPermissions();
}

// ---- shipping requests ----
const sqCan = p => typeof hasPermission !== 'function' || hasPermission(p);
const reqsOn = d => sqReqs.filter(r => r.requested_date === d && sqReqVisible(r));
function sqReqVisible(r) {
  const q = document.getElementById('sq-search').value.trim();
  if (r.kind === 'reschedule') {
    const row = sqRows.find(x => x.id === r.shipment_id);
    return row ? sqVisible(row) : fdSearch.match(q, r.shipment?.shipment_number, reqJob(r), reqDest(r), reqTypes(r));
  }
  return fdSearch.match(q, reqJob(r), r.destination, r.type_names);
}
// A reschedule is described by the shipment it moves; a new request carries its own details.
const reqJob = r => {
  if (r.kind === 'reschedule') return (r.shipment?.jobs || []).map(j => `${j.job_name} (${j.job_number})`).concat(r.shipment?.custom_jobs || []).join(', ') || 'No job';
  if ((r.jobs || []).length) return r.jobs.map(j => `${j.job_name} (${j.job_number})`).join(', ');
  return r.job ? `${r.job.job_name} (${r.job.job_number})` : (r.custom_job || 'No job');
};
const reqDest = r => (r.kind === 'reschedule' ? r.shipment?.destination : r.destination) || '';
const reqTypes = r => r.kind === 'reschedule' ? (r.shipment?.loads || []).map(l => l.type.name) : (r.load_lines || r.type_names || []);
const reqFromField = r => r.source === 'field';
function sqReqCard(r) {
  if (r.kind === 'reschedule') {
    const drag = sqNeedsApproval() && r.mine;
    return `<div class="sq-card req" ${drag ? sqDragAttrs(r.shipment_id) : ''} oncontextmenu="sqReqMenu(event, ${r.id})" onclick="sqReqDetail(${r.id})" title="Reschedule request, awaiting approval">
      <strong><i class="ti ti-hourglass-high me-1"></i>${esc(sqTitle(sqRows.find(x => x.id === r.shipment_id) || { ...r.shipment, work_orders: [] }) || '')} · Pending</strong>
      <small>${esc(reqTypes(r).join(', '))}${reqDest(r) ? ' · ' + esc(reqDest(r)) : ''}</small>
      <small>Moved from ${esc(sqShortDate(r.previous_date))}</small></div>`;
  }
  return `<div class="sq-card req" oncontextmenu="sqReqMenu(event, ${r.id})" onclick="sqReqDetail(${r.id})" title="${reqFromField(r) ? 'Added on the field app' : 'Shipping request'}, awaiting approval">
    <strong><i class="ti ti-hourglass-high me-1"></i>${reqFromField(r) ? 'Pending · <i class="ti ti-device-mobile" title="Field app"></i>' : 'Request'}</strong><small>${esc(reqJob(r))}</small>
    <small>${esc(reqTypes(r).join(', '))}${r.destination ? ' · ' + esc(r.destination) : ''}</small></div>`;
}

function sqMenu(e, items) {
  e.preventDefault(); e.stopPropagation(); sqCloseMenu();
  const m = document.createElement('div'); m.className = 'sq-ctx'; m.id = 'sq-ctx';
  m.innerHTML = items.map((it, i) => `<a href="#" data-i="${i}">${it.html}</a>`).join('');
  m.addEventListener('click', ev => { const a = ev.target.closest('a'); if (!a) return; ev.preventDefault(); sqCloseMenu(); items[+a.dataset.i].fn(); });
  document.body.appendChild(m);
  m.style.left = Math.min(e.clientX, innerWidth - m.offsetWidth - 8) + 'px';
  m.style.top = Math.min(e.clientY, innerHeight - m.offsetHeight - 8) + 'px';
}
function sqCloseMenu() { document.getElementById('sq-ctx')?.remove(); }
document.addEventListener('click', sqCloseMenu);
document.addEventListener('scroll', sqCloseMenu, true);
document.addEventListener('keydown', e => { if (e.key === 'Escape') sqCloseMenu(); });

function sqDayMenu(e, day) {
  if (e.target.closest('.sq-card')) return;               // cards have their own menu / native behaviour
  if (!sqCan('shipments.request')) return;                // no permission: leave the browser menu alone
  const nice = parseYmd(day).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });
  sqMenu(e, [{ html: `<i class="ti ti-truck-loading me-2"></i>Request shipment for ${esc(nice)}`, fn: () => sqRequestForm(day) }]);
}
function sqReqMenu(e, id) {
  const items = [{ html: '<i class="ti ti-eye me-2"></i>View request', fn: () => sqReqDetail(id) }];
  if (sqCan('shipments.approve')) items.push(
    { html: '<i class="ti ti-check me-2 text-success"></i>Approve', fn: () => sqDecide(id, 'approve') },
    { html: '<i class="ti ti-x me-2 text-danger"></i>Reject…', fn: () => sqDecide(id, 'reject') });
  sqMenu(e, items);
}

async function sqRequestForm(day) {
  const types = (await flApi('/shipment-types')).filter(t => t.is_active);
  let picked = null, t;
  const form = flModal('Request a shipment', `
    <div class="col-md-5"><label class="form-label">Requested ship date</label><input type="date" class="form-control" name="requested_date" value="${day}" required></div>
    <div class="col-12"><label class="form-label">Job</label>
      <input type="text" class="form-control" id="rq-job-search" placeholder="Search job number or name…" autocomplete="off">
      <div id="rq-job-hits" class="list-group mt-1" style="max-height:9rem;overflow:auto"></div>
      <div id="rq-job-picked" class="small mt-1 text-muted">No job selected.</div></div>
    ${flField('custom_job', 'Or a job not in the system', '', 'text', 'maxlength="120"', 'col-12')}
    ${flField('destination', 'Destination', '', 'text', 'maxlength="255"', 'col-12')}
    <div class="col-12"><label class="form-label">Material</label><div class="d-flex flex-wrap gap-3">${types.map(x => `<label class="form-check mb-0"><input type="checkbox" class="form-check-input" data-type="${x.id}"><span class="form-check-label">${esc(x.name)}</span></label>`).join('')}<label class="form-check mb-0"><input type="checkbox" class="form-check-input" id="rq-other"><span class="form-check-label">Other</span></label></div>
      <div id="rq-other-hint" class="small text-warning mt-1 d-none">Describe the other material in the notes below (required).</div></div>
    ${flText('notes', 'What needs to ship / notes for the approver', '', 3)}
    <div class="col-12 small text-muted">A manager or admin reviews the request. Once approved it becomes a draft shipment on the requested date.</div>`,
    async f => {
      const d = flFormData(f), other = f.querySelector('#rq-other').checked;
      if (other && !(d.notes || '').trim()) {
        showNotification('Describe the other material in the notes.', 'danger');
        f.elements.notes.focus();
        throw new Error('notes required');                     // keeps the modal open
      }
      await flApi('/shipment-requests', 'POST', {
        requested_date: d.requested_date, job_id: picked ? picked.id : null, custom_job: d.custom_job, destination: d.destination, notes: d.notes,
        shipment_type_ids: [...f.querySelectorAll('[data-type]:checked')].map(c => +c.dataset.type),
        other_material: other,
      });
      showNotification('Request submitted for approval.', 'success');
      sqLoad();
    }, 'Submit request', 'modal-lg');
  document.getElementById('rq-other').addEventListener('change', ev => {
    document.getElementById('rq-other-hint').classList.toggle('d-none', !ev.target.checked);
    ev.target.form.elements.notes.required = ev.target.checked;
  });
  window.rqPick = (id, name, num) => { picked = { id }; document.getElementById('rq-job-picked').innerHTML = `<i class="ti ti-check text-success"></i> ${esc(name)} <span class="text-muted">${esc(num)}</span>`; document.getElementById('rq-job-hits').innerHTML = ''; };
  document.getElementById('rq-job-search').addEventListener('input', ev => {
    clearTimeout(t); const v = ev.target.value.trim();
    if (v.length < 2) { document.getElementById('rq-job-hits').innerHTML = ''; return; }
    t = setTimeout(async () => {
      const jobs = await authenticatedFetch('/shipments/job-options?search=' + encodeURIComponent(v));
      document.getElementById('rq-job-hits').innerHTML = jobs.map(j => `<a href="#" class="list-group-item list-group-item-action py-1 small" onclick="event.preventDefault(); rqPick(${j.id}, ${esc(JSON.stringify(j.job_name))}, ${esc(JSON.stringify(j.job_number))})">${esc(j.job_name)} <span class="text-muted">${esc(j.job_number)}</span></a>`).join('') || '<div class="list-group-item small text-muted">No matches.</div>';
    }, 300);
  });
}

function sqReqDetail(id) {
  const r = sqReqs.find(x => x.id === id); if (!r) return;
  const approver = sqCan('shipments.approve');
  const row = (k, v) => v ? `<div class="col-12"><div class="subheader">${k}</div><div>${v}</div></div>` : '';
  const move = r.kind === 'reschedule';
  flModal(move ? 'Reschedule request' : (reqFromField(r) ? 'New shipment from the field app' : 'Shipping request'),
    (move ? row('Shipment', `<a href="/shipments/${r.shipment_id}">${esc(r.shipment?.shipment_number || '')}</a>`) + row('Current date', r.previous_date ? flDate(r.previous_date) : 'Not scheduled') : '') +
    row('Job', esc(reqJob(r))) + row('Requested date', r.requested_date ? flDate(r.requested_date) : (move ? '' : 'Not scheduled')) + row('Destination', esc(reqDest(r))) +
    row('Carrier', esc(r.carrier || '')) +
    row('Material', esc(reqTypes(r).join(', '))) + row('Notes', esc(r.notes || '').replace(/\n/g, '<br>')) +
    row('Requested by', esc(r.requester ? r.requester.name : '—')) +
    `<div class="col-12 d-flex gap-2">${approver ? `<button type="button" class="btn btn-success" onclick="flModalInst.hide(); sqDecide(${id}, 'approve')">Approve</button>
      <button type="button" class="btn btn-outline-danger" onclick="flModalInst.hide(); sqDecide(${id}, 'reject')">Reject…</button>` : ''}
      ${sqCan('shipments.request') && (r.mine || approver) ? `<button type="button" class="btn ms-auto" onclick="flModalInst.hide(); sqWithdraw(${id})">Withdraw request</button>` : ''}</div>`, null);
}

async function sqDecide(id, action) {
  if (action === 'approve') {
    try {
      const res = await flApi(`/shipment-requests/${id}/approve`, 'POST', {});
      const moved = sqReqs.find(x => x.id === id)?.kind === 'reschedule';
      showNotification(`Approved: ${res.shipment_number} ${moved ? 'rescheduled' : 'created'}.`, 'success');
    } catch (e) { /* notified */ }
    return sqLoad();
  }
  flModal('Reject request', flText('decision_note', 'Reason (shown to the requester)', '', 3), async f => {
    await flApi(`/shipment-requests/${id}/reject`, 'POST', { decision_note: f.elements.decision_note.value || null });
    sqLoad();
  }, 'Reject');
}
function sqWithdraw(id) { flConfirm('Withdraw this request?', async () => { await flApi(`/shipment-requests/${id}/withdraw`, 'POST', {}); sqLoad(); }); }

function sqDragStart(e, id) {
  sqDragId = id; e.currentTarget.classList.add('dragging');
  e.dataTransfer.effectAllowed = 'move';
  e.dataTransfer.setData('text/plain', String(id));          // Firefox won't start a drag without data
}
function sqDragEnd(e) { sqDragId = null; e.currentTarget.classList.remove('dragging'); sqClearDrop(); }
function sqClearDrop() {
  document.getElementById('sq-marker')?.remove();
  document.querySelectorAll('.drop-hover').forEach(el => el.classList.remove('drop-hover'));
}
function sqOver(e) {
  if (sqDragId == null) return;
  const zone = e.currentTarget, day = zone.dataset.day;
  const plan = sqDropPlan(sqDragId, day);
  if (!plan) return;
  e.preventDefault(); e.dataTransfer.dropEffect = 'move';
  zone.classList.add('drop-hover');
  if (!day || plan === 'request') { sqBeforeId = null; document.getElementById('sq-marker')?.remove(); return; }   // no order to pick
  const cards = [...zone.querySelectorAll('.sq-card[data-id]')].filter(c => +c.dataset.id !== sqDragId);
  const next = cards.find(c => { const b = c.getBoundingClientRect(); return e.clientY < b.top + b.height / 2; });
  sqBeforeId = next ? +next.dataset.id : null;
  let marker = document.getElementById('sq-marker');
  if (!marker) { marker = document.createElement('div'); marker.id = 'sq-marker'; marker.className = 'sq-marker'; }
  const ref = next || zone.querySelector('.sq-card.req');          // shipments stay above pending requests
  if (marker.parentNode !== zone || marker.nextElementSibling !== ref) zone.insertBefore(marker, ref);
}
/** What dropping shipment `id` on `day` (null = Not scheduled) would do: 'schedule', 'request', or null if refused. */
function sqDropPlan(id, day) {
  const row = sqRows.find(r => r.id === id), move = sqMoveFor(id);
  if (sqNeedsApproval()) {
    // The card being dragged sits on the requested date when there is a pending move.
    const shown = move && (!row || sqMovedAway(row)) ? move.requested_date : row?.ship_date;
    if (row && day === row.ship_date && shown === row.ship_date) return day && sqCanMove() ? 'schedule' : null;   // re-order
    if (move && day === move.previous_date) return 'request';                    // back where it was: cancels the request
    if (!day || (row && !row.movable)) return null;                              // only approvers can unschedule
    return day === shown ? null : 'request';
  }
  if (!row || (!row.movable && row.ship_date !== day)) return null;              // shipped: only its own day accepts it
  return 'schedule';
}
function sqLeave(e) {
  if (e.currentTarget.contains(e.relatedTarget)) return;          // still inside, just crossing a child
  sqClearDrop();
}

async function sqDrop(e, day) {
  e.preventDefault();
  sqClearDrop();
  const id = sqDragId; sqDragId = null;
  const plan = sqDropPlan(id, day);
  if (plan === 'request') return sqRequestMove(id, day);
  const row = sqRows.find(r => r.id === id);
  if (!plan || !row || (!day && !row.ship_date)) return;
  const moved = row.ship_date !== day;
  const dayIds = () => sqRows.filter(r => r.ship_date === day).map(r => r.id).join();
  const before = { date: row.ship_date, rows: sqRows.slice() };
  const orderWas = dayIds();

  row.ship_date = day;
  if (day) {                                                       // array order is display order
    sqRows.splice(sqRows.indexOf(row), 1);
    let at = sqBeforeId == null ? -1 : sqRows.findIndex(r => r.id === sqBeforeId);
    if (at < 0) at = sqRows.length;
    sqRows.splice(at, 0, row);
  }
  if (!moved && dayIds() === orderWas) { sqRows = before.rows; return; }
  sqRender();                                                      // optimistic; reverted if the server refuses
  try {
    const body = day ? { ship_date: day, before_id: sqBeforeId } : { ship_date: null };
    await authenticatedFetch(`/shipments/${id}/schedule`, { method: 'PATCH', body: JSON.stringify(body) });
    const marked = moved && day ? ccEventsOn(sqEvents, day, 'shipping') : [];
    if (marked.length) showNotification(`Scheduled. Note: that day has ${marked.map(ccText).join(', ')}.`, 'warning');
  } catch (err) {
    row.ship_date = before.date; sqRows = before.rows;
    showNotification(err.message || 'Could not reschedule.', 'danger');
  }
  sqLoad();
}

async function sqRequestMove(id, day) {
  try {
    const res = await authenticatedFetch('/shipment-requests/reschedule', { method: 'POST', body: JSON.stringify({ shipment_id: id, requested_date: day }) });
    if ('withdrawn' in res) {
      if (res.withdrawn) showNotification('Reschedule request cancelled.', 'success');
    } else {
      const marked = ccEventsOn(sqEvents, day, 'shipping');
      showNotification('Reschedule submitted for approval.' + (marked.length ? ` Note: that day has ${marked.map(ccText).join(', ')}.` : ''), marked.length ? 'warning' : 'success');
    }
  } catch (err) {
    showNotification(err.message || 'Could not request the reschedule.', 'danger');
  }
  sqLoad();
}

document.addEventListener('DOMContentLoaded', () => { sqLoad(); setInterval(() => sqLoad(true), 30000); });
</script>
@endpush
