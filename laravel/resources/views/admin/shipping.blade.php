{{-- Admin section: Shipping Settings (pane markup + script) --}}
                    <!-- Shipping Settings Tab -->
                    <div class="tab-pane" id="tab-shipping" role="tabpanel">
                      <h3 class="mb-4">Shipping Settings</h3>

                      <div class="row">
                        <div class="col-12">
                          <div class="card">
                            <div class="card-header">
                              <h4 class="card-title mb-0">Shipping Request Emails</h4>
                            </div>
                            <div class="card-body">
                              <p class="text-muted">
                                The people selected here are emailed when a new shipment or a reschedule is requested.
                                When a request is approved, they and the requester are emailed.
                              </p>
                              <input type="text" class="form-control mb-2" id="srnSearch" placeholder="Search people…" autocomplete="off" oninput="renderShipmentRecipients()">
                              <div class="border rounded p-2 mb-2" id="srnList" style="max-height:14rem; overflow:auto">
                                <span class="text-muted">Loading…</span>
                              </div>
                              <div class="small mb-3" id="srnSummary"></div>
                              <button class="btn btn-primary" id="srnSave" onclick="saveShipmentRecipients()" disabled>
                                <i class="ti ti-device-floppy me-1"></i>Save Recipients
                              </button>
                            </div>
                          </div>
                        </div>
                      </div>

                      <div class="row mt-3">
                        <div class="col-12">
                          <div class="card">
                            <div class="card-header">
                              <h4 class="card-title mb-0">Address Book</h4>
                              <div class="card-actions"><button class="btn btn-primary btn-sm" onclick="editShipAddress(null)"><i class="ti ti-plus me-1"></i>Add address</button></div>
                            </div>
                            <div class="card-body pb-0">
                              <p class="text-muted mb-2">
                                Pickup and drop-off places with a fixed address. Places saved with &ldquo;Other&rdquo; on a shipment land here too.
                                Jobsite addresses come from each shipment&rsquo;s job and aren&rsquo;t listed. Shipments keep the address they were saved with,
                                so changes here only affect shipments you create or edit afterwards.
                              </p>
                            </div>
                            <div class="table-responsive">
                              <table class="table table-vcenter card-table">
                                <thead><tr><th>Name</th><th>Address</th><th>Used for</th><th>Order</th><th>Status</th><th class="w-1"></th></tr></thead>
                                <tbody id="shipAddrRows"><tr><td colspan="6" class="text-muted">Loading…</td></tr></tbody>
                              </table>
                            </div>
                          </div>
                        </div>
                      </div>

                      <div class="modal modal-blur fade" id="shipAddrModal" tabindex="-1">
                        <div class="modal-dialog">
                          <div class="modal-content">
                            <div class="modal-header"><h5 class="modal-title" id="shipAddrTitle">Add address</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                              <label class="form-label">Name</label>
                              <input class="form-control mb-2" id="saName" maxlength="120" placeholder="e.g. Vos - GR, Acme Glass">
                              <label class="form-label">Address</label>
                              <input class="form-control" id="saSearch" placeholder="Search for a business or address…" autocomplete="off">
                              <div id="saHits" class="list-group mt-1" style="max-height:9rem;overflow:auto"></div>
                              <textarea class="form-control mt-2" id="saAddress" rows="2" maxlength="500" placeholder="Or type the address"></textarea>
                              <div class="small mt-1" id="saMap"></div>
                              <div class="row g-2 mt-1">
                                <div class="col-7"><label class="form-label">Used for</label>
                                  <select class="form-select" id="saKind"><option value="both">Pickup and drop-off</option><option value="pickup">Pickup only</option><option value="dropoff">Drop-off only</option></select></div>
                                <div class="col-5"><label class="form-label">List order</label><input type="number" class="form-control" id="saOrder" min="0" step="10"></div>
                              </div>
                              <label class="form-check mt-3 mb-0"><input type="checkbox" class="form-check-input" id="saActive"><span class="form-check-label">Active (shown when picking a pickup / drop-off)</span></label>
                              <div class="text-danger small mt-2" id="saError"></div>
                            </div>
                            <div class="modal-footer"><button class="btn" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="saSave" onclick="saveShipAddress()">Save</button></div>
                          </div>
                        </div>
                      </div>
                    </div>

