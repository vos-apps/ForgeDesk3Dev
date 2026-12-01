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
</script>
@endpush
