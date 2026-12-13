'use strict';
/**
 * Validation for crew submissions. ForgeDesk re-validates everything it ingests, so this is the
 * first line of defence and the source of friendly errors for the phone, not the last word.
 * Output is rebuilt from known fields only: unknown keys (and any client-sent "critical" flag)
 * never reach the database.
 */

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const KINDS = ['inspection', 'meter', 'defect', 'shipment_inspection', 'shipment_precheck', 'shipment_create', 'shipment_reschedule', 'shipment_ship', 'shipment_partial', 'dev_report', 'box_label_save', 'box_label_print'];
const SHIPMENT_CHECKS = ['shipment_inspection', 'shipment_precheck'];
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const RESULTS = ['pass', 'fail', 'na'];
const PRINTERS = ['office', 'shop'];
const SEVERITIES = ['low', 'medium', 'high', 'critical'];
const MAX_PHOTOS = 10;
const MAX_SHIPMENT_PHOTOS = 30;
const MAX_PHOTO_BYTES = 10 * 1024 * 1024; // decoded; matches ForgeDesk's limit

const fail = (error) => ({ ok: false, error });
const str = (v, max) => (typeof v === 'string' ? v.trim().slice(0, max) : '');
const isNum = (v, max = 99999999) => typeof v === 'number' && Number.isFinite(v) && v >= 0 && v <= max;

/** Identify an image by its first bytes; the claimed filename/mime is never trusted. */
function sniffImage(buf) {
  if (buf.length > 3 && buf[0] === 0xff && buf[1] === 0xd8 && buf[2] === 0xff) return 'image/jpeg';
  if (buf.length > 8 && buf.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))) return 'image/png';
  if (buf.length > 12 && buf.subarray(0, 4).toString('latin1') === 'RIFF' && buf.subarray(8, 12).toString('latin1') === 'WEBP') return 'image/webp';
  return null;
}

const EXT = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' };

function validatePhotos(photos, max = MAX_PHOTOS) {
  if (photos == null) return { ok: true, value: [] };
  if (!Array.isArray(photos) || photos.length > max) return fail(`At most ${max} photos per submission.`);
  const out = [];
  for (const p of photos) {
    const b64 = typeof p?.data_b64 === 'string' ? p.data_b64.replace(/^data:[^,]*,/, '') : '';
    if (!b64 || !/^[A-Za-z0-9+/]+={0,2}$/.test(b64)) return fail('A photo is not valid base64 image data.');
    const buf = Buffer.from(b64, 'base64');
    if (buf.length > MAX_PHOTO_BYTES) return fail('A photo is larger than 10 MB.');
    const mime = sniffImage(buf);
    if (!mime) return fail('Photos must be JPEG, PNG or WebP images.');
    const base = str(p.filename, 100).replace(/[^\w.\- ]+/g, '_').replace(/\.[^.]*$/, '') || 'photo';
    out.push({ filename: `${base}.${EXT[mime]}`, mime, data_b64: b64 });
  }
  return { ok: true, value: out };
}

