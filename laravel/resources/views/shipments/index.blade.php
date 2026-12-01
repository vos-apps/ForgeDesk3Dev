@extends('layouts.app')

@section('title', 'Shipments - ForgeDesk')

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Shipping</div>
          <h1 class="page-title">Shipments</h1>
        </div>
        <div class="col-auto ms-auto d-print-none">
          <button class="btn btn-primary" data-permission="shipments.manage" onclick="newShipment()"><i class="ti ti-plus me-1"></i>New Shipment</button>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-xl">
      <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link active" href="#shipments" data-tab="shipments">Shipments</a></li>
        <li class="nav-item" data-permission="shipments.types.manage"><a class="nav-link" href="#types" data-tab="types">Checklist criteria</a></li>
      </ul>

      <div data-pane="shipments">
        <div id="unschedBox"></div>
        <div class="card">
          <div class="card-header gap-2 flex-wrap">
            <div class="input-icon flex-grow-1" style="min-width:200px">
              <span class="input-icon-addon"><i class="ti ti-search"></i></span>
              <input type="text" class="form-control" id="shSearch" placeholder="Search shipment, job, destination…" autocomplete="off">
            </div>
            <select class="form-select w-auto" id="shStatus"></select>
          </div>
          <div class="table-responsive">
            <table class="table card-table table-vcenter table-hover">
              <thead><tr>
                <th class="sortable" data-sort="shipment_number">#</th><th class="sortable" data-sort="job">Job</th><th class="sortable" data-sort="work_orders">Work orders</th>
                <th class="sortable" data-sort="categories">Categories</th><th class="sortable" data-sort="elevations_count">Elev.</th><th class="sortable" data-sort="status">Status</th>
                <th class="sortable" data-sort="ship_date">Ship date</th><th class="sortable" data-sort="destination">Destination</th></tr></thead>
              <tbody id="shRows"><tr><td colspan="8" class="text-center text-muted py-4">Loading…</td></tr></tbody>
            </table>
          </div>
        </div>
      </div>

      <div data-pane="types" class="d-none">
        <div class="card mb-4">
          <div class="card-header"><h3 class="card-title">Inspection criteria</h3>
            <div class="card-actions"><button class="btn btn-sm btn-primary" onclick="criterionModal()"><i class="ti ti-plus me-1"></i>Add criterion</button></div></div>
          <div class="card-body border-bottom py-2 small text-muted">One list for every shipment. A shipment is asked each criterion that matches <b>any</b> of its tags, once.
            Elevation tags follow the elevations on the shipment (type, assembled or kitted). Load tags follow what the shipment is carrying. Drag to set the order crews see.</div>
          <div class="table-responsive"><table class="table card-table table-vcenter">
            <thead><tr><th class="w-1"></th><th>Criterion</th><th>Asked</th><th>Applies to</th><th></th></tr></thead>
            <tbody id="critRows" ondragover="critDragOver(event)" ondrop="critDrop(event)"></tbody></table></div>
        </div>
        <div class="card">
          <div class="card-header"><h3 class="card-title">Load categories</h3>
            <div class="card-actions"><button class="btn btn-sm" onclick="addType()"><i class="ti ti-plus me-1"></i>Add category</button></div></div>
          <div class="card-body border-bottom py-2 small text-muted">What a shipment is carrying (Metal, Glass, Swing Stage…). Picked on the shipment and used as tags above.</div>
          <div class="list-group list-group-flush" id="typeRows"></div>
        </div>
      </div>
    </div>
  </main>
</div>
@endsection

