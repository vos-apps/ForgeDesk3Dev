@extends('layouts.app')

@section('title', 'Shipment - ForgeDesk')

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle"><a href="/shipments/queue" class="js-queue-link">Shipping Queue</a> · <a href="/shipments">All shipments</a></div>
          <h1 class="page-title"><span id="hdrNumber">Loading…</span> <span id="hdrStatus" class="ms-2"></span></h1>
          <div class="text-muted" id="hdrJob"></div>
        </div>
        <div class="col-auto ms-auto d-print-none btn-list" id="hdrActions"></div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-xl">
      <div class="row row-cards">
        <div class="col-lg-3">
          <div class="card"><div class="list-group list-group-flush" id="reportNav"></div></div>
        </div>
        <div class="col-lg-9">
          <div id="qcHoldBanner"></div>
          <div id="verifyBanner"></div>
          <div data-section="details"></div>
          <div data-section="elevations" class="d-none"></div>
          <div data-section="pre" class="d-none"><div id="preCard"></div><div id="preResults"></div></div>
          <div data-section="pre-photos" class="d-none"></div>
          <div data-section="post" class="d-none"><div id="postCard"></div><div id="postResults"></div></div>
          <div data-section="post-photos" class="d-none"></div>
          <div data-section="tickets" class="d-none"></div>
          <div data-section="boxes" class="d-none"></div>
        </div>
      </div>
    </div>
  </main>
</div>
@endsection