function validatePayload(kind, p) {
  if (!p || typeof p !== 'object') return fail('Payload is missing.');

  if (kind === 'meter') {
    if (!isNum(p.reading)) return fail('Enter a valid meter reading.');
    return { ok: true, value: { reading: p.reading } };
  }

  if (kind === 'defect') {
    const title = str(p.title, 255);
    if (!title) return fail('A defect needs a title.');
    const severity = SEVERITIES.includes(p.severity) ? p.severity : 'medium';
    const description = str(p.description, 5000);
    return { ok: true, value: { title, severity, ...(description && { description }) } };
  }

  if (kind === 'dev_report') {
    // Admin bug / feature / note report for ForgeDesk's development tracker (contract v6).
    const type = ['bug', 'feature', 'note'].includes(p.type) ? p.type : null;
    const title = str(p.title, 255);
    if (!type) return fail('Pick bug, feature or note.');
    if (!title) return fail('Give the report a title.');
    const out = { type, title, priority: ['low', 'normal', 'high', 'critical'].includes(p.priority) ? p.priority : 'normal' };
    for (const [k, max] of [['description', 5000], ['console_output', 20000], ['page', 200]]) { const v = str(p[k], max); if (v) out[k] = v; }
    return { ok: true, value: out };
  }

  if (kind === 'box_label_print') {
    return { ok: true, value: { printer: PRINTERS.includes(p.printer) ? p.printer : 'office' } };
  }

  if (kind === 'box_label_save') {
    // A box made or edited by an administrator (contract v10). ForgeDesk matches SKUs to products itself.
    if (!Array.isArray(p.items) || p.items.length < 1 || p.items.length > 200) return fail('Add at least one line to the box.');
    const items = [];
    for (const i of p.items) {
      const sku = str(i?.sku, 100);
      const description = str(i?.description, 255);
      if (!sku && !description) return fail('Every line needs a part or a description.');
      if (!isNum(i?.quantity)) return fail('Quantities must be numbers.');
      items.push({ ...(sku && { sku }), ...(description && { description }), quantity: i.quantity });
    }
    const out = { items };
    for (const [k, max] of [['name', 255], ['notes', 5000], ['shipment_number', 30]]) { const v = str(p[k], max); if (v) out[k] = v; }
    if (p.location_id != null) { if (!Number.isInteger(p.location_id) || p.location_id < 1) return fail('Bad storage location.'); out.location_id = p.location_id; }
    if (p.print != null) { if (!PRINTERS.includes(p.print)) return fail('Pick the office or shop printer.'); out.print = p.print; }
    return { ok: true, value: out };
  }

  if (kind === 'shipment_create') {
    const out = {};
    if (p.ship_date != null && p.ship_date !== '') { if (!DATE.test(p.ship_date)) return fail('Ship date is not a valid date.'); out.ship_date = p.ship_date; }
    for (const [k, max] of [['carrier', 255], ['destination', 255], ['notes', 5000]]) { const v = str(p[k], max); if (v) out[k] = v; }
    const jobs = p.job_numbers == null ? [] : p.job_numbers;
    if (!Array.isArray(jobs) || jobs.length > 50 || !jobs.every((j) => typeof j === 'string' && j.trim() && j.length <= 60)) return fail('Bad job selection.');
    out.job_numbers = [...new Set(jobs.map((j) => j.trim()))];
    if (!Array.isArray(p.loads) || p.loads.length < 1 || p.loads.length > 20) return fail('Pick at least one load type.');
    const seen = new Set();
    out.loads = [];
    for (const l of p.loads) {
      if (!Number.isInteger(l?.type_id) || l.type_id < 1 || seen.has(l.type_id)) return fail('Bad load type.');
      seen.add(l.type_id);
      if (l.piece_count != null && !(Number.isInteger(l.piece_count) && l.piece_count >= 0 && l.piece_count <= 100000)) return fail('Pieces must be a whole number.');
      out.loads.push({ type_id: l.type_id, ...(l.piece_count != null && { piece_count: l.piece_count }) });
    }
    return { ok: true, value: out };
  }

  if (kind === 'shipment_ship') return { ok: true, value: {} };

  if (kind === 'shipment_partial') {
    const note = str(p.note, 500);
    return { ok: true, value: note ? { note } : {} };
  }

  if (kind === 'shipment_reschedule') {
    if (p.ship_date == null || p.ship_date === '') return { ok: true, value: { ship_date: null } };
    if (!DATE.test(p.ship_date)) return fail('Ship date is not a valid date.');
    return { ok: true, value: { ship_date: p.ship_date } };
  }

  if (SHIPMENT_CHECKS.includes(kind)) {
    if (!Array.isArray(p.items) || p.items.length < 1 || p.items.length > 200) return fail('A delivery inspection needs at least one answer.');
    const items = [];
    for (const i of p.items) {
      if (!Number.isInteger(i?.item_id) || i.item_id < 1) return fail('Every answer needs a checklist item.');
      if (i.value != null && typeof i.value !== 'string') return fail('Answers must be text.');
      const out = { item_id: i.item_id, value: str(i.value, 255) };
      const comment = str(i.comment, 1000);
      if (comment) out.comment = comment;
      if (i.photos != null) {
        if (!Array.isArray(i.photos) || i.photos.length > MAX_SHIPMENT_PHOTOS || !i.photos.every((n) => Number.isInteger(n) && n >= 0 && n < MAX_SHIPMENT_PHOTOS)) return fail('Bad photo reference.');
        if (i.photos.length) out.photos = i.photos;
      }
      items.push(out);
    }
    const value = { items };
    const notes = str(p.notes, 5000);
    if (notes) value.notes = notes;
    // Post-Trip: which photos are of the signed shipping ticket (ForgeDesk files them as ticket documents).
    if (kind === 'shipment_inspection' && p.ticket_photos != null) {
      if (!Array.isArray(p.ticket_photos) || p.ticket_photos.length > MAX_SHIPMENT_PHOTOS
        || !p.ticket_photos.every((n) => Number.isInteger(n) && n >= 0 && n < MAX_SHIPMENT_PHOTOS)) return fail('Bad photo reference.');
      if (p.ticket_photos.length) value.ticket_photos = [...new Set(p.ticket_photos)];
    }
    // Post-Trip: which photo is the receiver's signature (a PNG drawn on the phone), and who signed (contract v14).
    if (kind === 'shipment_inspection' && p.signature_photo != null) {
      if (!Number.isInteger(p.signature_photo) || p.signature_photo < 0 || p.signature_photo >= MAX_SHIPMENT_PHOTOS) return fail('Bad photo reference.');
      const signedBy = str(p.signed_by, 120);
      if (!signedBy) return fail('Print the name of the person who signed.');
      value.signature_photo = p.signature_photo;
      value.signed_by = signedBy;
    }
    return { ok: true, value };
  }

  // inspection
  if (!Array.isArray(p.items) || p.items.length < 1 || p.items.length > 100) return fail('An inspection needs 1–100 checklist items.');
  const items = [];
  for (const i of p.items) {
    const label = str(i?.label, 255);
    if (!label || !RESULTS.includes(i?.result)) return fail('Every checklist item needs a label and a result.');
    const comment = str(i.comment, 1000);
    items.push({ label, result: i.result, ...(comment && { comment }) });
  }
  const value = { items };
  const template = str(p.template_name, 255);
  const notes = str(p.notes, 5000);
  if (template) value.template_name = template;
  if (notes) value.notes = notes;
  if (p.meter != null) {
    if (!isNum(p.meter)) return fail('Meter must be a positive number.');
    value.meter = p.meter;
  }
  return { ok: true, value };
}

