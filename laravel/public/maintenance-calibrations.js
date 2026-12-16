// Calibration tab of the Maintenance Hub: schedules, measured dimensions and the variance chart.
// Uses machines, users, fmtDay, parseDay, todayYmd, renderAlerts and renderCalendar from maintenance.js.

let calibrations = [];
let calCurrent = null;      // the calibration open in the detail view, with all its runs
let calRunTarget = null;    // { calibration, run|null } being recorded or edited

const CAL_MAX_SERIES = 8;   // one color per line; the rest are picked one at a time
const CAL_UNIT = { in: '"', mm: ' mm', deg: '°' };
const calKey = label => String(label).trim().toLowerCase();
const calNum = n => String(+Number(n).toFixed(4));
const calVariance = (v, unit) => (v > 0 ? '+' : v < 0 ? '−' : '') + calNum(Math.abs(v)) + CAL_UNIT[unit];

/** "48.375", "48 3/8" or "3/8" to a number; NaN when it is neither. Mirrors MachineCalibrationController. */
function calParse(text) {
  const t = String(text ?? '').trim();
  if (/^(-?\d*\.?\d+|\d+\.)$/.test(t)) return parseFloat(t);
  const m = t.match(/^(?:(\d+)\s+)?(\d+)\/([1-9]\d*)$/);
  return m ? (+m[1] || 0) + m[2] / m[3] : NaN;
}

function calStatus(readings) {
  const judged = (readings || []).filter(r => r.in_tolerance !== null);
  const out = judged.filter(r => !r.in_tolerance).length;
  if (!judged.length) return '<span class="text-muted">Recorded</span>';
  return out ? `<span class="badge bg-danger-lt"><i class="ti ti-alert-triangle me-1"></i>${out} out of tolerance</span>`
    : '<span class="badge bg-success-lt"><i class="ti ti-check me-1"></i>In tolerance</span>';
}

function calDueBadge(c) {
  if (!c.active) return '<span class="badge bg-secondary-lt">Paused</span>';
  return escapeHtml(fmtDay(c.next_due_date)) + (c.is_overdue ? ' <span class="badge overdue">OVERDUE</span>' : c.is_due_soon ? ' <span class="badge due-soon">DUE SOON</span>' : '');
}

async function loadCalibrations() {
  try {
    calibrations = (await authenticatedFetch('/calibrations')).calibrations;
  } catch (error) {
    console.error('Failed to load calibrations:', error);
    return;
  }
  const overdue = calibrations.filter(c => c.is_overdue).length;
  const badge = document.getElementById('calDueBadge');
  badge.textContent = overdue;
  badge.style.display = overdue ? '' : 'none';

  document.getElementById('calibrationsTable').innerHTML = calibrations.map(c => `<tr>
      <td>${escapeHtml(c.machine.name)}</td>
      <td><a href="#" onclick="event.preventDefault(); openCalibration(${c.id})">${escapeHtml(c.name)}</a><div class="text-muted small">${c.points.length} dimension${c.points.length === 1 ? '' : 's'}</div></td>
      <td>${escapeHtml(c.frequency_label)}</td>
      <td>${c.latest_run ? escapeHtml(fmtDay(c.latest_run.performed_on)) : '<span class="text-muted">Never</span>'}</td>
      <td>${c.latest_run ? calStatus(c.latest_run.readings) : ''}</td>
      <td>${calDueBadge(c)}</td>
      <td class="text-end"><div class="btn-list justify-content-end flex-nowrap">
        <button type="button" class="btn btn-sm btn-primary" data-permission="maintenance.manage" onclick="openCalibrationRun(${c.id})">Record</button>
        <button type="button" class="btn btn-sm" onclick="openCalibration(${c.id})"><i class="ti ti-chart-line me-1"></i>History</button></div></td></tr>`).join('')
    || '<tr><td colspan="7" class="text-center text-muted py-4">No calibrations scheduled yet.</td></tr>';
  if (typeof applyActionPermissions === 'function') applyActionPermissions();
}

// After anything changes: the list, the open history, the alerts and the calendar.
async function refreshCalibrations() {
  await loadCalibrations();
  if (calCurrent) await openCalibration(calCurrent.id);
  renderAlerts(upcomingTasks);
  renderCalendar();
}

