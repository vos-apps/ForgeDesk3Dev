@extends('layouts.app')

@section('title', 'Frame Series Editor - ForgeDesk')

@section('content')
<style>
  .fse-list { max-height: 72vh; overflow-y: auto; }
  .fse-list .list-group-item.active { background: var(--tblr-primary-lt); color: inherit; border-color: var(--tblr-primary); }
  .fse-list .fse-unused { opacity: .55; }
  .fse-list .list-group-item { padding: .25rem .75rem; line-height: 1.25; }
  .fse-list .fse-line { display: flex; align-items: center; gap: .5rem; white-space: nowrap; }
  .fse-list .fse-line > .fse-clip { overflow: hidden; text-overflow: ellipsis; min-width: 0; }
  .fse-list .fse-tags { font-size: .7rem; }
  .fse-list .fse-section { padding: .2rem .75rem; font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; background: var(--tblr-bg-surface-secondary); }
  .fse-list .fse-group { font-weight: 600; padding-left: 1rem; }
  .fse-list .fse-part { padding-left: 1.75rem; }
  .fse-sticky { position: sticky; top: .75rem; }
  .fse-part-note { font-size: .75rem; color: var(--tblr-secondary); overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
  .fse-menu { position: absolute; z-index: 1050; max-height: 260px; overflow-y: auto; min-width: 20rem; }
  .fse-term { display: grid; grid-template-columns: 5rem minmax(9rem, 12rem) minmax(9rem, 1fr) auto; gap: .35rem; align-items: center; margin-bottom: .35rem; }
  .fse-glazing { display: flex; flex-wrap: wrap; gap: .25rem; }
  @media (max-width: 1199px) { .fse-sticky { position: static; } .fse-list { max-height: 40vh; } }
  @media (max-width: 767px) { .fse-term { grid-template-columns: 5rem 1fr; } }
</style>

<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-fluid">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle"><a href="/config/admin">Configurator Admin</a> · Frame series editor</div>
          <h1 class="page-title" id="fse-title">Loading…</h1>
        </div>
        <div class="col-auto d-flex gap-2 align-items-center">
          <span class="text-warning small" id="fse-dirty"></span>
          <button type="button" class="btn" id="fse-discard" onclick="fseDiscard()" data-permission="configurator.catalog.manage" disabled>Discard</button>
          <button type="button" class="btn btn-primary" id="fse-save" onclick="fseSave()" data-permission="configurator.catalog.manage" disabled>Save series</button>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-fluid">
      <div class="card mb-3">
        <div class="card-body py-2">
          <div class="d-flex flex-wrap gap-2 align-items-end fse-test">
            <strong class="me-2">Test opening</strong>
            <label class="small">Width<input type="number" step="any" class="form-control form-control-sm" style="width:6rem" id="fse-t-width" value="36"></label>
            <label class="small">Height<input type="number" step="any" class="form-control form-control-sm" style="width:6rem" id="fse-t-height" value="84"></label>
            <label class="small">Type<select class="form-select form-select-sm" id="fse-t-type"><option value="single">Single</option><option value="pair">Pair</option></select></label>
            <label class="form-check small mb-1"><input type="checkbox" class="form-check-input" id="fse-t-threshold">Threshold</label>
            <label class="form-check small mb-1"><input type="checkbox" class="form-check-input" id="fse-t-transom">Transom</label>
            <label class="small fse-transom-only">Frame height<input type="number" step="any" class="form-control form-control-sm" style="width:7rem" id="fse-t-total" value="108"></label>
            <label class="small fse-transom-only">Glazing<select class="form-select form-select-sm" id="fse-t-glazing"><option value="0.25">1/4"</option><option value="0.375">3/8"</option><option value="0.5">1/2"</option><option value="1.0" selected>1"</option></select></label>
          </div>
          <div class="small mt-1" id="fse-t-summary" aria-live="polite"></div>
        </div>
      </div>

      <div class="row row-cards">
        <div class="col-12 col-xl-4">
          <div class="card fse-sticky">
            <div class="card-header">
              <h3 class="card-title">Parts <span class="text-muted ms-1" id="fse-count"></span></h3>
              <div class="card-actions d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-primary" id="fse-combine" style="display:none" onclick="fseCombineJambs()" data-permission="configurator.catalog.manage">Combine jambs</button><button type="button" class="btn btn-sm btn-primary" onclick="fseAddRow()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add part</button></div>
            </div>
            <div class="list-group list-group-flush fse-list" id="fse-list"></div>
          </div>
        </div>
        <div class="col-12 col-xl-8">
          <div id="fse-editor"></div>
        </div>
      </div>
    </div>
  </main>
</div>

<div class="list-group shadow fse-menu" id="fse-menu" style="display:none"></div>

<div class="modal modal-blur fade" id="fse-part-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="fse-part-form">
        <div class="modal-header"><h5 class="modal-title">New part</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <p class="text-muted small">Adds the part to inventory as a special-order item with no stock and no cost.</p>
          <div class="mb-3"><label class="form-label">Part number</label><input type="text" class="form-control" id="fse-part-number" maxlength="100" required></div>
          <div class="mb-3"><label class="form-label">Description</label><input type="text" class="form-control" id="fse-part-description" maxlength="255" required></div>
          <div class="row">
            <div class="col-7 mb-3"><label class="form-label">Supplier</label><select class="form-select" id="fse-part-supplier" required></select></div>
            <div class="col-5 mb-3"><label class="form-label">Stock length (in)</label><input type="number" step="any" min="0" class="form-control" id="fse-part-length" placeholder="e.g. 288"></div>
          </div>
          <label class="form-label">Finishes <span class="text-muted">(one inventory item each; none for unfinished parts like gaskets)</span></label>
          <div id="fse-part-finishes"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Create part</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const FSE_SERIES_ID = @json($seriesId);
const FSE_DUTIES = @json(\App\Services\Configurator\BackerSelection::DUTIES);
const FSE_CONDITIONS = [['', 'Always'], ['single', 'Single only'], ['pair', 'Pair only'], ['transom', 'Transom only'], ['threshold', 'Threshold only'], ['transom_pair', 'Transom + pair']];
const FSE_QTY_TYPES = [['per_opening', 'Per opening'], ['per_door', 'Per profile'], ['per_length', 'Per foot of cut']];
const FSE_TERMS = [['W', 'Opening width'], ['H', 'Opening height'], ['TH', 'Total frame height'], ['section', 'Section height of…'], ['if_threshold', 'Threshold height, if used'], ['fixed', 'Fixed amount']];
const FSE_SIDES = [['', 'Not a jamb side'], ['hinge', 'Hinge side (LH + RH on a pair)'], ['lock', 'Lock side (singles only)']];
// Cut lengths a part can use instead of its standard one.
const FSE_VARIANTS = [['threshold', 'With a threshold'], ['transom', 'With a transom'], ['transom_threshold', 'With a transom and a threshold']];
const FSE_SHORT = { W: 'W', H: 'H', TH: 'TH', if_threshold: 'IfThreshold' };

const fse = { data: null, rows: [], selected: null, original: '', uid: 0, results: new Map(), saving: false };

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
const fseCanManage = () => currentUser?.role === 'admin' || hasPermission('configurator.catalog.manage');
const fseCanCreateParts = () => currentUser?.role === 'admin' || hasPermission('inventory.create');
const fsePartLabel = p => p ? `${p.part_number || ''}${p.finish ? ' (' + p.finish + ')' : ''}` : '';

// ---- Draft model ----
const fseGlazingKey = n => Math.round(Number(n) * 10000) / 10000;
const fseGlass = list => (list || []).map(fseGlazingKey);
const fseGlassOut = list => list.length ? [...list].sort((a, b) => a - b) : null;

// A stored term -> an editable one. A negative constant is shown as a subtraction.
function fseDraftTerm(t) {
  let sign = Number(t?.sign) < 0 ? -1 : 1, type = t?.var || 'W', ref = '', value = '';
  if (type.startsWith('section:')) { ref = type.slice(8); type = 'section'; }
  if (type === 'fixed') {
    let n = Number(t?.value || 0);
    if (n < 0) { n = -n; sign = -sign; }
    value = t ? String(n) : '';
  }
  return { uid: ++fse.uid, sign: String(sign), type, ref, value };
}
function fseStoredTerm(t) {
  const sign = Number(t.sign);
  if (t.type === 'section') return { sign, var: 'section:' + t.ref };
  if (t.type === 'fixed') return { sign, var: 'fixed', value: Number(t.value) };
  return { sign, var: t.type };
}

// 64ths read better as fractions, which is how detail sheets give them.
function fseFraction(value) {
  const parts = value * 64;
  if (!Number.isFinite(value) || value <= 0 || Math.abs(parts - Math.round(parts)) > 1e-9 || Number.isInteger(value)) return '';
  let num = Math.round(parts) % 64, den = 64;
  while (num % 2 === 0) { num /= 2; den /= 2; }
  const whole = Math.floor(value);
  return (whole ? whole + ' ' : '') + num + '/' + den;
}
// Read-only rendering of a stored formula.
function fseFormulaText(terms) {
  return terms.map((t, i) => {
    let sign = Number(t.sign) < 0 ? -1 : 1, body;
    if (t.var.startsWith('section:')) body = `[${t.var.slice(8) || '?'}]`;
    else if (FSE_SHORT[t.var]) body = FSE_SHORT[t.var];
    else {
      if (t.value < 0) sign = -sign;
      body = (fseFraction(Math.abs(t.value)) || String(Math.abs(t.value))) + '"';
    }
    return (i === 0 ? (sign < 0 ? '− ' : '') : (sign < 0 ? ' − ' : ' + ')) + body;
  }).join('') || '—';
}

function fseDraftPart(src) { return { product_id: src?.product_id || null, product: src?.product || null, partText: fsePartLabel(src?.product) }; }
function fseDraftFastener(f) { return { uid: ++fse.uid, id: f?.id || null, label: f?.label || '', qty_per: String(f?.qty_per ?? 1), ...fseDraftPart(f) }; }
function fseDraftComponent(c) {
  return { uid: ++fse.uid, id: c?.id || null, label: c?.label || '', qty_type: c?.qty_type || 'per_opening', qty_per: String(c?.qty_per ?? 1),
    glass: fseGlass(c?.glass_thicknesses), fasteners: (c?.fasteners || []).map(fseDraftFastener), ...fseDraftPart(c) };
}
function fseDraftRow(p) {
  return { uid: ++fse.uid, id: p?.id || null, role_label: p?.role_label || '', section_height: String(p?.section_height ?? 0),
    qty_per_opening: String(p?.qty_per_opening ?? 1), condition: p?.condition || '', glass: fseGlass(p?.glass_thicknesses),
    side: p?.jamb_side || '', formula: (p?.formula || []).map(fseDraftTerm),
    variants: Object.fromEntries(FSE_VARIANTS.map(([k]) => [k, p?.formula_variants?.[k] ? p.formula_variants[k].map(fseDraftTerm) : null])), components: (p?.components || []).map(fseDraftComponent), ...fseDraftPart(p) };
}

// The standard cut length (key 'base') and each other one the part has, as [key, terms].
const fseFormulas = r => [['base', r.formula], ...FSE_VARIANTS.map(([k]) => [k, r.variants[k]]).filter(([, terms]) => terms)];
const fseVariantLabel = key => FSE_VARIANTS.find(v => v[0] === key)?.[1] || 'Standard';
const fseStoredVariants = r => {
  const entries = fseFormulas(r).slice(1).map(([k, terms]) => [k, terms.map(fseStoredTerm)]);
  return entries.length ? Object.fromEntries(entries) : null;
};

// What gets saved; also how unsaved changes are detected, so display-only state is left out.
function fsePayload() {
  const part = x => ({ product_id: x.product_id });
  return fse.rows.map(r => ({
    id: r.id, role_label: r.role_label.trim(), ...part(r), formula: r.formula.map(fseStoredTerm),
    jamb_side: r.side || null, formula_variants: fseStoredVariants(r),
    condition: r.condition || null, glass_thicknesses: fseGlassOut(r.glass),
    section_height: r.section_height === '' ? null : Number(r.section_height), qty_per_opening: Number(r.qty_per_opening),
    components: r.components.map(c => ({
      id: c.id, label: c.label.trim(), ...part(c), qty_type: c.qty_type, qty_per: c.qty_per === '' ? null : Number(c.qty_per), glass_thicknesses: fseGlassOut(c.glass),
      fasteners: c.fasteners.map(f => ({ id: f.id, label: f.label.trim(), ...part(f), qty_per: f.qty_per === '' ? null : Number(f.qty_per) })),
    })),
  }));
}
const fseIsDirty = () => fse.data !== null && JSON.stringify(fsePayload()) !== fse.original;

function fseApplyData(data) {
  // Stay on the same part across a save or reload.
  const index = fse.rows.findIndex(r => r.uid === fse.selected);
  fse.data = data;
  fse.rows = data.profiles.map(fseDraftRow);
  fse.selected = (fse.rows[index] || fseVisibleRows()[0] || fse.rows[0])?.uid ?? null;
  fse.original = JSON.stringify(fsePayload());
}

async function fseLoad() {
  try {
    fseApplyData(await authenticatedFetch(`/config/frame-series/${FSE_SERIES_ID}/editor`));
  } catch (err) {
    document.getElementById('fse-title').textContent = 'Could not load this series';
    showNotification(err.message, 'danger');
    return;
  }
  const { series, system } = fse.data;
  document.getElementById('fse-title').textContent = `${system.name} — ${series.name} · ${system.manufacturer} · ${FSE_DUTIES[series.duty] || series.duty}`;
  fseRender();
}

// ---- Parts list (left) and editor (right) ----
const fseDisabled = () => fseCanManage() ? '' : 'disabled';
const fseOptions = (pairs, value) => pairs.map(([v, l]) => `<option value="${esc(v)}" ${v === value ? 'selected' : ''}>${esc(l)}</option>`).join('');
const fseSelected = () => fse.rows.find(r => r.uid === fse.selected);
const fseRoles = () => [...new Set(fse.rows.map(r => r.role_label.trim()).filter(Boolean))];

// Every control carries data-path ("row.component.fastener" uids, or "row.term" for a formula term) and data-k.
function fseInput(path, k, value, label, extra = '') {
  return `<input class="form-control form-control-sm" data-path="${path}" data-k="${k}" value="${esc(value)}" aria-label="${esc(label)}" placeholder="${esc(label)}" autocomplete="off" ${extra} ${fseDisabled()}>`;
}
function fseSelect(path, k, pairs, value, label) {
  return `<select class="form-select form-select-sm" data-path="${path}" data-k="${k}" aria-label="${esc(label)}" ${fseDisabled()}>${fseOptions(pairs, value)}</select>`;
}
function fsePartCell(path, obj) {
  return `<div>${fseInput(path, 'partText', obj.partText, 'Part number', 'data-part="1"')}
    <div class="fse-part-note" title="${esc(obj.product?.description || '')}">${esc(obj.product?.description || '')}</div></div>`;
}
function fseButton(icon, title, onclick, extra = '') {
  return fseCanManage() ? `<button type="button" class="btn btn-sm btn-icon ${extra}" title="${esc(title)}" aria-label="${esc(title)}" onclick="${onclick}"><i class="ti ti-${icon}"></i></button>` : '';
}
function fseGlazingHtml(path, selected) {
  return `<div class="fse-glazing" role="group" aria-label="Glazing">${fse.data.glazing_options.map(o => {
    const id = `fse-g-${path.replace(/\./g, '-')}-${String(o.value).replace('.', '_')}`;
    return `<input type="checkbox" class="btn-check" id="${id}" data-path="${path}" data-glazing="${o.value}" ${selected.includes(o.value) ? 'checked' : ''} ${fseDisabled()}>
      <label class="btn btn-sm btn-outline-primary" for="${id}">${esc(o.label)}</label>`;
  }).join('')}</div>
  <div class="form-text mt-1" data-glazing-note="${path}"></div>`;
}
const fseGlazingNote = list => list.length ? 'Used only with the ticked transom glazing (or when there is no transom).' : 'None ticked: used with any glazing.';
const fseGlazingLabels = list => list.map(v => fse.data.glazing_options.find(o => o.value === v)?.label || v).join(', ');

function fsePartnerLabel(label) {
  const swapped = label.replace(/\b(LH|RH|Left|Right)\b/gi, word => {
    const to = { lh: 'RH', rh: 'LH', left: 'Right', right: 'Left' }[word.toLowerCase()];
    return word === word.toLowerCase() ? to.toLowerCase() : to;
  });
  return swapped === label ? null : swapped;
}

// ---- Parts list groups ----
// Each group is one kind of opening and lists every part it uses, so the Always parts repeat in all six.
// The open group is read from the test opening, which keeps the lengths shown in step with it.
const FSE_SCENARIOS = [['always', 'Always'], ['threshold', 'Threshold'], ['transom', 'Transom']];
const FSE_TYPES = [['single', 'Single'], ['pair', 'Pair']];

function fseScenarioOpening(scenario, type) {
  return { opening_type: type, has_threshold: scenario === 'threshold', has_transom: scenario === 'transom' };
}
// Mirrors ConfiguratorFrameProfile::appliesTo, leaving glazing out: a part limited to another glazing stays
// listed (shown as not used) so it can still be edited.
function fseInOpening(r, o) {
  if (r.side === 'lock' && o.opening_type === 'pair') return false;
  return { single: o.opening_type === 'single', pair: o.opening_type === 'pair', transom: o.has_transom, threshold: o.has_threshold,
    transom_pair: o.has_transom && o.opening_type === 'pair' }[r.condition] ?? true;
}
function fseOpenGroup() {
  const o = fseOpening();
  return { scenario: o.has_transom ? 'transom' : o.has_threshold ? 'threshold' : 'always', type: o.opening_type };
}
const fseVisibleRows = () => fse.rows.filter(r => fseInOpening(r, fseOpening()));

function fseSetOpening(scenario, type) {
  const o = fseScenarioOpening(scenario, type);
  document.getElementById('fse-t-type').value = type;
  document.getElementById('fse-t-threshold').checked = o.has_threshold;
  document.getElementById('fse-t-transom').checked = o.has_transom;
}
function fseShowGroup(scenario, type) {
  fseSetOpening(scenario, type);
  fseOpeningChanged();
  document.querySelector(`#fse-list [data-group="${scenario}-${type}"]`)?.focus();
}
// The test opening changed what is listed: keep the selected part if it is still there.
function fseOpeningChanged() {
  const visible = fseVisibleRows();
  if (!visible.some(r => r.uid === fse.selected)) fse.selected = visible[0]?.uid ?? null;
  fseRender();
}
// Opens a group that lists this part, if the open one doesn't.
function fseReveal(r) {
  if (!r || fseInOpening(r, fseOpening())) return;
  const type = r.condition === 'transom_pair' || r.condition === 'pair' ? 'pair' : r.condition === 'single' || r.side === 'lock' ? 'single' : fseOpening().opening_type;
  fseSetOpening(r.condition === 'threshold' ? 'threshold' : r.condition.startsWith('transom') ? 'transom' : fseOpenGroup().scenario, type);
}

function fseListHtml() {
  if (!fse.rows.length) return '<div class="list-group-item text-muted">No parts yet. Add the first one.</div>';
  const open = fseOpenGroup();
  return FSE_SCENARIOS.map(([scenario, scenarioLabel]) => `<div class="list-group-item fse-section">${scenarioLabel}</div>` + FSE_TYPES.map(([type, typeLabel]) => {
    const isOpen = open.scenario === scenario && open.type === type;
    // The open group follows the test opening exactly (it may have both a threshold and a transom ticked).
    const rows = isOpen ? fseVisibleRows() : fse.rows.filter(r => fseInOpening(r, fseScenarioOpening(scenario, type)));
    const flagged = rows.some(fseRowProblem);
    return `
      <button type="button" class="list-group-item list-group-item-action fse-group" data-group="${scenario}-${type}" aria-expanded="${isOpen}" onclick="fseShowGroup('${scenario}', '${type}')">
        <div class="fse-line"><i class="ti ti-chevron-${isOpen ? 'down' : 'right'}"></i><span>${typeLabel}</span>
          ${flagged ? '<i class="ti ti-alert-triangle text-warning" title="A part in this group needs attention" role="img" aria-label="A part in this group needs attention"></i>' : ''}
          <span class="ms-auto badge bg-secondary-lt">${rows.length}</span></div>
      </button>` + (isOpen ? rows.map(fsePartRowHtml).join('') || '<div class="list-group-item fse-part text-muted small">No parts for this opening.</div>' : '');
  }).join('')).join('');
}

// "Hinge Jamb Stop" -> "LH Jamb Stop"; mirrors ConfiguratorFrameProfile::handedLabel.
const fseHanded = (label, hand) => /\bhinge\b/i.test(label) ? label.replace(/\bhinge\b/gi, hand) : `${hand} ${label}`;
// The names a part is cut under for the open group: both hands for a hinge-side part on a pair.
const fseCutNames = (r, type) => r.side === 'hinge' && type === 'pair' && r.role_label ? `${fseHanded(r.role_label, 'LH')} + ${fseHanded(r.role_label, 'RH')}` : r.role_label;

function fsePartRowHtml(r) {
    const result = fse.results.get(r.uid);
    const length = !result ? '' : !result.applies ? '<span class="badge bg-secondary-lt">not used</span>'
      : fseFormulaProblem(r) || result.length === null ? '<span class="badge bg-red-lt">?</span>'
      : `<span class="badge ${result.length <= 0 ? 'bg-red-lt' : 'bg-green-lt'}">${result.length.toFixed(3)}"</span>`;
    const name = fseCutNames(r, fseOpening().opening_type);
    const tags = [r.side ? (r.side === 'hinge' ? 'Hinge side' : 'Lock side') : '', ...fseFormulas(r).slice(1).map(([k]) => fseVariantLabel(k) + ': own length'), r.condition ? FSE_CONDITIONS.find(c => c[0] === r.condition)?.[1] : '', r.glass.length ? fseGlazingLabels(r.glass) + ' glass' : ''].filter(Boolean);
    const problem = fseRowProblem(r)?.text;
    // The role gives way last; long text is clipped and available on hover.
    return `
      <button type="button" class="list-group-item list-group-item-action fse-part ${r.uid === fse.selected ? 'active' : ''} ${result && !result.applies ? 'fse-unused' : ''}" aria-current="${r.uid === fse.selected}" data-uid="${r.uid}" onclick="fseSelectRow(${r.uid})">
        <div class="fse-line">
          ${problem ? `<i class="ti ti-alert-triangle text-warning" title="${esc(problem)}" role="img" aria-label="${esc(problem)}"></i>` : ''}
          <strong class="fse-clip" title="${esc(name)}">${esc(name || 'New part')}</strong>
          <span class="small text-muted fse-clip">${esc(r.partText || 'no part picked')}</span>
          <span class="ms-auto">${length}</span>
        </div>
        ${tags.length ? `<div class="fse-line text-muted fse-tags"><span class="fse-clip" title="${esc(tags.join(' · '))}">${esc(tags.join(' · '))}</span></div>` : ''}
      </button>`;
}

function fseTermHtml(r, t, i) {
  const path = `${r.uid}.${t.uid}`;
  let detail = '<span></span>';
  if (t.type === 'section') {
    const roles = fseRoles();
    const pairs = [['', '— choose a part —'], ...roles.map(x => [x, x])];
    if (t.ref && !roles.includes(t.ref)) pairs.push([t.ref, `${t.ref} (not in this series)`]);
    detail = fseSelect(path, 'ref', pairs, t.ref, 'Which part');
  } else if (t.type === 'fixed') {
    detail = `<div class="input-group input-group-sm">${fseInput(path, 'value', t.value, 'Inches', 'type="number" step="any" min="0"')}<span class="input-group-text" data-fraction="${path}">${esc(fseFraction(Number(t.value)) || 'in')}</span></div>`;
  }
  return `<div class="fse-term">
    ${fseSelect(path, 'sign', [['1', i === 0 ? '(start)' : '+ add'], ['-1', '− less']], t.sign, 'Add or subtract')}
    ${fseSelect(path, 'type', FSE_TERMS, t.type, 'Measurement')}
    ${detail}
    <div>${fseButton('x', 'Remove this term', `fseRemoveTerm(${r.uid}, ${t.uid})`, 'text-danger')}</div>
  </div>`;
}

function fseComponentHtml(r, c) {
  const path = `${r.uid}.${c.uid}`;
  return `<div class="border rounded p-2 mb-2">
    <div class="row g-2">
      <div class="col-md-4">${fseInput(path, 'label', c.label, 'Component name')}</div>
      <div class="col-md-4">${fsePartCell(path, c)}</div>
      <div class="col-6 col-md-2">${fseSelect(path, 'qty_type', FSE_QTY_TYPES, c.qty_type, 'Quantity type')}</div>
      <div class="col-4 col-md-1">${fseInput(path, 'qty_per', c.qty_per, 'Qty', 'type="number" step="0.001" min="0"')}</div>
      <div class="col-2 col-md-1 text-end">${fseButton('trash', 'Remove component', `fseRemove('${path}')`, 'text-danger')}</div>
    </div>
    <div class="mt-2">${fseGlazingHtml(path, c.glass)}</div>
    ${c.fasteners.map(f => `
      <div class="row g-2 mt-1 ps-4">
        <div class="col-md-4">${fseInput(`${path}.${f.uid}`, 'label', f.label, 'Fastener name')}</div>
        <div class="col-md-5">${fsePartCell(`${path}.${f.uid}`, f)}</div>
        <div class="col-8 col-md-2">${fseInput(`${path}.${f.uid}`, 'qty_per', f.qty_per, 'Qty each', 'type="number" step="0.001" min="0"')}</div>
        <div class="col-4 col-md-1 text-end">${fseButton('x', 'Remove fastener', `fseRemove('${path}.${f.uid}')`, 'text-danger')}</div>
      </div>`).join('')}
    ${fseCanManage() ? `<button type="button" class="btn btn-sm btn-link ps-4" onclick="fseAddFastener('${path}')">+ fastener</button>` : ''}
  </div>`;
}

// A jamb side already settles single or pair.
const fseConditionsFor = side => FSE_CONDITIONS.filter(([c]) => !side || !(c === 'single' || c === 'pair' || (side === 'lock' && c === 'transom_pair')));

function fseFormulaBlockHtml(r, key, terms) {
  // The combined length is required while the part has both of the others.
  const required = key === 'transom_threshold' && r.variants.threshold && r.variants.transom;
  return `<div class="border rounded p-2 mb-2" data-block="${key}">
    <div class="d-flex align-items-center mb-1"><strong class="small me-auto">${esc(fseVariantLabel(key))}</strong>
      <span class="badge bg-primary-lt me-2" data-in-use="${key}" style="display:none">used by this test</span>
      ${key !== 'base' && !required ? fseButton('trash', 'Remove this cut length', `fseRemoveVariant(${r.uid}, '${key}')`, 'text-danger') : ''}</div>
    ${terms.map((t, i) => fseTermHtml(r, t, i)).join('')}
    ${fseCanManage() ? `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="fseAddTerm(${r.uid}, '${key}')"><i class="ti ti-plus me-1"></i>Add term</button>` : ''}
    <div class="mt-1"><code data-formula-text="${key}"></code></div>
  </div>`;
}

// Part names are picked, not typed. Names this series already uses outside the standard list stay on offer,
// and "Custom name" opens a text box.
const FSE_CUSTOM = '__custom__';
function fseRoleCell(path, r) {
  const standard = fse.data.standard_roles, name = r.role_label.trim();
  const own = fseRoles().filter(x => !standard.includes(x));
  const typing = r.custom;
  const option = (value, label = value) => `<option value="${esc(value)}" ${(typing ? value === FSE_CUSTOM : value === name) ? 'selected' : ''}>${esc(label)}</option>`;
  return `<select class="form-select form-select-sm" data-path="${path}" data-k="rolePick" aria-label="Part name" ${fseDisabled()}>
      ${option('', '— choose a name —')}
      <optgroup label="Standard names">${standard.map(x => option(x)).join('')}</optgroup>
      ${own.length ? `<optgroup label="Also in this series">${own.map(x => option(x)).join('')}</optgroup>` : ''}
      ${option(FSE_CUSTOM, 'Custom name…')}
    </select>
    ${typing ? `<div class="mt-1">${fseInput(path, 'role_label', r.role_label, 'Type the custom name', 'maxlength="100"')}</div>` : ''}`;
}

// Keeps every "section height of" list current with the names in the series, without redrawing (which would
// move focus out of the box being typed in).
function fseSyncRefOptions() {
  const row = fseSelected();
  if (!row) return;
  const roles = fseRoles();
  fseFormulas(row).flatMap(([, terms]) => terms).filter(t => t.type === 'section').forEach(t => {
    const select = document.querySelector(`[data-path="${row.uid}.${t.uid}"][data-k="ref"]`);
    if (!select) return;
    const pairs = [['', '— choose a part —'], ...roles.map(x => [x, x])];
    if (t.ref && !roles.includes(t.ref)) pairs.push([t.ref, `${t.ref} (not in this series)`]);
    select.innerHTML = fseOptions(pairs, t.ref);
  });
}

function fsePickRole(row, value) {
  const before = row.role_label.trim();
  if (value === FSE_CUSTOM) {
    // Start from the current name, so editing it counts as a rename.
    row.custom = true;
    fseRender();
    const input = document.querySelector(`[data-path="${row.uid}"][data-k="role_label"]`);
    input?.focus();
    input?.select();
    return;
  }
  row.custom = false;
  row.role_label = value;
  fseRenameRole(row, before, value);
  fseAfterStructureChange(row.uid, 'rolePick');
}

function fseEditorHtml(r) {
  if (!r) return '<div class="card"><div class="card-body text-muted">Select a part on the left, or add one.</div></div>';
  const path = String(r.uid), visible = fseVisibleRows(), index = visible.indexOf(r), partner = fsePartnerLabel(r.role_label);
  // Only formulas whose named parts all exist here are worth offering.
  const roles = new Set(fseRoles());
  fse.suggestions = (fse.data.common_formulas || []).filter(f => f.every(t => !t.var.startsWith('section:') || roles.has(t.var.slice(8))));
  const field = (label, html, cols) => `<div class="${cols}"><label class="form-label mb-1">${label}</label>${html}</div>`;

  return `
    <div class="card mb-3">
      <div class="card-header">
        <h3 class="card-title" id="fse-editor-title">${esc(r.role_label || 'New part')}</h3>
        <div class="card-actions">
          ${index > 0 ? fseButton('arrow-up', 'Move up', `fseMove(${r.uid}, -1)`) : ''}
          ${index >= 0 && index < visible.length - 1 ? fseButton('arrow-down', 'Move down', `fseMove(${r.uid}, 1)`) : ''}
          <span id="fse-partner">${partner ? fseButton('flip-vertical', `Make ${partner}`, `fseCopy(${r.uid}, true)`) : ''}</span>
          ${fseButton('copy', 'Copy this part', `fseCopy(${r.uid}, false)`)}
          ${fseButton('trash', 'Remove this part', `fseRemove('${r.uid}')`, 'text-danger')}
        </div>
      </div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          ${field('Part name', fseRoleCell(path, r), 'col-md-4')}
          ${field('Part number', fsePartCell(path, r), 'col-md-4')}
          ${field('Jamb side', fseSelect(path, 'side', FSE_SIDES, r.side, 'Jamb side'), 'col-md-4')}
          ${r.side ? `<div class="col-12 form-text mt-0">${r.side === 'hinge' ? 'Singles get this under its own name. Pairs get it twice, as the LH and RH pieces, each with this quantity and these components.' : 'Used on singles only. On pairs the hinge-side part covers both jambs.'}</div>` : ''}
          ${field('Section height (in)', fseInput(path, 'section_height', r.section_height, 'Section height', 'type="number" step="any" min="0"'), 'col-md-4')}
          ${field('Qty per opening', fseInput(path, 'qty_per_opening', r.qty_per_opening, 'Qty', 'type="number" step="1" min="1"'), 'col-md-3')}
          ${field('Used when', fseSelect(path, 'condition', fseConditionsFor(r.side), r.condition, 'Used when'), 'col-md-5')}
          ${field('Transom glazing', fseGlazingHtml(path, r.glass), 'col-12')}
        </div>

        <hr>
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
          <label class="form-label mb-0 me-auto">Cut length</label>
          ${fseCanManage() && fse.suggestions.length ? `<select class="form-select form-select-sm w-auto" aria-label="Start from a common formula" onchange="fseUseFormula(this.value)">
            <option value="">Start from a common formula…</option>${fse.suggestions.map((f, i) => `<option value="${i}">${esc(fseFormulaText(f))}</option>`).join('')}</select>` : ''}
        </div>
        ${fseFormulas(r).map(([key, terms]) => fseFormulaBlockHtml(r, key, terms)).join('')}
        ${fseCanManage() ? `<div class="d-flex flex-wrap gap-2">${FSE_VARIANTS.filter(([k]) => !r.variants[k]).map(([k, label]) =>
          `<button type="button" class="btn btn-sm btn-link px-0 me-2" onclick="fseAddVariant(${r.uid}, '${k}')">+ Different length ${esc(label.toLowerCase())}</button>`).join('')}</div>` : ''}
        <div class="alert alert-secondary py-2 mt-2 mb-0 d-flex flex-wrap gap-2 align-items-center">
          <span class="small">Test cut length</span><span class="ms-auto fs-4 badge" id="fse-formula-result"></span>
        </div>
        <div class="small text-warning mt-1" id="fse-formula-msg"></div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Components <span class="text-muted ms-1">${r.components.length}</span></h3>
        ${fseCanManage() ? `<div class="card-actions"><button type="button" class="btn btn-sm btn-outline-primary" onclick="fseAddComponent(${r.uid})"><i class="ti ti-plus me-1"></i>Add component</button></div>` : ''}
      </div>
      <div class="card-body">${r.components.map(c => fseComponentHtml(r, c)).join('') || '<div class="text-muted">No components.</div>'}</div>
    </div>`;
}

// Redraws the editor. Only for changes to its structure — typing never calls this.
function fseRender() {
  fseCloseMenu();
  if (!fseSelected()) fse.selected = fseVisibleRows()[0]?.uid ?? null;
  const scroll = window.scrollY;
  document.getElementById('fse-editor').innerHTML = fseEditorHtml(fseSelected());
  window.scrollTo(0, scroll);
  fseRefresh();
}

// Everything that can change while editing: the list, messages, the readable formula and test results.
function fseRefresh() {
  const dirty = fseIsDirty();
  document.getElementById('fse-dirty').textContent = dirty ? 'Unsaved changes' : '';
  document.getElementById('fse-save').disabled = !dirty || fse.saving;
  document.getElementById('fse-discard').disabled = !dirty || fse.saving;
  fseSchedulePreview();
}

function fsePaint() {
  const list = document.getElementById('fse-list'), top = list.scrollTop;
  const focused = list.contains(document.activeElement) ? ['uid', 'group'].map(k => document.activeElement.dataset[k] && `[data-${k}="${document.activeElement.dataset[k]}"]`).find(Boolean) : null;
  list.innerHTML = fseListHtml();
  list.scrollTop = top;
  if (focused) list.querySelector(focused)?.focus({ preventScroll: true });
  document.getElementById('fse-count').textContent = fse.rows.length;
  document.getElementById('fse-combine').style.display = fseCanManage() && fseJambSets().length ? '' : 'none';

  const r = fseSelected();
  if (!r || !document.getElementById('fse-formula-result')) return;
  document.getElementById('fse-editor-title').textContent = r.role_label || 'New part';
  const partner = fsePartnerLabel(r.role_label);
  document.getElementById('fse-partner').innerHTML = partner ? fseButton('flip-vertical', `Make ${partner}`, `fseCopy(${r.uid}, true)`) : '';
  fseFormulas(r).forEach(([key, terms]) => {
    const text = document.querySelector(`[data-formula-text="${key}"]`);
    if (text) text.textContent = fseFormulaText(terms.map(fseStoredTerm));
  });
  document.querySelectorAll('[data-glazing-note]').forEach(el => { const { obj } = fseFind(el.dataset.glazingNote); if (obj) el.textContent = fseGlazingNote(obj.glass); });
  document.getElementById('fse-formula-msg').textContent = fseFormulaProblem(r) || fseFormulaWarning(r);
  const badge = document.getElementById('fse-formula-result'), result = fse.results.get(r.uid);
  document.querySelectorAll('[data-in-use]').forEach(el => {
    el.style.display = result?.applies && el.dataset.inUse === (result.variant || 'base') && fseFormulas(r).length > 1 ? '' : 'none';
  });
  badge.textContent = !result ? '' : !result.applies ? 'not used in this test' : fseFormulaProblem(r) || result.length === null ? '?' : `${result.length.toFixed(3)}"`;
  badge.className = 'ms-auto fs-4 badge ' + (!result || !result.applies ? 'bg-secondary-lt' : fseFormulaProblem(r) || result.length === null || result.length <= 0 ? 'bg-red-lt' : 'bg-green-lt');
}

const fseBadTerm = t => (t.type === 'section' && !t.ref) || (t.type === 'fixed' && (t.value === '' || !(Number(t.value) >= 0)));
// A cut length that can't be saved.
function fseFormulaProblem(r) {
  for (const [key, terms] of fseFormulas(r)) {
    const where = key === 'base' ? '' : `${fseVariantLabel(key)}: `;
    if (!terms.length) return `${where}Add at least one term to the cut length.`;
    if (terms.some(t => t.type === 'section' && !t.ref)) return `${where}Choose which part’s section height to use.`;
    if (terms.some(fseBadTerm)) return `${where}Enter the fixed amount in inches.`;
  }
  return '';
}
// One that can, but where something counts as zero.
function fseFormulaWarning(r) {
  const roles = new Set(fseRoles());
  fse.rows.filter(x => x.side === 'hinge' && x.role_label).forEach(x => ['LH', 'RH'].forEach(hand => roles.add(fseHanded(x.role_label.trim(), hand))));
  const terms = fseFormulas(r).flatMap(([, list]) => list);
  const missing = terms.filter(t => t.type === 'section' && t.ref && !roles.has(t.ref)).map(t => t.ref);
  if (terms.some(t => t.type === 'if_threshold') && !roles.has('Threshold')) missing.push('Threshold');
  return missing.length ? `No part named ${[...new Set(missing)].map(u => `“${u}”`).join(', ')} — it counts as 0.` : '';
}

function fseSelectRow(uid) {
  fse.selected = uid;
  fseReveal(fseSelected());
  fseRender();
  if (window.innerWidth < 1200) document.getElementById('fse-editor').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// ---- Editing ----
// "row", "row.component" or "row.component.fastener" -> the object and the list holding it.
// "row.term" finds a formula term.
function fseFind(path) {
  const ids = String(path).split('.').map(Number);
  let list = fse.rows, obj = null;
  for (let depth = 0; depth < ids.length; depth++) {
    if (depth === 1) {
      for (const [, terms] of fseFormulas(obj)) {
        const term = terms.find(t => t.uid === ids[1]);
        if (term) return { obj: term, list: terms };
      }
      list = obj.components;
    }
    if (depth === 2) list = obj.fasteners;
    obj = list.find(x => x.uid === ids[depth]);
    if (!obj) return {};
  }
  return { obj, list };
}

function fseAfterStructureChange(focusPath, key = 'rolePick') {
  fseReveal(fseSelected());
  fseRender();
  if (focusPath) document.querySelector(`[data-path="${focusPath}"][data-k="${key}"]`)?.focus();
}

function fseAddRow() {
  const row = fseDraftRow(null);
  fse.rows.push(row);
  fse.selected = row.uid;
  fseAfterStructureChange(row.uid);
}
function fseCopy(uid, partner) {
  const index = fse.rows.findIndex(r => r.uid === uid), source = fse.rows[index];
  const copy = JSON.parse(JSON.stringify(source));
  const fresh = x => { x.uid = ++fse.uid; x.id = null; };
  fresh(copy);
  fseFormulas(copy).forEach(([, terms]) => terms.forEach(t => { t.uid = ++fse.uid; }));
  copy.components.forEach(c => { fresh(c); c.fasteners.forEach(fresh); });
  if (partner) {
    copy.role_label = fsePartnerLabel(source.role_label);
    fseFormulas(copy).forEach(([, terms]) => terms.forEach(t => { if (t.type === 'section') t.ref = fsePartnerLabel(t.ref) || t.ref; }));
  }
  fse.rows.splice(index + 1, 0, copy);
  fse.selected = copy.uid;
  fseAfterStructureChange(copy.uid);
}
function fseMove(uid, by) {
  const visible = fseVisibleRows(), at = visible.findIndex(r => r.uid === uid), neighbour = visible[at + by];
  if (at < 0 || !neighbour) return;
  const [row] = fse.rows.splice(fse.rows.indexOf(visible[at]), 1);
  fse.rows.splice(fse.rows.indexOf(neighbour) + (by > 0 ? 1 : 0), 0, row);
  fseAfterStructureChange();
}
function fseRemove(path) {
  const { obj, list } = fseFind(path);
  if (!obj) return;
  const children = (obj.components || obj.fasteners || []).length;
  const name = obj.role_label || obj.label || 'this row';
  if ((children || obj.id) && !confirm(`Remove ${name}${children ? ' and everything under it' : ''}? Nothing is deleted until you save.`)) return;
  const index = list.indexOf(obj);
  list.splice(index, 1);
  if (list === fse.rows) fse.selected = (list[index] || list[index - 1])?.uid ?? null;
  fseAfterStructureChange();
}
function fseAddComponent(uid) {
  const { obj } = fseFind(uid), component = fseDraftComponent(null);
  obj.components.push(component);
  fseAfterStructureChange(`${uid}.${component.uid}`, 'label');
}
function fseAddFastener(path) {
  const { obj } = fseFind(path), fastener = fseDraftFastener(null);
  obj.fasteners.push(fastener);
  fseAfterStructureChange(`${path}.${fastener.uid}`, 'label');
}

// ---- Formula ----
const fseTermsOf = (r, key) => key === 'base' ? r.formula : r.variants[key];
function fseAddTerm(uid, key = 'base') {
  const { obj } = fseFind(uid), term = fseDraftTerm(null);
  fseTermsOf(obj, key).push(term);
  fseAfterStructureChange(`${uid}.${term.uid}`, 'type');
}
function fseRemoveTerm(uid, termUid) {
  const { list } = fseFind(`${uid}.${termUid}`);
  if (list) list.splice(list.findIndex(t => t.uid === termUid), 1);
  fseRender();
}
// A new cut length starts as a copy of the standard one, to be adjusted.
const fseCopyTerms = terms => terms.map(t => ({ ...t, uid: ++fse.uid }));
function fseAddVariant(uid, key) {
  const { obj } = fseFind(uid);
  obj.variants[key] = fseCopyTerms(obj.formula);
  // With both there must be a third saying which applies together; it is never guessed.
  if (obj.variants.threshold && obj.variants.transom && !obj.variants.transom_threshold) {
    obj.variants.transom_threshold = fseCopyTerms(obj.variants.transom);
    showNotification('Check the cut length for a transom with a threshold — it starts as a copy of the transom one.', 'info');
  }
  fseRender();
}
function fseRemoveVariant(uid, key) {
  const { obj } = fseFind(uid);
  if (!confirm(`Remove the “${fseVariantLabel(key)}” cut length?`)) return;
  obj.variants[key] = null;
  fseRender();
}
function fseUseFormula(index) {
  const row = fseSelected(), formula = fse.suggestions[index];
  if (!formula) return;
  if (row.formula.length && !confirm('Replace the standard cut length?')) { fseRender(); return; }
  row.formula = formula.map(fseDraftTerm);
  fseRender();
}

// ---- Combining jambs ----
// Series entered the long way have Hinge + Lock rows for singles and matching LH + RH rows for pairs.
// Where LH and RH are the Hinge part in every respect, one hinge-side part can stand for all three.
function fseJambSets() {
  const refName = name => name.replace(/\b(LH|RH)\b/g, 'Hinge');
  const signature = r => JSON.stringify([
    r.product?.part_number, Number(r.section_height), Number(r.qty_per_opening), [...r.glass].sort(),
    fseFormulas(r).map(([k, terms]) => [k, terms.map(fseStoredTerm).map(t => [refName(t.var), t.sign, t.value ?? null])]),
    r.components.map(c => [c.label.trim(), c.product?.part_number, c.qty_type, Number(c.qty_per), [...c.glass].sort(),
      c.fasteners.map(f => [f.label.trim(), f.product?.part_number, Number(f.qty_per)])]),
  ]);
  const only = (label, condition) => {
    const found = fse.rows.filter(r => r.role_label.trim() === label);
    return found.length === 1 && !found[0].side && found[0].condition === condition ? found[0] : null;
  };
  return fse.rows.map(hinge => {
    if (!/\bHinge\b/.test(hinge.role_label)) return null;
    const name = hinge.role_label.trim();
    const set = { hinge: only(name, 'single'), lock: only(name.replace(/\bHinge\b/, 'Lock'), 'single'),
      lh: only(name.replace(/\bHinge\b/, 'LH'), 'pair'), rh: only(name.replace(/\bHinge\b/, 'RH'), 'pair') };
    return Object.values(set).every(Boolean) && signature(set.lh) === signature(set.hinge) && signature(set.rh) === signature(set.hinge) ? set : null;
  }).filter(Boolean);
}
function fseCombineJambs() {
  const sets = fseJambSets();
  if (!sets.length) return;
  const lines = sets.map(s => `• ${s.hinge.role_label} (also LH and RH on pairs) + ${s.lock.role_label} (singles)`);
  if (!confirm(`Combine into hinge-side and lock-side parts?\n\n${lines.join('\n')}\n\nThe separate LH and RH rows are removed. Cut names stay the same. Nothing changes until you save.`)) return;
  const renamed = new Map(), removed = new Set();
  sets.forEach(({ hinge, lock, lh, rh }) => {
    Object.assign(hinge, { side: 'hinge', condition: '' });
    Object.assign(lock, { side: 'lock', condition: '' });
    [lh, rh].forEach(r => { removed.add(r.uid); renamed.set(r.role_label.trim(), hinge.role_label.trim()); });
  });
  fse.rows = fse.rows.filter(r => !removed.has(r.uid));
  // Formulas that named an LH / RH part now name the part that produces it.
  fse.rows.forEach(r => fseFormulas(r).forEach(([, terms]) => terms.forEach(t => { if (t.type === 'section' && renamed.has(t.ref)) t.ref = renamed.get(t.ref); })));
  if (removed.has(fse.selected)) fse.selected = sets[0].hinge.uid;
  fseReveal(fseSelected());
  fseRender();
}

// Renaming a role carries the formulas that point at it, unless another part still has the old name.
function fseRenameRole(row, from, to) {
  if (!from || !to || from === to || fse.rows.some(r => r !== row && r.role_label.trim() === from)) return;
  let changed = 0;
  fse.rows.forEach(r => {
    // A hinge-side part's LH / RH names are renamed along with it.
    const renames = new Map([[from, to]]);
    if (row.side === 'hinge') ['LH', 'RH'].forEach(hand => renames.set(fseHanded(from, hand), fseHanded(to, hand)));
    const refs = fseFormulas(r).flatMap(([, terms]) => terms).filter(t => t.type === 'section' && renames.has(t.ref));
    refs.forEach(t => { t.ref = renames.get(t.ref); });
    if (refs.length) changed++;
  });
  if (changed) {
    showNotification(`Updated ${changed} formula${changed === 1 ? '' : 's'} to use “${to}”.`, 'info');
    fseSyncRefOptions();
  }
}

const fseEditorEl = () => document.getElementById('fse-editor');
function fseOnInput(e) {
  const el = e.target, { obj } = el.dataset.path ? fseFind(el.dataset.path) : {};
  if (!obj) return;
  if (el.dataset.k === 'rolePick') { fsePickRole(obj, el.value); return; }
  if (el.dataset.glazing) {
    const value = Number(el.dataset.glazing);
    obj.glass = obj.glass.filter(v => v !== value).concat(el.checked ? [value] : []);
  } else {
    obj[el.dataset.k] = el.value;
  }
  if (el.dataset.k === 'side' && !fseConditionsFor(obj.side).some(([c]) => c === obj.condition)) obj.condition = '';
  // The part may have left the open group: follow it.
  if (el.dataset.k === 'side') { fseAfterStructureChange(el.dataset.path, 'side'); return; }
  if (el.dataset.k === 'condition') { fseAfterStructureChange(el.dataset.path, 'condition'); return; }
  // Switching what a term measures changes which controls it needs.
  if (el.dataset.k === 'type') { fseAfterStructureChange(el.dataset.path, 'type'); return; }
  if (el.dataset.k === 'value') document.querySelector(`[data-fraction="${el.dataset.path}"]`).textContent = fseFraction(Number(el.value)) || 'in';
  if (el.dataset.part) {
    // Typed text no longer names the chosen part until one is picked from the list.
    obj.product_id = null;
    obj.product = null;
    el.parentNode.querySelector('.fse-part-note').textContent = '';
    fseSearchParts(el);
  }
  fseRefresh();
}

// ---- Part picker ----
let fseMenuTarget = null, fseSearchTimer = null, fseSearchSeq = 0;
function fseCloseMenu() {
  clearTimeout(fseSearchTimer);
  fseSearchSeq++;
  fseMenuTarget = null;
  document.getElementById('fse-menu').style.display = 'none';
}
function fseOpenMenu(input, html) {
  const menu = document.getElementById('fse-menu'), box = input.getBoundingClientRect();
  menu.innerHTML = html;
  menu.style.top = `${box.bottom + window.scrollY + 2}px`;
  menu.style.left = `${box.left + window.scrollX}px`;
  menu.style.display = '';
  fseMenuTarget = input;
}
function fseSearchParts(input) {
  clearTimeout(fseSearchTimer);
  const q = input.value.trim(), mine = ++fseSearchSeq;
  if (q.length < 2) { document.getElementById('fse-menu').style.display = 'none'; return; }
  fseSearchTimer = setTimeout(async () => {
    let found = [];
    try { found = (await authenticatedFetch(`/products?search=${encodeURIComponent(q)}&per_page=20`)).data || []; }
    catch (e) { /* the create option is still offered */ }
    if (mine !== fseSearchSeq || document.activeElement !== input) return;
    fse.found = found;
    const items = found.map((p, i) => `<button type="button" class="list-group-item list-group-item-action py-1" data-pick="${i}"><strong>${esc(fsePartLabel(p))}</strong> <span class="text-muted small">${esc(p.description || '')}</span></button>`).join('');
    const exact = found.some(p => (p.part_number || '').toLowerCase() === q.toLowerCase());
    const create = !exact && fseCanCreateParts() ? `<button type="button" class="list-group-item list-group-item-action py-1 text-primary" data-create="1"><i class="ti ti-plus me-1"></i>Create part “${esc(q)}”</button>` : '';
    fseOpenMenu(input, (items || '<div class="list-group-item text-muted small">No matching part.</div>') + create);
  }, 250);
}
function fsePickPart(path, product) {
  const { obj } = fseFind(path);
  if (!obj) return;
  Object.assign(obj, { product_id: product.id, product, partText: fsePartLabel(product) });
  const input = document.querySelector(`[data-path="${path}"][data-part]`);
  if (input) {
    input.value = obj.partText;
    input.parentNode.querySelector('.fse-part-note').textContent = product.description || '';
  }
  // A new component or fastener usually takes its name from the part.
  if (obj.label === '' && product.description) {
    obj.label = product.description.slice(0, 100);
    const label = document.querySelector(`[data-path="${path}"][data-k="label"]`);
    if (label) label.value = obj.label;
  }
  fseCloseMenu();
  fseRefresh();
}

// ---- New part ----
let fsePartPath = null;
function fseOpenPartModal(path, partNumber) {
  fsePartPath = path;
  const maker = fse.data.system.manufacturer;
  document.getElementById('fse-part-number').value = partNumber;
  document.getElementById('fse-part-description').value = '';
  document.getElementById('fse-part-length').value = '';
  const match = fse.data.suppliers.find(s => s.name.toLowerCase() === maker.toLowerCase());
  document.getElementById('fse-part-supplier').innerHTML = '<option value="">— select —</option>' + fse.data.suppliers.map(s => `<option value="${s.id}" ${match?.id === s.id ? 'selected' : ''}>${esc(s.name)}</option>`).join('');
  document.getElementById('fse-part-finishes').innerHTML = Object.entries(fse.data.finishes).map(([code, label]) => `
    <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" value="${esc(code)}"><span class="form-check-label">${esc(code)} <span class="text-muted small">${esc(label)}</span></span></label>`).join('');
  showModal(document.getElementById('fse-part-modal'));
}
async function fseCreatePart(e) {
  e.preventDefault();
  const button = e.target.querySelector('[type=submit]');
  button.disabled = true;
  try {
    const res = await authenticatedFetch('/config/frame-parts', { method: 'POST', body: JSON.stringify({
      part_number: document.getElementById('fse-part-number').value.trim(),
      description: document.getElementById('fse-part-description').value.trim(),
      supplier_id: document.getElementById('fse-part-supplier').value,
      manufacturer: fse.data.system.manufacturer,
      stock_length: document.getElementById('fse-part-length').value || null,
      finishes: Array.from(document.querySelectorAll('#fse-part-finishes input:checked')).map(c => c.value),
    }) });
    hideModal(document.getElementById('fse-part-modal'));
    // Any finish will do here: the parts list swaps in the opening's finish by part number.
    fsePickPart(fsePartPath, res.products[0]);
    showNotification(`Part ${res.products[0].part_number} created`, 'success');
  } catch (err) { showNotification(err.message, 'danger'); }
  finally { button.disabled = false; }
}

// ---- Test opening ----
let fsePreviewTimer = null, fsePreviewSeq = 0, fsePreviewKey = '';
function fseOpening() {
  const transom = document.getElementById('fse-t-transom').checked;
  const num = id => parseFloat(document.getElementById(id).value);
  return {
    width: num('fse-t-width') || 0, height: num('fse-t-height') || 0, opening_type: document.getElementById('fse-t-type').value,
    has_threshold: document.getElementById('fse-t-threshold').checked, has_transom: transom,
    total_frame_height: transom ? (num('fse-t-total') || null) : null,
    transom_glazing: transom ? num('fse-t-glazing') : null,
  };
}
function fsePreviewBody() {
  return { opening: fseOpening(), profiles: fse.rows.map(r => ({
    role_label: r.role_label.trim(), formula: fseFormulaProblem(r) ? [] : r.formula.map(fseStoredTerm), condition: r.condition || null,
    glass_thicknesses: fseGlassOut(r.glass), jamb_side: r.side || null, formula_variants: fseFormulaProblem(r) ? null : fseStoredVariants(r),
    section_height: Number(r.section_height) || 0, qty_per_opening: parseInt(r.qty_per_opening, 10) || 1,
  })) };
}
function fseSchedulePreview() {
  document.querySelectorAll('.fse-transom-only').forEach(el => { el.style.display = document.getElementById('fse-t-transom').checked ? '' : 'none'; });
  fsePaint();
  fsePaintSummary();
  clearTimeout(fsePreviewTimer);
  fsePreviewTimer = setTimeout(fsePreview, 300);
}
async function fsePreview() {
  const body = fsePreviewBody(), uids = fse.rows.map(r => r.uid), key = JSON.stringify([uids, body]);
  if (key === fsePreviewKey) return;
  const mine = ++fsePreviewSeq;
  try {
    const res = await authenticatedFetch('/config/frame-series-preview', { method: 'POST', body: JSON.stringify(body) });
    if (mine !== fsePreviewSeq) return;
    fsePreviewKey = key;
    fse.results = new Map(uids.map((uid, i) => [uid, res.rows[i]]));
    fse.totalHeight = res.total_height;
    fsePaint();
    fsePaintSummary();
  } catch (err) {
    if (mine === fsePreviewSeq) document.getElementById('fse-t-summary').textContent = `Test not updated: ${err.message}`;
  }
}
function fsePaintSummary() {
  let used = 0, negative = 0, unread = 0;
  fse.rows.forEach(r => {
    const result = fse.results.get(r.uid);
    if (!result?.applies) return;
    used++;
    if (fseFormulaProblem(r) || result.length === null) unread++;
    else if (result.length <= 0) negative++;
  });
  if (!fse.results.size) { document.getElementById('fse-t-summary').textContent = ''; return; }
  const noHead = !document.getElementById('fse-t-transom').checked && !fse.rows.some(r => r.role_label.trim() === 'Door Head');
  document.getElementById('fse-t-summary').innerHTML = [
    `${used} of ${fse.rows.length} parts used · total frame height ${Number(fse.totalHeight ?? 0).toFixed(3)}"`,
    negative ? `<span class="text-danger">${negative} cut length${negative === 1 ? ' is' : 's are'} zero or less</span>` : '',
    unread ? `<span class="text-danger">${unread} formula${unread === 1 ? ' is' : 's are'} incomplete</span>` : '',
    noHead ? '<span class="text-warning">No “Door Head” part, so TH equals H</span>' : '',
    '<span class="text-muted">Rules and kits are not applied.</span>',
  ].filter(Boolean).join(' · ');
}

// ---- Save ----
// The first thing that stops one part being saved, or null.
function fseRowProblem(r) {
  const badNumber = (v, min) => v === '' || !Number.isFinite(Number(v)) || Number(v) < min;
  const at = (k, text, path = r.uid) => ({ row: r, path: String(path), k, text });
  if (!r.role_label.trim()) return at('rolePick', 'Needs a part name.');
  if (!r.product_id) return at('partText', 'Pick a part from the list, or create it.');
  if (badNumber(r.section_height, 0)) return at('section_height', 'Enter a section height (0 or more).');
  if (badNumber(r.qty_per_opening, 1) || !Number.isInteger(Number(r.qty_per_opening))) return at('qty_per_opening', 'Quantity must be a whole number of 1 or more.');
  const formula = fseFormulaProblem(r);
  if (formula) {
    const term = fseFormulas(r).flatMap(([, terms]) => terms).find(fseBadTerm);
    return at(term?.type === 'section' ? 'ref' : 'value', formula, term ? `${r.uid}.${term.uid}` : r.uid);
  }
  for (const c of r.components) {
    for (const [item, path] of [[c, `${r.uid}.${c.uid}`], ...c.fasteners.map(f => [f, `${r.uid}.${c.uid}.${f.uid}`])]) {
      if (!item.label.trim()) return at('label', 'Every component and fastener needs a name.', path);
      if (!item.product_id) return at('partText', `${item.label}: pick a part from the list.`, path);
      if (badNumber(item.qty_per, 0)) return at('qty_per', `${item.label}: enter a quantity.`, path);
    }
  }
  return null;
}

async function fseSave() {
  // An unreadable number field reports an empty value, which would otherwise look deliberately blank.
  const unreadable = Array.from(fseEditorEl().querySelectorAll('input[type=number]')).find(el => el.validity.badInput);
  if (unreadable) { showNotification('Fix the highlighted number.', 'warning'); unreadable.focus(); return; }
  const problem = fse.rows.map(fseRowProblem).find(Boolean);
  if (problem) {
    fseSelectRow(problem.row.uid);
    showNotification(`${problem.row.role_label.trim() || 'New part'}: ${problem.text}`, 'warning');
    document.querySelector(`[data-path="${problem.path}"][data-k="${problem.k}"]`)?.focus();
    return;
  }
  const unknown = fse.rows.filter(fseFormulaWarning).map(r => `${r.role_label}: ${fseFormulaWarning(r)}`);
  if (unknown.length && !confirm(`Some formulas name parts that don't exist:\n\n${unknown.join('\n')}\n\nSave anyway?`)) return;

  fse.saving = true;
  fseRefresh();
  try {
    const data = await authenticatedFetch(`/config/frame-series/${FSE_SERIES_ID}/profiles`, {
      method: 'PUT', body: JSON.stringify({ version: fse.data.version, profiles: fsePayload() }),
    });
    fseApplyData(data);
    showNotification('Series saved', 'success');
  } catch (err) {
    showNotification(err.message, 'danger');
  } finally {
    fse.saving = false;
    fseRender();
  }
}

async function fseDiscard() {
  if (!confirm('Discard your unsaved changes?')) return;
  await fseLoad();
}

document.addEventListener('DOMContentLoaded', () => {
  const rows = fseEditorEl(), menu = document.getElementById('fse-menu');
  let roleBefore = '';
  rows.addEventListener('input', fseOnInput);
  rows.addEventListener('focusin', e => { if (e.target.dataset.k === 'role_label') roleBefore = e.target.value.trim(); });
  rows.addEventListener('change', e => {
    if (e.target.dataset.k !== 'role_label') return;
    const { obj } = fseFind(e.target.dataset.path);
    fseRenameRole(obj, roleBefore, obj.role_label.trim());
    roleBefore = obj.role_label.trim();
    fseSyncRefOptions();
    fseRefresh();
  });
  rows.addEventListener('focusout', e => { if (e.target === fseMenuTarget && !menu.contains(e.relatedTarget)) fseCloseMenu(); });
  // Keep the input focused while clicking a result.
  menu.addEventListener('mousedown', e => e.preventDefault());
  menu.addEventListener('click', e => {
    const button = e.target.closest('button'), input = fseMenuTarget;
    if (!button || !input) return;
    if (button.dataset.create) {
      const q = input.value.trim(), path = input.dataset.path;
      fseCloseMenu();
      fseOpenPartModal(path, q);
    } else {
      const p = fse.found[Number(button.dataset.pick)];
      fsePickPart(input.dataset.path, { id: p.id, part_number: p.part_number, finish: p.finish, description: p.description });
    }
  });
  rows.addEventListener('keydown', e => {
    if (!e.target.dataset.part) return;
    if (e.key === 'Escape') fseCloseMenu();
    // Enter takes the first match so a part can be picked without the mouse.
    if (e.key === 'Enter' && fseMenuTarget === e.target) { e.preventDefault(); menu.querySelector('button')?.click(); }
  });
  document.getElementById('fse-part-form').addEventListener('submit', fseCreatePart);
  document.querySelectorAll('.fse-test input, .fse-test select').forEach(el => el.addEventListener('input',
    ['fse-t-type', 'fse-t-threshold', 'fse-t-transom'].includes(el.id) ? fseOpeningChanged : fseSchedulePreview));
  document.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (!document.getElementById('fse-save').disabled) fseSave(); }
  });
  window.addEventListener('beforeunload', e => { if (fseIsDirty()) { e.preventDefault(); e.returnValue = ''; } });
  window.sessionReady.then(fseLoad);
});
</script>
@endsection
