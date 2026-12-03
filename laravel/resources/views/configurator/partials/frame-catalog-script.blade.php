  // ==================== Configurator: Frame Catalog ====================
  let cfgTree = [];
  let cfgSelectedSystemId = null; // the system a series is being added to

  async function cfgLoadTree() {
    const data = await authenticatedFetch('/config/catalog/tree');
    cfgTree = data.frame_systems || [];
    cfgRenderCatalog();
  }

  function cfgFindSystem(id) { return cfgTree.find(s => s.id == id); }
  function cfgFindSeries(id) {
    for (const sys of cfgTree) { const s = (sys.series || []).find(x => x.id == id); if (s) return s; }
    return null;
  }

  // Role names the code looks up by exact spelling.
  const CFG_REQUIRED_ROLES = [
    ['Door Head', 'gives the total frame height when there is no transom'],
    ['Lock Jamb Stop', 'gives hardware prep its lock stop measurement'],
  ];

  // Problems worth fixing in one series, each a sentence.
  function cfgSeriesChecks(series) {
    const profiles = series.profiles || [];
    if (!profiles.length) return ['No parts yet.'];
    const roles = new Set(profiles.map(p => p.role_label));
    const checks = CFG_REQUIRED_ROLES.filter(([name]) => !roles.has(name)).map(([name, why]) => `No part named “${name}”, which ${why}.`);
    // A hinge-side jamb also answers to the LH / RH names it takes on a pair.
    const known = new Set(roles);
    profiles.filter(p => p.jamb_side === 'hinge').forEach(p => ['LH', 'RH'].forEach(hand =>
      known.add(/\bhinge\b/i.test(p.role_label) ? p.role_label.replace(/\bhinge\b/i, hand) : `${hand} ${p.role_label}`)));
    const missing = new Set();
    profiles.forEach(p => [p.formula, ...Object.values(p.formula_variants || {})].forEach(formula => (formula || []).forEach(t => {
      if (t.var.startsWith('section:') && !known.has(t.var.slice(8))) missing.add(t.var.slice(8));
      if (t.var === 'if_threshold' && !roles.has('Threshold')) missing.add('Threshold');
    })));
    missing.forEach(name => checks.push(`A cut length uses “${name}”, which isn't in this series, so it counts as 0.`));
    return checks;
  }

  function cfgActionButton(icon, title, onclick, extra = '') {
    return `<button type="button" class="btn btn-sm btn-icon ${extra}" title="${esc(title)}" aria-label="${esc(title)}" onclick="${onclick}" data-permission="configurator.catalog.manage"><i class="ti ti-${icon}"></i></button>`;
  }

  function cfgSeriesRowHtml(s) {
    const checks = cfgSeriesChecks(s);
    return `
      <tr>
        <td class="ps-4"><a href="/config/admin/series/${s.id}">${esc(s.name)}</a> <span class="badge bg-azure-lt ms-1">${esc(s.code)}</span></td>
        <td><span class="badge ${{ Standard: 'bg-secondary-lt', Monumental: 'bg-orange-lt', Thermal: 'bg-cyan-lt' }[s.duty] || 'bg-secondary-lt'}">${esc(HW_DUTY_LABELS[s.duty] || s.duty)}</span></td>
        <td>${(s.profiles || []).length}</td>
        <td>${s.openings_count || 0}</td>
        <td>${checks.length
          ? `<details><summary class="text-warning"><i class="ti ti-alert-triangle me-1"></i>${checks.length} to check</summary>${checks.map(c => `<div class="small text-muted">${esc(c)}</div>`).join('')}</details>`
          : '<i class="ti ti-check text-success" title="No problems found" role="img" aria-label="No problems found"></i>'}</td>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-outline-primary" href="/config/admin/series/${s.id}">Open</a>
          ${cfgActionButton('pencil', 'Edit name, code and duty', `cfgOpenSeriesModal(${s.id})`)}
          ${cfgActionButton('copy', 'Duplicate this series (with its parts, components and fasteners)', `cfgOpenDuplicateSeriesModal(${s.id})`)}
          ${cfgActionButton('trash', 'Delete series', `cfgDeleteSeries(${s.id})`, 'text-danger')}
        </td>
      </tr>`;
  }

  function cfgRenderCatalog() {
    const maker = document.getElementById('cfg-system-filter-manufacturer').value;
    const systems = cfgTree.filter(s => !maker || s.manufacturer === maker)
      .slice().sort((a, b) => a.manufacturer.localeCompare(b.manufacturer) || a.sort_order - b.sort_order || a.name.localeCompare(b.name, undefined, { numeric: true }));
    document.getElementById('cfg-catalog-tbody').innerHTML = systems.map(sys => `
      <tr class="cfg-system-row">
        <td colspan="5"><strong>${esc(sys.name)}</strong> <span class="badge bg-blue-lt ms-1">${esc(sys.code)}</span> <span class="text-muted small ms-2">${esc(sys.manufacturer)}</span></td>
        <td class="text-end text-nowrap">
          <button type="button" class="btn btn-sm btn-ghost-primary" onclick="cfgOpenSeriesModal(null, ${sys.id})" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Series</button>
          ${cfgActionButton('pencil', 'Edit system', `cfgOpenSystemModal(${sys.id})`)}
          ${cfgActionButton('trash', 'Delete system', `cfgDeleteSystem(${sys.id})`, 'text-danger')}
        </td>
      </tr>
      ${(sys.series || []).map(cfgSeriesRowHtml).join('') || '<tr><td colspan="6" class="ps-4 text-muted small">No series yet.</td></tr>'}`).join('')
      || `<tr><td colspan="6" class="text-muted">${cfgTree.length ? 'No frame systems match.' : 'No frame systems yet.'}</td></tr>`;
    applyActionPermissions();
  }

  // ---- Frame System CRUD ----
  function cfgOpenSystemModal(id) {
    const s = id ? cfgFindSystem(id) : null;
    document.getElementById('cfg-system-id').value = id || '';
    document.getElementById('cfg-system-name').value = s?.name || '';
    document.getElementById('cfg-system-code').value = s?.code || '';
    // A new system starts from whatever the list is filtered to.
    document.getElementById('cfg-system-manufacturer').value = s?.manufacturer || document.getElementById('cfg-system-filter-manufacturer').value || 'Tubelite';
    document.getElementById('cfg-system-sort').value = s?.sort_order ?? 0;
    showModal(document.getElementById('cfg-system-modal'));
  }
  document.getElementById('cfg-system-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('cfg-system-id').value;
    const payload = {
      name: document.getElementById('cfg-system-name').value,
      code: document.getElementById('cfg-system-code').value,
      manufacturer: document.getElementById('cfg-system-manufacturer').value,
      sort_order: parseInt(document.getElementById('cfg-system-sort').value || 0, 10),
    };
    try {
      await authenticatedFetch(id ? `/config/frame-systems/${id}` : '/config/frame-systems', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      hideModal(document.getElementById('cfg-system-modal'));
      await cfgLoadTree();
    } catch (err) { showNotification(err.message, 'danger'); }
  });
  async function cfgDeleteSystem(id) {
    if (!confirm('Delete this frame system and everything under it?')) return;
    try { await authenticatedFetch(`/config/frame-systems/${id}`, { method: 'DELETE' }); await cfgLoadTree(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }

  // ---- Frame Series CRUD ----
  // Duplicate: the same modal, prefilled from the source series; saving copies it (and its whole
  // profile / component / fastener tree) into this frame system under the new name and code.
  function cfgOpenDuplicateSeriesModal(id) {
    const s = cfgFindSeries(id);
    if (!s) return;
    cfgOpenSeriesModal(null);
    document.getElementById('cfg-series-dup-from').value = id;
    document.getElementById('cfg-series-modal-title').textContent = 'Duplicate Frame Series';
    document.getElementById('cfg-series-name').value = `${s.name} (copy)`.slice(0, 100);
    document.getElementById('cfg-series-code').value = `${s.code}-COPY`.slice(0, 30);
    document.getElementById('cfg-series-duty').value = s.duty;
    document.getElementById('cfg-series-sort').value = (s.sort_order ?? 0) + 1;
    const hint = document.getElementById('cfg-series-dup-hint');
    const profiles = s.profiles || [];
    const components = profiles.reduce((n, p) => n + (p.components || []).length, 0);
    hint.textContent = `Copies "${s.name}" with its ${profiles.length} profile(s) and ${components} component(s) (and their fasteners) into this frame system. Existing configurations stay on the original series.`;
    hint.classList.remove('d-none');
  }

  function cfgOpenSeriesModal(id, systemId = null) {
    cfgSelectedSystemId = systemId;
    const s = id ? cfgFindSeries(id) : null;
    document.getElementById('cfg-series-dup-from').value = '';
    document.getElementById('cfg-series-dup-hint').classList.add('d-none');
    document.getElementById('cfg-series-modal-title').textContent = 'Frame Series';
    document.getElementById('cfg-series-id').value = id || '';
    document.getElementById('cfg-series-name').value = s?.name || '';
    document.getElementById('cfg-series-code').value = s?.code || '';
    document.getElementById('cfg-series-duty').value = s?.duty || 'Standard';
    document.getElementById('cfg-series-sort').value = s?.sort_order ?? 0;
    showModal(document.getElementById('cfg-series-modal'));
  }
  document.getElementById('cfg-series-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('cfg-series-id').value;
    const payload = {
      frame_system_id: cfgSelectedSystemId,
      name: document.getElementById('cfg-series-name').value,
      code: document.getElementById('cfg-series-code').value,
      duty: document.getElementById('cfg-series-duty').value,
      sort_order: parseInt(document.getElementById('cfg-series-sort').value || 0, 10),
    };
    const dupFrom = document.getElementById('cfg-series-dup-from').value;
    try {
      if (dupFrom) {
        const res = await authenticatedFetch(`/config/frame-series/${dupFrom}/duplicate`, {
          method: 'POST', body: JSON.stringify({ name: payload.name, code: payload.code, duty: payload.duty, sort_order: payload.sort_order }),
        });
        hideModal(document.getElementById('cfg-series-modal'));
        await cfgLoadTree();
        showNotification(res.message, 'success');
        return;
      }
      await authenticatedFetch(id ? `/config/frame-series/${id}` : '/config/frame-series', {
        method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
      });
      hideModal(document.getElementById('cfg-series-modal'));
      await cfgLoadTree();
    } catch (err) { showNotification(err.message, 'danger'); }
  });
  async function cfgDeleteSeries(id) {
    if (!confirm('Delete this frame series and everything under it?')) return;
    try { await authenticatedFetch(`/config/frame-series/${id}`, { method: 'DELETE' }); await cfgLoadTree(); }
    catch (err) { showNotification(err.message, 'danger'); }
  }
