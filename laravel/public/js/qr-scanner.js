/**
 * Full-screen QR scanner. openQrScanner({ title, hint, placeholder, onCode }) shows the camera and calls onCode(text) for
 * each code read; onCode returns (or resolves to) true to close, or a message to show and keep scanning.
 *
 * Live video needs HTTPS (a browser rule). Without it, or with the camera blocked, "Take photo" reads the code from a
 * picture instead, and the number can be typed. A handheld scanner that types works in the same field.
 * Codes are read with the browser's BarcodeDetector where there is one, else jsQR (iPad, Firefox), loaded on first use.
 */
(function () {
  let el, stream, frame, options, busy = false, lastText = '', run = 0;

  const loadJsQr = () => window.jsQR ? Promise.resolve() : new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = '/js/vendor/jsqr.js';
    s.onload = resolve;
    s.onerror = () => reject(new Error('Could not load the QR reader.'));
    document.head.appendChild(s);
  });

  async function detector() {
    try {
      if ('BarcodeDetector' in window && (await BarcodeDetector.getSupportedFormats()).includes('qr_code')) {
        return new BarcodeDetector({ formats: ['qr_code'] });
      }
    } catch (e) { /* fall back to jsQR */ }
    await loadJsQr();
    return null;
  }

  function readWithJsQr(source, width, height, maxSize) {
    const scale = Math.min(1, maxSize / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * scale);
    canvas.height = Math.round(height * scale);
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
    return window.jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height)?.data || null;
  }

  function build() {
    el = document.createElement('div');
    el.className = 'd-none';
    el.style.cssText = 'position:fixed; inset:0; z-index:1200; background:var(--tblr-body-bg); overflow-y:auto;';
    el.innerHTML = `
      <div class="mx-auto p-3" style="max-width:640px;">
        <div class="d-flex align-items-center mb-2">
          <h2 class="m-0 flex-grow-1" data-title></h2>
          <button type="button" class="btn btn-icon" data-close aria-label="Close scanner" style="min-width:44px; min-height:44px;"><i class="ti ti-x"></i></button>
        </div>
        <video playsinline muted class="w-100 rounded bg-dark d-none mb-2" style="max-height:55vh; object-fit:cover;"></video>
        <div class="mb-3" data-message aria-live="polite"></div>
        <label class="btn w-100 mb-3" style="min-height:52px;"><i class="ti ti-camera me-2"></i>Take photo of the code
          <input type="file" accept="image/*" capture="environment" class="d-none" data-photo></label>
        <form class="input-group" data-form>
          <input class="form-control form-control-lg" data-text autocomplete="off" autocapitalize="characters">
          <button class="btn btn-primary" type="submit">Go</button>
        </form>
      </div>`;
    document.body.appendChild(el);
    el.querySelector('[data-close]').addEventListener('click', close);
    el.querySelector('[data-form]').addEventListener('submit', e => {
      e.preventDefault();
      const input = el.querySelector('[data-text]');
      const text = input.value.trim();
      input.value = '';
      lastText = '';
      if (text) handle(text);
    });
    el.querySelector('[data-photo]').addEventListener('change', async e => {
      const file = e.target.files[0];
      e.target.value = '';
      if (!file) return;
      try {
        message('Reading photo…');
        const native = await detector();
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.src = url;
        await img.decode();
        let text = native ? (await native.detect(img))[0]?.rawValue : null;
        if (!text) {
          await loadJsQr();
          // A large photo reads better at one size or another depending on how close it was taken.
          for (const size of [800, 1400, 500]) if ((text = readWithJsQr(img, img.naturalWidth, img.naturalHeight, size))) break;
        }
        URL.revokeObjectURL(url);
        lastText = '';
        if (text) handle(text); else message('No QR code found in that photo. Try closer, with the whole code in view.', true);
      } catch (err) {
        message(err.message || 'Could not read that photo.', true);
      }
    });
  }

  function message(text, bad = false) {
    const m = el.querySelector('[data-message]');
    m.textContent = text;
    m.className = 'mb-3 ' + (bad ? 'text-danger fw-bold' : 'text-muted');
  }

  async function handle(text) {
    if (busy || text === lastText) return;
    busy = true;
    lastText = text;   // don't ask again about a code still in front of the camera
    try {
      const result = await options.onCode(text);
      if (result === true) { navigator.vibrate?.(60); close(); } else message(result || 'Not recognized.', true);
    } catch (e) {
      message(e.message || 'Something went wrong.', true);
    } finally {
      busy = false;
    }
  }

  async function startCamera() {
    const mine = run;
    const input = el.querySelector('[data-text]');
    if (!navigator.mediaDevices?.getUserMedia) {
      message('Live scanning needs a secure (https) connection. Take a photo of the code, or enter the number.');
      input.focus();
      return;
    }
    let got;
    try {
      got = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
    } catch (e) {
      if (mine === run) { message('The camera isn’t available. Take a photo of the code, or enter the number.'); input.focus(); }
      return;
    }
    if (mine !== run) { got.getTracks().forEach(t => t.stop()); return; }   // closed while asking
    stream = got;
    const video = el.querySelector('video');
    video.srcObject = stream;
    video.classList.remove('d-none');
    await video.play().catch(() => {});
    let native;
    try { native = await detector(); } catch (e) { message(e.message, true); return; }

    let last = 0;
    const tick = async t => {
      if (mine !== run) return;
      if (t - last > 200 && video.readyState >= 2 && !busy) {   // 5 reads a second is plenty
        last = t;
        try {
          const text = native ? (await native.detect(video))[0]?.rawValue : readWithJsQr(video, video.videoWidth, video.videoHeight, 640);
          if (text && mine === run) handle(text);
        } catch (e) { /* keep scanning */ }
      }
      if (mine === run) frame = requestAnimationFrame(tick);
    };
    frame = requestAnimationFrame(tick);
  }

  function close() {
    run++;
    cancelAnimationFrame(frame);
    stream?.getTracks().forEach(t => t.stop());
    stream = null;
    el.querySelector('video').classList.add('d-none');
    el.classList.add('d-none');
  }

  window.openQrScanner = function (opts) {
    if (!el) build();
    options = opts;
    lastText = '';
    busy = false;
    run++;
    el.querySelector('[data-title]').textContent = opts.title || 'Scan QR code';
    el.querySelector('[data-text]').placeholder = opts.placeholder || 'Or enter the number';
    message(opts.hint || 'Point the camera at the code.');
    el.classList.remove('d-none');
    startCamera();
  };
})();