@push('scripts')
@include('fleet._js')
@include('shipments._js')
<script>
  let shTypes = [], shCriteria = [];
  const TABS = ['shipments', 'types'];

  function showTab(name) {
    if (!TABS.includes(name)) name = 'shipments';
    document.querySelectorAll('[data-pane]').forEach(p => p.classList.toggle('d-none', p.dataset.pane !== name));
    document.querySelectorAll('.nav-tabs .nav-link').forEach(a => a.classList.toggle('active', a.dataset.tab === name));
    if (name === 'shipments') { loadShipments(); loadUnscheduled(); } else loadTypes();
  }

  // ---- shipments ----
  let shRowsData = [], shSort = { key: 'shipment_number', dir: -1 };
  const jobText = r => [...r.jobs.map(j => j.job_number || ''), ...(r.custom_jobs || [])].join(' ');
  const SORT_VAL = {
    job: jobText,
    work_orders: r => (r.work_orders || []).map(w => w.label).join(' '),
    categories: r => r.loads.map(l => l.type.name).join(' '),
    elevations_count: r => +r.elevations_count || 0,
    ship_date: r => r.ship_date || '',
  };
  function sortBy(key) {
    shSort = { key, dir: shSort.key === key ? -shSort.dir : 1 };
    renderShipments();
  }
  function renderShipments() {
    const get = SORT_VAL[shSort.key] || (r => r[shSort.key] ?? '');
    const rows = [...shRowsData].sort((a, b) => {
      const x = get(a), y = get(b);
      // Blanks always last, whichever direction.
      if ((x === '' || x == null) !== (y === '' || y == null)) return (x === '' || x == null) ? 1 : -1;
      const c = typeof x === 'number' ? x - y : String(x).localeCompare(String(y), undefined, { numeric: true, sensitivity: 'base' });
      return c * shSort.dir || (b.id - a.id);
    });
    document.querySelectorAll('th.sortable').forEach(th => {
      const on = th.dataset.sort === shSort.key;
      th.style.cursor = 'pointer'; th.classList.add('user-select-none');
      th.dataset.arrow = on ? (shSort.dir > 0 ? ' ▲' : ' ▼') : '';
      th.textContent = th.textContent.replace(/ [▲▼]$/, '') + th.dataset.arrow;
    });
    document.getElementById('shRows').innerHTML = rows.length ? rows.map(r => `<tr style="cursor:pointer" onclick="location.href='/shipments/${r.id}'">
        <td class="text-nowrap fw-bold">${esc(r.shipment_number)}${r.trip ? '<div class="small fw-normal text-muted">' + esc(r.trip) + '</div>' : ''}</td>
        <td>${(r.jobs.length || (r.custom_jobs||[]).length) ? r.jobs.map(j => esc(j.job_name) + ' <span class="text-muted">' + esc(j.job_number) + '</span>').concat((r.custom_jobs||[]).map(n => esc(n) + ' <span class="text-muted">(custom)</span>')).join('<br>') : '—'}</td>
        <td>${(r.work_orders || []).map(w => `<span class="badge bg-blue-lt me-1 mb-1" title="${esc(w.tags.join(', '))}${w.partial ? ' (partial)' : ''}">${esc(w.label)} · ${w.elevations} elev${w.partial ? ' (partial)' : ''}</span>`).join('') || '<span class="text-muted">—</span>'}</td>
        <td>${r.loads.map(l => flBadge(l.type.name, 'azure')).join(' ')}</td>
        <td>${r.elevations_count || '<span class="text-muted">0</span>'}</td>
        <td>${shStatus(r.status, r.pickup_by_others)}</td><td>${flDate(r.ship_date)}</td><td class="text-muted">${esc(r.destination || '')}</td></tr>`).join('')
      : '<tr><td colspan="8" class="text-center text-muted py-4">No shipments.</td></tr>';
  }
  async function loadShipments() {
    const p = new URLSearchParams();
    const s = document.getElementById('shSearch').value, st = document.getElementById('shStatus').value;
    if (s) p.set('search', s);
    if (st) p.set('status', st);
    try {
      shRowsData = await authenticatedFetch('/shipments?' + p);
      renderShipments();
    } catch (e) { console.error(e); }
  }

  // Elevations of open work orders that sit on no open shipment (not yet scheduled, or only partly delivered).
  let unschedWos = [];
  const unschedPicked = new Set();

  async function loadUnscheduled() {
    const box = document.getElementById('unschedBox');
    try {
      const wos = unschedWos = await authenticatedFetch('/shipments/unscheduled');
      unschedPicked.clear();
      if (!wos.length) { box.innerHTML = ''; return; }
      const total = wos.reduce((n, w) => n + w.elevations.length, 0);
      box.innerHTML = `<div class="card mb-3 border-warning"><div class="card-header"><h3 class="card-title"><i class="ti ti-alert-triangle text-warning me-1"></i>${total} elevation${total === 1 ? '' : 's'} not on a shipment</h3>
        <div class="card-actions"><a href="#" class="btn btn-sm" onclick="document.getElementById('unschedList').classList.toggle('d-none'); return false;">Show / hide</a></div></div>
        <div class="d-none" id="unschedList">
          <div class="card-body border-bottom py-2 d-flex flex-wrap align-items-center gap-2" data-permission="shipments.manage">
            <span class="small text-muted" id="unschedCount">Pick elevations to put on a new shipment. They can come from more than one work order.</span>
            <button class="btn btn-sm ms-auto d-none" id="unschedClear" onclick="unschedClear()">Clear</button>
            <button class="btn btn-sm btn-primary" id="unschedCreate" onclick="shipmentFromPicked()" disabled><i class="ti ti-truck me-1"></i>Create shipment</button></div>
          <div class="list-group list-group-flush" style="max-height:24rem;overflow:auto">${wos.map(w => `<div class="list-group-item"><div class="d-flex align-items-center flex-wrap gap-2">
          <div class="fw-bold">${esc(w.label)}${w.due_date ? ' <span class="text-muted fw-normal">due ' + flDate(w.due_date) + '</span>' : ''}</div>
          <a href="#" class="small" data-permission="shipments.manage" onclick="unschedToggleWo(${w.work_order_id}); return false;">Select all</a>
          ${w.draft_shipment_id ? `<a class="btn btn-sm ms-auto" href="/shipments/${w.draft_shipment_id}#elevations">Open draft shipment</a>` : ''}</div>
          <div class="mt-1 d-flex flex-wrap gap-1">${w.elevations.map(e => `<input type="checkbox" class="btn-check" id="unsched-${e.id}" data-unsched="${e.id}" autocomplete="off" onchange="unschedSet(${e.id}, this.checked)">
            <label class="btn btn-sm ${e.state === 'partial' ? 'btn-outline-warning' : 'btn-outline-primary'}" for="unsched-${e.id}" title="${esc([e.type, e.quantity ? 'Qty ' + e.quantity : ''].filter(Boolean).join(' · '))}">${esc(e.tag || '#' + e.id)}${e.state === 'partial' ? ' (partial)' : ''}</label>`).join('')}</div></div>`).join('')}</div></div></div>`;
      // Without the right to create shipments the pills are just a list.
      if (typeof hasPermission === 'function' && !hasPermission('shipments.manage')) box.querySelectorAll('[data-unsched]').forEach(c => { c.disabled = true; });
      if (typeof applyActionPermissions === 'function') applyActionPermissions();
    } catch (e) { box.innerHTML = ''; }
  }

  function unschedSet(id, on) {
    if (on) unschedPicked.add(id); else unschedPicked.delete(id);
    const n = unschedPicked.size;
    document.getElementById('unschedCount').textContent = n ? `${n} elevation${n === 1 ? '' : 's'} selected` : 'Pick elevations to put on a new shipment. They can come from more than one work order.';
    document.getElementById('unschedCreate').disabled = !n;
    document.getElementById('unschedClear').classList.toggle('d-none', !n);
  }
  function unschedCheck(id, on) {
    const box = document.querySelector(`[data-unsched="${id}"]`);
    if (box.disabled) return;
    box.checked = on; unschedSet(id, on);
  }
  /** Select every elevation of one work order, or clear them when all are already selected. */
  function unschedToggleWo(workOrderId) {
    const ids = unschedWos.find(w => w.work_order_id === workOrderId).elevations.map(e => e.id);
    const on = !ids.every(id => unschedPicked.has(id));
    ids.forEach(id => unschedCheck(id, on));
  }
  function unschedClear() { [...unschedPicked].forEach(id => unschedCheck(id, false)); }

  /** Open the New Shipment form filled in from the picked elevations. */
  function shipmentFromPicked() {
    const from = unschedWos.map(w => ({ ...w, elevations: w.elevations.filter(e => unschedPicked.has(e.id)) })).filter(w => w.elevations.length);
    if (!from.length) return;
    const jobs = [...new Map(from.filter(w => w.job).map(w => [w.job.id, w.job])).values()];
    shipmentForm(null, null, {
      jobs,
      work_orders: from.map(w => ({ label: w.label, tags: w.elevations.map(e => e.tag || '#' + e.id) })),
      elevation_ids: from.flatMap(w => w.elevations.map(e => e.id)),
      load_type_ids: [...new Set(from.flatMap(w => w.elevations.map(e => e.default_shipment_type_id)).filter(Boolean))],
      // The soonest due date among the work orders; destination as an automatic draft would set it.
      ship_date: from.map(w => w.due_date).filter(Boolean).sort()[0] || '',
      destination: jobs.length === 1 ? (jobs[0].site_address || '') : '',
    });
  }

  const newShipment = () => shipmentForm(null, new URLSearchParams(location.search).get('job'));

  // ---- inspection criteria & load categories ----
  let shElevTypes = [];
  const BUILD_LABEL = { assemble: 'Assembled', kit: 'Kitted' };

  async function loadTypes() {
    const [opts, criteria] = await Promise.all([flApi('/shipment-criteria/tag-options'), flApi('/shipment-criteria')]);
    shTypes = opts.load_types; shElevTypes = opts.elevation_types; shCriteria = criteria;
    renderCriteria();
    document.getElementById('typeRows').innerHTML = shTypes.map(t => `<div class="list-group-item d-flex align-items-center gap-2">
        <div class="flex-grow-1">${esc(t.name)} ${t.is_active ? '' : flBadge('Inactive', 'secondary')}</div>
        <button class="btn btn-sm" onclick="renameType(${t.id})">Rename</button>
        <button class="btn btn-sm" onclick="toggleType(${t.id})">${t.is_active ? 'Deactivate' : 'Activate'}</button>
        <button class="btn btn-sm btn-outline-danger" onclick="deleteType(${t.id})">Delete</button></div>`).join('')
      || '<div class="list-group-item text-muted">No categories yet.</div>';
  }

  /** Badges for a criterion's tags; both builds of one elevation type read as just the type. */
  function appliesToHtml(c) {
    if (c.every_shipment) return flBadge('Every shipment', 'green');
    const badges = (c.load_type_ids || []).map(id => shTypes.find(t => t.id === id)).filter(Boolean).map(t => flBadge('Load: ' + t.name, 'azure'));
    const builds = new Map();
    (c.elevation_tags || []).forEach(t => { if (!builds.has(t.type_id)) builds.set(t.type_id, []); builds.get(t.type_id).push(t.build); });
    builds.forEach((list, typeId) => {
      const name = typeId === null ? 'Any elevation' : (shElevTypes.find(t => t.id === typeId) || {}).name;
      if (name) badges.push(flBadge(name + (list.length > 1 ? '' : ' · ' + BUILD_LABEL[list[0]]), 'purple'));
    });
    return badges.join(' ') || '<span class="text-warning small"><i class="ti ti-alert-triangle me-1"></i>No tags: never asked</span>';
  }

  function renderCriteria() {
    document.getElementById('critRows').innerHTML = shCriteria.map(c => `<tr class="${c.is_active ? '' : 'opacity-50'}" data-id="${c.id}" draggable="true" ondragstart="critDragStart(event)" ondragend="critDragEnd(event)">
        <td><i class="ti ti-grip-vertical text-muted" style="cursor:grab" title="Drag to reorder"></i></td>
        <td><div>${esc(c.label)} ${c.is_active ? '' : flBadge('Off', 'secondary')}</div><div class="small text-muted">${esc(SH.INPUTS[c.input_type])}${c.unit ? ' (' + esc(c.unit) + ')' : ''}
          ${c.required ? ' · required' : ''}${c.photo_required && c.input_type !== 'photo' ? ' · photo' : ''}${c.critical ? ' · critical' : ''}</div></td>
        <td class="text-nowrap">${c.ask_pre ? flBadge('Pre-Trip', 'secondary') : ''} ${c.ask_post ? flBadge('Post-Trip', 'orange') : ''}</td>
        <td>${appliesToHtml(c)}</td>
        <td class="text-end text-nowrap"><button class="btn btn-sm btn-icon" title="Edit" onclick="criterionModal(${c.id})"><i class="ti ti-pencil"></i></button>
          <button class="btn btn-sm btn-icon text-danger" title="Delete" onclick="deleteCriterion(${c.id})"><i class="ti ti-trash"></i></button></td></tr>`).join('')
      || '<tr><td colspan="5" class="text-center text-muted py-3">No criteria yet.</td></tr>';
  }

  // ---- drag-and-drop ordering of the criteria list ----
  let dragEl = null;
  function critDragStart(e) { dragEl = e.currentTarget; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', dragEl.dataset.id); setTimeout(() => dragEl && dragEl.classList.add('opacity-50'), 0); }
  function critDragEnd() { if (dragEl) dragEl.classList.remove('opacity-50'); dragEl = null; }
  function critDragOver(e) {
    if (!dragEl) return;
    e.preventDefault();
    const list = e.currentTarget;
    const after = [...list.querySelectorAll('[data-id]')].find(el => el !== dragEl && e.clientY < el.getBoundingClientRect().top + el.offsetHeight / 2);
    if (after) list.insertBefore(dragEl, after); else list.appendChild(dragEl);
  }
  async function critDrop(e) {
    e.preventDefault();
    if (!dragEl) return;
    const ids = [...e.currentTarget.querySelectorAll('[data-id]')].map(el => +el.dataset.id);
    try { await flApi('/shipment-criteria/reorder', 'POST', { ids }); }
    catch (err) { /* flApi already notified */ }
    loadTypes();
  }

  function addType() {
    flModal('Add category', flField('name', 'Name (e.g. Hardware, Louvers)', '', 'text', 'required', 'col-12'), async f => {
      await flApi('/shipment-types', 'POST', { name: f.elements.name.value }); loadTypes();
    }, 'Add');
  }
  function renameType(id) {
    const t = shTypes.find(x => x.id === id);
    flModal('Rename category', flField('name', 'Name', t.name, 'text', 'required', 'col-12'), async f => {
      await flApi('/shipment-types/' + id, 'PUT', { name: f.elements.name.value }); loadTypes();
    });
  }
  async function toggleType(id) {
    const t = shTypes.find(x => x.id === id);
    await flApi('/shipment-types/' + id, 'PUT', { is_active: !t.is_active }); loadTypes();
  }
  function deleteType(id) { flConfirm('Delete this category? Criteria lose its tag.', async () => { await flApi('/shipment-types/' + id, 'DELETE'); loadTypes(); }); }

  function criterionModal(id = null) {
    const c = id ? shCriteria.find(x => x.id === id)
      : { input_type: 'pass_fail', required: true, photo_required: false, critical: false, is_active: true, ask_pre: true, ask_post: true, every_shipment: false, options: [] };
    const chk = (n, l, v, col = 'col-6 col-md-3') => `<div class="${col}"><label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="${n}" ${v ? 'checked' : ''}><span class="form-check-label">${l}</span></label></div>`;
    const loads = new Set(c.load_type_ids || []);
    const elevs = new Set((c.elevation_tags || []).map(t => (t.type_id ?? '') + ':' + t.build));
    // Inactive categories and elevation types are offered only while the criterion still carries their tag.
    const loadChoices = shTypes.filter(t => t.is_active || loads.has(t.id));
    const elevChoices = [{ id: '', name: 'Any elevation type' }, ...shElevTypes.filter(t => t.active || elevs.has(t.id + ':assemble') || elevs.has(t.id + ':kit'))];
    const form = flModal(id ? 'Edit criterion' : 'Add criterion',
      flField('label', 'Check (what the crew confirms)', c.label || '', 'text', 'required', 'col-12') +
      flSelect('input_type', 'Answer type', flOpts(Object.entries(SH.INPUTS).map(([k, name]) => ({ id: k, name })), c.input_type)) +
      flField('unit', 'Unit (number type)', c.unit || '', 'text', 'maxlength="20"') +
      flText('options', 'Choices (one per line, for Choice list)', (c.options || []).join('\n'), 3) +
      chk('required', 'Required', c.required) + chk('photo_required', 'Photo needed', c.photo_required) + chk('critical', 'Critical', c.critical) + chk('is_active', 'Active', c.is_active) +
      `<div class="col-12 small text-muted">Photos answer type: one or more pictures; Required means at least one. Photo needed: pass/fail items require a photo when they fail; other types always. Critical: a failure fails the whole inspection.</div>
       <div class="col-12"><h4 class="mb-0">When it is asked</h4></div>` +
      chk('ask_pre', 'Pre-Trip (before shipping)', c.ask_pre) + chk('ask_post', 'Post-Trip (on delivery)', c.ask_post) +
      `<div class="col-12"><h4 class="mb-0">Applies to</h4></div>` +
      chk('every_shipment', 'Every shipment', c.every_shipment, 'col-12') +
      `<div class="col-12" id="critTags"><div class="row g-3">
        <div class="col-md-6"><div class="form-label">Elevations on the shipment</div>
          <table class="table table-sm table-vcenter mb-0"><thead><tr><th>Type</th><th class="text-center">Assembled</th><th class="text-center">Kitted</th></tr></thead>
          <tbody>${elevChoices.map(t => `<tr><td>${esc(t.name)}</td>${['assemble', 'kit'].map(b => `<td class="text-center"><input type="checkbox" class="form-check-input m-0" aria-label="${esc(t.name)} ${BUILD_LABEL[b]}"
            data-elev="${t.id}" data-build="${b}" ${elevs.has(t.id + ':' + b) ? 'checked' : ''}></td>`).join('')}</tr>`).join('')}</tbody></table></div>
        <div class="col-md-6"><div class="form-label">Load categories</div>${loadChoices.map(t => `<label class="form-check"><input type="checkbox" class="form-check-input" data-load="${t.id}" ${loads.has(t.id) ? 'checked' : ''}><span class="form-check-label">${esc(t.name)}</span></label>`).join('') || '<div class="text-muted small">No categories yet.</div>'}</div>
        <div class="col-12 small text-muted">Asked when any ticked box matches. For both builds of a type, tick Assembled and Kitted.</div></div></div>`,
      async f => {
        const val = n => f.elements[n].value.trim();
        const on = n => f.elements[n].checked;
        const d = { label: val('label'), input_type: val('input_type'), unit: val('unit') || null,
          options: val('input_type') === 'choice' ? val('options').split('\n').map(x => x.trim()).filter(Boolean) : [] };
        ['required', 'photo_required', 'critical', 'is_active', 'ask_pre', 'ask_post', 'every_shipment'].forEach(n => { d[n] = on(n); });
        d.load_type_ids = [...f.querySelectorAll('[data-load]:checked')].map(x => +x.dataset.load);
        d.elevation_tags = [...f.querySelectorAll('[data-elev]:checked')].map(x => ({ type_id: x.dataset.elev ? +x.dataset.elev : null, build: x.dataset.build }));
        if (id) await flApi('/shipment-criteria/' + id, 'PUT', d); else await flApi('/shipment-criteria', 'POST', d);
        loadTypes();
      }, 'Save', 'modal-lg modal-dialog-scrollable');
    // "Every shipment" makes the other tags moot.
    const every = form.elements.every_shipment;
    const sync = () => form.querySelector('#critTags').classList.toggle('d-none', every.checked);
    every.addEventListener('change', sync); sync();
  }
  function deleteCriterion(id) { flConfirm('Delete this criterion? Past inspections keep their results.', async () => { await flApi('/shipment-criteria/' + id, 'DELETE'); loadTypes(); }); }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('th.sortable').forEach(th => th.addEventListener('click', () => sortBy(th.dataset.sort)));
    document.getElementById('shStatus').innerHTML = '<option value="">All statuses</option>' + Object.entries(SH.STATUS).map(([k, v]) => `<option value="${k}">${v[0]}</option>`).join('');
    document.getElementById('shStatus').addEventListener('change', loadShipments);
    let t; document.getElementById('shSearch').addEventListener('input', () => { clearTimeout(t); t = setTimeout(loadShipments, 250); });
    document.querySelectorAll('.nav-tabs .nav-link').forEach(a => a.addEventListener('click', e => { e.preventDefault(); history.replaceState(null, '', a.getAttribute('href')); showTab(a.dataset.tab); }));
    showTab(location.hash.slice(1));
    if (new URLSearchParams(location.search).get('job') && typeof hasPermission === 'function' && hasPermission('shipments.manage')) newShipment();
  });
</script>
@endpush