function calibrationAlertsHtml() {
  return calibrations.filter(c => c.is_overdue || c.is_due_soon).map(c => `
      <div class="d-flex align-items-center justify-content-between border-bottom py-2">
        <div><span class="badge ${c.is_overdue ? 'overdue' : 'due-soon'} me-2">${c.is_overdue ? 'OVERDUE' : 'DUE SOON'}</span>
          <strong>${escapeHtml(c.name)}</strong> — ${escapeHtml(c.machine.name)} <span class="badge bg-azure-lt ms-1">calibration</span></div>
        <div class="d-flex align-items-center gap-2"><span class="text-muted">Due ${escapeHtml(fmtDay(c.next_due_date))}</span>
          <button type="button" class="btn btn-sm btn-success" data-permission="maintenance.manage" onclick="openCalibrationRun(${c.id})">Record</button></div>
      </div>`).join('');
}

function calibrationCalendarHtml(day) {
  return calibrations.filter(c => c.next_due_date === day).map(c =>
    `<span class="badge calendar-task ${c.is_overdue ? 'overdue' : c.is_due_soon ? 'due-soon' : 'bg-azure-lt'}" title="Calibration: ${escapeHtml(c.name)} — ${escapeHtml(c.machine.name)}" onclick="showCalibrationTab(${c.id})"><i class="ti ti-ruler-measure"></i> ${escapeHtml(c.name)}</span>`).join('');
}

function showCalibrationTab(id) {
  document.querySelector('a[href="#tab-calibrations"]').click();
  openCalibration(id);
}

// ---- form rows, shared by the schedule (name, expected, tolerance) and a result (plus actual, variance) ----

function calAddRow(tbodyId, row = {}) {
  const isRun = tbodyId === 'calReadings';
  const cell = (cls, value, label, extra = '') => `<td><input type="text" class="form-control form-control-sm ${cls}" value="${escapeHtml(value ?? '')}" aria-label="${label}" ${extra}></td>`;
  const tr = document.createElement('tr');
  tr.innerHTML = cell('cal-label', row.label, 'Dimension name', 'maxlength="120"')
    + cell('cal-expected', row.expected, 'Expected', 'autocomplete="off"')
    + (isRun ? cell('cal-actual', row.actual, 'Actual', 'autocomplete="off"') : '')
    + cell('cal-tolerance', row.tolerance, 'Tolerance', 'autocomplete="off"')
    + (isRun ? '<td class="text-end text-nowrap cal-variance"></td>' : '')
    + '<td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-ghost-danger" aria-label="Remove dimension"><i class="ti ti-x"></i></button></td>';
  tr.querySelector('button').onclick = () => tr.remove();
  if (isRun) { tr.oninput = () => calShowVariance(tr); calShowVariance(tr); }
  document.getElementById(tbodyId).append(tr);
}

function calShowVariance(tr) {
  const unit = calRunTarget.calibration.unit;
  const v = calParse(tr.querySelector('.cal-actual').value) - calParse(tr.querySelector('.cal-expected').value);
  const tol = calParse(tr.querySelector('.cal-tolerance').value);
  const out = !isNaN(v) && !isNaN(tol) && Math.abs(v) > Math.abs(tol) + 0.00001;
  const el = tr.querySelector('.cal-variance');
  el.innerHTML = isNaN(v) ? '' : (out ? '<i class="ti ti-alert-triangle me-1" title="Out of tolerance"></i>' : '') + escapeHtml(calVariance(+v.toFixed(4), unit));
  el.classList.toggle('text-danger', out);
}

