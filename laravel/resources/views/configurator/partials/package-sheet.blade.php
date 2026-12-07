{{-- Packet sheet renderer shared by the fabrication package (print) and the shop floor display. Data comes
     from PackageReportService; pkRecordPage() draws one door / frame sheet. --}}
<style>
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
</style>
<script>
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
    <tbody>${rows.map(r => `<tr><td>${pkText(r.label)}</td><td class="num rb-right">${pkEsc(r.value)}</td><td><span class="rb-initial-box"></span></td></tr>`).join('')}</tbody></table></div>`;
}

// opts.inspection(rows, record): replaces the paper sign-off block (the shop floor display draws it interactive).
function pkBlock(kind, key, record, blocks, cols, opts = {}) {
  if (key === 'hwlib_inspection') return (opts.inspection || pkInspection)(record.data[key], record);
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

function pkRecordPage(record, layouts, blocks, opts = {}) {
  const layout = (layouts[record.kind] || []).filter(it => it.enabled !== false && pkHasData(record.kind, it.key, record, blocks));
  const pill = label => (record.pills.find(([l]) => l === label) || [])[1];
  const header = `<div class="xpage-hdr">
    <div class="rb-id"><span class="rb-kind ${record.kind}">${record.kind.toUpperCase()}</span><span class="rb-tag">${pkEsc(pill('TAG'))}</span>${pill('LEAF') ? `<span class="rb-leaf">${pkEsc(pill('LEAF'))}</span>` : ''}</div>
    <div class="xpage-job">${pkEsc(pkJobName)}${pkWorkOrder ? `<br>${pkEsc(pkWorkOrder)}` : ''}</div></div>`;
  const specs = layout.some(it => it.key === 'summary') ? pkPills(record.pills.filter(([l]) => l !== 'TAG' && l !== 'LEAF')) : '';
  const body = pkArrange(layout.filter(it => it.key !== 'summary').map(it => ({
    html: pkBlock(record.kind, it.key, record, blocks, it.cols, opts),
    rows: (record.data[it.key] || []).length,
    full: (it.span || 12) > 6 || PK_FULL.includes(it.key),
  })));
  return `<div class="xpage">${header}${specs}${body}</div>`;
}

function pkSimplePage(title, inner) {
  return `<div class="xpage">${pkHdr(title)}${inner}</div>`;
}
</script>
