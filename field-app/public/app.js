'use strict';
/*
 * ForgeDesk Field: mobile client.
 *
 * Offline model: the asset/checklist snapshot and an outbox of unsent submissions live in
 * IndexedDB. Every submission gets a client-side UUID that is reused on every retry, so the
 * server (and ForgeDesk behind it) can safely drop duplicates.
 */

// ---------- helpers ---------------------------------------------------------------------

const $app = document.getElementById('app');
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function uuidv4() {
  if (crypto.randomUUID) return crypto.randomUUID();
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

let toastTimer;
function toast(msg) {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 3200);
}

const STATUS = {
  active: ['Active', 'ok'], in_service_job: ['On a job', 'ok'],
  out_of_service: ['Out of service', 'bad'], in_repair: ['In repair', 'warn'],
};
const statusChip = (s) => { const [t, c] = STATUS[s] || [s, '']; return `<span class="chip ${c}">${esc(t)}</span>`; };
const METER_LABEL = { odometer_miles: 'Odometer (miles)', engine_hours: 'Engine hours' };
const APP_VERSION = '2.0';
// Filled in when the image is built (see Dockerfile), so it describes the code this phone has loaded.
// All empty when run from source.
const BUILD = { date: '', tag: '', commit: '' };

/** "Released" for a published release, "Built" for a manual image build. */
function buildRows() {
  if (!BUILD.date) return '';
  const day = new Date(BUILD.date).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
  return `<dt>${BUILD.tag ? 'Released' : 'Built'}</dt><dd>${esc(day)}</dd>
        <dt>Build</dt><dd>${esc([BUILD.tag, BUILD.commit].filter(Boolean).join(' · '))}</dd>`;
}

// Inline icons (stroke, currentColor) so nothing depends on emoji fonts or external assets.
const ICON_PATHS = {
  truck: '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
  clipboard: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 13l2 2 4-4"/>',
  box: '<path d="M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10"/>',
  calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
  scan: '<path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M4 12h16"/>',
  refresh: '<path d="M20 11a8 8 0 10-2.3 5.7M20 4v7h-7"/>',
  back: '<path d="M15 5l-7 7 7 7"/>',
  check: '<path d="M5 12l5 5 9-10"/>',
  x: '<path d="M6 6l12 12M18 6L6 18"/>',
  minus: '<path d="M6 12h12"/>',
  camera: '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
  image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.7"/><path d="M21 16l-5-5-8 8"/>',
  bolt: '<path d="M13 3L5 14h6l-1 7 8-11h-6z"/>',
  eye: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  alert: '<path d="M12 3l10 18H2zM12 10v5M12 18v.5"/>',
  gauge: '<path d="M4 17a8 8 0 1116 0M12 17l4-5"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  tag: '<path d="M3 12V4a1 1 0 011-1h8l9 9-9 9z"/><circle cx="8" cy="8" r="1.6"/>',
  printer: '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/>',
  wrench: '<path d="M14 6a4 4 0 005 5l-9 9a2 2 0 01-3-3l9-9a4 4 0 01-2-2z"/>',  pen: '<path d="M4 20l1-4L16 5l3 3L8 19zM14 7l3 3M3 22h18"/>',
};
const icon = (name) => `<svg class="i" viewBox="0 0 24 24" aria-hidden="true">${ICON_PATHS[name] || ''}</svg>`;

/** "just now", "5 min ago", "3 h ago", or a date. */
function ago(iso) {
  if (!iso) return 'never';
  const s = (Date.now() - new Date(iso).getTime()) / 1000;
  if (s < 45) return 'just now';
  if (s < 3600) return `${Math.round(s / 60)} min ago`;
  if (s < 86400) return `${Math.round(s / 3600)} h ago`;
  return new Date(iso).toLocaleDateString();
}

/** In-app replacement for confirm(): a bottom sheet. Resolves true when the user confirms. */
function confirmSheet(title, message, okLabel = 'Confirm', danger = false) {
  return new Promise((resolve) => {
    const el = document.createElement('div');
    el.className = 'overlay';
    el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true');
    el.innerHTML = `<div class="sheet"><h3>${esc(title)}</h3>${message ? `<p>${esc(message)}</p>` : ''}
      <div class="btn-pair"><button class="btn" type="button" data-r="0">Cancel</button>
      <button class="btn ${danger ? 'danger solid' : 'primary'}" type="button" data-r="1">${esc(okLabel)}</button></div></div>`;
    const done = (v) => { el.remove(); resolve(v); };
    el.addEventListener('click', (e) => { if (e.target === el) done(false); else if (e.target.dataset.r != null) done(e.target.dataset.r === '1'); });
    document.body.appendChild(el);
    el.querySelector('[data-r="1"]').focus();
  });
}

// ---------- drafts ----------------------------------------------------------------------
// Forms are autosaved (text, choices and photos) so an OS kill, a phone call or a dropped signal
// never costs the crew a half-finished inspection. Cleared on submit; ignored after 24 hours.
// Photos are stored apart from the rest so typing doesn't rewrite them on every keystroke.
const DRAFT_MS = 24 * 3600 * 1000;
let draftTimer;
const draftKey = () => `draft:${location.hash}`;

/** Keep a photo picker's photos in the form's draft under `${draftKey()}:${slot}`. */
function bindPhotoDraft(form, pics, slot) {
  const photoKey = `${draftKey()}:${slot}`;
  pics.onChange(() => {
    const v = pics.get();
    (v.length ? db.set(photoKey, { v, t: Date.now() }) : db.del(photoKey)).catch(() => {});
  });
  db.get(photoKey).then((d) => {
    if (!d || !form.isConnected) return;
    if (Date.now() - d.t > DRAFT_MS) return db.del(photoKey);
    pics.restore(d.v);
  }).catch(() => {});
}

function bindDraft(form, pics) {
  const key = draftKey();
  if (pics) bindPhotoDraft(form, pics, 'photos');
  const fields = () => [...form.elements].filter((el) => (el.name || el.id) && !['file', 'password', 'submit', 'button'].includes(el.type));
  const snap = () => {
    const o = {};
    for (const el of fields()) {
      const k = el.name || el.id;
      if (el.type === 'radio') { if (el.checked) o[k] = el.value; }
      else if (el.type === 'checkbox') { if (el.checked) o[k] = true; }
      else if (el.value !== '') o[k] = el.value;
    }
    return o;
  };
  const save = () => {
    clearTimeout(draftTimer);
    draftTimer = setTimeout(() => { const v = snap(); (Object.keys(v).length ? db.set(key, { v, t: Date.now() }) : db.del(key)).catch(() => {}); }, 400);
  };
  form.addEventListener('input', save);
  form.addEventListener('change', save);
  db.get(key).then((d) => {
    if (!d || !form.isConnected || Date.now() - d.t > DRAFT_MS) return;
    let any = false;
    for (const el of fields()) {
      const k = el.name || el.id;
      if (!(k in d.v)) continue;
      any = true;
      if (el.type === 'radio') { if (el.value === d.v[k]) { el.checked = true; el.dispatchEvent(new Event('change', { bubbles: true })); } }
      else if (el.type === 'checkbox') el.checked = !!d.v[k];
      else { el.value = d.v[k]; el.dispatchEvent(new Event('input', { bubbles: true })); }
    }
    if (any) toast('Restored your unsaved draft.');
  }).catch(() => {});
}

async function clearDraft() {
  clearTimeout(draftTimer);
  await Promise.all([db.del(draftKey()), db.del(`${draftKey()}:photos`), db.del(`${draftKey()}:ticket`)]).catch(() => {});
}

// ---------- required answers --------------------------------------------------------------

/**
 * Checks a form on submit. `problems()` returns [{ el, msg }] in screen order. Every incomplete card turns
 * red and stays red until it is filled in; nothing the user entered is touched. Returns `valid()`, and
 * `recheck()` for changes that don't raise a form event (photos).
 */
function requiredCheck(form, problems) {
  const recheck = () => {
    const marked = form.querySelectorAll('.missing');
    if (!marked.length) return;
    const open = new Set(problems().map((p) => p.el));
    marked.forEach((el) => { if (!open.has(el)) el.classList.remove('missing'); });
    if (!form.querySelector('.missing')) document.getElementById('err').textContent = '';
  };
  form.addEventListener('input', recheck);
  form.addEventListener('change', recheck);
  const valid = () => {
    const found = problems();
    form.querySelectorAll('.missing').forEach((el) => el.classList.remove('missing'));
    found.forEach((p) => p.el.classList.add('missing'));
    const cards = new Set(found.map((p) => p.el)).size;
    const msg = found.length ? `${found[0].msg}${cards > 1 ? ` (${cards} cards in red)` : ''}` : '';
    document.getElementById('err').textContent = msg;
    if (!found.length) return true;
    found[0].el.scrollIntoView({ block: 'center' });
    toast(msg);
    navigator.vibrate?.(40);
    return false;
  };
  return { valid, recheck };
}

// ---------- storage (IndexedDB) ---------------------------------------------------------

