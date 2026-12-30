  // ==================== Shared admin table helper (search / filters / sort / count) ====================
  // Each table registers columns (th order; `sort` is the value accessor), a `text` accessor for search and
  // optional dropdown `filters`. hwtApply() filters + sorts the data inside the table's existing render
  // function, and hwtMount() builds the toolbar. Sort and filters are remembered per table in localStorage.
  const HWT = {};
  const hwtStore = {
    get(k) { try { return JSON.parse(localStorage.getItem('hwt:' + k) || 'null'); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem('hwt:' + k, JSON.stringify(v)); } catch (e) { /* storage unavailable */ } },
  };

  function hwtDefine(key, cfg) {
    const saved = hwtStore.get(key) || {};
    HWT[key] = Object.assign({ filters: [] }, cfg, { state: { q: '', sort: saved.sort ?? null, dir: saved.dir ?? 1, f: saved.f || {} } });
  }

  function hwtSave(key) { const s = HWT[key].state; hwtStore.set(key, { sort: s.sort, dir: s.dir, f: s.f }); }

  function hwtMount(key) {
    const t = HWT[key];
    const tbody = document.getElementById(t.tbody);
    const wrap = tbody.closest('.table-responsive');
    const table = tbody.closest('table');
    t.wrap = wrap;
    wrap.classList.add('hwt-scroll');
    table.classList.add('table-sm');

    const bar = document.createElement('div');
    bar.className = 'd-flex flex-wrap gap-2 align-items-center px-3 py-2 border-bottom hwt-bar';
    bar.innerHTML = `
      <div class="input-icon" style="width:230px"><span class="input-icon-addon"><i class="ti ti-search"></i></span>
        <input type="search" class="form-control form-control-sm hwt-q" placeholder="${esc(t.placeholder || 'Search…')}" autocomplete="off"></div>
      ${t.filters.map(f => `<select class="form-select form-select-sm w-auto hwt-f" data-f="${f.id}" title="${esc(f.label)}"></select>`).join('')}
      <button type="button" class="btn btn-sm btn-link hwt-clear" style="display:none">Clear filters</button>
      <span class="ms-auto text-muted small hwt-count"></span>`;
    wrap.parentNode.insertBefore(bar, wrap);
    t.bar = bar;

    let timer;
    bar.querySelector('.hwt-q').addEventListener('input', e => {
      clearTimeout(timer);
      timer = setTimeout(() => { t.state.q = e.target.value; t.render(); }, 150);
    });
    bar.querySelectorAll('.hwt-f').forEach(sel => sel.addEventListener('change', () => {
      t.state.f[sel.dataset.f] = sel.value; hwtSave(key); t.render();
    }));
    bar.querySelector('.hwt-clear').addEventListener('click', () => {
      t.state.q = ''; t.state.f = {}; bar.querySelector('.hwt-q').value = ''; hwtSave(key); t.render();
    });

    table.querySelectorAll('thead th').forEach((th, idx) => {
      const col = t.cols[idx];
      if (!col || !col.sort) return;
      th.classList.add('hwt-sortable');
      th.dataset.col = idx;
      th.addEventListener('click', () => {
        if (t.state.sort === idx) t.state.dir = -t.state.dir; else { t.state.sort = idx; t.state.dir = 1; }
        hwtSave(key); t.render();
      });
    });
  }

  function hwtApply(key, data) {
    const t = HWT[key];
    if (!t || !t.bar) return data;
    const st = t.state, q = st.q.trim();

    // Dropdown options follow the data; only rewrite when they change so an open select isn't disturbed.
    t.filters.forEach(f => {
      const sel = t.bar.querySelector(`[data-f="${f.id}"]`);
      const opts = f.options(data);
      const sig = JSON.stringify(opts);
      if (sel.dataset.sig !== sig) {
        sel.dataset.sig = sig;
        sel.innerHTML = `<option value="">${esc(f.label)}</option>` + opts.map(([v, l]) => `<option value="${esc(v)}">${esc(l)}</option>`).join('');
      }
      if (st.f[f.id] && !opts.some(o => o[0] === st.f[f.id])) st.f[f.id] = '';
      sel.value = st.f[f.id] || '';
    });

    let list = data.filter(r => fdSearch.match(q, t.text(r))
      && t.filters.every(f => !st.f[f.id] || f.test(r, st.f[f.id])));

    if (st.sort !== null && t.cols[st.sort]?.sort) {
      const get = t.cols[st.sort].sort;
      list = list.slice().sort((a, b) => {
        const x = get(a), y = get(b);
        const r = (typeof x === 'number' && typeof y === 'number') ? x - y : String(x ?? '').localeCompare(String(y ?? ''), undefined, { numeric: true, sensitivity: 'base' });
        return r * st.dir;
      });
    }

    const filtered = q || t.filters.some(f => st.f[f.id]);
    t.bar.querySelector('.hwt-clear').style.display = filtered ? '' : 'none';
    t.bar.querySelector('.hwt-count').textContent = filtered ? `${list.length} of ${data.length}` : `${data.length} total`;
    t.wrap.querySelectorAll('thead th.hwt-sortable').forEach(th => {
      const on = +th.dataset.col === st.sort;
      th.querySelector('.hwt-arrow')?.remove();
      if (on) th.insertAdjacentHTML('beforeend', `<i class="ti ti-arrow-${st.dir > 0 ? 'up' : 'down'} ms-1 hwt-arrow"></i>`);
      th.setAttribute('aria-sort', on ? (st.dir > 0 ? 'ascending' : 'descending') : 'none');
    });

    return list;
  }

  const hwtActiveFilter = { id: 'status', label: 'Any status', options: () => [['active', 'Active'], ['inactive', 'Inactive']], test: (r, v) => (v === 'active') === !!r.active };
  const hwtDistinct = fn => data => [...new Set(data.map(fn).filter(Boolean))].sort((a, b) => a.localeCompare(b)).map(x => [x, x]);

  function hwtDefineAll() {
    const catName = i => (hwFindCategory(i.category_id)?.name || '') + (i.subcategory_id ? ' - ' + (hwFindSubcategory(i.subcategory_id)?.name || '') : '');
    hwtDefine('cat', { tbody: 'hwlib-cat-tbody', placeholder: 'Search categories…', render: hwCatRender,
      text: c => [c.name, c.description, ...(c.subcategories || []).map(s => s.name)].join(' '),
      cols: [{ sort: c => c.name }, { sort: c => (c.subcategories || []).length }, { sort: c => (c.variables || []).length }, { sort: c => (c.items || []).length }] });
    hwtDefine('var', { tbody: 'hwlib-var-tbody', placeholder: 'Search code, label or group…', render: hwVarRender,
      text: v => [v.code, v.label, v.group_name, v.var_type].join(' '),
      cols: [{ sort: v => v.code }, { sort: v => v.label }, { sort: v => v.group_name }, { sort: v => v.var_type }, null],
      filters: [
        { id: 'group', label: 'Any group', options: hwtDistinct(v => v.group_name), test: (v, x) => v.group_name === x },
        { id: 'type', label: 'Any type', options: hwtDistinct(v => v.var_type), test: (v, x) => v.var_type === x },
        { id: 'calc', label: 'Entered or calculated', options: () => [['calc', 'Calculated'], ['manual', 'Entered']], test: (v, x) => (x === 'calc') === !!v.is_calculated },
      ] });
    hwtDefine('func', { tbody: 'hwlib-func-tbody', placeholder: 'Search code, label or group…', render: hwFuncRender,
      text: f => [f.code, f.label, f.group_name].join(' '),
      cols: [{ sort: f => f.code }, { sort: f => f.label }, { sort: f => f.group_name || '' }, { sort: f => (f.active ? 0 : 1) }],
      filters: [{ id: 'group', label: 'Any group', options: hwtDistinct(f => f.group_name), test: (f, x) => f.group_name === x }, hwtActiveFilter] });
    hwtDefine('item', { tbody: 'hwlib-item-tbody', placeholder: 'Search name, PN, manufacturer or backer…', render: hwItemRender,
      text: i => [i.name, i.pn, i.manufacturer, catName(i), ...hwWsBackerPns(i.backers)].join(' '),
      cols: [{ sort: i => i.name }, { sort: catName }, { sort: i => hwWsBackerPns(i.backers).join(', ') }],
      filters: [
        { id: 'backers', label: 'Any backers', test: (i, x) => x === 'none' ? !(i.backers || []).length : x === 'has' ? !!(i.backers || []).length
            : x === 'gaps' ? hwWsGaps(i.backers).length > 0 : (i.backers || []).some(r => hwWsMakerOf(r) === x),
          options: () => [['has', 'Has backers'], ['none', 'No backers'], ...HW_MAKERS.map(m => [m, `Has ${m} backers`]), ['gaps', 'Missing a duty']] },
        { id: 'mfr', label: 'Any manufacturer', options: hwtDistinct(i => i.manufacturer), test: (i, x) => i.manufacturer === x }, hwtActiveFilter] });
    hwtDefine('backer', { tbody: 'hwlib-backer-tbody', placeholder: 'Search PN, description or fastener…', render: hwBackerRender,
      text: b => [b.pn, b.manufacturer, b.description, ...(b.fasteners || []).map(f => hwFindFastener(f.fastener_id)?.pn)].join(' '),
      cols: [{ sort: b => b.pn }, { sort: b => (b.fasteners || []).length }, { sort: b => hwWsItemsUsing(b.id).length }],
      filters: [{ id: 'maker', label: 'Any manufacturer', options: hwtDistinct(b => b.manufacturer), test: (b, x) => b.manufacturer === x }, hwtActiveFilter] });
    hwtDefine('fastener', { tbody: 'hwlib-fastener-tbody', placeholder: 'Search PN or description…', render: hwFastenerRender,
      text: f => [f.pn, f.description].join(' '),
      cols: [{ sort: f => f.pn }, { sort: f => hwBkBackersUsing(f.id).length }],
      filters: [hwtActiveFilter] });
    Object.keys(HWT).forEach(hwtMount);
  }

  // ==================== Hardware Library Admin ====================
  let hwCategories = [];
  let hwVariables = [];
  let hwFunctions = [];
  let hwItems = [];
  let hwBackers = [];
  let hwFasteners = [];
  let hwSets = [];
  let hwJobs = [];

  async function hwlibAdminInit() {
    const [catalog, admin, jobsData] = await Promise.all([
      authenticatedFetch('/config/hwlib-catalog'),
      authenticatedFetch('/config/hwlib-admin'),
      authenticatedFetch('/business-jobs'),
    ]);
    hwCategories = catalog.categories || [];
    hwItems = admin.items || [];
    hwBackers = admin.backers || [];
    hwFasteners = admin.fasteners || [];
    hwSets = admin.sets || [];
    hwJobs = jobsData.jobs || [];

    const varsData = await authenticatedFetch('/config/hwlib-variables');
    hwVariables = varsData.variables || [];

    const funcsData = await authenticatedFetch('/config/hwlib-functions');
    hwFunctions = funcsData.functions || [];

    if (!Object.keys(HWT).length) hwtDefineAll();
    hwCatRender();
    hwVarRender();
    hwFuncRender();
    hwItemPopulateCategoryFilter();
    hwItemRender();
    hwBackerRender();
    hwFastenerRender();
    hwSetRender();
    hwWsRefresh();
    hwBkRefresh();
  }

  function hwFindCategory(id) { return hwCategories.find(c => c.id == id); }
  function hwFindSubcategory(id) {
    for (const c of hwCategories) {
      const s = (c.subcategories || []).find(s => s.id == id);
      if (s) return s;
    }
    return null;
  }
  function hwFindVariable(id) { return hwVariables.find(v => v.id == id); }
  function hwFindFunction(id) { return hwFunctions.find(f => f.id == id); }
  function hwFindItem(id) { return hwItems.find(i => i.id == id); }
  function hwFindBacker(id) { return hwBackers.find(b => b.id == id); }
  function hwFindFastener(id) { return hwFasteners.find(f => f.id == id); }
  function hwFindSet(id) { return hwSets.find(s => s.id == id); }

  // ---- Categories ----
  function hwCatRender() {
    const tbody = document.getElementById('hwlib-cat-tbody');
    tbody.innerHTML = hwtApply('cat', hwCategories).map(c => `
      <tr>
        <td title="${esc(c.description || '')}">${esc(c.name)}</td>
        <td>${(c.subcategories || []).map(s => `<span class="badge bg-secondary-lt">${esc(s.name)}</span>`).join(' ')}</td>
        <td>${(c.variables || []).length}</td>
        <td>${(c.items || []).length}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-icon" onclick="hwCatOpenModal(${c.id})" data-permission="configurator.catalog.manage"><i class="ti ti-pencil"></i></button>
          <button type="button" class="btn btn-sm btn-icon text-danger" onclick="hwCatDelete(${c.id})" data-permission="configurator.catalog.manage"><i class="ti ti-trash"></i></button>
        </td>
      </tr>`).join('') || '<tr><td colspan="5" class="text-muted">No categories match.</td></tr>';
    applyActionPermissions();
  }

  function hwCatOpenModal(id) {
    const c = id ? hwFindCategory(id) : null;
    document.getElementById('hwlib-cat-id').value = id || '';
    document.getElementById('hwlib-cat-name').value = c?.name || '';
    document.getElementById('hwlib-cat-description').value = c?.description || '';
    document.getElementById('hwlib-cat-sort').value = c?.sort_order ?? 0;

    const assignedIds = new Set((c?.variables || []).map(v => v.id));
    const byGroup = {};
    hwVariables.forEach(v => { (byGroup[v.group_name] ||= []).push(v); });
    const wrap = document.getElementById('hwlib-cat-variables');
    wrap.innerHTML = Object.keys(byGroup).sort().map(group => `
      <div class="mb-2">
        <div class="fw-bold small text-muted mb-1">${esc(group)}</div>
        ${byGroup[group].map(v => `
          <label class="form-check">
            <input class="form-check-input hwlib-cat-var-cb" type="checkbox" value="${v.id}" ${assignedIds.has(v.id) ? 'checked' : ''}>
            <span class="form-check-label">${esc(v.label)} <span class="text-muted small">(${esc(v.code)})</span></span>
          </label>`).join('')}
      </div>`).join('');

    hwSubcatRenderList(c);
    document.getElementById('hwlib-cat-subcat-add-wrap').style.display = id ? '' : 'none';
    document.getElementById('hwlib-cat-subcat-hint').style.display = id ? 'none' : '';
    document.getElementById('hwlib-cat-subcat-new').value = '';

    showModal(document.getElementById('hwlib-cat-modal'));
  }

  function hwSubcatRenderList(category) {
    const wrap = document.getElementById('hwlib-cat-subcats');
    const subs = (category?.subcategories || []).slice().sort((a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.name.localeCompare(b.name));
    wrap.innerHTML = subs.map(s => `
      <div class="d-flex align-items-center gap-2 mb-1">
        <input type="text" class="form-control form-control-sm" style="max-width:240px" value="${esc(s.name)}" onchange="hwSubcatRename(${s.id}, this.value)">
        <button type="button" class="btn btn-sm btn-icon text-danger" onclick="hwSubcatDelete(${s.id})"><i class="ti ti-trash"></i></button>
      </div>`).join('') || '<div class="text-muted small mb-2">None yet.</div>';
  }

  async function hwSubcatRefreshAndRender() {
    const categoryId = document.getElementById('hwlib-cat-id').value;
    const data = await authenticatedFetch('/config/hwlib-catalog');
    hwCategories = data.categories || [];
    hwSubcatRenderList(hwFindCategory(categoryId));
    hwCatRender();
  }

  async function hwSubcatAdd() {
    const categoryId = document.getElementById('hwlib-cat-id').value;
    const nameInput = document.getElementById('hwlib-cat-subcat-new');
    const name = nameInput.value.trim();
    if (!categoryId || !name) return;
    try {
      await authenticatedFetch('/config/hwlib-subcategories', {
        method: 'POST', body: JSON.stringify({ category_id: categoryId, name }),
      });
      nameInput.value = '';
      await hwSubcatRefreshAndRender();
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  async function hwSubcatRename(id, name) {
    name = (name || '').trim();
    if (!name) return;
    try {
      await authenticatedFetch(`/config/hwlib-subcategories/${id}`, { method: 'PUT', body: JSON.stringify({ name }) });
      await hwSubcatRefreshAndRender();
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  async function hwSubcatDelete(id) {
    if (!confirm('Delete this subcategory? Items using it stay in the parent category, just uncategorized within it.')) return;
    try {
      await authenticatedFetch(`/config/hwlib-subcategories/${id}`, { method: 'DELETE' });
      await hwSubcatRefreshAndRender();
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  document.getElementById('hwlib-cat-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-cat-id').value;
    const payload = {
      name: document.getElementById('hwlib-cat-name').value,
      description: document.getElementById('hwlib-cat-description').value || null,
      sort_order: parseInt(document.getElementById('hwlib-cat-sort').value || 0, 10),
    };
    const variableIds = Array.from(document.querySelectorAll('.hwlib-cat-var-cb:checked')).map(cb => parseInt(cb.value, 10));
    try {
      const res = await authenticatedFetch(id ? `/config/hwlib-categories/${id}` : '/config/hwlib-categories', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      const categoryId = id || res.category.id;
      await authenticatedFetch(`/config/hwlib-categories/${categoryId}/variables`, {
        method: 'PUT', body: JSON.stringify({ variable_ids: variableIds }),
      });
      hideModal(document.getElementById('hwlib-cat-modal'));
      await hwlibAdminInit();
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  async function hwCatDelete(id) {
    if (!confirm('Delete this category? Items assigned to it will need to be recategorized.')) return;
    try { await authenticatedFetch(`/config/hwlib-categories/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Variables ----
  function hwVarOverrideBadges(v) {
    const badges = [];
    if (v.is_calculated) badges.push('<span class="badge bg-purple-lt">calc</span>');
    if (v.is_inspection) badges.push('<span class="badge bg-orange-lt">inspection</span>');
    if (v.show_in_report) badges.push('<span class="badge bg-blue-lt">report</span>');
    if (v.side) badges.push(`<span class="badge bg-secondary-lt">${esc(v.side)}</span>`);
    if (v.overrides_variable_id) {
      const target = hwFindVariable(v.overrides_variable_id);
      badges.push(`<span class="badge bg-yellow-lt">→ ${esc(target?.code || v.overrides_variable_id)}</span>`);
    }
    const overriddenBy = hwVariables.filter(o => o.overrides_variable_id == v.id);
    if (overriddenBy.length) badges.push(`<span class="badge bg-yellow-lt">← ${overriddenBy.map(o => esc(o.code)).join(', ')}</span>`);
    return badges.join(' ');
  }

  function hwVarRender() {
    const tbody = document.getElementById('hwlib-var-tbody');
    const list = hwtApply('var', hwVariables);
    tbody.innerHTML = list.map(v => `
      <tr>
        <td><code>${esc(v.code)}</code></td>
        <td>${esc(v.label)}</td>
        <td>${esc(v.group_name)}</td>
        <td><span class="badge bg-secondary-lt">${esc(v.var_type)}</span></td>
        <td>${hwVarOverrideBadges(v)}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-icon" onclick="hwVarOpenModal(${v.id})" data-permission="configurator.catalog.manage"><i class="ti ti-pencil"></i></button>
          <button type="button" class="btn btn-sm btn-icon text-danger" onclick="hwVarDelete(${v.id})" data-permission="configurator.catalog.manage"><i class="ti ti-trash"></i></button>
        </td>
      </tr>`).join('') || '<tr><td colspan="6" class="text-muted">No variables match.</td></tr>';
    applyActionPermissions();
  }

  function hwVarToggleOptions() {
    document.getElementById('hwlib-var-options-wrap').style.display = document.getElementById('hwlib-var-type').value === 'select' ? '' : 'none';
  }

  // ---- Variable formula builder (same signed-term shape as the frame cut-length formula) ----
  function hwVarToggleFormula() {
    const on = document.getElementById('hwlib-var-calculated').checked;
    document.getElementById('hwlib-var-formula-wrap').style.display = on ? '' : 'none';
    if (on && !document.querySelector('#hwlib-var-branches .hw-branch')) hwVarAddBranch({ when: null, terms: [] });
  }
  function hwVarCodeOptions(selected) {
    const cur = document.getElementById('hwlib-var-id').value;
    return '<option value="">— variable —</option>' + hwVariables
      .filter(x => x.id != cur).sort((a, b) => a.code.localeCompare(b.code))
      .map(x => `<option value="${esc(x.code)}" ${x.code === selected ? 'selected' : ''}>${esc(x.code)} — ${esc(x.label)}</option>`).join('');
  }
  function hwVarAddBranch(branch) {
    const el = document.createElement('div');
    el.className = 'border rounded p-2 mb-2 hw-branch';
    const w = branch?.when || null;
    el.innerHTML = `
      <div class="row g-2 align-items-center mb-2">
        <div class="col-3">
          <select class="form-select form-select-sm hw-when-type" onchange="hwVarToggleWhen(this)">
            <option value="" ${!w ? 'selected' : ''}>Always / otherwise</option>
            <option value="var_true" ${w?.type === 'var_true' ? 'selected' : ''}>If variable is true</option>
            <option value="var_is" ${w?.type === 'var_is' ? 'selected' : ''}>If variable equals</option>
            <option value="category" ${w?.type === 'category' ? 'selected' : ''}>If opening has category</option>
          </select>
        </div>
        <div class="col-7">
          <select class="form-select form-select-sm hw-when-var" style="${['var_true', 'var_is'].includes(w?.type) ? '' : 'display:none'}">${hwVarCodeOptions(w?.var)}</select>
          <input type="text" class="form-control form-control-sm mt-1 hw-when-value" placeholder="value (e.g. Frame)" value="${esc(w?.value || '')}" style="${w?.type === 'var_is' ? '' : 'display:none'}">
          <input type="text" class="form-control form-control-sm hw-when-match" placeholder="category name contains… (e.g. continuous hinge)" value="${esc(w?.match || '')}" style="${w?.type === 'category' ? '' : 'display:none'}">
        </div>
        <div class="col-2 text-end">
          <button type="button" class="btn btn-sm btn-icon text-danger" title="Remove condition" onclick="this.closest('.hw-branch').remove()"><i class="ti ti-x"></i></button>
        </div>
      </div>
      <div class="hw-terms"></div>
      <button type="button" class="btn btn-sm btn-link p-0" onclick="hwVarAddTerm(this.closest('.hw-branch').querySelector('.hw-terms'))"><i class="ti ti-plus"></i> Term</button>`;
    document.getElementById('hwlib-var-branches').appendChild(el);
    const terms = branch?.terms?.length ? branch.terms : [{ sign: 1, kind: 'var' }];
    terms.forEach(t => hwVarAddTerm(el.querySelector('.hw-terms'), t));
  }
  function hwVarToggleWhen(sel) {
    const b = sel.closest('.hw-branch');
    b.querySelector('.hw-when-var').style.display = ['var_true', 'var_is'].includes(sel.value) ? '' : 'none';
    b.querySelector('.hw-when-value').style.display = sel.value === 'var_is' ? '' : 'none';
    b.querySelector('.hw-when-match').style.display = sel.value === 'category' ? '' : 'none';
  }
  function hwVarAddTerm(wrap, term) {
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-center mb-2 hw-term';
    const kind = term?.kind || 'var';
    row.innerHTML = `
      <div class="col-2"><select class="form-select form-select-sm hw-term-sign">
        <option value="1" ${!term || term.sign >= 0 ? 'selected' : ''}>+</option>
        <option value="-1" ${term && term.sign < 0 ? 'selected' : ''}>−</option></select></div>
      <div class="col-2"><select class="form-select form-select-sm hw-term-kind" onchange="hwVarToggleTerm(this)">
        <option value="var" ${kind === 'var' ? 'selected' : ''}>Variable</option>
        <option value="fixed" ${kind === 'fixed' ? 'selected' : ''}>Fixed</option></select></div>
      <div class="col-5">
        <select class="form-select form-select-sm hw-term-var" style="${kind === 'var' ? '' : 'display:none'}">${hwVarCodeOptions(term?.var)}</select>
        <input type="number" step="0.0001" class="form-control form-control-sm hw-term-value" placeholder="value" value="${kind === 'fixed' ? (term?.value ?? '') : ''}" style="${kind === 'fixed' ? '' : 'display:none'}">
      </div>
      <div class="col-2"><input type="number" step="any" class="form-control form-control-sm hw-term-mult" title="Multiplier" placeholder="×1" value="${kind === 'var' && term?.mult != null && term.mult != 1 ? term.mult : ''}" style="${kind === 'var' ? '' : 'display:none'}"></div>
      <div class="col-1 text-end"><button type="button" class="btn btn-sm btn-icon text-danger" onclick="this.closest('.hw-term').remove()"><i class="ti ti-x"></i></button></div>`;
    wrap.appendChild(row);
  }
  function hwVarToggleTerm(sel) {
    const r = sel.closest('.hw-term'), isVar = sel.value === 'var';
    r.querySelector('.hw-term-var').style.display = isVar ? '' : 'none';
    r.querySelector('.hw-term-mult').style.display = isVar ? '' : 'none';
    r.querySelector('.hw-term-value').style.display = isVar ? 'none' : '';
  }
  function hwVarCollectFormula() {
    const branches = Array.from(document.querySelectorAll('#hwlib-var-branches .hw-branch')).map(b => {
      const type = b.querySelector('.hw-when-type').value;
      const when = !type ? null : type === 'var_true'
        ? { type, var: b.querySelector('.hw-when-var').value }
        : type === 'var_is' ? { type, var: b.querySelector('.hw-when-var').value, value: b.querySelector('.hw-when-value').value.trim() }
        : { type, match: b.querySelector('.hw-when-match').value.trim() };
      const terms = Array.from(b.querySelectorAll('.hw-term')).map(r => {
        const kind = r.querySelector('.hw-term-kind').value;
        const t = { sign: parseInt(r.querySelector('.hw-term-sign').value, 10), kind };
        if (kind === 'fixed') t.value = parseFloat(r.querySelector('.hw-term-value').value || 0);
        else { t.var = r.querySelector('.hw-term-var').value; t.mult = parseFloat(r.querySelector('.hw-term-mult').value || 1); }
        return t;
      });
      return { when, terms };
    });
    return { branches };
  }

  function hwVarOpenModal(id) {
    const v = id ? hwFindVariable(id) : null;
    document.getElementById('hwlib-var-id').value = id || '';
    document.getElementById('hwlib-var-code').value = v?.code || '';
    document.getElementById('hwlib-var-label').value = v?.label || '';
    document.getElementById('hwlib-var-group').value = v?.group_name || '';
    document.getElementById('hwlib-var-type').value = v?.var_type || 'number';
    document.getElementById('hwlib-var-unit').value = v?.unit || '';
    document.getElementById('hwlib-var-side').value = v?.side || '';
    document.getElementById('hwlib-var-pushpull').value = v?.push_pull || '';
    document.getElementById('hwlib-var-sort').value = v?.sort_order ?? 0;
    document.getElementById('hwlib-var-options').value = (v?.options || []).join(', ');
    document.getElementById('hwlib-var-default').value = v?.default_value || '';
    document.getElementById('hwlib-var-notes').value = v?.notes || '';
    document.getElementById('hwlib-var-calculated').checked = !!v?.is_calculated;
    document.getElementById('hwlib-var-showreport').checked = !!v?.show_in_report;
    document.getElementById('hwlib-var-inspection').checked = !!v?.is_inspection;

    document.getElementById('hwlib-var-group-list').innerHTML =
      [...new Set(hwVariables.map(x => x.group_name))].sort().map(g => `<option value="${esc(g)}">`).join('');
    document.getElementById('hwlib-var-overrides').innerHTML = '<option value="">— none —</option>' +
      hwVariables.filter(x => x.id != id).map(x => `<option value="${x.id}" ${v?.overrides_variable_id == x.id ? 'selected' : ''}>${esc(x.code)} — ${esc(x.label)}</option>`).join('');

    hwVarToggleOptions();
    document.getElementById('hwlib-var-branches').innerHTML = '';
    const def = v?.formula_def;
    if (def?.branches?.length) def.branches.forEach(b => hwVarAddBranch(b));
    hwVarToggleFormula();
    showModal(document.getElementById('hwlib-var-modal'));
  }

  document.getElementById('hwlib-var-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-var-id').value;
    const optionsRaw = document.getElementById('hwlib-var-options').value.trim();
    const payload = {
      code: document.getElementById('hwlib-var-code').value.trim().toUpperCase(),
      label: document.getElementById('hwlib-var-label').value,
      group_name: document.getElementById('hwlib-var-group').value,
      var_type: document.getElementById('hwlib-var-type').value,
      unit: document.getElementById('hwlib-var-unit').value || null,
      side: document.getElementById('hwlib-var-side').value || null,
      push_pull: document.getElementById('hwlib-var-pushpull').value || null,
      sort_order: parseInt(document.getElementById('hwlib-var-sort').value || 0, 10),
      options: optionsRaw ? optionsRaw.split(',').map(s => s.trim()).filter(Boolean) : [],
      default_value: document.getElementById('hwlib-var-default').value || null,
      notes: document.getElementById('hwlib-var-notes').value || null,
      overrides_variable_id: document.getElementById('hwlib-var-overrides').value || null,
      is_calculated: document.getElementById('hwlib-var-calculated').checked,
      formula_def: document.getElementById('hwlib-var-calculated').checked ? hwVarCollectFormula() : null,
      show_in_report: document.getElementById('hwlib-var-showreport').checked,
      is_inspection: document.getElementById('hwlib-var-inspection').checked,
    };
    try {
      await authenticatedFetch(id ? `/config/hwlib-variables/${id}` : '/config/hwlib-variables', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      hideModal(document.getElementById('hwlib-var-modal'));
      await hwlibAdminInit();
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  async function hwVarDelete(id) {
    if (!confirm('Delete this variable?')) return;
    try { await authenticatedFetch(`/config/hwlib-variables/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Functions ----
  function hwFuncRender() {
    const tbody = document.getElementById('hwlib-func-tbody');
    tbody.innerHTML = hwtApply('func', hwFunctions).map(f => `
      <tr>
        <td><code>${esc(f.code)}</code></td>
        <td>${esc(f.label)}</td>
        <td>${f.group_name ? esc(f.group_name) : '<span class="text-muted">—</span>'}</td>
        <td>${f.active ? '<span class="badge bg-green-lt">active</span>' : '<span class="badge bg-secondary-lt">inactive</span>'}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-icon" onclick="hwFuncOpenModal(${f.id})" data-permission="configurator.catalog.manage"><i class="ti ti-pencil"></i></button>
          <button type="button" class="btn btn-sm btn-icon text-danger" onclick="hwFuncDelete(${f.id})" data-permission="configurator.catalog.manage"><i class="ti ti-trash"></i></button>
        </td>
      </tr>`).join('') || '<tr><td colspan="5" class="text-muted">No functions match.</td></tr>';
    applyActionPermissions();
  }

  function hwFuncOpenModal(id) {
    const f = id ? hwFindFunction(id) : null;
    document.getElementById('hwlib-func-id').value = id || '';
    document.getElementById('hwlib-func-code').value = f?.code || '';
    document.getElementById('hwlib-func-label').value = f?.label || '';
    document.getElementById('hwlib-func-group').value = f?.group_name || '';
    document.getElementById('hwlib-func-notes').value = f?.notes || '';
    document.getElementById('hwlib-func-sort').value = f?.sort_order ?? 0;
    document.getElementById('hwlib-func-active').checked = f ? !!f.active : true;

    document.getElementById('hwlib-func-group-list').innerHTML =
      [...new Set(hwFunctions.map(x => x.group_name).filter(Boolean))].sort().map(g => `<option value="${esc(g)}">`).join('');

    showModal(document.getElementById('hwlib-func-modal'));
  }

  document.getElementById('hwlib-func-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-func-id').value;
    const payload = {
      code: document.getElementById('hwlib-func-code').value.trim().toUpperCase(),
      label: document.getElementById('hwlib-func-label').value,
      group_name: document.getElementById('hwlib-func-group').value || null,
      notes: document.getElementById('hwlib-func-notes').value || null,
      sort_order: parseInt(document.getElementById('hwlib-func-sort').value || 0, 10),
      active: document.getElementById('hwlib-func-active').checked,
    };
    try {
      await authenticatedFetch(id ? `/config/hwlib-functions/${id}` : '/config/hwlib-functions', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      hideModal(document.getElementById('hwlib-func-modal'));
      await hwlibAdminInit();
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  async function hwFuncDelete(id) {
    if (!confirm('Delete this function? Items/links currently using it must stop referencing it first.')) return;
    try { await authenticatedFetch(`/config/hwlib-functions/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Items ----
  // One option per subcategory ("Category - Subcategory") for a category
  // that has any, plus a bare "Category" option for its unassigned items;
  // a category with no subcategories keeps a single plain option.
  function hwCategoryFlatOptions() {
    const options = [];
    hwCategories.forEach(c => {
      const subs = c.subcategories || [];
      if (!subs.length) { options.push({ value: `c${c.id}`, label: c.name }); return; }
      subs.forEach(s => options.push({ value: `s${s.id}`, label: `${c.name} - ${s.name}` }));
      options.push({ value: `c${c.id}`, label: `${c.name} (uncategorized)` });
    });
    return options;
  }

  function hwItemPopulateCategoryFilter() {
    const sel = document.getElementById('hwlib-item-catfilter');
    const current = sel.value;
    sel.innerHTML = '<option value="">All Categories</option>' + hwCategoryFlatOptions().map(o => `<option value="${o.value}">${esc(o.label)}</option>`).join('');
    sel.value = current;
  }

  function hwItemRender() {
    const catFilter = document.getElementById('hwlib-item-catfilter').value;
    const reviewOnly = document.getElementById('hwlib-item-reviewfilter').checked;
    const tbody = document.getElementById('hwlib-item-tbody');
    let list = hwtApply('item', hwItems);
    if (catFilter.startsWith('s')) list = list.filter(i => i.subcategory_id == catFilter.slice(1));
    else if (catFilter.startsWith('c')) list = list.filter(i => i.category_id == catFilter.slice(1) && !i.subcategory_id);
    if (reviewOnly) list = list.filter(i => i.needs_review);
    tbody.innerHTML = list.map(i => {
      const pns = hwWsBackerPns(i.backers);
      const gaps = hwWsGaps(i.backers);
      const sub = [i.pn, i.manufacturer].filter(Boolean).map(esc).join(' · ');
      return `
      <tr class="hwws-row ${hwWs.itemId == i.id ? 'table-active' : ''}" data-item-id="${i.id}" onclick="hwWsSelect(${i.id})">
        <td>
          <a href="#" class="text-reset fw-medium" onclick="event.preventDefault()">${esc(i.name)}</a>
          ${sub ? `<div class="text-muted small">${sub}</div>` : ''}
          ${i.active ? '' : '<span class="badge bg-secondary-lt">inactive</span>'}
          ${i.needs_review ? '<span class="badge bg-yellow-lt">needs review</span>' : ''}
        </td>
        <td class="small">${esc(hwFindCategory(i.category_id)?.name || '')}${i.subcategory_id ? ' - ' + esc(hwFindSubcategory(i.subcategory_id)?.name || '') : ''}</td>
        <td>
          ${pns.length ? `<span title="${esc(pns.join(', '))}">${esc(pns.slice(0, 2).join(', '))}${pns.length > 2 ? ` +${pns.length - 2}` : ''}</span>` : '<span class="text-muted small">none</span>'}
          ${gaps.map(g => `<div><span class="badge bg-orange-lt" title="At least one side has no backer for this duty">${esc(g.maker)}: no ${g.missing.map(hwDuty).join(', ')}</span></div>`).join('')}
        </td>
      </tr>`;
    }).join('') || '<tr><td colspan="3" class="text-muted">No items match.</td></tr>';
    applyActionPermissions();
  }

  // ---- Degree matrix (e.g. overhead stop points): one value per opening angle ----
  // Stored as JSON {"85": "9.3125", "90": "8.875", ...}; the opening's angle picks the cell.
  const HW_OPENING_ANGLES = @json(\App\Models\DoorFrameOpeningSpec::$openingAngleOptions);

  function hwParseMatrix(text) {
    try {
      const m = JSON.parse(text || '{}');
      return m && typeof m === 'object' && !Array.isArray(m) ? m : {};
    } catch (e) { return {}; }
  }

  // attrs go on the wrapper (id, data-*); placeholders is an optional {angle: text} shown in empty cells.
  function hwMatrixGridHtml(attrs, matrix, placeholders = {}, extraClass = '') {
    const cells = HW_OPENING_ANGLES.map(d => `
      <div class="col-2">
        <div class="text-muted small text-center">${d}°</div>
        <input type="number" step="any" class="form-control form-control-sm px-1 text-center" data-degree="${d}"
          value="${esc(matrix[d] ?? '')}" placeholder="${esc(placeholders[d] ?? '')}">
      </div>`).join('');
    return `<div class="row g-1 hw-matrix ${extraClass}" data-matrix="1" ${attrs}>${cells}</div>`;
  }

  // The grid's cells as stored JSON; '' when every cell is blank.
  function hwMatrixCollect(el) {
    const m = {};
    el.querySelectorAll('input[data-degree]').forEach(inp => { if (inp.value.trim() !== '') m[inp.dataset.degree] = inp.value.trim(); });
    return Object.keys(m).length ? JSON.stringify(m) : '';
  }

  function hwItemValueInputHtml(variable, currentValue) {
    const name = `hwlib-item-val-${variable.id}`;
    if (variable.is_calculated) {
      return `<input type="text" class="form-control form-control-sm" value="${esc(currentValue ?? '')}" disabled placeholder="calculated">`;
    }
    if (variable.var_type === 'boolean') {
      return `<select class="form-select form-select-sm" id="${name}"><option value="">—</option><option value="true" ${currentValue === 'true' ? 'selected' : ''}>True</option><option value="false" ${currentValue === 'false' ? 'selected' : ''}>False</option></select>`;
    }
    if (variable.var_type === 'select') {
      const opts = (variable.options || []).map(o => `<option value="${esc(o)}" ${currentValue === o ? 'selected' : ''}>${esc(o)}</option>`).join('');
      return `<select class="form-select form-select-sm" id="${name}"><option value="">—</option>${opts}</select>`;
    }
    if (variable.var_type === 'degree_matrix') {
      return hwMatrixGridHtml(`id="${name}"`, hwParseMatrix(currentValue));
    }
    if (variable.var_type === 'number') {
      return `<input type="number" step="any" class="form-control form-control-sm" id="${name}" value="${esc(currentValue ?? '')}">`;
    }
    return `<input type="text" class="form-control form-control-sm" id="${name}" value="${esc(currentValue ?? '')}">`;
  }

  function hwItemPopulateSubcategorySelect(categoryId, selectedId) {
    const category = hwFindCategory(categoryId);
    const subs = (category?.subcategories || []).slice().sort((a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.name.localeCompare(b.name));
    const sel = document.getElementById('hwlib-item-subcategory');
    sel.innerHTML = '<option value="">— none —</option>' + subs.map(s => `<option value="${s.id}" ${s.id == selectedId ? 'selected' : ''}>${esc(s.name)}</option>`).join('')
      + '<option value="new">+ New subcategory…</option>';
  }

  async function hwItemOnSubcategoryChange(select) {
    if (select.value !== 'new') return;
    select.value = '';
    const categoryId = document.getElementById('hwlib-item-category').value;
    const name = (prompt(`New ${hwFindCategory(categoryId)?.name || ''} subcategory:`) || '').trim();
    if (!name) return;
    try {
      const res = await authenticatedFetch('/config/hwlib-subcategories', { method: 'POST', body: JSON.stringify({ category_id: categoryId, name }) });
      hwCategories = (await authenticatedFetch('/config/hwlib-catalog')).categories || [];
      hwItemPopulateSubcategorySelect(categoryId, res.subcategory.id);
      hwCatRender();
      hwItemPopulateCategoryFilter();
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  function hwItemOnCategoryChange() {
    hwItemPopulateSubcategorySelect(document.getElementById('hwlib-item-category').value, null);
    hwItemRenderValueInputs();
  }

  // A variable tagged push or pull only applies to an item on that side; an item with no side gets all.
  function hwVarsForSide(categoryId, side) {
    return (hwFindCategory(categoryId)?.variables || [])
      .map(cv => ({ ...cv, push_pull: (hwFindVariable(cv.id) || cv).push_pull || null }))
      .filter(v => !side || !v.push_pull || v.push_pull === side);
  }
  function hwCategoryHasSides(categoryId) {
    return (hwFindCategory(categoryId)?.variables || []).some(cv => (hwFindVariable(cv.id) || cv).push_pull);
  }

  function hwItemRenderValueInputs() {
    const categoryId = document.getElementById('hwlib-item-category').value;
    const hasSides = hwCategoryHasSides(categoryId);
    document.getElementById('hwlib-item-pushpull-wrap').style.display = hasSides ? '' : 'none';
    const side = hasSides ? document.getElementById('hwlib-item-pushpull').value : '';
    const variables = hwVarsForSide(categoryId, side).sort((a, b) => (a.pivot?.sort_order ?? 0) - (b.pivot?.sort_order ?? 0));
    const itemId = document.getElementById('hwlib-item-id').value;
    const item = itemId ? hwFindItem(itemId) : null;
    const valueFor = (variableId) => item?.values?.find(v => v.variable_id == variableId)?.value_text;

    const byGroup = {};
    variables.forEach(v => { (byGroup[v.group_name] ||= []).push(v); });

    document.getElementById('hwlib-item-striketypes-wrap').style.display = hwFindCategory(categoryId)?.name === 'Strike' ? '' : 'none';

    const wrap = document.getElementById('hwlib-item-values');
    wrap.innerHTML = Object.keys(byGroup).sort().map(group => `
      <div class="col-12"><div class="fw-bold small text-muted mt-2">${esc(group)}</div></div>
      ${byGroup[group].map(v => `
        <div class="${v.var_type === 'degree_matrix' && !v.is_calculated ? 'col-md-8' : 'col-md-4'}">
          <label class="form-label small mb-1">${esc(v.label)}${v.unit ? ` <span class="text-muted">(${esc(v.unit)})</span>` : ''}</label>
          ${hwItemValueInputHtml(v, valueFor(v.id))}
        </div>`).join('')}
    `).join('') || '<div class="col-12 text-muted small">Select a category to see its prep fields.</div>';
  }

  function hwItemRenderFunctionInputs(item) {
    const assignedIds = new Set((item?.functions || []).map(f => f.id));
    const byGroup = {};
    hwFunctions.forEach(f => { (byGroup[f.group_name || ''] ||= []).push(f); });
    const wrap = document.getElementById('hwlib-item-functions');
    wrap.innerHTML = Object.keys(byGroup).sort().map(group => `
      <div class="mb-2">
        <div class="fw-bold small text-muted mb-1">${group ? esc(group) : 'Ungrouped'}</div>
        ${byGroup[group].map(f => `
          <label class="form-check">
            <input class="form-check-input hwlib-item-func-cb" type="checkbox" value="${f.id}" ${assignedIds.has(f.id) ? 'checked' : ''}>
            <span class="form-check-label">${esc(f.label)} <span class="text-muted small">(${esc(f.code)})</span></span>
          </label>`).join('')}
      </div>`).join('') || '<div class="text-muted small">No functions defined yet — add some on the Functions tab.</div>';
  }

  function hwItemCollectFunctions() {
    return Array.from(document.querySelectorAll('.hwlib-item-func-cb:checked')).map(cb => parseInt(cb.value, 10));
  }

  function hwItemCollectValues() {
    const categoryId = document.getElementById('hwlib-item-category').value;
    const category = hwFindCategory(categoryId);
    const itemId = document.getElementById('hwlib-item-id').value;
    const saved = new Map(((itemId ? hwFindItem(itemId) : null)?.values || []).map(v => [Number(v.variable_id), v.value_text]));
    return (category?.variables || [])
      .filter(v => !v.is_calculated)
      .map(v => {
        const el = document.getElementById(`hwlib-item-val-${v.id}`);
        // A field hidden by the push / pull side keeps whatever was saved rather than being wiped.
        if (!el) return { variable_id: v.id, value_text: saved.get(Number(v.id)) ?? '' };
        return { variable_id: v.id, value_text: el.dataset.matrix ? hwMatrixCollect(el) : el.value };
      });
  }

  // ---- Quantity inputs (.hw-qty) ----
  // The arrows (and the spinner) step by whole numbers; a decimal can still be typed. A step of 1 is only set
  // while stepping, so a typed 1.5 never trips the browser's step check when a form is submitted.
  (() => {
    const isQty = el => el?.matches?.('input.hw-qty');
    const settle = el => { el.step = el.value === '' || Number.isInteger(Number(el.value)) ? '1' : 'any'; };
    document.addEventListener('pointerdown', e => { if (isQty(e.target)) e.target.step = '1'; }, true);
    document.addEventListener('keydown', e => {
      if (!isQty(e.target)) return;
      if (e.key === 'ArrowUp' || e.key === 'ArrowDown') e.target.step = '1';
      else settle(e.target); // e.g. Enter submitting the form right after a click into a 1.5
    }, true);
    ['input', 'focusout'].forEach(type => document.addEventListener(type, e => { if (isQty(e.target)) settle(e.target); }, true));
  })();

  // ---- Items & Backers workspace ----
  // The stored data is one row per (item, side, series, backer). The grid works one duty at a time: pick the
  // manufacturer and the duty, then list as many backers as that duty takes, each with a door and a frame quantity
  // (a blank quantity means no row on that side).
  const HW_SIDES = [['door', 'Door'], ['frame', 'Frame']];
  const HW_SERIES = @json(array_keys(\App\Services\Configurator\BackerSelection::DUTIES));
  const HW_DUTY_LABELS = @json(\App\Services\Configurator\BackerSelection::DUTIES);
  const HW_MAKERS = @json(\App\Services\Configurator\BackerSelection::MANUFACTURERS);
  // Handed backers (shims): a line can be limited to LH / RHR or RH / LHR doors; blank = any hand.
  const HW_HANDS = @json(\App\Services\Configurator\BackerSelection::HANDS);
  const hwDuty = series => HW_DUTY_LABELS[series] || series;
  const hwWs = { itemId: null, maker: HW_MAKERS[0], series: HW_SERIES[0], groups: [], extra: [], original: '', saving: false, addAfterCreate: null };

  // A page can show more in the workspace: hwWsItemExtra(item) under the item's name, hwWsGroupExtra(item, group) under a backer.

  function hwWsCanManage() { return currentUser?.role === 'admin' || hasPermission('configurator.catalog.manage'); }
  function hwWsRowPn(row) { return row.pn || hwFindBacker(row.backer_id)?.pn || row.backer?.pn || ''; }
  function hwWsBackerPns(rows) { return [...new Set((rows || []).map(hwWsRowPn).filter(Boolean))]; }
  function hwWsItemsUsing(backerId) { return hwItems.filter(i => (i.backers || []).some(r => r.backer_id == backerId)); }

  function hwWsMakerOf(row) { return row.manufacturer || HW_MAKERS[0]; }

  // Duties that one manufacturer's backers don't cover on a side they do use. Nothing is substituted for them.
  function hwWsMissingSeries(rows) {
    const sides = [...new Set((rows || []).map(r => r.side))];
    return HW_SERIES.filter(series => sides.some(side => !rows.some(r => r.side === side && r.series === series)));
  }

  // The same, for every manufacturer the item has backers for: [{ maker, missing }].
  function hwWsGaps(rows) {
    return HW_MAKERS.map(maker => ({ maker, missing: hwWsMissingSeries((rows || []).filter(r => hwWsMakerOf(r) === maker)) }))
      .filter(g => g.missing.length);
  }

  // One line of the grid: a backer in one manufacturer's duty, with a { qty, notes } cell per side.
  function hwWsNewGroup(maker, series, backerId, pn, description, hand) {
    const lines = {};
    HW_SIDES.forEach(([side]) => { lines[side] = null; });
    return { manufacturer: maker, series, backer_id: backerId || null, pn: pn || null, description: description || null, hand: hand || null, lines };
  }

  function hwWsBuild(rows) {
    const groups = [], extra = [];
    (rows || []).slice().sort((a, b) => (a.sort_order - b.sort_order) || (a.id - b.id)).forEach(row => {
      const data = { manufacturer: hwWsMakerOf(row), backer_id: row.backer_id || null, pn: row.pn || null, description: row.description || null, hand: row.hand || null, qty: String(parseFloat(row.qty)), notes: row.notes || null };
      if (!HW_SIDES.some(([side]) => side === row.side) || !HW_SERIES.includes(row.series)) {
        extra.push({ ...data, side: row.side, series: row.series, qty: parseFloat(row.qty) });
        return;
      }
      // A repeated (backer, side, series) row gets its own line so nothing is merged away.
      let group = groups.find(g => g.manufacturer === data.manufacturer && g.series === row.series && g.backer_id == data.backer_id && g.pn === data.pn && g.description === data.description && g.hand === data.hand && !g.lines[row.side]);
      if (!group) { group = hwWsNewGroup(data.manufacturer, row.series, data.backer_id, data.pn, data.description, data.hand); groups.push(group); }
      group.lines[row.side] = { qty: data.qty, notes: data.notes };
    });
    return { groups, extra };
  }

  function hwWsFilled(cell) { return !!cell && cell.qty !== ''; }

  function hwWsCollect() {
    const rows = [];
    // Saved duty by duty so the parts list keeps the order the backers were listed in.
    HW_SERIES.forEach(series => hwWs.groups.filter(g => g.series === series).forEach(g => HW_SIDES.forEach(([side]) => {
      const cell = g.lines[side];
      if (!hwWsFilled(cell)) return;
      rows.push({ side, series, manufacturer: g.manufacturer, backer_id: g.backer_id, pn: g.pn, description: g.description, hand: g.hand, qty: parseFloat(cell.qty), notes: cell.notes });
    })));
    return rows.concat(hwWs.extra);
  }

  function hwWsSnapshot() { return JSON.stringify([hwWs.groups, hwWs.extra]); }
  function hwWsIsDirty() { return hwWs.itemId !== null && hwWsSnapshot() !== hwWs.original; }

  function hwWsLoad(itemId) {
    const item = itemId ? hwFindItem(itemId) : null;
    hwWs.itemId = item ? item.id : null;
    Object.assign(hwWs, hwWsBuild(item?.backers));
    // Stay on the chosen manufacturer and duty while working through items.
    hwWs.original = hwWsSnapshot();
    hwWsRender();
  }

  function hwWsMarkSelectedRow() {
    document.querySelectorAll('#hwlib-item-tbody tr.hwws-row').forEach(tr => tr.classList.toggle('table-active', tr.dataset.itemId == hwWs.itemId));
  }

  function hwWsSelect(itemId) {
    if (itemId == hwWs.itemId) return true;
    if (hwWsIsDirty() && !confirm(`Discard unsaved backer changes for "${hwFindItem(hwWs.itemId)?.name || 'this item'}"?`)) return false;
    hwWsLoad(itemId);
    hwWsMarkSelectedRow();
    if (window.innerWidth < 1200) document.getElementById('hwws-panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
    return true;
  }

  // Called after the library reloads: keep unsaved edits, otherwise show the fresh data.
  function hwWsRefresh() {
    if (hwWs.itemId !== null && hwFindItem(hwWs.itemId) && hwWsIsDirty()) hwWsRender();
    else hwWsLoad(hwWs.itemId);
    hwWsMarkSelectedRow();
  }

  function hwWsFastenerSummary(backerId) {
    const rows = hwFindBacker(backerId)?.fasteners || [];
    return rows.map(r => `${parseFloat(r.qty)}× ${esc(hwFindFastener(r.fastener_id)?.pn || '?')}`).join(', ');
  }

  function hwWsGroupHtml(g, gi, manage) {
    const disabled = manage ? '' : 'disabled';
    const backer = g.backer_id ? hwFindBacker(g.backer_id) : null;
    const options = hwWsSortedBackers(g.manufacturer).map(b => `<option value="${b.id}" ${g.backer_id == b.id ? 'selected' : ''}>${esc(b.pn)} — ${esc(b.description || '')}${b.manufacturer !== g.manufacturer ? ` (${esc(b.manufacturer)})` : ''}</option>`).join('');
    const usedBy = backer ? hwWsItemsUsing(backer.id).length : 0;
    const fasteners = backer ? hwWsFastenerSummary(backer.id) : '';
    const filled = HW_SIDES.map(([side]) => g.lines[side]).filter(hwWsFilled);
    const notes = [...new Set(filled.map(c => c.notes || ''))];
    const mixed = notes.length > 1;
    const details = [
      g.pn || g.description ? `<span class="badge bg-azure-lt">override</span> ${esc([g.pn, g.description].filter(Boolean).join(' — '))}` : '',
      backer ? `<span class="text-muted"><i class="ti ti-corner-down-right me-1"></i>Fasteners per backer: ${fasteners || 'none'} · used by ${usedBy} item${usedBy === 1 ? '' : 's'}</span>` : '',
    ].filter(Boolean).join('<br>');
    const extra = window.hwWsGroupExtra?.(hwFindItem(hwWs.itemId), g) || '';

    return `
      <tr class="hwws-line">
        <td>
          <div class="d-flex gap-1 align-items-center">
            <select class="form-select form-select-sm" aria-label="Backer" onchange="hwWsChangeBacker(${gi}, this.value)" ${disabled}>
              <option value="">${g.pn ? 'No library backer' : '— select a backer —'}</option>${options}
            </select>
            <select class="form-select form-select-sm w-auto" aria-label="Hand" title="Which doors get this backer" onchange="hwWsSetHand(${gi}, this.value)" ${disabled}>
              <option value="">Any hand</option>${Object.entries(HW_HANDS).map(([v, l]) => `<option value="${v}" ${g.hand === v ? 'selected' : ''}>${esc(l)}</option>`).join('')}
            </select>
            ${backer && manage ? `<button type="button" class="btn btn-sm btn-icon" title="Edit backer" aria-label="Edit backer ${esc(backer.pn)}" onclick="hwWsEditBacker(${backer.id})"><i class="ti ti-pencil"></i></button>` : ''}
          </div>
          ${details ? `<div class="small mt-1">${details}</div>` : ''}
          ${extra ? `<div class="hwws-line-extra">${extra}</div>` : ''}
        </td>
        ${HW_SIDES.map(([side, label]) => `<td><input type="number" step="any" min="0" class="form-control form-control-sm hw-qty" aria-label="${label} quantity" placeholder="–"
            value="${esc(g.lines[side]?.qty ?? '')}" oninput="hwWsSetQty(this, ${gi}, '${side}')" onchange="hwWsRender()" ${disabled}></td>`).join('')}
        <td><input type="text" class="form-control form-control-sm" aria-label="Notes" value="${esc(mixed ? '' : (notes[0] || ''))}"
            placeholder="${mixed ? 'differs by side' : 'notes'}" title="${mixed ? esc(HW_SIDES.filter(([s]) => g.lines[s]?.notes).map(([s, l]) => `${l}: ${g.lines[s].notes}`).join('\n')) : ''}"
            onchange="hwWsSetNotes(${gi}, this.value)" ${disabled || (filled.length ? '' : 'disabled')}></td>
        <td class="w-1">${manage ? `<button type="button" class="btn btn-sm btn-icon text-danger" title="Remove from this duty" aria-label="Remove backer from this duty" onclick="hwWsRemoveGroup(${gi})"><i class="ti ti-trash"></i></button>` : ''}</td>
      </tr>`;
  }

  function hwWsRender() {
    const panel = document.getElementById('hwws-panel');
    const item = hwWs.itemId ? hwFindItem(hwWs.itemId) : null;
    if (!item) {
      panel.innerHTML = '<div class="card-body text-muted">Select an item to see and edit its backers.</div>';
      return;
    }
    const manage = hwWsCanManage();
    const scrollTop = panel.querySelector('.hwws-body')?.scrollTop || 0;
    // Re-rendering replaces the inputs, so put focus back where it was.
    const focusables = () => Array.from(panel.querySelectorAll('.hwws-body input, .hwws-body select'));
    const focusIndex = focusables().indexOf(document.activeElement);
    const rows = hwWsCollect();
    const gaps = hwWsGaps(rows).filter(g => g.maker === hwWs.maker);
    const makerTabs = HW_MAKERS.map(m => {
      const count = hwWs.groups.filter(g => g.manufacturer === m).length;
      return `<button type="button" class="btn btn-sm ${m === hwWs.maker ? 'btn-primary' : 'btn-outline-secondary'}" aria-pressed="${m === hwWs.maker}" onclick="hwWsSetMaker('${m}')">${esc(m)}<span class="badge bg-secondary-lt ms-2">${count}</span></button>`;
    }).join('');
    const missing = gaps[0]?.missing || [];
    const dutyTabs = HW_SERIES.map(series => {
      const count = hwWs.groups.filter(g => g.manufacturer === hwWs.maker && g.series === series).length;
      const gap = missing.includes(series);
      return `<button type="button" class="btn btn-sm ${series === hwWs.series ? 'btn-secondary' : 'btn-outline-secondary'}" aria-pressed="${series === hwWs.series}" onclick="hwWsSetSeries('${series}')"
        ${gap ? 'title="No backer on at least one side for this duty"' : ''}>${esc(hwDuty(series))}<span class="badge ${gap ? 'bg-orange-lt' : 'bg-secondary-lt'} ms-2">${count}</span></button>`;
    }).join('');
    const shown = hwWs.groups.map((g, gi) => g.manufacturer === hwWs.maker && g.series === hwWs.series ? hwWsGroupHtml(g, gi, manage) : '').join('');
    const copyFrom = manage && !shown ? HW_SERIES.filter(x => x !== hwWs.series && hwWs.groups.some(g => g.manufacturer === hwWs.maker && g.series === x)) : [];
    const subtitle = [hwFindCategory(item.category_id)?.name, item.pn, item.manufacturer].filter(Boolean).map(esc).join(' · ');

    panel.innerHTML = `
      <div class="card-header">
        <div>
          <h3 class="card-title">${esc(item.name)}</h3>
          <div class="text-muted small">${subtitle}</div>${window.hwWsItemExtra?.(item) || ''}
        </div>
        <div class="card-actions">
          ${manage ? `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="hwItemOpenModal(${item.id})"><i class="ti ti-pencil me-1"></i>Edit details</button>
          <button type="button" class="btn btn-sm btn-icon text-danger" title="Delete item" aria-label="Delete item" onclick="hwItemDelete(${item.id})"><i class="ti ti-trash"></i></button>` : ''}
        </div>
      </div>
      <div class="card-body hwws-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
          <div class="btn-group" role="group" aria-label="Backer manufacturer">${makerTabs}</div>
          <div class="btn-group" role="group" aria-label="Duty">${dutyTabs}</div>
        </div>
        ${missing.length ? `<div class="alert alert-warning py-2">${esc(hwWs.maker)}: no backer on at least one side for <strong>${missing.map(hwDuty).join(', ')}</strong>. Openings needing one get none, with a parts-list warning.</div>` : ''}
        ${shown ? `
          <div class="border rounded mb-3 table-responsive">
            <table class="table table-borderless table-vcenter hwws-grid mb-0">
              <thead><tr><th>${esc(hwDuty(hwWs.series))} backers</th>${HW_SIDES.map(([, label]) => `<th class="w-1">${label}</th>`).join('')}<th>Notes</th><th></th></tr></thead>
              <tbody>${shown}</tbody>
            </table>
          </div>` : `<p class="text-muted">This item has no ${esc(hwWs.maker)} ${esc(hwDuty(hwWs.series))} backers.
            ${copyFrom.map(x => `<button type="button" class="btn btn-sm btn-outline-secondary ms-1" onclick="hwWsCopyFrom('${x}')"><i class="ti ti-copy me-1"></i>Copy ${esc(hwDuty(x))}'s</button>`).join('')}</p>`}
        ${manage ? `
          <input type="search" class="form-control form-control-sm" id="hwws-add" placeholder="Add ${esc(hwWs.maker)} ${esc(hwDuty(hwWs.series))} backer: search PN or description…" autocomplete="off"
            oninput="hwWsSearchBackers(this.value)" onfocus="hwWsSearchBackers(this.value)">
          <div class="list-group hwws-results mt-1" id="hwws-results"></div>` : ''}
      </div>
      ${manage ? `
      <div class="card-footer d-flex gap-2 align-items-center">
        <span class="me-auto small text-warning" id="hwws-dirty"></span>
        <button type="button" class="btn btn-sm" id="hwws-discard" onclick="hwWsLoad(hwWs.itemId)">Discard</button>
        <button type="button" class="btn btn-sm btn-primary" id="hwws-save" onclick="hwWsSave()">Save backers</button>
      </div>` : ''}`;

    panel.querySelector('.hwws-body').scrollTop = scrollTop;
    if (focusIndex >= 0) focusables()[focusIndex]?.focus({ preventScroll: true });
    hwWsUpdateDirty();
  }

  function hwWsUpdateDirty() {
    const label = document.getElementById('hwws-dirty');
    if (!label) return;
    const dirty = hwWsIsDirty();
    label.textContent = dirty ? 'Unsaved changes' : '';
    document.getElementById('hwws-save').disabled = !dirty || hwWs.saving;
    document.getElementById('hwws-discard').disabled = !dirty || hwWs.saving;
  }

  // Typing only updates the draft; the full re-render waits for `change` so the cursor isn't disturbed.
  function hwWsSetQty(input, gi, side) {
    const lines = hwWs.groups[gi].lines;
    if (!lines[side]) {
      // A newly filled side picks up the note the other side already has.
      const other = HW_SIDES.map(([s]) => lines[s]).find(hwWsFilled);
      lines[side] = { qty: '', notes: other?.notes ?? null };
    }
    lines[side].qty = input.value;
    hwWsUpdateDirty();
  }

  function hwWsSetNotes(gi, value) {
    Object.values(hwWs.groups[gi].lines).filter(Boolean).forEach(cell => { cell.notes = value || null; });
    hwWsRender();
  }

  // Start an empty duty from another duty's backers, to adjust from there.
  function hwWsCopyFrom(series) {
    hwWs.groups.filter(g => g.manufacturer === hwWs.maker && g.series === series).forEach(g => {
      const copy = hwWsNewGroup(g.manufacturer, hwWs.series, g.backer_id, g.pn, g.description, g.hand);
      HW_SIDES.forEach(([side]) => { copy.lines[side] = g.lines[side] ? { ...g.lines[side] } : null; });
      hwWs.groups.push(copy);
    });
    hwWsRender();
  }

  function hwWsChangeBacker(gi, backerId) {
    // Picking a different backer drops any custom PN/description that belonged to the old one.
    Object.assign(hwWs.groups[gi], { backer_id: backerId ? Number(backerId) : null, pn: null, description: null });
    hwWsRender();
  }

  function hwWsSetHand(gi, hand) {
    hwWs.groups[gi].hand = hand || null;
    hwWsRender();
  }

  function hwWsRemoveGroup(gi) {
    hwWs.groups.splice(gi, 1);
    hwWsRender();
  }

  function hwWsSetMaker(maker) {
    hwWs.maker = maker;
    hwWsRender();
  }

  function hwWsSetSeries(series) {
    hwWs.series = series;
    hwWsRender();
  }

  // This manufacturer's backers first; others stay available (e.g. a stocked Tubelite part).
  function hwWsSortedBackers(maker) {
    return hwBackers.slice().sort((a, b) => (b.manufacturer === maker) - (a.manufacturer === maker));
  }

  function hwWsSearchBackers(query) {
    const box = document.getElementById('hwws-results');
    if (!box) return;
    const q = query.trim();
    const used = new Set(hwWs.groups.filter(g => g.manufacturer === hwWs.maker && g.series === hwWs.series).map(g => Number(g.backer_id)));
    const matches = hwWsSortedBackers(hwWs.maker).filter(b => b.active && !used.has(b.id) && fdSearch.match(q, [b.pn, b.description].join(' ')));
    box.innerHTML = matches.map(b => `
        <button type="button" class="list-group-item list-group-item-action py-1" onclick="hwWsAddBacker(${b.id})"><strong>${esc(b.pn)}</strong> <span class="text-muted">${esc(b.description || '')}</span>${b.manufacturer !== hwWs.maker ? ` <span class="badge bg-secondary-lt">${esc(b.manufacturer)}</span>` : ''}</button>`).join('')
      + `<button type="button" class="list-group-item list-group-item-action py-1 text-primary" onclick="hwWsCreateBacker()"><i class="ti ti-plus me-1"></i>Create new backer${q ? ` “${esc(q)}”` : ''}</button>`;
  }

  function hwWsAddBacker(backerId) {
    hwWs.groups.push(hwWsNewGroup(hwWs.maker, hwWs.series, backerId));
    document.getElementById('hwws-add').value = '';
    document.getElementById('hwws-results').innerHTML = '';
    hwWsRender();
    const added = Array.from(document.querySelectorAll('#hwws-panel .hwws-line')).pop();
    added?.querySelector('input[type=number]')?.focus();
  }

  function hwWsCreateBacker() {
    const q = document.getElementById('hwws-add').value.trim();
    hwBackerOpenModal();
    hwWs.addAfterCreate = hwWs.itemId;
    document.getElementById('hwlib-backer-pn').value = q;
    document.getElementById('hwlib-backer-manufacturer').value = hwWs.maker;
  }

  function hwWsEditBacker(backerId) { hwBackerOpenModal(backerId); }

  async function hwWsSave() {
    const inputs = Array.from(document.querySelectorAll('#hwws-panel .hwws-grid input[type=number]'));
    const bad = inputs.find(el => !el.validity.valid && (el.validity.badInput || el.validity.rangeUnderflow));
    if (bad) { showNotification('Quantities must be numbers of zero or more.', 'warning'); bad.focus(); return; }
    for (const g of hwWs.groups) {
      const filled = HW_SIDES.some(([side]) => hwWsFilled(g.lines[side]));
      const name = hwWsRowPn(g);
      const where = `${g.manufacturer} ${hwDuty(g.series)}`;
      const problem = !filled ? `Enter a door or frame quantity for ${name || 'the new backer'} (${where}), or remove it.`
        : (!g.backer_id && !g.pn ? `Select a backer, or remove the empty one (${where}).` : '');
      if (problem) { hwWs.maker = g.manufacturer; hwWsSetSeries(g.series); showNotification(problem, 'warning'); return; }
    }
    const itemId = hwWs.itemId;
    hwWs.saving = true;
    hwWsUpdateDirty();
    try {
      await authenticatedFetch(`/config/hwlib-items/${itemId}/backers`, { method: 'PUT', body: JSON.stringify({ backers: hwWsCollect() }) });
      hwWs.original = hwWsSnapshot();
      await hwlibAdminInit();
      showNotification('Backers saved', 'success');
    } catch (err) {
      showNotification(err.message, 'danger');
    } finally {
      hwWs.saving = false;
      hwWsUpdateDirty();
    }
  }

  // From the backer library's "Used by" list: jump to that item in the workspace.
  function hwWsOpenItem(itemId) {
    if (!hwWsSelect(itemId)) return;
    document.querySelector('a[href="#hwlib-tab-items"]').click();
    document.querySelector(`#hwlib-item-tbody tr[data-item-id="${itemId}"]`)?.scrollIntoView({ block: 'nearest' });
  }

  window.addEventListener('beforeunload', e => {
    if (hwWsIsDirty() || hwBkIsDirty()) { e.preventDefault(); e.returnValue = ''; }
  });

  // ---- Item documents ----
  const HW_DOC_TYPES = { template: 'Template', instructions: 'Instructions', parts_manual: 'Parts manual', spec_sheet: 'Spec sheet', other: 'Other' };

  function hwItemRenderDocs(docs) {
    const fmt = n => n == null ? '' : n < 1048576 ? Math.max(1, Math.round(n / 1024)) + ' KB' : (n / 1048576).toFixed(1) + ' MB';
    document.getElementById('hwlib-item-docs').innerHTML = (docs || []).map(d => `
      <div class="d-flex align-items-center gap-2 mb-1">
        <span class="badge bg-blue-lt">${esc(HW_DOC_TYPES[d.doc_type] || d.doc_type)}</span>
        <a href="${esc(d.url)}" target="_blank" rel="noopener">${esc(d.title)}</a>
        <span class="text-muted small">${esc(d.file_name)} ${fmt(d.file_size)}</span>
        ${/\.pdf$/i.test(d.file_path) ? `<label class="form-check mb-0 ms-auto text-nowrap" title="Print this document with the fabrication package">
          <input class="form-check-input" type="checkbox" ${d.print_with_package ? 'checked' : ''} onchange="hwItemSetDocPrint(${d.id}, this)"><span class="form-check-label small">Print with package</span></label>` : '<span class="ms-auto"></span>'}
        <button type="button" class="btn btn-sm btn-icon text-danger" title="Delete" onclick="hwItemDeleteDoc(${d.id})"><i class="ti ti-trash"></i></button>
      </div>`).join('') || '<div class="text-muted small">No documents yet.</div>';
  }
  function hwItemSetDocs(itemId, docs) {
    const it = hwFindItem(itemId);
    if (it) it.documents = docs;
    hwItemRenderDocs(docs);
  }
  async function hwItemUploadDoc() {
    const itemId = document.getElementById('hwlib-item-id').value;
    const file = document.getElementById('hwlib-doc-file').files[0];
    if (!itemId || !file) { showNotification('Choose a file to upload.', 'warning'); return; }
    const fd = new FormData();
    fd.append('file', file);
    fd.append('doc_type', document.getElementById('hwlib-doc-type').value);
    const title = document.getElementById('hwlib-doc-title').value.trim();
    if (title) fd.append('title', title);
    const btn = document.getElementById('hwlib-doc-upload');
    btn.disabled = true;
    try {
      const r = await authenticatedUpload(`/config/hwlib-items/${itemId}/documents`, fd);
      const data = await r.json().catch(() => ({}));
      if (!r.ok) { showNotification(data.message || Object.values(data.errors || {}).flat().join(' ') || 'Upload failed', 'danger'); return; }
      hwItemSetDocs(itemId, data.documents);
      document.getElementById('hwlib-doc-file').value = '';
      document.getElementById('hwlib-doc-title').value = '';
    } catch (err) { showNotification(err.message, 'danger'); }
    finally { btn.disabled = false; }
  }
  async function hwItemSetDocPrint(docId, box) {
    const itemId = document.getElementById('hwlib-item-id').value;
    const doc = (hwFindItem(itemId)?.documents || []).find(d => d.id === docId);
    if (!doc) return;
    box.disabled = true;
    try {
      const res = await authenticatedFetch(`/config/hwlib-item-documents/${docId}`, {
        method: 'PUT', body: JSON.stringify({ doc_type: doc.doc_type, title: doc.title, print_with_package: box.checked }),
      });
      hwItemSetDocs(itemId, res.documents);
    } catch (err) { box.checked = !box.checked; box.disabled = false; showNotification(err.message, 'danger'); }
  }
  async function hwItemDeleteDoc(docId) {
    if (!confirm('Delete this document?')) return;
    const itemId = document.getElementById('hwlib-item-id').value;
    try {
      const res = await authenticatedFetch(`/config/hwlib-item-documents/${docId}`, { method: 'DELETE' });
      hwItemSetDocs(itemId, res.documents);
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  function hwItemOpenModal(id) {
    const i = id ? hwFindItem(id) : null;
    document.getElementById('hwlib-item-id').value = id || '';
    document.getElementById('hwlib-item-category').innerHTML = hwCategories.map(c => `<option value="${c.id}" ${i?.category_id == c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
    hwItemPopulateSubcategorySelect(i?.category_id, i?.subcategory_id);
    document.getElementById('hwlib-item-name').value = i?.name || '';
    document.getElementById('hwlib-item-pn').value = i?.pn || '';
    fillManufacturerSelect(document.getElementById('hwlib-item-manufacturer'), hwItems, i?.manufacturer);
    document.getElementById('hwlib-item-model').value = i?.model_number || '';
    document.getElementById('hwlib-item-notes').value = i?.notes || '';
    document.getElementById('hwlib-item-minwidth').value = i?.min_width ?? '';
    document.getElementById('hwlib-item-maxwidth').value = i?.max_width ?? '';
    document.getElementById('hwlib-item-minheight').value = i?.min_height ?? '';
    document.getElementById('hwlib-item-maxheight').value = i?.max_height ?? '';
    document.getElementById('hwlib-item-active').checked = i ? !!i.active : true;
    document.getElementById('hwlib-item-needsreview').checked = !!i?.needs_review;
    document.getElementById('hwlib-item-vosstandard').checked = !!i?.vos_standard;
    document.getElementById('hwlib-item-fieldinstall').checked = !!i?.field_install;
    document.getElementById('hwlib-item-byothers').checked = !!i?.by_others;
    document.getElementById('hwlib-item-handed').checked = !!i?.handed;
    document.getElementById('hwlib-item-pushpull').value = i?.push_pull || '';
    document.querySelectorAll('.hwlib-item-striketype').forEach(cb => { cb.checked = (i?.strike_types || []).includes(cb.value); });

    const itemOptions = (excludeId, keep = x => true) => hwItems.filter(x => x.id != excludeId && keep(x)).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
    // Only items in the Strike category can be a default strike.
    const isStrike = x => hwFindCategory(x.category_id)?.name === 'Strike';
    document.getElementById('hwlib-item-strike').innerHTML = '<option value="">— none —</option>' + itemOptions(id, isStrike);
    document.getElementById('hwlib-item-strike').value = i?.default_strike_item_id || '';
    document.getElementById('hwlib-item-cover').innerHTML = '<option value="">— none —</option>' + itemOptions(id);
    document.getElementById('hwlib-item-cover').value = i?.default_cover_item_id || '';

    hwItemRenderValueInputs();
    hwItemRenderFunctionInputs(i);

    document.getElementById('hwlib-item-docs-new').style.display = id ? 'none' : '';
    document.getElementById('hwlib-item-docs-wrap').style.display = id ? '' : 'none';
    document.getElementById('hwlib-doc-file').value = '';
    document.getElementById('hwlib-doc-title').value = '';
    hwItemRenderDocs(i?.documents);

    showModal(document.getElementById('hwlib-item-modal'));
  }

  document.getElementById('hwlib-item-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-item-id').value;
    const payload = {
      category_id: document.getElementById('hwlib-item-category').value,
      subcategory_id: document.getElementById('hwlib-item-subcategory').value || null,
      name: document.getElementById('hwlib-item-name').value,
      pn: document.getElementById('hwlib-item-pn').value || null,
      manufacturer: document.getElementById('hwlib-item-manufacturer').value || null,
      model_number: document.getElementById('hwlib-item-model').value || null,
      notes: document.getElementById('hwlib-item-notes').value || null,
      min_width: document.getElementById('hwlib-item-minwidth').value || null,
      max_width: document.getElementById('hwlib-item-maxwidth').value || null,
      min_height: document.getElementById('hwlib-item-minheight').value || null,
      max_height: document.getElementById('hwlib-item-maxheight').value || null,
      active: document.getElementById('hwlib-item-active').checked,
      needs_review: document.getElementById('hwlib-item-needsreview').checked,
      vos_standard: document.getElementById('hwlib-item-vosstandard').checked,
      field_install: document.getElementById('hwlib-item-fieldinstall').checked,
      by_others: document.getElementById('hwlib-item-byothers').checked,
      handed: document.getElementById('hwlib-item-handed').checked,
      push_pull: hwCategoryHasSides(document.getElementById('hwlib-item-category').value) ? (document.getElementById('hwlib-item-pushpull').value || null) : null,
      default_strike_item_id: document.getElementById('hwlib-item-strike').value || null,
      default_cover_item_id: document.getElementById('hwlib-item-cover').value || null,
      strike_types: hwFindCategory(document.getElementById('hwlib-item-category').value)?.name === 'Strike'
        ? [...document.querySelectorAll('.hwlib-item-striketype:checked')].map(cb => cb.value) : null,
      finishes: [],
    };
    try {
      const res = await authenticatedFetch(id ? `/config/hwlib-items/${id}` : '/config/hwlib-items', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      const itemId = id || res.item.id;
      await authenticatedFetch(`/config/hwlib-items/${itemId}/values`, {
        method: 'PUT', body: JSON.stringify({ values: hwItemCollectValues() }),
      });
      await authenticatedFetch(`/config/hwlib-items/${itemId}/functions`, {
        method: 'PUT', body: JSON.stringify({ function_ids: hwItemCollectFunctions() }),
      });
      hideModal(document.getElementById('hwlib-item-modal'));
      await hwlibAdminInit();
      // A new item opens in the workspace, ready for its backers.
      if (!id) hwWsSelect(Number(itemId));
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  async function hwItemDelete(id) {
    if (!confirm('Delete this item?')) return;
    try { await authenticatedFetch(`/config/hwlib-items/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Backers ----
  function hwBackerRender() {
    document.getElementById('hwlib-backer-tbody').innerHTML = hwtApply('backer', hwBackers).map(b => {
      const pns = (b.fasteners || []).map(f => hwFindFastener(f.fastener_id)?.pn).filter(Boolean);
      const used = hwWsItemsUsing(b.id).length;
      return `
      <tr class="hwws-row ${hwBkIs('backer', b.id) ? 'table-active' : ''}" data-bk="backer-${b.id}" onclick="hwBkSelect('backer', ${b.id})">
        <td>
          <a href="#" class="text-reset fw-medium" onclick="event.preventDefault()">${esc(b.pn)}</a>
          <div class="text-muted small">${[b.description, b.manufacturer].filter(Boolean).map(esc).join(' · ')}</div>
          ${b.active ? '' : '<span class="badge bg-secondary-lt">inactive</span>'}
        </td>
        <td>${pns.length ? `<span title="${esc(pns.join(', '))}">${esc(pns.slice(0, 2).join(', '))}${pns.length > 2 ? ` +${pns.length - 2}` : ''}</span>` : '<span class="text-muted small">none</span>'}</td>
        <td class="small text-nowrap">${used ? `${used} item${used === 1 ? '' : 's'}` : '<span class="text-muted">not used</span>'}</td>
      </tr>`;
    }).join('') || '<tr><td colspan="3" class="text-muted">No backers match.</td></tr>';
  }

  // ---- Backers & Fasteners workspace: the selected backer's fasteners, or where the selected fastener is used ----
  const hwBk = { type: null, id: null, rows: [], original: '[]', saving: false, addAfterCreate: null };

  function hwBkIs(type, id) { return hwBk.type === type && hwBk.id == id; }
  function hwBkIsDirty() { return hwBk.type === 'backer' && JSON.stringify(hwBk.rows) !== hwBk.original; }
  function hwBkFind() { return hwBk.type === 'backer' ? hwFindBacker(hwBk.id) : hwBk.type === 'fastener' ? hwFindFastener(hwBk.id) : null; }
  function hwBkBackersUsing(fastenerId) { return hwBackers.filter(b => (b.fasteners || []).some(f => f.fastener_id == fastenerId)); }

  function hwBkLoad(type, id) {
    Object.assign(hwBk, { type, id });
    const record = hwBkFind();
    if (!record) Object.assign(hwBk, { type: null, id: null });
    hwBk.rows = hwBk.type === 'backer' ? (record.fasteners || []).map(f => ({ fastener_id: f.fastener_id, qty: String(parseFloat(f.qty)), notes: f.notes || null })) : [];
    hwBk.original = JSON.stringify(hwBk.rows);
    hwBkRender();
    document.querySelectorAll('#hwlib-tab-backers tr.hwws-row').forEach(tr => tr.classList.toggle('table-active', tr.dataset.bk === `${hwBk.type}-${hwBk.id}`));
  }

  function hwBkSelect(type, id) {
    if (hwBkIs(type, id)) return;
    if (hwBkIsDirty() && !confirm(`Discard unsaved fastener changes for "${hwBkFind()?.pn || 'this backer'}"?`)) return;
    hwBkLoad(type, id);
    if (window.innerWidth < 1200) document.getElementById('hwbk-panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // Called after the library reloads: keep unsaved edits, otherwise show the fresh data.
  function hwBkRefresh() {
    if (hwBkIsDirty() && hwBkFind()) hwBkRender();
    else hwBkLoad(hwBk.type, hwBk.id);
  }

  function hwBkRender() {
    const panel = document.getElementById('hwbk-panel');
    const record = hwBkFind();
    if (!record) {
      panel.innerHTML = '<div class="card-body text-muted">Select a backer to see and edit its fasteners, or a fastener to see where it is used.</div>';
      return;
    }
    const manage = hwWsCanManage(), isBacker = hwBk.type === 'backer';
    const length = isBacker && record.length != null ? `${parseFloat(record.length)}" long` : '';
    const subtitle = [record.description, record.manufacturer, length, record.active ? '' : 'inactive', record.notes].filter(Boolean).map(esc).join(' · ');
    const edit = isBacker ? `hwBackerOpenModal(${record.id}, true)` : `hwFastenerOpenModal(${record.id})`;
    const remove = isBacker ? `hwBackerDelete(${record.id})` : `hwFastenerDelete(${record.id})`;
    panel.innerHTML = `
      <div class="card-header">
        <div>
          <h3 class="card-title">${esc(record.pn)}</h3>
          <div class="text-muted small">${subtitle}</div>
        </div>
        <div class="card-actions">
          ${manage ? `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="${edit}"><i class="ti ti-pencil me-1"></i>Edit details</button>
          <button type="button" class="btn btn-sm btn-icon text-danger" title="Delete ${hwBk.type}" aria-label="Delete ${hwBk.type}" onclick="${remove}"><i class="ti ti-trash"></i></button>` : ''}
        </div>
      </div>
      <div class="card-body hwws-body">${isBacker ? hwBkBackerHtml(record, manage) : hwBkFastenerHtml(record)}</div>
      ${isBacker && manage ? `
      <div class="card-footer d-flex gap-2 align-items-center">
        <span class="me-auto small text-warning" id="hwbk-dirty"></span>
        <button type="button" class="btn btn-sm" id="hwbk-discard" onclick="hwBkLoad(hwBk.type, hwBk.id)">Discard</button>
        <button type="button" class="btn btn-sm btn-primary" id="hwbk-save" onclick="hwBkSave()">Save fasteners</button>
      </div>` : ''}`;
    hwBkUpdateDirty();
  }

  function hwBkBackerHtml(backer, manage) {
    const disabled = manage ? '' : 'disabled';
    const items = hwWsItemsUsing(backer.id);
    return `
      <h4>Fasteners per backer</h4>
      ${hwBk.rows.length ? `<div class="border rounded mb-3 table-responsive"><table class="table table-borderless table-vcenter hwws-grid mb-0">
        <thead><tr><th>Fastener</th><th style="width:7rem">Quantity</th><th>Notes</th><th></th></tr></thead>
        <tbody>${hwBk.rows.map((row, i) => {
          const f = hwFindFastener(row.fastener_id);
          return `<tr>
            <td><strong>${esc(f?.pn || '?')}</strong><div class="text-muted small">${esc(f?.description || '')}</div></td>
            <td><input type="number" step="any" min="0" class="form-control form-control-sm hw-qty" aria-label="${esc(f?.pn || '')} quantity" value="${esc(row.qty)}" oninput="hwBkSet(${i}, 'qty', this.value)" ${disabled}></td>
            <td><input type="text" class="form-control form-control-sm" aria-label="${esc(f?.pn || '')} notes" placeholder="notes" value="${esc(row.notes || '')}" oninput="hwBkSet(${i}, 'notes', this.value || null)" ${disabled}></td>
            <td class="w-1">${manage ? `<button type="button" class="btn btn-sm btn-icon text-danger" title="Remove from this backer" aria-label="Remove ${esc(f?.pn || '')} from this backer" onclick="hwBkRemove(${i})"><i class="ti ti-trash"></i></button>` : ''}</td>
          </tr>`;
        }).join('')}</tbody></table></div>` : '<p class="text-muted">This backer has no fasteners.</p>'}
      ${manage ? `
        <input type="search" class="form-control form-control-sm" id="hwbk-add" placeholder="Add fastener: search PN or description…" aria-label="Add fastener" autocomplete="off"
          oninput="hwBkSearch(this.value)" onfocus="hwBkSearch(this.value)">
        <div class="list-group hwws-results mt-1" id="hwbk-results"></div>` : ''}
      <h4 class="mt-4">Used by</h4>
      ${items.map(i => `<a href="#" class="d-block" onclick="event.preventDefault(); hwWsOpenItem(${i.id})">${esc(i.name)}</a>`).join('') || '<p class="text-muted mb-0">No items use this backer.</p>'}`;
  }

  function hwBkFastenerHtml(fastener) {
    return `<h4>Used on</h4>${hwBkBackersUsing(fastener.id).map(b => `<div><a href="#" onclick="event.preventDefault(); hwBkSelect('backer', ${b.id})">${esc(b.pn)}</a>
      <span class="text-muted">${esc(b.description || '')} · ${parseFloat(b.fasteners.find(f => f.fastener_id == fastener.id).qty)} per backer</span></div>`).join('') || '<p class="text-muted mb-0">No backers use this fastener.</p>'}`;
  }

  function hwBkUpdateDirty() {
    const label = document.getElementById('hwbk-dirty');
    if (!label) return;
    const dirty = hwBkIsDirty();
    label.textContent = dirty ? 'Unsaved changes' : '';
    document.getElementById('hwbk-save').disabled = !dirty || hwBk.saving;
    document.getElementById('hwbk-discard').disabled = !dirty || hwBk.saving;
  }

  function hwBkSet(i, field, value) { hwBk.rows[i][field] = value; hwBkUpdateDirty(); }
  function hwBkRemove(i) { hwBk.rows.splice(i, 1); hwBkRender(); }

  function hwBkSearch(query) {
    const q = query.trim(), used = new Set(hwBk.rows.map(r => Number(r.fastener_id)));
    document.getElementById('hwbk-results').innerHTML = hwFasteners.filter(f => f.active && !used.has(f.id) && fdSearch.match(q, [f.pn, f.description].join(' '))).map(f => `
        <button type="button" class="list-group-item list-group-item-action py-1" onclick="hwBkAdd(${f.id})"><strong>${esc(f.pn)}</strong> <span class="text-muted">${esc(f.description || '')}</span></button>`).join('')
      + `<button type="button" class="list-group-item list-group-item-action py-1 text-primary" onclick="hwBkCreate()"><i class="ti ti-plus me-1"></i>Create new fastener${q ? ` “${esc(q)}”` : ''}</button>`;
  }

  function hwBkAdd(fastenerId) {
    hwBk.rows.push({ fastener_id: fastenerId, qty: '1', notes: null });
    hwBkRender();
    Array.from(document.querySelectorAll('#hwbk-panel .hwws-grid input[type=number]')).pop()?.select();
  }

  function hwBkCreate() {
    const q = document.getElementById('hwbk-add').value.trim();
    hwFastenerOpenModal();
    hwBk.addAfterCreate = hwBk.id;
    document.getElementById('hwlib-fastener-pn').value = q;
  }

  async function hwBkSave() {
    const bad = hwBk.rows.findIndex(r => !(parseFloat(r.qty) > 0));
    if (bad >= 0) {
      showNotification('Each fastener needs a quantity above zero.', 'warning');
      document.querySelectorAll('#hwbk-panel .hwws-grid input[type=number]')[bad].focus();
      return;
    }
    hwBk.saving = true;
    hwBkUpdateDirty();
    try {
      await authenticatedFetch(`/config/hwlib-backers/${hwBk.id}/fasteners`, { method: 'PUT', body: JSON.stringify({ fasteners: hwBk.rows.map(r => ({ ...r, qty: parseFloat(r.qty) })) }) });
      hwBk.original = JSON.stringify(hwBk.rows);
      await hwlibAdminInit();
      showNotification('Fasteners saved', 'success');
    } catch (err) {
      showNotification(err.message, 'danger');
    } finally {
      hwBk.saving = false;
      hwBkUpdateDirty();
    }
  }

  function hwBackerFastenerRowHtml(row) {
    const fastenerOptions = hwFasteners.map(f => `<option value="${f.id}" ${row?.fastener_id == f.id ? 'selected' : ''}>${esc(f.pn)} — ${esc(f.description || '')}</option>`).join('');
    return `
      <div class="row g-2 align-items-center mb-2 hwlib-backer-fastener-row">
        <div class="col-md-6"><select class="form-select form-select-sm hwlib-bf-fastener"><option value="">— select —</option>${fastenerOptions}</select></div>
        <div class="col-md-3"><input type="number" step="any" min="0" class="form-control form-control-sm hwlib-bf-qty hw-qty" placeholder="qty" value="${row?.qty ?? 1}"></div>
        <div class="col-md-2"><input type="text" class="form-control form-control-sm hwlib-bf-notes" placeholder="notes" value="${esc(row?.notes || '')}"></div>
        <div class="col-md-1"><button type="button" class="btn btn-sm btn-icon text-danger" onclick="this.closest('.hwlib-backer-fastener-row').remove()"><i class="ti ti-x"></i></button></div>
      </div>`;
  }

  function hwBackerAddFastenerRow(row) {
    document.getElementById('hwlib-backer-fasteners').insertAdjacentHTML('beforeend', hwBackerFastenerRowHtml(row));
  }

  function hwBackerCollectFasteners() {
    return Array.from(document.querySelectorAll('.hwlib-backer-fastener-row'))
      .map(row => ({
        fastener_id: row.querySelector('.hwlib-bf-fastener').value,
        qty: parseFloat(row.querySelector('.hwlib-bf-qty').value || 0),
        notes: row.querySelector('.hwlib-bf-notes').value || null,
      }))
      .filter(r => r.fastener_id);
  }

  // `detailsOnly` leaves the fasteners to the Backers & Fasteners workspace.
  function hwBackerOpenModal(id, detailsOnly = false) {
    hwWs.addAfterCreate = null;
    document.getElementById('hwlib-backer-fasteners-wrap').hidden = detailsOnly;
    const b = id ? hwFindBacker(id) : null;
    document.getElementById('hwlib-backer-id').value = id || '';
    document.getElementById('hwlib-backer-pn').value = b?.pn || '';
    document.getElementById('hwlib-backer-manufacturer').value = b?.manufacturer || HW_MAKERS[0];
    document.getElementById('hwlib-backer-description').value = b?.description || '';
    document.getElementById('hwlib-backer-length').value = b?.length != null ? parseFloat(b.length) : '';
    document.getElementById('hwlib-backer-notes').value = b?.notes || '';
    document.getElementById('hwlib-backer-active').checked = b ? !!b.active : true;

    document.getElementById('hwlib-backer-fasteners').innerHTML = '';
    (b?.fasteners || []).forEach(row => hwBackerAddFastenerRow({ fastener_id: row.fastener_id, qty: row.qty, notes: row.notes }));

    showModal(document.getElementById('hwlib-backer-modal'));
  }

  document.getElementById('hwlib-backer-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-backer-id').value;
    const payload = {
      pn: document.getElementById('hwlib-backer-pn').value,
      manufacturer: document.getElementById('hwlib-backer-manufacturer').value,
      description: document.getElementById('hwlib-backer-description').value || null,
      length: document.getElementById('hwlib-backer-length').value || null,
      notes: document.getElementById('hwlib-backer-notes').value || null,
      active: document.getElementById('hwlib-backer-active').checked,
    };
    try {
      const res = await authenticatedFetch(id ? `/config/hwlib-backers/${id}` : '/config/hwlib-backers', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      const backerId = id || res.backer.id;
      const detailsOnly = document.getElementById('hwlib-backer-fasteners-wrap').hidden;
      if (!detailsOnly) await authenticatedFetch(`/config/hwlib-backers/${backerId}/fasteners`, {
        method: 'PUT', body: JSON.stringify({ fasteners: hwBackerCollectFasteners() }),
      });
      hideModal(document.getElementById('hwlib-backer-modal'));
      const addToItem = hwWs.addAfterCreate;
      hwWs.addAfterCreate = null;
      await hwlibAdminInit();
      if (!id && addToItem !== null && addToItem === hwWs.itemId) hwWsAddBacker(Number(backerId));
      // A new backer opens in the workspace, ready for its fasteners.
      if (!id && detailsOnly) hwBkSelect('backer', Number(backerId));
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  async function hwBackerDelete(id) {
    if (!confirm('Delete this backer?')) return;
    try { await authenticatedFetch(`/config/hwlib-backers/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Fasteners ----
  function hwFastenerRender() {
    document.getElementById('hwlib-fastener-tbody').innerHTML = hwtApply('fastener', hwFasteners).map(f => {
      const used = hwBkBackersUsing(f.id).length;
      return `
      <tr class="hwws-row ${hwBkIs('fastener', f.id) ? 'table-active' : ''}" data-bk="fastener-${f.id}" onclick="hwBkSelect('fastener', ${f.id})">
        <td>
          <a href="#" class="text-reset fw-medium" onclick="event.preventDefault()">${esc(f.pn)}</a>
          <div class="text-muted small">${esc(f.description || '')}</div>
          ${f.active ? '' : '<span class="badge bg-secondary-lt">inactive</span>'}
        </td>
        <td class="small text-nowrap">${used ? `${used} backer${used === 1 ? '' : 's'}` : '<span class="text-muted">not used</span>'}</td>
      </tr>`;
    }).join('') || '<tr><td colspan="2" class="text-muted">No fasteners match.</td></tr>';
  }

  function hwFastenerOpenModal(id) {
    hwBk.addAfterCreate = null;
    const f = id ? hwFindFastener(id) : null;
    document.getElementById('hwlib-fastener-id').value = id || '';
    document.getElementById('hwlib-fastener-pn').value = f?.pn || '';
    document.getElementById('hwlib-fastener-description').value = f?.description || '';
    document.getElementById('hwlib-fastener-notes').value = f?.notes || '';
    document.getElementById('hwlib-fastener-active').checked = f ? !!f.active : true;
    showModal(document.getElementById('hwlib-fastener-modal'));
  }

  document.getElementById('hwlib-fastener-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-fastener-id').value;
    const payload = {
      pn: document.getElementById('hwlib-fastener-pn').value,
      description: document.getElementById('hwlib-fastener-description').value || null,
      notes: document.getElementById('hwlib-fastener-notes').value || null,
      active: document.getElementById('hwlib-fastener-active').checked,
    };
    try {
      const res = await authenticatedFetch(id ? `/config/hwlib-fasteners/${id}` : '/config/hwlib-fasteners', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      hideModal(document.getElementById('hwlib-fastener-modal'));
      const addToBacker = hwBk.addAfterCreate;
      hwBk.addAfterCreate = null;
      await hwlibAdminInit();
      if (!id && addToBacker !== null && hwBkIs('backer', addToBacker)) hwBkAdd(res.fastener.id);
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  async function hwFastenerDelete(id) {
    if (!confirm('Delete this fastener?')) return;
    try { await authenticatedFetch(`/config/hwlib-fasteners/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Sets ----
  // Jobs collapse to their sets, as in the Configurator's entry list.
  const hwSetOpenJobs = new Set();
  let hwSetId = null;

  function hwSetRender() {
    const q = document.getElementById('hwlib-set-search').value.trim();
    const jobs = new Map();
    hwSets.forEach(s => {
      const job = s.business_job || { id: 0, job_number: '', job_name: 'No job' };
      if (!fdSearch.match(q, [job.job_number, job.job_name, s.name, ...(s.set_items || []).flatMap(r => [r.item?.name, r.item?.pn, hwFindCategory(r.item?.category_id)?.name])].join(' '))) return;
      if (!jobs.has(job.id)) jobs.set(job.id, { ...job, sets: [] });
      jobs.get(job.id).sets.push(s);
    });
    const order = (a, b) => String(a ?? '').localeCompare(String(b ?? ''), undefined, { numeric: true });
    const list = [...jobs.values()].sort((a, b) => order(a.job_number, b.job_number));
    document.getElementById('hwlib-set-tree').innerHTML = list.map(j => `
      <details ${q || hwSetOpenJobs.has(j.id) ? 'open' : ''}>
        <summary onclick="hwSetToggleJob(event, ${j.id})"><i class="ti ti-chevron-down text-secondary"></i>
          <span class="flex-fill text-truncate"><strong>${esc(j.job_number)}</strong> <span class="text-muted">${esc(j.job_name)}</span></span>
          <span class="badge bg-secondary-lt">${j.sets.length}</span></summary>
        <div class="hwset-sets">${j.sets.sort((a, b) => order(a.name, b.name)).map(s => `
          <button type="button" class="hwset-row ${s.id === hwSetId ? 'active' : ''}" data-set="${s.id}" onclick="hwSetSelect(${s.id})">
            <span class="flex-fill text-truncate">${esc(s.name)}</span>${s.is_pair ? '<span class="badge bg-azure-lt">Pair</span>' : ''}
            <span class="text-muted small text-nowrap">${(s.set_items || []).length} item${(s.set_items || []).length === 1 ? '' : 's'}</span></button>`).join('')}</div>
      </details>`).join('') || `<div class="text-center text-muted py-4">${hwSets.length ? 'No sets match.' : 'No sets yet.'}</div>`;
    const shown = list.reduce((n, j) => n + j.sets.length, 0);
    document.getElementById('hwlib-set-count').textContent = `${list.length} job${list.length === 1 ? '' : 's'} · ${shown} set${shown === 1 ? '' : 's'}`;
    hwSetRenderPanel();
  }

  function hwSetToggleJob(event, jobId) {
    // Searching opens every match, which isn't a choice to remember.
    if (document.getElementById('hwlib-set-search').value.trim()) return;
    event.currentTarget.parentNode.open ? hwSetOpenJobs.delete(jobId) : hwSetOpenJobs.add(jobId);
  }

  function hwSetOpenAll(open) {
    hwSetOpenJobs.clear();
    if (open) hwSets.forEach(s => hwSetOpenJobs.add(s.business_job?.id || 0));
    hwSetRender();
  }

  function hwSetSelect(id) {
    hwSetId = id;
    document.querySelectorAll('#hwlib-set-tree .hwset-row').forEach(el => el.classList.toggle('active', el.dataset.set == id));
    hwSetRenderPanel();
    if (window.innerWidth < 992) document.getElementById('hwset-panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function hwSetRenderPanel() {
    const panel = document.getElementById('hwset-panel');
    const s = hwSetId ? hwFindSet(hwSetId) : null;
    if (!s) {
      panel.innerHTML = '<div class="card-body text-muted">Select a set to see its hardware. Apply sets to openings from the job\'s dashboard.</div>';
      return;
    }
    const leaf = { active: 'Active leaf', inactive: 'Inactive leaf' };
    const rows = (s.set_items || []).map(r => {
      const prep = (r.values || []).filter(v => (v.value_text ?? '') !== '').length;
      const sub = [hwFindCategory(r.item?.category_id)?.name, r.item?.pn, leaf[r.leaf], prep ? `${prep} prep value${prep === 1 ? '' : 's'}` : '', r.notes].filter(Boolean).map(esc).join(' · ');
      return `<tr><td>${esc(r.item?.name || '')} ${(r.functions || []).map(f => `<span class="badge bg-blue-lt">${esc(f.code)}</span>`).join(' ')}<div class="text-muted small">${sub}</div></td><td class="text-end">${r.quantity}</td></tr>`;
    }).join('');
    panel.innerHTML = `
      <div class="card-header">
        <div>
          <h3 class="card-title">${esc(s.name)}</h3>
          <div class="text-muted small">${[s.business_job?.job_number, s.business_job?.job_name, s.is_pair ? 'Pair' : 'Single', s.notes].filter(Boolean).map(esc).join(' · ')}</div>
        </div>
        <div class="card-actions">
          ${hwWsCanManage() ? `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="hwSetOpenModal(${s.id})"><i class="ti ti-pencil me-1"></i>Edit set</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" title="Make a copy of this set in the same job" onclick="hwSetDuplicate(${s.id})"><i class="ti ti-copy me-1"></i>Duplicate</button>
          <button type="button" class="btn btn-sm btn-icon text-danger" title="Delete set" aria-label="Delete set" onclick="hwSetDelete(${s.id})"><i class="ti ti-trash"></i></button>` : ''}
        </div>
      </div>
      ${rows ? `<div class="table-responsive hwws-body"><table class="table table-sm table-vcenter card-table"><thead><tr><th>Hardware</th><th class="text-end">Qty</th></tr></thead><tbody>${rows}</tbody></table></div>`
        : '<div class="card-body text-muted">This set has no hardware yet.</div>'}`;
  }

  // Set item rows are entered as Category -> Manufacturer -> Part, mirroring
  // the same cascade the Configurator's per-opening hardware picker uses
  // (see fbFilterHwItems in frame.blade.php), plus a per-row function picker
  // once a part is chosen, and a "+ Add new part" quick-add for parts that
  // aren't in the library yet (created with needs_review so it can be found
  // and cleaned up later on the Items tab).
  let hwSiRowSeq = 0;

  function hwSiCategoryOptionsHtml(selectedId) {
    return hwCategories.slice().sort((a, b) => a.name.localeCompare(b.name))
      .map(c => `<option value="${c.id}" ${selectedId == c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
  }

  function hwSiManufacturersForCategory(categoryId) {
    const mfrs = new Set(hwItems.filter(i => i.category_id == categoryId).map(i => i.manufacturer || ''));
    return Array.from(mfrs).sort((a, b) => a.localeCompare(b));
  }

  function hwSiManufacturerOptionsHtml(categoryId, selected) {
    return hwSiManufacturersForCategory(categoryId)
      .map(m => `<option value="${esc(m)}" ${m === (selected || '') ? 'selected' : ''}>${m ? esc(m) : '(none)'}</option>`).join('');
  }

  function hwSiPartsFor(categoryId, manufacturer) {
    return hwItems.filter(i => i.category_id == categoryId && (i.manufacturer || '') === (manufacturer || ''))
      .slice().sort((a, b) => a.name.localeCompare(b.name));
  }

  function hwSiPartOptionsHtml(categoryId, manufacturer, selectedId) {
    const parts = hwSiPartsFor(categoryId, manufacturer);

    return '<option value="">— select part —</option>' + parts.map(i =>
      `<option value="${i.id}" ${selectedId == i.id ? 'selected' : ''}>${esc(i.name)}${i.pn ? ' — ' + esc(i.pn) : ''}${i.needs_review ? ' (needs review)' : ''}</option>`
    ).join('');
  }

  function hwSiRenderFunctions(rowEl, itemId, selectedFunctionIds) {
    const wrap = rowEl.querySelector('.hwlib-si-functions');
    const item = itemId ? hwFindItem(itemId) : null;
    const functions = item?.functions || [];
    if (!functions.length) { wrap.innerHTML = ''; return; }

    const rowUid = rowEl.dataset.rowUid;
    const selected = new Set((selectedFunctionIds || []).map(id => String(id)));
    const byGroup = {};
    functions.forEach(f => { (byGroup[f.group_name || ''] ||= []).push(f); });

    wrap.innerHTML = Object.keys(byGroup).sort().map(group => {
      const groupFns = byGroup[group];
      if (group) {
        const name = `hwsi-func-${rowUid}-${group.replace(/[^a-z0-9]/gi, '_')}`;
        const noneChecked = !groupFns.some(f => selected.has(String(f.id)));

        return `<div class="d-flex flex-wrap gap-2 align-items-center mb-1">
          <span class="text-muted small">${esc(group)}:</span>
          <label class="form-check form-check-inline mb-0"><input class="form-check-input hwlib-si-func-radio" type="radio" name="${name}" value="" ${noneChecked ? 'checked' : ''}><span class="form-check-label small text-muted">None</span></label>
          ${groupFns.map(f => `<label class="form-check form-check-inline mb-0"><input class="form-check-input hwlib-si-func-radio" type="radio" name="${name}" value="${f.id}" ${selected.has(String(f.id)) ? 'checked' : ''}><span class="form-check-label small">${esc(f.code)}</span></label>`).join('')}
        </div>`;
      }

      return `<div class="d-flex flex-wrap gap-2 align-items-center mb-1">
        <span class="text-muted small">Options:</span>
        ${groupFns.map(f => `<label class="form-check form-check-inline mb-0"><input class="form-check-input hwlib-si-func-cb" type="checkbox" value="${f.id}" ${selected.has(String(f.id)) ? 'checked' : ''}><span class="form-check-label small">${esc(f.code)}</span></label>`).join('')}
      </div>`;
    }).join('');
  }

  // Prep-value defaults for one set row: what openings using the set start with. Blank = the item's own
  // catalog default. Calculated variables are formulas (nothing to set); a degree matrix gets one cell per
  // opening angle, with the item's catalog value as each cell's placeholder.
  function hwSiRenderValues(rowEl, itemId, rowValues) {
    const wrap = rowEl.querySelector('.hwlib-si-values');
    const item = itemId ? hwFindItem(itemId) : null;
    const catVars = (item ? hwVarsForSide(item.category_id, item.push_pull) : [])
      .map(cv => hwFindVariable(cv.id) || cv).filter(v => v && !v.is_calculated);
    if (!catVars.length) { wrap.innerHTML = ''; return; }

    const mine = new Map((rowValues || []).map(v => [Number(v.variable_id), v.value_text]));
    const itemDefaults = new Map((item.values || []).map(v => [Number(v.variable_id), v.value_text]));
    const setCount = catVars.filter(v => (mine.get(v.id) ?? '') !== '').length;

    const field = v => {
      const cur = mine.get(v.id) ?? '';
      const def = itemDefaults.get(v.id);
      const ph = def !== undefined && v.var_type !== 'degree_matrix' ? `item: ${def}` : 'item default';
      let input;
      if (v.var_type === 'degree_matrix') {
        input = hwMatrixGridHtml(`data-var-id="${v.id}"`, hwParseMatrix(cur), hwParseMatrix(def), 'hwlib-si-val');
      } else if (v.var_type === 'boolean') {
        input = `<select class="form-select form-select-sm hwlib-si-val" data-var-id="${v.id}"><option value="">${esc(ph)}</option><option value="true" ${cur === 'true' ? 'selected' : ''}>Yes</option><option value="false" ${cur === 'false' ? 'selected' : ''}>No</option></select>`;
      } else if (v.var_type === 'select') {
        input = `<select class="form-select form-select-sm hwlib-si-val" data-var-id="${v.id}"><option value="">${esc(ph)}</option>${(v.options || []).map(o => `<option value="${esc(o)}" ${cur === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}</select>`;
      } else {
        input = `<input type="${v.var_type === 'number' ? 'number' : 'text'}" ${v.var_type === 'number' ? 'step="any"' : ''} class="form-control form-control-sm hwlib-si-val" data-var-id="${v.id}" value="${esc(cur)}" placeholder="${esc(ph)}">`;
      }
      return `<div class="${v.var_type === 'degree_matrix' ? 'col-md-8' : 'col-md-4'}"><label class="form-label small mb-0 text-muted">${esc(v.label)}${v.unit ? ' (' + esc(v.unit) + ')' : ''}</label>${input}</div>`;
    };

    wrap.innerHTML = `<details ${setCount ? 'open' : ''}><summary class="small text-muted" style="cursor:pointer">Prep values ${setCount
        ? `<span class="badge bg-purple-lt">${setCount} changed</span>`
        : '<span class="text-muted">(using part defaults)</span>'}</summary>
      <div class="row g-2 mt-1">${catVars.map(field).join('')}</div></details>`;
  }

  function hwSiOnCategoryChange(selectEl) {
    const rowEl = selectEl.closest('.hwlib-set-item-row');
    const mfrSelect = rowEl.querySelector('.hwlib-si-manufacturer');
    mfrSelect.innerHTML = hwSiManufacturerOptionsHtml(selectEl.value, null);
    hwSiOnManufacturerChange(mfrSelect);
  }

  function hwSiOnManufacturerChange(selectEl) {
    const rowEl = selectEl.closest('.hwlib-set-item-row');
    const categoryId = rowEl.querySelector('.hwlib-si-category').value;
    const partSelect = rowEl.querySelector('.hwlib-si-part');
    partSelect.innerHTML = hwSiPartOptionsHtml(categoryId, selectEl.value, null);
    hwSiOnPartChange(partSelect);
  }

  function hwSiOnPartChange(selectEl) {
    const rowEl = selectEl.closest('.hwlib-set-item-row');
    hwSiRenderFunctions(rowEl, selectEl.value, []);
    hwSiRenderValues(rowEl, selectEl.value, []);
    hwSiRenderCompanions(rowEl, selectEl.value);
  }

  // A newly picked panic asks for its strike and trim; saving adds them to the set as rows of their own.
  function hwSiRenderCompanions(rowEl, itemId) {
    PanicCompanions.render(rowEl.querySelector('.hwlib-si-companions'), itemId ? hwFindItem(itemId) : null,
      hwCategories.map(c => ({ ...c, items: hwItems.filter(i => i.category_id == c.id) })),
      [...document.querySelectorAll('#hwlib-set-items .hwlib-si-part')].map(s => s.value));
  }

  function hwSiToggleQuickAdd(link) {
    const rowEl = link.closest('.hwlib-set-item-row');
    const form = rowEl.querySelector('.hwlib-si-quickadd-form');
    const opening = form.classList.contains('d-none');
    form.classList.toggle('d-none');
    if (opening) {
      fillManufacturerSelect(rowEl.querySelector('.hwlib-si-qa-mfr'), hwItems, rowEl.querySelector('.hwlib-si-manufacturer').value);
      rowEl.querySelector('.hwlib-si-qa-name').focus();
    }
  }

  async function hwSiQuickAddSave(btn) {
    const rowEl = btn.closest('.hwlib-set-item-row');
    const categoryId = rowEl.querySelector('.hwlib-si-category').value;
    const manufacturer = rowEl.querySelector('.hwlib-si-qa-mfr').value.trim();
    const name = rowEl.querySelector('.hwlib-si-qa-name').value.trim();
    const pn = rowEl.querySelector('.hwlib-si-qa-pn').value.trim();
    if (!categoryId) { showNotification('Pick a category first', 'warning'); return; }
    if (!name) { showNotification('Part name is required', 'warning'); return; }
    try {
      const res = await authenticatedFetch('/config/hwlib-items', {
        method: 'POST',
        body: JSON.stringify({ category_id: categoryId, manufacturer: manufacturer || null, name, pn: pn || null, needs_review: true }),
      });
      hwItems.push(res.item);

      const mfrSelect = rowEl.querySelector('.hwlib-si-manufacturer');
      mfrSelect.innerHTML = hwSiManufacturerOptionsHtml(categoryId, res.item.manufacturer);
      const partSelect = rowEl.querySelector('.hwlib-si-part');
      partSelect.innerHTML = hwSiPartOptionsHtml(categoryId, res.item.manufacturer, res.item.id);
      hwSiRenderFunctions(rowEl, res.item.id, []);
      hwSiRenderValues(rowEl, res.item.id, []);
      hwSiRenderCompanions(rowEl, res.item.id);

      rowEl.querySelector('.hwlib-si-quickadd-form').classList.add('d-none');
      rowEl.querySelector('.hwlib-si-qa-mfr').value = '';
      rowEl.querySelector('.hwlib-si-qa-name').value = '';
      rowEl.querySelector('.hwlib-si-qa-pn').value = '';
      showNotification('Part added — flagged for review', 'success');
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  function hwSetItemRowHtml(row) {
    const rowUid = ++hwSiRowSeq;
    const item = row?.item_id ? hwFindItem(row.item_id) : null;
    const categoryId = item?.category_id ?? '';
    const manufacturer = item?.manufacturer ?? '';

    return `
      <div class="border rounded p-2 mb-2 hwlib-set-item-row" data-row-uid="${rowUid}" data-set-item-id="${row?.id ?? ''}">
        <div class="row g-2 align-items-center">
          <div class="col-md-2">
            <select class="form-select form-select-sm hwlib-si-category" data-sort aria-label="Category" onchange="hwSiOnCategoryChange(this)">
              <option value="">— category —</option>${hwSiCategoryOptionsHtml(categoryId)}
            </select>
          </div>
          <div class="col-md-2">
            <select class="form-select form-select-sm hwlib-si-manufacturer" data-sort aria-label="Manufacturer" onchange="hwSiOnManufacturerChange(this)">
              ${categoryId !== '' ? hwSiManufacturerOptionsHtml(categoryId, manufacturer) : '<option value="">— pick a category first —</option>'}
            </select>
          </div>
          <div class="col">
            <select class="form-select form-select-sm hwlib-si-part" data-sort aria-label="Part" onchange="hwSiOnPartChange(this)">
              ${categoryId !== '' ? hwSiPartOptionsHtml(categoryId, manufacturer, row?.item_id) : '<option value="">— select part —</option>'}
            </select>
          </div>
          <div class="col-md-2 hwlib-si-leaf-col">
            <select class="form-select form-select-sm hwlib-si-leaf" aria-label="Leaf" title="Which leaf of the pair this hardware goes on">
              <option value="both" ${!row || row?.leaf === 'both' ? 'selected' : ''}>Both leaves</option>
              <option value="active" ${row?.leaf === 'active' ? 'selected' : ''}>Active leaf</option>
              <option value="inactive" ${row?.leaf === 'inactive' ? 'selected' : ''}>Inactive leaf</option>
            </select>
          </div>
          <div class="col-md-1"><input type="number" min="1" class="form-control form-control-sm hwlib-si-qty" aria-label="Quantity" title="Quantity" value="${row?.quantity ?? 1}"></div>
          <div class="col-auto"><button type="button" class="btn btn-sm btn-icon btn-ghost-danger" title="Remove this hardware" aria-label="Remove this hardware" onclick="hwSetRemoveItemRow(this)"><i class="ti ti-trash"></i></button></div>
          <select class="d-none hwlib-si-series"><option value="Standard" ${!row || row?.series === 'Standard' ? 'selected' : ''}>Standard</option><option value="Thermal" ${row?.series === 'Thermal' ? 'selected' : ''}>Thermal</option><option value="Monumental" ${row?.series === 'Monumental' ? 'selected' : ''}>Monumental</option></select>
        </div>
        <div class="row g-2 align-items-center mt-0">
          <div class="col-md-6"><input type="text" class="form-control form-control-sm hwlib-si-notes" placeholder="Notes for this hardware (optional)" aria-label="Notes" value="${esc(row?.notes || '')}"></div>
          <div class="col text-md-end small">
            <a href="#" class="text-muted" onclick="event.preventDefault(); hwSiToggleQuickAdd(this)"><i class="ti ti-plus"></i> Part not listed? Add it</a>
          </div>
        </div>
        <div class="hwlib-si-quickadd-form d-none mt-2 p-2 rounded bg-body-tertiary">
          <div class="small text-muted mb-1">New part (added to the library and flagged for review):</div>
          <div class="d-flex gap-2 align-items-center">
            <select class="form-select form-select-sm hwlib-si-qa-mfr" aria-label="Manufacturer" style="max-width:200px"></select>
            <input type="text" class="form-control form-control-sm hwlib-si-qa-name" placeholder="Part name" style="max-width:240px">
            <input type="text" class="form-control form-control-sm hwlib-si-qa-pn" placeholder="Part number" style="max-width:160px">
            <button type="button" class="btn btn-sm btn-primary" onclick="hwSiQuickAddSave(this)">Add part</button>
            <button type="button" class="btn btn-sm btn-link text-muted" onclick="hwSiToggleQuickAdd(this)">Cancel</button>
          </div>
        </div>
        <div class="hwlib-si-companions"></div>
        <div class="hwlib-si-functions mt-2"></div>
        <div class="hwlib-si-values mt-1"></div>
      </div>`;
  }

  // Leaf only matters on a pair of doors; on a single door every item is "both", so hide the column.
  function hwSetSyncLeafColumn() {
    const pair = document.getElementById('hwlib-set-ispair').checked;
    document.querySelectorAll('#hwlib-set-modal .hwlib-si-leaf-col').forEach(el => el.classList.toggle('d-none', !pair));
  }

  function hwSetSyncItemsState() {
    const n = document.querySelectorAll('.hwlib-set-item-row').length;
    document.getElementById('hwlib-set-items-count').textContent = n ? `(${n})` : '';
    document.getElementById('hwlib-set-items-empty').classList.toggle('d-none', n > 0);
    document.getElementById('hwlib-set-items-head').classList.toggle('d-md-flex', n > 0);
    hwSetSyncLeafColumn();
  }

  function hwSetRemoveItemRow(btn) {
    btn.closest('.hwlib-set-item-row').remove();
    hwSetSyncItemsState();
  }

  function hwSetAddItemRow(row, focus) {
    document.getElementById('hwlib-set-items').insertAdjacentHTML('beforeend', hwSetItemRowHtml(row));
    const rows = document.querySelectorAll('.hwlib-set-item-row');
    const rowEl = rows[rows.length - 1];
    if (row?.item_id) {
      hwSiRenderFunctions(rowEl, row.item_id, (row.functions || []).map(f => f.id));
      hwSiRenderValues(rowEl, row.item_id, row.values || []);
    }
    hwSetSyncItemsState();
    if (focus) {
      rowEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      rowEl.querySelector('.hwlib-si-category').focus({ preventScroll: true });
    }
  }

  function hwSetCollectItems() {
    const rows = Array.from(document.querySelectorAll('.hwlib-set-item-row'))
      .map(row => {
        const radios = Array.from(row.querySelectorAll('.hwlib-si-func-radio:checked')).map(r => r.value).filter(Boolean);
        const checks = Array.from(row.querySelectorAll('.hwlib-si-func-cb:checked')).map(c => c.value);

        const values = Array.from(row.querySelectorAll('.hwlib-si-val')).map(el => ({
          variable_id: parseInt(el.dataset.varId, 10),
          value_text: el.dataset.matrix ? hwMatrixCollect(el) : el.value,
        })).filter(v => v.value_text !== '' && v.value_text != null);

        return { el: row.querySelector('.hwlib-si-companions'), row: {
          id: row.dataset.setItemId ? parseInt(row.dataset.setItemId, 10) : undefined,
          values,
          item_id: row.querySelector('.hwlib-si-part').value,
          quantity: parseInt(row.querySelector('.hwlib-si-qty').value || 1, 10),
          series: row.querySelector('.hwlib-si-series').value,
          leaf: row.querySelector('.hwlib-si-leaf').value,
          notes: row.querySelector('.hwlib-si-notes').value || null,
          function_ids: [...radios, ...checks].map(v => parseInt(v, 10)),
        } };
      })
      .filter(r => r.row.item_id);
    return PanicCompanions.expand(rows);
  }

  function hwSetOpenModal(id) {
    const s = id ? hwFindSet(id) : null;
    // A new set starts in the selected set's job.
    const jobId = (s || hwFindSet(hwSetId))?.business_job_id;
    document.getElementById('hwlib-set-id').value = id || '';
    document.getElementById('hwlib-set-job').innerHTML = '<option value="">— select —</option>' +
      hwJobs.map(j => `<option value="${j.id}" ${jobId == j.id ? 'selected' : ''}>${esc(j.job_name)} — ${esc(j.job_number)}</option>`).join('');
    document.getElementById('hwlib-set-name').value = s?.name || '';
    document.getElementById('hwlib-set-notes').value = s?.notes || '';
    document.getElementById('hwlib-set-ispair').checked = !!s?.is_pair;

    document.getElementById('hwlib-set-modal-title').textContent = s ? `Edit hardware set ${s.name}` : 'New hardware set';
    document.getElementById('hwlib-set-items').innerHTML = '';
    (s?.set_items || []).forEach(row => hwSetAddItemRow(row));
    hwSetSyncItemsState();

    showModal(document.getElementById('hwlib-set-modal'));
  }

  document.getElementById('hwlib-set-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('hwlib-set-id').value;
    const payload = {
      business_job_id: document.getElementById('hwlib-set-job').value,
      name: document.getElementById('hwlib-set-name').value,
      notes: document.getElementById('hwlib-set-notes').value || null,
      is_pair: document.getElementById('hwlib-set-ispair').checked,
    };
    try {
      const res = await authenticatedFetch(id ? `/config/hwlib-sets/${id}` : '/config/hwlib-sets', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      const setId = id || res.set.id;
      await authenticatedFetch(`/config/hwlib-sets/${setId}/items`, {
        method: 'PUT', body: JSON.stringify({ items: hwSetCollectItems() }),
      });
      hideModal(document.getElementById('hwlib-set-modal'));
      hwSetId = Number(setId);
      hwSetOpenJobs.add(Number(payload.business_job_id));
      await hwlibAdminInit();
    } catch (err) { showNotification(err.message, 'danger'); }
  });

  // Copy a set within its job (items, prep values, functions; not the openings it's applied to),
  // then open the copy so it can be renamed and adjusted.
  async function hwSetDuplicate(id) {
    try {
      const res = await authenticatedFetch(`/config/hwlib-sets/${id}/duplicate`, { method: 'POST', body: '{}' });
      hwSetId = Number(res.set.id);
      hwSetOpenJobs.add(Number(res.set.business_job_id));
      await hwlibAdminInit();
      showNotification(`Created "${res.set.name}" — rename it and adjust as needed`, 'success');
      hwSetOpenModal(hwSetId);
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  async function hwSetDelete(id) {
    if (!confirm('Delete this set?')) return;
    try { await authenticatedFetch(`/config/hwlib-sets/${id}`, { method: 'DELETE' }); await hwlibAdminInit(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }
