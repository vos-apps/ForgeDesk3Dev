/**
 * Customizable dashboard: renders the signed-in user's widget layout on a
 * GridStack grid and handles edit mode (drag / resize / add / remove / save /
 * reset / admin "save as default").
 *
 * Server side: App\Dashboard\WidgetRegistry (catalog + permissions) and
 * Api\DashboardLayoutController (layout storage). Depends on the globals from
 * partials/auth-scripts: apiCall, hasPermission, window.sessionReady.
 */
(function () {
  'use strict';

  const REFRESH_TICK_MS = 30000;
  const COLUMNS = 12;
  const CELL_HEIGHT = 70;

  const esc = (value) => {
    const div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
  };

  // ---- Widget renderers, keyed by registry `type` -------------------------
  // Each takes the widget's body element, its catalog entry, the JSON from its
  // data endpoint, and its runtime item (for per-widget state such as a chart).
  const renderers = {
    stat(body, def, data) {
      // Several figures on one card (Total Cuts with more than one period picked).
      const multi = data && (data.figures || data.periods);
      if (multi && multi.length > 1) {
        // The caption shares the footer line so a two-line label still fits a two-row card.
        const note = data.figures && data.caption ? esc(data.caption) : '';
        const link = def.link ? `<a href="${esc(def.link)}" class="text-secondary">View details</a>` : '';
        body.innerHTML = `
          <div>
            <div class="dash-multistat">${multi.map((p) => `
              <div><div class="small text-secondary dash-multistat-label" title="${esc(p.caption)}">${esc(p.label)}</div>
              <div class="h2 mb-0">${p.total == null ? '-' : esc(Number(p.total).toLocaleString())}</div></div>`).join('')}
            </div>
            <div class="small text-secondary text-truncate">${[note, link].filter(Boolean).join(' · ')}</div>
          </div>`;
        return;
      }
      const raw = data ? data[def.field] : null;
      const value = typeof raw === 'number' ? raw.toLocaleString() : (raw ?? '-');
      const shown = typeof raw === 'number' ? value + (def.suffix || '') : value;
      body.innerHTML = `
        ${data && data.caption ? `<div class="small text-secondary">${esc(data.caption)}</div>` : ''}
        <div class="h1 mb-1">${esc(shown)}</div>
        ${def.link ? `<a href="${esc(def.link)}" class="small text-secondary">View details</a>` : ''}`;
    },

    list(body, def, data) {
      const items = (data && data.items) || [];
      if (!items.length) {
        body.innerHTML = '<div class="text-secondary small">Nothing to show.</div>';
        return;
      }
      body.innerHTML = `<div class="list-group list-group-flush overflow-auto h-100">${items.map((i) => `
        <a href="${esc(i.link || '#')}" class="list-group-item list-group-item-action d-flex align-items-center px-0">
          <div class="flex-fill text-truncate">
            <div class="fw-medium text-truncate">${esc(i.label)}</div>
            ${i.sub ? `<div class="small text-secondary text-truncate">${esc(i.sub)}</div>` : ''}
          </div>
          ${i.meta ? `<span class="badge ${esc(i.meta_class || 'bg-secondary-lt')} ms-2">${esc(i.meta)}</span>` : ''}
        </a>`).join('')}</div>`;
    },

    table(body, def, data) {
      const cols = (data && data.columns) || [];
      const rows = (data && data.rows) || [];
      if (!rows.length) {
        body.innerHTML = '<div class="text-secondary small">Nothing to show.</div>';
        return;
      }
      const cell = (c) => (c && typeof c === 'object'
        ? `<span class="badge ${esc(c.class || 'bg-secondary-lt')}">${esc(c.text)}</span>`
        : esc(c));
      const align = (c) => (c.align === 'end' ? ' class="text-end"' : '');
      const more = data.total > rows.length
        ? `<div class="small text-secondary pt-2">Showing ${rows.length} of ${data.total}</div>` : '';
      body.innerHTML = `
        <div class="table-responsive h-100">
          <table class="table table-sm table-vcenter table-hover mb-0 dash-table">
            <thead><tr>${cols.map((c) => `<th${align(c)}>${esc(c.label)}</th>`).join('')}</tr></thead>
            <tbody>${rows.map((r) => `
              <tr data-href="${esc(r.link || '')}">${cols.map((c) => `<td${align(c)}>${cell(r.cells[c.key])}</td>`).join('')}</tr>`).join('')}
            </tbody>
          </table>${more}
        </div>`;
      body.querySelectorAll('tr[data-href]').forEach((tr) => {
        if (tr.dataset.href) tr.addEventListener('click', () => { if (!state.editing) window.location.href = tr.dataset.href; });
      });
    },

    weekgrid(body, def, data) {
      const days = (data && data.days) || [];
      const users = (data && data.users) || [];
      if (!users.length) {
        body.innerHTML = '<div class="text-secondary small">Nothing to show.</div>';
        return;
      }
      const keys = days.map((d) => d.key), n = keys.length;
      // Quarter-day slots (2h of an 8h day), as on the Work Queue schedule
      const abs = (k, q) => Math.round(Date.UTC(+k.slice(0, 4), +k.slice(5, 7) - 1, +k.slice(8, 10)) / 86400000) * 4 + q;
      const colFrom = (k) => { for (let i = 0; i < n; i++) if (keys[i] >= k) return i; return n; };
      const colTo = (k) => { for (let i = n - 1; i >= 0; i--) if (keys[i] <= k) return i; return -1; };
      // Same job, same colour, on every row
      const palette = ['blue', 'azure', 'indigo', 'purple', 'pink', 'orange', 'teal', 'cyan', 'lime'];
      const colour = (text) => {
        let h = 0;
        for (const ch of text) h = (h * 31 + ch.charCodeAt(0)) >>> 0;
        return palette[h % palette.length];
      };
      const cols = `grid-template-columns: 7rem repeat(${n}, minmax(0, 1fr))`;
      const head = `<div class="dash-wk-head" style="${cols}"><div></div>${days.map((d) =>
        `<div class="${d.today ? 'today' : ''}">${esc(d.label)}</div>`).join('')}</div>`;

      const rows = users.map((u) => {
        const placed = (u.bars || []).map((b) => ({ ...b, a: colFrom(b.start < keys[0] ? keys[0] : b.start), z: colTo(b.end > keys[n - 1] ? keys[n - 1] : b.end) }))
          .filter((b) => b.a < n && b.z >= 0 && b.a <= b.z);
        placed.forEach((b) => {
          b.qs = keys[b.a] === b.start ? abs(b.start, b.sq) : abs(keys[b.a], 0);
          b.qe = keys[b.z] === b.end ? abs(b.end, b.eq) : abs(keys[b.z], 3);
        });
        // Back-to-back jobs on one day share a lane, in the order they run
        placed.sort((x, y) => x.qs - y.qs || y.qe - x.qe);
        const laneEnds = [];
        placed.forEach((b) => {
          let l = laneEnds.findIndex((end) => end < b.qs);
          if (l < 0) l = laneEnds.push(-Infinity) - 1;
          laneEnds[l] = b.qe; b.lane = l + 1;
        });
        const lanes = Math.max(1, laneEnds.length);
        const cells = [];
        for (let l = 1; l <= lanes; l++) days.forEach((d, i) => cells.push(
          `<div class="dash-wk-c${d.today ? ' today' : ''}" style="grid-row:${l};grid-column:${i + 2}"></div>`));
        const barHtml = placed.map((b) => {
          const span = b.z - b.a + 1;
          const inL = keys[b.a] === b.start ? b.sq / 4 / span * 100 : 0;
          const inR = keys[b.z] === b.end ? (3 - b.eq) / 4 / span * 100 : 0;
          const cls = b.kind === 'note' ? 'yellow' : (b.kind === 'assist' ? 'green' : colour(b.text));
          return `<div class="dash-wk-bar bg-${cls}-lt" style="grid-row:${b.lane};grid-column:${b.a + 2} / ${b.z + 3};margin-left:calc(${inL}% + 2px);margin-right:calc(${inR}% + 2px)" title="${esc(b.text)}">${esc(b.text)}</div>`;
        }).join('');
        const busy = placed.length > 0;
        return `<div class="dash-wk-row" style="${cols}"><div class="dash-wk-u${busy ? '' : ' text-secondary'}" style="grid-row:1 / span ${lanes}">${esc(u.name)}</div>${cells.join('')}${barHtml}</div>`;
      }).join('');

      body.innerHTML = `<div class="dash-wk h-100 overflow-auto">${head}${rows}</div>`;
      body.querySelector('.dash-wk').addEventListener('click', () => { if (!state.editing && data.link) window.location.href = data.link; });
    },

    chart(body, def, data, item) {
      const build = chartBuilders[def.chart];
      if (!build || typeof Chart === 'undefined') {
        body.innerHTML = '<div class="text-danger small">Chart unavailable.</div>';
        return;
      }
      const config = build(data);
      if (!config) {
        if (item.chart) { item.chart.destroy(); item.chart = null; }
        body.innerHTML = '<div class="text-secondary small">No data yet.</div>';
        return;
      }
      if (item.chart) item.chart.destroy();
      body.innerHTML = '<div class="dash-chart"><canvas></canvas></div>';
      Chart.defaults.color = getComputedStyle(document.body).color;
      Chart.defaults.borderColor = 'rgba(128,128,128,0.2)';
      item.chart = new Chart(body.querySelector('canvas'), config);
    },
  };

  // Tabler palette, matching fabrication/quality.blade.php.
  const BLUE = 'rgba(32,107,196,0.5)';
  const RED = '#d63939';
  const GREEN = '#2fb344';
  const baseOptions = { responsive: true, maintainAspectRatio: false };

  const chartBuilders = {
    incident_rate(data) {
      const rows = (data && data.data) || [];
      if (!rows.length) return null;
      const labels = rows.map((r) => r.month_label);
      return {
        type: 'bar',
        data: {
          labels,
          datasets: [
            { type: 'bar', label: 'Joints completed', data: rows.map((r) => r.joint_count), backgroundColor: BLUE, yAxisID: 'y', order: 2 },
            { type: 'line', label: 'Incident rate (%)', data: rows.map((r) => r.incident_rate), borderColor: RED, backgroundColor: RED, tension: 0.3, yAxisID: 'y1', order: 1 },
            { type: 'line', label: 'Goal (1.5%)', data: rows.map(() => 1.5), borderColor: GREEN, borderDash: [6, 4], pointRadius: 0, yAxisID: 'y1', order: 0 },
          ],
        },
        options: {
          ...baseOptions,
          scales: {
            y: { beginAtZero: true, ticks: { precision: 0 } },
            y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } },
          },
        },
      };
    },

    problem_types(data) {
      const rows = (data && data.data) || [];
      if (!rows.length) return null;
      return {
        type: 'bar',
        data: { labels: rows.map((r) => r.problem_type), datasets: [{ label: 'Cases', data: rows.map((r) => r.count), backgroundColor: BLUE }] },
        options: { ...baseOptions, indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } },
      };
    },

    weekly_trend(data) {
      const rows = (data && data.data) || [];
      if (!rows.length) return null;
      return {
        type: 'bar',
        data: {
          labels: rows.map((r) => r.week),
          datasets: [
            { type: 'bar', label: 'Cases', data: rows.map((r) => r.case_count), backgroundColor: BLUE },
            { type: 'line', label: 'Trend', data: rows.map((r) => r.trend_value), borderColor: RED, tension: 0, pointRadius: 0 },
          ],
        },
        options: { ...baseOptions, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
      };
    },

    shipments_weekly(data) {
      const rows = (data && data.data) || [];
      if (!rows.length) return null;
      return {
        type: 'bar',
        data: {
          labels: rows.map((r) => r.week),
          datasets: [
            { label: 'Shipped', data: rows.map((r) => r.shipped), backgroundColor: BLUE, stack: 's' },
            { label: 'Delivered with issues', data: rows.map((r) => r.with_issues), backgroundColor: RED, stack: 's' },
          ],
        },
        options: { ...baseOptions, scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } } },
      };
    },

    shipments_inspections(data) {
      const rows = (data && data.data) || [];
      if (!rows.length) return null;
      return {
        type: 'bar',
        data: {
          labels: rows.map((r) => r.month_label),
          datasets: [
            { label: 'Pass', data: rows.map((r) => r.pass), backgroundColor: GREEN, stack: 's' },
            { label: 'Pass with issues', data: rows.map((r) => r.pass_with_issues), backgroundColor: '#f59f00', stack: 's' },
            { label: 'Fail', data: rows.map((r) => r.fail), backgroundColor: RED, stack: 's' },
          ],
        },
        options: { ...baseOptions, scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } } },
      };
    },

    stage_wip(data) {
      const rows = (data && data.data) || [];
      if (!rows.length) return null;
      return {
        type: 'bar',
        data: { labels: rows.map((r) => r.name), datasets: [{ label: 'Open stages', data: rows.map((r) => r.count), backgroundColor: BLUE }] },
        options: { ...baseOptions, indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } },
      };
    },
  };

  const state = {
    grid: null,
    catalog: {},          // key -> catalog entry
    items: new Map(),     // widget instance id -> {def, settings, loadedAt, bodyEl}
    savedLayout: null,    // last layout confirmed saved by the server
    dirty: false,         // edits not yet saved
    inflight: null,       // the save currently in flight
    saveTimer: null,
    suppress: 0,          // >0 while the grid is being rebuilt (never autosave those events)
    source: 'built-in',
    editing: false,
  };

  const $ = (id) => document.getElementById(id);

  // ---- Data loading -------------------------------------------------------
  const inflight = new Map(); // endpoint -> Promise<json>, shared by widgets in one round

  // Per-widget settings travel as query params (arrays as key[]); only keys the schema declares.
  function settingsQuery(def, settings) {
    const params = new URLSearchParams();
    (def.settings_schema || []).forEach((f) => {
      const v = settings ? settings[f.key] : undefined;
      if (v === undefined || v === null) return;
      if (Array.isArray(v)) v.forEach((x) => params.append(`${f.key}[]`, x));
      else params.set(f.key, v === true ? '1' : v === false ? '0' : v);
    });
    const qs = params.toString();
    return qs ? `?${qs}` : '';
  }

  function fetchEndpoint(url) {
    if (!inflight.has(url)) {
      const p = apiCall(url)
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`HTTP ${r.status}`))))
        .finally(() => setTimeout(() => inflight.delete(url), 0));
      inflight.set(url, p);
    }
    return inflight.get(url);
  }

  async function loadWidget(id) {
    const item = state.items.get(id);
    if (!item) return;
    const { def, bodyEl } = item;
    try {
      const data = await fetchEndpoint(def.endpoint + settingsQuery(def, item.settings));
      (renderers[def.type] || renderers.stat)(bodyEl, def, data, item);
      fitHeight(id);
      item.loadedAt = Date.now();
    } catch (e) {
      bodyEl.innerHTML = '<div class="text-danger small">Could not load this widget.</div>';
    }
  }

  // Widgets with the `auto_height` setting on take as many grid rows as their content needs (the
  // grid only sizes in whole rows). Turning it off restores the widget's usual minimum height.
  function fitHeight(id) {
    const item = state.items.get(id);
    const node = state.grid.engine.nodes.find((n) => n.id === id);
    if (!item || !node) return;
    // A card with more figures than fit across it grows (never shrinks) rather than cutting them off.
    const overflowing = !!item.bodyEl.querySelector('.dash-multistat')
      && item.bodyEl.firstElementChild.getBoundingClientRect().bottom
        > node.el.querySelector('.grid-stack-item-content').getBoundingClientRect().bottom + 1;
    if (!overflowing && !(item.def.settings_schema || []).some((f) => f.key === 'auto_height')) return;
    const minH = item.def.min_size ? item.def.min_size.h : 1;
    if (!overflowing && !(item.settings && item.settings.auto_height)) {
      if (node.minH !== minH) state.grid.update(node.el, { minH, h: Math.max(node.h, minH) });
      return;
    }
    // Measure the content itself: its wrapper (and the card) stretch to whatever height they have now.
    const root = item.bodyEl.firstElementChild;
    if (!root) return;
    const scroller = root.matches('.dash-wk, .table-responsive');
    const parts = scroller ? [...root.children] : [root];
    const scrollbar = scroller ? root.offsetHeight - root.clientHeight : 0; // a wide table scrolls sideways
    const content = parts.reduce((sum, el) => sum + el.offsetHeight, scrollbar);
    if (!content) return; // not visible, nothing to measure
    const box = node.el.querySelector('.grid-stack-item-content');
    const cardBody = item.bodyEl.parentElement;
    const pad = getComputedStyle(cardBody);
    const header = cardBody.firstElementChild;
    const chrome = box.offsetTop * 2 // gap between the grid cell and the card
      + (box.firstElementChild.offsetHeight - box.firstElementChild.clientHeight) // card border
      + parseFloat(pad.paddingTop) + parseFloat(pad.paddingBottom)
      + header.offsetHeight + parseFloat(getComputedStyle(header).marginBottom);
    // 30 is the tallest widget the server accepts; anything longer scrolls.
    const h = Math.min(30, Math.max(2, Math.ceil((chrome + content) / CELL_HEIGHT)));
    if (overflowing) {
      if (h > node.h) state.grid.update(node.el, { h });
      return;
    }
    if (node.h !== h || node.minH !== 2) state.grid.update(node.el, { minH: 2, h });
  }

  function refreshDue(force) {
    if (document.hidden && !force) return;
    state.items.forEach((item, id) => {
      const age = (Date.now() - (item.loadedAt || 0)) / 1000;
      if (force || age >= (item.def.refresh_seconds || 120)) loadWidget(id);
    });
  }

  // ---- Grid ---------------------------------------------------------------
  function widgetHtml(def) {
    return `
      <div class="card h-100 dash-widget dash-widget-${esc(def.type)}">
        <div class="card-body d-flex flex-column">
          <div class="d-flex align-items-start mb-2">
            <div class="subheader flex-fill ${def.type === 'stat' ? 'dash-title-wrap' : 'text-truncate'}" title="${esc(def.title)}"><i class="ti ${esc(def.icon)} me-1"></i>${esc(def.title)}</div>
            ${(def.settings_schema || []).length ? '<button type="button" class="btn btn-sm btn-icon btn-ghost-secondary dash-settings me-1" aria-label="Widget settings" title="Widget settings"><i class="ti ti-settings"></i></button>' : ''}
            <button type="button" class="btn-close dash-remove" aria-label="Remove widget"></button>
          </div>
          <div class="dash-widget-body flex-fill"><div class="text-secondary small">Loading…</div></div>
        </div>
      </div>`;
  }

  function addToGrid(entry) {
    const def = state.catalog[entry.key];
    if (!def) return;
    const el = state.grid.addWidget({
      id: entry.id,
      x: entry.x, y: entry.y, w: entry.w, h: entry.h,
      minW: def.min_size ? def.min_size.w : 1,
      minH: def.min_size ? def.min_size.h : 1,
      content: widgetHtml(def),
    });
    const bodyEl = el.querySelector('.dash-widget-body');
    el.querySelector('.dash-remove').addEventListener('click', () => removeWidget(entry.id));
    const gear = el.querySelector('.dash-settings');
    if (gear) gear.addEventListener('click', () => openSettings(entry.id));
    state.items.set(entry.id, { def, settings: entry.settings || {}, loadedAt: 0, bodyEl });
    loadWidget(entry.id);
  }

  function destroyItem(id) {
    const item = state.items.get(id);
    if (item && item.chart) item.chart.destroy();
    state.items.delete(id);
  }

  function removeWidget(id) {
    const node = state.grid.engine.nodes.find((n) => n.id === id);
    if (node) state.grid.removeWidget(node.el);
    destroyItem(id);
    updateEmptyState();
    scheduleSave();
  }

  function renderLayout(layout) {
    state.suppress++;
    try {
      state.grid.removeAll();
      [...state.items.keys()].forEach(destroyItem);
      // Batch so GridStack doesn't re-flow on every add.
      state.grid.batchUpdate();
      (layout.widgets || []).forEach(addToGrid);
      state.grid.commit();
    } finally {
      state.suppress--;
    }
    updateEmptyState();
  }

  function updateEmptyState() {
    $('dashboardEmpty').classList.toggle('d-none', state.items.size > 0);
  }

  function currentLayout() {
    // Read nodes directly: grid.save() omits values equal to GridStack's
    // defaults (x:0, y:0, ...), but the server requires all four.
    const nodes = state.grid.engine.nodes;
    return {
      widgets: nodes
        .filter((p) => state.items.has(p.id))
        .sort((a, b) => (a.y - b.y) || (a.x - b.x))
        .map((p) => ({
          id: p.id,
          key: state.items.get(p.id).def.key,
          x: p.x ?? 0, y: p.y ?? 0, w: p.w ?? 1, h: p.h ?? 1,
          settings: state.items.get(p.id).settings || {},
        })),
    };
  }

  // ---- Edit mode ----------------------------------------------------------
  function setEditing(on) {
    state.editing = on;
    state.grid.setStatic(!on);
    $('dashboardGrid').classList.toggle('dash-editing', on);
    $('dashViewButtons').classList.toggle('d-none', on);
    $('dashEditButtons').classList.toggle('d-none', !on);
    $('dashSaveDefault').classList.toggle('d-none', !hasPermission('settings.edit'));
    if (on) setSaveStatus('idle');
  }

  async function sendLayout(url, method, body) {
    const res = await apiCall(url, { method, body: body ? JSON.stringify(body) : undefined });
    if (!res.ok) {
      const err = await res.json().catch(() => ({}));
      throw new Error(err.message || `Request failed (${res.status})`);
    }
    return res.json();
  }

  function notify(message, ok = true) {
    if (typeof fabToast === 'function') fabToast(message, ok ? 'success' : 'error');
    else if (!ok) alert(message);
  }

  // ---- Autosave -----------------------------------------------------------
  // Every change made in edit mode (drag, resize, add, remove, widget settings) is saved shortly
  // after, so there is no Save button. Saves are serialized; "Done" waits for any pending one.
  const SAVE_DELAY_MS = 700;

  function setSaveStatus(kind, detail) {
    const el = $('dashSaveStatus');
    const text = { idle: 'Changes save automatically', saving: 'Saving…', saved: 'All changes saved', error: 'Could not save. Click to retry' }[kind];
    el.textContent = text;
    el.title = kind === 'error' && detail ? detail : '';
    el.classList.toggle('text-danger', kind === 'error');
    el.classList.toggle('text-success', kind === 'saved');
    el.classList.toggle('text-secondary', kind !== 'error' && kind !== 'saved');
    el.style.cursor = kind === 'error' ? 'pointer' : '';
    el.dataset.state = kind;
  }

  function scheduleSave() {
    if (!state.editing || state.suppress || !state.grid) return;
    // A narrow window collapses the grid to one column; never save that arrangement over the real layout.
    if (state.grid.getColumn() !== COLUMNS) return;
    state.dirty = true;
    setSaveStatus('saving');
    clearTimeout(state.saveTimer);
    state.saveTimer = setTimeout(() => { flushSave(); }, SAVE_DELAY_MS);
  }

  // Resolves true once everything is saved, false if a save failed (the edits stay marked unsaved).
  async function flushSave() {
    clearTimeout(state.saveTimer);
    while (state.dirty || state.inflight) {
      if (state.inflight) {
        try { await state.inflight; } catch (e) { return false; }
        continue;
      }
      state.dirty = false;
      setSaveStatus('saving');
      state.inflight = sendLayout('/dashboard/layout', 'PUT', currentLayout())
        .then((result) => {
          state.savedLayout = result.layout;
          state.source = result.source;
          setSaveStatus(state.dirty ? 'saving' : 'saved');
        })
        .catch((e) => { state.dirty = true; setSaveStatus('error', e.message); throw e; })
        .finally(() => { state.inflight = null; });
      try { await state.inflight; } catch (e) { return false; }
    }
    return true;
  }

  async function done() {
    const ok = await flushSave();
    if (!ok) { notify('Your latest changes could not be saved. Try again.', false); return; }
    setEditing(false);
  }

  // Leaving the page mid-edit: send the pending layout with keepalive so it survives the unload.
  function saveOnLeave() {
    if (!state.editing || !state.dirty || state.grid.getColumn() !== COLUMNS) return;
    apiCall('/dashboard/layout', { method: 'PUT', body: JSON.stringify(currentLayout()), keepalive: true }).catch(() => {});
  }

  async function reset() {
    if (!confirm('Reset your dashboard to the default layout?')) return;
    try {
      clearTimeout(state.saveTimer);
      state.dirty = false;
      const result = await sendLayout('/dashboard/layout', 'DELETE');
      state.savedLayout = result.layout;
      state.source = result.source;
      renderLayout(result.layout);
      setEditing(false);
      notify('Dashboard reset');
    } catch (e) { notify(e.message, false); }
  }

  async function saveAsDefault() {
    if (!confirm('Make this layout the default for everyone who has not customized their own dashboard?')) return;
    try {
      await sendLayout('/dashboard/default-layout', 'PUT', currentLayout());
      notify('Saved as the default layout');
    } catch (e) { notify(e.message, false); }
  }

  // ---- Per-widget settings editor ----------------------------------------
  let settingsTarget = null;

  function fieldValue(item, f) {
    const saved = item.settings ? item.settings[f.key] : undefined;
    return saved !== undefined ? saved : f.default;
  }

  function renderSettingsForm(item) {
    return (item.def.settings_schema || []).map((f) => {
      const val = fieldValue(item, f);
      const attrs = `data-field="${esc(f.key)}"${f.show_if ? ` data-show-if='${esc(JSON.stringify(f.show_if))}'` : ''}`;
      if (f.type === 'select') {
        return `<div class="mb-3" ${attrs}><label class="form-label">${esc(f.label)}</label>
          <select class="form-select" name="${esc(f.key)}">${Object.entries(f.options).map(([k, label]) =>
            `<option value="${esc(k)}" ${String(k) === String(val) ? 'selected' : ''}>${esc(label)}</option>`).join('')}</select></div>`;
      }
      if (f.type === 'multiselect') {
        const picked = (Array.isArray(val) ? val : []).map(String);
        return `<div class="mb-3" ${attrs}><label class="form-label">${esc(f.label)}</label>
          <div class="form-selectgroup form-selectgroup-boxes d-flex flex-column">${Object.entries(f.options).map(([k, label]) =>
            `<label class="form-selectgroup-item flex-fill"><input type="checkbox" name="${esc(f.key)}" value="${esc(k)}" class="form-selectgroup-input" ${picked.includes(String(k)) ? 'checked' : ''}>
              <span class="form-selectgroup-label d-flex align-items-center py-1"><span class="me-2"><span class="form-selectgroup-check"></span></span>${esc(label)}</span></label>`).join('')}</div></div>`;
      }
      return `<div class="mb-3" ${attrs}><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="${esc(f.key)}" ${val ? 'checked' : ''}>
        <span class="form-check-label">${esc(f.label)}</span></label></div>`;
    }).join('');
  }

  // Hide fields whose show_if condition (another field's value) is not met.
  function applyShowIf(form) {
    form.querySelectorAll('[data-show-if]').forEach((el) => {
      const cond = JSON.parse(el.dataset.showIf);
      const ok = Object.entries(cond).every(([k, v]) => {
        const input = form.querySelector(`[name="${k}"]`);
        return input && String(input.value) === String(v);
      });
      el.classList.toggle('d-none', !ok);
    });
  }

  function openSettings(id) {
    const item = state.items.get(id);
    if (!item) return;
    settingsTarget = id;
    $('dashSettingsTitle').textContent = `${item.def.title} settings`;
    const body = $('dashSettingsBody');
    body.innerHTML = renderSettingsForm(item);
    applyShowIf(body);
    bootstrap.Modal.getOrCreateInstance($('dashSettingsModal')).show();
  }

  function applySettings() {
    const item = state.items.get(settingsTarget);
    if (!item) return;
    const body = $('dashSettingsBody');
    const values = {};
    (item.def.settings_schema || []).forEach((f) => {
      if (f.type === 'multiselect') {
        values[f.key] = [...body.querySelectorAll(`input[name="${f.key}"]:checked`)].map((i) => i.value);
      } else if (f.type === 'toggle') {
        values[f.key] = body.querySelector(`input[name="${f.key}"]`).checked;
      } else {
        values[f.key] = body.querySelector(`[name="${f.key}"]`).value;
      }
    });
    item.settings = values;
    item.loadedAt = 0;
    scheduleSave();
    bootstrap.Modal.getOrCreateInstance($('dashSettingsModal')).hide();
    loadWidget(settingsTarget);
  }

  // ---- Add-widget panel ---------------------------------------------------
  function uniqueId(key) {
    let id = key;
    for (let n = 2; state.items.has(id); n++) id = `${key}-${n}`;
    return id;
  }

  function addWidgetFromCatalog(key) {
    const def = state.catalog[key];
    addToGrid({ id: uniqueId(key), key, x: 0, y: 0, w: def.default_size.w, h: def.default_size.h, settings: {} });
    updateEmptyState();
    scheduleSave();
  }

  function renderCatalog() {
    const term = ($('dashCatalogSearch').value || '').toLowerCase();
    const groups = {};
    Object.values(state.catalog)
      .filter((d) => !term || `${d.title} ${d.description} ${d.category}`.toLowerCase().includes(term))
      .forEach((d) => { (groups[d.category] = groups[d.category] || []).push(d); });

    const html = Object.keys(groups).sort().map((cat) => `
      <div class="subheader mt-3 mb-2">${esc(cat)}</div>
      ${groups[cat].map((d) => `
        <div class="d-flex align-items-center border rounded p-2 mb-2">
          <i class="ti ${esc(d.icon)} fs-2 me-3 text-secondary"></i>
          <div class="flex-fill">
            <div class="fw-medium">${esc(d.title)}</div>
            <div class="small text-secondary">${esc(d.description)}</div>
          </div>
          <button type="button" class="btn btn-sm btn-primary ms-2" data-add-widget="${esc(d.key)}">Add</button>
        </div>`).join('')}`).join('');
    $('dashCatalogList').innerHTML = html || '<div class="text-secondary">No matching widgets.</div>';
  }

  // ---- Boot ---------------------------------------------------------------
  async function init() {
    const [widgetsRes, layoutRes] = await Promise.all([apiCall('/dashboard/widgets'), apiCall('/dashboard/layout')]);
    if (!widgetsRes.ok || !layoutRes.ok) {
      $('dashboardEmpty').classList.remove('d-none');
      return;
    }
    (await widgetsRes.json()).widgets.forEach((d) => { state.catalog[d.key] = d; });
    const { layout, source } = await layoutRes.json();
    state.savedLayout = layout;
    state.source = source;

    // GridStack 12 renders `content` as plain text by default. Ours is markup
    // built by widgetHtml(), which escapes every interpolated registry value.
    GridStack.renderCB = (el, w) => { if (w && w.content) el.innerHTML = w.content; };

    state.grid = GridStack.init({
      column: COLUMNS,
      cellHeight: CELL_HEIGHT,
      margin: 8,
      float: false,
      staticGrid: true,
      animate: true,
      columnOpts: { breakpoints: [{ w: 768, c: 1 }] },
    }, $('dashboardGrid'));

    renderLayout(layout);
    state.grid.on('change', scheduleSave); // drag / resize (and the re-flow they cause)
    // A manual resize may change the width; an auto-height widget then snaps back to its fitted height.
    state.grid.on('resizestop', (e, el) => setTimeout(() => { if (el.gridstackNode) fitHeight(el.gridstackNode.id); }, 0));

    $('dashCustomize').addEventListener('click', () => setEditing(true));
    $('dashDone').addEventListener('click', done);
    $('dashSaveStatus').addEventListener('click', () => { if ($('dashSaveStatus').dataset.state === 'error') flushSave(); });
    window.addEventListener('pagehide', saveOnLeave);
    document.addEventListener('visibilitychange', () => { if (document.hidden && state.dirty) flushSave(); });
    $('dashSettingsApply').addEventListener('click', applySettings);
    $('dashSettingsBody').addEventListener('change', () => applyShowIf($('dashSettingsBody')));
    $('dashReset').addEventListener('click', reset);
    $('dashSaveDefault').addEventListener('click', saveAsDefault);
    $('dashCatalogSearch').addEventListener('input', renderCatalog);
    $('dashCatalogList').addEventListener('click', (e) => {
      const btn = e.target.closest('[data-add-widget]');
      if (btn) addWidgetFromCatalog(btn.dataset.addWidget);
    });
    $('dashAddWidget').addEventListener('click', () => {
      renderCatalog();
      bootstrap.Offcanvas.getOrCreateInstance($('dashCatalogPanel')).show();
    });

    setInterval(() => refreshDue(false), REFRESH_TICK_MS);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshDue(false); });
  }

  window.sessionReady.then(() => {
    if (typeof currentUser === 'undefined' || !currentUser) return;
    init();
  });
})();