const db = (() => {
  let opened;
  const open = () => opened || (opened = new Promise((resolve, reject) => {
    const req = indexedDB.open('forgedesk-field', 1);
    req.onupgradeneeded = () => {
      req.result.createObjectStore('kv');
      req.result.createObjectStore('outbox', { keyPath: 'submission_uuid' });
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  }));
  const run = async (store, mode, fn) => {
    const d = await open();
    return new Promise((resolve, reject) => {
      const tx = d.transaction(store, mode);
      const out = fn(tx.objectStore(store));
      tx.oncomplete = () => resolve(out && 'result' in out ? out.result : undefined);
      tx.onerror = () => reject(tx.error);
    });
  };
  return {
    get: (k) => run('kv', 'readonly', (s) => s.get(k)),
    set: (k, v) => run('kv', 'readwrite', (s) => s.put(v, k)),
    del: (k) => run('kv', 'readwrite', (s) => s.delete(k)),
    outbox: () => run('outbox', 'readonly', (s) => s.getAll()).then((r) => (r || []).sort((a, b) => a.created - b.created)),
    put: (rec) => run('outbox', 'readwrite', (s) => s.put(rec)),
    remove: (id) => run('outbox', 'readwrite', (s) => s.delete(id)),
  };
})();

// ---------- API -------------------------------------------------------------------------

class ApiError extends Error { constructor(status, message) { super(message); this.status = status; } }

async function api(path, { method = 'GET', body } = {}) {
  const res = await fetch(`/api${path}`, {
    method,
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fieldapp' },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new ApiError(res.status, data.error || `Error ${res.status}`);
  return data;
}

// ---------- state -----------------------------------------------------------------------

const state = { user: null, assets: [], checklists: [], shipments: [], jobs: [], types: [], boxes: [], products: [], locations: [], recent: [], syncedAt: null, online: navigator.onLine, outbox: [], needLogin: false };

async function loadCache() {
  const snap = await db.get('snapshot');
  if (snap) Object.assign(state, { user: snap.user, assets: snap.assets, checklists: snap.checklists, shipments: snap.shipments || [], jobs: snap.jobs || [], types: snap.shipment_types || [], boxes: snap.boxes || [], products: snap.products || [], locations: snap.locations || [], recent: snap.recent || [], syncedAt: snap.syncedAt });
  state.outbox = await db.outbox();
}

const saveSnapshot = () => db.set('snapshot', {
  user: state.user, assets: state.assets, checklists: state.checklists, shipments: state.shipments, jobs: state.jobs, shipment_types: state.types, boxes: state.boxes, products: state.products, locations: state.locations, recent: state.recent, syncedAt: state.syncedAt,
});

/** UI hint only: ForgeDesk re-checks permissions when the submission arrives. */
const can = (perm) => (state.user?.permissions || []).includes(perm);
const canInspect = () => can('shipments.inspect');
const canManage = () => can('shipments.manage');
const canReportDev = () => can('dev.report');
const canBoxes = () => can('box.labels');      // make and print boxes (admin, manager, office staff, fabricator)
const canBoxTab = () => can('box.tab');         // the Boxes tab: administrators only
const canSeeQueue = () => can('shipments.view') || canManage() || canInspect();

/** Pull fresh assets/checklists. Returns false when offline; throws ApiError(401) if signed out. */
async function refresh() {
  try {
    const d = await api('/bootstrap');
    state.user = d.user; state.assets = d.assets; state.checklists = d.checklists; state.shipments = d.shipments || []; state.jobs = d.jobs || []; state.types = d.shipment_types || []; state.recent = d.recent;
    state.boxes = d.boxes || []; state.products = d.products || []; state.locations = d.locations || [];
    state.syncedAt = d.server_time; state.online = true; state.needLogin = false;
    await saveSnapshot();
    return true;
  } catch (e) {
    if (e instanceof ApiError && e.status === 401) { state.needLogin = true; throw e; }
    if (e instanceof ApiError) throw e;
    state.online = false;
    return false;
  }
}

// ---------- outbox ----------------------------------------------------------------------

let flushing = false;
let retryTimer;
// Never two records with the same `created`: the outbox sends oldest-first by it, and a Post-Trip's partial-load
// request has to reach ForgeDesk before the Post-Trip itself (which closes the shipment to new trips).
let lastCreated = 0;
// Set when something is queued while a flush is already running, so that flush goes round again for it.
let flushAgain = false;

async function enqueue(kind, assetNumber, payload, photos) {
  lastCreated = Math.max(Date.now(), lastCreated + 1);
  const rec = {
    submission_uuid: uuidv4(), kind, asset_number: assetNumber,
    submitted_at: new Date().toISOString(), payload, photos: photos || [],
    status: 'pending', error: null, attempts: 0, created: lastCreated,
  };
  await db.put(rec);
  state.outbox = await db.outbox();
  flush();
  return rec;
}

/** Send queued submissions oldest-first. Stops (and retries later) on network trouble. */
async function flush() {
  if (flushing) { flushAgain = true; return; }
  flushing = true;
  flushAgain = false;
  let stopped = false;
  try {
    for (const rec of await db.outbox()) {
      if (rec.status === 'failed') continue;
      try {
        await api('/submissions', { method: 'POST', body: {
          submission_uuid: rec.submission_uuid, kind: rec.kind, asset_number: rec.asset_number,
          submitted_at: rec.submitted_at, payload: rec.payload, photos: rec.photos,
        } });
        await db.remove(rec.submission_uuid);
        // Until the next refresh lists it, the phone would otherwise forget this was sent (it has left the
        // outbox but isn't in `recent` yet), and the Pre-Trip / Post-Trip would offer itself again.
        state.recent = [{ submission_uuid: rec.submission_uuid, kind: rec.kind, asset_number: rec.asset_number, submitted_at: rec.submitted_at, processed: false },
          ...(state.recent || []).filter((r) => r.submission_uuid !== rec.submission_uuid)];
        await saveSnapshot();
        state.online = true;
      } catch (e) {
        if (e instanceof ApiError && e.status === 401) { state.needLogin = true; stopped = true; break; }
        if (e instanceof ApiError && e.status >= 400 && e.status < 500 && e.status !== 429) {
          // The server understood and refused it (e.g. the asset was retired). Keep it visible.
          await db.put({ ...rec, status: 'failed', error: e.message, attempts: rec.attempts + 1 });
          continue;
        }
        state.online = e instanceof ApiError ? state.online : false;
        await db.put({ ...rec, attempts: rec.attempts + 1 });
        clearTimeout(retryTimer);
        retryTimer = setTimeout(flush, Math.min(60000, 5000 * 2 ** Math.min(rec.attempts, 4)));
        stopped = true;
        break;
      }
    }
  } finally {
    flushing = false;
    state.outbox = await db.outbox();
    updateBanner();
    softRender();
  }
  if (flushAgain && !stopped) flush();
}

/** Pull fresh data and repaint list screens. Never touches a form the user may be filling in. */
async function refreshNow(manual = false) {
  try {
    const ok = await refresh();
    if (ok) { flush(); softRender(); if (manual) toast('Up to date.'); }
    else if (manual) toast('No connection. Showing saved data.');
  } catch (e) {
    if (e instanceof ApiError && e.status === 401) render();
    else if (manual) toast(e.message);
  }
  updateBanner();
}

/** Re-render only screens that have no inputs (lists, details), and only when nothing is focused. */
const SOFT_ROUTES = new Set(['', 'pre', 'post', 'shipment', 'shipping', 'me', 'queue', 'asset', 'boxes', 'box']);
/** True when the screen holds nothing the user is typing or choosing, so it can be redrawn (or reloaded). */
function screenIsIdle() {
  if (state.needLogin || !state.user) return false;
  const route = decodeURIComponent((location.hash || '#/').split('/')[1] ?? '');
  if (!SOFT_ROUTES.has(route)) return false;
  if (document.getElementById('devSheet') || document.querySelector('.overlay')) return false;
  if (/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '')) return false;
  const date = document.getElementById('d');
  if (route === 'shipment' && date && date.value !== date.defaultValue) return false;   // an unsaved new ship date
  return true;
}
function softRender() {
  if (screenIsIdle()) render();
}

// ---------- new build after a deploy ----------------------------------------------------
// A phone resumed from the background keeps running the code it loaded, possibly for days. On launch, on return
// to view and on the 2-minute refresh, ask the server which build it serves. If it is newer, reload when the
// screen is idle (unsent work is in IndexedDB and survives a reload); otherwise offer a banner to tap.
// Never Clear-Site-Data: it would erase unsent inspections.
const buildId = (b) => (b.date || b.commit ? [b.date, b.tag, b.commit].join('|') : '');   // same rule as server/build.js
const MY_BUILD = buildId(BUILD);
let newBuild = '';   // the server's build, once it differs from ours

async function checkForUpdate() {
  if (!MY_BUILD || !navigator.onLine) return;   // run from source: nothing to compare
  try {
    const res = await fetch('/healthz', { cache: 'no-store', credentials: 'same-origin' });
    const { build } = await res.json();
    if (!build || build === MY_BUILD) return;
    newBuild = build;
  } catch {
    return;
  }
  // Fetch the new service worker too, so the reload is served fresh rather than from the old shell cache.
  try { await (await navigator.serviceWorker?.getRegistration())?.update(); } catch { /* reload still goes network-first */ }
  // Reload at most once per build per session: if the reload still came up old (weak signal fell back to the
  // cache), leave it to the banner instead of reloading in a loop.
  let tried = null;
  try { tried = sessionStorage.getItem('reloadedFor'); } catch { /* private mode */ }
  if (tried !== newBuild && screenIsIdle()) {
    try { sessionStorage.setItem('reloadedFor', newBuild); } catch { /* private mode */ }
    location.reload();
    return;
  }
  updateBanner();
}

document.addEventListener('click', (e) => {
  if (e.target.closest('[data-reload]')) { e.preventDefault(); location.reload(); }
});

const pendingCount = () => state.outbox.filter((r) => r.status !== 'failed').length;
const failedCount = () => state.outbox.filter((r) => r.status === 'failed').length;

// ---------- router ----------------------------------------------------------------------

let stopScan = null;

function go(hash) { if (location.hash === hash) render(); else location.hash = hash; }

async function render() {
  syncDevFab();
  if (stopScan) { stopScan(); stopScan = null; }
  await routeView();
  // Screens without the bottom tab bar (forms, details) don't need room reserved for it.
  $app.classList.toggle('notabs', !$app.querySelector('.tabs'));
}

function routeView() {
  if (state.needLogin || !state.user) return viewLogin();
  const [, route, arg] = (location.hash || '#/').split('/').map((p) => decodeURIComponent(p));
  switch (route) {
    case 'asset': return viewAsset(arg);
    case 'inspect': return viewInspect(arg);
    case 'meter': return viewMeter(arg);
    case 'defect': return viewDefect(arg);
    case 'delivery': return viewShipmentCheck(arg, 'post');
    case 'precheck': return viewShipmentCheck(arg, 'pre');
    case 'pre':                                  // old Pre-check tab, now part of Deliveries
    case 'post': return viewDeliveries();
    case 'shipping': return viewShipping();
    case 'shipment': return viewShipment(arg);
    case 'trip': return viewTrip(arg);
    case 'newshipment': return viewNewShipment();
    case 'scan': return viewScan();
    case 'boxes': return viewBoxes();
    case 'box': return viewBox(arg);
    case 'boxedit': return viewBoxEdit(arg);
    case 'me':
    case 'queue': return viewMe();
    default: return viewHome();
  }
}
window.addEventListener('hashchange', () => { window.scrollTo(0, 0); render(); });

const findAsset = (n) => state.assets.find((a) => a.asset_number === n);

function topbar(title, back, actions = '', sub = '') {
  return `<div class="topbar">${back ? `<button class="back" data-go="${back}" aria-label="Back">${icon('back')}Back</button>` : ''}<h1>${esc(title)}${sub ? `<span class="sub">${esc(sub)}</span>` : ''}</h1>${actions}</div>`;
}

/** Bottom navigation on the top-level screens. Sections the signed-in user can't use are left out. */
function tabs(active) {
  const items = [['fleet', '#/', 'Fleet', 'truck', 0]];
  items.push(['post', '#/post', 'Deliveries', 'box', dueDeliveries().length]);
  if (canSeeQueue()) items.push(['shipping', '#/shipping', 'Shipping', 'calendar', 0]);
  if (canBoxTab()) items.push(['boxes', '#/boxes', 'Boxes', 'tag', 0]);
  items.push(['me', '#/me', 'Me', 'user', pendingCount() + failedCount()]);
  return `<nav class="tabs" aria-label="Sections">${items.map(([k, h, label, ico, n]) => `
    <a href="${h}" data-go="${h}" class="${k === active ? 'on' : ''}" ${k === active ? 'aria-current="page"' : ''}>
      ${icon(ico)}<span>${label}</span>${n ? `<b class="dot">${n}</b>` : ''}</a>`).join('')}</nav>`;
}

function statusBannerInner() {
  const bits = [];
  if (newBuild) bits.push(`<div class="banner ok"><div class="grow">Update available.</div><button data-reload>Tap to reload</button></div>`);
  if (!state.online) bits.push(`<div class="banner warn">${icon('alert')}<div class="grow">You’re offline. Keep working; everything sends when you’re back in range.</div></div>`);
  const p = pendingCount(), f = failedCount();
  if (p) bits.push(`<div class="banner warn"><div class="grow">${p} waiting to send.</div><button data-go="#/me">View</button></div>`);
  if (f) bits.push(`<div class="banner bad"><div class="grow">${f} couldn’t be sent.</div><button data-go="#/me">Review</button></div>`);
  return bits.join('');
}
/** Wrapped so connection changes can update it in place without re-rendering (and wiping) the screen. */
const statusBanner = () => `<div id="status">${statusBannerInner()}</div>`;
function updateBanner() { const el = document.getElementById('status'); if (el) el.innerHTML = statusBannerInner(); }

// Delegated navigation so templates stay free of inline handlers (CSP forbids them).
document.addEventListener('click', (e) => {
  const t = e.target.closest('[data-go]');
  if (t) { e.preventDefault(); go(t.dataset.go === 'back' ? '#/' : t.dataset.go); }
});

// ---------- views -----------------------------------------------------------------------

function viewLogin() {
  $app.innerHTML = `
    <div class="login-brand"><img src="/icons/icon-192.png" alt=""><h1>ForgeDesk Field</h1><p>Inspections, shipments and fleet</p></div>
    <form id="login" class="card" autocomplete="on">
      ${state.needLogin && state.user ? '<div class="banner warn">Your session ended. Sign in to continue. Unsent work is safe.</div>' : ''}
      <label for="u" style="margin-top:0">Email</label>
      <input id="u" name="username" type="email" inputmode="email" autocomplete="username" autocapitalize="none" autocorrect="off" required>
      <label for="p">Password</label>
      <div class="pw"><input id="p" name="password" type="password" autocomplete="current-password" required>
        <button class="icon-btn" type="button" id="pwt" aria-label="Show password">${icon('eye')}</button></div>
      <p id="err" class="err" role="alert"></p>
      <button class="btn primary" type="submit" style="margin-top:12px">Sign in</button>
    </form>
    <p class="small muted" style="text-align:center">Use your ForgeDesk email and password.<br>Not working? Ask an administrator to enable mobile access.</p>`;
  document.getElementById('pwt').addEventListener('click', () => {
    const p = document.getElementById('p'); p.type = p.type === 'password' ? 'text' : 'password';
  });
  document.getElementById('login').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type=submit]'); btn.disabled = true; btn.textContent = 'Signing in…';
    try {
      await api('/login', { method: 'POST', body: { username: e.target.elements.username.value.trim(), password: e.target.elements.password.value } });
      state.needLogin = false;
      await refresh();
      flush();
      go('#/');
    } catch (err) {
      document.getElementById('err').textContent = err instanceof ApiError ? err.message : 'Can’t reach the server. Check your connection.';
      btn.disabled = false; btn.textContent = 'Sign in';
    }
  });
}

const isAttn = (a) => a.status === 'out_of_service' || a.status === 'in_repair';
const onJob = (a) => a.status === 'in_service_job' || !!a.current_job_label;

function assetRow(a) {
  const tone = a.status === 'out_of_service' ? 'bad' : a.status === 'in_repair' ? 'warn' : '';
  return `<li><a href="#/asset/${encodeURIComponent(a.asset_number)}" data-go="#/asset/${encodeURIComponent(a.asset_number)}">
    <span class="avatar ${tone}">${icon(tone === 'bad' ? 'alert' : tone === 'warn' ? 'wrench' : 'truck')}</span>
    <div class="grow"><div><span class="num">${esc(a.asset_number)}</span> ${esc(a.name)}</div>
    <div class="small muted">${esc(a.type_name)}${a.current_job_label ? ` · ${esc(a.current_job_label)}` : ''}</div></div>
    ${statusChip(a.status)}</a></li>`;
}

function viewHome() {
  const counts = { all: state.assets.length, attn: state.assets.filter(isAttn).length, job: state.assets.filter(onJob).length };
  const FILTERS = [['all', 'All'], ['attn', 'Needs attention'], ['job', 'On a job']];
  $app.innerHTML = `
    ${topbar('Fleet', '', `<button class="icon-btn" id="refresh" aria-label="Refresh">${icon('refresh')}</button>`, state.syncedAt ? `Updated ${ago(state.syncedAt)}` : 'Not downloaded yet')}
    ${statusBanner()}
    <button class="btn primary lg" data-go="#/scan" style="margin-bottom:12px">${icon('scan')} Scan asset QR code</button>
    <input id="q" type="search" placeholder="Search number, name, type or job" value="${esc(sessionStorage.getItem('q') || '')}" autocomplete="off" aria-label="Search assets">
    <div class="filters" id="filters" style="margin-top:12px">${FILTERS.map(([k, l]) => `<button class="fchip" type="button" data-f="${k}">${l}<b>${counts[k]}</b></button>`).join('')}</div>
    <div class="card flush"><ul class="list" id="list"></ul></div>${tabs('fleet')}`;

  const paint = () => {
    const q = (sessionStorage.getItem('q') || '').trim().toLowerCase();
    const f = sessionStorage.getItem('f') || 'all';
    document.querySelectorAll('#filters .fchip').forEach((b) => b.classList.toggle('on', b.dataset.f === f));
    const list = state.assets.filter((a) => (f === 'all' || (f === 'attn' ? isAttn(a) : onJob(a)))
      && (!q || [a.asset_number, a.name, a.type_name, a.current_job_label].some((v) => String(v || '').toLowerCase().includes(q))));
    document.getElementById('list').innerHTML = list.map(assetRow).join('')
      || `<li class="empty">${icon('truck')}${state.assets.length ? 'No matching assets.' : 'No assets yet. Connect once to download them.'}</li>`;
  };
  paint();
  document.getElementById('q').addEventListener('input', (e) => { sessionStorage.setItem('q', e.target.value); paint(); });
  document.getElementById('filters').addEventListener('click', (e) => { const f = e.target.closest('[data-f]')?.dataset.f; if (f) { sessionStorage.setItem('f', f); paint(); } });
  document.getElementById('refresh').addEventListener('click', async (e) => {
    const b = e.currentTarget; b.classList.add('spin');
    await refreshNow(true);
    b.classList.remove('spin');
  });
}

// ---------- shipping lists (queue, pre-checks, deliveries) --------------------------------

