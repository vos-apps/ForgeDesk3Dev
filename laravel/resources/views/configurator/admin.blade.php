@extends('layouts.app')

@section('title', 'Configurator Admin - ForgeDesk')

@section('content')
@php
  $specs = \App\Models\DoorFrameOpeningSpec::class;
  $options = fn (array $list) => collect($list)->map(fn ($label, $value) => '<option value="'.e($value).'">'.e($label).'</option>')->implode('');
@endphp
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-fluid">
      <div class="row g-2 align-items-center">
        <div class="col">
          <h1 class="page-title">Configurator Admin</h1>
          <div class="text-muted mt-1">See what a setup would produce, and maintain the catalog behind it.</div>
        </div>
        <div class="col-auto"><select class="form-select" id="cab-manufacturer" aria-label="Manufacturer"></select></div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-fluid">
      <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><a class="nav-link active" href="#cab-tab-preview" data-bs-toggle="tab" role="tab">Preview</a></li>
        <li class="nav-item"><a class="nav-link" href="#cab-tab-catalog" data-bs-toggle="tab" role="tab">Doors</a></li>
        <li class="nav-item"><a class="nav-link" href="#cab-tab-frames" data-bs-toggle="tab" role="tab">Frames</a></li>
        <li class="nav-item"><a class="nav-link" href="#cab-tab-hardware" data-bs-toggle="tab" role="tab">Hardware</a></li>
        @if (\App\Models\ConfiguratorRule::exists())
        <li class="nav-item"><a class="nav-link" href="#cab-tab-rules" data-bs-toggle="tab" role="tab">Rules</a></li>
        @endif
        <li class="nav-item"><a class="nav-link" href="#cab-tab-mill" data-bs-toggle="tab" role="tab">Mill finish parts</a></li>
        @unless (\App\Models\ConfiguratorRule::exists())
        <li class="nav-item dropdown"><a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown" role="button" aria-expanded="false">More</a>
          <div class="dropdown-menu"><a class="dropdown-item" href="#cab-tab-rules" data-bs-toggle="tab" role="tab">Rules</a></div></li>
        @endunless
      </ul>
      <div class="tab-content">
      <div class="tab-pane active show" id="cab-tab-preview" role="tabpanel">
      <div class="row row-cards">
        <div class="col-12 col-lg-4 col-xxl-3">
          <form id="cab-form" class="card">
            <div class="card-body">
              <div><label class="form-label" for="cab-scope">Build</label><select class="form-select" id="cab-scope">{!! $options(\App\Models\DoorFrameConfiguration::$jobScopes) !!}</select></div>
            </div>

            <div class="card-body" id="cab-door">
              <h3 class="card-title">Door</h3>
              <div class="text-muted" id="cab-door-none" hidden></div>
              <div class="row g-2" id="cab-door-fields">
                <div class="col-6"><label class="form-label" for="cab-door-series">Series</label><select class="form-select" id="cab-door-series"></select></div>
                <div class="col-6"><label class="form-label" for="cab-stile">Style</label><select class="form-select" id="cab-stile"></select></div>
                <div class="col-6"><label class="form-label" for="cab-top">Top rail</label><select class="form-select" id="cab-top"></select></div>
                <div class="col-6"><label class="form-label" for="cab-bot">Bottom rail</label><select class="form-select" id="cab-bot"></select></div>
                <div class="col-6"><label class="form-label" for="cab-mid">Midrail</label><select class="form-select" id="cab-mid"></select></div>
                <div class="col-6" id="cab-midloc-wrap"><label class="form-label" for="cab-midloc">Midrail height (in)</label><input type="number" step="any" min="0" class="form-control" id="cab-midloc" value="42"></div>
              </div>
            </div>

            <div class="card-body" id="cab-frame">
              <h3 class="card-title">Frame</h3>
              <div class="text-muted" id="cab-frame-none" hidden></div>
              <div class="row g-2" id="cab-frame-fields">
                <div class="col-12"><label class="form-label" for="cab-frame-series">Series</label><select class="form-select" id="cab-frame-series"></select></div>
                <div class="col-6"><label class="form-check"><input type="checkbox" class="form-check-input" id="cab-threshold"><span class="form-check-label">Threshold</span></label></div>
                <div class="col-6"><label class="form-check"><input type="checkbox" class="form-check-input" id="cab-transom"><span class="form-check-label">Transom</span></label></div>
                <div class="col-6 cab-transom-only"><label class="form-label" for="cab-total">Frame height (in)</label><input type="number" step="any" min="0" class="form-control" id="cab-total" value="108"></div>
                <div class="col-6 cab-transom-only"><label class="form-label" for="cab-transom-glazing">Transom glazing</label><select class="form-select" id="cab-transom-glazing">{!! $options(\App\Models\DoorFrameFrameConfig::$glazingOptions) !!}</select></div>
              </div>
            </div>

            <div class="card-body">
              <label class="form-label" for="cab-set">Hardware set</label>
              <select class="form-select" id="cab-set"></select>
            </div>

            <div class="card-body">
              <h3 class="card-title">Test opening</h3>
              <div class="row g-2">
                <div class="col-6"><label class="form-label" for="cab-type">Type</label><select class="form-select" id="cab-type">{!! $options($specs::$openingTypes) !!}</select></div>
                <div class="col-6"><label class="form-label">Hand</label>
                  <select class="form-select" id="cab-hand-single" aria-label="Hand">{!! $options($specs::$handSingleOptions) !!}</select>
                  <select class="form-select" id="cab-hand-pair" aria-label="Hand">{!! $options($specs::$handPairOptions) !!}</select></div>
                <div class="col-6"><label class="form-label" for="cab-width">Width (in)</label><input type="number" step="any" min="0" class="form-control" id="cab-width" value="36"></div>
                <div class="col-6"><label class="form-label" for="cab-height">Height (in)</label><input type="number" step="any" min="0" class="form-control" id="cab-height" value="84"></div>
                <div class="col-6"><label class="form-label" for="cab-hinging">Hinging</label><select class="form-select" id="cab-hinging">{!! $options($specs::$hingingOptions) !!}</select></div>
                <div class="col-6"><label class="form-label" for="cab-glazing">Glazing</label><select class="form-select" id="cab-glazing"></select></div>
                <div class="col-12"><label class="form-label" for="cab-finish">Finish</label><select class="form-select" id="cab-finish">{!! $options($specs::$finishOptions) !!}</select></div>
              </div>
            </div>
          </form>
        </div>

        <div class="col-12 col-lg-8 col-xxl-9" id="cab-output" aria-live="polite"><div class="text-muted">Loading…</div></div>
      </div>
      </div>

      <div class="tab-pane" id="cab-tab-catalog" role="tabpanel"><div id="cab-catalog"></div></div>

      <div class="tab-pane" id="cab-tab-frames" role="tabpanel">@include('configurator.partials.frame-catalog')</div>
      <div class="tab-pane" id="cab-tab-hardware" role="tabpanel">@include('configurator.partials.hwlib-admin')</div>
      <div class="tab-pane" id="cab-tab-rules" role="tabpanel">@include('configurator.partials.rules-admin')</div>

      <div class="tab-pane" id="cab-tab-mill" role="tabpanel">
        <div class="card" style="max-width:48rem">
          <div class="card-body">
            <p class="text-muted">These parts are always used in mill finish (0R), whatever finish the opening is, without a warning.</p>
            <form class="row g-2" id="cab-mill-form">
              <div class="col"><input type="text" class="form-control" id="cab-mill-pn" list="cab-parts" placeholder="Part number" aria-label="Part number" autocomplete="off" required></div>
              <div class="col-auto"><button type="submit" class="btn btn-primary">Always use mill finish</button></div>
            </form>
          </div>
          <table class="table table-vcenter card-table"><tbody id="cab-mill-rows"></tbody></table>
        </div>
      </div>
      </div>
    </div>
  </main>