/** The rows as typed; null after telling the user about one that can't be read. Wholly empty rows are skipped. */
function calReadRows(tbodyId) {
  const rows = [];
  for (const tr of document.getElementById(tbodyId).rows) {
    const get = cls => tr.querySelector('.' + cls)?.value.trim();
    const row = { label: get('cal-label'), expected: get('cal-expected'), tolerance: get('cal-tolerance') || null };
    if (tbodyId === 'calReadings') row.actual = get('cal-actual');
    if (!Object.values(row).some(Boolean)) continue;
    const bad = !row.label ? 'cal-label' : isNaN(calParse(row.expected)) ? 'cal-expected'
      : 'actual' in row && isNaN(calParse(row.actual)) ? 'cal-actual' : row.tolerance && isNaN(calParse(row.tolerance)) ? 'cal-tolerance' : null;
    if (bad) {
      tr.querySelector('.' + bad).focus();
      showNotification(bad === 'cal-label' ? 'Every dimension needs a name.' : `Enter ${bad === 'cal-tolerance' ? 'the tolerance' : bad === 'cal-actual' ? 'the actual dimension' : 'the expected dimension'} for "${row.label}", like 48.375 or 48 3/8.`, 'warning');
      return null;
    }
    rows.push(row);
  }
  if (!rows.length) { showNotification('Add at least one dimension.', 'warning'); return null; }
  return rows;
}

// ---- schedule ----

let calEditId = null;

function openCalibrationModal(id = null) {
  const c = id ? calibrations.find(x => x.id === id) : null;
  calEditId = id;
  document.getElementById('calibrationModalTitle').textContent = c ? 'Edit Calibration' : 'Schedule Calibration';
  document.getElementById('calMachineId').innerHTML = '<option value="">Select Machine</option>' + machines.map(m => `<option value="${m.id}">${escapeHtml(m.name)}</option>`).join('');
  document.getElementById('calMachineId').value = c?.machine_id || '';
  document.getElementById('calName').value = c?.name || '';
  document.getElementById('calIntervalCount').value = c?.interval_count || 1;
  document.getElementById('calIntervalUnit').value = c?.interval_unit || 'week';
  document.getElementById('calStartDate').value = c?.start_date || todayYmd();
  document.getElementById('calUnit').value = c?.unit || 'in';
  document.getElementById('calInstructions').value = c?.instructions || '';
  document.getElementById('calActive').checked = c ? c.active : true;
  document.getElementById('calDeleteBtn').style.display = c && !c.runs_count ? '' : 'none';
  document.getElementById('calPoints').replaceChildren();
  (c ? c.points : [{}]).forEach(p => calAddRow('calPoints', p));
  showModal(document.getElementById('calibrationModal'));
}

document.getElementById('calibrationForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const points = calReadRows('calPoints');
  if (!points) return;
  const val = id => document.getElementById(id).value;
  try {
    await authenticatedFetch(calEditId ? `/calibrations/${calEditId}` : '/calibrations', { method: calEditId ? 'PUT' : 'POST', body: JSON.stringify({
      machine_id: val('calMachineId'), name: val('calName').trim(), interval_count: val('calIntervalCount'), interval_unit: val('calIntervalUnit'),
      start_date: val('calStartDate'), unit: val('calUnit'), instructions: val('calInstructions').trim() || null, active: document.getElementById('calActive').checked, points,
    }) });
    hideModal(document.getElementById('calibrationModal'));
    showNotification('Calibration saved', 'success');
    await refreshCalibrations();
  } catch (error) { showNotification(error.message, 'danger'); }
});

async function deleteCalibration() {
  if (!confirm('Delete this calibration?')) return;
  try {
    await authenticatedFetch(`/calibrations/${calEditId}`, { method: 'DELETE' });
    hideModal(document.getElementById('calibrationModal'));
    closeCalibration();
    await refreshCalibrations();
  } catch (error) { showNotification(error.message, 'danger'); }
}

// ---- recording ----

function openCalibrationRun(id, runId = null) {
  const calibration = calibrations.find(c => c.id === id);
  const run = runId ? calCurrent.runs.find(r => r.id === runId) : null;
  calRunTarget = { calibration, run };
  document.getElementById('calibrationRunTitle').textContent = `${run ? 'Edit' : 'Record'}: ${calibration.name} — ${calibration.machine.name}`;
  const info = document.getElementById('calRunInstructions');
  info.textContent = calibration.instructions || '';
  info.style.display = calibration.instructions ? '' : 'none';
  document.getElementById('calRunDate').value = run ? run.performed_on : todayYmd();
  document.getElementById('calRunDate').max = todayYmd();
  const by = document.getElementById('calRunBy');
  // The people list needs its own permission; without it the result is simply recorded as the signed-in user.
  const people = users.filter(u => u.id !== run?.performer?.id).concat(run?.performer || []);
  by.innerHTML = (run?.performer ? '' : `<option value="">${run ? 'Not recorded' : 'Me'}</option>`) + people.map(u => `<option value="${u.id}">${escapeHtml(u.name)}</option>`).join('');
  by.value = run?.performer?.id || '';
  document.getElementById('calRunNotes').value = run?.notes || '';
  document.getElementById('calReadings').replaceChildren();
  (run ? run.readings : calibration.points).forEach(r => calAddRow('calReadings', r));
  showModal(document.getElementById('calibrationRunModal'));
}