const SHIP_STATUS = { draft: ['Draft', ''], pre_check_done: ['Ready', 'ok'], shipped: ['In transit', 'warn'] };
const shipChip = (s) => { const [t, c] = SHIP_STATUS[s] || [s, '']; return `<span class="chip ${c}">${esc(t)}</span>`; };
const pad2 = (n) => String(n).padStart(2, '0');
const todayStr = () => { const d = new Date(); return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`; };
const prettyDate = (iso) => new Date(`${iso}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
const findShipment = (n) => state.shipments.find((x) => x.shipment_number === n);
/** What a shipment is called on the phone: its job names, else where it's going (the drop-off), else "No job". */
const shipName = (sh) => sh?.job_label || sh?.dropoff_name || '';
const shipLabel = (sh) => shipName(sh) || 'No job';

/** What this phone has already sent for a kind (still queued, or recently accepted), by shipment number. */
const SENT_GRACE_MS = 2 * 3600 * 1000;
const sentFor = (kind) => {
  const now = Date.now();
  const stale = (r) => {
    // Accepted by the field server but the shipment is still in the same state on ForgeDesk after the
    // grace window (sync lag): ForgeDesk never applied it, so offer it again instead of hiding it.
    if (!r.processed || !r.submitted_at) return false;
    return now - new Date(r.submitted_at).getTime() > SENT_GRACE_MS && kind.startsWith('shipment_');
  };
  return new Set([...state.outbox, ...state.recent].filter((r) => r.kind === kind && r.status !== 'failed' && !stale(r)).map((r) => r.asset_number));
};

/** Today's deliveries plus anything past due, and everything on the road, until this phone sends the delivery inspection. */
function dueDeliveries() {
  const done = sentFor('shipment_inspection'), today = todayStr();
  return state.shipments.filter((sh) => !done.has(sh.shipment_number) && (sh.status === 'shipped' || (sh.ship_date && sh.ship_date <= today)));
}

/** The only two badges under Deliveries: which inspection the trip is up to. */
const tripChip = (s, sh) => (s === 'shipped' ? '<span class="chip warn">Post-Trip</span>'
  : sh && preTripState(sh) === 'waiting' ? `<span class="chip ok">${icon('check')} Pre-Trip sent</span>` : '<span class="chip">Pre-Trip</span>');

/** Which list a shipment was opened from, so its card goes back there and keeps that list's badge. */
const cameFromDeliveries = () => sessionStorage.getItem('shipList') === 'post';
const listHash = () => (cameFromDeliveries() ? '#/post' : '#/shipping');

// ---- trip steps -----------------------------------------------------------------------------
// Pre-Trip then Post-Trip, in that order. ForgeDesk's published status decides what is complete; what this
// phone has sent only shows as waiting until ForgeDesk confirms it.

/** 'done' | 'waiting' (sent, not confirmed) | 'failed' (ForgeDesk holds the load) | 'todo' */
function preTripState(sh) {
  if (sh.status !== 'draft') return 'done';
  const result = sh.pre_trip;                     // ForgeDesk's latest pre-trip result, when the field DB carries it
  // Sends ForgeDesk has already answered with that result are no longer waiting.
  const unanswered = [...state.outbox, ...state.recent].filter((r) => r.kind === 'shipment_precheck' && r.asset_number === sh.shipment_number
    && r.submission_uuid !== result?.uuid);
  const waiting = sentFor('shipment_precheck').has(sh.shipment_number) && unanswered.some((r) => r.status !== 'failed'
    && !(result?.at && r.submitted_at && new Date(r.submitted_at) <= new Date(result.at)));
  if (waiting) return 'waiting';
  return result?.result === 'failed' ? 'failed' : 'todo';
}

/** 'done' (sent from this phone) | 'todo' | 'locked' (Pre-Trip or shipping comes first) */
function postTripState(sh) {
  if (sentFor('shipment_inspection').has(sh.shipment_number)) return 'done';
  return sh.status === 'shipped' ? 'todo' : 'locked';
}

/**
 * Where this phone's latest send of `kind` for a shipment is: null if none, else
 * { stage: 'queued' (still on the phone) | 'uploaded' (field server has it) | 'received' (ForgeDesk took it in), at }.
 */
function sendStatus(kind, number) {
  const mine = [...state.outbox, ...state.recent].filter((r) => r.kind === kind && r.asset_number === number && r.status !== 'failed')
    .sort((a, b) => new Date(b.submitted_at) - new Date(a.submitted_at));
  const r = mine[0];
  if (!r) return null;
  const queued = state.outbox.some((o) => o.submission_uuid === r.submission_uuid);
  return { stage: queued ? 'queued' : r.processed ? 'received' : 'uploaded', at: r.submitted_at };
}

/** Set by a just-submitted check so the card it returns to flashes its "submitted" panel once. */
let justSent = null;

/** The big green "submitted" panel shown in place of a step's button while its send works its way to the office. */
function sentPanel(title, kind, number) {
  const st = sendStatus(kind, number);
  const when = st?.at ? new Date(st.at).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) : '';
  const where = !st ? 'Sent.'
    : st.stage === 'queued' ? (state.online ? 'Saved on this phone. Uploading now…' : 'Saved on this phone. It uploads by itself when you’re back online.')
    : st.stage === 'uploaded' ? 'Uploaded. Waiting for the office system to confirm.'
    : 'The office has it. This card updates on its own.';
  const flash = justSent === `${kind}:${number}`;
  if (flash) justSent = null;
  return `<div class="sent-box${flash ? ' flash' : ''}" role="status">
    <span class="sent-check">${icon('check')}</span>
    <div class="grow"><strong>${esc(title)} submitted${when ? ` at ${esc(when)}` : ''}</strong>
      <div class="small">${st?.stage === 'queued' && state.online ? '<span class="sent-spin" aria-hidden="true"></span>' : ''}${esc(where)}</div>
      <div class="small muted">No need to do it again.</div></div></div>`;
}

/** "by Sam · Dec 1, 7:42 AM" for the recorded pre-trip, or ''. */
const preTripBy = (sh) => (sh.pre_trip ? [sh.pre_trip.by ? `by ${sh.pre_trip.by}` : '', sh.pre_trip.at
  ? new Date(sh.pre_trip.at).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : ''].filter(Boolean).join(' · ') : '');

/** The two steps on a shipment's card. */
function tripStepsHtml(sh) {
  const enc = encodeURIComponent(sh.shipment_number);
  const pre = preTripState(sh), post = postTripState(sh);
  const shipSent = sentFor('shipment_ship').has(sh.shipment_number);
  const step = (title, chip, note, action) => `<div class="step"><div class="row"><h2 class="grow" style="margin:0">${title}</h2>${chip}</div>
    ${note ? `<p class="small muted" style="margin:6px 0 0">${esc(note)}</p>` : ''}${action}</div>`;
  const chip = (text, tone = '') => `<span class="chip ${tone}">${text}</span>`;
  const button = (label, href, enabled = true) => `<button class="btn ${enabled ? 'primary' : ''}" type="button" style="margin-top:10px" ${enabled ? `data-go="${href}"` : 'disabled'}>${label}</button>`;
  const noAccess = 'Someone with inspection access has to do this.';

  let preHtml;
  if (pre === 'done') {
    const ready = sh.status === 'pre_check_done';
    preHtml = step('Pre-Trip', chip('Complete', 'ok'), [preTripBy(sh), ready && shipSent ? 'Marked shipped. Waiting for the office system to confirm.' : ''].filter(Boolean).join('. '),
      ready && !shipSent && canManage() ? '<button class="btn primary" type="button" style="margin-top:10px" id="ship">Mark shipped</button>' : '');
  } else if (pre === 'waiting') {
    preHtml = step('Pre-Trip', chip('Submitted', 'ok'), '', sentPanel('Pre-Trip', 'shipment_precheck', sh.shipment_number));
  } else if (!sh.pre_checklist?.length) {
    preHtml = step('Pre-Trip', chip('Not set up', 'warn'), 'No Pre-Trip questions apply to this shipment. Contact the office.', '');
  } else {
    preHtml = step('Pre-Trip', pre === 'failed' ? chip('Failed', 'bad') : chip('To do'),
      pre === 'failed' ? `A critical item failed${preTripBy(sh) ? ` (${preTripBy(sh)})` : ''}. Fix it, then do the Pre-Trip again.` : (canInspect() ? '' : noAccess),
      canInspect() ? button(pre === 'failed' ? 'Redo Pre-Trip' : 'Start Pre-Trip', `#/precheck/${enc}`) : '');
  }

  let postHtml;
  if (post === 'done') {
    const st = sendStatus('shipment_inspection', sh.shipment_number);
    postHtml = st && st.stage !== 'received'
      ? step('Post-Trip', chip('Submitted', 'ok'), '', sentPanel('Post-Trip', 'shipment_inspection', sh.shipment_number))
      : step('Post-Trip', chip('Complete', 'ok'), 'Sent. The office will verify the delivery.', '');
  } else if (post === 'locked') {
    postHtml = step('Post-Trip', chip('Locked'), pre === 'done' ? 'Available once the shipment is marked shipped.' : 'Available after the Pre-Trip is complete.',
      button('Start Post-Trip', '', false));
  } else if (!sh.checklist?.length) {
    postHtml = step('Post-Trip', chip('Not set up', 'warn'), 'No Post-Trip questions apply to this shipment. Contact the office.', '');
  } else {
    postHtml = step('Post-Trip', chip('To do'), '', button('Start Post-Trip', `#/delivery/${enc}`));
  }
  return `<div class="card steps">${preHtml}${postHtml}</div>`;
}

// ---- map links ----------------------------------------------------------------------------
// One link per stop, shaped for the phone it's opened on: iPhones open Apple Maps, Android's geo: link brings up the
// phone's own "open with" chooser (Google Maps, Waze, ...), and anything else gets Google Maps on the web.
function mapLink(name, address, lat, lng) {
  const hasPos = lat != null && lng != null;
  const q = encodeURIComponent(address || name || '');
  const ua = navigator.userAgent;
  if (/iPhone|iPad|iPod/.test(ua)) return `https://maps.apple.com/?daddr=${hasPos ? `${lat},${lng}` : q}&q=${q}&dirflg=d`;
  if (/Android/.test(ua)) return `geo:${hasPos ? `${lat},${lng}` : '0,0'}?q=${q}`;
  return `https://www.google.com/maps/dir/?api=1&destination=${hasPos ? `${lat},${lng}` : q}`;
}

/** One line on the shipment page; the full address and directions live on the trip page. */
function stopHtml(label, name, address) {
  if (!name && !address) return '';
  return `<div class="small" style="margin-top:6px"><strong>${label}:</strong> ${esc(name || '')}${address ? `<div class="muted">${esc(address)}</div>` : ''}</div>`;
}

function viewTrip(number) {
  const sh = findShipment(number);
  if (!sh) { toast('That shipment is no longer open.'); return go('#/shipping'); }
  const stops = [
    { key: 'pickup', label: 'Pickup', name: sh.pickup_name, address: sh.pickup_address, lat: sh.pickup_lat, lng: sh.pickup_lng },
    { key: 'dropoff', label: 'Drop off', name: sh.dropoff_name, address: sh.dropoff_address, lat: sh.dropoff_lat, lng: sh.dropoff_lng },
  ].filter((s) => s.name || s.address);
  $app.innerHTML = `
    ${topbar('Trip details', `#/shipment/${encodeURIComponent(sh.shipment_number)}`)}${statusBanner()}
    <div class="card">
      <div class="row"><div class="grow"><strong>${esc(shipLabel(sh))}</strong>
        <div class="muted small">${esc([sh.ship_date ? prettyDate(sh.ship_date) : 'No date', sh.loads].filter(Boolean).join(' · '))}</div></div>${shipChip(sh.status)}</div>
      ${sh.carrier ? `<p class="small" style="margin:8px 0 0">Carrier / driver: ${esc(sh.carrier)}</p>` : ''}
    </div>
    ${stops.length ? stops.map((s) => {
      const target = s.address || (s.lat != null && s.lng != null);
      return `<div class="card"><h2>${s.label}</h2>
        <div><strong>${esc(s.name || '')}</strong></div>
        ${s.address ? `<div class="addr" style="margin-top:4px">${esc(s.address)}</div>` : '<div class="muted small">No address on file.</div>'}
        ${target ? `<div class="row" style="margin-top:10px;gap:8px">
          <a class="btn primary small grow" href="${esc(mapLink(s.name, s.address, s.lat, s.lng))}" target="_blank" rel="noopener">Open in maps</a>
          ${s.address ? `<button class="btn small" type="button" data-copy="${s.key}">Copy</button>` : ''}</div>` : ''}</div>`;
    }).join('') : '<div class="card muted">No pickup or drop-off locations on this shipment.</div>'}`;

  const byKey = Object.fromEntries(stops.map((s) => [s.key, s]));
  document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
    const text = byKey[b.dataset.copy].address;
    try { await navigator.clipboard.writeText(text); toast('Address copied.'); } catch { toast('Press and hold the address to copy it.'); }
  }));
}

// ---- work orders and elevations on a shipment ---------------------------------------------
// A snapshot saved before this release has no work_orders, hence the fallbacks.

const openElevations = new Set();
const elevKey = (sh, index) => `${sh.shipment_number}|${index}`;

function workOrdersHtml(sh) {
  return (sh.work_orders || []).map((w, i) => `<details class="card flush elevs" data-elevs="${esc(elevKey(sh, i))}" ${openElevations.has(elevKey(sh, i)) ? 'open' : ''}>
    <summary><span class="grow"><strong>${esc(w.tag || 'Work order')}</strong><span class="small muted"> · ${w.elevations.length} elevation${w.elevations.length === 1 ? '' : 's'}${w.elevations.some((e) => e.partial) ? ' · includes partial' : ''}</span></span></summary>
    <ul class="list">${w.elevations.map((e) => `<li><div class="item"><div class="grow"><strong>${esc(e.tag)}</strong>
      <div class="small muted">${esc([e.type, e.quantity ? `Qty ${e.quantity}` : ''].filter(Boolean).join(' · '))}</div></div>${e.partial ? '<span class="chip warn">Partial</span>' : ''}</div></li>`).join('')
      || '<li><div class="item muted small">No elevations listed for this shipment.</div></li>'}</ul></details>`).join('');
}
// "toggle" doesn't bubble, so listen on the way down.
document.addEventListener('toggle', (e) => {
  const key = e.target.dataset?.elevs;
  if (!key) return;
  if (e.target.open) openElevations.add(key); else openElevations.delete(key);
}, true);

const woTags = (sh) => (sh.work_orders || []).map((w) => w.tag).filter(Boolean).join(', ');

function shipRow(sh, chipHtml) {
  const href = `#/shipment/${encodeURIComponent(sh.shipment_number)}`;
  const late = sh.ship_date && sh.ship_date < todayStr() && sh.status !== 'shipped';
  const tone = late ? 'bad' : sh.status === 'shipped' ? 'warn' : sh.status === 'pre_check_done' ? 'ok' : '';
  return `<li><a href="${href}" data-go="${href}">
    <span class="avatar ${tone}">${icon(sh.status === 'shipped' ? 'truck' : sh.status === 'pre_check_done' ? 'check' : 'box')}</span>
    <div class="grow">
    <div><span class="num">${esc(shipLabel(sh))}</span></div>
    <div class="small muted">${esc([sh.ship_date ? prettyDate(sh.ship_date) : 'No date', sh.destination, sh.loads].filter(Boolean).join(' · '))}</div>
    ${woTags(sh) ? `<div class="small"><strong>${esc(woTags(sh))}</strong></div>` : ''}</div>
    ${chipHtml ?? shipChip(sh.status)}</a></li>`;
}

/** A job's name, for display. Job numbers stay behind the scenes. */
const jobName = (number) => state.jobs.find((j) => j.job_number === number)?.job_name || 'Unnamed job';

const newShipmentButton = () => (canManage() ? `<button class="btn small primary" data-go="#/newshipment">${icon('plus')} New</button>` : '');
const emptyState = (ico, text) => `<li class="empty">${icon(ico)}${esc(text)}</li>`;

function viewDeliveries() {
  sessionStorage.setItem('shipList', 'post');
  const today = todayStr();
  const list = dueDeliveries();             // already oldest ship date first
  const late = list.filter((sh) => sh.ship_date && sh.ship_date < today);
  const current = list.filter((sh) => !late.includes(sh));
  const section = (title, rows, cls = '') => (rows.length ? `<div class="card flush"><h2 class="${cls}" style="padding-top:12px;margin:0">${title}</h2><ul class="list">${rows.map((sh) => shipRow(sh, tripChip(sh.status, sh))).join('')}</ul></div>` : '');
  $app.innerHTML = `
    ${topbar('Deliveries', '', newShipmentButton(), list.length ? `${list.length} open` : '')}${statusBanner()}
    ${section('Past due', late, 'late')}
    ${section('Today', current)}
    ${list.length ? '' : `<div class="card flush"><ul class="list">${emptyState('box', 'No deliveries due today or past due.')}</ul></div>`}
    ${tabs('post')}`;
}