/**
 * @param body  parsed JSON request
 * @param knownAsset  true if asset_number is a published, active asset
 */
function validateSubmission(body, knownAsset) {
  if (!body || typeof body !== 'object') return fail('Bad request.');
  if (!UUID_V4.test(String(body.submission_uuid || ''))) return fail('submission_uuid must be a UUID v4.');
  if (!KINDS.includes(body.kind)) return fail('Unknown submission kind.');
  if (!knownAsset) return fail(body.kind === 'shipment_inspection' ? 'That delivery is no longer open. Refresh your list.'
    : (['shipment_precheck', 'shipment_reschedule', 'shipment_ship', 'shipment_partial'].includes(body.kind)) ? 'That shipment has shipped or is no longer open. Refresh your list.'
    : (['box_label_save', 'box_label_print'].includes(body.kind)) ? 'That box is no longer listed. Refresh your list.' : 'That asset is not available. Refresh your asset list.');

  const payload = validatePayload(body.kind, body.payload);
  if (!payload.ok) return payload;
  const photos = validatePhotos(body.photos, SHIPMENT_CHECKS.includes(body.kind) ? MAX_SHIPMENT_PHOTOS : MAX_PHOTOS);
  if (!photos.ok) return photos;

  // Device clocks are unreliable; fall back to server time if unparseable. ForgeDesk also clamps.
  const t = new Date(body.submitted_at);
  const submittedAt = Number.isNaN(t.getTime()) ? new Date() : t;

  return {
    ok: true,
    value: {
      submission_uuid: body.submission_uuid.toLowerCase(),
      kind: body.kind,
      asset_number: String(body.asset_number),
      submitted_at: submittedAt.toISOString(),
      payload: payload.value,
      photos: photos.value,
    },
  };
}

module.exports = { validateSubmission, sniffImage, UUID_V4 };
