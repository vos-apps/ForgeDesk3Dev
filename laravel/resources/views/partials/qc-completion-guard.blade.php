{{--
  Office pages that complete elevations (Work Orders, Work Queue, Programming Queue, a shipment). A line picked for QC is shown to admins as a QC
  step; anyone else who completes one gets a 409 `qc_before_complete` from the server. QcGuard.handle(response,
  resend) asks them to inspect it first (when they may record inspections) or to complete without it, then calls
  resend() — which repeats the request with `qc_ack: true` — or returns null when cancelled.
--}}
@include('partials.qc-inspection-form')
<div class="modal modal-blur fade" id="qcg-modal" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="qcg-title">QC inspection before completing</h5>
        <button type="button" class="btn-close" onclick="QcGuard._answer(null)"></button>
      </div>
      <div class="modal-body">
        <div id="qcg-ask">
          <div class="alert alert-warning mb-0"><i class="ti ti-zoom-check me-1"></i>
            <b id="qcg-what"></b> <span id="qcg-verb"></span> picked for a QC inspection. Inspect it now, before it is marked complete.
            <div class="small mt-1" id="qcg-skip-note">Completing without it leaves the inspection due, and the elevation is flagged on its shipment until it passes.</div>
          </div>
        </div>
        <div id="qcg-form" style="display:none">
          <div class="text-secondary mb-2" id="qcg-sub"></div>
          <div id="qcg-sheet"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost-secondary" onclick="QcGuard._answer(null)">Cancel</button>
        <span id="qcg-ask-btns">
          <button type="button" class="btn btn-outline-warning" onclick="QcGuard._answer('skip')">Complete without it</button>
          <button type="button" class="btn btn-primary" id="qcg-inspect-btn" onclick="QcGuard._answer('inspect')">Inspect now</button>
        </span>
        <button type="button" class="btn btn-primary" id="qcg-save" style="display:none" onclick="QcGuard._save()">Record inspection</button>
      </div>
    </div>
  </div>
</div>
<script>
window.QcGuard = {
  _resolve: null, _modal: null, _elevId: null, _shown: false, _hideWhenShown: false,
  _el(id) { return document.getElementById(id); },
  _show() {
    if (!this._modal) {
      const el = this._el('qcg-modal');
      document.body.appendChild(el);   // last in the page, so it opens on top of a dialog already showing
      // Bootstrap ignores hide() while the dialog is still fading in: remember it and hide once it is up.
      el.addEventListener('shown.bs.modal', () => { this._shown = true; if (this._hideWhenShown) this._modal.hide(); });
      el.addEventListener('hidden.bs.modal', () => { this._shown = false; });
      this._modal = new bootstrap.Modal(el);
    }
    this._hideWhenShown = false;
    this._modal.show();
  },
  _hide() { if (this._shown) this._modal?.hide(); else this._hideWhenShown = true; },
  _toast(msg, kind) { if (typeof fabToast === 'function') fabToast(msg, kind); else if (typeof showNotification === 'function') showNotification(msg, kind === 'error' ? 'danger' : kind); else alert(msg); },
  _answer(v) { const r = this._resolve; this._resolve = null; if (r) r(v); },
  _canInspect() { return typeof hasPermission !== 'function' || hasPermission('quality.inspections.perform'); },
  _headers() { return { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }; },

  async handle(r, resend) {
    if (!r || r.status !== 409) return r;
    const data = await r.clone().json().catch(() => ({}));
    if (data.code !== 'qc_before_complete') return r;
    const lines = data.lines || [];
    this._el('qcg-what').textContent = lines.length === 1
      ? ([lines[0].type, lines[0].tag].filter(Boolean).join(' ') || 'This elevation') : lines.map(l => l.tag || '#' + l.elevation_id).join(', ');
    this._el('qcg-verb').textContent = lines.length === 1 ? 'was' : 'were';
    this._el('qcg-inspect-btn').style.display = this._canInspect() ? '' : 'none';
    this._askMode(true);
    this._show();
    const choice = await new Promise(res => { this._resolve = res; });
    if (!choice) { this._hide(); return null; }
    if (choice === 'inspect') {
      for (const line of lines) {
        if (!(await this._inspect(line.elevation_id))) { this._hide(); return null; }
      }
    }
    this._hide();
    return resend();
  },

  /** Open the check sheet straight away (an admin's QC step). Resolves true once recorded. */
  async inspect(elevId) {
    this._show();
    const ok = await this._inspect(elevId);
    this._hide();
    return ok;
  },

  _askMode(ask) {
    this._el('qcg-ask').style.display = ask ? '' : 'none';
    this._el('qcg-ask-btns').style.display = ask ? '' : 'none';
    this._el('qcg-form').style.display = ask ? 'none' : '';
    this._el('qcg-save').style.display = ask ? 'none' : '';
  },

  async _inspect(elevId) {
    const r = await fetch(`/api/v1/quality-inspections/elevations/${elevId}/checklist`, { credentials: 'include', headers: this._headers() });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) { this._toast(d.message || 'Could not load the check sheet.', 'error'); return false; }
    const t = d.target || {};
    this._elevId = elevId;
    this._el('qcg-title').textContent = `QC inspection — ${[t.type, t.tag].filter(Boolean).join(' ')}`;
    this._el('qcg-sub').textContent = [t.work_order, t.job_name, t.quantity > 1 ? `check one of the ${t.quantity} units` : '',
      d.source === 'packet' ? 're-check the packet points the fabricator signed off' : ''].filter(Boolean).join(' · ');
    QcForm.render(this._el('qcg-sheet'), d);
    this._askMode(false);
    const saved = await new Promise(res => { this._resolve = res; });
    this._el('qcg-title').textContent = 'QC inspection before completing';
    this._askMode(true);
    return saved === 'saved';
  },

  async _save() {
    let fd;
    try { fd = await QcForm.formData(); } catch (e) { this._toast(e.message, 'error'); return; }
    const btn = this._el('qcg-save');
    btn.disabled = true;
    try {
      const r = await fetch(`/api/v1/quality-inspections/elevations/${this._elevId}`, { method: 'POST', body: fd, credentials: 'include', headers: this._headers() });
      const d = await r.json().catch(() => ({}));
      if (!r.ok) { this._toast(d.message || 'Could not save the inspection.', 'error'); return; }
      this._toast(d.result === 'pass' ? 'Inspection passed.' : 'Inspection failed. It stays due until the unit is fixed and passes.', d.result === 'pass' ? 'success' : 'error');
      this._answer('saved');
    } finally { btn.disabled = false; }
  },
};
</script>