function viewShipping() {
  if (!canSeeQueue()) return go('#/');
  sessionStorage.setItem('shipList', 'shipping');
  const today = todayStr();
  const late = [], unscheduled = [], byDate = new Map();
  for (const sh of state.shipments) {
    if (!sh.ship_date) unscheduled.push(sh);
    else if (sh.ship_date < today && sh.status !== 'shipped') late.push(sh);
    else { if (!byDate.has(sh.ship_date)) byDate.set(sh.ship_date, []); byDate.get(sh.ship_date).push(sh); }
  }
  const section = (title, list, cls = '') => (list.length ? `<div class="card flush"><h2 class="${cls}" style="padding-top:12px;margin:0">${esc(title)}</h2><ul class="list">${list.map((sh) => shipRow(sh)).join('')}</ul></div>` : '');
  const unsent = state.outbox.filter((r) => r.kind === 'shipment_create');
  const todayN = (byDate.get(today) || []).length;
  const ready = state.shipments.filter((s) => s.status === 'pre_check_done').length;
  $app.innerHTML = `
    ${topbar('Shipping', '', newShipmentButton(), `${state.shipments.length} open`)}${statusBanner()}
    <div class="stats">
      <div class="stat ${late.length ? 'bad' : ''}"><b>${late.length}</b><span>Late</span></div>
      <div class="stat ${todayN ? 'warn' : ''}"><b>${todayN}</b><span>Today</span></div>
      <div class="stat ${ready ? 'ok' : ''}"><b>${ready}</b><span>Ready to ship</span></div></div>
    ${unsent.length ? `<div class="card"><h2>Waiting to send</h2><ul class="list">${unsent.map((r) => `<li><div class="item"><div class="grow"><strong>New shipment request</strong>
      <div class="small muted">${esc([r.payload.destination, r.payload.job_numbers?.map(jobName).join(', ')].filter(Boolean).join(' · ') || 'No details')}</div></div><span class="chip warn">Waiting</span></div></li>`).join('')}</ul></div>` : ''}
    ${section('Late', late, 'late')}
    ${[...byDate.keys()].sort().map((d) => section(d === today ? `Today · ${prettyDate(d)}` : prettyDate(d), byDate.get(d))).join('')}
    ${section('Not scheduled', unscheduled)}
    ${state.shipments.length ? '' : `<div class="card flush"><ul class="list">${emptyState('calendar', 'No open shipments.')}</ul></div>`}
    ${tabs('shipping')}`;
}

function viewAsset(number) {
  const a = findAsset(number);
  if (!a) { toast('Asset not found'); return go('#/'); }
  const enc = encodeURIComponent(a.asset_number);
  const hasMeter = a.meter_type && a.meter_type !== 'none';
  const tone = a.status === 'out_of_service' ? 'bad' : a.status === 'in_repair' ? 'warn' : '';
  // What this phone has sent for this asset lately (still queued first).
  const activity = [...state.outbox.map((r) => ({ ...r, queued: true })), ...state.recent.map((r) => ({ ...r, queued: false }))]
    .filter((r) => r.asset_number === a.asset_number && KIND[r.kind]).slice(0, 5);
  $app.innerHTML = `
    ${topbar(a.asset_number, '#/')}${statusBanner()}
    <div class="card">
      <div class="asset-head"><span class="avatar ${tone}">${icon(tone === 'bad' ? 'alert' : 'truck')}</span>
        <div class="grow"><strong style="font-size:1.1rem">${esc(a.name)}</strong><div class="muted">${esc(a.type_name)}</div>
        ${a.current_job_label ? `<div class="small muted">At ${esc(a.current_job_label)}</div>` : ''}</div>${statusChip(a.status)}</div>
      ${hasMeter ? `<div class="meter-box"><span class="muted small">${esc(METER_LABEL[a.meter_type] || 'Meter')}</span><b>${a.current_meter != null ? Number(a.current_meter).toLocaleString() : '–'}</b></div>` : ''}
    </div>
    ${a.status === 'out_of_service' ? `<div class="banner bad">${icon('alert')}<div class="grow">Out of service. Do not use it until the office clears it.</div></div>` : ''}
    <div class="actions">
      <button class="btn primary lg" data-go="#/inspect/${enc}">${icon('clipboard')} Start inspection</button>
      <div class="btn-pair">
        ${hasMeter ? `<button class="btn" data-go="#/meter/${enc}">${icon('gauge')} ${a.meter_type === 'engine_hours' ? 'Hours' : 'Odometer'}</button>` : ''}
        <button class="btn" data-go="#/defect/${enc}" ${hasMeter ? '' : 'style="grid-column:1/-1"'}>${icon('alert')} Report problem</button>
      </div>
    </div>
    ${activity.length ? `<div class="card"><h2>Your recent activity</h2><ul class="list">${activity.map((r) => `
      <li><div class="item" style="min-height:48px"><div class="grow"><strong>${esc(KIND[r.kind])}</strong>
        <div class="small muted">${new Date(r.submitted_at).toLocaleString()}</div></div>
        <span class="chip ${r.queued ? 'warn' : r.processed ? 'ok' : ''}">${r.queued ? (r.status === 'failed' ? 'Failed' : 'Waiting') : r.processed ? 'Office has it' : 'Delivered'}</span></div></li>`).join('')}</ul></div>` : ''}`;
}

// ----- photos

/** Downscale on the phone: full-size camera shots are 4–8 MB each, which is hopeless on a weak signal. */
function shrinkImage(file, maxSide = 1600, quality = 0.8) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    const url = URL.createObjectURL(file);
    img.onload = () => {
      const scale = Math.min(1, maxSide / Math.max(img.width, img.height));
      const c = document.createElement('canvas');
      c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      URL.revokeObjectURL(url);
      resolve(c.toDataURL('image/jpeg', quality));
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Could not read that photo.')); };
    img.src = url;
  });
}

function photoPicker(root, max = 10) {
  const photos = [];
  const listeners = [];
  const changed = () => listeners.forEach((fn) => fn());
  let busy = 0;
  root.innerHTML = `
    <div class="photo-btns">
      <label class="btn file-btn">${icon('camera')} Take photo<input type="file" accept="image/*" capture="environment" data-src="cam"></label>
      <label class="btn file-btn">${icon('image')} Choose<input type="file" accept="image/*" multiple data-src="lib"></label>
    </div>
    <div class="thumbs"></div>`;
  const thumbs = root.querySelector('.thumbs');
  const paint = () => {
    thumbs.innerHTML = photos.map((p, i) => `<div class="thumb"><img src="${p.data_b64}" alt="Photo ${i + 1}"><button type="button" data-rm="${i}" aria-label="Remove photo ${i + 1}">×</button></div>`).join('')
      + '<div class="thumb busy">Adding…</div>'.repeat(busy);
  };
  root.querySelectorAll('input[type=file]').forEach((input) => input.addEventListener('change', async () => {
    const files = [...input.files];
    input.value = '';
    busy += files.length; paint();
    for (const f of files) {
      busy -= 1;
      if (photos.length >= max) { toast(`Up to ${max} photos`); continue; }
      try { photos.push({ filename: `photo-${photos.length + 1}.jpg`, data_b64: await shrinkImage(f) }); changed(); } catch (e) { toast(e.message); }
      paint();
    }
    paint();
  }));
  thumbs.addEventListener('click', (e) => { const i = e.target.dataset.rm; if (i != null) { photos.splice(+i, 1); paint(); changed(); } });
  return {
    get: () => photos.slice(),
    onChange: (fn) => listeners.push(fn),
    restore: (saved) => { photos.unshift(...saved.slice(0, max - photos.length)); paint(); changed(); },
  };
}

/**
 * A finger-drawn signature. Same get / onChange / restore shape as photoPicker (get() is [] or [one PNG]),
 * so it is kept in the draft the same way. Drawn dark on white so it reads the same in light and dark mode.
 */
function signaturePad(root) {
  root.innerHTML = `<div class="sig-wrap"><canvas class="sig" aria-label="Signature pad: sign with your finger"></canvas>
    <span class="sig-hint">Sign here</span></div>
    <button type="button" class="btn small sig-clear">Clear signature</button>`;
  const canvas = root.querySelector('canvas');
  const hint = root.querySelector('.sig-hint');
  const ctx = canvas.getContext('2d');
  const listeners = [];
  let png = null, last = null, drawn = false;
  const reset = () => {
    const r = canvas.getBoundingClientRect(), k = window.devicePixelRatio || 1;
    canvas.width = Math.max(1, Math.round(r.width * k)); canvas.height = Math.max(1, Math.round(r.height * k));
    ctx.setTransform(k, 0, 0, k, 0, 0);
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, r.width, r.height);
    ctx.strokeStyle = '#111'; ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    drawn = false;
  };
  const show = (src) => {
    const img = new Image();
    img.onload = () => { reset(); const r = canvas.getBoundingClientRect(); ctx.drawImage(img, 0, 0, r.width, r.height); drawn = true; };
    img.src = src;
  };
  const paint = () => { hint.hidden = !!png; };
  const changed = () => { paint(); listeners.forEach((fn) => fn()); };
  const at = (e) => { const r = canvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
  canvas.addEventListener('pointerdown', (e) => {
    e.preventDefault(); canvas.setPointerCapture(e.pointerId); last = at(e);
    ctx.beginPath(); ctx.arc(last[0], last[1], 1.2, 0, Math.PI * 2); ctx.fillStyle = '#111'; ctx.fill();
    drawn = true; hint.hidden = true;
  });
  canvas.addEventListener('pointermove', (e) => {
    if (!last) return;
    const p = at(e);
    ctx.beginPath(); ctx.moveTo(last[0], last[1]); ctx.lineTo(p[0], p[1]); ctx.stroke();
    last = p;
  });
  const end = () => {
    if (!last) return;
    last = null;
    if (drawn) { png = { filename: 'signature.png', data_b64: canvas.toDataURL('image/png') }; changed(); }
  };
  canvas.addEventListener('pointerup', end);
  canvas.addEventListener('pointercancel', end);
  root.querySelector('.sig-clear').addEventListener('click', () => { png = null; reset(); changed(); });
  // Rotating the phone resizes the pad: redraw what was signed rather than lose it.
  const onResize = () => { if (!canvas.isConnected) return window.removeEventListener('resize', onResize); if (png) show(png.data_b64); else reset(); };
  window.addEventListener('resize', onResize);
  requestAnimationFrame(reset);
  return {
    get: () => (png ? [png] : []),
    onChange: (fn) => listeners.push(fn),
    restore: (saved) => { if (saved[0]?.data_b64) { png = saved[0]; show(png.data_b64); changed(); } },
  };
}

// ----- forms

function checklistFor(asset) {
  const c = state.checklists.find((x) => x.type_name === asset.type_name);
  const items = (c?.items || []).map((i) => i.label).filter(Boolean);
  return { template: c?.template_name || `${asset.type_name} inspection`, items: items.length ? items : ['General condition'] };
}

/** Pass / Fail / N/A buttons shared by every checklist. */
const segHtml = (name, label) => `<div class="seg" role="radiogroup" aria-label="${esc(label)}">
  <label><input type="radio" name="${name}" value="pass"><span class="pass">${icon('check')} Pass</span></label>
  <label><input type="radio" name="${name}" value="fail"><span class="fail">${icon('x')} Fail</span></label>
  <label><input type="radio" name="${name}" value="na"><span class="na">N/A</span></label></div>`;

