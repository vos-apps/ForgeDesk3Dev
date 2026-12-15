{{--
  Box editor modal, shared by the list and the contents page. Call openBoxEditor(box|null, onSaved).
  Lines are inventory products (searched by SKU/description) or free text; storage location and shipment are optional.
  With a storage location, the box's product lines are stocked there (App\Services\BoxStock).
--}}
<div class="modal modal-blur fade" id="boxEditorModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="boxEditorTitle">New box</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-6"><label class="form-label">Name <span class="text-muted small">(optional; the box number is used if blank)</span></label>
            <input class="form-control" id="beName" maxlength="255" placeholder="e.g. Hinges + screws, Riverside"></div>
          <div class="col-md-6"><label class="form-label">Notes</label><input class="form-control" id="beNotes" maxlength="5000"></div>
          <div class="col-md-6 position-relative"><label class="form-label">Stored at <span class="text-muted small">(optional; parts in the box count as stock here)</span></label>
            <div class="input-group"><input class="form-control" id="beLocSearch" placeholder="Search location name or code" autocomplete="off">
              <button class="btn" type="button" id="beLocClear" title="Clear"><i class="ti ti-x"></i></button></div>
            <div class="list-group position-absolute w-100 shadow-sm d-none" id="beLocResults" style="z-index:1060;max-height:220px;overflow:auto"></div></div>
          <div class="col-md-6 position-relative" id="beShipWrap"><label class="form-label">Shipment <span class="text-muted small">(optional)</span></label>
            <div class="input-group"><input class="form-control" id="beShipSearch" placeholder="Search open shipments" autocomplete="off">
              <button class="btn" type="button" id="beShipClear" title="Clear"><i class="ti ti-x"></i></button></div>
            <div class="list-group position-absolute w-100 shadow-sm d-none" id="beShipResults" style="z-index:1060;max-height:220px;overflow:auto"></div></div>
        </div>

        <label class="form-label">Contents</label>
        <div class="position-relative mb-2">
          <div class="input-group">
            <span class="input-group-text"><i class="ti ti-search"></i></span>
            <input class="form-control" id="beProdSearch" placeholder="Add a part: search SKU or description" autocomplete="off">
            <button class="btn" type="button" id="beAddText"><i class="ti ti-plus me-1"></i>Free-text line</button>
          </div>
          <div class="list-group position-absolute w-100 shadow-sm d-none" id="beProdResults" style="z-index:1060;max-height:260px;overflow:auto"></div>
        </div>
        <table class="table table-sm table-vcenter">
          <thead><tr><th>Part</th><th style="width:150px">Qty (eaches)</th><th style="width:40px"></th></tr></thead>
          <tbody id="beItems"></tbody>
        </table>
        <div class="text-danger small" id="beError"></div>
      </div>
      <div class="modal-footer">
        <button class="btn" data-bs-dismiss="modal">Cancel</button>
        <button class="btn" id="beSave">Save</button>
        <div class="btn-group">
          <button class="btn btn-primary" id="beSavePrint" data-print-default><i class="ti ti-printer me-1"></i>Save &amp; print</button>
          <button class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="Choose printer"></button>
          <div class="dropdown-menu dropdown-menu-end box-printer-menu" id="bePrinterMenu"></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  const boxEditor = { box: null, items: [], location: null, shipment: null, onSaved: null };

  function boxQty(n) { return String(Number(n)).replace(/\.0+$/, ''); }

  // Label printers by their names (Admin > System Settings) and this user's default printer for box labels
  let boxPrinters = { printers: [], defaults: { box: null } };
  function boxDefaultPrinter() { return boxPrinters.defaults?.box ?? null; }
  function boxPrinterName(id) { return boxPrinters.printers.find(p => p.id === Number(id))?.name || 'the default printer'; }
  // A dropdown item per printer, the user's default first; `attrs` adds attributes to each item
  function boxPrinterItems(attrs = '') {
    const def = boxDefaultPrinter();
    if (!boxPrinters.printers.length) return '<span class="dropdown-item-text text-muted small">No label printers set up</span>';
    return [...boxPrinters.printers].sort((a, b) => (b.id === def) - (a.id === def))
      .map(p => `<button class="dropdown-item" ${attrs} data-print-to="${p.id}">${escapeHtml(p.name)}${p.id === def ? '<span class="text-muted small ms-2">default</span>' : ''}</button>`)
      .join('');
  }
  function drawBoxPrinterMenus() {
    document.querySelectorAll('.box-printer-menu').forEach(m => {
      m.querySelectorAll('[data-print-to], .dropdown-item-text').forEach(i => i.remove());
      m.insertAdjacentHTML('afterbegin', boxPrinterItems());
    });
    document.querySelectorAll('[data-print-default]').forEach(b => b.title = `Prints to ${boxPrinterName(boxDefaultPrinter())}`);
  }
  const boxPrintersLoaded = new Promise(resolve => document.addEventListener('DOMContentLoaded', async () => {
    try { boxPrinters = await authenticatedFetch('/label-printers'); } catch (e) { console.error(e); }
    drawBoxPrinterMenus();
    resolve();
  }));

  async function printBox(id, printer = boxDefaultPrinter()) {
    try {
      // No printer (or 'default'): the server sends it to this person's default
      const d = await authenticatedFetch(`/box-labels/${id}/print`, { method: 'POST', body: JSON.stringify({ printer: printer === 'default' ? null : printer }) });
      showNotification(d.fake ? 'Simulated box label print (printer disabled).' : `Box label sent to ${d.printer_name || boxPrinterName(printer)}.`, 'success');
      return true;
    } catch (e) {
      showNotification(e.message || 'Could not print the box label.', 'danger');
      return false;
    }
  }

  function openBoxEditor(box, onSaved) {
    boxEditor.box = box;
    boxEditor.onSaved = onSaved;
    boxEditor.items = (box?.items || []).map(i => ({ product: i.product ? { id: i.product.id, sku: i.product.sku, description: i.product.description, pack_size: i.product.pack_size, purchase_uom: i.product.purchase_uom } : null, description: i.description || '', quantity: i.quantity }));
    boxEditor.location = box?.storage_location ? { id: box.storage_location.id, label: box.storage_location.code || box.storage_location.full_path || box.storage_location.name } : null;
    boxEditor.shipment = box?.shipment ? { id: box.shipment.id, label: box.shipment.shipment_number } : null;
    document.getElementById('boxEditorTitle').textContent = box ? `Edit ${box.box_number}` : 'New box';
    document.getElementById('beName').value = box?.name || '';
    document.getElementById('beNotes').value = box?.notes || '';
    document.getElementById('beLocSearch').value = boxEditor.location?.label || '';
    document.getElementById('beShipSearch').value = boxEditor.shipment?.label || '';
    document.getElementById('beProdSearch').value = '';
    document.getElementById('beError').textContent = '';
    drawBoxItems();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('boxEditorModal')).show();
  }

  /** "= 2 BX" under the quantity for parts bought in packs (quantities are always eaches). */
  function boxPackHint(it) {
    const size = Number(it.product?.pack_size);
    if (!(size > 1)) return '';
    const packs = Math.round(Number(it.quantity) / size * 100) / 100;
    return `= ${Number.isFinite(packs) ? packs : 0} ${it.product.purchase_uom || 'packs'} <span class="text-muted">(${boxQty(size)} per)</span>`;
  }

  function drawBoxItems() {
    const tb = document.getElementById('beItems');
    tb.innerHTML = boxEditor.items.length ? boxEditor.items.map((it, i) => `<tr>
        <td>${it.product
          ? `<strong>${escapeHtml(it.product.sku)}</strong><div class="small text-muted text-truncate" style="max-width:420px">${escapeHtml(it.product.description || '')}</div>`
          : `<input class="form-control form-control-sm" data-desc="${i}" maxlength="255" placeholder="Describe the item" value="${escapeHtml(it.description)}">`}</td>
        <td><input type="number" class="form-control form-control-sm" data-qty="${i}" min="0" step="any" value="${escapeHtml(boxQty(it.quantity))}">
          <div class="small" data-pack="${i}">${boxPackHint(it)}</div></td>
        <td><button class="btn btn-sm btn-ghost-danger" data-rm="${i}" title="Remove"><i class="ti ti-x"></i></button></td></tr>`).join('')
      : '<tr><td colspan="3" class="text-muted small">No lines yet. Search for a part above, or add a free-text line.</td></tr>';
  }

  /** Debounced search box with a dropdown of results. */
  function boxPicker(inputId, resultsId, search, render, pick) {
    const input = document.getElementById(inputId), list = document.getElementById(resultsId);
    let t, seq = 0;
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 2) { list.classList.add('d-none'); return; }
      t = setTimeout(async () => {
        const mine = ++seq;
        let rows = [];
        try { rows = await search(q); } catch (e) { rows = []; }
        if (mine !== seq) return;
        list.innerHTML = rows.length ? rows.map((r, i) => `<button type="button" class="list-group-item list-group-item-action" data-i="${i}">${render(r)}</button>`).join('')
          : '<div class="list-group-item text-muted small">No matches</div>';
        list._rows = rows;
        list.classList.remove('d-none');
      }, 250);
    });
    list.addEventListener('mousedown', e => {
      const b = e.target.closest('[data-i]');
      if (!b) return;
      e.preventDefault();
      pick(list._rows[+b.dataset.i]);
      list.classList.add('d-none');
    });
    input.addEventListener('blur', () => setTimeout(() => list.classList.add('d-none'), 150));
  }

  document.addEventListener('DOMContentLoaded', () => {
    const rowsOf = d => Array.isArray(d) ? d : (d?.data || []);

    boxPicker('beProdSearch', 'beProdResults',
      async q => rowsOf(await authenticatedFetch(`/products?search=${encodeURIComponent(q)}&per_page=15`)),
      p => `<strong>${escapeHtml(p.sku)}</strong> <span class="text-muted small">${escapeHtml(p.description || '')}</span>`,
      p => {
        const existing = boxEditor.items.find(i => i.product?.id === p.id);
        if (existing) existing.quantity = Number(existing.quantity) + (p.pack_size > 1 ? Number(p.pack_size) : 1);
        // Quantities are eaches: a part bought in packs starts at one full pack.
        else boxEditor.items.push({ product: { id: p.id, sku: p.sku, description: p.description, pack_size: p.pack_size > 1 ? p.pack_size : null, purchase_uom: p.purchase_uom }, description: '', quantity: p.pack_size > 1 ? Number(p.pack_size) : 1 });
        document.getElementById('beProdSearch').value = '';
        drawBoxItems();
        document.querySelector(`#beItems [data-qty="${boxEditor.items.findIndex(i => i.product?.id === p.id)}"]`)?.select();
      });

    boxPicker('beLocSearch', 'beLocResults',
      async q => rowsOf(await authenticatedFetch(`/storage-locations?active_only=1&search=${encodeURIComponent(q)}`)).slice(0, 20),
      l => `<strong>${escapeHtml(l.code || l.name)}</strong> <span class="text-muted small">${escapeHtml(l.full_path || '')}</span>`,
      l => { boxEditor.location = { id: l.id, label: l.code || l.full_path || l.name }; document.getElementById('beLocSearch').value = boxEditor.location.label; });

    boxPicker('beShipSearch', 'beShipResults',
      async q => rowsOf(await authenticatedFetch(`/shipments?status=draft,pre_check_done,shipped&search=${encodeURIComponent(q)}`)).slice(0, 20),
      s => `<strong>${escapeHtml(s.shipment_number)}</strong> <span class="text-muted small">${escapeHtml([s.ship_date, s.destination, (s.jobs || []).map(j => j.job_name).join(', ')].filter(Boolean).join(' · '))}</span>`,
      s => { boxEditor.shipment = { id: s.id, label: s.shipment_number }; document.getElementById('beShipSearch').value = s.shipment_number; });

    if (!hasPermission('shipments.view')) document.getElementById('beShipWrap').classList.add('d-none');

    document.getElementById('beLocClear').addEventListener('click', () => { boxEditor.location = null; document.getElementById('beLocSearch').value = ''; });
    document.getElementById('beShipClear').addEventListener('click', () => { boxEditor.shipment = null; document.getElementById('beShipSearch').value = ''; });
    document.getElementById('beAddText').addEventListener('click', () => {
      boxEditor.items.push({ product: null, description: '', quantity: 1 });
      drawBoxItems();
      document.querySelector(`#beItems [data-desc="${boxEditor.items.length - 1}"]`)?.focus();
    });

    const tb = document.getElementById('beItems');
    tb.addEventListener('input', e => {
      if (e.target.dataset.qty != null) {
        const it = boxEditor.items[+e.target.dataset.qty];
        it.quantity = e.target.value;
        const hint = document.querySelector(`#beItems [data-pack="${e.target.dataset.qty}"]`);
        if (hint) hint.innerHTML = boxPackHint(it);
      }
      if (e.target.dataset.desc != null) boxEditor.items[+e.target.dataset.desc].description = e.target.value;
    });
    tb.addEventListener('click', e => {
      const b = e.target.closest('[data-rm]');
      if (b) { boxEditor.items.splice(+b.dataset.rm, 1); drawBoxItems(); }
    });

    async function save(printer) {
      const err = document.getElementById('beError');
      err.textContent = '';
      const items = boxEditor.items.map(i => ({ product_id: i.product?.id ?? null, description: i.product ? null : i.description.trim(), quantity: Number(i.quantity) }));
      if (!items.length) { err.textContent = 'Add at least one line.'; return; }
      if (items.some(i => !i.product_id && !i.description)) { err.textContent = 'Every free-text line needs a description.'; return; }
      if (items.some(i => !(i.quantity >= 0) || String(i.quantity) === 'NaN')) { err.textContent = 'Quantities must be numbers.'; return; }
      const body = {
        name: document.getElementById('beName').value.trim() || null,
        notes: document.getElementById('beNotes').value.trim() || null,
        storage_location_id: boxEditor.location?.id ?? null,
        shipment_id: boxEditor.shipment?.id ?? null,
        items,
      };
      const buttons = document.querySelectorAll('#boxEditorModal .modal-footer .btn');
      buttons.forEach(b => b.disabled = true);
      try {
        const saved = await authenticatedFetch(boxEditor.box ? `/box-labels/${boxEditor.box.id}` : '/box-labels',
          { method: boxEditor.box ? 'PUT' : 'POST', body: JSON.stringify(body) });
        bootstrap.Modal.getInstance(document.getElementById('boxEditorModal')).hide();
        showNotification(`${saved.box_number} saved.`, 'success');
        if (printer) await printBox(saved.id, printer);
        boxEditor.onSaved?.(saved);
      } catch (e) {
        err.textContent = e.message || 'Could not save the box.';
      } finally {
        buttons.forEach(b => b.disabled = false);
      }
    }
    document.getElementById('beSave').addEventListener('click', () => save(null));
    document.getElementById('beSavePrint').addEventListener('click', () => save('default'));
    document.getElementById('bePrinterMenu').addEventListener('click', e => {
      const b = e.target.closest('[data-print-to]');
      if (b) save(b.dataset.printTo);
    });
  });
</script>
