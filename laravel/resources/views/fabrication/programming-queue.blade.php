@extends('layouts.app')

@section('title', 'Programming Queue – Fabrication')

@section('styles')
.pq-row.gated { opacity:.6; }
.pq-row.overdue td:first-child { box-shadow:inset 3px 0 0 var(--tblr-danger); }
.pq-steps { display:flex; flex-wrap:wrap; gap:.25rem; }
.pq-step { font-size:.7rem; padding:.05rem .4rem; border-radius:999px; border:1px solid var(--tblr-border-color); color:var(--tblr-secondary-color); white-space:nowrap; }
.pq-step.complete { background:var(--tblr-success-lt); color:var(--tblr-success); border-color:transparent; }
.pq-step.in_progress { background:var(--tblr-blue-lt); color:var(--tblr-blue); border-color:transparent; }
.pq-step.is-this { font-weight:700; border-color:var(--tblr-primary); }
.pq-stat { display:flex; align-items:baseline; gap:6px; }
.pq-stat .n { font-size:1.4rem; font-weight:600; line-height:1; }
.pq-stat .l { font-size:.75rem; text-transform:uppercase; letter-spacing:.05em; color:var(--tblr-secondary-color); }
.pq-cal { width:100%; border-collapse:collapse; table-layout:fixed; margin-bottom:.75rem; }
.pq-cal th, .pq-cal td { border:1px solid var(--tblr-border-color); padding:.25rem; vertical-align:top; }
.pq-cal th { background:var(--tblr-bg-surface-secondary); text-align:center; font-weight:600; }
.pq-cal th.today { background:var(--tblr-primary-lt); }
.pq-cal td { height:7rem; font-size:.78rem; }
.pq-cal td.today { background:var(--tblr-primary-lt); }
.pq-cal td.past { background:var(--tblr-bg-surface-secondary); }
.pq-cal .wk { width:3.5rem; text-align:center; font-weight:600; color:var(--tblr-secondary-color); background:var(--tblr-bg-surface-secondary); }
.pq-who { float:right; margin-left:.3rem; font-size:.68rem; font-weight:600; color:var(--tblr-secondary-color); }
.pq-chip { display:block; padding:.2rem .45rem; margin-bottom:2px; border:1px solid var(--tblr-border-color); border-left:3px solid var(--tblr-primary); border-radius:var(--tblr-border-radius-sm); background:var(--tblr-bg-surface); line-height:1.25; color:inherit; text-decoration:none; }
.pq-chip.late { border-left-color:var(--tblr-danger); }
.pq-chip.progress { border-left-color:var(--tblr-blue); background:var(--tblr-blue-lt); }
.pq-chip strong, .pq-chip small { display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pq-chip small { color:var(--tblr-secondary-color); }
.pq-grip { cursor:grab; color:var(--tblr-secondary-color); width:1.5rem; text-align:center; user-select:none; }
.pq-row.dragging { opacity:.4; }
.pq-row.drop-above td { box-shadow:inset 0 3px 0 var(--tblr-primary); }
.pq-row.drop-below td { box-shadow:inset 0 -3px 0 var(--tblr-primary); }
.pq-toast { position:fixed; bottom:1rem; right:1rem; z-index:2000; max-width:360px; }
@endsection

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Fabrication</div>
          <h2 class="page-title">Programming Queue</h2>
        </div>
        <div class="col-auto ms-auto d-flex gap-2 align-items-center">
          <div class="btn-group btn-group-sm" id="pq-view" title="List or schedule">
            <button class="btn btn-outline-primary active" data-v="list" onclick="pqSetView('list')">List</button>
            <button class="btn btn-outline-primary" data-v="schedule" onclick="pqSetView('schedule')">Schedule</button>
          </div>
          <span class="text-muted small" id="pq-updated"></span>
          <button class="btn btn-outline-secondary" onclick="pqLoad()"><i class="ti ti-refresh me-1"></i>Refresh</button>
        </div>
      </div>
      <div class="text-secondary small mt-1">
        Every elevation (line item) with a CNC programming step still to do, ranked by work-order priority.
        <span data-permission="fabrication.cut-lists.edit">Drag a line by its handle to set your own order.</span>
        <span id="pq-manual" style="display:none"><span class="badge bg-blue-lt">Custom order</span>
          <a href="#" class="ms-1" data-permission="fabrication.cut-lists.edit" onclick="pqResetOrder(); return false;">Reset to priority order</a></span>
        <span class="text-danger">Locked</span> lines are waiting on an earlier step but can still be assigned.
      </div>
      <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
        <select id="pq-assignee" class="form-select form-select-sm" style="width:auto" onchange="pqRender()" data-sort></select>
        <select id="pq-status" class="form-select form-select-sm" style="width:auto" onchange="pqRender()">
          <option value="">All statuses</option>
          <option value="pending">Not started</option>
          <option value="in_progress">In progress</option>
          <option value="complete">Complete</option>
        </select>
        <input type="text" id="pq-search" class="form-control form-control-sm" style="width:14rem" placeholder="Search job, release, line…" oninput="pqRender()" autocomplete="off">
        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="pq-hide-locked" onchange="pqRender()"><span class="form-check-label small">Hide locked</span></label>
        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="pq-done" onchange="pqLoad()"><span class="form-check-label small">Show completed (14 days)</span></label>
      </div>
    </div>
  </div>

  <div class="page-body">
    <div class="container-xl">
      <div class="card mb-3">
        <div class="card-body d-flex flex-wrap gap-4 py-2">
          <div class="pq-stat"><span class="n" id="pq-s-unassigned">-</span><span class="l">Unassigned</span></div>
          <div class="pq-stat"><span class="n text-success" id="pq-s-ready">-</span><span class="l">Ready</span></div>
          <div class="pq-stat"><span class="n text-primary" id="pq-s-progress">-</span><span class="l">In progress</span></div>
          <div class="pq-stat"><span class="n text-secondary" id="pq-s-locked">-</span><span class="l">Locked</span></div>
          <div class="pq-stat"><span class="n text-danger" id="pq-s-overdue">-</span><span class="l">Overdue</span></div>
          <div class="pq-stat" title="Draft door &amp; frame configurations on active jobs, not yet on a work order"><span class="n text-warning" id="pq-s-unreleased">-</span><span class="l">Unreleased</span></div>
        </div>
      </div>
      <div id="pq-sched" style="display:none">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
          <button class="btn btn-sm btn-outline-secondary" onclick="pqShift(-7)"><i class="ti ti-chevron-left"></i></button>
          <input type="date" id="pq-sched-start" class="form-control form-control-sm" style="width:auto" onchange="pqRender()">
          <button class="btn btn-sm btn-outline-secondary" onclick="pqShift(7)"><i class="ti ti-chevron-right"></i></button>
          <button class="btn btn-sm btn-outline-secondary" onclick="pqToday()">Today</button>
          <span class="text-secondary small ms-2">Programming is due the working day before each work order's planned fab start. Change the fab start on the Work Queue schedule.</span>
        </div>
        <div class="table-responsive"><div id="pq-sched-body"></div></div>
        <div id="pq-sched-unsched" class="mt-3"></div>
      </div>
      <div class="card" id="pq-list">
        <div class="table-responsive">
          <table class="table table-vcenter card-table">
            <thead>
              <tr>
                <th></th><th>Job / release</th><th>Line</th><th>Steps</th><th>Requested</th><th>Due</th>
                <th>Programmer</th><th title="CNC programs this line is cut with. A program new to the job needs a first article inspection.">Programs</th><th>Status</th><th class="text-end"></th>
              </tr>
            </thead>
            <tbody id="pq-body"><tr><td colspan="10" class="text-center text-muted py-5">Loading…</td></tr></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
<div id="pq-toast" class="pq-toast"></div>
@endsection

@push('scripts')
@include('partials.qc-completion-guard')
<script>
const API = (p, o = {}) => fetch('/api/v1' + p, {
  ...o,
  credentials: 'include',
  headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', ...(o.headers || {}) },
});

let pqRows = [];
let pqDrafts = [];
const pqOpenJobs = new Set(); // job ids whose draft configurations are expanded (collapsed by default)
let pqView = 'list';
let pqUsers = [];

function esc(s) { if (s == null) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
function isPast(d) { return d && new Date(d) < new Date(new Date().toDateString()); }
function fmtDate(d) { return d ? new Date(d + 'T00:00:00').toLocaleDateString([], { month: 'short', day: 'numeric' }) : '—'; }
function pqToast(msg, kind = 'danger') {
  const el = document.getElementById('pq-toast');
  el.innerHTML = `<div class="alert alert-${kind} mb-0">${esc(msg)}</div>`;
  setTimeout(() => { el.innerHTML = ''; }, 5000);
}

async function pqLoad(fromPoll) {
  // Don't yank an open programmer dropdown out from under someone on the auto-refresh.
  if (fromPoll === true && document.activeElement?.closest('#pq-body')) return;
  const q = document.getElementById('pq-done').checked ? '?include_done=1' : '';
  try {
    const r = await API('/programming-queue' + q);
    if (!r.ok) throw new Error(r.status);
    const d = await r.json();
    pqRows = d.rows || [];
    pqDrafts = d.drafts || [];
    pqUsers = d.fab_users || [];
    pqFillAssignees();
    document.getElementById('pq-updated').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    pqRender();
  } catch (e) {
    console.error(e);
    document.getElementById('pq-body').innerHTML = '<tr><td colspan="10" class="text-center text-danger py-5">Could not load the programming queue.</td></tr>';
  }
}

function pqFillAssignees() {
  const sel = document.getElementById('pq-assignee');
  const cur = sel.value;
  sel.innerHTML = '<option value="">All programmers</option><option value="none">Unassigned</option>' +
    pqUsers.map(u => `<option value="${u.id}">${esc(u.name)}</option>`).join('');
  sel.value = cur;
}

function pqVisible(r) {
  const who = document.getElementById('pq-assignee').value;
  const st = document.getElementById('pq-status').value;
  const q = document.getElementById('pq-search').value.trim();
  if (who === 'none' && r.assignee_ids.length) return false;
  if (who && who !== 'none' && !r.assignee_ids.includes(parseInt(who))) return false;
  if (st && r.status !== st) return false;
  if (document.getElementById('pq-hide-locked').checked && r.gated) return false;
  if (q && !fdSearch.match(q, r.job_name, r.job_number, r.release_label, r.elevation_tag, r.elevation_type)) return false;
  return true;
}

function pqRender() {
  document.getElementById('pq-list').style.display = pqView === 'list' ? '' : 'none';
  document.getElementById('pq-sched').style.display = pqView === 'schedule' ? '' : 'none';
  if (pqView === 'schedule') pqRenderSchedule();
  const open = pqRows.filter(r => r.status !== 'complete');
  document.getElementById('pq-s-unassigned').textContent = open.filter(r => !r.assignee_ids.length).length;
  document.getElementById('pq-s-ready').textContent = open.filter(r => !r.gated && r.status === 'pending').length;
  document.getElementById('pq-s-progress').textContent = open.filter(r => r.status === 'in_progress').length;
  document.getElementById('pq-s-locked').textContent = open.filter(r => r.gated).length;
  document.getElementById('pq-s-overdue').textContent = open.filter(r => isPast(r.due_date)).length;
  document.getElementById('pq-s-unreleased').textContent = pqDrafts.length;

  document.getElementById('pq-manual').style.display = pqRows.some(r => r.programming_rank != null) ? '' : 'none';
  const rows = pqRows.filter(pqVisible);
  // Draft configurations trail the queue; a search narrows them, the status/programmer/locked filters don't apply.
  const q = document.getElementById('pq-search').value.trim();
  const drafts = pqDrafts.filter(d => !document.getElementById('pq-assignee').value && !document.getElementById('pq-status').value
    && fdSearch.match(q, d.job_name, d.job_number, d.tags));
  // One collapsible group per job; a search that matches drafts opens their groups so hits aren't hidden.
  const byJob = new Map();
  drafts.forEach(d => { if (!byJob.has(d.business_job_id)) byJob.set(d.business_job_id, []); byJob.get(d.business_job_id).push(d); });
  const draftHtml = drafts.length
    ? `<tr><td colspan="10" class="bg-secondary-lt fw-medium small text-uppercase">Draft door &amp; frame configurations — active jobs, not yet reserved (${drafts.length} in ${byJob.size} jobs)</td></tr>`
      + [...byJob].map(([jobId, list]) => {
        const open = pqOpenJobs.has(jobId) || !!q;
        return `<tr class="pq-draft-job" style="cursor:pointer" onclick="pqToggleDraftJob(${jobId})">
          <td class="text-center"><i class="ti ti-chevron-${open ? 'down' : 'right'}"></i></td>
          <td colspan="9"><span class="fw-medium">${esc(list[0].job_name || list[0].job_number || 'No job')}</span>
            <span class="small text-muted ms-2">${esc(list[0].job_number)}</span>
            <span class="badge bg-secondary-lt ms-2">${list.length} draft${list.length === 1 ? '' : 's'}</span></td>
        </tr>` + (open ? pqDraftGroupHtml(list) : '');
      }).join('')
    : '';
  document.getElementById('pq-body').innerHTML = (rows.length ? rows.map(pqRowHtml).join('')
    : (drafts.length ? '' : '<tr><td colspan="10" class="text-center text-muted py-5">Nothing waiting for programming.</td></tr>')) + draftHtml;
}

function pqToggleDraftJob(id) {
  pqOpenJobs.has(id) ? pqOpenJobs.delete(id) : pqOpenJobs.add(id);
  pqRender();
}

// Within an expanded job: Doors then Frames. A door-and-frame configuration appears in both.
function pqDraftGroupHtml(list) {
  const doors = list.filter(d => d.job_scope !== 'frame_only');
  const frames = list.filter(d => d.job_scope !== 'door_only');
  const section = (title, items, kind) => items.length
    ? `<tr class="pq-draft-kind"><td></td><td colspan="9" class="ps-4 small fw-medium text-uppercase text-muted">${title} (${items.length})</td></tr>` + items.map(d => pqDraftHtml(d, kind)).join('')
    : '';
  return section('Doors', doors, 'door') + section('Frames', frames, 'frame');
}

function pqDraftHtml(d, kind) {
  const href = `/config?job=${d.business_job_id}&config=${d.configuration_id}`;
  return `<tr class="pq-draft text-muted">
    <td></td>
    <td class="ps-5"><a href="${href}">${esc(d.tags.join(', ') || 'Config #' + d.configuration_id)}</a></td>
    <td>${kind === 'door' ? 'Door' : 'Frame'}${d.quantity > 1 ? `<div class="small">qty ${esc(d.quantity)}</div>` : ''}</td>
    <td colspan="6"><span class="badge bg-secondary-lt">Draft</span></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="${href}">Open</a></td>
  </tr>`;
}

function pqRowHtml(r) {
  const done = r.status === 'complete';
  const overdue = !done && isPast(r.due_date);
  const badge = { pending: 'bg-secondary-lt', in_progress: 'bg-blue-lt', complete: 'bg-success-lt' }[r.status] || 'bg-secondary-lt';
  const label = { pending: 'Not started', in_progress: 'In progress', complete: 'Complete' }[r.status] || r.status;
  const steps = r.steps.map(s => `<span class="pq-step ${s.status}${s.is_this ? ' is-this' : ''}">${esc(s.name)}</span>`).join('');
  const who = `<select class="form-select form-select-sm" style="min-width:9rem" data-permission="fabrication.work-orders.edit" onchange="pqAssign(${r.stage_id}, this.value)">
      <option value="">Unassigned</option>${pqUsers.map(u => `<option value="${u.id}"${r.assignee_ids[0] === u.id ? ' selected' : ''}>${esc(u.name)}</option>`).join('')}
    </select>` + (r.assignee_ids.length > 1 ? `<div class="small text-muted">+ ${esc(r.assignee_names.slice(1).join(', '))}</div>` : '');
  let action = '';
  if (r.status === 'pending') action = `<button class="btn btn-sm btn-primary" data-permission="fabrication.work-orders.edit" onclick="pqSet(${r.stage_id}, 'in_progress')">Start</button>`;
  else if (r.status === 'in_progress') action = `<button class="btn btn-sm btn-success" data-permission="fabrication.work-orders.edit" onclick="pqComplete(${r.stage_id})">Complete</button>`;
  else action = `<button class="btn btn-sm btn-outline-secondary" data-permission="fabrication.work-orders.edit" onclick="pqSet(${r.stage_id}, 'pending')">Reopen</button>`;

  const canDrag = !done && typeof hasPermission === 'function' && hasPermission('fabrication.cut-lists.edit');
  return `<tr class="pq-row${r.gated && !done ? ' gated' : ''}${overdue ? ' overdue' : ''}" data-stage="${r.stage_id}"${canDrag ? ' draggable="true"' : ''}>
    <td class="pq-grip" title="${canDrag ? 'Drag to reorder' : ''}">${canDrag ? '<i class="ti ti-grip-vertical"></i>' : ''}</td>
    <td><a href="/fabrication/work-orders?wo=${r.work_order_id}" class="fw-medium">${esc(r.job_name || r.job_number || 'No job')}</a>
        <div class="small text-muted">${esc(r.release_label)}${r.priority != null ? ` · #${esc(r.priority)}` : ''}</div></td>
    <td>${esc(r.elevation_tag)}${r.elevation_type ? `<div class="small text-muted">${esc(r.elevation_type)}${r.quantity > 1 ? ` · qty ${esc(r.quantity)}` : ''}</div>` : ''}
        ${r.notes ? `<div class="small text-muted text-truncate" style="max-width:16rem" title="${esc(r.notes).replace(/"/g, '&quot;')}">${esc(r.notes)}</div>` : ''}</td>
    <td><div class="pq-steps">${steps}</div>${r.gated && !done ? `<div class="small text-danger mt-1"><i class="ti ti-lock"></i> Waiting on ${esc(r.blocking_stage_name)}</div>` : ''}</td>
    <td>${fmtDate(r.date_requested)}</td>
    <td class="${overdue ? 'text-danger fw-medium' : ''}">${fmtDate(r.due_date)}</td>
    <td>${who}</td>
    <td>${pqProgramsCell(r)}</td>
    <td><span class="badge ${badge}">${label}</span></td>
    <td class="text-end text-nowrap">${action}</td>
  </tr>`;
}

// ── Drag and drop ordering ─────────────────────────────────────────────
// Native HTML5 DnD on the list rows. The dragged line is moved relative to the row it is dropped on,
// within the FULL list (so it works with filters on), and the whole open order is saved.
let pqDragId = null;
const pqBody = document.getElementById('pq-body');

function pqClearDropMarks() { pqBody.querySelectorAll('.drop-above,.drop-below').forEach(el => el.classList.remove('drop-above', 'drop-below')); }

pqBody.addEventListener('dragstart', e => {
  const tr = e.target.closest('tr.pq-row');
  if (!tr || !tr.draggable) return;
  pqDragId = parseInt(tr.dataset.stage);
  tr.classList.add('dragging');
  e.dataTransfer.effectAllowed = 'move';
  e.dataTransfer.setData('text/plain', String(pqDragId));
});
pqBody.addEventListener('dragover', e => {
  const tr = e.target.closest('tr.pq-row');
  if (pqDragId == null || !tr || !tr.draggable || parseInt(tr.dataset.stage) === pqDragId) return;
  e.preventDefault();
  e.dataTransfer.dropEffect = 'move';
  const below = e.clientY > tr.getBoundingClientRect().top + tr.offsetHeight / 2;
  pqClearDropMarks();
  tr.classList.add(below ? 'drop-below' : 'drop-above');
});
pqBody.addEventListener('dragleave', e => { if (!pqBody.contains(e.relatedTarget)) pqClearDropMarks(); });
pqBody.addEventListener('dragend', () => { pqDragId = null; pqBody.querySelectorAll('.dragging').forEach(el => el.classList.remove('dragging')); pqClearDropMarks(); });
pqBody.addEventListener('drop', async e => {
  const tr = e.target.closest('tr.pq-row');
  if (pqDragId == null || !tr) return;
  e.preventDefault();
  const targetId = parseInt(tr.dataset.stage);
  const below = e.clientY > tr.getBoundingClientRect().top + tr.offsetHeight / 2;
  const moving = pqDragId;
  pqDragId = null;
  pqClearDropMarks();
  if (targetId === moving) return;

  const open = pqRows.filter(r => r.status !== 'complete').map(r => r.stage_id).filter(id => id !== moving);
  const at = open.indexOf(targetId);
  if (at < 0) return;
  open.splice(below ? at + 1 : at, 0, moving);

  // Optimistic: reorder locally, then persist; reload on failure to show the truth.
  const rank = new Map(open.map((id, i) => [id, i + 1]));
  pqRows.forEach(r => { if (rank.has(r.stage_id)) r.programming_rank = rank.get(r.stage_id); });
  pqRows.sort((a, b) => (a.status === 'complete') - (b.status === 'complete') || (a.programming_rank ?? 1e9) - (b.programming_rank ?? 1e9));
  pqRender();
  try {
    const r = await API('/programming-queue/reorder', { method: 'POST', body: JSON.stringify({ ordered_ids: open }) });
    if (!r.ok) throw new Error('Could not save the new order.');
  } catch (err) { pqToast(err.message); pqLoad(); }
});

async function pqResetOrder() {
  if (!confirm('Go back to priority order for the whole queue?')) return;
  try {
    const r = await API('/programming-queue/order', { method: 'DELETE' });
    if (!r.ok) throw new Error('Could not reset the order.');
  } catch (err) { pqToast(err.message); }
  pqLoad();
}

async function pqPatch(id, body) {
  const send = () => API('/work-order-stages/' + id, { method: 'PATCH', body: JSON.stringify(body) });
  // Finishing the last step of a line picked for QC is asked about first; cancelled = nothing changed.
  const r = await QcGuard.handle(await send(), () => { body.qc_ack = true; return send(); });
  if (!r) return;
  if (!r.ok) {
    const d = await r.json().catch(() => ({}));
    throw new Error(d.message || 'Update failed.');
  }
}

async function pqSet(id, status) {
  try { await pqPatch(id, { status, log_message: 'Status changed via Programming Queue' }); }
  catch (e) { pqToast(e.message); }
  pqLoad();
}

// ── CNC programs and first articles ─────────────────────────────────────
const PQ_FAI = { required: ['bg-yellow-lt', 'FAI due'], failed: ['bg-red-lt', 'FAI failed'], passed: ['bg-success-lt', 'FAI passed'], waived: ['bg-secondary-lt', 'FAI waived'] };
function pqProgramsCell(r) {
  const canEdit = typeof hasPermission !== 'function' || hasPermission('fabrication.cut-lists.edit');
  const chips = (r.programs || []).map(p => {
    const [cls, txt] = PQ_FAI[p.fai_status] || ['bg-secondary-lt', ''];
    return `<div class="text-nowrap"><span class="fw-medium">${esc(p.label)}</span> <span class="badge ${cls}">${txt}</span>${canEdit
      ? ` <a href="#" class="text-muted" title="Remove" onclick="pqRemoveProgram(${r.elevation_id}, ${p.id});return false"><i class="ti ti-x"></i></a>` : ''}</div>`;
  }).join('');
  return chips + (canEdit ? `<button class="btn btn-sm btn-ghost-primary px-1" onclick="pqAddProgram(${r.elevation_id})"><i class="ti ti-plus"></i>Program</button>` : '');
}

async function pqAddProgram(elevationId) {
  const input = prompt('CNC program number (add the revision after a space and "rev", e.g. "SF-HEAD-12 rev B"):');
  if (!input || !input.trim()) return false;
  const m = input.trim().match(/^(.*?)(?:\s+rev\.?\s*(\S+))?$/i);
  const r = await API(`/elevations/${elevationId}/programs`, { method: 'POST', body: JSON.stringify({ program_number: m[1], revision: m[2] || null }) });
  const d = await r.json().catch(() => ({}));
  if (!r.ok) { pqToast(d.message || 'Could not record the program.'); return false; }
  const added = d.find(p => p.fai_status === 'required');
  if (added) pqToast(`First article inspection opened for ${added.label} on this job.`, 'success');
  pqLoad();
  return true;
}

async function pqRemoveProgram(elevationId, programId) {
  if (!confirm('Remove this program from the line?')) return;
  const r = await API(`/elevations/${elevationId}/programs/${programId}`, { method: 'DELETE' });
  if (!r.ok) pqToast('Could not remove it.');
  pqLoad();
}

// Finishing programming with no program recorded leaves the first article untracked: ask for it first.
async function pqComplete(stageId) {
  const row = pqRows.find(r => r.stage_id === stageId);
  if (row && !(row.programs || []).length) {
    if (confirm('No CNC program is recorded for this line, so its first article inspection cannot be tracked. Record the program now?')) {
      if (!(await pqAddProgram(row.elevation_id))) return;
    }
  }
  pqSet(stageId, 'complete');
}

async function pqAssign(id, userId) {
  try { await pqPatch(id, { assigned_to_ids: userId ? [parseInt(userId)] : [], log_message: 'Programmer changed via Programming Queue' }); }
  catch (e) { pqToast(e.message); }
  pqLoad();
}

// ── Schedule ────────────────────────────────────────────────────────────
const ymd = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const parseYmd = s => new Date(s + 'T00:00:00');
function mondayOf(d) { const x = new Date(d); x.setHours(0, 0, 0, 0); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; }
function fmtHours(m) { return m == null ? '' : (m / 60).toFixed(m % 60 ? 1 : 0) + ' h'; }

function pqSetView(v) {
  pqView = v;
  document.querySelectorAll('#pq-view button').forEach(b => b.classList.toggle('active', b.dataset.v === v));
  const u = new URL(location.href);
  v === 'schedule' ? u.searchParams.set('view', 'schedule') : u.searchParams.delete('view');
  history.replaceState(null, '', u);
  pqRender();
}
function pqShift(days) { const el = document.getElementById('pq-sched-start'); const d = parseYmd(el.value); d.setDate(d.getDate() + days); el.value = ymd(d); pqRender(); }
function pqToday() { document.getElementById('pq-sched-start').value = ymd(mondayOf(new Date())); pqRender(); }

function pqRenderSchedule() {
  const startEl = document.getElementById('pq-sched-start');
  if (!startEl.value) startEl.value = ymd(mondayOf(new Date()));
  const monday = mondayOf(parseYmd(startEl.value));
  const days = [];
  for (let w = 0; w < 2; w++) for (let i = 0; i < 5; i++) { const d = new Date(monday); d.setDate(d.getDate() + w * 7 + i); days.push(ymd(d)); }
  const todayStr = ymd(new Date());
  const winStart = days[0], winEnd = days[days.length - 1];

  // One chip per work order per programmer per programming day: all of a release's lines to program together
  const open = pqRows.filter(r => r.status !== 'complete' && pqVisible(r));
  const chips = new Map();
  const unsched = new Map();
  for (const r of open) {
    const key0 = r.work_order_id;
    if (!r.programming_date) {
      const u = unsched.get(key0) || { r, lines: 0, minutes: 0 };
      u.lines++; u.minutes += r.programming_minutes || 0;
      unsched.set(key0, u);
      continue;
    }
    const who = r.assignee_ids.length ? r.assignee_ids : [0];
    for (const uid of who) {
      const key = `${uid}|${key0}`;
      const c = chips.get(key) || { uid, r, lines: 0, minutes: 0, started: false, ids: [] };
      c.lines++; c.minutes += r.programming_minutes || 0; c.started = c.started || r.status === 'in_progress';
      chips.set(key, c);
    }
  }

  const inits = new Map(pqUsers.map(u => [u.id, u.initials || u.name]));
  const chipHtml = c => {
    const late = c.r.programming_date < todayStr;
    const fab = c.r.planned_start_date ? fmtDate(c.r.planned_start_date) : '—';
    const who = c.uid ? inits.get(c.uid) : '?';
    return `<a class="pq-chip${late ? ' late' : ''}${c.started ? ' progress' : ''}" href="/fabrication/work-orders?wo=${c.r.work_order_id}"
        title="${esc(c.r.job_name || '')} ${esc(c.r.release_label)} — fab starts ${fab}${c.r.fab_estimated_minutes ? `, est. fab ${fmtHours(c.r.fab_estimated_minutes)}` : ''}">
      <span class="pq-who" title="${c.uid ? 'Programmer' : 'Unassigned'}">${esc(who)}</span>
      <strong>${esc(c.r.job_name || c.r.job_number || 'No job')}</strong>
      <small>${esc(c.r.release_label)} · ${c.lines} line${c.lines > 1 ? 's' : ''}${c.minutes ? ' · ' + fmtHours(c.minutes) : ''}</small>
      <small>Fab ${fab}${c.r.fab_estimated_minutes ? ' · ' + fmtHours(c.r.fab_estimated_minutes) : ''}</small>
    </a>`;
  };
  const byDay = new Map();
  const pastDue = [];
  for (const c of chips.values()) {
    if (c.r.programming_date < winStart) pastDue.push(c);
    else (byDay.get(c.r.programming_date) || byDay.set(c.r.programming_date, []).get(c.r.programming_date)).push(c);
  }
  const weekTable = (wkDays, n) => `<table class="pq-cal"><thead><tr><th class="wk">Wk ${n}</th>${wkDays.map(d => {
      const dt = parseYmd(d);
      return `<th class="${d === todayStr ? 'today' : ''}">${dt.toLocaleDateString([], { weekday: 'short' })} <span class="fw-normal">${dt.toLocaleDateString([], { month: 'short', day: 'numeric' })}</span></th>`;
    }).join('')}</tr></thead><tbody><tr><td class="wk"></td>${wkDays.map(d =>
      `<td class="${d === todayStr ? 'today' : d < todayStr ? 'past' : ''}">${(byDay.get(d) || []).map(chipHtml).join('')}</td>`).join('')}</tr></tbody></table>`;

  const body = (pastDue.length ? `<div class="card mb-3 border-danger"><div class="card-header"><h4 class="card-title text-danger mb-0">Past due (${pastDue.length})</h4></div><div class="card-body d-flex flex-wrap gap-2">${pastDue.map(c => `<div style="width:13rem">${chipHtml(c)}</div>`).join('')}</div></div>` : '') +
    weekTable(days.slice(0, 5), 1) + weekTable(days.slice(5), 2);
  document.getElementById('pq-sched-body').innerHTML = body;

  // Work orders with no planned fab start cannot be placed
  const beyond = [...chips.values()].filter(c => c.r.programming_date > winEnd).length;
  const items = [...unsched.values()];
  document.getElementById('pq-sched-unsched').innerHTML =
    (items.length ? `<div class="card"><div class="card-header"><h4 class="card-title mb-0">No planned fab start (${items.length})</h4></div><div class="card-body d-flex flex-wrap gap-2">${items.map(u => `<a class="pq-chip" style="width:13rem" href="/fabrication/work-orders?wo=${u.r.work_order_id}"><strong>${esc(u.r.job_name || u.r.job_number || 'No job')}</strong><small>${esc(u.r.release_label)} · ${u.lines} line${u.lines > 1 ? 's' : ''}${u.minutes ? ' · ' + fmtHours(u.minutes) : ''}</small><small>${u.r.due_date ? 'Due ' + fmtDate(u.r.due_date) : 'No due date'}</small></a>`).join('')}</div></div>` : '') +
    (beyond ? `<div class="text-secondary small mt-2">${beyond} more work order${beyond > 1 ? 's are' : ' is'} scheduled after this window.</div>` : '');
}

if (new URLSearchParams(location.search).get('view') === 'schedule') { pqView = 'schedule'; document.querySelectorAll('#pq-view button').forEach(b => b.classList.toggle('active', b.dataset.v === 'schedule')); }
pqLoad();
setInterval(() => { if (pqDragId == null) pqLoad(true); }, 30000);
</script>
@endpush