function viewInspect(number) {
  const a = findAsset(number);
  if (!a) return go('#/');
  const { template, items } = checklistFor(a);
  const hasMeter = a.meter_type && a.meter_type !== 'none';
  $app.innerHTML = `
    ${topbar('Inspection', `#/asset/${encodeURIComponent(number)}`, '', `${a.asset_number} · ${a.name}`)}
    <form id="f" novalidate>
      <div class="progress" id="prog"><div class="meta"><span id="pc"></span><span id="pf"></span></div><div class="track"><div class="bar" id="pb"></div></div></div>
      ${hasMeter ? `<div class="card"><label for="m" style="margin-top:0">${esc(METER_LABEL[a.meter_type])} <span class="muted">(last: ${a.current_meter ?? '–'})</span></label>
        <input id="m" type="number" inputmode="decimal" step="any" min="0"></div>` : ''}
      <div class="card"><div class="row"><h2 class="grow" style="margin:0">${esc(template)}</h2><button type="button" class="btn small" id="allpass">Mark rest Pass</button></div>
        ${items.map((label, i) => `
          <div class="check-item" data-i="${i}">
            <div class="lbl">${esc(label)}</div>
            ${segHtml(`r${i}`, label)}
            <textarea name="c${i}" placeholder="What’s wrong?" hidden maxlength="1000"></textarea>
          </div>`).join('')}
      </div>
      <div class="card"><label for="n" style="margin-top:0">Notes</label><textarea id="n" maxlength="5000"></textarea>
        <label>Photos</label><div id="ph"></div></div>
      <p id="err" class="err" role="alert"></p>
      <div class="sticky-submit"><button class="btn primary" type="submit">Submit inspection</button></div>
    </form>`;
  const form = document.getElementById('f');
  const pics = photoPicker(document.getElementById('ph'));
  const answered = (i) => !!form.querySelector(`input[name=r${i}]:checked`);

  const progress = () => {
    const done = items.filter((_, i) => answered(i)).length;
    const failed = items.filter((_, i) => form.querySelector(`input[name=r${i}]:checked`)?.value === 'fail').length;
    document.getElementById('pc').textContent = `${done} of ${items.length} answered`;
    document.getElementById('pf').textContent = failed ? `${failed} failed` : '';
    document.getElementById('pf').style.color = 'var(--bad)';
    document.getElementById('pb').style.width = `${items.length ? (done / items.length) * 100 : 100}%`;
    document.getElementById('prog').classList.toggle('done', done === items.length);
  };
  progress();

  form.addEventListener('change', (e) => {
    const m = /^r(\d+)$/.exec(e.target.name || '');
    if (!m) return;
    const i = +m[1], box = form.querySelector(`[data-i="${i}"]`);
    const wasDone = box.classList.contains('done');
    box.classList.add('done');
    const ta = form.elements[`c${i}`];
    ta.hidden = e.target.value !== 'fail';
    progress();
    if (!e.isTrusted) return;                 // a restored draft: don't move the screen
    if (e.target.value === 'fail') { ta.focus(); return; }
    if (!wasDone) {                            // first answer on this line: bring up the next open one
      const next = items.findIndex((_, j) => j > i && !answered(j));
      if (next >= 0) form.querySelector(`[data-i="${next}"]`).scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
  });
  document.getElementById('allpass').addEventListener('click', () => {
    items.forEach((_, i) => {
      if (answered(i)) return;
      form.querySelector(`input[name=r${i}][value=pass]`).checked = true;
      form.querySelector(`[data-i="${i}"]`).classList.add('done');
    });
    progress();
    form.dispatchEvent(new Event('change'));
  });
  const check = requiredCheck(form, () => items.flatMap((label, i) => {
    const v = form.querySelector(`input[name=r${i}]:checked`)?.value;
    const msg = !v ? `Answer “${label}”.` : v === 'fail' && !form.elements[`c${i}`].value.trim() ? `Say what’s wrong with “${label}”.` : '';
    return msg ? [{ el: form.querySelector(`[data-i="${i}"]`), msg }] : [];
  }));
  bindDraft(form, pics);

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!check.valid()) return;
    const results = items.map((label, i) => {
      const v = form.querySelector(`input[name=r${i}]:checked`)?.value;
      return { label, result: v, comment: (form.elements[`c${i}`].value || '').trim() };
    });
    const payload = { template_name: template, items: results.map((r) => ({ label: r.label, result: r.result, ...(r.comment && { comment: r.comment }) })) };
    const notes = document.getElementById('n').value.trim();
    if (notes) payload.notes = notes;
    const mEl = document.getElementById('m');
    if (mEl && mEl.value !== '') {
      const meter = parseFloat(mEl.value);
      if (a.current_meter != null && meter < a.current_meter && !(await confirmSheet('Lower than last reading', `That’s lower than the last reading (${a.current_meter}). The office will be asked to review it.`, 'Send anyway'))) return;
      payload.meter = meter;
    }
    await finish('inspection', a, payload, pics.get(), results.some((r) => r.result === 'fail') ? 'Inspection saved with failed items. The office will be notified.' : 'Inspection saved.');
  });
}

function viewMeter(number) {
  const a = findAsset(number);
  if (!a) return go('#/');
  $app.innerHTML = `
    ${topbar('Update meter', `#/asset/${encodeURIComponent(number)}`, '', `${a.asset_number} · ${a.name}`)}
    <form id="f" class="card">
      <div class="meter-box" style="margin-top:0"><span class="muted small">Last reading</span><b>${a.current_meter != null ? Number(a.current_meter).toLocaleString() : '–'}</b></div>
      <label for="m">${esc(METER_LABEL[a.meter_type] || 'Reading')}</label>
      <input id="m" type="number" inputmode="decimal" step="any" min="0" required autofocus>
      <p id="err" class="err" role="alert"></p>
      <button class="btn primary" type="submit" style="margin-top:12px">Save reading</button>
    </form>`;
  bindDraft(document.getElementById('f'));
  document.getElementById('f').addEventListener('submit', async (e) => {
    e.preventDefault();
    const reading = parseFloat(document.getElementById('m').value);
    if (!Number.isFinite(reading) || reading < 0) { document.getElementById('err').textContent = 'Enter a valid number.'; return; }
    if (a.current_meter != null && reading < a.current_meter && !(await confirmSheet('Lower than last reading', `That’s lower than the last reading (${a.current_meter}). The office will be asked to review it.`, 'Send anyway'))) return;
    await finish('meter', a, { reading }, [], 'Reading saved.');
  });
}

function viewDefect(number) {
  const a = findAsset(number);
  if (!a) return go('#/');
  $app.innerHTML = `
    ${topbar('Report a problem', `#/asset/${encodeURIComponent(number)}`, '', `${a.asset_number} · ${a.name}`)}
    <form id="f" class="card">
      <label for="t" style="margin-top:0">What’s wrong?</label><input id="t" maxlength="255" required placeholder="e.g. Hydraulic leak at left cylinder">
      <label for="s">How bad is it?</label>
      <select id="s"><option value="low">Low: can wait</option><option value="medium" selected>Medium: fix soon</option><option value="high">High: needs attention</option><option value="critical">Critical: unsafe to use</option></select>
      <label for="d">Details</label><textarea id="d" maxlength="5000"></textarea>
      <label>Photos</label><div id="ph"></div>
      <div class="sticky-submit"><button class="btn primary" type="submit">Send report</button></div>
    </form>`;
  const pics = photoPicker(document.getElementById('ph'));
  bindDraft(document.getElementById('f'));
  document.getElementById('f').addEventListener('submit', async (e) => {
    e.preventDefault();
    const description = document.getElementById('d').value.trim();
    await finish('defect', a, { title: document.getElementById('t').value.trim(), severity: document.getElementById('s').value, ...(description && { description }) }, pics.get(), 'Report saved.');
  });
}

// ----- shipment checks (pre-shipment and post-delivery share one form)

function deliveryItemHtml(i) {
  const id = i.id;
  let input;
  if (i.input_type === 'pass_fail') {
    input = segHtml(`v${id}`, i.label);
  } else if (i.input_type === 'number') {
    input = `<input type="number" inputmode="decimal" step="any" name="v${id}" aria-label="${esc(i.label)}">${i.unit ? `<div class="small muted">${esc(i.unit)}</div>` : ''}`;
  } else if (i.input_type === 'choice') {
    input = `<select name="v${id}" aria-label="${esc(i.label)}"><option value="">Select…</option>${(i.options || []).map((o) => `<option>${esc(o)}</option>`).join('')}</select>`;
  } else {
    input = `<input type="text" name="v${id}" maxlength="255" aria-label="${esc(i.label)}">`;
  }
  return `<div class="check-item" data-item="${id}">
    <div class="lbl">${esc(i.label)}${i.required ? '' : ' <span class="muted">(optional)</span>'}</div>
    ${input}
    <textarea name="c${id}" placeholder="Comment${i.input_type === 'pass_fail' ? ' — what’s wrong?' : ' (optional)'}" ${i.input_type === 'pass_fail' ? 'hidden' : ''} maxlength="1000"></textarea>
    </div>`;
}

/** phase 'post' = delivery inspection (shipped shipments); 'pre' = pre-shipment check (drafts). */
function viewShipmentCheck(number, phase) {
  const pre = phase === 'pre';
  const sh = findShipment(number);
  const card = `#/shipment/${encodeURIComponent(number)}`;
  if (!sh) { toast('That shipment is no longer open.'); return go(listHash()); }
  if (pre ? !['todo', 'failed'].includes(preTripState(sh)) : postTripState(sh) !== 'todo') return go(card);
  if (pre && !canInspect()) { toast('You don’t have access to the Pre-Trip.'); return go(card); }
  const groups = (pre ? sh.pre_checklist : sh.checklist) || [];
  const items = groups.flatMap((g) => g.items);
  if (!items.length) { toast('No questions apply to that step.'); return go(card); }
  // Photos are taken in one place. A "photos" question has no card of its own: the load photos answer it.
  const photoItems = items.filter((i) => i.input_type === 'photo');
  const photoTitle = pre ? 'Photos of the load' : 'Photos of the delivery';
  // The Post-Trip goes in steps (dev item #73): the inspection with the signature and load photos, then whether this
  // was the full trip (this replaces the Partial load card once shipped), then the signed packing slip if there is one.
  const post = !pre;
  const askTrip = post && canAskPartial(sh);
  $app.innerHTML = `
    ${topbar(pre ? 'Pre-Trip' : 'Post-Trip', card, '', shipName(sh))}${statusBanner()}
    ${sh.destination ? `<p class="muted small" style="margin-top:0">${esc(sh.destination)}</p>` : ''}
    ${workOrdersHtml(sh)}
    <form id="f" novalidate>
      ${post ? '<p class="wiz-step" id="wizstep" aria-live="polite"></p>' : ''}
      <div data-step="1">
      ${groups.map((g) => [g, g.items.filter((i) => i.input_type !== 'photo')]).filter(([, asked]) => asked.length)
        .map(([g, asked]) => `<div class="card"><div class="row"><h2 class="grow" style="margin:0">${esc(g.type_name)}</h2></div>
        ${asked.map(deliveryItemHtml).join('')}</div>`).join('')}
      <div class="card" id="loadphotos"><h2>${photoTitle}</h2>
        ${photoItems.map((i) => `<p class="small" style="margin:0 0 8px"><strong>${esc(i.label)}</strong>${i.required ? ' <span class="muted">(required)</span>' : ''}</p>`).join('')}
        <div id="ph"></div></div>
      ${pre ? '' : `<div class="card" id="sigcard"><h2>${icon('pen')} Signature</h2>
        <p class="small muted" style="margin:0 0 8px">Have the person receiving the delivery sign below.</p>
        <div id="sig"></div>
        <label for="signer">Signed by (print name)</label>
        <input id="signer" type="text" maxlength="120" autocomplete="off" autocapitalize="words"></div>`}
      <div class="card"><label for="n" style="margin-top:0">Notes</label><textarea id="n" maxlength="5000"></textarea></div>
      </div>
      ${askTrip ? `<div data-step="2" hidden><div class="card" id="tripcard"><h2>${icon('truck')} Is this the full trip?</h2>
        <p class="small muted" style="margin:0 0 10px">If not everything fit on this truck, the office adds another trip for the rest, on the same day with the same details, with its own Pre-Trip and Post-Trip.</p>
        <div class="seg two" role="radiogroup" aria-label="Is this the full trip?">
          <label><input type="radio" name="trip" value="full"><span class="pick">${icon('check')} Full trip</span></label>
          <label><input type="radio" name="trip" value="more"><span class="pick">${icon('truck')} Another load needed</span></label></div>
        <div id="tripmore" hidden><label for="pn">What’s left (optional)</label>
          <input id="pn" maxlength="500" autocomplete="off" placeholder="e.g. 2 frames and the glass"></div></div></div>` : ''}
      ${post ? `<div data-step="3" hidden><div class="card" id="ticketcard"><h2>${icon('clipboard')} Signed packing slip</h2>
        <p class="small muted" style="margin:0 0 8px">If you have the signed packing slip / shipping ticket, take a picture of it. It’s filed with the shipment for the office. Skip this if there isn’t one.</p>
        <div id="tk"></div></div></div>` : ''}
      <p id="err" class="err" role="alert"></p>
      <div class="sticky-submit${post ? ' wiz-nav' : ''}">${post ? '<button class="btn" type="button" id="back" hidden>Back</button>' : ''}<button class="btn primary" type="submit" id="go">${pre ? 'Submit Pre-Trip' : 'Submit Post-Trip'}</button></div>
    </form>`;
  const form = document.getElementById('f');
  // One submission carries at most 30 photos; a Post-Trip keeps 4 of them for the signed ticket and 1 for the signature.
  const TICKET_MAX = 4;
  const pics = photoPicker(document.getElementById('ph'), pre ? 30 : 30 - TICKET_MAX - 1);
  const ticket = pre ? null : photoPicker(document.getElementById('tk'), TICKET_MAX);
  const sig = pre ? null : signaturePad(document.getElementById('sig'));
  const loadCard = document.getElementById('loadphotos');

  form.addEventListener('change', (e) => {
    const m = /^v(\d+)$/.exec(e.target.name || '');
    const item = m && items.find((i) => i.id === +m[1]);
    if (item && item.input_type === 'pass_fail') form.elements[`c${item.id}`].hidden = e.target.value !== 'fail';
  });
  const answer = (i) => i.input_type === 'photo' ? (pics.get().length ? String(pics.get().length) : '')
    : (i.input_type === 'pass_fail'
    ? form.querySelector(`input[name=v${i.id}]:checked`)?.value
    : (form.elements[`v${i.id}`].value || '').trim()) || '';

  const check = requiredCheck(form, () => {
    const found = [], havePhoto = pics.get().length > 0;
    for (const i of items) {
      const v = answer(i);
      if (i.input_type === 'photo') {
        if (i.required && !v) found.push({ el: loadCard, msg: `Add a photo for “${i.label}”.` });
        continue;
      }
      const el = form.querySelector(`[data-item="${i.id}"]`);
      if (i.required && !v) found.push({ el, msg: `Answer “${i.label}”.` });
      if (i.input_type === 'pass_fail' && v === 'fail' && !form.elements[`c${i.id}`].value.trim()) found.push({ el, msg: `Say what’s wrong with “${i.label}”.` });
      if (i.photo_required && v && !havePhoto && (i.input_type !== 'pass_fail' || v === 'fail')) found.push({ el: loadCard, msg: `Add a photo for “${i.label}”.` });
    }
    if (sig && sig.get().length && !form.elements.signer.value.trim()) found.push({ el: document.getElementById('sigcard'), msg: 'Print the name of the person who signed.' });
    return found.sort((a, b) => (a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : a.el === b.el ? 0 : 1));
  });
  pics.onChange(check.recheck);
  bindDraft(form, pics);
  if (ticket) bindPhotoDraft(form, ticket, 'ticket');
  if (sig) { sig.onChange(check.recheck); bindPhotoDraft(form, sig, 'signature'); }

  // Post-Trip steps: one form, one step showing at a time, so the draft and the checks cover all of it.
  const steps = post ? [...form.querySelectorAll('[data-step]')] : [];
  const STEP_NAMES = { 1: 'Inspection & signature', 2: 'Full trip or another load', 3: 'Signed packing slip' };
  let at = 0;
  const showStep = (n) => {
    at = n;
    steps.forEach((el, i) => { el.hidden = i !== n; });
    document.getElementById('wizstep').textContent = `Step ${n + 1} of ${steps.length} · ${STEP_NAMES[steps[n].dataset.step]}`;
    document.getElementById('back').hidden = n === 0;
    document.getElementById('go').textContent = n === steps.length - 1 ? 'Submit Post-Trip' : 'Next';
    document.getElementById('err').textContent = '';
    window.scrollTo(0, 0);
  };
  if (post) {
    showStep(0);
    document.getElementById('back').addEventListener('click', () => showStep(at - 1));
    form.addEventListener('change', (e) => {
      if (e.target.name === 'trip') document.getElementById('tripmore').hidden = e.target.value !== 'more';
    });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (post && at < steps.length - 1) {          // "Next" (or Enter in a field) on an earlier step
      const step = steps[at].dataset.step;
      if (step === '1') {
        if (!check.valid()) return;
        if (!sig.get().length
          && !(await confirmSheet('No signature', 'Nobody has signed for this delivery. Go on without a signature?', 'Go on without'))) {
          document.getElementById('sigcard').scrollIntoView({ behavior: 'smooth', block: 'center' });
          return;
        }
      }
      if (step === '2' && !form.querySelector('input[name=trip]:checked')) {
        const tripCard = document.getElementById('tripcard');
        tripCard.classList.add('missing');
        document.getElementById('err').textContent = 'Say whether this is the full trip.';
        toast('Say whether this is the full trip.');
        return;
      }
      return showStep(at + 1);
    }
    if (!check.valid()) {
      if (post && at) { showStep(0); check.valid(); }
      return;
    }
    const photos = pics.get();
    const answers = [];
    for (const i of items) {
      const v = answer(i);
      if (!v) continue;
      const comment = (form.elements[`c${i.id}`]?.value || '').trim();
      // The photos are filed under the first "photos" question, so the office sees them against it.
      const idx = i === photoItems[0] ? photos.map((_, n) => n) : [];
      answers.push({ item_id: i.id, value: v, ...(comment && { comment }), ...(idx.length && { photos: idx }) });
    }
    const notes = document.getElementById('n').value.trim();
    const failed = answers.some((a) => a.value === 'fail');
    document.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; });
    // This form may have been open a while (or in another tab): if the step was submitted since, don't send it twice.
    const now = findShipment(sh.shipment_number) || sh;
    if (pre ? !['todo', 'failed'].includes(preTripState(now)) : postTripState(now) !== 'todo') {
      await clearDraft();
      toast(`This ${pre ? 'Pre-Trip' : 'Post-Trip'} was already submitted. Nothing was sent twice.`);
      return go(card);
    }
    const kind = pre ? 'shipment_precheck' : 'shipment_inspection';
    // "Another load needed": queued just before the Post-Trip so ForgeDesk adds the trip while the shipment is still
    // open (the Post-Trip moves it on to verification, after which no trip can be added).
    const anotherLoad = askTrip && form.querySelector('input[name=trip]:checked')?.value === 'more' && canAskPartial(now);
    if (anotherLoad) {
      const note = document.getElementById('pn').value.trim();
      await enqueue('shipment_partial', sh.shipment_number, note ? { note } : {}, []);
    }
    // Ticket photos go after the load photos, then the signature; their positions tell ForgeDesk which ones they are.
    const ticketPhotos = ticket ? ticket.get() : [];
    const ticketAt = ticketPhotos.map((_, n) => photos.length + n);
    const signature = sig ? sig.get() : [];
    const signedBy = signature.length ? form.elements.signer.value.trim() : '';
    await enqueue(kind, sh.shipment_number, {
      items: answers, ...(notes && { notes }), ...(ticketAt.length && { ticket_photos: ticketAt }),
      ...(signature.length && { signature_photo: photos.length + ticketPhotos.length, signed_by: signedBy }),
    }, [...photos, ...ticketPhotos, ...signature]);
    await clearDraft();
    justSent = `${kind}:${sh.shipment_number}`;
    await sleep(150);
    toast(`${pre ? 'Pre-Trip' : 'Post-Trip'} saved${failed ? ' with problems. The office will be notified.' : '.'}${anotherLoad ? ' Another trip will be added for the rest.' : ''}${state.online ? '' : ' It will send when you’re online.'}`);
    go(card);
  });
}