@push('scripts')
@include('fleet._js')
@include('shipments._js')
@include('partials.qc-completion-guard')
<script>
  const SHIPMENT_ID = {{ (int) $shipmentId }};
  let S = null;
  let section = (location.hash || '#details').slice(1);
  let preFiles = [];            // {file, itemId|null}

  // A new shipment whose date went for approval (see shipment form): say so once on arrival.
  if (sessionStorage.getItem('shDateAsked')) {
    const when = sessionStorage.getItem('shDateAsked'); sessionStorage.removeItem('shDateAsked');
    setTimeout(() => showNotification(`Created unscheduled. Ship date ${when} was sent to a manager for approval.`, 'info'), 300);
  }
  async function load() {
    S = await flApi('/shipments/' + SHIPMENT_ID);
    // Box labels need inventory access; without it the section simply isn't shown.
    S.boxes = hasPermission('inventory.view')
      ? await authenticatedFetch(`/box-labels?shipment_id=${SHIPMENT_ID}&per_page=200`).then(d => d.data || []).catch(() => null) : null;
    render();
  }

  /**
   * Where "Back to queue" goes: the queue as this tab last left it (its week and search), or else the queue
   * at the week this shipment ships, so it's on screen. Unscheduled shipments show on any week.
   */
  function queueUrl() {
    try {
      const kept = sessionStorage.getItem('fd.shippingQueueUrl');
      if (kept && kept.startsWith('/shipments/queue')) return kept;
    } catch (e) { /* storage off */ }
    if (!S?.ship_date) return '/shipments/queue';
    const d = new Date(S.ship_date.slice(0, 10) + 'T00:00:00');
    d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
    const start = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    return '/shipments/queue?start=' + start;
  }

  function render() {
    // Like the queue's cards: "WO# - Job name" as the title, the SHP number underneath.
    const names = S.jobs.map(j => j.job_name).concat(S.custom_jobs || []).join(', ') || S.dropoff_location?.name || '';
    document.getElementById('hdrNumber').textContent = [(S.work_orders || []).join(', '), names].filter(Boolean).join(' - ') || S.shipment_number;
    document.getElementById('hdrStatus').innerHTML = shStatus(S.status, S.pickup_by_others);
    document.getElementById('hdrJob').textContent = [S.shipment_number, S.trip, S.jobs.length ? 'Job ' + S.jobs.map(j => j.job_number).join(', ') : ''].filter(Boolean).join(' - ');
    renderDetails();
    renderElevations();
    renderVerifyBanner();
    renderQcHold();
    renderTickets();
    renderBoxes();

    const acts = [];
    if (S.status === 'awaiting_verification') acts.push(`<button class="btn btn-success" data-permission="shipments.manage" onclick="verifyDelivery()"><i class="ti ti-circle-check me-1"></i>Verify delivery</button>`);
    if (S.pickup_by_others && ['draft', 'pre_check_done'].includes(S.status)) acts.push(`<button class="btn btn-success" data-permission="shipments.manage" onclick="markPickedUp()"><i class="ti ti-package-export me-1"></i>Mark picked up</button>`);
    if (S.status === 'picked_up') acts.push(`<button class="btn btn-outline-secondary" data-permission="shipments.manage" onclick="reopenPickup()">Undo picked up</button>`);
    if (S.status === 'pre_check_done' && !S.pickup_by_others) acts.push(`<button class="btn btn-success" data-permission="shipments.manage" onclick="markShipped()"><i class="ti ti-truck me-1"></i>Mark shipped</button>`);
    if (!['awaiting_verification', 'delivered', 'delivered_issues', 'picked_up', 'cancelled'].includes(S.status)) acts.push(`<button class="btn btn-outline-danger" data-permission="shipments.manage" onclick="cancelShipment()">Cancel</button>`);
    if (!['awaiting_verification', 'delivered', 'delivered_issues', 'picked_up', 'cancelled'].includes(S.status)) acts.unshift(`<button class="btn" data-permission="shipments.manage" onclick="shipmentForm(S)"><i class="ti ti-edit me-1"></i>Edit</button>`);
    acts.unshift(`<button class="btn" onclick="openReport(this)"><i class="ti ti-file-type-pdf me-1"></i>Report PDF</button>`);
    acts.unshift(`<a class="btn btn-outline-secondary js-queue-link" href="${queueUrl()}" title="Back to the shipping queue"><i class="ti ti-arrow-left me-1"></i>Queue</a>`);
    document.getElementById('hdrActions').innerHTML = acts.join('');
    document.querySelectorAll('.js-queue-link').forEach(a => { a.href = queueUrl(); });

    renderInspectForm('pre');
    renderInspectForm('post');
    renderInspections();
    renderNav();
    showSection(section);
    if (typeof applyActionPermissions === 'function') applyActionPermissions();
  }

  // ---- pre-shipment checklist form (phone friendly, with camera capture) ----
  function renderInspectForm(phase) {
    const el = document.getElementById(phase + 'Card');
    const open = phase === 'pre' ? ['draft', 'pre_check_done'].includes(S.status) : S.status === 'shipped';
    if (!open) { el.innerHTML = ''; return; }
    const checklist = S[phase + '_checklist'];
    const label = phase === 'pre' ? 'Pre-shipment' : 'Delivery';
    if (!checklist.length) { el.innerHTML = `<div class="alert alert-warning">No ${phase === 'pre' ? 'pre-shipment' : 'post-delivery'} criteria apply to this shipment yet. Check what it is carrying, its elevations, and the criteria tags under Shipments &rarr; Checklist criteria.</div>`; return; }
    preFiles = [];
    el.innerHTML = `<form class="card mb-3" id="${phase}Form" data-permission="shipments.inspect" novalidate>
      <div class="card-header"><h3 class="card-title">${phase === 'pre' ? 'Pre-shipment inspection' : 'Record delivery — condition on arrival'}</h3></div>
      <div class="card-body">${checklist.flatMap(g => g.items).map(itemHtml).join('')}
        <div class="mt-3"><label class="form-label">${phase === 'pre' ? 'Other photos (whole load, strapping, labels…)' : 'Delivery photos (load as delivered, any damage, signed paperwork…)'}</label>${photoBtn(null)}<div class="d-flex flex-wrap gap-2 mt-2" id="thumbs-general"></div></div>
        <div class="mt-3"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div>
        ${phase === 'post' ? `<div class="mt-3" id="sigBox"><label class="form-label">Signature <span class="text-muted fw-normal small">(person receiving the delivery)</span></label>
          <div class="border rounded bg-white position-relative" style="max-width:480px"><canvas id="sigPad" style="display:block;width:100%;height:160px;touch-action:none;cursor:crosshair"></canvas>
            <span id="sigHint" class="position-absolute small" style="left:12px;right:12px;bottom:10px;border-top:1px dashed #9aa5b4;color:#7a8696;pointer-events:none">Sign here</span></div>
          <button type="button" class="btn btn-sm mt-2" id="sigClear"><i class="ti ti-eraser me-1"></i>Clear signature</button>
          <div class="mt-2" style="max-width:480px"><label class="form-label">Signed by (print name)</label><input type="text" class="form-control" name="signed_by" maxlength="120" autocomplete="off"></div></div>` : ''}
      </div>
      <div class="card-footer text-end"><button type="submit" class="btn btn-primary">${phase === 'pre' ? 'Save inspection' : 'Save delivery inspection'}</button></div></form>`;
    if (phase === 'post') sigPad = signaturePad(document.getElementById('sigPad'), document.getElementById('sigHint'), document.getElementById('sigClear'));
    el.querySelectorAll('.photo-input').forEach(inp => inp.addEventListener('change', onPhotos));
    el.querySelector('form').addEventListener('submit', ev => submitInspection(ev, phase));
    el.querySelectorAll('[data-item-id] input[type=radio]').forEach(r => r.addEventListener('change', () => { r.closest('[data-item-id]').classList.remove('border-danger'); }));
  }

  // Delivery signature: drawn dark on white with mouse, finger or pen; sent as a PNG.
  let sigPad = null;
  function signaturePad(canvas, hint, clearBtn) {
    const ctx = canvas.getContext('2d');
    let last = null, signed = false;
    const reset = () => {
      const r = canvas.getBoundingClientRect(), k = window.devicePixelRatio || 1;
      canvas.width = Math.max(1, Math.round(r.width * k)); canvas.height = Math.max(1, Math.round(r.height * k));
      ctx.setTransform(k, 0, 0, k, 0, 0);
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, r.width, r.height);
      ctx.strokeStyle = '#111'; ctx.fillStyle = '#111'; ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
      signed = false; hint.hidden = false;
    };
    const at = e => { const r = canvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
    canvas.addEventListener('pointerdown', e => {
      e.preventDefault(); canvas.setPointerCapture(e.pointerId); last = at(e);
      ctx.beginPath(); ctx.arc(last[0], last[1], 1.2, 0, Math.PI * 2); ctx.fill();
      signed = true; hint.hidden = true;
      document.getElementById('sigBox').classList.remove('border', 'border-danger', 'rounded', 'p-2');
    });
    canvas.addEventListener('pointermove', e => {
      if (!last) return;
      const p = at(e); ctx.beginPath(); ctx.moveTo(last[0], last[1]); ctx.lineTo(p[0], p[1]); ctx.stroke(); last = p;
    });
    ['pointerup', 'pointercancel'].forEach(t => canvas.addEventListener(t, () => { last = null; }));
    clearBtn.addEventListener('click', reset);
    requestAnimationFrame(reset);
    return { signed: () => signed, blob: () => new Promise(r => canvas.toBlob(r, 'image/png')) };
  }

  function photoBtn(itemId) {
    return `<label class="btn btn-sm"><i class="ti ti-camera me-1"></i>Add photos<input type="file" class="d-none photo-input" accept="image/*" multiple data-item="${itemId ?? ''}"></label>`;
  }

  function itemHtml(i) {
    let input;
    if (i.input_type === 'pass_fail') {
      input = `<div class="btn-group w-100">${['pass', 'fail', 'na'].map(v => `<input type="radio" class="btn-check" name="v${i.id}" id="v${i.id}-${v}" value="${v}" autocomplete="off">
        <label for="v${i.id}-${v}" class="btn btn-outline-${v === 'fail' ? 'danger' : v === 'pass' ? 'success' : 'secondary'}">${v === 'na' ? 'N/A' : v[0].toUpperCase() + v.slice(1)}</label>`).join('')}</div>`;
    } else if (i.input_type === 'number') {
      input = `<div class="input-group"><input type="number" step="any" inputmode="decimal" class="form-control" name="v${i.id}">${i.unit ? `<span class="input-group-text">${esc(i.unit)}</span>` : ''}</div>`;
    } else if (i.input_type === 'choice') {
      input = `<select class="form-select" name="v${i.id}"><option value="">Select…</option>${(i.options || []).map(o => `<option>${esc(o)}</option>`).join('')}</select>`;
    } else if (i.input_type === 'photo') {
      input = '';
    } else input = `<input type="text" class="form-control" name="v${i.id}" maxlength="255">`;
    return `<div class="border rounded p-2 mb-2" data-item-id="${i.id}" data-type="${i.input_type}">
      <div class="fw-bold mb-1">${esc(i.label)}${i.required ? '' : ' <span class="text-muted fw-normal small">(optional)</span>'}${i.photo_required || i.input_type === 'photo' ? ' <i class="ti ti-camera text-muted" title="Photo needed"></i>' : ''}</div>
      ${input}
      <div class="d-flex flex-wrap gap-2 align-items-center mt-2">${photoBtn(i.id)}<div class="d-flex flex-wrap gap-2" id="thumbs-${i.id}"></div></div>
      <input type="text" class="form-control form-control-sm mt-2" name="c${i.id}" placeholder="Comment (optional)" maxlength="1000"></div>`;
  }

  // Phone photos are 3-8 MB; downscale before upload.
  function shrink(file, maxSide = 1600, quality = 0.8) {
    return new Promise(resolve => {
      const img = new Image(), url = URL.createObjectURL(file);
      img.onload = () => {
        const k = Math.min(1, maxSide / Math.max(img.width, img.height));
        const c = document.createElement('canvas'); c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(b => resolve(b ? new File([b], 'photo.jpg', { type: 'image/jpeg' }) : file), 'image/jpeg', quality);
      };
      img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  async function onPhotos(e) {
    const itemId = e.target.dataset.item ? +e.target.dataset.item : null;
    for (const f of e.target.files) {
      const small = await shrink(f);
      preFiles.push({ file: small, itemId, url: URL.createObjectURL(small) });
    }
    e.target.value = '';
    drawThumbs();
  }

  function drawThumbs() {
    document.querySelectorAll('[id^=thumbs-]').forEach(t => { t.innerHTML = ''; });
    preFiles.forEach((p, idx) => {
      const t = document.getElementById('thumbs-' + (p.itemId ?? 'general'));
      if (t) t.insertAdjacentHTML('beforeend', `<div class="position-relative"><img src="${p.url}" style="height:56px;border-radius:4px">
        <button type="button" class="btn-close position-absolute top-0 end-0 bg-white" style="transform:scale(.7)" onclick="removePhoto(${idx})"></button></div>`);
    });
  }
  function removePhoto(idx) { preFiles.splice(idx, 1); drawThumbs(); }

  async function submitInspection(e, phase) {
    e.preventDefault();
    const form = e.target;
    const answers = {};
    form.querySelectorAll('[data-item-id]').forEach(box => {
      const id = box.dataset.itemId;
      const ctl = box.querySelector(`[name="v${id}"]:checked`) || box.querySelector(`select[name="v${id}"], input[name="v${id}"]:not([type=radio])`);
      const photos = preFiles.map((p, idx) => p.itemId === +id ? idx : -1).filter(x => x >= 0);
      const isPhoto = box.dataset.type === 'photo';
      answers[id] = { value: isPhoto ? String(photos.length) : (ctl ? ctl.value : ''), comment: form.elements['c' + id].value, photos };
    });
    // Unanswered optional items are simply omitted; the server enforces required ones and photos.
    const fd = new FormData();
    fd.append('answers', JSON.stringify(answers));
    fd.append('notes', form.elements.notes.value);
    preFiles.forEach(p => fd.append('photos[]', p.file, 'photo.jpg'));
    if (phase === 'post' && sigPad) {
      const name = form.elements.signed_by.value.trim();
      if (sigPad.signed()) {
        if (!name) {
          showNotification('Print the name of the person who signed.', 'danger');
          document.getElementById('sigBox').classList.add('border', 'border-danger', 'rounded', 'p-2');
          form.elements.signed_by.focus();
          return;
        }
        fd.append('signature', await sigPad.blob(), 'signature.png');
        fd.append('signed_by', name);
      } else if (!confirm('Nobody has signed for this delivery. Save it without a signature?')) {
        document.getElementById('sigBox').scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
    }
    const btn = form.querySelector('[type=submit]'); btn.disabled = true;
    try {
      await authenticatedUpload(`/shipments/${SHIPMENT_ID}/${phase}-inspection`, fd);
      showNotification(phase === 'pre' ? 'Pre-shipment inspection saved.' : 'Delivery recorded.', 'success');
      await load();
    } catch (err) {
      const msgs = err.data && err.data.errors ? Object.values(err.data.errors).flat() : [err.message || 'Could not save'];
      showNotification(msgs.slice(0, 3).join(' '), 'danger');
      btn.disabled = false;
    }
  }

  // Session-cookie auth: fetch the PDF with credentials, then open the blob.
  async function openReport(btn) {
    btn.disabled = true;
    try {
      const res = await fetch(`/api/v1/shipments/${SHIPMENT_ID}/report`, { credentials: 'include', headers: { Accept: 'application/pdf' } });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const url = URL.createObjectURL(await res.blob());
      window.open(url, '_blank');
      setTimeout(() => URL.revokeObjectURL(url), 60000);
    } catch (e) { showNotification('Could not build the report.', 'danger'); }
    btn.disabled = false;
  }

  // "Assemble (on hold), CNC": what the work order still has open on an elevation.
  const openSteps = e => (e.open_steps || []).map(s => s.name + (s.status === 'pending' ? '' : ' (' + s.status.replace(/_/g, ' ') + ')')).join(', ');
  const canCompleteElevs = () => hasPermission('fabrication.work-orders.edit');

  // Shipping or verifying can complete elevations; one picked for QC is asked about first (QcGuard).
  async function postCompleting(path, body) {
    const send = () => fetch('/api/v1' + path, { method: 'POST', credentials: 'include', body: JSON.stringify(body),
      headers: { ...QcGuard._headers(), 'Content-Type': 'application/json' } });
    let r;
    try { r = await QcGuard.handle(await send(), () => { body.qc_ack = true; return send(); }); }
    catch (e) { showNotification('Request failed. Check your connection.', 'danger'); throw e; }
    if (!r) throw new Error('cancelled');
    if (!r.ok) {
      const d = await r.json().catch(() => ({}));
      showNotification((d.errors && Object.values(d.errors).flat()[0]) || d.message || 'Request failed', 'danger');
      throw new Error(d.message || 'Request failed');
    }
  }

  async function markShipped() {
    const ship = async ids => {
      await postCompleting(`/shipments/${SHIPMENT_ID}/ship`, { complete_elevation_ids: ids });
      showNotification('Marked shipped. The crew can now inspect it on delivery in the field app.', 'success');
      load();
    };
    // Settle what the work order doesn't show as complete now, not when the delivery is verified.
    const behind = (S.elevations || []).filter(e => !e.partial && !e.complete);
    if (!behind.length) return ship([]);
    flModal('Ship ' + S.shipment_number,
      `<div class="col-12"><div class="fw-bold">Not complete on the work order</div>
        <div class="form-hint mb-2">${canCompleteElevs() ? 'Tick the ones that are finished and all on this truck: they are marked complete on the work order.' : 'Ask the office to complete any that are finished before you ship.'} The others ship as <b>partial</b> and the rest goes on a follow-up delivery.</div>
        ${behind.map(e => `<label class="form-check mb-1">${canCompleteElevs() ? `<input type="checkbox" class="form-check-input" data-finished="${e.id}">` : ''}<span class="form-check-label">${esc(e.tag || '#' + e.id)}${e.type ? ` <span class="text-muted">${esc(e.type)}</span>` : ''}<span class="form-check-description">${openSteps(e) ? 'Still open: ' + esc(openSteps(e)) : 'All steps done'}</span></span></label>`).join('')}</div>`,
      f => ship([...f.querySelectorAll('[data-finished]:checked')].map(c => +c.dataset.finished)), 'Mark shipped');
  }
  function cancelShipment() {
    flModal('Cancel ' + S.shipment_number,
      `<div class="col-12"><div class="alert alert-warning mb-0">This takes the shipment off the queue and hides it from the field app.</div></div>` +
      flText('reason', 'Reason for cancelling (required)', '', 3),
      async f => {
        const reason = (f.querySelector('[name=reason]').value || '').trim();
        if (reason.length < 3) { showNotification('Enter a reason for cancelling.', 'warning'); throw new Error('no reason'); }
        await flApi(`/shipments/${SHIPMENT_ID}/cancel`, 'POST', { reason });
        await load();
      }, 'Cancel shipment');
  }

  // ---- delivery verification & signed tickets ----
  const docKb = b => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  const docUrl = d => `/api/v1/shipments/${S.id}/documents/${d.id}`;

  // An elevation on the load picked for QC and not yet passed keeps the truck in the yard.
  function renderQcHold() {
    const el = document.getElementById('qcHoldBanner');
    if (!S.qc_hold) { el.innerHTML = ''; return; }
    const canRelease = typeof hasPermission === 'function' && hasPermission('quality.inspections.override');
    const rows = (S.qc_blockers || []).map(b => `<li>${esc(b.label)}${b.status === 'failed' ? ' <span class="badge bg-red-lt">failed QC</span>' : ''}
        ${canRelease && b.sample_id ? ` <button class="btn btn-sm btn-outline-danger ms-2" onclick="releaseQc(${b.sample_id})">Release without inspection</button>` : ''}</li>`).join('');
    el.innerHTML = `<div class="alert alert-danger d-flex gap-3 mb-3"><i class="ti ti-truck-off fs-2"></i><div class="flex-grow-1">
      <b>Held for QC inspection.</b> This shipment cannot ship or be picked up until these elevations pass their QC inspection
      (recorded on the shop floor display or under <a href="/fabrication/quality#inspections">Quality &rarr; Inspections</a>):
      <ul class="mb-0 mt-1">${rows}</ul></div></div>`;
  }

  async function releaseQc(sampleId) {
    const label = (S.qc_blockers || []).find(b => b.sample_id === sampleId)?.label || 'this elevation';
    const reason = prompt(`Release ${label} to ship WITHOUT a passed QC inspection? This is logged on the compliance audit. Reason:`);
    if (!reason) return;
    try {
      await flApi(`/quality-inspections/samples/${sampleId}/override`, 'POST', { reason });
      showNotification('Released from the QC hold.', 'success');
      load();
    } catch (e) { /* flApi already showed the error */ }
  }

  function renderVerifyBanner() {
    const el = document.getElementById('verifyBanner');
    if (S.status === 'awaiting_verification') {
      const n = byPhase('post')[0];
      const bad = n && n.result !== 'pass';
      el.innerHTML = `<div class="alert alert-${bad ? 'warning' : 'info'} d-flex align-items-center gap-3">
        <i class="ti ti-clipboard-check fs-2"></i>
        <div class="flex-grow-1"><b>Delivery received &mdash; waiting for office verification.</b><br>
          <span class="small">${bad ? 'The crew reported problems on delivery. Review the inspection, ' : 'Review the delivery inspection, '}upload the signed shipping ticket, then verify.
          ${(S.documents || []).length ? '' : '<b>No signed ticket has been uploaded yet.</b>'}</span></div>
        <button class="btn btn-success" data-permission="shipments.manage" onclick="verifyDelivery()">Verify delivery</button></div>`;
    } else if (S.verified_at) {
      el.innerHTML = `<div class="alert alert-success mb-3"><i class="ti ti-circle-check me-1"></i><b>Verified</b> by ${esc(S.verifier?.name || 'the office')} on ${flDate(S.verified_at)}${S.verification_notes ? ' &mdash; ' + esc(S.verification_notes) : ''}</div>`;
    } else el.innerHTML = '';
  }

  function verifyDelivery() {
    const none = !(S.documents || []).length;
    const elevs = S.elevations || [];
    const name = e => esc(e.tag || '#' + e.id) + (e.type ? ` <span class="text-muted">${esc(e.type)}</span>` : '');
    // Partial ones carry over; incomplete-but-untagged ones are the office's call (ticked = not fully delivered).
    // Ones the system tagged by itself when the truck left are still a question, not a fact.
    const partial = elevs.filter(e => e.partial && !e.auto_partial);
    const unsure = elevs.filter(e => e.auto_partial || (!e.partial && !e.complete));
    const why = e => e.complete ? `Completed on the work order ${flDate(e.completed_on)}` : openSteps(e) ? 'Still open: ' + esc(openSteps(e)) : 'Not marked complete';
    const going = e => (e.continues_on || []).length ? `<span class="text-muted">→ ${e.continues_on.map(x => esc(x.number)).join(', ')}</span>` : '<span class="text-muted">→ new delivery card</span>';
    const partialHtml = partial.length ? `<div class="col-12"><div class="alert alert-warning mb-0">
        <div class="fw-bold mb-1">These elevations are incomplete and will be added to a new delivery card:</div>
        <ul class="mb-0 ps-3">${partial.map(e => `<li>${name(e)} ${going(e)}${e.partial_note ? `<div class="small text-muted">${esc(e.partial_note)}</div>` : ''}</li>`).join('')}</ul></div></div>` : '';
    const unsureHtml = unsure.length ? `<div class="col-12"><div class="fw-bold">Not complete on the work order when it shipped</div>
        <div class="form-hint mb-1">Ticked ones count as partly delivered and go on a follow-up delivery. Untick any that were fully delivered.</div>
        ${unsure.map(e => `<label class="form-check mb-1"><input type="checkbox" class="form-check-input" data-incomplete="${e.id}" checked><span class="form-check-label">${name(e)}<span class="form-check-description">${why(e)}</span></span></label>`).join('')}
        ${canCompleteElevs() && unsure.some(e => !e.complete) ? '<label class="form-check mt-2"><input type="checkbox" class="form-check-input" name="complete_unticked" checked><span class="form-check-label">Also mark the unticked ones complete on the work order</span></label>' : ''}</div>` : '';
    flModal('Verify ' + S.shipment_number,
      `<div class="col-12"><p class="mb-0">Confirm the delivery has been reviewed. The shipment will be closed out as ${byPhase('post')[0] && byPhase('post')[0].result !== 'pass' ? '<b>delivered with issues</b>' : '<b>delivered</b>'}.</p></div>` +
      (none ? `<div class="col-12"><div class="alert alert-warning mb-0">No signed shipping ticket has been uploaded for this shipment.</div></div>` : '') +
      partialHtml + unsureHtml +
      flText('notes', 'Verification notes (optional)', '', 3),
      async f => {
        const ids = [...f.querySelectorAll('[data-incomplete]:checked')].map(c => +c.dataset.incomplete);
        const whole = unsure.filter(e => !ids.includes(e.id));
        const complete = f.querySelector('[name=complete_unticked]')?.checked ? whole.filter(e => !e.complete).map(e => e.id) : [];
        await postCompleting(`/shipments/${SHIPMENT_ID}/verify`, { notes: (f.querySelector('[name=notes]').value || '').trim() || null, partial_elevation_ids: ids,
          delivered_elevation_ids: whole.filter(e => e.auto_partial).map(e => e.id), complete_elevation_ids: complete });
        await load();
        const cards = [...new Set((S.elevations || []).filter(e => e.partial).flatMap(e => (e.continues_on || []).map(x => x.number)))];
        showNotification('Delivery verified.' + (cards.length ? ` Incomplete elevations are on ${cards.join(', ')}.` : ''), 'success');
      }, 'Verify delivery');
  }

  function renderTickets() {
    const docs = S.documents || [];
    const pick = !!S.pickup_by_others;
    const canUpload = S.status !== 'cancelled' && (pick || !['draft', 'pre_check_done'].includes(S.status));
    const locked = ['delivered', 'delivered_issues'].includes(S.status);
    document.querySelector('[data-section="tickets"]').innerHTML = `<div class="card"><div class="card-header"><h3 class="card-title">${pick ? 'Photos &amp; documents' : 'Signed shipping tickets'}</h3></div>
      <div class="card-body">${canUpload ? `<div data-permission="shipments.manage" class="mb-3"><label class="btn btn-primary"><i class="ti ti-upload me-1"></i>${pick ? 'Add photos or documents' : 'Upload PDF or photo'}
          <input type="file" class="d-none" id="ticketInput" accept="application/pdf,image/*" multiple></label>
          <span class="text-muted small ms-2">${pick ? 'Optional. ' : ''}PDF, JPG, PNG or WebP, up to 15 MB each.</span></div>` : '<div class="text-muted mb-3">Tickets can be attached once the shipment has shipped.</div>'}
        ${docs.length ? `<div class="list-group list-group-flush">${docs.map(d => `<div class="list-group-item d-flex align-items-center gap-2 px-0">
          ${pick && d.file_mime !== 'application/pdf' ? `<a href="${docUrl(d)}" target="_blank" rel="noopener"><img src="${docUrl(d)}" alt="" style="width:72px;height:56px;object-fit:cover" class="rounded border"></a>`
            : `<i class="ti ${d.file_mime === 'application/pdf' ? 'ti-file-type-pdf text-danger' : 'ti-photo text-azure'} fs-2"></i>`}
          <div class="flex-grow-1"><a href="${docUrl(d)}" target="_blank" rel="noopener">${esc(d.original_name)}</a>
            <div class="small text-muted">${docKb(d.file_size)} &middot; ${esc(d.uploader?.name || '')} &middot; ${flDate(d.created_at)}</div></div>
          ${locked ? '' : `<button class="btn btn-sm btn-outline-danger" data-permission="shipments.manage" onclick="deleteTicket(${d.id})"><i class="ti ti-trash"></i></button>`}</div>`).join('')}</div>`
          : `<div class="text-muted">${pick ? 'No photos added yet.' : 'No tickets uploaded yet.'}</div>`}</div></div>`;
    document.getElementById('ticketInput')?.addEventListener('change', uploadTickets);
  }

  function markPickedUp() {
    flModal('Mark picked up by others',
      `<div class="col-12 small text-muted">Records that someone else collected this shipment. No inspection is needed; you can add photos afterwards.</div>` +
      flField('picked_up_by', 'Picked up by (company / person)', S.picked_up_by || '', 'text', '', 'col-12') +
      flField('picked_up_at', 'Picked up on', new Date().toISOString().substring(0, 10), 'date') +
      flText('note', 'Note (optional)', '', 2),
      async f => {
        const d = flFormData(f);
        if (!(d.picked_up_by || '').trim()) { showNotification('Who picked it up?', 'warning'); throw new Error('no name'); }
        await flApi(`/shipments/${SHIPMENT_ID}/picked-up`, 'POST', { picked_up_by: d.picked_up_by, picked_up_at: d.picked_up_at || null, note: d.note || null });
        showNotification('Marked picked up.', 'success'); load();
      }, 'Mark picked up');
  }

  async function reopenPickup() {
    await flApi(`/shipments/${SHIPMENT_ID}/reopen-pickup`, 'POST', {}); showNotification('Pickup undone.', 'success'); load();
  }

  async function uploadTickets(e) {
    const files = [...e.target.files]; e.target.value = '';
    if (!files.length) return;
    const fd = new FormData();
    files.forEach(f => fd.append('files[]', f));
    try {
      await authenticatedUpload(`/shipments/${SHIPMENT_ID}/documents`, fd);
      showNotification(files.length > 1 ? 'Tickets uploaded.' : 'Ticket uploaded.', 'success');
      await load();
    } catch (err) {
      const msgs = err.data && err.data.errors ? Object.values(err.data.errors).flat() : [err.message || 'Upload failed'];
      showNotification(msgs.slice(0, 3).join(' '), 'danger');
    }
  }

  async function deleteTicket(id) {
    if (!confirm('Remove this document?')) return;
    await flApi(`/shipments/${SHIPMENT_ID}/documents/${id}`, 'DELETE');
    await load();
  }

  // ---- results ----
  function valueCell(i) {
    if (i.input_type === 'pass_fail') {
      const m = { pass: ['Pass', 'success'], fail: ['Fail', 'danger'], na: ['N/A', 'secondary'] }[i.value] || [i.value, 'secondary'];
      return flBadge(m[0], m[1]);
    }
    if (i.input_type === 'photo') return `<i class="ti ti-camera"></i> ${esc(i.value)} photo${i.value === '1' ? '' : 's'}`;
    return esc(i.value) + (i.unit ? ' ' + esc(i.unit) : '');
  }

  const SECTIONS = [['details', 'Details', 'ti-info-circle'], ['elevations', 'Elevations', 'ti-building'], ['pre', 'Pre-shipment inspection', 'ti-clipboard-check'],
    ['pre-photos', 'Pre-shipment photos', 'ti-camera'], ['post', 'Post-delivery inspection', 'ti-truck-delivery'],
    ['post-photos', 'Post-delivery photos', 'ti-photo'], ['tickets', 'Signed tickets', 'ti-file-certificate'], ['boxes', 'Boxes', 'ti-package']];

  // Pickups by others have no inspections: only details, elevations and photos/documents.
  const sectionsNow = () => (S && S.pickup_by_others ? SECTIONS.filter(x => ['details', 'elevations', 'tickets', 'boxes'].includes(x[0])) : SECTIONS)
    .filter(x => x[0] !== 'boxes' || (S && S.boxes));
  const byPhase = ph => S.inspections.filter(n => n.phase === ph);
  const photoCount = ph => byPhase(ph).reduce((t, n) => t + n.photos.length, 0);

  function sectionBadge(key) {
    if (key === 'pre' || key === 'post') {
      const n = byPhase(key)[0];                          // newest first
      return n ? shResult(n.result) : flBadge(key === 'post' && S.status === 'shipped' ? 'Waiting' : 'None', 'secondary');
    }
    if (key.endsWith('-photos')) return flBadge(photoCount(key.replace('-photos', '')), 'secondary');
    if (key === 'elevations') return flBadge((S.elevations || []).length, (S.elevations || []).length ? 'azure' : 'secondary');
    if (key === 'boxes') return flBadge(S.boxes.length, S.boxes.length ? 'azure' : 'secondary');
    if (key === 'tickets') return flBadge((S.documents || []).length, (S.documents || []).length ? 'success' : 'secondary');
    return '';
  }

  function renderNav() {
    document.getElementById('reportNav').innerHTML = sectionsNow().map(([key, label, icon]) => `<a href="#${key}" data-nav="${key}"
      class="list-group-item list-group-item-action d-flex align-items-center gap-2"><i class="ti ${icon}"></i><span class="flex-grow-1">${label}</span>${sectionBadge(key)}</a>`).join('');
    document.querySelectorAll('[data-nav]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); history.replaceState(null, '', '#' + a.dataset.nav); showSection(a.dataset.nav); }));
  }

  function showSection(key) {
    if (!sectionsNow().some(x => x[0] === key)) key = 'details';
    section = key;
    document.querySelectorAll('[data-section]').forEach(p => p.classList.toggle('d-none', p.dataset.section !== key));
    document.querySelectorAll('[data-nav]').forEach(a => a.classList.toggle('active', a.dataset.nav === key));
  }

  const placeLine = (loc, addr) => !loc ? '—' : esc(loc.name) + (addr ? ` <span class="text-muted">· ${esc(addr)}</span>` : '');

  /** Box labels going out on this shipment (made on the Box Labels page, which links back here). */
  function renderBoxes() {
    if (!S.boxes) return;
    document.querySelector('[data-section="boxes"]').innerHTML = `<div class="card"><div class="card-header"><h3 class="card-title">Boxes</h3>
      <div class="card-actions"><a class="btn btn-sm" href="/box-labels?shipment_id=${SHIPMENT_ID}">Open in Box Labels</a></div></div>
      ${S.boxes.length ? `<div class="list-group list-group-flush">${S.boxes.map(b => `<a class="list-group-item list-group-item-action d-flex align-items-center gap-2" href="/box-labels/${b.id}">
        <i class="ti ti-package"></i><span class="flex-grow-1"><strong>${esc(b.box_number)}</strong>${b.name ? ' · ' + esc(b.name) : ''}</span>
        <span class="text-muted small">${b.items_count} line${b.items_count === 1 ? '' : 's'}</span></a>`).join('')}</div>`
        : '<div class="card-body text-muted">No boxes on this shipment. Pick this shipment when you make a box label.</div>'}</div>`;
  }

  function renderDetails() {
    document.querySelector('[data-section="details"]').innerHTML = `<div class="card"><div class="card-header"><h3 class="card-title">Details</h3></div><div class="card-body"><dl class="row mb-0">
      <dt class="col-sm-3">${S.jobs.length + (S.custom_jobs || []).length > 1 ? 'Jobs' : 'Job'}</dt><dd class="col-sm-9">${(S.jobs.length || (S.custom_jobs || []).length) ? S.jobs.map(j => esc(j.job_name) + ' <span class="text-muted">' + esc(j.job_number) + '</span>').concat((S.custom_jobs || []).map(n => esc(n) + ' <span class="text-muted">(custom)</span>')).join('<br>') : '—'}</dd>
      ${S.status === 'cancelled' ? `<dt class="col-sm-3 text-danger">Cancelled</dt><dd class="col-sm-9">${esc(S.cancel_reason || '—')}<div class="text-muted small">${S.canceller ? esc(S.canceller.name) + ' · ' : ''}${flDate(S.cancelled_at)}</div></dd>` : ''}
      ${S.pickup_by_others ? `<dt class="col-sm-3">Pickup by others</dt><dd class="col-sm-9">${flBadge('No inspection needed', 'teal')} ${esc(S.picked_up_by || 'Not yet named')}${S.picked_up_at ? ' <span class="text-muted">· collected ' + flDate(S.picked_up_at) + '</span>' : ' <span class="text-muted">· waiting to be collected</span>'}</dd>`
        : `<dt class="col-sm-3">Pickup</dt><dd class="col-sm-9">${placeLine(S.pickup_location, S.pickup_address)}</dd>
      <dt class="col-sm-3">Drop off</dt><dd class="col-sm-9">${placeLine(S.dropoff_location, S.dropoff_address)}</dd>`}
      <dt class="col-sm-3">Ship date</dt><dd class="col-sm-9">${flDate(S.ship_date)}</dd>
      <dt class="col-sm-3">Carrier</dt><dd class="col-sm-9">${esc(S.carrier || '—')}</dd>
      <dt class="col-sm-3">Destination</dt><dd class="col-sm-9">${esc(S.destination || '—')}</dd>
      ${S.pickup_by_others && !S.loads.length ? '' : `<dt class="col-sm-3">Loads</dt><dd class="col-sm-9">${S.loads.map(l => `${flBadge(l.type.name, 'azure')}${l.piece_count ? ' ×' + l.piece_count : ''}`).join(' &nbsp; ')}</dd>`}
      <dt class="col-sm-3">Notes</dt><dd class="col-sm-9">${esc(S.notes || '—')}</dd></dl></div></div>`;
  }

  // ---- elevations on this shipment: pick, split into another trip, tag partial delivery ----
  const ELEV_STATE = { delivered: ['Delivered', 'success'], in_transit: ['On a truck', 'cyan'], scheduled: ['On a shipment', 'blue'], partial: ['Partly delivered', 'warning'], unscheduled: ['Not scheduled', 'secondary'] };
  const canChangeElevs = () => ['draft', 'pre_check_done'].includes(S.status);
  const canFlagElevs = () => !['cancelled', 'delivered', 'delivered_issues'].includes(S.status);

  function renderElevations() {
    const el = document.querySelector('[data-section="elevations"]');
    const rows = S.elevations || [];
    el.innerHTML = `<div class="card"><div class="card-header"><h3 class="card-title">Elevations${S.trip ? ' <span class="text-muted fs-5">· ' + esc(S.trip) + '</span>' : ''}</h3>
      <div class="card-actions btn-list" data-permission="shipments.manage">
        ${canChangeElevs() ? `<button class="btn btn-sm btn-primary" onclick="pickElevations()"><i class="ti ti-list-check me-1"></i>Select elevations</button>
        <button class="btn btn-sm" onclick="splitShipment()" ${rows.length ? '' : 'disabled'}><i class="ti ti-arrows-split me-1"></i>Split into another trip</button>` : ''}
        ${canFlagElevs() ? `<button class="btn btn-sm" onclick="previouslyDelivered()"><i class="ti ti-truck-delivery me-1"></i>Previously delivered…</button>` : ''}</div></div>
      <div class="table-responsive"><table class="table card-table table-vcenter"><thead><tr><th>Elevation</th><th>Type</th><th>Qty</th><th>Delivery</th><th></th></tr></thead><tbody>
      ${rows.map(e => `<tr${e.qc_pending ? ` style="background-image:repeating-linear-gradient(135deg, rgba(247,103,7,.22) 0 6px, transparent 6px 12px);box-shadow:inset 4px 0 0 #f76707" title="QC inspection pending"` : ''}>
        <td class="fw-bold">${esc(e.tag || '#' + e.id)}${e.qc_pending ? `<div class="small fw-normal" style="color:#c2410c"><i class="ti ti-zoom-check me-1"></i>${e.qc_pending === 'failed' ? 'Failed QC — re-inspection pending' : 'QC inspection pending'}</div>` : ''}</td><td>${esc(e.type || '—')}</td>
        <td>${e.ship_quantity != null ? `<span class="fw-bold text-warning">${e.ship_quantity}</span> <span class="text-muted">of ${e.quantity}</span>` : (e.quantity ?? '')}</td>
        <td>${e.partial ? flBadge('Partial', 'warning') + `<div class="small text-muted">${esc(e.partial_note || '')}</div>` : '<span class="text-muted">Complete</span>'}
          ${!e.partial && !e.complete ? '<div class="small text-warning"><i class="ti ti-alert-triangle me-1"></i>Not complete on the work order' + (openSteps(e) ? ' <span class="text-muted">(' + esc(openSteps(e)) + ')</span>' : '') + '</div>' : ''}
          ${e.partial && (e.continues_on || []).length ? `<div class="small"><i class="ti ti-truck me-1"></i>Rest on ${e.continues_on.map(x => `<a href="/shipments/${x.id}">${esc(x.number)}</a>`).join(', ')}</div>` : ''}
          ${(e.outstanding || []).map(o => `<div class="small text-warning"><i class="ti ti-corner-down-right me-1"></i>Delivered as part of ${esc(o.number)}${o.note ? ` <span class="text-muted">(${esc(o.note)})</span>` : ''}</div>`).join('')}</td>
        <td class="text-end">${canFlagElevs() ? `<button class="btn btn-sm" data-permission="shipments.manage" onclick="flagElevation(${e.id})">${e.partial ? 'Edit partial' : 'Mark partial'}</button>` : ''}</td></tr>`).join('')
        || '<tr><td colspan="5" class="text-center text-muted py-4">No elevations on this shipment yet.</td></tr>'}
      </tbody></table></div>
      <div class="card-footer small text-muted">A partially delivered elevation is added to the next open shipment for its work order (or a new trip) once this one is received, and can also be picked by hand.</div></div>`;
  }

  async function pickElevations() {
    const data = await flApi(`/shipments/${SHIPMENT_ID}/elevations`);
    const body = data.work_orders.map(wo => `<div class="col-12"><div class="fw-bold mb-1">${esc(wo.label)}</div>${wo.elevations.map(e => {
      const st = ELEV_STATE[e.state] || [e.state, 'secondary'];
      const shippedElsewhere = e.other_shipments.some(x => x.status === 'shipped' && !x.partial);
      const blocked = !e.on_this && (e.state === 'delivered' || shippedElsewhere);
      const prev = e.previously_delivered;
      const other = e.other_shipments.filter(x => ['draft', 'pre_check_done'].includes(x.status));
      const notes = [...(e.outstanding || []).filter(o => o.note).map(o => ({ date: o.date, note: o.note, id: o.id, number: o.number })),
        ...(prev && prev.note ? [{ date: prev.on, note: prev.note, id: null, number: 'Marked previously delivered' }] : [])];
      return `<div><label class="form-check d-flex align-items-center gap-2 mb-0 ${blocked ? 'opacity-50' : ''}"><input type="checkbox" class="form-check-input mt-0" data-elev="${e.id}" ${e.on_this ? 'checked' : ''} ${blocked ? 'disabled' : ''}>
        <span class="form-check-label fw-bold">${esc(e.tag || '#' + e.id)}</span>
        ${prev ? flBadge('Delivered earlier' + (prev.on ? ' ' + flDate(prev.on) : ''), 'success') : flBadge(st[0], st[1])}
        ${other.length && !e.on_this ? `<span class="small text-muted">moves from ${other.map(x => esc(x.number)).join(', ')}</span>` : ''}
        ${notes.length ? `<button type="button" class="btn btn-sm btn-icon btn-ghost-secondary ms-auto" title="Notes from earlier shipments" onclick="event.preventDefault(); document.getElementById('elevnotes-${e.id}').classList.toggle('d-none')"><i class="ti ti-notes"></i></button>` : ''}</label>
        ${notes.length ? `<div class="d-none small border rounded p-2 ms-4 mb-1 bg-body-tertiary" id="elevnotes-${e.id}">${notes.map(n => `<div class="mb-1"><span class="text-muted">${n.date ? flDate(n.date) : 'No ship date'}</span> ·
          ${n.id ? `<a href="/shipments/${n.id}#elevations" target="_blank">${esc(n.number)}</a>` : esc(n.number)}: ${esc(n.note)}</div>`).join('')}</div>` : ''}</div>`;
    }).join('') || '<div class="text-muted small">No elevations on this work order yet.</div>'}</div>`).join('') || '<div class="col-12 text-muted">This shipment has no work order. Link a job (Edit) first.</div>';
    flModal('Select elevations for ' + S.shipment_number, body, async f => {
      const ids = [...f.querySelectorAll('[data-elev]:checked')].map(c => +c.dataset.elev);
      await flApi(`/shipments/${SHIPMENT_ID}/elevations`, 'PUT', { elevation_ids: ids }); load();
    }, 'Save', 'modal-lg');
  }

  function splitShipment() {
    const body = `<div class="col-12 small text-muted">Creates a new draft for the same work order (same jobs, destination and categories). Tick the elevations that should go on the new trip.</div>` +
      S.elevations.map(e => `<div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" data-elev="${e.id}"><span class="form-check-label">${esc(e.tag || '#' + e.id)} <span class="text-muted">${esc(e.type || '')}${e.quantity ? ' ×' + e.quantity : ''}</span></span></label></div>`).join('');
    flModal('Split ' + S.shipment_number, body, async f => {
      const ids = [...f.querySelectorAll('[data-elev]:checked')].map(c => +c.dataset.elev);
      const r = await flApi(`/shipments/${SHIPMENT_ID}/split`, 'POST', { elevation_ids: ids });
      showNotification('Created ' + r.shipment_number, 'success');
      location.href = '/shipments/' + r.id;
    }, 'Split');
  }

  // Elevations delivered outside this system (e.g. before shipments were tracked): they drop off every open shipment and read as delivered.
  async function previouslyDelivered() {
    const data = await flApi(`/shipments/${SHIPMENT_ID}/elevations`);
    const row = (e, attr, label) => `<label class="form-check d-flex align-items-center gap-2"><input type="checkbox" class="form-check-input mt-0" ${attr}="${e.id}">
      <span class="form-check-label">${esc(e.tag || '#' + e.id)} <span class="text-muted">${esc(e.type || '')}${e.quantity ? ' ×' + e.quantity : ''}</span></span>${label || ''}</label>`;
    const open = [], marked = [];
    data.work_orders.forEach(wo => wo.elevations.forEach(e => {
      if (e.previously_delivered) marked.push([wo, e]);
      else if (e.state !== 'delivered' && !e.other_shipments.some(x => ['shipped', 'awaiting_verification', 'delivered', 'delivered_issues'].includes(x.status))) open.push([wo, e]);
    }));
    const group = list => [...new Set(list.map(([wo]) => wo.label))].map(l => `<div class="col-12"><div class="fw-bold mb-1">${esc(l)}</div>${list.filter(([wo]) => wo.label === l).map(([, e]) => row(e, list === marked ? 'data-unmark' : 'data-mark', e.previously_delivered ? flBadge('Delivered ' + (e.previously_delivered.on ? flDate(e.previously_delivered.on) : 'earlier'), 'success') : (e.on_this ? flBadge('On this shipment', 'blue') : ''))).join('')}</div>`).join('');
    const body = (open.length ? `<div class="col-12 small text-muted">Tick elevations that were already delivered. They are taken off any shipment that has not shipped.</div>${group(open)}
        <div class="col-md-4"><label class="form-label">Delivered on</label><input type="date" class="form-control" name="delivered_on"></div>` + flText('note', 'Note (optional)', '', 2) : '<div class="col-12 text-muted">Nothing left to mark on this shipment\'s work orders.</div>')
      + (marked.length ? `<div class="col-12 mt-2"><div class="fw-bold">Already marked as previously delivered</div><div class="small text-muted mb-1">Tick to un-mark.</div>${group(marked)}</div>` : '');
    flModal('Previously delivered', body, async f => {
      const mark = [...f.querySelectorAll('[data-mark]:checked')].map(c => +c.dataset.mark);
      const unmark = [...f.querySelectorAll('[data-unmark]:checked')].map(c => +c.dataset.unmark);
      const d = flFormData(f);
      if (mark.length) await flApi('/shipments/elevations/previously-delivered', 'POST', { elevation_ids: mark, delivered: true, delivered_on: d.delivered_on || null, note: d.note || null });
      if (unmark.length) await flApi('/shipments/elevations/previously-delivered', 'POST', { elevation_ids: unmark, delivered: false });
      load();
    }, 'Save', 'modal-lg');
  }

  function flagElevation(id) {
    const e = S.elevations.find(x => x.id === id);
    const total = Math.max(1, +e.quantity || 1);
    const qtyField = total > 1
      ? `<div class="col-sm-5"><label class="form-label">Quantity on this trip</label>
          <div class="input-group"><input type="number" class="form-control" name="ship_quantity" min="1" max="${total}" step="1" value="${e.ship_quantity ?? total}">
          <span class="input-group-text">of ${total}</span></div>
          <div class="form-hint">Fewer than ${total} marks it partial; the rest goes on the next trip.</div></div>`
      : '';
    flModal((e.tag || '#' + id) + ': partial delivery',
      qtyField +
      `<div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" name="partial" ${e.partial ? 'checked' : ''}><span class="form-check-label">Partially delivered</span></label>
        <div class="form-hint">Also for part of every unit, e.g. bottoms only. Say what is still outstanding below.</div></div>` +
      flText('partial_note', 'What was delivered, and what is still outstanding', e.partial_note || '', 3),
      async f => {
        const d = flFormData(f);
        const body = { partial: !!d.partial, partial_note: d.partial_note };
        if (total > 1) body.quantity = Math.min(total, Math.max(1, parseInt(d.ship_quantity, 10) || total));
        await flApi(`/shipments/${SHIPMENT_ID}/elevations/${id}`, 'PATCH', body); load();
      });
  }

  function renderPhotos(phase) {
    const el = document.querySelector(`[data-section="${phase}-photos"]`);
    const list = byPhase(phase).filter(n => n.photos.length);
    el.innerHTML = list.map(n => {
      const label = id => (n.items.find(i => i.id === id) || {}).label;
      return `<div class="card mb-3"><div class="card-header"><h3 class="card-title">${phase === 'pre' ? 'Pre-shipment' : 'Post-delivery'} photos ${shResult(n.result)}</h3>
        <div class="card-actions text-muted small">${esc(String(n.performed_at).replace('T', ' ').substring(0, 16))}</div></div>
        <div class="card-body"><div class="row g-3">${n.photos.map(p => `<div class="col-6 col-md-4"><a href="${shPhotoUrl(S.id, p.id)}" target="_blank">
          <img src="${shPhotoUrl(S.id, p.id)}" class="img-fluid rounded border" style="width:100%;height:160px;object-fit:cover" loading="lazy"></a>
          <div class="small text-muted mt-1">${esc(label(p.item_id) || 'General')}</div></div>`).join('')}</div></div></div>`;
    }).join('') || `<div class="card"><div class="card-body text-muted">No ${phase === 'pre' ? 'pre-shipment' : 'post-delivery'} photos yet.</div></div>`;
  }

  function inspectionCard(n) {
    const byItem = {};
    n.items.forEach(i => { (byItem[i.type_name || ''] ||= []).push(i); });   // only older inspections have category headings
    return `<div class="card mb-3"><div class="card-header"><h3 class="card-title">${n.phase === 'pre' ? 'Pre-shipment' : 'Post-delivery'} inspection ${shResult(n.result)}</h3>
      <div class="card-actions text-muted small">${esc(n.performer?.name || n.submitted_by_external || '')} · ${esc(String(n.performed_at).replace('T', ' ').substring(0, 16))}${n.source === 'field_app' ? ' · ' + flBadge('Field app', 'purple') : ''}</div></div>
      <div class="card-body">${Object.entries(byItem).map(([tn, items]) => `${tn ? `<h4>${esc(tn)}</h4>` : ''}<div class="table-responsive"><table class="table table-sm table-vcenter"><tbody>${items.map(i => `<tr>
        <td style="width:40%">${esc(i.label)}${i.critical ? ' <span class="badge bg-red-lt">critical</span>' : ''}</td>
        <td>${valueCell(i)}</td><td class="text-muted">${esc(i.comment || '')}</td>
        <td class="text-end text-muted small text-nowrap">${i.photos.length ? `<i class="ti ti-camera"></i> ${i.photos.length}` : ''}</td></tr>`).join('')}</tbody></table></div>`).join('')}
        ${n.notes ? `<p class="mt-2 mb-0"><b>Notes:</b> ${esc(n.notes)}</p>` : ''}
        ${n.has_signature ? `<div class="mt-3"><div class="small text-muted mb-1">Received and signed by <b>${esc(n.signed_by_name || 'unknown')}</b></div>
          <a href="/api/v1/shipments/${S.id}/inspections/${n.id}/signature" target="_blank" rel="noopener"><img src="/api/v1/shipments/${S.id}/inspections/${n.id}/signature" alt="Signature"
          class="rounded border bg-white" style="max-width:320px;width:100%;height:auto"></a></div>`
          : ''}</div></div>`;
  }

  function renderInspections() {
    document.getElementById('preResults').innerHTML = byPhase('pre').map(inspectionCard).join('');
    let post = byPhase('post').map(inspectionCard).join('');
    if (!post) {
      post = S.status === 'shipped' ? '<div class="alert alert-info">Waiting for the post-delivery inspection — record it below, or the crew can submit it from the field app.</div>'
        : `<div class="card"><div class="card-body text-muted">${['draft', 'pre_check_done'].includes(S.status) ? 'This shipment has not shipped yet.' : 'No post-delivery inspection recorded.'}</div></div>`;
    }
    document.getElementById('postResults').innerHTML = post;
    renderPhotos('pre');
    renderPhotos('post');
  }

  document.addEventListener('DOMContentLoaded', load);
</script>
@endpush
