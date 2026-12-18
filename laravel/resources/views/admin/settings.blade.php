{{-- Admin section: System Settings (pane markup + modals + script) --}}
                    <!-- System Settings Tab -->
                    <div class="tab-pane" id="tab-settings" role="tabpanel">
                      <h3 class="mb-4">System Settings</h3>

                      <div class="row">
                        <div class="col-12">
                          <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                              <h4 class="card-title mb-0">Company Locations</h4>
                              <button class="btn btn-sm btn-primary" onclick="openCompanyLocationModal()">
                                <i class="ti ti-plus me-1"></i>Add Location
                              </button>
                            </div>
                            <div class="card-body">
                              <p class="text-muted">
                                The <strong>primary</strong> location prints as the order-from / bill-to address on
                                purchase order PDFs. Any location can be picked as a PO's ship-to address.
                              </p>
                              <div class="table-responsive">
                                <table class="table table-vcenter">
                                  <thead>
                                    <tr>
                                      <th>Name</th>
                                      <th>Address</th>
                                      <th>Phone / Fax</th>
                                      <th class="text-center">Primary</th>
                                      <th class="w-1"></th>
                                    </tr>
                                  </thead>
                                  <tbody id="companyLocationsBody">
                                    <tr><td colspan="5" class="text-muted text-center py-3">Loading…</td></tr>
                                  </tbody>
                                </table>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>

                      <div class="row mt-3">
                        <div class="col-12">
                          <div class="card">
                            <div class="card-header">
                              <h4 class="card-title mb-0">Company Branding</h4>
                            </div>
                            <div class="card-body">
                              <div class="row align-items-center">
                                <div class="col-md-4">
                                  <div id="companyLogoPreview" class="border rounded d-flex align-items-center justify-content-center p-3"
                                       style="min-height:120px; background:var(--tblr-bg-surface-secondary);">
                                    <span class="text-muted">No logo uploaded</span>
                                  </div>
                                </div>
                                <div class="col-md-8">
                                  <label class="form-label">Company Logo</label>
                                  <input type="file" class="form-control" id="companyLogoInput" accept="image/png,image/jpeg,image/gif,image/webp">
                                  <small class="form-text">Printed on purchase order PDFs. PNG or JPG, up to 4&nbsp;MB.</small>
                                  <div class="mt-2">
                                    <button class="btn btn-primary btn-sm" onclick="uploadCompanyLogo()">
                                      <i class="ti ti-upload me-1"></i>Upload
                                    </button>
                                    <button class="btn btn-outline-danger btn-sm" id="removeCompanyLogoBtn" onclick="removeCompanyLogo()" style="display:none;">
                                      <i class="ti ti-trash me-1"></i>Remove
                                    </button>
                                  </div>
                                </div>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>

                      <div class="row mt-3">
                        <div class="col-12">
                          <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                              <h4 class="card-title mb-0">Label Printers</h4>
                              <button class="btn btn-sm btn-primary" onclick="selectLabelPrinter('new')" data-permission="settings.edit">
                                <i class="ti ti-plus me-1"></i>Add Printer
                              </button>
                            </div>
                            <div class="card-body">
                              <p class="text-muted">
                                The printers people can pick for door and box labels: networked Zebras, or Raspberry Pi print servers.
                                Pick a printer to see and change its settings; changes apply to the next print.
                                Each person's own default printers are set on their user (Users &gt; Edit).
                              </p>
                              <div class="row g-2 mb-3 align-items-end">
                                <div class="col-md-5">
                                  <label class="form-label">Default for door labels</label>
                                  <select class="form-select" id="lpDefaultDoor"></select>
                                  <small class="form-text">For people without their own default, and the shop-floor tablets.</small>
                                </div>
                                <div class="col-md-5">
                                  <label class="form-label">Default for box labels</label>
                                  <select class="form-select" id="lpDefaultBox"></select>
                                  <small class="form-text">For people without their own default.</small>
                                </div>
                                <div class="col-md-2 mb-4">
                                  <button class="btn w-100" onclick="saveLabelPrinterDefaults()" data-permission="settings.edit">Save defaults</button>
                                </div>
                              </div>
                              <div class="row g-3">
                                <!-- Browser -->
                                <div class="col-md-4">
                                  <div class="list-group" id="lpBrowser">
                                    <div class="list-group-item text-muted small">Loading…</div>
                                  </div>
                                  <div class="list-group mt-2">
                                    <a href="#" class="list-group-item list-group-item-action" id="lpCutItem" onclick="selectLabelPrinter('cut'); return false;">
                                      <div class="d-flex align-items-center gap-2">
                                        <i class="ti ti-printer fs-2"></i>
                                        <div class="flex-fill min-w-0">
                                          <div class="fw-bold">Cut station printer</div>
                                          <div class="small text-truncate" id="lpCutSub">Zebra via CutFlow bridge</div>
                                        </div>
                                      </div>
                                    </a>
                                  </div>
                                </div>

                                <!-- Detail -->
                                <div class="col-md-8">
                                  <div class="border rounded p-3 h-100">
                                    <div id="lpEmpty" class="text-muted text-center py-5">
                                      <i class="ti ti-printer" style="font-size:2.5rem"></i>
                                      <p class="mt-2 mb-0">Select a printer to see its details</p>
                                    </div>

                                    <div id="lpForm" class="d-none">
                                      <h4 class="mb-3" id="lpFormTitle">New printer</h4>
                                      <div class="row">
                                        <div class="col-md-6 mb-3">
                                          <label class="form-label required">Name</label>
                                          <input type="text" class="form-control" id="lpName" maxlength="60" placeholder="e.g. Shop floor printer">
                                          <small class="form-text">What people see in the print menus, e.g. where the printer is.</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                          <label class="form-label">Type</label>
                                          <select class="form-select" id="lpType" onchange="lpShowTypeFields()">
                                            <option value="zebra">Zebra (networked)</option>
                                            <option value="pi">Raspberry Pi print server</option>
                                          </select>
                                        </div>
                                      </div>
                                      <div class="row">
                                        <div class="col-md-6 mb-3">
                                          <label class="form-label required">IP Address</label>
                                          <input type="text" class="form-control" id="lpHost" placeholder="192.168.4.31">
                                          <small class="form-text" id="lpHostHint"></small>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                          <label class="form-label">Label Size</label>
                                          <select class="form-select" id="lpSize">
                                            <option value="4x3">4" x 3"</option>
                                            <option value="4x6">4" x 6"</option>
                                          </select>
                                          <small class="form-text">Must match the label stock loaded.</small>
                                        </div>
                                        <div class="col-md-3 mb-3" id="lpDpiWrap">
                                          <label class="form-label">Print Resolution</label>
                                          <select class="form-select" id="lpDpi">
                                            <option value="203">203 dpi</option>
                                            <option value="300">300 dpi</option>
                                          </select>
                                          <small class="form-text">If labels print too small or cut off, try the other one.</small>
                                        </div>
                                      </div>
                                      <div class="d-flex align-items-center gap-3 border rounded p-2 mb-3" id="lpCountWrap">
                                        <div>
                                          <div class="subheader">Labels printed</div>
                                          <div class="h2 mb-0" id="lpCount">0</div>
                                        </div>
                                        <div class="text-muted small flex-fill" id="lpCountMeta"></div>
                                        <button class="btn btn-sm" onclick="resetLabelPrinterCount()" data-permission="settings.edit" title="Start counting from zero, e.g. when a new roll goes in">
                                          <i class="ti ti-rotate me-1"></i>Reset count
                                        </button>
                                      </div>
                                      <div class="d-flex gap-2">
                                        <button class="btn btn-primary" onclick="saveLabelPrinter()" data-permission="settings.edit">
                                          <i class="ti ti-device-floppy me-1"></i>Save Printer
                                        </button>
                                        <button class="btn btn-outline-danger ms-auto" id="lpDelete" onclick="deleteLabelPrinter()" data-permission="settings.edit">
                                          <i class="ti ti-trash me-1"></i>Delete
                                        </button>
                                      </div>
                                    </div>

                                    <div id="lpCutDetail" class="d-none">
                                      <h4 class="mb-1">Cut station printer (Zebra)</h4>
                                      <p class="text-muted small">Prints cut tags at the saw. It's wired to the shop PC and reached through the tiger-bridge service, so it has no address of its own here.</p>
                                      <dl class="row mb-3">
                                        <dt class="col-sm-4">Bridge URL</dt>
                                        <dd class="col-sm-8" id="lpCutBridgeUrl">—</dd>
                                        <dt class="col-sm-4">Mode</dt>
                                        <dd class="col-sm-8" id="lpCutBridgeMode">—</dd>
                                      </dl>
                                      <p class="text-muted small mb-0">
                                        Change the bridge in <strong>CutFlow Bridge</strong> below. Turning cut-tag printing on or off is in CutFlow's own settings.
                                      </p>
                                    </div>
                                  </div>
                                </div>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>

                      <div class="row mt-3">
                        <div class="col-12">
                          <div class="card">
                            <div class="card-header">
                              <h4 class="card-title mb-0">CutFlow Bridge</h4>
                            </div>
                            <div class="card-body">
                              <p class="text-muted">
                                Connection details for the tiger-bridge service that talks to the TigerStop saw
                                and the cut-station's Zebra printer, and the IP allowlist for the shop-floor
                                tablet allowed to actually move the saw. These used to live in the server's
                                <code>.env</code> file; changes here take effect immediately, no restart needed.
                              </p>
                              <div class="row">
                                <div class="col-md-6 mb-3">
                                  <label class="form-label">Bridge URL</label>
                                  <input type="text" class="form-control" id="cfBridgeUrl" placeholder="http://192.168.1.50:9111">
                                </div>
                                <div class="col-md-6 mb-3">
                                  <label class="form-label">Bridge Token</label>
                                  <input type="password" class="form-control" id="cfBridgeToken" placeholder="Leave blank to keep the current token" autocomplete="new-password">
                                  <small class="form-text" id="cfBridgeTokenHint"></small>
                                </div>
                              </div>
                              <div class="row">
                                <div class="col-md-6 mb-3">
                                  <label class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" id="cfBridgeFake">
                                    <span class="form-check-label">Fake mode (simulate the bridge — no hardware calls)</span>
                                  </label>
                                </div>
                                <div class="col-md-6 mb-3">
                                  <label class="form-label">Other Devices Allowed to Run the Saw</label>
                                  <input type="text" class="form-control" id="cfTabletAllowedIps" placeholder="192.168.1.60, 192.168.1.0/24">
                                  <small class="form-text">The device at the bridge URL is always allowed. Leave blank to allow only that one.</small>
                                </div>
                              </div>
                              <button class="btn btn-primary" onclick="saveCutFlowBridgeSettings()">
                                <i class="ti ti-device-floppy me-1"></i>Save CutFlow Bridge Settings
                              </button>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- Company Location Modal -->
                    <div class="modal modal-blur fade" id="companyLocationModal" tabindex="-1">
                      <div class="modal-dialog modal-lg" role="document">
                        <div class="modal-content">
                          <div class="modal-header">
                            <h5 class="modal-title" id="companyLocationModalTitle">Add Company Location</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                          </div>
                          <div class="modal-body">
                            <input type="hidden" id="clId">
                            <div class="row">
                              <div class="col-md-8 mb-3">
                                <label class="form-label required">Location Name</label>
                                <input type="text" class="form-control" id="clName" placeholder="e.g. Main Plant">
                              </div>
                              <div class="col-md-4 mb-3">
                                <label class="form-label">&nbsp;</label>
                                <label class="form-check form-switch mt-2">
                                  <input class="form-check-input" type="checkbox" id="clIsPrimary">
                                  <span class="form-check-label">Primary (order-from) location</span>
                                </label>
                              </div>
                            </div>
                            <div class="row">
                              <div class="col-md-6 mb-3">
                                <label class="form-label">Address Line 1</label>
                                <input type="text" class="form-control" id="clAddr1">
                              </div>
                              <div class="col-md-6 mb-3">
                                <label class="form-label">Address Line 2</label>
                                <input type="text" class="form-control" id="clAddr2">
                              </div>
                            </div>
                            <div class="row">
                              <div class="col-md-5 mb-3">
                                <label class="form-label">City</label>
                                <input type="text" class="form-control" id="clCity">
                              </div>
                              <div class="col-md-3 mb-3">
                                <label class="form-label">State</label>
                                <input type="text" class="form-control" id="clState">
                              </div>
                              <div class="col-md-4 mb-3">
                                <label class="form-label">ZIP</label>
                                <input type="text" class="form-control" id="clZip">
                              </div>
                            </div>
                            <div class="row">
                              <div class="col-md-4 mb-3">
                                <label class="form-label">Country</label>
                                <input type="text" class="form-control" id="clCountry" value="USA">
                              </div>
                              <div class="col-md-4 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" id="clPhone">
                              </div>
                              <div class="col-md-4 mb-3">
                                <label class="form-label">Fax</label>
                                <input type="text" class="form-control" id="clFax">
                              </div>
                            </div>
                            <div class="row">
                              <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" id="clEmail">
                              </div>
                              <div class="col-md-6 mb-3">
                                <label class="form-label">Notes</label>
                                <input type="text" class="form-control" id="clNotes">
                              </div>
                            </div>
                          </div>
                          <div class="modal-footer">
                            <button type="button" class="btn btn-link link-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" onclick="saveCompanyLocation()">Save Location</button>
                          </div>
                        </div>
                      </div>
                    </div>