// ----- one shipment: details, start its check, reschedule

function viewShipment(number) {
  const sh = findShipment(number);
  if (!sh) { toast('That shipment is no longer open.'); return go(listHash()); }
  const chip = cameFromDeliveries() ? tripChip(sh.status, sh) : shipChip(sh.status);
  const enc = encodeURIComponent(sh.shipment_number);
  const movable = ['draft', 'pre_check_done'].includes(sh.status);
  $app.innerHTML = `
    ${topbar('Shipment', listHash())}${statusBanner()}
    <div class="card">
      <div class="row"><div class="grow"><strong>${esc(shipLabel(sh))}</strong><div class="muted">${esc(sh.loads || '')}</div></div>${chip}</div>
      <p class="small" style="margin:10px 0 0">Ship date: <strong>${sh.ship_date ? esc(prettyDate(sh.ship_date)) : 'not scheduled'}</strong></p>
      ${sh.destination ? `<p class="small" style="margin:6px 0 0">Destination: ${esc(sh.destination)}</p>` : ''}
      ${stopHtml('Pickup', sh.pickup_name, sh.pickup_address)}
      ${stopHtml('Drop off', sh.dropoff_name, sh.dropoff_address)}
      ${sh.pickup_name || sh.dropoff_name ? `<button class="btn small" style="margin-top:12px" data-go="#/trip/${enc}">${icon('truck')} Addresses &amp; directions</button>` : ''}
      ${sh.carrier ? `<p class="small" style="margin:6px 0 0">Carrier / driver: ${esc(sh.carrier)}</p>` : ''}
      ${sh.notes ? `<div class="small" style="margin-top:10px"><strong>Notes:</strong><div class="notes">${esc(sh.notes)}</div></div>` : ''}
    </div>
    ${workOrdersHtml(sh)}
    ${tripStepsHtml(sh)}
    ${partialLoadHtml(sh)}
    ${shipmentBoxesHtml(sh)}
    ${movable && canManage() ? `<form id="resched" class="card" style="margin-top:12px"><h2>Reschedule</h2>
      <label for="d" style="margin-top:0">Ship date</label><input id="d" type="date" value="${esc(sh.ship_date || '')}">
      <button class="btn" style="margin-top:10px" type="submit">Save date</button></form>` : ''}`;
  document.getElementById('ship')?.addEventListener('click', async (e) => {
    if (!(await confirmSheet('Mark this shipment as shipped?', 'It will then be ready for its delivery inspection.', 'Mark shipped'))) return;
    e.target.disabled = true;
    await enqueue('shipment_ship', sh.shipment_number, {}, []);
    sh.status = 'shipped';               // show it right away; the next sync confirms it
    sh.ship_date = sh.ship_date || todayStr();
    await saveSnapshot();
    toast(`Marked shipped.${state.online ? '' : ' It will send when you’re online.'}`);
    render();
  });
  // Boxes opened from here come back here; "New box" starts on this shipment.
  $app.querySelectorAll('[data-shipbox]').forEach((a) => a.addEventListener('click', () => {
    boxReturn = `#/shipment/${enc}`;
    boxFor = a.dataset.shipbox === 'new' ? sh.shipment_number : null;
  }));
  document.getElementById('partial')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!(await confirmSheet('Is this load a partial?', 'The office adds another trip for the rest, on the same day with the same details, with its own Pre-Trip and Post-Trip.', 'Add another trip'))) return;
    e.target.querySelector('button').disabled = true;
    const note = document.getElementById('pn').value.trim();
    await enqueue('shipment_partial', sh.shipment_number, note ? { note } : {}, []);
    toast(`Another trip will be added.${state.online ? ' It shows up on the list after the next sync.' : ' It will send when you’re online.'}`);
    render();
  });
  document.getElementById('resched')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const date = document.getElementById('d').value || null;
    e.target.querySelector('button').disabled = true;
    await enqueue('shipment_reschedule', sh.shipment_number, { ship_date: date }, []);
    sh.ship_date = date;                 // show it right away; the next sync confirms it
    await saveSnapshot();
    toast(`Date saved.${state.online ? '' : ' It will send when you’re online.'}`);
    go(listHash());
  });
}

/** Whether this phone can still ask for another trip for the rest of this load. */
function canAskPartial(sh) {
  if (!['draft', 'pre_check_done', 'shipped'].includes(sh.status) || !(canInspect() || canManage())) return false;
  if (sentFor('shipment_partial').has(sh.shipment_number)) return false;
  const elevations = (sh.work_orders || []).flatMap((w) => w.elevations || []);
  return !(elevations.length && elevations.every((e) => e.partial));
}

/**
 * "This load is a partial": when the work order won't fit on one truck, the crew asks for another trip for the rest.
 * The card is for before the truck leaves; once the shipment is shipped the Post-Trip asks instead (dev item #73).
 * Hidden once sent, or once ForgeDesk has tagged every elevation on this load partial (e.g. from another phone).
 */
function partialLoadHtml(sh) {
  if (!['draft', 'pre_check_done', 'shipped'].includes(sh.status) || !(canInspect() || canManage())) return '';
  const elevations = (sh.work_orders || []).flatMap((w) => w.elevations || []);
  if (sentFor('shipment_partial').has(sh.shipment_number)) {
    return `<div class="card"><h2>Partial load</h2>${sentPanel('Partial load', 'shipment_partial', sh.shipment_number)}</div>`;
  }
  if (elevations.length && elevations.every((e) => e.partial)) {
    return '<div class="card"><h2>Partial load</h2><p class="small muted" style="margin:0">This load is marked partial. The rest is on another trip.</p></div>';
  }
  if (sh.status === 'shipped') return '';
  return `<form id="partial" class="card"><h2>Partial load</h2>
    <p class="small muted" style="margin:0 0 8px">Not everything fits on this truck? Add another trip for the rest. It gets the same details and date, and its own Pre-Trip and Post-Trip.</p>
    <label for="pn" style="margin-top:0">What’s left (optional)</label><input id="pn" maxlength="500" autocomplete="off" placeholder="e.g. 2 frames and the glass">
    <button class="btn" style="margin-top:10px" type="submit">${icon('truck')} This load is partial: add another trip</button></form>`;
}

/** Boxes tied to this shipment, for everyone; the box-label roles also get a button to make another one for it. */
function shipmentBoxesHtml(sh) {
  const boxes = state.boxes.filter((b) => b.shipment_number === sh.shipment_number);
  const unsent = state.outbox.filter((r) => r.kind === 'box_label_save' && r.asset_number.startsWith('NEW-') && !r.direct && r.payload?.shipment_number === sh.shipment_number);
  const lineCount = (n) => `${n} line${n === 1 ? '' : 's'}`;
  const rows = boxes.map((b) => {
    const href = `#/box/${encodeURIComponent(b.box_number)}`;
    return `<li><a href="${href}" data-go="${href}" data-shipbox="open"><span class="avatar">${icon('tag')}</span><div class="grow">
      <div><span class="num">${esc(b.name || b.box_number)}</span></div>
      <div class="small muted">${esc([b.name ? b.box_number : '', lineCount((b.items || []).length), b.location_label].filter(Boolean).join(' · '))}</div></div></a></li>`;
  }).concat(unsent.map((r) => `<li><div class="item"><div class="grow"><strong>${esc(r.payload.name || 'New box')}</strong>
      <div class="small muted">${lineCount(r.payload.items.length)}</div></div><span class="chip warn">Waiting</span></div></li>`));
  if (!rows.length && !canBoxes()) return '';
  return `<div class="card${rows.length ? ' flush' : ''}" style="margin-top:12px"><div class="row" style="${rows.length ? 'padding:12px 12px 0' : ''}"><h2 class="grow" style="margin:0">Boxes${rows.length ? ` (${rows.length})` : ''}</h2>
      ${canBoxes() ? `<button class="btn small" type="button" data-go="#/boxedit" data-shipbox="new">${icon('plus')} New box</button>` : ''}</div>
    ${rows.length ? `<ul class="list">${rows.join('')}</ul>` : '<p class="small muted" style="margin:8px 0 0">No boxes on this shipment yet.</p>'}</div>`;
}

// ----- new shipment

function viewNewShipment() {
  if (!canManage()) { toast('You don’t have access to create shipments.'); return go('#/'); }
  const picked = new Map();
  const types = state.types;
  $app.innerHTML = `
    ${topbar('New shipment', '#/shipping')}${statusBanner()}
    <form id="f" novalidate>
      <div class="card"><h2>Jobs</h2>
        <div id="chips" class="chips"></div>
        <input id="js" type="search" placeholder="Search jobs" autocomplete="off">
        <ul class="list pick" id="jl"></ul></div>
      <div class="card"><h2>Details</h2>
        <label for="sd" style="margin-top:0">Ship date</label><input id="sd" type="date">
        <label for="ca">Carrier / driver</label><input id="ca" maxlength="255" autocomplete="off">
        <label for="de">Destination</label><input id="de" maxlength="255" autocomplete="off">
        <label for="no">Notes</label><textarea id="no" maxlength="5000"></textarea></div>
      <div class="card"><h2>What is on this shipment?</h2>
        ${types.map((t) => `<div class="loadrow"><label class="chk"><input type="checkbox" data-type="${t.type_id}"> ${esc(t.name)}</label>
          <input type="number" inputmode="numeric" min="0" placeholder="Pieces" data-pieces="${t.type_id}" aria-label="Pieces of ${esc(t.name)}"></div>`).join('')
          || '<p class="muted small" style="margin:0">No load types yet. Connect once to download them.</p>'}</div>
      <p id="err" class="err" role="alert"></p>
      <div class="sticky-submit"><button class="btn primary" type="submit">Create shipment</button></div>
    </form>`;
  const form = document.getElementById('f');
  const drawChips = () => {
    document.getElementById('chips').innerHTML = picked.size
      ? [...picked.values()].map((j) => `<span class="chip">${esc(jobName(j.job_number))}<button type="button" data-rm="${esc(j.job_number)}" aria-label="Remove ${esc(jobName(j.job_number))}">×</button></span>`).join('')
      : '<span class="small muted">No jobs selected (optional).</span>';
  };
  const drawJobs = () => {
    const q = document.getElementById('js').value.trim().toLowerCase();
    const hits = state.jobs.filter((j) => !q || `${j.job_number} ${j.job_name}`.toLowerCase().includes(q)).slice(0, 25);
    document.getElementById('jl').innerHTML = hits.map((j) => `<li><label class="chk"><input type="checkbox" data-job="${esc(j.job_number)}" ${picked.has(j.job_number) ? 'checked' : ''}>
      <span>${esc(j.job_name || 'Unnamed job')}</span></label></li>`).join('') || `<li class="item muted">${state.jobs.length ? 'No matches.' : 'No jobs downloaded yet.'}</li>`;
  };
  drawChips(); drawJobs();
  document.getElementById('js').addEventListener('input', drawJobs);
  form.addEventListener('change', (e) => {
    const n = e.target.dataset?.job;
    if (n == null) return;
    if (e.target.checked) picked.set(n, state.jobs.find((j) => j.job_number === n)); else picked.delete(n);
    drawChips();
  });
  form.addEventListener('click', (e) => {
    const n = e.target.dataset?.rm;
    if (n == null) return;
    picked.delete(n); drawChips(); drawJobs();
  });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const err = document.getElementById('err');
    const loads = [...form.querySelectorAll('[data-type]:checked')].map((c) => {
      const raw = form.querySelector(`[data-pieces="${c.dataset.type}"]`).value;
      return { type_id: +c.dataset.type, ...(raw !== '' && { piece_count: Math.max(0, parseInt(raw, 10) || 0) }) };
    });
    if (!loads.length) { err.textContent = 'Pick at least one thing that is on the shipment.'; return; }
    const val = (id) => document.getElementById(id).value.trim();
    const payload = {
      job_numbers: [...picked.keys()], loads,
      ...(val('sd') && { ship_date: val('sd') }), ...(val('ca') && { carrier: val('ca') }),
      ...(val('de') && { destination: val('de') }), ...(val('no') && { notes: val('no') }),
    };
    form.querySelector('[type=submit]').disabled = true;
    await enqueue('shipment_create', `NEW-${uuidv4().slice(0, 6).toUpperCase()}`, payload, []);
    await sleep(150);
    toast(`Shipment request sent. It shows here once the office approves it.${state.online ? '' : ' It will send when you’re online.'}`);
    go('#/shipping');
  });
}

async function finish(kind, asset, payload, photos, message) {
  document.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; });
  await enqueue(kind, asset.asset_number, payload, photos);
  await clearDraft();
  await sleep(150);
  toast(state.online ? message : `${message} It will send when you’re online.`);
  go(`#/asset/${encodeURIComponent(asset.asset_number)}`);
}