</div>

<datalist id="cab-parts"></datalist>
<div class="modal modal-blur fade" id="cab-modal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="cab-modal-form">
      <div class="modal-header"><h5 class="modal-title" id="cab-modal-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body"><div class="row g-3" id="cab-modal-fields"></div><div class="alert alert-danger mt-3 mb-0" id="cab-modal-error" hidden></div></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-danger me-auto" id="cab-modal-delete">Delete</button>
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

@include('configurator.partials.frame-catalog-modals')
@include('configurator.partials.hwlib-admin-modals')
@include('configurator.partials.manufacturer-select')
@include('configurator.partials.panic-companions')
<script>
  function esc(s) {
    const d = document.createElement('div');
    d.textContent = s ?? '';
    return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
@include('configurator.partials.frame-catalog-script')
@include('configurator.partials.hwlib-admin-script')
</script>
@include('configurator.partials.rules-admin-modal')
<script>
(function () {
  const $ = id => document.getElementById('cab-' + id);
  const option = (value, label, attrs = '') => `<option value="${esc(value)}" ${attrs}>${esc(label)}</option>`;
  const SECTIONS = { door: 'Door', frame: 'Frame', hardware: 'Hardware', rules: 'Rules' };
  let opts = null, timer = null, latest = 0;

  const maker = () => opts.manufacturers.find(m => m.name === $('manufacturer').value);
  const scopeHas = part => $('scope').value.split('_').includes(part);
  const isPair = () => $('type').value === 'pair';

  // Refills a select, keeping the current choice if it is still offered, else `preferred`, else the first.
  function fill(id, html, preferred) {
    const el = $(id), current = el.value;
    el.innerHTML = html;
    const offered = [...el.options].map(o => o.value);
    el.value = offered.includes(current) ? current : offered.includes(preferred) ? preferred : offered[0] ?? '';
  }

  function fillMaker() {
    const m = maker(), types = m.door_types;
    $('door-fields').hidden = !types.length;
    $('door-none').hidden = !!types.length;
    $('door-none').textContent = `No ${m.name} doors in the catalog yet.`;
    const series = Object.entries(opts.door_series).filter(([key]) => types.some(t => t.series === key));
    fill('door-series', series.map(([key, label]) => option(key, label)).join(''), 'STANDARD');
    fillStiles();

    const systems = m.frame_systems.filter(s => s.series.length);
    $('frame-fields').hidden = !systems.length;
    $('frame-none').hidden = !!systems.length;
    $('frame-none').textContent = `No ${m.name} frame series in the catalog yet.`;
    fill('frame-series', systems.map(s => `<optgroup label="${esc(s.name)}">${s.series.map(x =>
      option(x.id, `${x.name} · ${x.duty}${x.parts ? '' : ' (no parts)'}`)).join('')}</optgroup>`).join(''));
  }

  function fillStiles() {
    const types = maker().door_types.filter(t => t.series === $('door-series').value);
    fill('stile', types.map(t => option(t.stile_name, t.stile_name.toLowerCase().replace(/\b[a-z]/g, c => c.toUpperCase()))).join(''), 'MEDIUM STILE');
    fillRails();
  }

  function fillRails() {
    const series = $('door-series').value;
    const type = maker().door_types.find(t => t.series === series && t.stile_name === $('stile').value);
    const rails = kind => opts.rails.filter(r => r.manufacturer === maker().name && r.type === kind && r.series.includes(series)).map(r => option(r.label, r.label)).join('');
    // A new style starts from its own standard rails.
    $('top').value = $('bot').value = '';
    fill('top', rails('top'), type?.std_top_rail_label);
    fill('bot', rails('bot'), type?.std_bot_rail_label || '10"');
    fill('mid', option('', 'None') + rails('mid'), '');
  }

  function fillSets() {
    const jobs = {};
    opts.hardware_sets.filter(s => s.is_pair === isPair()).forEach(s => (jobs[s.job] ??= []).push(s));
    fill('set', option('', 'None') + Object.keys(jobs).sort().map(job => `<optgroup label="${esc(job)}">${jobs[job].map(s =>
      option(s.id, `${s.name} (${s.items} item${s.items === 1 ? '' : 's'})`)).join('')}</optgroup>`).join(''), '');
  }

  function toggle() {
    $('door').hidden = !scopeHas('door');
    $('frame').hidden = !scopeHas('frame');
    $('midloc-wrap').hidden = !$('mid').value;
    document.querySelectorAll('.cab-transom-only').forEach(el => { el.hidden = !$('transom').checked; });
    $('hand-single').hidden = isPair();
    $('hand-pair').hidden = !isPair();
  }

  function payload() {
    const door = scopeHas('door') && !!$('stile').value, frame = scopeHas('frame');
    const transom = frame && $('transom').checked, mid = door && $('mid').value;
    return {
      manufacturer: $('manufacturer').value, job_scope: $('scope').value,
      door_series: door ? $('door-series').value : null, stile_width: door ? $('stile').value : null,
      top_rail_label: door ? $('top').value : null, bot_rail_label: door ? $('bot').value : null,
      mid_rail_label: mid || null, mid_loc1: mid ? $('midloc').value : null,
      frame_series_id: frame ? $('frame-series').value || null : null, has_threshold: frame && $('threshold').checked,
      has_transom: transom, total_frame_height: transom ? $('total').value : null, transom_glazing: transom ? $('transom-glazing').value : null,
      hardware_set_id: $('set').value || null, opening_type: $('type').value,
      hand_single: isPair() ? null : $('hand-single').value, hand_pair: isPair() ? $('hand-pair').value : null,
      door_opening_width: $('width').value, door_opening_height: $('height').value,
      hinging: $('hinging').value, glazing: $('glazing').value || null, finish: $('finish').value,
    };
  }

  async function run() {
    const request = ++latest;
    $('output').style.opacity = .5;
    let html;
    try {
      const res = await apiCall('/config/admin/preview', { method: 'POST', body: JSON.stringify(payload()) });
      const body = await res.json().catch(() => ({}));
      html = res.ok ? render(body) : `<div class="alert alert-danger">${esc(Object.values(body.errors || {}).flat().join(' ') || body.message || 'The preview failed.')}</div>`;
    } catch (e) {
      html = '<div class="alert alert-danger">The preview failed. Check your connection and try again.</div>';
    }
    // A slower answer to an older choice must not replace a newer one.
    if (request !== latest) return;
    $('output').innerHTML = html;
    $('output').style.opacity = '';
  }

  function render({ sections, checks, rules }) {
    const errors = checks.filter(c => c.level === 'error'), warnings = checks.filter(c => c.level !== 'error');
    const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
    const status = errors.length ? ['bg-red', 'Won’t build as is'] : warnings.length ? ['bg-yellow', 'Builds, with warnings'] : ['bg-green', 'No problems found'];
    const counts = [errors.length && plural(errors.length, 'error'), warnings.length && plural(warnings.length, 'warning')].filter(Boolean).join(', ');
    return `<div class="card mb-3"><div class="card-status-top ${status[0]}"></div>
      <div class="card-header"><h3 class="card-title">${status[1]}</h3><div class="card-actions text-muted">${counts}</div></div>
      ${checks.length ? `<div class="list-group list-group-flush">${[...errors, ...warnings].map(c => `<div class="list-group-item py-2 d-flex gap-2">
        <span><span class="badge ${c.level === 'error' ? 'bg-red-lt' : 'bg-yellow-lt'}">${SECTIONS[c.section] || ''}</span></span><span class="flex-fill">${esc(c.text)}</span>${c.mill_part ? `<button type="button" class="btn btn-sm" data-mill="${esc(c.mill_part)}">Always mill finish</button>` : ''}</div>`).join('')}</div>` : ''}
      ${rules.length ? `<div class="card-footer text-muted">Rules applied: ${esc(rules.join(', '))}</div>` : ''}
    </div>` + Object.entries(sections).map(([name, rows]) => table(name, rows)).join('');
  }

  function table(name, rows) {
    const series = name === 'frame' && $('frame-series').value;
    return `<div class="card mb-3"><div class="card-header"><h3 class="card-title">${SECTIONS[name]} parts <span class="text-muted ms-1">${rows.length}</span></h3>
      ${series ? `<div class="card-actions"><a href="/config/admin/series/${series}">Edit this series</a></div>` : ''}</div>
      ${rows.length ? `<div class="table-responsive"><table class="table table-sm table-vcenter card-table">
        <thead><tr><th>Part</th><th>Part number</th><th>Description</th><th class="text-end">Length (in)</th><th class="text-end">Qty</th></tr></thead>
        <tbody>${rows.map(r => `<tr><td>${esc(r.label)}</td><td class="text-nowrap">${esc(r.part_number || '—')}${r.finish ? ` <span class="text-muted">${esc(r.finish)}</span>` : ''}</td>
          <td class="text-muted">${esc(r.description)}</td><td class="text-end">${r.length === null ? '' : Number(r.length)}</td><td class="text-end">${Number(r.quantity)}</td></tr>`).join('')}</tbody>
      </table></div>` : '<div class="card-body text-muted">No parts.</div>'}</div>`;
  }

  $('form').addEventListener('submit', e => e.preventDefault());
  $('form').addEventListener('input', e => {
    if (!opts) return;
    const id = e.target.id.replace('cab-', '');
    if (id === 'door-series') fillStiles();
    if (id === 'stile') fillRails();
    if (id === 'type') {
      fillSets();
      // Keep the leaf size sensible when switching between a single and a pair.
      $('width').value = isPair() ? $('width').value * 2 : $('width').value / 2;
    }
    toggle();
    clearTimeout(timer);
    timer = setTimeout(run, 300);
  });

  // ---- Door catalog ----
  const DUTY = () => Object.entries(opts.door_series);
  const railOptions = kind => () => [['', 'None'], ...opts.rails.filter(r => r.manufacturer === maker().name && r.type === kind).map(r => [r.label, r.label])];
  const glass = () => opts.glazing.map(g => [g, g]);
  // [field, label, kind]: 'pn' is a part number, 'num' a number, 'text' free text, a function a list of choices. `!` = required.
  const TABLES = [
    { key: 'door_types', path: 'door-types', title: 'Styles', one: 'style', fields: [['series!', 'Series', DUTY], ['stile_name!', 'Style name', 'text'], ['stile_height!', 'Stile width (in)', 'num'],
      ['std_top_rail_label', 'Standard top rail', railOptions('top')], ['std_bot_rail_label', 'Standard bottom rail', railOptions('bot')],
      ['bev_pn', 'Lock stile, and hinge stile for butts / offset pivots', 'pn'], ['rab_pn', 'Hinge stile, continuous hinge', 'pn'], ['cp_pn', 'Stile, center pivot', 'pn'],
      ['ast_pn', 'Active meeting stile', 'pn'], ['inact_pn', 'Inactive meeting stile', 'pn'], ['astragal_pn', 'Astragal', 'pn']] },
    { key: 'rails', path: 'rails', title: 'Rails', one: 'rail', fields: [['rail_type!', 'Position', () => [['top', 'Top'], ['bot', 'Bottom'], ['mid', 'Midrail']]], ['label!', 'Name', 'text'], ['value_in!', 'Height (in)', 'num'],
      ['std_pn', 'Standard', 'pn'], ['thermal_pn', 'Thermal', 'pn'], ['mon_pn', 'Heavy Duty', 'pn'],
      ['stacked_std_pn', 'Stacked, Standard', 'pn'], ['stacked_thermal_pn', 'Stacked, Thermal', 'pn'], ['stacked_mon_pn', 'Stacked, Heavy Duty', 'pn']] },
    { key: 'rail_lugs', path: 'rail-lugs', title: 'Top and bottom rail lugs', one: 'rail lug', fields: [['rail_pn!', 'Rail', 'pn'], ['lug_pn!', 'Lug', 'pn']] },
    { key: 'mid_lugs', path: 'mid-lugs', title: 'Midrail lugs', one: 'midrail lug', fields: [['rail_pn!', 'Rail', 'pn'], ['lug_pn!', 'Lug', 'pn'],
      ['f1_pn', 'Fastener', 'pn'], ['f1_qty', 'Fasteners per lug', 'num'], ['f2_pn', 'Second fastener', 'pn'], ['f2_qty', 'Second fasteners per lug', 'num']] },
    { key: 'glass_specs', path: 'glass-specs', title: 'Glass', one: 'glass', fields: [['thickness!', 'Thickness', glass], ['stop_pn', 'Glass stop', 'pn'], ['stop_height', 'Stop height (in)', 'num'],
      ['gasket_pn', 'Gasket', 'pn'], ['gasket2_pn', 'Second gasket', 'pn'], ['gasket_qty_factor!', 'Share per gasket (1, or 0.5 with two)', 'num', 1]] },
    { key: 'setting_block_kits', path: 'setting-block-kits', title: 'Setting blocks', one: 'setting block', fields: [['series!', 'Series', DUTY], ['glass_thickness!', 'Glass', glass], ['kit1_pn', 'Setting blocks', 'pn'], ['kit2_pn', 'With a midrail, also', 'pn']] },
    { key: 'tie_rods', path: 'tie-rods', title: 'Tie rods', one: 'tie rod', only: 'Tubelite', fields: [['series', 'Door style', 'text'], ['pn!', 'Tie rod', 'pn'], ['min_len', 'Over this length (in)', 'num'], ['max_len', 'Up to (in)', 'num']] },
    { key: 'hinge_spacing_standards', path: 'hinge-spacing-standards', title: 'Butt hinge spacing', one: 'hinge spacing', shared: true, fields: [['name!', 'Name', 'text'],
      ['top_distance!', 'From top of door (in)', 'num'], ['top_label!', 'Measured to', 'text'], ['bottom_distance!', 'From bottom (in)', 'num'],
      ['bottom_reference!', 'Bottom is', () => [['door_bottom', 'Bottom of door'], ['floor', 'Finished floor']]], ['bottom_label!', 'Measured to', 'text'], ['notes', 'Notes', 'text']] },
  ].map(t => ({ ...t, fields: t.fields.map(([name, label, kind, preset]) => ({ name: name.replace('!', ''), required: name.endsWith('!'), label, kind, preset })) }));
  let catalog = {}, missing = new Set(), modal = null, save = null, remove = null;

  async function loadCatalog() {
    const name = maker().name, query = '?manufacturer=' + encodeURIComponent(name);
    try {
      const [rows, parts] = await Promise.all([authenticatedFetch('/config/door-catalog' + query), authenticatedFetch('/config/admin/missing-parts' + query)]);
      if (maker().name !== name) return; // switched again while loading
      catalog = rows; missing = new Set(parts.missing);
      $('catalog').innerHTML = TABLES.filter(t => !t.only || t.only === name).map(catalogTable).join('');
    } catch (e) {
      $('catalog').innerHTML = '<div class="alert alert-danger">The door catalog could not be loaded.</div>';
    }
  }

  function cell(field, value) {
    if (value === null || value === undefined || value === '') return '<span class="text-muted">—</span>';
    if (field.kind === 'pn') return missing.has(value)
      ? `<button type="button" class="btn btn-sm btn-outline-danger" data-new-part="${esc(value)}" title="Not in inventory, so it would be left off the parts list">${esc(value)} · Add to inventory</button>` : esc(value);
    if (field.kind === 'num') return Number(value);
    return esc(typeof field.kind === 'function' ? (field.kind().find(([v]) => v === value) || [0, value])[1] : value);
  }

  const owner = t => t.shared ? '' : maker().name + ' ';
  const catalogTable = t => `<div class="card mb-3"><div class="card-header"><h3 class="card-title">${t.title} <span class="text-muted ms-1">${catalog[t.key].length}</span></h3>
    <div class="card-actions"><button type="button" class="btn btn-sm btn-primary" data-edit="${t.key}">Add ${t.one}</button></div></div>
    ${catalog[t.key].length ? `<div class="table-responsive" style="max-height:26rem"><table class="table table-sm table-vcenter card-table"><thead><tr>${t.fields.map(f => `<th>${esc(f.label)}</th>`).join('')}<th></th></tr></thead>
      <tbody>${catalog[t.key].map(r => `<tr>${t.fields.map(f => `<td>${cell(f, r[f.name])}</td>`).join('')}<td><button type="button" class="btn btn-sm" data-edit="${t.key}" data-id="${r.id}">Edit</button></td></tr>`).join('')}</tbody></table></div>`
      : `<div class="card-body text-muted">No ${esc(owner(t) + t.title.toLowerCase())} yet.</div>`}</div>`;

  function openModal(title, html, onSave, onDelete) {
    $('modal-title').textContent = title;
    $('modal-fields').innerHTML = html;
    $('modal-error').hidden = true;
    $('modal-delete').hidden = !onDelete;
    save = onSave; remove = onDelete;
    modal ??= new bootstrap.Modal($('modal'));
    modal.show();
  }

  function editRow(table, id) {
    const row = catalog[table.key].find(r => r.id == id);
    const html = table.fields.map(f => {
      const value = row ? row[f.name] ?? '' : f.preset ?? '', attrs = `id="cab-f-${f.name}" name="${f.name}" ${f.required ? 'required' : ''}`;
      let input;
      if (typeof f.kind === 'function') {
        const choices = f.kind();
        // Keep a saved value that is no longer in the list.
        if (value !== '' && !choices.some(([v]) => v === value)) choices.push([value, value]);
        input = `<select class="form-select" ${attrs}>${choices.map(([v, l]) => option(v, l, v === value ? 'selected' : '')).join('')}</select>`;
      } else if (f.kind === 'num') input = `<input type="number" step="any" min="0" class="form-control" ${attrs} value="${value === '' ? '' : Number(value)}">`;
      else input = `<input type="text" class="form-control" ${attrs} value="${esc(value)}" maxlength="${f.name === 'lug_pn' ? 30 : f.kind === 'pn' ? 20 : f.name === 'notes' ? 500 : 40}" ${f.kind === 'pn' ? 'list="cab-parts" data-pn autocomplete="off"' : ''}>`;
      return `<div class="col-6"><label class="form-label" for="cab-f-${f.name}">${esc(f.label)}</label>${input}</div>`;
    }).join('');
    const url = `/config/${table.path}${row ? '/' + row.id : ''}`;
    openModal(`${row ? 'Edit' : 'Add'} ${owner(table)}${table.one}`, html,
      data => {
        // An empty quantity means none; the columns don't take an empty value.
        ['f1_qty', 'f2_qty'].forEach(k => { if (k in data) data[k] ??= 0; });
        return send(url, row ? 'PUT' : 'POST', { ...data, manufacturer: maker().name });
      },
      row && (() => send(url, 'DELETE')));
  }

  function newPart(pn) {
    const [, number, finish] = pn.match(/^(.*?)(?:-(BL|C2|DB|0R))?$/);
    const supplier = opts.suppliers.find(s => s.name.toLowerCase().startsWith(maker().name.toLowerCase()));
    openModal(`Add ${number} to inventory`, `
      <div class="col-12 text-muted">Added as a special-order item with no stock and no cost.</div>
      <div class="col-12"><label class="form-label" for="cab-f-description">Description</label><input type="text" class="form-control" id="cab-f-description" name="description" maxlength="255" required></div>
      <div class="col-7"><label class="form-label" for="cab-f-supplier">Supplier</label><select class="form-select" id="cab-f-supplier" name="supplier_id" required>${option('', 'Choose…')}${opts.suppliers.map(s => option(s.id, s.name, s.id === supplier?.id ? 'selected' : '')).join('')}</select></div>
      <div class="col-5"><label class="form-label" for="cab-f-length">Stock length (in)</label><input type="number" step="any" min="0" class="form-control" id="cab-f-length" name="stock_length"></div>
      <div class="col-12"><div class="form-label">Finishes</div>${Object.entries(opts.finishes).map(([code, label]) => `<label class="form-check form-check-inline"><input type="checkbox" class="form-check-input" data-finish="${esc(code)}" ${code === finish ? 'checked' : ''}><span class="form-check-label">${esc(label)}</span></label>`).join('')}</div>`,
      data => send('/config/frame-parts', 'POST', { ...data, part_number: number, manufacturer: maker().name,
        finishes: [...document.querySelectorAll('#cab-modal [data-finish]:checked')].map(el => el.dataset.finish) }));
  }

  async function send(url, method, body) {
    const res = await apiCall(url, { method, body: body && JSON.stringify(body) });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(Object.values(json.errors || {}).flat().join(' ') || json.message || 'That could not be saved.');
    return json;
  }

  async function finishModal(action) {
    try {
      await action();
      modal.hide();
      await refresh();
    } catch (e) {
      $('modal-error').textContent = e.message;
      $('modal-error').hidden = false;
    }
  }

  // After a catalog change the choices and the preview may differ too.
  async function refreshPreview() {
    opts = await authenticatedFetch('/config/admin/options');
    const chosen = [...$('form').querySelectorAll('select')].map(el => [el, el.value]);
    fillMaker();
    fillSets();
    chosen.forEach(([el, value]) => { if ([...el.options].some(o => o.value === value)) el.value = value; });
    toggle();
    run();
  }
  const refresh = () => Promise.all([refreshPreview(), loadCatalog()]);
  document.querySelector('[href="#cab-tab-preview"]').addEventListener('shown.bs.tab', () => opts && refreshPreview());

  // The frame and hardware panels are shared with the current admin and follow the manufacturer chosen here.
  async function followMaker() {
    const name = maker().name;
    document.getElementById('cfg-system-filter-manufacturer').value = name;
    cfgRenderCatalog();
    await loadHardware();
    hwWsSetMaker(name);
  }

  $('modal-form').addEventListener('submit', e => {
    e.preventDefault();
    const data = Object.fromEntries([...new FormData(e.target)].map(([k, v]) => [k, v.trim() === '' ? null : v.trim()]));
    finishModal(() => save(data));
  });
  $('modal-delete').addEventListener('click', () => { if (confirm('Delete this? This cannot be undone.')) finishModal(remove); });
  $('catalog').addEventListener('click', e => {
    const edit = e.target.closest('[data-edit]'), part = e.target.closest('[data-new-part]');
    if (edit) editRow(TABLES.find(t => t.key === edit.dataset.edit), edit.dataset.id);
    if (part) newPart(part.dataset.newPart);
  });

  // Part number suggestions for whichever field is being typed in.
  let suggestTimer = null;
  document.addEventListener('input', e => {
    if (!e.target.matches('[data-pn], #cab-mill-pn') || e.target.value.length < 2) return;
    clearTimeout(suggestTimer);
    suggestTimer = setTimeout(async () => {
      const { data } = await authenticatedFetch('/config/products/search-by-part-number?q=' + encodeURIComponent(e.target.value));
      const seen = new Map(data.map(p => [p.part_number, p.description]));
      $('parts').innerHTML = [...seen].map(([pn, description]) => option(pn, description)).join('');
    }, 250);
  });

  // ---- Hardware: what a backer cuts into, and which standard strikes a strike replaces (shown in the Items & Backers workspace) ----
  let hw = null;
  async function loadHardware() {
    const name = maker().name, data = await authenticatedFetch('/config/admin/hardware?manufacturer=' + encodeURIComponent(name));
    if (maker().name === name) hw = data;
  }
  const heightLabel = code => hw.heights.find(h => h.code === code)?.label || code;
  const frameRows = (item, g) => (item.backers || []).filter(r => r.side === 'frame' && r.manufacturer === g.manufacturer && r.backer_id == g.backer_id);
  window.hwWsItemExtra = item => hw?.strike_categories.includes(item.category_id) ? `<div class="small mt-1">Replaces the standard strike on:
    <button type="button" class="btn btn-sm ms-1" data-replaces="${item.id}">${esc(hw.lock_categories.filter(c => (item.replaces_strike_for || []).includes(c.id)).map(c => c.name).join(', ') || 'Nothing')}</button></div>` : '';
  window.hwWsGroupExtra = (item, g) => {
    if (!g.backer_id || !hw) return '';
    const rows = frameRows(item, g), cut = rows.find(r => r.cuts_into?.length);
    if (!rows.length) return '';
    return `<div class="small mt-1">Cuts into: <button type="button" class="btn btn-sm ms-1" data-cuts="${g.backer_id}" data-maker="${esc(g.manufacturer)}">${cut ? `${esc(cut.cuts_into.join(', '))} at ${esc(heightLabel(cut.centered_on))}` : 'Nothing'}</button></div>`;
  };
  const checks = (name, list, on) => list.map(([value, label]) => `<label class="form-check"><input type="checkbox" class="form-check-input" data-${name}="${esc(value)}" ${on.includes(value) ? 'checked' : ''}><span class="form-check-label">${esc(label)}</span></label>`).join('');
  const checked = name => [...document.querySelectorAll(`#cab-modal [data-${name}]:checked`)].map(el => el.getAttribute('data-' + name));
  const saveHardware = async (url, body) => { await send('/config/admin/hardware/' + url, 'PUT', body); await hwlibAdminInit(); };

  function editReplaces(item) {
    openModal(item.name, `<div class="col-12"><div class="form-label">When this is on an opening, leave out the standard strike for</div>${checks('lock', hw.lock_categories.map(c => [c.id, c.name]), item.replaces_strike_for || [])}</div>`,
      () => saveHardware(item.id, { replaces_strike_for: checked('lock').map(Number) }));
  }

  function editCuts(item, backerId, manufacturer) {
    const backer = hwFindBacker(backerId), row = frameRows(item, { backer_id: backerId, manufacturer }).find(r => r.cuts_into?.length), cuts = row?.cuts_into || [];
    openModal(`${item.name}: ${backer.pn}`, `
      <div class="col-12"><div class="form-label">Cuts into</div><div style="columns:2">${checks('part', [...new Set([...hw.parts, ...cuts])].map(p => [p, p]), cuts)}</div></div>
      <div class="col-8"><label class="form-label" for="cab-f-center">Centered on</label><select class="form-select" id="cab-f-center" name="centered_on">${option('', 'Choose…')}${hw.heights.map(h => option(h.code, h.label, h.code === row?.centered_on ? 'selected' : '')).join('')}</select></div>
      <div class="col-4"><label class="form-label" for="cab-f-blength">Backer length (in)</label><input type="number" step="any" min="0" class="form-control" id="cab-f-blength" name="length" value="${backer.length ? Number(backer.length) : ''}"></div>`,
      data => saveHardware(item.id + '/cuts', { ...data, manufacturer, backer_id: backerId, cuts_into: checked('part') }));
  }
  document.getElementById('hwws-panel').addEventListener('click', e => {
    const replaces = e.target.closest('[data-replaces]'), cuts = e.target.closest('[data-cuts]');
    if (replaces) editReplaces(hwFindItem(replaces.dataset.replaces));
    if (cuts) editCuts(hwFindItem(hwWs.itemId), Number(cuts.dataset.cuts), cuts.dataset.maker);
  });

  // ---- Mill finish parts ----
  function showMill({ parts }) {
    $('mill-rows').innerHTML = parts.map(p => `<tr><td>${esc(p.part_number)}</td><td class="text-muted">${esc(p.description)}</td>
      <td class="text-end"><button type="button" class="btn btn-sm" data-unmill="${p.id}">Remove</button></td></tr>`).join('')
      || '<tr><td class="text-muted">None yet.</td></tr>';
  }
  async function changeMill(url, method, body) {
    try { showMill(await send(url, method, body)); run(); return true; } catch (e) { showNotification(e.message, 'danger'); }
  }
  const tagMill = pn => changeMill('/config/admin/mill-parts', 'POST', { part_number: pn });
  $('mill-form').addEventListener('submit', async e => { e.preventDefault(); if (await tagMill($('mill-pn').value)) $('mill-pn').value = ''; });
  $('mill-rows').addEventListener('click', e => { const b = e.target.closest('[data-unmill]'); if (b) changeMill('/config/admin/mill-parts/' + b.dataset.unmill, 'DELETE'); });
  $('output').addEventListener('click', e => { const b = e.target.closest('[data-mill]'); if (b) { b.disabled = true; tagMill(b.dataset.mill); } });

  $('manufacturer').addEventListener('change', () => { fillMaker(); toggle(); run(); loadCatalog(); followMaker(); });

  document.addEventListener('DOMContentLoaded', async () => {
    await (window.sessionReady || Promise.resolve());
    try {
      opts = await authenticatedFetch('/config/admin/options');
    } catch (e) {
      $('output').innerHTML = '<div class="alert alert-danger">The catalog could not be loaded. Reload the page to try again.</div>';
      return;
    }
    fill('manufacturer', opts.manufacturers.map(m => option(m.name, m.name)).join(''));
    fill('glazing', option('', 'None') + opts.glazing.map(g => option(g, g)).join(''), '1/4"');
    $('glazing').value = '1/4"';
    fillMaker();
    fillSets();
    toggle();
    run();
    loadCatalog();
    cfgLoadTree();
    followMaker();
    hwlibAdminInit();
    authenticatedFetch('/config/admin/mill-parts').then(showMill);
  });
})();
</script>
@endsection