@push('scripts')

<script>
      // ============================================================
      // Company Locations (System Settings tab)
      // ============================================================
      let companyLocations = [];
      const clEsc = (s) => String(s ?? '').replace(/[&<>"']/g, c => (
        { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
      ));

      async function loadCompanyLocations() {
        const body = document.getElementById('companyLocationsBody');
        if (!body) return;
        try {
          const res = await authenticatedFetch('/company-locations');
          companyLocations = res.data || res || [];
          if (!companyLocations.length) {
            body.innerHTML = '<tr><td colspan="5" class="text-muted text-center py-3">No locations yet.</td></tr>';
            return;
          }
          body.innerHTML = companyLocations.map(loc => {
            const cityLine = [loc.city, [loc.state, loc.zip].filter(Boolean).join(' ')].filter(Boolean).join(', ');
            const addr = [loc.address_line1, loc.address_line2, cityLine].filter(Boolean).join(', ') || '—';
            const phone = [loc.phone ? 'P: ' + clEsc(loc.phone) : '', loc.fax ? 'F: ' + clEsc(loc.fax) : '']
              .filter(Boolean).join('<br>') || '—';
            return `
              <tr>
                <td class="fw-bold">${clEsc(loc.name)}</td>
                <td class="text-muted">${clEsc(addr)}</td>
                <td class="text-muted">${phone}</td>
                <td class="text-center">${loc.is_primary
                  ? '<span class="badge bg-green-lt">Primary</span>'
                  : `<button class="btn btn-sm btn-ghost-secondary" onclick="makeCompanyLocationPrimary(${loc.id})">Make primary</button>`}</td>
                <td>
                  <div class="btn-list flex-nowrap">
                    <button class="btn btn-sm btn-ghost-primary" onclick="openCompanyLocationModal(${loc.id})"><i class="ti ti-edit"></i></button>
                    <button class="btn btn-sm btn-ghost-danger" onclick="deleteCompanyLocation(${loc.id})"><i class="ti ti-trash"></i></button>
                  </div>
                </td>
              </tr>`;
          }).join('');
        } catch (e) {
          console.error(e);
          body.innerHTML = '<tr><td colspan="5" class="text-danger text-center py-3">Failed to load locations.</td></tr>';
        }
      }

      function openCompanyLocationModal(id = null) {
        const loc = id ? companyLocations.find(l => l.id === id) : null;
        document.getElementById('companyLocationModalTitle').textContent = loc ? 'Edit Company Location' : 'Add Company Location';
        document.getElementById('clId').value = loc?.id || '';
        document.getElementById('clName').value = loc?.name || '';
        document.getElementById('clIsPrimary').checked = !!loc?.is_primary;
        document.getElementById('clAddr1').value = loc?.address_line1 || '';
        document.getElementById('clAddr2').value = loc?.address_line2 || '';
        document.getElementById('clCity').value = loc?.city || '';
        document.getElementById('clState').value = loc?.state || '';
        document.getElementById('clZip').value = loc?.zip || '';
        document.getElementById('clCountry').value = loc?.country || 'USA';
        document.getElementById('clPhone').value = loc?.phone || '';
        document.getElementById('clFax').value = loc?.fax || '';
        document.getElementById('clEmail').value = loc?.email || '';
        document.getElementById('clNotes').value = loc?.notes || '';
        showModal(document.getElementById('companyLocationModal'));
      }

      async function saveCompanyLocation() {
        const id = document.getElementById('clId').value;
        const payload = {
          name: document.getElementById('clName').value.trim(),
          is_primary: document.getElementById('clIsPrimary').checked,
          address_line1: document.getElementById('clAddr1').value.trim() || null,
          address_line2: document.getElementById('clAddr2').value.trim() || null,
          city: document.getElementById('clCity').value.trim() || null,
          state: document.getElementById('clState').value.trim() || null,
          zip: document.getElementById('clZip').value.trim() || null,
          country: document.getElementById('clCountry').value.trim() || null,
          phone: document.getElementById('clPhone').value.trim() || null,
          fax: document.getElementById('clFax').value.trim() || null,
          email: document.getElementById('clEmail').value.trim() || null,
          notes: document.getElementById('clNotes').value.trim() || null,
        };
        if (!payload.name) { showNotification('Location name is required', 'danger'); return; }
        try {
          await authenticatedFetch(id ? `/company-locations/${id}` : '/company-locations', {
            method: id ? 'PATCH' : 'POST',
            body: JSON.stringify(payload),
          });
          hideModal(document.getElementById('companyLocationModal'));
          showNotification('Location saved', 'success');
          loadCompanyLocations();
        } catch (e) {
          showNotification(e.message || 'Failed to save location', 'danger');
        }
      }

      async function makeCompanyLocationPrimary(id) {
        try {
          await authenticatedFetch(`/company-locations/${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ name: companyLocations.find(l => l.id === id)?.name, is_primary: true }),
          });
          showNotification('Primary location updated', 'success');
          loadCompanyLocations();
        } catch (e) {
          showNotification(e.message || 'Failed to update', 'danger');
        }
      }

      async function deleteCompanyLocation(id) {
        if (!confirm('Delete this company location?')) return;
        try {
          await authenticatedFetch(`/company-locations/${id}`, { method: 'DELETE' });
          showNotification('Location deleted', 'success');
          loadCompanyLocations();
        } catch (e) {
          showNotification(e.message || 'Failed to delete location', 'danger');
        }
      }

      // ============================================================
      // Company Branding (logo)
      // ============================================================
      async function loadCompanySettings() {
        try {
          const res = await authenticatedFetch('/company-settings');
          renderCompanyLogo(res.logo_url || null);
        } catch (e) {
          console.error(e);
        }
      }

      function renderCompanyLogo(url) {
        const preview = document.getElementById('companyLogoPreview');
        const removeBtn = document.getElementById('removeCompanyLogoBtn');
        if (!preview) return;
        if (url) {
          preview.innerHTML = `<img src="${url}?t=${Date.now()}" alt="Company logo" style="max-height:96px; max-width:100%;">`;
          removeBtn.style.display = '';
        } else {
          preview.innerHTML = '<span class="text-muted">No logo uploaded</span>';
          removeBtn.style.display = 'none';
        }
      }

      async function uploadCompanyLogo() {
        const input = document.getElementById('companyLogoInput');
        const file = input.files[0];
        if (!file) { showNotification('Choose an image first', 'warning'); return; }

        const fd = new FormData();
        fd.append('logo', file);
        try {
          const res = await authenticatedUpload('/company-settings/logo', fd);
          const json = await res.json();
          if (!res.ok) throw new Error(json.message || `HTTP ${res.status}`);
          input.value = '';
          renderCompanyLogo(json.company_setting?.logo_url || null);
          showNotification('Logo updated', 'success');
        } catch (e) {
          showNotification(e.message || 'Failed to upload logo', 'danger');
        }
      }

      async function removeCompanyLogo() {
        if (!confirm('Remove the company logo?')) return;
        try {
          await authenticatedFetch('/company-settings/logo', { method: 'DELETE' });
          renderCompanyLogo(null);
          showNotification('Logo removed', 'success');
        } catch (e) {
          showNotification(e.message || 'Failed to remove logo', 'danger');
        }
      }

      // ============================================================
      // Label printers: browser (list) + detail (form)
      // ============================================================
      let labelPrinters = [];
      let selectedLabelPrinter = null; // printer id, 'new' or 'cut'
      const lpTypeName = { zebra: 'Zebra', pi: 'Raspberry Pi' };
      const lpSizeLabel = (v) => (v || '4x3').replace('x', '" x ') + '"';
      const lpDate = (v) => v ? new Date(v).toLocaleDateString() : '';

      async function loadLabelPrinters() {
        try {
          const res = await authenticatedFetch('/company-settings/label-printers');
          labelPrinters = res.printers || [];
          const opts = '<option value="">Automatic (first matching printer)</option>'
            + labelPrinters.map(p => `<option value="${p.id}">${clEsc(p.name)}</option>`).join('');
          for (const [id, val] of [['lpDefaultDoor', res.default_door_printer_id], ['lpDefaultBox', res.default_box_printer_id]]) {
            const sel = document.getElementById(id);
            sel.innerHTML = opts;
            sel.value = val || '';
          }
          if (selectedLabelPrinter !== 'new' && selectedLabelPrinter !== 'cut'
              && !labelPrinters.some(p => p.id === selectedLabelPrinter)) {
            selectedLabelPrinter = labelPrinters[0]?.id ?? null;
          }
          drawLabelPrinterList();
          selectLabelPrinter(selectedLabelPrinter);
        } catch (e) {
          console.error(e);
          document.getElementById('lpBrowser').innerHTML = '<div class="list-group-item text-danger small">Failed to load printers.</div>';
        }
      }

      function drawLabelPrinterList() {
        const list = document.getElementById('lpBrowser');
        if (!labelPrinters.length) {
          list.innerHTML = '<div class="list-group-item text-muted small">No printers yet. Use “Add Printer”.</div>';
          return;
        }
        list.innerHTML = labelPrinters.map(p => `
          <a href="#" class="list-group-item list-group-item-action" data-printer="${p.id}" onclick="selectLabelPrinter(${p.id}); return false;">
            <div class="d-flex align-items-center gap-2">
              <i class="ti ti-printer fs-2"></i>
              <div class="flex-fill min-w-0">
                <div class="fw-bold text-truncate">${clEsc(p.name)}</div>
                <div class="small text-truncate">${lpTypeName[p.type] || p.type} · ${clEsc(p.host)} · ${lpSizeLabel(p.label_size)}</div>
              </div>
              <span class="badge bg-secondary-lt" title="Labels printed since ${lpDate(p.labels_counted_since)}">${Number(p.labels_printed).toLocaleString()}</span>
            </div>
          </a>`).join('');
      }

      function selectLabelPrinter(key) {
        selectedLabelPrinter = key;
        document.querySelectorAll('#lpBrowser [data-printer]').forEach(a =>
          a.classList.toggle('active', Number(a.dataset.printer) === key));
        document.getElementById('lpCutItem').classList.toggle('active', key === 'cut');

        const printer = labelPrinters.find(p => p.id === key);
        const isForm = key === 'new' || !!printer;
        document.getElementById('lpEmpty').classList.toggle('d-none', isForm || key === 'cut');
        document.getElementById('lpForm').classList.toggle('d-none', !isForm);
        document.getElementById('lpCutDetail').classList.toggle('d-none', key !== 'cut');
        if (!isForm) return;

        document.getElementById('lpFormTitle').textContent = printer ? printer.name : 'New printer';
        document.getElementById('lpName').value = printer?.name || '';
        document.getElementById('lpType').value = printer?.type || 'zebra';
        document.getElementById('lpHost').value = printer?.host || '';
        document.getElementById('lpSize').value = printer?.label_size || '4x3';
        document.getElementById('lpDpi').value = printer?.dpi || 203;
        document.getElementById('lpDelete').classList.toggle('d-none', !printer);
        document.getElementById('lpCountWrap').classList.toggle('d-none', !printer);
        if (printer) {
          document.getElementById('lpCount').textContent = Number(printer.labels_printed).toLocaleString();
          document.getElementById('lpCountMeta').textContent = `Since ${lpDate(printer.labels_counted_since)}`
            + (printer.last_printed_at ? ` · last printed ${new Date(printer.last_printed_at).toLocaleString()}` : ' · nothing printed yet');
        }
        lpShowTypeFields();
        if (key === 'new') document.getElementById('lpName').focus();
      }

      function lpShowTypeFields() {
        const zebra = document.getElementById('lpType').value === 'zebra';
        document.getElementById('lpDpiWrap').classList.toggle('d-none', !zebra);
        document.getElementById('lpHostHint').textContent = zebra
          ? "The Zebra's own address on the network. Give it a fixed IP so it doesn't change."
          : "The Pi's address, optionally with :port (631 if left off).";
      }

      async function saveLabelPrinter() {
        const isNew = selectedLabelPrinter === 'new';
        const payload = {
          name: document.getElementById('lpName').value.trim(),
          type: document.getElementById('lpType').value,
          host: document.getElementById('lpHost').value.trim(),
          label_size: document.getElementById('lpSize').value,
          dpi: Number(document.getElementById('lpDpi').value),
        };
        if (!payload.name || !payload.host) { showNotification('Name and IP address are required', 'danger'); return; }
        try {
          const saved = await authenticatedFetch(isNew ? '/company-settings/label-printers' : `/company-settings/label-printers/${selectedLabelPrinter}`, {
            method: isNew ? 'POST' : 'PUT',
            body: JSON.stringify(payload),
          });
          selectedLabelPrinter = saved.id;
          showNotification(isNew ? 'Printer added' : 'Printer saved', 'success');
          loadLabelPrinters();
        } catch (e) {
          showNotification(e.message || 'Failed to save printer', 'danger');
        }
      }

      async function deleteLabelPrinter() {
        const printer = labelPrinters.find(p => p.id === selectedLabelPrinter);
        if (!printer || !confirm(`Delete ${printer.name}? Anyone who had it as their default goes back to the company default.`)) return;
        try {
          await authenticatedFetch(`/company-settings/label-printers/${printer.id}`, { method: 'DELETE' });
          selectedLabelPrinter = null;
          showNotification('Printer deleted', 'success');
          loadLabelPrinters();
        } catch (e) {
          showNotification(e.message || 'Failed to delete printer', 'danger');
        }
      }

      async function resetLabelPrinterCount() {
        const printer = labelPrinters.find(p => p.id === selectedLabelPrinter);
        if (!printer || !confirm(`Reset the label count for ${printer.name} to zero?`)) return;
        try {
          await authenticatedFetch(`/company-settings/label-printers/${printer.id}/reset-count`, { method: 'POST' });
          showNotification('Label count reset', 'success');
          loadLabelPrinters();
        } catch (e) {
          showNotification(e.message || 'Failed to reset the count', 'danger');
        }
      }

      async function saveLabelPrinterDefaults() {
        try {
          await authenticatedFetch('/company-settings/label-printers/defaults', {
            method: 'PUT',
            body: JSON.stringify({
              default_door_printer_id: Number(document.getElementById('lpDefaultDoor').value) || null,
              default_box_printer_id: Number(document.getElementById('lpDefaultBox').value) || null,
            }),
          });
          showNotification('Default printers saved', 'success');
        } catch (e) {
          showNotification(e.message || 'Failed to save default printers', 'danger');
        }
      }

      // ============================================================
      // CutFlow Bridge settings
      // ============================================================
      async function loadCutFlowBridgeSettings() {
        try {
          const res = await authenticatedFetch('/cutflow-bridge-settings');
          document.getElementById('cfBridgeUrl').value = res.bridge_url || '';
          document.getElementById('cfBridgeFake').checked = !!res.bridge_fake;
          document.getElementById('cfTabletAllowedIps').value = (res.tablet_allowed_ips || []).join(', ');
          document.getElementById('lpCutBridgeUrl').textContent = res.bridge_url || 'Not set';
          document.getElementById('lpCutBridgeMode').textContent = res.bridge_fake ? 'Fake (no hardware calls)' : 'Live';
          document.getElementById('lpCutSub').textContent = res.bridge_url ? `Via bridge · ${res.bridge_url}` : 'Bridge not set up';
          document.getElementById('cfBridgeTokenHint').textContent = res.bridge_token_set
            ? 'A token is currently set. Leave blank to keep it.'
            : 'No token is currently set.';
        } catch (e) {
          console.error(e);
        }
      }

      async function saveCutFlowBridgeSettings() {
        const payload = {
          bridge_url: document.getElementById('cfBridgeUrl').value.trim() || null,
          bridge_fake: document.getElementById('cfBridgeFake').checked,
          tablet_allowed_ips: document.getElementById('cfTabletAllowedIps').value.trim() || null,
        };
        const token = document.getElementById('cfBridgeToken').value;
        if (token) payload.bridge_token = token;

        try {
          await authenticatedFetch('/cutflow-bridge-settings', {
            method: 'PUT',
            body: JSON.stringify(payload),
          });
          document.getElementById('cfBridgeToken').value = '';
          showNotification('CutFlow bridge settings saved', 'success');
          loadCutFlowBridgeSettings();
        } catch (e) {
          showNotification(e.message || 'Failed to save CutFlow bridge settings', 'danger');
        }
      }

      // Sidebar: keep URL hash in sync, show section title, stats only for people sections
      document.addEventListener('DOMContentLoaded', () => {
        const tab = document.querySelector('a[href="#tab-settings"]');
        if (tab) tab.addEventListener('shown.bs.tab', () => {
          loadCompanyLocations();
          loadCompanySettings();
          loadLabelPrinters();
          loadCutFlowBridgeSettings();
        }, { once: false });
      });
</script>
@endpush