// ---------- box labels: Boxes tab for administrators; make/print for admin, manager, office staff, fabricator;
// boxes on open shipments for everyone (contract v10, v13) ----

const findBox = (n) => state.boxes.find((b) => b.box_number === n);
/** Set from a shipment page: where a box's back button goes, and the shipment a new box starts on. */
let boxReturn = null, boxFor = null;
/** A box's shipment as the crew knows it (job name and date), not its number. */
const boxShipmentLabel = (number) => {
  const sh = findShipment(number);
  return sh ? [shipLabel(sh), sh.ship_date ? prettyDate(sh.ship_date) : ''].filter(Boolean).join(' · ') : number;
};
const qtyText = (n) => String(Number(n)).replace(/\.0+$/, '');
const boxLines = (b) => (b.items || []).map((i) => `${i.sku ? `<strong>${esc(i.sku)}</strong> ` : ''}<span class="muted">${esc(i.description || '')}</span>`);
const printButtons = (id) => `<div class="row" style="gap:8px;margin-top:12px">
  <button class="btn primary grow" type="button" data-print="office" id="${id}">${icon('printer')} Office printer</button>
  <button class="btn grow" type="button" data-print="shop">${icon('printer')} Shop printer</button></div>`;

/**
 * Direct box labels (contract v11). On the shop wifi a box-label user's phone can usually reach ForgeDesk itself: check
 * with a quick ping, then hand it the submission so the label prints now. The same submission stays in the outbox and
 * goes through the sync as usual; ForgeDesk recognises the repeat and skips it. Returns ForgeDesk's answer, or null
 * when ForgeDesk can't be reached (then the sync delivers it).
 */
async function sendDirect(rec) {
  const d = state.user?.direct;
  if (!d?.url || !d.token) return null;
  const call = (path, init, ms) => fetch(`${d.url}${path}`, { ...init, mode: 'cors', credentials: 'omit', cache: 'no-store', signal: AbortSignal.timeout(ms) });
  try {
    if (!(await call('/field-direct/ping', {}, 1500)).ok) return null;
    const res = await call('/field-direct/submissions', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Field-User': String(state.user.id), 'X-Field-Token': d.token },
      body: JSON.stringify({ submission_uuid: rec.submission_uuid, kind: rec.kind, asset_number: rec.asset_number, submitted_at: rec.submitted_at, payload: rec.payload }),
    }, 30000);
    if (!res.ok) return null;
    const out = await res.json();
    // Still in the outbox (it also goes through the sync): mark it so lists don't call it "waiting".
    const queued = (await db.outbox()).find((r) => r.submission_uuid === rec.submission_uuid);
    if (queued) { await db.put({ ...queued, direct: true }); state.outbox = await db.outbox(); }
    if (out.box) {   // show ForgeDesk's copy right away (a new box gets its number here)
      const i = state.boxes.findIndex((b) => b.box_number === out.box.box_number);
      if (i >= 0) state.boxes[i] = out.box; else state.boxes.unshift(out.box);
      await saveSnapshot();
    }
    return out;
  } catch {
    return null;
  }
}

/** Queue a box submission, try ForgeDesk directly, and say what happened. */
async function sendBox(kind, number, payload, printer, what) {
  const rec = await enqueue(kind, number, payload, []);
  const direct = await sendDirect(rec);
  if (direct && direct.status === 'ingested') {
    const failed = /printing failed/i.test(direct.error || '');
    toast(`${what}${printer ? (failed ? ' The label did not print: check the printer and reprint.' : ` Printing on the ${printer} printer.`) : ''}`);
    return direct.box;
  }
  if (direct && direct.status === 'rejected') { toast(direct.error || 'ForgeDesk refused it.'); return null; }
  toast(`${what}${printer ? ` The label prints on the ${printer} printer in a minute or two.` : ''}${state.online ? '' : ' It will send when you’re online.'}`);
  return null;
}

function viewBoxes() {
  if (!canBoxTab()) return go('#/');
  boxReturn = null; boxFor = null;
  const unsent = state.outbox.filter((r) => r.kind === 'box_label_save' && r.asset_number.startsWith('NEW-') && !r.direct);
  $app.innerHTML = `
    ${topbar('Boxes', '', `<button class="btn small primary" data-go="#/boxedit">${icon('plus')} New</button>`, `${state.boxes.length} recent`)}${statusBanner()}
    <input id="q" type="search" placeholder="Search box, name or part" value="${esc(sessionStorage.getItem('bq') || '')}" autocomplete="off" aria-label="Search boxes">
    ${unsent.length ? `<div class="card" style="margin-top:12px"><h2>Waiting to send</h2><ul class="list">${unsent.map((r) => `<li><div class="item"><div class="grow"><strong>${esc(r.payload.name || 'New box')}</strong>
      <div class="small muted">${r.payload.items.length} line${r.payload.items.length === 1 ? '' : 's'}${r.payload.print ? ` · prints on the ${r.payload.print} printer` : ''}</div></div><span class="chip warn">Waiting</span></div></li>`).join('')}</ul></div>` : ''}
    <div class="card flush" style="margin-top:12px"><ul class="list" id="list"></ul></div>${tabs('boxes')}`;
  const paint = () => {
    const q = (sessionStorage.getItem('bq') || '').trim().toLowerCase();
    const list = state.boxes.filter((b) => !q || [b.box_number, b.name, b.location_label, b.shipment_number, ...(b.items || []).flatMap((i) => [i.sku, i.description])]
      .some((v) => String(v || '').toLowerCase().includes(q)));
    document.getElementById('list').innerHTML = list.map((b) => {
      const href = `#/box/${encodeURIComponent(b.box_number)}`;
      return `<li><a href="${href}" data-go="${href}"><span class="avatar">${icon('tag')}</span><div class="grow">
        <div><span class="num">${esc(b.name || b.box_number)}</span></div>
        <div class="small muted">${esc([b.name ? b.box_number : '', `${(b.items || []).length} line${(b.items || []).length === 1 ? '' : 's'}`, b.location_label, b.shipment_number].filter(Boolean).join(' · '))}</div></div></a></li>`;
    }).join('') || emptyState('tag', state.boxes.length ? 'No matching boxes.' : 'No boxes yet. Tap New to make one.');
  };
  paint();
  document.getElementById('q').addEventListener('input', (e) => { sessionStorage.setItem('bq', e.target.value); paint(); });
}

function viewBox(number) {
  const b = findBox(number);
  const home = canBoxTab() ? '#/boxes' : (b?.shipment_number && findShipment(b.shipment_number) ? `#/shipment/${encodeURIComponent(b.shipment_number)}` : '#/shipping');
  if (!b) { toast('That box is no longer listed.'); return go(boxReturn || home); }
  const pending = state.outbox.some((r) => r.asset_number === b.box_number && r.status !== 'failed');
  $app.innerHTML = `
    ${topbar(b.name || b.box_number, boxReturn || home, canBoxes() ? `<button class="btn small" data-go="#/boxedit/${encodeURIComponent(b.box_number)}">Edit</button>` : '', b.name ? b.box_number : '')}${statusBanner()}
    <div class="card">
      ${b.location_label ? `<p class="small" style="margin:0 0 6px">Stored at: <strong>${esc(b.location_label)}</strong></p>` : ''}
      ${b.shipment_number ? `<p class="small" style="margin:0 0 6px">Shipment: <strong>${esc(boxShipmentLabel(b.shipment_number))}</strong></p>` : ''}
      ${b.notes ? `<div class="small"><strong>Notes:</strong><div class="notes">${esc(b.notes)}</div></div>` : ''}
      ${pending ? '<div class="banner warn" style="margin-top:8px">A change to this box is waiting to send.</div>' : ''}
      <h2 style="margin-top:12px">Contents</h2>
      <ul class="list">${(b.items || []).map((i, n) => `<li><div class="item"><div class="grow">${boxLines(b)[n]}</div>
        <div style="text-align:right"><strong>${esc(qtyText(i.quantity))}${i.pack ? ' EA' : ''}</strong>${i.pack ? `<div class="small muted">(${esc(i.pack)})</div>` : ''}</div></div></li>`).join('') || emptyState('tag', 'No lines.')}</ul>
      ${canBoxes() ? printButtons('printOffice') : ''}
    </div>`;
  $app.querySelectorAll('[data-print]').forEach((btn) => btn.addEventListener('click', async () => {
    $app.querySelectorAll('[data-print]').forEach((x) => { x.disabled = true; });
    await sendBox('box_label_print', b.box_number, { printer: btn.dataset.print }, btn.dataset.print, 'Label sent.');
    $app.querySelectorAll('[data-print]').forEach((x) => { x.disabled = false; });
  }));
}

function viewBoxEdit(number) {
  if (!canBoxes()) return go('#/');
  const box = number ? findBox(number) : null;
  if (number && !box) { toast('That box is no longer listed.'); return go(boxReturn || (canBoxTab() ? '#/boxes' : '#/shipping')); }
  const preset = box ? box.shipment_number : boxFor;   // a new box started from a shipment page
  const back = box ? `#/box/${encodeURIComponent(box.box_number)}` : (boxReturn || (canBoxTab() ? '#/boxes' : '#/shipping'));
  const lines = (box?.items || []).map((i) => ({ sku: i.sku || '', description: i.description || '', quantity: i.quantity }));
  let loc = box?.location_id ? state.locations.find((l) => l.location_id === box.location_id) || null : null;
  $app.innerHTML = `
    ${topbar(box ? `Edit ${box.box_number}` : 'New box', back)}${statusBanner()}
    <form id="f" novalidate>
      <div class="card"><h2>Contents</h2><p class="small muted" style="margin:0 0 6px">Quantities are eaches, not packs.</p>
        <ul class="list" id="lines"></ul>
        <input id="ps" type="search" placeholder="Add a part: search part number or description" autocomplete="off" style="margin-top:8px">
        <ul class="list pick" id="pl"></ul>
        <button class="btn small" type="button" id="addText" style="margin-top:8px">${icon('plus')} Free-text line</button></div>
      <div class="card"><h2>Details (optional)</h2>
        <label for="nm" style="margin-top:0">Name</label><input id="nm" maxlength="255" autocomplete="off" value="${esc(box?.name || '')}" placeholder="Box number is used if blank">
        <label for="ls">Stored at</label><div id="locChip" class="chips"></div>
        <input id="ls" type="search" placeholder="Search location" autocomplete="off"><ul class="list pick" id="ll"></ul>
        <label for="sh">Shipment</label><select id="sh"><option value="">None</option>${state.shipments.map((s) => `<option value="${esc(s.shipment_number)}" ${preset === s.shipment_number ? 'selected' : ''}>${esc([shipLabel(s), s.ship_date ? prettyDate(s.ship_date) : ''].filter(Boolean).join(' · '))}</option>`).join('')}
          ${box?.shipment_number && !findShipment(box.shipment_number) ? `<option value="${esc(box.shipment_number)}" selected>${esc(box.shipment_number)}</option>` : ''}</select>
        <label for="no">Notes</label><textarea id="no" maxlength="5000">${esc(box?.notes || '')}</textarea></div>
      <p id="err" class="err" role="alert"></p>
      <div class="sticky-submit"><div class="row" style="gap:8px">
        <button class="btn primary grow" type="submit" data-print="office">${icon('printer')} Save &amp; print (office)</button>
        <button class="btn grow" type="submit" data-print="shop">Shop printer</button></div>
        <button class="btn" type="submit" data-print="" style="margin-top:8px">Save without printing</button></div>
    </form>`;
  const drawLines = () => {
    document.getElementById('lines').innerHTML = lines.map((l, i) => `<li><div class="item" style="gap:8px">
      <div class="grow">${l.sku ? `<strong>${esc(l.sku)}</strong><div class="small muted">${esc(l.description)}</div>`
        : `<input data-desc="${i}" maxlength="255" placeholder="Describe the item" value="${esc(l.description)}">`}</div>
      <input data-qty="${i}" type="number" inputmode="decimal" min="0" step="any" value="${esc(qtyText(l.quantity))}" style="width:5.5em" aria-label="Quantity in eaches">
      <button class="icon-btn" type="button" data-rm="${i}" aria-label="Remove">${icon('x')}</button></div></li>`).join('')
      || '<li class="item muted small">No lines yet.</li>';
  };
  const drawLoc = () => {
    document.getElementById('locChip').innerHTML = loc ? `<span class="chip">${esc(loc.code || loc.path)}<button type="button" id="locRm" aria-label="Clear location">×</button></span>` : '';
  };
  const search = (inputId, listId, rows, fmt) => {
    const q = document.getElementById(inputId).value.trim().toLowerCase();
    document.getElementById(listId).innerHTML = q.length < 2 ? '' : rows(q).slice(0, 20).map(fmt).join('') || '<li class="item muted small">No matches.</li>';
  };
  drawLines(); drawLoc();
  document.getElementById('ps').addEventListener('input', () => search('ps', 'pl',
    (q) => state.products.filter((p) => p.sku.toLowerCase().includes(q) || (p.description || '').toLowerCase().includes(q)),
    (p) => `<li><button type="button" class="item" data-sku="${esc(p.sku)}" style="width:100%;text-align:left"><div><strong>${esc(p.sku)}</strong><div class="small muted">${esc(p.description)}</div></div></button></li>`));
  document.getElementById('ls').addEventListener('input', () => search('ls', 'll',
    (q) => state.locations.filter((l) => `${l.code || ''} ${l.path}`.toLowerCase().includes(q)),
    (l) => `<li><button type="button" class="item" data-loc="${l.location_id}" style="width:100%;text-align:left"><div><strong>${esc(l.code || '')}</strong><div class="small muted">${esc(l.path)}</div></div></button></li>`));
  const form = document.getElementById('f');
  form.addEventListener('click', (e) => {
    const t = e.target.closest('[data-sku],[data-loc],[data-rm],#addText,#locRm');
    if (!t) return;
    if (t.dataset.sku != null) {
      const p = state.products.find((x) => x.sku === t.dataset.sku);
      const have = lines.find((l) => l.sku === p.sku);
      if (have) have.quantity = Number(have.quantity) + 1; else lines.push({ sku: p.sku, description: p.description || '', quantity: 1 });
      document.getElementById('ps').value = ''; document.getElementById('pl').innerHTML = '';
      drawLines();
    } else if (t.dataset.loc != null) {
      loc = state.locations.find((l) => String(l.location_id) === t.dataset.loc) || null;
      document.getElementById('ls').value = ''; document.getElementById('ll').innerHTML = '';
      drawLoc();
    } else if (t.dataset.rm != null) {
      lines.splice(+t.dataset.rm, 1); drawLines();
    } else if (t.id === 'addText') {
      lines.push({ sku: '', description: '', quantity: 1 }); drawLines();
      form.querySelector(`[data-desc="${lines.length - 1}"]`)?.focus();
    } else if (t.id === 'locRm') {
      loc = null; drawLoc();
    }
  });
  form.addEventListener('input', (e) => {
    if (e.target.dataset.qty != null) lines[+e.target.dataset.qty].quantity = e.target.value;
    if (e.target.dataset.desc != null) lines[+e.target.dataset.desc].description = e.target.value;
  });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const err = document.getElementById('err');
    const printer = e.submitter?.dataset.print || '';
    const items = lines.map((l) => ({ ...(l.sku && { sku: l.sku }), ...(l.description.trim() && { description: l.description.trim() }), quantity: Number(l.quantity) }));
    if (!items.length) { err.textContent = 'Add at least one line.'; return; }
    if (items.some((i) => !i.sku && !i.description)) { err.textContent = 'Every free-text line needs a description.'; return; }
    if (items.some((i) => !Number.isFinite(i.quantity) || i.quantity < 0)) { err.textContent = 'Quantities must be numbers.'; return; }
    const val = (id) => document.getElementById(id).value.trim();
    const payload = {
      items, ...(val('nm') && { name: val('nm') }), ...(val('no') && { notes: val('no') }), ...(val('sh') && { shipment_number: val('sh') }),
      ...(loc && { location_id: Math.trunc(loc.location_id) }), ...(printer && { print: printer }),
    };
    form.querySelectorAll('[type=submit]').forEach((b) => { b.disabled = true; });
    const number = box ? box.box_number : `NEW-${uuidv4().replace(/-/g, '').slice(0, 8).toUpperCase()}`;
    const saved = await sendBox('box_label_save', number, payload, printer, 'Box saved.');
    if (box && !saved) {   // show the change right away; the next sync confirms it
      Object.assign(box, { name: payload.name || null, notes: payload.notes || null, shipment_number: payload.shipment_number || null,
        location_id: loc?.location_id ?? null, location_label: loc ? (loc.code || loc.path) : null,
        items: items.map((i) => ({ sku: i.sku || null, description: i.description || '', quantity: i.quantity })) });
      await saveSnapshot();
    }
    await sleep(150);
    const shown = saved || box;
    boxFor = null;
    go(shown ? `#/box/${encodeURIComponent(shown.box_number)}` : (boxReturn || (canBoxTab() ? '#/boxes' : '#/shipping')));
  });
}

