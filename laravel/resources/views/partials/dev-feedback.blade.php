{{--
  Admin-only development tracker popup: floating button + modal on every page.
  Entries land in /development (dev_items). Server enforces admin via the `admin` middleware.
  The console buffer is installed on every page (admin only) so "Attach recent console output"
  can include errors that happened before the modal was opened.
--}}
@if(Auth::user() && Auth::user()->isAdmin())
<style>
  #devFeedbackFab { position: fixed; right: 1rem; bottom: 1rem; z-index: 1030; box-shadow: var(--tblr-box-shadow); }
</style>
<button type="button" id="devFeedbackFab" class="btn btn-primary btn-icon rounded-circle d-print-none" title="Report a bug / request a feature / add a note" aria-label="Open development tracker form">
  <i class="ti ti-bug icon"></i>
</button>

<div class="modal modal-blur fade" id="devFeedbackModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <form id="devFeedbackForm">
        <div class="modal-header">
          <h5 class="modal-title"><i class="ti ti-bug me-2"></i>Development Tracker</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label">Type</label>
              <div class="form-selectgroup w-100">
                <label class="form-selectgroup-item flex-fill"><input type="radio" name="devType" value="bug" class="form-selectgroup-input" checked><span class="form-selectgroup-label"><i class="ti ti-bug me-1"></i>Bug</span></label>
                <label class="form-selectgroup-item flex-fill"><input type="radio" name="devType" value="feature" class="form-selectgroup-input"><span class="form-selectgroup-label"><i class="ti ti-bulb me-1"></i>Feature</span></label>
                <label class="form-selectgroup-item flex-fill"><input type="radio" name="devType" value="note" class="form-selectgroup-input"><span class="form-selectgroup-label"><i class="ti ti-note me-1"></i>Note</span></label>
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Priority</label>
              <select class="form-select" id="devPriority">
                <option value="low">Low</option>
                <option value="normal" selected>Normal</option>
                <option value="high">High</option>
                <option value="critical">Critical</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label required">Title</label>
              <input type="text" class="form-control" id="devTitle" maxlength="255" required placeholder="Short summary">
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea class="form-control" id="devDescription" rows="5" placeholder="What happened / what you expected / what you want. Steps to reproduce for bugs."></textarea>
            </div>
            <div class="col-12" id="devShots"></div>
            <div class="col-12">
              <div class="d-flex align-items-center mb-1">
                <label class="form-label mb-0">Console output <span class="text-muted">(optional)</span></label>
                <button type="button" class="btn btn-sm btn-ghost-secondary ms-auto" id="devAttachConsole"><i class="ti ti-terminal-2 me-1"></i>Attach recent console output</button>
              </div>
              <textarea class="form-control font-monospace small" id="devConsole" rows="5" placeholder="Paste errors or logs here"></textarea>
            </div>
            <div class="col-12 text-muted small">Page: <span id="devPageUrl"></span></div>
          </div>
          <div id="devFeedbackError" class="alert alert-danger mt-3 mb-0" style="display:none;"></div>
        </div>
        <div class="modal-footer">
          <a href="/development" class="btn btn-link me-auto">Open tracker</a>
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary" id="devSubmitBtn">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
(function () {
  // Rolling buffer of console errors/warnings and uncaught errors for this page view.
  const buf = [];
  const MAX = 40;
  const fmt = (a) => { try { return typeof a === 'string' ? a : (a instanceof Error ? (a.stack || a.message) : JSON.stringify(a)); } catch (e) { return String(a); } };
  const push = (lvl, text) => { buf.push('[' + new Date().toLocaleTimeString() + '] ' + lvl + ': ' + text); if (buf.length > MAX) buf.shift(); };
  ['error', 'warn'].forEach((lvl) => {
    const orig = console[lvl].bind(console);
    console[lvl] = (...args) => { push(lvl, args.map(fmt).join(' ')); orig(...args); };
  });
  window.addEventListener('error', (e) => push('uncaught', e.message + ' (' + (e.filename || '') + ':' + (e.lineno || '') + ')'));
  window.addEventListener('unhandledrejection', (e) => push('unhandledrejection', fmt(e.reason)));

  const $ = (id) => document.getElementById(id);

  // ---- screenshots: paste, pick, drop, or capture the screen. Also used by the item details on /development. ----
  const MAX_SHOTS = 10;
  const canCapture = () => !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);

  // One still frame of whatever the person chooses to share, with `modalEl` out of the way.
  async function captureScreen(modalEl) {
    let stream;
    try { stream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false, preferCurrentTab: true }); }
    catch (e) { return null; }   // picker closed
    const hide = [modalEl, document.querySelector('.modal-backdrop'), $('devFeedbackFab')].filter(Boolean);
    try {
      hide.forEach((el) => { el.style.visibility = 'hidden'; });
      const video = document.createElement('video');
      video.srcObject = stream; video.muted = true;
      await video.play();
      await new Promise((r) => setTimeout(r, 500));   // let the sharing picker and the modal leave the picture
      const c = document.createElement('canvas');
      c.width = video.videoWidth; c.height = video.videoHeight;
      c.getContext('2d').drawImage(video, 0, 0);
      const blob = await new Promise((r) => c.toBlob(r, 'image/png'));
      return blob && new File([blob], 'screenshot.png', { type: 'image/png' });
    } finally {
      hide.forEach((el) => { el.style.visibility = ''; });
      stream.getTracks().forEach((t) => t.stop());
    }
  }

  /**
   * Screenshot box inside `host`, taking paste and drop anywhere in `modalEl`.
   * opts.onAdd(files): called with new image files. opts.onRemove(entry). Draw with .render([{ src, name, ... }]).
   */
  window.devShotBox = function (host, modalEl, opts) {
    host.innerHTML = `<div class="d-flex align-items-center flex-wrap gap-1 mb-1"><span class="form-label mb-0">Screenshots <span class="text-muted">(optional)</span></span>
        <span class="ms-auto">${canCapture() ? '<button type="button" class="btn btn-sm btn-ghost-secondary" data-shot-capture><i class="ti ti-screenshot me-1"></i>Take screenshot</button>' : ''}
        <button type="button" class="btn btn-sm btn-ghost-secondary" data-shot-pick><i class="ti ti-photo-plus me-1"></i>Add pictures</button></span></div>
      <input type="file" class="d-none" accept="image/png,image/jpeg,image/webp" multiple>
      <div class="border rounded p-2 d-flex flex-wrap gap-2 align-items-center" data-shot-list></div>`;
    const input = host.querySelector('input'), list = host.querySelector('[data-shot-list]');
    let entries = [];
    const add = (files) => {
      const images = [...files].filter((f) => /^image\/(png|jpeg|webp)$/.test(f.type));
      if (!images.length) { if (files.length) showNotification('Only PNG, JPEG and WebP pictures can be added.', 'warning'); return; }
      const room = MAX_SHOTS - entries.length;
      if (images.length > room) showNotification(`An item can have up to ${MAX_SHOTS} pictures.`, 'warning');
      if (room > 0) opts.onAdd(images.slice(0, room));
    };
    host.querySelector('[data-shot-pick]').onclick = () => input.click();
    input.onchange = () => { add(input.files); input.value = ''; };
    const cap = host.querySelector('[data-shot-capture]');
    if (cap) cap.onclick = async () => { const f = await captureScreen(modalEl); if (f) add([f]); };
    modalEl.addEventListener('paste', (e) => {
      const files = [...(e.clipboardData?.files || [])].filter((f) => f.type.startsWith('image/'));
      if (files.length) { e.preventDefault(); add(files); }
    });
    modalEl.addEventListener('dragover', (e) => { if ([...(e.dataTransfer?.types || [])].includes('Files')) e.preventDefault(); });
    modalEl.addEventListener('drop', (e) => { if (e.dataTransfer?.files?.length) { e.preventDefault(); add(e.dataTransfer.files); } });
    return {
      render(next) {
        entries = next;
        list.innerHTML = entries.length ? entries.map((s, i) => `<span class="position-relative d-inline-block">
            <a href="${escapeHtml(s.src)}" target="_blank" title="${escapeHtml(s.name || 'Screenshot')}"><img src="${escapeHtml(s.src)}" alt="${escapeHtml(s.name || 'Screenshot')}" class="rounded border" style="height:84px;max-width:180px;object-fit:cover"></a>
            <button type="button" class="btn btn-sm btn-icon btn-danger position-absolute top-0 end-0" style="width:22px;height:22px;min-height:0" data-shot-remove="${i}" aria-label="Remove picture ${i + 1}"><i class="ti ti-x"></i></button></span>`).join('')
          : '<span class="text-muted small">Paste a screenshot with Ctrl+V, or drop pictures here.</span>';
        list.querySelectorAll('[data-shot-remove]').forEach((b) => { b.onclick = () => opts.onRemove(entries[+b.dataset.shotRemove]); });
      },
    };
  };

  window.uploadDevShots = async function (itemId, files) {
    const fd = new FormData();
    files.forEach((f) => fd.append('images[]', f, f.name || 'screenshot.png'));
    const res = await fetch('/api/v1/dev-items/' + itemId + '/images', { method: 'POST', body: fd, credentials: 'include', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': getXsrfToken() } });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(body.message || ('HTTP ' + res.status));
    return body;
  };

  let shots = [];   // [{ file, src, name }] waiting for the item to be saved
  let savedId = null;   // set when the item was saved but its pictures were not
  let shotBox = null;
  const drawShots = () => shotBox.render(shots);
  const clearShots = () => { shots.forEach((s) => URL.revokeObjectURL(s.src)); shots = []; drawShots(); };

  const modalEl = $('devFeedbackModal');
  let modal = null;

  function open() {
    $('devFeedbackForm').reset();
    $('devFeedbackError').style.display = 'none';
    $('devPageUrl').textContent = location.pathname + location.search;
    // Pre-fill with recent errors when there are any; admin can clear/edit it.
    $('devConsole').value = buf.length ? buf.join('\n') : '';
    shotBox = shotBox || devShotBox($('devShots'), modalEl, {
      onAdd: (files) => { files.forEach((f) => shots.push({ file: f, src: URL.createObjectURL(f), name: f.name })); drawShots(); },
      onRemove: (s) => { URL.revokeObjectURL(s.src); shots = shots.filter((x) => x !== s); drawShots(); },
    });
    savedId = null;
    clearShots();
    modal = modal || new bootstrap.Modal(modalEl);
    modal.show();
    setTimeout(() => $('devTitle').focus(), 300);
  }
  window.openDevFeedback = open;
  $('devFeedbackFab').addEventListener('click', open);

  $('devAttachConsole').addEventListener('click', () => {
    $('devConsole').value = buf.length ? buf.join('\n') : '(no console errors or warnings captured on this page)';
  });

  $('devFeedbackForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = $('devSubmitBtn');
    const err = $('devFeedbackError');
    err.style.display = 'none';
    btn.disabled = true;
    try {
      // Saving again after a failed upload updates the same item instead of adding another.
      const res = await apiCall(savedId ? '/dev-items/' + savedId : '/dev-items', {
        method: savedId ? 'PUT' : 'POST',
        body: JSON.stringify({
          type: document.querySelector('input[name="devType"]:checked').value,
          priority: $('devPriority').value,
          title: $('devTitle').value.trim(),
          description: $('devDescription').value.trim() || null,
          console_output: $('devConsole').value.trim() || null,
          page_url: location.pathname + location.search,
        }),
      });
      if (!res.ok) {
        const body = await res.json().catch(() => ({}));
        throw new Error(body.message || ('HTTP ' + res.status));
      }
      savedId = (await res.json()).id;
      if (shots.length) {
        try { await uploadDevShots(savedId, shots.map((s) => s.file)); }
        catch (ex) { throw new Error('The item was saved, but its pictures were not: ' + ex.message + ' Save again to retry, or remove them.'); }
      }
      clearShots();
      modal.hide();
      showNotification('Saved to development tracker', 'success');
      if (typeof window.onDevItemSaved === 'function') window.onDevItemSaved();
    } catch (ex) {
      err.textContent = ex.message;
      err.style.display = 'block';
    } finally {
      btn.disabled = false;
    }
  });
})();
</script>
@endif