document.getElementById('calibrationRunForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const readings = calReadRows('calReadings');
  if (!readings) return;
  const { calibration, run } = calRunTarget;
  try {
    const res = await authenticatedFetch(`/calibrations/${calibration.id}/runs${run ? '/' + run.id : ''}`, { method: run ? 'PUT' : 'POST', body: JSON.stringify({
      performed_on: document.getElementById('calRunDate').value, performed_by: document.getElementById('calRunBy').value || null,
      notes: document.getElementById('calRunNotes').value.trim() || null, readings,
    }) });
    hideModal(document.getElementById('calibrationRunModal'));
    const out = res.run.readings.filter(r => r.in_tolerance === false).length;
    showNotification(out ? `Saved. ${out} dimension${out === 1 ? ' is' : 's are'} out of tolerance.` : 'Calibration recorded', out ? 'warning' : 'success');
    await refreshCalibrations();
  } catch (error) { showNotification(error.message, 'danger'); }
});

async function deleteCalibrationRun(runId) {
  if (!confirm('Delete this result? This cannot be undone.')) return;
  try {
    await authenticatedFetch(`/calibrations/${calCurrent.id}/runs/${runId}`, { method: 'DELETE' });
    await refreshCalibrations();
  } catch (error) { showNotification(error.message, 'danger'); }
}

// ---- history ----

async function openCalibration(id) {
  try {
    const next = (await authenticatedFetch(`/calibrations/${id}`)).calibration;
    const same = calCurrent?.id === id;
    calCurrent = next;
    const series = calSeries();
    const filter = document.getElementById('calSeriesFilter');
    const keep = same ? filter.value : '';
    filter.innerHTML = `<option value="">${series.length > CAL_MAX_SERIES ? `First ${CAL_MAX_SERIES} dimensions` : 'All dimensions'}</option>`
      + series.map(s => `<option value="${escapeHtml(s.key)}">${escapeHtml(s.label)}</option>`).join('');
    filter.value = series.some(s => s.key === keep) ? keep : '';
    filter.style.display = series.length > 1 ? '' : 'none';
  } catch (error) { showNotification(error.message, 'danger'); return; }

  const c = calCurrent;
  document.getElementById('calDetailTitle').textContent = `${c.machine.name}: ${c.name}`;
  document.getElementById('calDetailMeta').textContent = `${c.frequency_label} · ${c.active ? 'next due ' + fmtDay(c.next_due_date) : 'paused'}`;
  const fmt = n => calNum(n) + CAL_UNIT[c.unit];
  document.getElementById('calRunsTable').innerHTML = [...c.runs].reverse().map(run => run.readings.map((r, i) => `<tr>
      ${i ? '' : `<td rowspan="${run.readings.length}" class="align-top">${escapeHtml(fmtDay(run.performed_on))}<div class="text-muted small">${escapeHtml(run.performer?.name || '')}</div>${run.notes ? `<div class="small" style="max-width:260px;white-space:pre-line">${escapeHtml(run.notes)}</div>` : ''}</td>`}
      <td>${escapeHtml(r.label)}</td><td class="text-end">${fmt(r.expected)}</td><td class="text-end">${fmt(r.actual)}</td><td class="text-end">${calVariance(r.variance, c.unit)}</td>
      <td>${r.in_tolerance === null ? '' : r.in_tolerance ? '<span class="badge bg-success-lt"><i class="ti ti-check"></i> OK</span>' : `<span class="badge bg-danger-lt"><i class="ti ti-alert-triangle"></i> Over ±${fmt(r.tolerance)}</span>`}</td>
      ${i ? '' : `<td rowspan="${run.readings.length}" class="align-top text-end"><div class="btn-list flex-nowrap justify-content-end" data-permission="maintenance.manage">
        <button type="button" class="btn btn-sm btn-icon" aria-label="Edit result" onclick="openCalibrationRun(${c.id}, ${run.id})"><i class="ti ti-edit"></i></button>
        <button type="button" class="btn btn-sm btn-icon btn-ghost-danger" aria-label="Delete result" onclick="deleteCalibrationRun(${run.id})"><i class="ti ti-trash"></i></button></div></td>`}</tr>`).join('')).join('')
    || '<tr><td colspan="7" class="text-center text-muted py-4">Nothing recorded yet.</td></tr>';
  document.getElementById('calListView').style.display = 'none';
  document.getElementById('calDetailView').style.display = '';
  if (typeof applyActionPermissions === 'function') applyActionPermissions();
  renderCalibrationChart();
}

