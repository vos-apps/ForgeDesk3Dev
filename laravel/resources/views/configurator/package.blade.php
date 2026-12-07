@extends('layouts.app')

@section('title', 'Fabrication Package')

@section('styles')
<style>
  .pk-pages { max-width: 900px; margin: 0 auto; padding-bottom: 48px; }
  .xpage { background: #fff; color: #111; margin-bottom: 20px; padding: 28px 36px; box-shadow: 0 1px 6px rgba(0,0,0,.14); font-family: 'Calibri','Carlito',Arial,Helvetica,sans-serif; font-size: 13px; line-height: 1.5; }
  .xpage-hdr { border-bottom: 3px solid #000; padding-bottom: 8px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; gap: 16px; }
  .xpage-job { font-size: 14px; font-weight: 700; text-align: right; line-height: 1.25; }
  .xpage-title { font-size: 18px; font-weight: 700; }
  /* Door = solid, frame = outline, so a stack of sheets sorts at a glance in black and white. */
  .rb-id { display: flex; align-items: center; gap: 12px; }
  .rb-kind { border: 3px solid #000; padding: 2px 10px; font-size: 17px; font-weight: 800; letter-spacing: .04em; }
  .rb-kind.door { background: #000; color: #fff; }
  .rb-tag { font-size: 34px; font-weight: 800; line-height: 1; }
  .rb-leaf { font-size: 16px; font-weight: 700; }
  .rb-specs { display: flex; flex-wrap: wrap; gap: 6px 24px; margin-bottom: 14px; }
  .rb-spec-lbl { font-size: 10.5px; color: #555; line-height: 1.2; }
  .rb-spec-val { font-size: 15px; font-weight: 700; line-height: 1.25; }
  /* Two columns as a table: unlike flex/grid it can split across printed pages in Safari too. */
  .rb-cols { display: table; table-layout: fixed; width: 100%; }
  .rb-col { display: table-cell; width: 50%; vertical-align: top; }
  .rb-col:first-child { padding-right: 10px; }
  .rb-col:last-child { padding-left: 10px; }
  .rb-block { margin-bottom: 14px; }
  .rb-title { font-size: 14px; font-weight: 800; border-bottom: 2px solid #000; padding-bottom: 1px; break-after: avoid; }
  .rb-table { width: 100%; border-collapse: collapse; font-size: 13px; line-height: 1.2; }
  .rb-table th { text-align: left; padding: 3px 8px 2px 0; font-size: 10.5px; font-weight: 400; color: #555; white-space: nowrap; border-bottom: 1px solid #999; }
  .rb-table td { padding: 3px 8px 3px 0; border-bottom: 1px solid #ddd; vertical-align: baseline; overflow-wrap: break-word; }
  .rb-table .num { white-space: nowrap; font-weight: 700; font-variant-numeric: tabular-nums; }
  .rb-table .rb-right { text-align: right; padding-right: 0; padding-left: 8px; }
  .rb-table .rb-right + th, .rb-table .rb-right + td { padding-left: 12px; }
  .rb-table .group td { font-weight: 700; padding-top: 7px; }
  .rb-sub { font-size: 10px; font-weight: 400; color: #555; }
  .rb-highlight { display: inline-block; background: #000; color: #fff; padding: 0 6px; }
  .rb-highlight .rb-sub { color: #fff; }
  .rb-note { font-size: 10.5px; color: #555; margin: 3px 0 0; }
  .rb-empty { font-size: 12px; color: #555; margin: 3px 0 0; }
  .rb-initial-box { display: inline-block; width: 56px; height: 20px; border: 1.5px solid #000; vertical-align: middle; }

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
              </div>
            </div>
          </div>
        </div>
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

<script>
let pkJobs = [];

const PK_TITLES = {
  hinge_prep: 'Hinge locations', extrusion: 'Cut parts', component: 'Components', weatherstrip: 'Weatherstripping & gaskets', hardware: 'Frame parts',
  hwlib_hardware: 'Hardware', hwlib_backers: 'Backers & fasteners', hwlib_variables: 'Prep dimensions', hwlib_inspection: 'Inspection sign-off',
};

// Too wide for half a page, whatever the saved layout says.
const PK_FULL = ['summary', 'hinge_prep'];

function pkEsc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// A dimension as read off a tape: 25.8125" -> 25 13/16"
function pkInches(text) {
  const m = String(text).match(/^(\d+(?:\.\d+)?)"$/) || String(text).match(/^[\d /]+" \((\d+(?:\.\d+)?)\)$/);
  if (!m) return null;
  const value = parseFloat(m[1]);
  let whole = Math.floor(value), n = Math.round((value - whole) * 32), d = 32;
  if (n === 32) { whole++; n = 0; }
  while (n && n % 2 === 0) { n /= 2; d /= 2; }
  return n ? `${whole ? whole + ' ' : ''}${n}/${d}"` : `${whole}"`;
}

function pkText(c) {
  // "EPT centreline (EPT_CL_BOH)": the part in brackets is secondary
  const m = String(c ?? '').trim().match(/^(.+) (\([^()]+\))$/);
  return m ? `${pkEsc(m[1])} <span class="rb-sub">${pkEsc(m[2])}</span>` : pkEsc(String(c ?? '').trim());
}

function pkCell(c, right) {
  const obj = c && typeof c === 'object' ? c : { content: c };
  const inches = pkInches(obj.content);
  const html = inches || pkText(obj.content);
  // Short text (part numbers, quantities) stays on one line; descriptions wrap.
  const cls = (inches ? 'num' : (String(obj.content ?? '').length <= 12 ? 'text-nowrap' : '')) + (right && !obj.colSpan ? ' rb-right' : '');
  return `<td class="${cls}"${obj.colSpan ? ` colspan="${obj.colSpan}"` : ''}>${obj.highlight ? `<span class="rb-highlight">${html}</span>` : html}</td>`;
}

// cols: optional booleans aligned with head — a column is shown unless cols[i] === false.
function pkTable(title, head, rows, empty, cols) {
  let h = head, r = rows;
  if (cols && cols.length) {
    const idx = head.map((_, i) => i).filter(i => cols[i] !== false);
    h = idx.map(i => head[i]);
    r = (rows || []).map(row => idx.map(i => row[i]));
  }
  // Columns nobody filled in (notes, mostly) only take room from the others.
  if (r && r.length && !r.some(row => row.some(c => c && c.colSpan))) {
    const used = h.map((_, i) => i).filter(i => r.some(row => row[i] !== '' && row[i] != null));
    h = used.map(i => h[i]);
    r = r.map(row => used.map(i => row[i]));
  }
  if (!r || !r.length) return `<div class="rb-block"><div class="rb-title">${pkEsc(title)}</div><p class="rb-empty">${pkEsc(empty || 'None')}</p></div>`;
  // A column of dimensions lines up on the right, header included.
  const right = h.map((_, i) => r.some(row => !row.some(c => c && c.colSpan) && pkInches(row[i] && typeof row[i] === 'object' ? row[i].content : row[i])));
  return `<div class="rb-block"><div class="rb-title">${pkEsc(title)}</div><table class="rb-table">
    <thead><tr>${h.map((x, i) => `<th${right[i] ? ' class="rb-right"' : ''}>${pkEsc(x)}</th>`).join('')}</tr></thead>
    <tbody>${r.map(row => `<tr${row[0]?.colSpan ? ' class="group"' : ''}>${row.map((c, i) => pkCell(c, right[i])).join('')}</tr>`).join('')}</tbody></table></div>`;
}

function pkPills(pills) {
  if (!pills || !pills.length) return '';
  return `<div class="rb-specs">${pills.map(([l, v]) => `<div><div class="rb-spec-lbl">${pkEsc(l)}</div><div class="rb-spec-val">${pkEsc(v)}</div></div>`).join('')}</div>`;
}

function pkInspection(rows) {
  return `<div class="rb-block"><div class="rb-title">${PK_TITLES.hwlib_inspection}</div><table class="rb-table">
    <thead><tr><th>Check</th><th class="rb-right">Should be</th><th>Initials</th></tr></thead>
    <tbody>${rows.map(r => `<tr><td>${pkText(r[0])}</td><td class="num rb-right">${pkEsc(r[1])}</td><td><span class="rb-initial-box"></span></td></tr>`).join('')}</tbody></table></div>`;
}

function pkBlock(kind, key, record, blocks, cols) {
  if (key === 'hwlib_inspection') return pkInspection(record.data[key]);
  if (key !== 'hwlib_variables') return pkTable(PK_TITLES[key], blocks[kind][key][2], record.data[key], undefined, cols);
  const rows = record.data[key];
  const note = rows.some(r => r.some(c => c && c.highlight)) ? '<p class="rb-note">Black = different from standard, or verify by hand.</p>' : '';
  return pkTable(PK_TITLES[key], ['Dimension', 'Value'], rows).replace(/<\/div>$/, `${note}</div>`);
}

function pkHasData(kind, key, record, blocks) {
  if (!blocks[kind][key]) return false;
  if (blocks[kind][key][1]) return true; // alwaysShow
  if (key === 'summary') return !!(record.pills && record.pills.length);
  return !!(record.data[key] && record.data[key].length);
}

let pkJobName = '';
let pkWorkOrder = '';

function pkHdr(title) {
  return `<div class="xpage-hdr"><div class="xpage-title">${pkEsc(title)}</div>${pkJobName ? `<div class="xpage-job">${pkEsc(pkJobName)}</div>` : ''}</div>`;
}

// Half-width blocks fill two columns, each going to whichever is shorter so far. A full-width block starts below them.
function pkArrange(blocks) {
  let html = '', cols = [[], []], heights = [0, 0];
  const flush = () => {
    if (cols[1].length) html += `<div class="rb-cols"><div class="rb-col">${cols[0].join('')}</div><div class="rb-col">${cols[1].join('')}</div></div>`;
    else html += cols[0].join('');
    cols = [[], []]; heights = [0, 0];
  };
  blocks.forEach(b => {
    if (b.full) { flush(); html += b.html; return; }
    const i = heights[1] < heights[0] ? 1 : 0;
    cols[i].push(b.html);
    heights[i] += b.rows + 3;
  });
  flush();
  return html;
}

function pkRecordPage(record, layouts, blocks) {
  const layout = (layouts[record.kind] || []).filter(it => it.enabled !== false && pkHasData(record.kind, it.key, record, blocks));
  const pill = label => (record.pills.find(([l]) => l === label) || [])[1];
  const header = `<div class="xpage-hdr">
    <div class="rb-id"><span class="rb-kind ${record.kind}">${record.kind.toUpperCase()}</span><span class="rb-tag">${pkEsc(pill('TAG'))}</span>${pill('LEAF') ? `<span class="rb-leaf">${pkEsc(pill('LEAF'))}</span>` : ''}</div>
    <div class="xpage-job">${pkEsc(pkJobName)}${pkWorkOrder ? `<br>${pkEsc(pkWorkOrder)}` : ''}</div></div>`;
  const specs = layout.some(it => it.key === 'summary') ? pkPills(record.pills.filter(([l]) => l !== 'TAG' && l !== 'LEAF')) : '';
  const body = pkArrange(layout.filter(it => it.key !== 'summary').map(it => ({
    html: pkBlock(record.kind, it.key, record, blocks, it.cols),
    rows: (record.data[it.key] || []).length,
    full: (it.span || 12) > 6 || PK_FULL.includes(it.key),
  })));
  return `<div class="xpage">${header}${specs}${body}</div>`;
}

function pkSimplePage(title, inner) {
  return `<div class="xpage">${pkHdr(title)}${inner}</div>`;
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
  pkRender(await authenticatedFetch(`/config/package?${qs.toString()}`));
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