// ----- scanning

function viewScan() {
  $app.innerHTML = `
    ${topbar('Scan QR code', '#/')}
    <div class="scan-wrap"><video id="v" playsinline muted></video><div class="frame"><i></i><i></i><i></i><i></i></div>
      <button class="icon-btn torch" id="torch" type="button" aria-label="Toggle flashlight" hidden>${icon('bolt')}</button></div>
    <p id="msg" class="muted small" style="text-align:center">Point the camera at the asset’s QR label.</p>
    <form id="manual" class="card"><label for="num" style="margin-top:0">Or type the asset number</label>
      <div class="row"><input id="num" autocapitalize="characters" autocomplete="off" placeholder="FA-0012"><button class="btn small primary" type="submit">Open</button></div></form>`;

  const open = (raw) => {
    const code = String(raw).trim().split(/[/?#]/).filter(Boolean).pop() || '';
    const hit = state.assets.find((a) => a.asset_number.toLowerCase() === code.toLowerCase());
    if (hit) { go(`#/asset/${encodeURIComponent(hit.asset_number)}`); return true; }
    return false;
  };
  document.getElementById('manual').addEventListener('submit', (e) => {
    e.preventDefault();
    if (!open(document.getElementById('num').value)) toast('No active asset with that number');
  });

  let stream, raf, stopped = false;
  stopScan = () => { stopped = true; cancelAnimationFrame(raf); stream?.getTracks().forEach((t) => t.stop()); };

  (async () => {
    const msg = document.getElementById('msg');
    if (!navigator.mediaDevices?.getUserMedia) { msg.textContent = 'Camera isn’t available here. Type the number below.'; return; }
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
    } catch { msg.textContent = 'Camera blocked. Allow camera access, or type the number below.'; return; }
    if (stopped) { stream.getTracks().forEach((t) => t.stop()); return; }
    const video = document.getElementById('v');
    video.srcObject = stream;
    await video.play().catch(() => {});
    const track = stream.getVideoTracks()[0];
    if (track?.getCapabilities?.().torch) {
      const tb = document.getElementById('torch'); let on = false; tb.hidden = false;
      tb.addEventListener('click', async () => {
        on = !on;
        try { await track.applyConstraints({ advanced: [{ torch: on }] }); tb.classList.toggle('on', on); } catch { on = !on; }
      });
    }

    const native = 'BarcodeDetector' in window ? new BarcodeDetector({ formats: ['qr_code'] }) : null;
    if (!native) await loadScript('/vendor/jsqr.js').catch(() => {});
    const canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
    let last = 0, lastMiss = '';

    const tick = async (t) => {
      if (stopped) return;
      raf = requestAnimationFrame(tick);
      if (t - last < 200 || video.readyState < 2) return;   // ~5 scans/second is plenty
      last = t;
      let value = null;
      try {
        if (native) {
          value = (await native.detect(video))[0]?.rawValue;
        } else if (window.jsQR) {
          const w = 480, h = Math.round(w * video.videoHeight / video.videoWidth) || w;
          canvas.width = w; canvas.height = h;
          ctx.drawImage(video, 0, 0, w, h);
          value = window.jsQR(ctx.getImageData(0, 0, w, h).data, w, h)?.data;
        }
      } catch { /* keep scanning */ }
      if (!value) return;
      if (open(value)) { navigator.vibrate?.(60); return; }
      if (value !== lastMiss) { lastMiss = value; navigator.vibrate?.([30, 40, 30]); msg.textContent = `“${value.slice(0, 40)}” isn’t an active asset here.`; }
    };
    raf = requestAnimationFrame(tick);
  })();
}

function loadScript(src) {
  return new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = src; s.onload = resolve; s.onerror = reject;
    document.head.appendChild(s);
  });
}

// ----- queue / history

const KIND = { inspection: 'Inspection', meter: 'Meter reading', defect: 'Problem report', shipment_inspection: 'Post-Trip', shipment_precheck: 'Pre-Trip', shipment_create: 'New shipment', shipment_reschedule: 'Reschedule', shipment_ship: 'Marked shipped', shipment_partial: 'Partial load', dev_report: 'Dev report', box_label_save: 'Box label', box_label_print: 'Label reprint' };

/** What a sent item was about, for the activity lists: the asset number, or the shipment's job (never its number). */
function sentAbout(r) {
  const ref = String(r.asset_number || '');
  if (r.kind === 'box_label_save' || r.kind === 'box_label_print') {
    const about = ref.startsWith('NEW-') ? (r.payload?.name || '') : (findBox(ref)?.name || ref);
    return about ? ` · ${esc(about)}` : '';
  }
  const about = /^(SHP|NEW)-/.test(ref) ? shipName(findShipment(ref)) : (ref === 'DEV' ? '' : ref);
  return about ? ` · ${esc(about)}` : '';
}

function viewMe() {
  const q = state.outbox;
  const pending = pendingCount();
  const roles = [canInspect() && 'Inspector', canManage() && 'Shipping', canReportDev() && 'Admin'].filter(Boolean).join(' · ');
  $app.innerHTML = `
    ${topbar('Me')}${statusBanner()}
    <div class="card">
      <div class="asset-head"><span class="avatar">${icon('user')}</span>
        <div class="grow"><strong>${esc(state.user.display_name)}</strong><div class="small muted">${esc(state.user.username || '')}${roles ? ` · ${esc(roles)}` : ''}</div></div></div>
      <dl class="kv">
        <dt>Connection</dt><dd>${state.online ? 'Online' : 'Offline'}</dd>
        <dt>Data updated</dt><dd>${state.syncedAt ? esc(ago(state.syncedAt)) : 'never'}</dd>
        <dt>Version</dt><dd>${APP_VERSION}</dd>
        ${buildRows()}</dl>
      <button class="btn" id="refresh" style="margin-top:14px">${icon('refresh')} Refresh now</button>
    </div>
    ${q.length ? `<div class="card"><h2>On this phone</h2><ul class="list">${q.map((r) => `
      <li><div class="item"><div class="grow"><strong>${esc(KIND[r.kind] || r.kind)}</strong>${sentAbout(r)}
        <div class="small muted">${new Date(r.submitted_at).toLocaleString()}${r.photos.length ? ` · ${r.photos.length} photo${r.photos.length > 1 ? 's' : ''}` : ''}</div>
        ${r.status === 'failed' ? `<div class="small" style="color:var(--bad)">${esc(r.error)}</div>` : ''}</div>
        ${r.status === 'failed' ? `<button class="btn small danger" data-discard="${esc(r.submission_uuid)}">Discard</button>` : '<span class="chip warn">Waiting</span>'}</div></li>`).join('')}</ul>
      ${pending ? '<button class="btn primary" id="retry" style="margin-top:8px">Send now</button>' : ''}</div>` : ''}
    <div class="card"><h2>Recently sent</h2><ul class="list">${state.recent.map((r) => `
      <li><div class="item" style="min-height:52px"><div class="grow"><strong>${esc(KIND[r.kind] || r.kind)}</strong>${sentAbout(r)}
        <div class="small muted">${new Date(r.submitted_at).toLocaleString()}</div></div>
        <span class="chip ${r.processed ? 'ok' : ''}">${r.processed ? 'Office has it' : 'Delivered'}</span></div></li>`).join('') || emptyState('check', 'Nothing sent yet.')}</ul></div>
    <button class="btn danger" id="logout">Sign out</button>${tabs('me')}`;
  document.getElementById('refresh').addEventListener('click', async (e) => {
    const b = e.currentTarget; b.disabled = true;
    await refreshNow(true);
    if (document.getElementById('refresh')) document.getElementById('refresh').disabled = false;
  });
  document.getElementById('logout').addEventListener('click', logout);
  document.getElementById('retry')?.addEventListener('click', async () => { await flush(); toast(pendingCount() ? 'Still waiting for a connection.' : 'Everything sent.'); });
  $app.querySelectorAll('[data-discard]').forEach((b) => b.addEventListener('click', async () => {
    if (!(await confirmSheet('Discard this submission?', 'It won’t be sent.', 'Discard', true))) return;
    await db.remove(b.dataset.discard); state.outbox = await db.outbox(); viewMe();
  }));
}

async function logout() {
  const n = pendingCount();
  if (!(await confirmSheet('Sign out?', n ? `${n} item(s) haven’t been sent yet. They stay on this phone and send after you sign in again.` : '', 'Sign out', true))) return;
  try { await api('/logout', { method: 'POST', body: {} }); } catch { /* offline: cookie expires on its own */ }
  state.user = null; state.needLogin = true;
  await db.del('snapshot');
  state.assets = []; state.checklists = []; state.shipments = []; state.jobs = []; state.types = []; state.recent = [];
  render();
}

// ---------- boot ------------------------------------------------------------------------

window.addEventListener('online', () => { state.online = true; updateBanner(); refreshNow(); });
window.addEventListener('offline', () => { state.online = false; updateBanner(); });
document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && state.user && !state.needLogin) { refreshNow(); checkForUpdate(); } });
// Keep lists fresh while the app sits open (shipments change in the office all day).
setInterval(() => { if (document.visibilityState === 'visible' && state.user && !state.needLogin && navigator.onLine) { refreshNow(); checkForUpdate(); } }, 120000);

(async function boot() {
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
  await loadCache();
  if (state.user) {
    // Show the saved data straight away (works with no signal); update in the background.
    render();
    flush();
    refreshNow();
    checkForUpdate();
    return;
  }
  try { await refresh(); } catch (e) { if (!(e instanceof ApiError)) console.error(e); }
  render();
  if (state.user && !state.needLogin) flush();
})();


// ---------- development tracker (admins only) ---------------------------------------------
// A floating button on every screen opens a form that queues a `dev_report` like any other
// submission (works offline). ForgeDesk re-checks that the sender may make box labels.

const devLog = [];
(function captureConsole() {
  const fmt = (a) => { try { return typeof a === 'string' ? a : (a instanceof Error ? (a.stack || a.message) : JSON.stringify(a)); } catch { return String(a); } };
  const push = (lvl, text) => { devLog.push(`[${new Date().toLocaleTimeString()}] ${lvl}: ${text}`); if (devLog.length > 40) devLog.shift(); };
  ['error', 'warn'].forEach((lvl) => { const orig = console[lvl].bind(console); console[lvl] = (...a) => { push(lvl, a.map(fmt).join(' ')); orig(...a); }; });
  window.addEventListener('error', (e) => push('uncaught', `${e.message} (${e.filename || ''}:${e.lineno || ''})`));
  window.addEventListener('unhandledrejection', (e) => push('unhandledrejection', fmt(e.reason)));
})();

function syncDevFab() {
  let fab = document.getElementById('devFab');
  if (!canReportDev()) { fab?.remove(); return; }
  if (fab) return;
  fab = document.createElement('button');
  fab.id = 'devFab'; fab.type = 'button'; fab.textContent = '🐞'; fab.setAttribute('aria-label', 'Report a bug, request a feature or add a note');
  fab.addEventListener('click', openDevReport);
  document.body.appendChild(fab);
}

function openDevReport() {
  if (document.getElementById('devSheet')) return;
  const el = document.createElement('div');
  el.id = 'devSheet';
  el.innerHTML = `<form class="card">
    <h2 style="margin-top:0">Development tracker</h2>
    <label for="dvType">Type</label>
    <select id="dvType"><option value="bug">Bug</option><option value="feature">Feature request</option><option value="note">Note</option></select>
    <label for="dvPri">Priority</label>
    <select id="dvPri"><option value="low">Low</option><option value="normal" selected>Normal</option><option value="high">High</option><option value="critical">Critical</option></select>
    <label for="dvTitle">Title</label><input id="dvTitle" maxlength="255" required placeholder="Short summary">
    <label for="dvDesc">Description</label><textarea id="dvDesc" maxlength="5000" placeholder="What happened / what you want"></textarea>
    <label for="dvCons">Console output (optional)</label><textarea id="dvCons" maxlength="20000" style="font-family:monospace;font-size:12px">${esc(devLog.join('\n'))}</textarea>
    <p class="small muted">Page: ${esc(location.hash || '#/')}</p>
    <div style="display:flex;gap:8px"><button class="btn" type="button" id="dvCancel">Cancel</button><button class="btn primary" type="submit">Send</button></div>
  </form>`;
  document.body.appendChild(el);
  const close = () => el.remove();
  document.getElementById('dvCancel').addEventListener('click', close);
  el.addEventListener('click', (e) => { if (e.target === el) close(); });
  el.querySelector('form').addEventListener('submit', async (e) => {
    e.preventDefault();
    e.submitter && (e.submitter.disabled = true);
    const v = (id) => document.getElementById(id).value.trim();
    await enqueue('dev_report', 'DEV', {
      type: v('dvType'), priority: v('dvPri'), title: v('dvTitle'),
      ...(v('dvDesc') && { description: v('dvDesc') }), ...(v('dvCons') && { console_output: v('dvCons') }),
      page: `field-app ${location.hash || '#/'}`,
    }, []);
    close();
    toast(state.online ? 'Sent to the development tracker.' : 'Saved. It will send when you’re online.');
  });
}