function closeCalibration() {
  calCurrent = null;
  document.getElementById('calDetailView').style.display = 'none';
  document.getElementById('calListView').style.display = '';
}

/** One series per dimension name: the scheduled ones first, so each keeps its color. */
function calSeries() {
  const map = new Map(calCurrent.points.map(p => [calKey(p.label), { key: calKey(p.label), label: p.label, points: [] }]));
  calCurrent.runs.forEach(run => run.readings.forEach(r => {
    const key = calKey(r.label);
    if (!map.has(key)) map.set(key, { key, label: r.label, points: [] });
    map.get(key).points.push({ day: run.performed_on, t: +parseDay(run.performed_on), v: r.variance, tol: r.tolerance, ok: r.in_tolerance });
  }));
  return [...map.values()].map((s, i) => ({ ...s, color: `var(--cal-${(i % CAL_MAX_SERIES) + 1})` }));
}

/** A round step giving about four gridlines from zero to `max`. */
function calStep(max) {
  const raw = max / 3, p = 10 ** Math.floor(Math.log10(raw));
  return [1, 2, 5, 10].map(m => m * p).find(s => s >= raw * 0.999);
}

function renderCalibrationChart() {
  if (!calCurrent) return;
  const host = document.getElementById('calChart');
  const pick = document.getElementById('calSeriesFilter').value;
  const days = +document.getElementById('calRangeFilter').value;
  const from = days ? Date.now() - days * 864e5 : -Infinity;
  const all = calSeries();
  const series = (pick ? all.filter(s => s.key === pick) : all.slice(0, CAL_MAX_SERIES))
    .map(s => ({ ...s, points: s.points.filter(p => p.t >= from) })).filter(s => s.points.length);
  if (!series.length) { host.innerHTML = '<div class="text-muted text-center py-5 border rounded">No results to chart yet.</div>'; return; }

  // A tolerance band only means something when every line shown shares it.
  const tols = new Set(series.map(s => s.points.at(-1).tol));
  const tol = tols.size === 1 ? [...tols][0] : null;
  const unit = calCurrent.unit;
  const W = Math.max(320, host.clientWidth || 900), H = 260, L = 64, R = 16, T = 14, B = 26;
  const ts = [...new Set(series.flatMap(s => s.points.map(p => p.t)))].sort((a, b) => a - b);
  const peak = Math.max(tol || 0, ...series.flatMap(s => s.points.map(p => Math.abs(p.v)))) || 0.01;
  const step = calStep(peak * 1.1);
  const top = Math.ceil(peak * 1.1 / step - 1e-9) * step;
  const x = t => ts.length === 1 ? (L + W - R) / 2 : L + (t - ts[0]) / (ts.at(-1) - ts[0]) * (W - L - R);
  const y = v => T + (top - v) / (2 * top) * (H - T - B);

  let grid = '';
  for (let i = -Math.round(top / step); i <= Math.round(top / step); i++) {
    const v = i * step;
    grid += `<line x1="${L}" x2="${W - R}" y1="${y(v)}" y2="${y(v)}" stroke="var(--tblr-border-color, #dce1e7)" stroke-width="${i ? 1 : 1.5}" ${i ? 'opacity=".6"' : ''}/><text x="${L - 8}" y="${y(v) + 4}" text-anchor="end">${calVariance(v, unit)}</text>`;
  }
  const limits = tol ? [tol, -tol].map(v => `<line x1="${L}" x2="${W - R}" y1="${y(v)}" y2="${y(v)}" stroke="var(--tblr-secondary-color, #667382)" stroke-width="1.5" stroke-dasharray="6 4"/>`).join('') : '';
  const every = Math.max(1, Math.ceil(ts.length / Math.floor((W - L - R) / 90)));
  const short = t => new Date(t).toLocaleDateString(undefined, { month: 'short', day: 'numeric', ...(new Date(ts[0]).getFullYear() !== new Date(ts.at(-1)).getFullYear() ? { year: '2-digit' } : {}) });
  let lastX = -Infinity;
  const ticks = ts.map((t, i) => {
    if (i % every || x(t) - lastX < 70) return '';   // dates aren't evenly spread
    lastX = x(t);
    return `<text x="${Math.min(W - R - 18, Math.max(L + 14, x(t)))}" y="${H - 6}" text-anchor="middle">${escapeHtml(short(t))}</text>`;
  }).join('');
  const lines = series.map(s => `<path d="${s.points.map((p, i) => (i ? 'L' : 'M') + x(p.t).toFixed(1) + ' ' + y(p.v).toFixed(1)).join('')}" fill="none" stroke="${s.color}" stroke-width="2" stroke-linejoin="round"/>`
    + s.points.map(p => `<circle cx="${x(p.t).toFixed(1)}" cy="${y(p.v).toFixed(1)}" r="4" fill="${s.color}" stroke="var(--tblr-bg-surface, #fff)" stroke-width="2"/>`).join('')).join('');

  const legend = (series.length > 1 ? series.map(s => `<span><span class="cal-swatch" style="background:${s.color}"></span>${escapeHtml(s.label)}</span>`) : [])
    .concat(tol ? `<span><span class="cal-swatch" style="height:0;border-top:2px dashed var(--tblr-secondary-color, #667382)"></span>Tolerance ±${calNum(tol)}${CAL_UNIT[unit]}</span>` : []);
  host.innerHTML = (legend.length ? `<div class="d-flex flex-wrap gap-3 small mb-2">${legend.join('')}</div>` : '')
    + `<div class="position-relative"><svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" role="img" aria-label="Variance of each calibration result over time; the same numbers are in the table below">${grid}${limits}${ticks}
        <line class="cal-cross" y1="${T}" y2="${H - B}" stroke="var(--tblr-secondary-color, #667382)" stroke-width="1" style="display:none"/>${lines}</svg><div class="cal-tip"></div></div>`
    + (!pick && all.length > CAL_MAX_SERIES ? `<div class="text-muted small">Showing the first ${CAL_MAX_SERIES} of ${all.length} dimensions. Pick one above to see the others.</div>` : '');

  const svg = host.querySelector('svg'), tip = host.querySelector('.cal-tip'), cross = host.querySelector('.cal-cross');
  svg.onpointermove = svg.onpointerdown = e => {
    const box = svg.getBoundingClientRect();
    const px = (e.clientX - box.left) / box.width * W;
    const t = ts.reduce((a, b) => Math.abs(x(b) - px) < Math.abs(x(a) - px) ? b : a);
    cross.setAttribute('x1', x(t)); cross.setAttribute('x2', x(t)); cross.style.display = '';
    tip.innerHTML = `<div class="fw-bold">${escapeHtml(new Date(t).toLocaleDateString())}</div>` + series.flatMap(s => s.points.filter(p => p.t === t).map(p =>
      `<div><span class="cal-swatch" style="background:${s.color}"></span>${escapeHtml(s.label)}: <b>${calVariance(p.v, unit)}</b>${p.ok === false ? ' <i class="ti ti-alert-triangle text-danger"></i> out of tolerance' : ''}</div>`)).join('');
    tip.style.display = 'block';
    const at = x(t) / W * box.width;
    tip.style.left = (at + tip.offsetWidth + 14 > box.width ? Math.max(0, at - tip.offsetWidth - 10) : at + 10) + 'px';
  };
  svg.onpointerleave = () => { tip.style.display = 'none'; cross.style.display = 'none'; };
}

window.addEventListener('resize', () => { if (calCurrent) renderCalibrationChart(); });