@push('scripts')
<script>
      // ============================================================
      // Shipping request email recipients
      // ============================================================
      let srnPeople = [], srnSelected = new Set();

      async function loadShipmentRecipients() {
        const save = document.getElementById('srnSave');
        save.disabled = true;                      // never save over a list that hasn't loaded
        try {
          const [people, settings] = await Promise.all([authenticatedFetch('/people'), authenticatedFetch('/company-settings')]);
          srnPeople = people;
          srnSelected = new Set(settings.shipment_request_notify_user_ids || []);
          save.disabled = false;
          renderShipmentRecipients();
        } catch (e) {
          console.error(e);
          document.getElementById('srnList').innerHTML = '<span class="text-danger">Could not load the list.</span>';
        }
      }

      function renderShipmentRecipients() {
        const safe = s => String(s).replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);
        const q = document.getElementById('srnSearch').value.trim().toLowerCase();
        // Disabled users are only listed while still selected, so they can be removed.
        const shown = srnPeople.filter(p => (!p.disabled || srnSelected.has(p.id)) && String(p.label).toLowerCase().includes(q));
        document.getElementById('srnList').innerHTML = shown.map(p => `<label class="form-check mb-1">
            <input type="checkbox" class="form-check-input" ${srnSelected.has(p.id) ? 'checked' : ''} onchange="toggleShipmentRecipient(${p.id}, this.checked)">
            <span class="form-check-label">${safe(p.label)}${p.disabled ? ' <span class="text-muted">(disabled, not emailed)</span>' : ''}</span>
          </label>`).join('') || '<span class="text-muted">No matches.</span>';
        const names = srnPeople.filter(p => srnSelected.has(p.id)).map(p => safe(p.label));
        document.getElementById('srnSummary').innerHTML = names.length
          ? `<strong>Selected (${names.length}):</strong> ${names.join('; ')}`
          : '<span class="text-warning">Nobody selected: only requesters will be emailed, on approval.</span>';
      }

      function toggleShipmentRecipient(id, on) {
        on ? srnSelected.add(id) : srnSelected.delete(id);
        renderShipmentRecipients();
      }

      async function saveShipmentRecipients() {
        try {
          await authenticatedFetch('/company-settings/shipment-notifications', {
            method: 'PUT',
            body: JSON.stringify({ user_ids: [...srnSelected] }),
          });
          showNotification('Shipping notification recipients saved', 'success');
        } catch (e) {
          showNotification(e.message || 'Failed to save recipients', 'danger');
        }
      }

      document.addEventListener('DOMContentLoaded', () => {
        document.querySelector('a[href="#tab-shipping"]')?.addEventListener('shown.bs.tab', loadShipmentRecipients);
      });

      // ============================================================
      // Address book (fixed-address pickup / drop-off places)
      // ============================================================
      const SA_KIND = { both: 'Pickup and drop-off', pickup: 'Pickup', dropoff: 'Drop-off' };
      let saRows = [], saEditing = null, saCoords = { lat: null, lng: null }, saTimer, saHits = [];
      const saEsc = s => String(s ?? '').replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);

      async function loadShipAddresses() {
        const tb = document.getElementById('shipAddrRows');
        try {
          saRows = await authenticatedFetch('/shipment-locations');
        } catch (e) {
          tb.innerHTML = `<tr><td colspan="6" class="text-danger">${saEsc(e.message || 'Could not load the address book.')}</td></tr>`;
          return;
        }
        tb.innerHTML = saRows.map(l => `<tr class="${l.is_active ? '' : 'text-muted'}">
            <td class="fw-bold">${saEsc(l.name)}</td>
            <td>${l.address ? saEsc(l.address) : '<span class="text-warning small">No address: drivers get no map link</span>'}${l.address && l.lat == null ? ' <span class="badge bg-secondary-lt" title="Typed by hand, so the map link searches by address">no pin</span>' : ''}</td>
            <td>${SA_KIND[l.kind] || saEsc(l.kind)}</td>
            <td>${l.sort_order}</td>
            <td>${l.is_active ? '<span class="badge bg-success-lt">Active</span>' : '<span class="badge bg-secondary-lt">Inactive</span>'}</td>
            <td class="text-nowrap"><button class="btn btn-sm" onclick="editShipAddress(${l.id})"><i class="ti ti-edit"></i></button>
              <button class="btn btn-sm btn-ghost-danger" onclick="deleteShipAddress(${l.id})" title="${l.in_use ? 'On existing shipments: deactivate it instead' : 'Delete'}" ${l.in_use ? 'disabled' : ''}><i class="ti ti-trash"></i></button></td></tr>`).join('')
          || '<tr><td colspan="6" class="text-muted">No addresses yet.</td></tr>';
      }

      function saShowMap() {
        const addr = document.getElementById('saAddress').value.trim();
        document.getElementById('saMap').innerHTML = saCoords.lat != null && addr ? '<i class="ti ti-map-pin text-success"></i> Pinned from the address search'
          : (addr ? '<span class="text-muted">Typed address: map links will search for it.</span>' : '');
      }

      function editShipAddress(id) {
        saEditing = id ? saRows.find(l => l.id === id) : null;
        const l = saEditing || { name: '', address: '', kind: 'both', sort_order: 500, is_active: true, lat: null, lng: null };
        document.getElementById('shipAddrTitle').textContent = saEditing ? `Edit ${saEditing.name}` : 'Add address';
        document.getElementById('saName').value = l.name;
        document.getElementById('saAddress').value = l.address || '';
        document.getElementById('saKind').value = l.kind;
        document.getElementById('saOrder').value = l.sort_order;
        document.getElementById('saActive').checked = !!l.is_active;
        document.getElementById('saSearch').value = '';
        document.getElementById('saHits').innerHTML = '';
        document.getElementById('saError').textContent = '';
        saCoords = { lat: l.lat, lng: l.lng };
        saShowMap();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('shipAddrModal')).show();
      }

      async function saveShipAddress() {
        const err = document.getElementById('saError');
        const body = {
          name: document.getElementById('saName').value.trim(),
          address: document.getElementById('saAddress').value.trim() || null,
          kind: document.getElementById('saKind').value,
          sort_order: parseInt(document.getElementById('saOrder').value, 10) || 0,
          is_active: document.getElementById('saActive').checked,
          lat: saCoords.lat, lng: saCoords.lng,
        };
        if (!body.name) { err.textContent = 'Give the place a name.'; return; }
        const btn = document.getElementById('saSave');
        btn.disabled = true;
        try {
          await authenticatedFetch(saEditing ? `/shipment-locations/${saEditing.id}` : '/shipment-locations', { method: saEditing ? 'PUT' : 'POST', body: JSON.stringify(body) });
          bootstrap.Modal.getInstance(document.getElementById('shipAddrModal')).hide();
          showNotification('Address saved', 'success');
          loadShipAddresses();
        } catch (e) {
          err.textContent = e.message || 'Could not save.';
        } finally {
          btn.disabled = false;
        }
      }

      async function deleteShipAddress(id) {
        const l = saRows.find(x => x.id === id);
        if (!l || !confirm(`Delete ${l.name} from the address book?`)) return;
        try {
          await authenticatedFetch(`/shipment-locations/${id}`, { method: 'DELETE' });
          showNotification('Address deleted', 'success');
          loadShipAddresses();
        } catch (e) {
          showNotification(e.message || 'Could not delete.', 'danger');
        }
      }

      document.addEventListener('DOMContentLoaded', () => {
        document.querySelector('a[href="#tab-shipping"]')?.addEventListener('shown.bs.tab', loadShipAddresses);
        // Typing over the address drops the pin from an earlier search.
        document.getElementById('saAddress')?.addEventListener('input', () => { saCoords = { lat: null, lng: null }; saShowMap(); });
        document.getElementById('saSearch')?.addEventListener('input', e => {
          clearTimeout(saTimer);
          const q = e.target.value.trim(), box = document.getElementById('saHits');
          if (q.length < 3) { box.innerHTML = ''; return; }
          saTimer = setTimeout(async () => {
            try { saHits = await authenticatedFetch('/shipments/address-search?q=' + encodeURIComponent(q)); }
            catch (err) { box.innerHTML = `<div class="list-group-item small text-danger">${saEsc(err.message || 'Address search failed')}</div>`; return; }
            box.innerHTML = saHits.map((h, i) => `<a href="#" class="list-group-item list-group-item-action py-1 small" data-hit="${i}">${saEsc(h.label)}</a>`).join('')
              || '<div class="list-group-item small text-muted">No matches. Try adding the city or state.</div>';
          }, 700);
        });
        document.getElementById('saHits')?.addEventListener('click', e => {
          const a = e.target.closest('[data-hit]'); if (!a) return;
          e.preventDefault();
          const h = saHits[+a.dataset.hit];
          document.getElementById('saAddress').value = h.label;
          if (!document.getElementById('saName').value.trim()) document.getElementById('saName').value = (h.name || h.label.split(',')[0] || '').trim();
          saCoords = { lat: h.lat, lng: h.lng };
          document.getElementById('saHits').innerHTML = '';
          document.getElementById('saSearch').value = '';
          saShowMap();
        });
      });
</script>
@endpush
