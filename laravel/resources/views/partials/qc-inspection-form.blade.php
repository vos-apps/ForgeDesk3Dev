{{--
  Shared check-sheet form for QC (finished elevation) and first article inspections: used by the shop floor
  display and the Quality page. QcForm.render(container, sheet) draws it; QcForm.formData() returns the multipart
  body the inspection endpoints take (answers JSON, photos[], signature PNG), or throws with what is missing.
--}}
<style>
  .qcf-section { font-weight: 700; font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; color: var(--tblr-secondary, #667085); margin: 1rem 0 .35rem; }
  .qcf-row { border: 1px solid var(--tblr-border-color, #dce1e7); border-radius: 8px; padding: .6rem .75rem; margin-bottom: .5rem; background: var(--tblr-bg-surface, #fff); }
  .qcf-row.pass { border-left: 5px solid #1a7f37; }
  .qcf-row.fail { border-left: 5px solid #b00020; background: rgba(176, 0, 32, .04); }
  .qcf-row.na { border-left: 5px solid #888; }
  .qcf-head { display: flex; gap: .75rem; align-items: flex-start; flex-wrap: wrap; }
  .qcf-label { flex: 1 1 260px; font-weight: 600; }
  .qcf-meta { font-size: .8rem; color: var(--tblr-secondary, #667085); font-weight: 400; }
  .qcf-tag { display: inline-block; font-size: .65rem; font-weight: 700; padding: .05rem .35rem; border-radius: 4px; margin-left: .35rem; vertical-align: middle; }
  .qcf-tag.crit { background: #fde8ea; color: #b00020; }
  .qcf-tag.photo { background: #e8f0fe; color: #1d4ed8; }
  .qcf-ctrl { display: flex; gap: .4rem; align-items: center; flex-wrap: wrap; }
  .qcf-btn { min-width: 64px; padding: .45rem .7rem; border: 2px solid var(--tblr-border-color, #c9d0d8); background: transparent; border-radius: 6px; font-weight: 700; cursor: pointer; color: inherit; }
  .qcf-btn.pass.on { background: #1a7f37; border-color: #1a7f37; color: #fff; }
  .qcf-btn.fail.on { background: #b00020; border-color: #b00020; color: #fff; }
  .qcf-btn.na.on { background: #555; border-color: #555; color: #fff; }
  .qcf-num { width: 7.5rem; }
  .qcf-auto { font-weight: 700; min-width: 3.5rem; text-align: center; }
  .qcf-auto.pass { color: #1a7f37; } .qcf-auto.fail { color: #b00020; }
  .qcf-extra { display: flex; gap: .5rem; margin-top: .5rem; flex-wrap: wrap; align-items: center; }
  .qcf-extra input[type=text] { flex: 1 1 240px; }
  .qcf-photo-lbl { cursor: pointer; margin: 0; }
  .qcf-sig { border: 2px dashed var(--tblr-border-color, #c9d0d8); border-radius: 8px; width: 100%; height: 150px; touch-action: none; background: #fff; display: block; }
</style>
<script>
window.QcForm = (() => {
  let sheet = null, root = null, state = {}, sigDirty = false, preparing = false;

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = n => n == null ? '' : String(+(+n).toFixed(4));

  // Shop fractions: "48 1/4", "3/8", "-1/16", or decimals.
  function num(v) {
    v = String(v ?? '').trim();
    if (v === '') return null;
    const m = v.match(/^(-)?\s*(?:(\d+)\s+)?(\d+)\/(\d+)$/);   // the space separates the whole number: 13/16 is not 1 3/16
    if (m) {
      if (!+m[4]) return null;
      const n = +(m[2] || 0) + m[3] / m[4];
      return m[1] ? -n : n;
    }
    return isFinite(+v) ? +v : null;
  }

  function within(item, nominal, measured) {
    const diff = +(measured - nominal).toFixed(6);
    const plus = +(item.tol_plus ?? 0), minus = +(item.tol_minus ?? item.tol_plus ?? 0);
    return diff <= plus + 1e-9 && -diff <= minus + 1e-9;
  }

  function result(item) {
    const s = state[item.key];
    if (s.result === 'na') return 'na';
    if (item.input_type === 'measurement') {
      const n = num(s.nominal), m = num(s.measured);
      return n === null || m === null ? null : (within(item, n, m) ? 'pass' : 'fail');
    }
    if (item.input_type === 'text') return (s.value || '').trim() ? (s.result === 'fail' ? 'fail' : 'pass') : null;
    return s.result || null;
  }

  function tolText(item) {
    if (item.input_type !== 'measurement') return '';
    const p = fmt(item.tol_plus ?? 0), m = fmt(item.tol_minus ?? item.tol_plus ?? 0);
    return p === m ? `±${p}${item.unit ? ' ' + esc(item.unit) : ''}` : `+${p} / −${m}${item.unit ? ' ' + esc(item.unit) : ''}`;
  }

  function rowHtml(item) {
    const s = state[item.key], r = result(item);
    const b = (res, label) => `<button type="button" class="qcf-btn ${res}${s.result === res || (res !== 'na' && item.input_type === 'measurement' && false) ? ' on' : ''}" data-k="${esc(item.key)}" data-res="${res}">${label}</button>`;
    let ctrl = '';
    if (item.input_type === 'measurement') {
      ctrl = `<input class="form-control form-control-sm qcf-num" inputmode="decimal" placeholder="Nominal" value="${esc(s.nominal)}" data-k="${esc(item.key)}" data-f="nominal" ${s.result === 'na' ? 'disabled' : ''}>
        <input class="form-control form-control-sm qcf-num" inputmode="decimal" placeholder="Actual" value="${esc(s.measured)}" data-k="${esc(item.key)}" data-f="measured" ${s.result === 'na' ? 'disabled' : ''}>
        <span class="qcf-auto ${r || ''}">${r === 'pass' ? 'PASS' : r === 'fail' ? 'FAIL' : r === 'na' ? 'N/A' : '—'}</span>${b('na', 'N/A')}`;
    } else if (item.input_type === 'text') {
      ctrl = `<input class="form-control form-control-sm" style="width:14rem" value="${esc(s.value)}" data-k="${esc(item.key)}" data-f="value">${b('fail', 'Fail')}${b('na', 'N/A')}`;
    } else {
      ctrl = `${b('pass', 'Pass')}${b('fail', 'Fail')}${b('na', 'N/A')}`;
    }
    const expected = item.expected ? `<div class="qcf-meta">Should be <strong>${esc(item.expected)}</strong>${item.fabricator_result ? ` · fabricator: ${esc(item.fabricator_result === 'na' ? 'N/A' : item.fabricator_result)}` : ''}</div>` : '';
    const tol = item.input_type === 'measurement' ? `<div class="qcf-meta">Tolerance ${tolText(item)}</div>` : '';
    const nPhotos = s.files.length;
    return `<div class="qcf-row ${r || ''}" data-row="${esc(item.key)}">
      <div class="qcf-head">
        <div class="qcf-label">${esc(item.label)}${item.critical ? '<span class="qcf-tag crit">CRITICAL</span>' : ''}${item.photo_required ? '<span class="qcf-tag photo">PHOTO</span>' : ''}${item.required ? '' : ' <span class="qcf-meta">(optional)</span>'}${expected}${tol}</div>
        <div class="qcf-ctrl">${ctrl}</div>
      </div>
      <div class="qcf-extra">
        <input type="text" class="form-control form-control-sm" placeholder="${r === 'fail' ? 'What is wrong? (required)' : 'Comment (optional)'}" value="${esc(s.comment)}" data-k="${esc(item.key)}" data-f="comment">
        <label class="btn btn-sm btn-outline-secondary qcf-photo-lbl"><i class="ti ti-camera me-1"></i>${nPhotos ? nPhotos + ' photo' + (nPhotos > 1 ? 's' : '') : 'Photo'}
          <input type="file" accept="image/*" capture="environment" multiple hidden data-k="${esc(item.key)}" data-f="photos"></label>
      </div>
    </div>`;
  }

  function draw() {
    let html = '', section = null;
    sheet.items.forEach(item => {
      const sec = item.section || 'General';
      if (sec !== section) { html += `<div class="qcf-section">${esc(sec)}</div>`; section = sec; }
      html += rowHtml(item);
    });
    html += `<div class="qcf-section">Notes &amp; signature</div>
      <textarea class="form-control mb-2" rows="2" id="qcf-notes" placeholder="Notes (optional)">${esc(state.__notes || '')}</textarea>
      <canvas class="qcf-sig" id="qcf-sig"></canvas>
      <div class="d-flex justify-content-between align-items-center mt-1">
        <span class="qcf-meta">Sign above (optional)</span>
        <button type="button" class="btn btn-sm btn-link" id="qcf-sig-clear">Clear signature</button>
      </div>`;
    root.querySelector('.qcf-body').innerHTML = html;
    setupSignature();
  }

  function redrawRow(key) {
    const item = sheet.items.find(i => i.key === key);
    const el = root.querySelector(`[data-row="${CSS.escape(key)}"]`);
    if (item && el) {
      const focused = document.activeElement;
      const f = focused?.dataset?.f, pos = focused?.selectionStart;
      el.outerHTML = rowHtml(item);
      if (f && focused.dataset.k === key) {
        const again = root.querySelector(`[data-row="${CSS.escape(key)}"] [data-f="${f}"]`);
        if (again) { again.focus(); try { again.setSelectionRange(pos, pos); } catch (e) {} }
      }
    }
  }

  function setupSignature() {
    const c = root.querySelector('#qcf-sig');
    const ctx = c.getContext('2d');
    sigDirty = false;
    let drawing = false, ready = false;
    // Sized on the first touch: the form is often drawn before its panel is visible, when the canvas has no size yet.
    // Filled white because the server drops transparency, which would turn the background black.
    const prepare = () => {
      const ratio = window.devicePixelRatio || 1;
      c.width = c.clientWidth * ratio; c.height = c.clientHeight * ratio;
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
      ctx.scale(ratio, ratio); ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.strokeStyle = '#111';
      ready = true;
    };
    const pt = e => { const r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
    c.onpointerdown = e => { if (!ready) prepare(); drawing = true; c.setPointerCapture(e.pointerId); ctx.beginPath(); ctx.moveTo(...pt(e)); };
    c.onpointermove = e => { if (!drawing) return; ctx.lineTo(...pt(e)); ctx.stroke(); sigDirty = true; };
    c.onpointerup = c.onpointercancel = () => { drawing = false; };
    root.querySelector('#qcf-sig-clear').onclick = () => { ready = false; c.width = c.width; sigDirty = false; };
  }

  // Phone photos are 3-8 MB and the whole request is capped at 50 MB: shrink them first (this also applies their rotation).
  function shrink(file, maxSide = 1600, quality = 0.8) {
    return new Promise(resolve => {
      const img = new Image(), url = URL.createObjectURL(file);
      const done = f => { URL.revokeObjectURL(url); resolve(f); };
      img.onload = () => {
        const k = Math.min(1, maxSide / Math.max(img.width, img.height));
        const c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(b => done(b ? new File([b], 'photo.jpg', { type: 'image/jpeg' }) : file), 'image/jpeg', quality);
      };
      img.onerror = () => done(file);
      img.src = url;
    });
  }

  // On the freshly drawn body, not the container: the container outlives the sheet, and its listeners would pile up.
  function bind() {
    const body = root.querySelector('.qcf-body');
    body.addEventListener('click', e => {
      const btn = e.target.closest('.qcf-btn');
      if (!btn) return;
      const s = state[btn.dataset.k];
      s.result = s.result === btn.dataset.res ? null : btn.dataset.res;   // tapping the lit one clears it
      redrawRow(btn.dataset.k);
    });
    body.addEventListener('input', e => {
      const k = e.target.dataset.k, f = e.target.dataset.f;
      if (!k || !f || f === 'photos') return;
      state[k][f] = e.target.value;
      if (f !== 'comment') {
        // Live pass / fail for measurements without losing the cursor.
        const item = sheet.items.find(i => i.key === k);
        const row = root.querySelector(`[data-row="${CSS.escape(k)}"]`);
        const r = result(item);
        row.className = `qcf-row ${r || ''}`;
        const auto = row.querySelector('.qcf-auto');
        if (auto) { auto.className = `qcf-auto ${r || ''}`; auto.textContent = r === 'pass' ? 'PASS' : r === 'fail' ? 'FAIL' : r === 'na' ? 'N/A' : '—'; }
        const cm = row.querySelector('[data-f="comment"]');
        if (cm) cm.placeholder = r === 'fail' ? 'What is wrong? (required)' : 'Comment (optional)';
      }
    });
    body.addEventListener('change', e => {
      if (e.target.dataset.f !== 'photos') return;
      const k = e.target.dataset.k;
      state[k].files.push(...Array.from(e.target.files || []));
      redrawRow(k);
    });
  }

  return {
    render(container, data) {
      sheet = data; root = container; state = {};
      sheet.items.forEach(i => { state[i.key] = { result: null, nominal: '', measured: '', value: '', comment: '', files: [] }; });
      root.innerHTML = '<div class="qcf-body"></div>';
      bind();
      draw();
    },
    /** Pass / fail the sheet would come to, or null while items are open. */
    summary() {
      const rs = sheet.items.map(result);
      return { open: sheet.items.filter((i, n) => i.required && rs[n] === null).length, failed: rs.filter(r => r === 'fail').length };
    },
    async formData(extra = {}) {
      if (preparing) throw new Error('Still preparing the photos');   // a second tap on Submit
      const fd = new FormData();
      const answers = {};
      const problems = [];
      const files = [];
      sheet.items.forEach(item => {
        const s = state[item.key], r = result(item);
        if (r === null && item.required) problems.push(`"${item.label}" is not checked`);
        if (r === 'fail' && !s.comment.trim()) problems.push(`Say what is wrong with "${item.label}"`);
        if (item.photo_required && r !== 'na' && !s.files.length) problems.push(`"${item.label}" needs a photo`);
        const a = { comment: s.comment.trim() || null, photos: [] };
        if (s.result === 'na') a.result = 'na';
        else if (item.input_type === 'measurement') { a.nominal = s.nominal; a.measured = s.measured; }
        else if (item.input_type === 'text') { a.value = s.value; if (s.result === 'fail') a.result = 'fail'; }
        else a.result = s.result;
        s.files.forEach(f => { a.photos.push(files.length); files.push(f); });
        answers[item.key] = a;
      });
      if (files.length > 20) problems.push(`At most 20 photos (you have ${files.length})`);
      if (problems.length) throw new Error(problems.slice(0, 4).join('. ') + (problems.length > 4 ? ` (and ${problems.length - 4} more)` : '') + '.');
      preparing = true;
      try {
        for (const f of files) fd.append('photos[]', await shrink(f));
        fd.append('answers', JSON.stringify(answers));
        const notes = root.querySelector('#qcf-notes')?.value.trim();
        if (notes) fd.append('notes', notes);
        if (sigDirty) {
          const blob = await new Promise(res => root.querySelector('#qcf-sig').toBlob(res, 'image/png'));
          if (!blob) throw new Error('The signature could not be read. Clear it and sign again');
          fd.append('signature', blob, 'signature.png');
        }
        Object.entries(extra).forEach(([k, v]) => { if (v !== null && v !== undefined && v !== '') fd.append(k, v); });
      } finally { preparing = false; }
      return fd;
    },
  };
})();
</script>
