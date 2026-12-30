@extends('layouts.app')

@section('title', 'Fabrication Package')

@section('styles')
<style>
  .pk-pages { max-width: 900px; margin: 0 auto; padding-bottom: 48px; }

  @media print {
    /* Safari (all iOS browsers) ignores page breaks inside absolutely positioned, flex or grid
       containers, so hide the app chrome outright and keep every ancestor of the sheets in normal flow. */
    body > :not(#app), #app > :not(.page-wrapper) { display: none !important; }
    html, body { height: auto !important; min-height: 0 !important; background: #fff !important; }
    #app.active, #app .page-wrapper, #app .page-body, #app .page-body > .container-xl, .pk-pages {
      display: block !important; position: static !important; overflow: visible !important;
      height: auto !important; min-height: 0 !important; width: auto !important; max-width: none !important;
      margin: 0 !important; padding: 0 !important;
    }
    .xpage { box-shadow: none; margin: 0; padding: 0; }
    .xpage + .xpage { break-before: page; page-break-before: always; }
    thead { display: table-header-group; }
    tr, .rb-specs { break-inside: avoid; page-break-inside: avoid; }
    .rb-kind, .rb-highlight { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style>
@endsection

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Configurator</div>
          <h1 class="page-title">Fabrication Package</h1>
          <p class="text-muted mb-0">Door and frame sheets with hardware, backers, prep values and inspection sign-off, plus cut list, stock lengths, BOM and field-install pick list.</p>
        </div>
        <div class="col-auto ms-auto btn-list">
          <button class="btn btn-outline-secondary" onclick="pkOpenEditor()" data-permission="configurator.catalog.manage"><i class="ti ti-layout me-1"></i>Edit layout</button>
          <button class="btn btn-outline-primary" onclick="pkExportCutCsv()" data-permission="configurator.view"><i class="ti ti-file-spreadsheet me-1"></i>Cut list CSV</button>
          <button class="btn btn-primary" onclick="window.print()"><i class="ti ti-printer me-1"></i>Print / Save PDF</button>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-xl">
      <div class="card mb-3 d-print-none">
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Job</label>
              <select class="form-select" id="pk-job" onchange="pkJobChanged()" data-sort><option value="">Select a job…</option></select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Work order</label>
              <select class="form-select" id="pk-wo" onchange="pkLoad()" data-sort><option value="">All work orders</option></select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Sections</label>
              <div class="d-flex flex-wrap gap-3">
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="doors" checked onchange="pkLoad()"><span class="form-check-label">Doors</span></label>
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="frames" checked onchange="pkLoad()"><span class="form-check-label">Frames</span></label>
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="cut_list" checked onchange="pkLoad()"><span class="form-check-label">Cut list</span></label>
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="stock" checked onchange="pkLoad()"><span class="form-check-label">Stock</span></label>
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="bom" checked onchange="pkLoad()"><span class="form-check-label">BOM</span></label>
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="field_install" checked onchange="pkLoad()"><span class="form-check-label">Field install</span></label>
                <label class="form-check"><input class="form-check-input pk-sec" type="checkbox" value="templates" checked onchange="pkLoad()"><span class="form-check-label">Hardware templates</span></label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-3 d-print-none" id="pk-templates" style="display:none">
        <div class="card-header">
          <div>
            <h3 class="card-title">Hardware templates</h3>
            <div class="text-muted small">These print separately from the sheets. Set the printer scale to 100% (actual size).</div>
          </div>
          <div class="card-actions"><button class="btn btn-primary" id="pk-templates-print" onclick="pkPrintTemplates()"><i class="ti ti-printer me-1"></i>Open templates PDF</button></div>
        </div>
        <div class="table-responsive"><table class="table table-vcenter card-table">
          <thead><tr><th>Hardware</th><th>Template</th><th>Doors</th></tr></thead>
          <tbody id="pk-templates-rows"></tbody>
        </table></div>
      </div>

      <div class="pk-pages" id="pk-pages"><div class="text-muted">Select a job to build the package.</div></div>
    </div>
  </main>
</div>


<div class="modal modal-blur fade" id="pk-editor-modal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Sheet layout</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted">Order, width and visibility of the blocks on each door / frame sheet. Half-width blocks sit side by side. Only the format changes &mdash; the data is always live.</p>
        <ul class="nav nav-tabs mb-3" id="pk-ed-tabs">
          <li class="nav-item"><a href="#" class="nav-link active" onclick="pkEdSwitch('door'); return false;">Door sheet</a></li>
          <li class="nav-item"><a href="#" class="nav-link" onclick="pkEdSwitch('frame'); return false;">Frame sheet</a></li>
        </ul>
        <div id="pk-ed-body"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="pkEdSave()">Save layout</button>
      </div>
    </div>
  </div>
</div>

@include('configurator.partials.package-sheet')

<script>
let pkJobs = [];
let pkQuery = '';   // what the package on screen was built from

function pkRenderTemplates(templates) {
  document.getElementById('pk-templates').style.display = templates.length ? '' : 'none';
  document.getElementById('pk-templates-print').disabled = templates.every(t => t.missing);
  document.getElementById('pk-templates-rows').innerHTML = templates.map(t => `<tr><td>${pkEsc(t.item)}</td>
    <td>${t.missing ? `${pkEsc(t.title)} <span class="badge bg-danger-lt">File missing, will not print</span>` : `<a href="${pkEsc(t.url)}" target="_blank" rel="noopener">${pkEsc(t.title)}</a>`}</td>
    <td>${pkEsc(t.doors)}</td></tr>`).join('');
}

async function pkPrintTemplates() {
  // Opened before the request, or the browser blocks it as a pop-up.
  const tab = window.open('', '_blank');
  const btn = document.getElementById('pk-templates-print');
  btn.disabled = true;
  try {
    const response = await apiCall(`/config/package/templates-pdf?${pkQuery}`);
    if (!response.ok) { const err = await response.json().catch(() => ({})); throw new Error(err.message || 'The templates could not be opened.'); }
    const url = URL.createObjectURL(await response.blob());
    if (tab) tab.location = url; else window.location = url;
  } catch (err) { tab?.close(); showNotification(err.message, 'danger'); }
  finally { btn.disabled = false; }
}

function pkRender(data) {
  const m = data.meta;
  pkJobName = m.job || '';
  pkWorkOrder = (m.work_order || '').includes(',') ? '' : m.work_order || '';   // several: can't tell which is this sheet's
  // The summary page only earns its own sheet when it carries the cut list or stock tables.
  let html = !data.cut_list.length && !data.stock.length ? '' : pkSimplePage('Fabrication package',
    pkPills([['JOB', m.job || '—'], ['WORK ORDER', m.work_order || '—'], ['DATE', m.date], ['OPENINGS', String(m.records)]])
    + (data.cut_list.length ? pkTable('Cut list', ['Part Number', 'Cut Length', 'Qty', 'Source'], data.cut_list) : '')
    + (data.stock.length ? pkTable('Stock lengths', ['Part Number', 'Stock Length', 'Total Lineal', 'Sticks Required'], data.stock) : ''));

  // Doors and frames in opening order; an opening's door sheet prints right above its frame.
  html += data.records.map(r => pkRecordPage(r, data.layouts, data.blocks)).join('');

  if (data.bom.length) html += pkSimplePage('Hardware for the whole set', pkTable('Bill of materials', ['Type', 'Category', 'Item', 'Ref', 'Model / PN', 'Total Qty'], data.bom));
  if (data.field_install.length) html += pkSimplePage('Field install', pkTable('Pick list', ['Item', 'Model / PN', 'Qty', 'Door / Opening'], data.field_install));
  document.getElementById('pk-pages').innerHTML = html;
}

async function pkLoadSources() {
  const data = await authenticatedFetch('/config/package/sources');
  pkJobs = data.jobs || [];
  const sel = document.getElementById('pk-job');
  sel.innerHTML = '<option value="">Select a job…</option>' + pkJobs.map((j, i) => `<option value="${i}">${pkEsc(j.name)}</option>`).join('');
  const deep = new URLSearchParams(location.search).get('job');
  if (deep) {
    const idx = pkJobs.findIndex(j => String(j.id) === deep);
    if (idx >= 0) { sel.value = idx; pkJobChanged(); }
  }
}

function pkJobChanged() {
  const job = pkJobs[document.getElementById('pk-job').value];
  document.getElementById('pk-wo').innerHTML = '<option value="">All work orders</option>'
    + (job ? job.work_orders.map((w, i) => `<option value="${i}">${pkEsc(w.name)} (${w.count})</option>`).join('') : '');
  pkLoad();
}

async function pkExportCutCsv() {
  const job = pkJobs[document.getElementById('pk-job').value];
  if (!job) { showNotification('Select a job first.', 'warning'); return; }
  const woIdx = document.getElementById('pk-wo').value;
  const ids = woIdx === '' ? [...new Set(job.work_orders.flatMap(w => w.configuration_ids))] : job.work_orders[woIdx].configuration_ids;
  if (!ids.length) { showNotification('No configurations.', 'warning'); return; }
  const qs = new URLSearchParams();
  ids.forEach(i => qs.append('configuration_ids[]', i));
  // Only this work order's pieces of each opening (its door sheets, its frame sheets, or both).
  if (woIdx !== '' && job.work_orders[woIdx].id) qs.set('work_order_id', job.work_orders[woIdx].id);
  // Door / frame checkboxes decide which cuts are included; the other sections don't apply to the CSV.
  document.querySelectorAll('.pk-sec').forEach(b => { if (b.value === 'doors' || b.value === 'frames') qs.set(`sections[${b.value}]`, b.checked ? '1' : '0'); });
  try {
    const response = await apiCall(`/config/package/cut-list-csv?${qs.toString()}`);
    if (!response.ok) { const err = await response.json().catch(() => ({})); showNotification(err.message || 'CSV export failed', 'danger'); return; }
    const blob = await response.blob();
    const match = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/);
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = match ? match[1] : 'CutList.csv';
    document.body.appendChild(a); a.click(); document.body.removeChild(a);
    URL.revokeObjectURL(a.href);
  } catch (err) { showNotification('Failed to export cut list CSV', 'danger'); }
}

async function pkLoad() {
  const job = pkJobs[document.getElementById('pk-job').value];
  const out = document.getElementById('pk-pages');
  pkRenderTemplates([]);
  if (!job) { out.innerHTML = '<div class="text-muted">Select a job to build the package.</div>'; return; }
  const woIdx = document.getElementById('pk-wo').value;
  const ids = woIdx === '' ? [...new Set(job.work_orders.flatMap(w => w.configuration_ids))] : job.work_orders[woIdx].configuration_ids;
  if (!ids.length) { out.innerHTML = '<div class="text-muted">No configurations.</div>'; return; }

  out.innerHTML = '<div class="text-muted">Building package…</div>';
  const qs = new URLSearchParams();
  ids.forEach(i => qs.append('configuration_ids[]', i));
  // Only this work order's pieces of each opening (its door sheets, its frame sheets, or both).
  if (woIdx !== '' && job.work_orders[woIdx].id) qs.set('work_order_id', job.work_orders[woIdx].id);
  document.querySelectorAll('.pk-sec').forEach(b => qs.set(`sections[${b.value}]`, b.checked ? '1' : '0'));
  pkQuery = qs.toString();
  const data = await authenticatedFetch(`/config/package?${pkQuery}`);
  pkRender(data);
  pkRenderTemplates(data.templates);
}


// ── Layout editor ────────────────────────────────────────────────────────
let pkEd = { type: 'door', layouts: {}, blocks: {} };

async function pkOpenEditor() {
  const data = await authenticatedFetch('/config/pdf-templates');
  pkEd.blocks = data.blocks;
  pkEd.layouts = JSON.parse(JSON.stringify(data.layouts));
  // blocks missing from a saved layout are appended (disabled) so nothing is unreachable
  for (const t of ['door', 'frame']) {
    const have = new Set(pkEd.layouts[t].map(i => i.key));
    Object.keys(pkEd.blocks[t]).forEach(k => { if (!have.has(k)) pkEd.layouts[t].push({ key: k, span: 12, enabled: false }); });
  }
  pkEdSwitch('door');
  bootstrap.Modal.getOrCreateInstance(document.getElementById('pk-editor-modal')).show();
}

function pkEdSwitch(type) {
  pkEd.type = type;
  document.querySelectorAll('#pk-ed-tabs .nav-link').forEach((a, i) => a.classList.toggle('active', (i === 0) === (type === 'door')));
  pkEdRender();
}

function pkEdRender() {
  const layout = pkEd.layouts[pkEd.type];
  document.getElementById('pk-ed-body').innerHTML = layout.map((it, i) => {
    const def = pkEd.blocks[pkEd.type][it.key];
    const cols = def[2];
    return `<div class="border rounded p-2 mb-2">
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" ${it.enabled !== false ? 'checked' : ''} onchange="pkEdSet(${i}, 'enabled', this.checked)"><span class="form-check-label fw-bold">${pkEsc(def[0])}</span></label>
        <span class="ms-auto d-flex align-items-center gap-2">
          ${PK_FULL.includes(it.key) ? '' : `<select class="form-select form-select-sm" style="width:auto" aria-label="Width" onchange="pkEdSet(${i}, 'span', parseInt(this.value, 10))">
            <option value="6">Half width</option><option value="12" ${(it.span || 12) > 6 ? 'selected' : ''}>Full width</option>
          </select>`}
          <button class="btn btn-sm btn-icon" ${i === 0 ? 'disabled' : ''} onclick="pkEdMove(${i}, -1)"><i class="ti ti-arrow-up"></i></button>
          <button class="btn btn-sm btn-icon" ${i === layout.length - 1 ? 'disabled' : ''} onclick="pkEdMove(${i}, 1)"><i class="ti ti-arrow-down"></i></button>
        </span>
      </div>
      ${cols ? `<div class="mt-2 d-flex flex-wrap gap-3">${cols.map((c, ci) => `<label class="form-check mb-0"><input class="form-check-input" type="checkbox" ${(it.cols || [])[ci] !== false ? 'checked' : ''} onchange="pkEdCol(${i}, ${ci}, this.checked)"><span class="form-check-label small">${pkEsc(c)}</span></label>`).join('')}</div>` : ''}
    </div>`;
  }).join('');
}

function pkEdSet(i, field, value) { pkEd.layouts[pkEd.type][i][field] = value; }
function pkEdCol(i, ci, on) {
  const it = pkEd.layouts[pkEd.type][i];
  const n = pkEd.blocks[pkEd.type][it.key][2].length;
  it.cols = it.cols || Array(n).fill(true);
  it.cols[ci] = on;
  if (it.cols.every(Boolean)) delete it.cols;
}
function pkEdMove(i, d) {
  const l = pkEd.layouts[pkEd.type];
  [l[i], l[i + d]] = [l[i + d], l[i]];
  pkEdRender();
}
async function pkEdSave() {
  for (const t of ['door', 'frame']) {
    const layout = pkEd.layouts[t].map(it => ({ key: it.key, span: it.span || 12, enabled: it.enabled !== false, ...(it.cols ? { cols: it.cols } : {}) }));
    await authenticatedFetch(`/config/pdf-templates/${t}`, { method: 'PUT', body: JSON.stringify({ layout }) });
  }
  bootstrap.Modal.getInstance(document.getElementById('pk-editor-modal')).hide();
  pkLoad();
}

document.addEventListener('DOMContentLoaded', () => { window.sessionReady.then(pkLoadSources); });
</script>
@endsection
