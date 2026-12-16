@extends('layouts.app')

@section('title', 'Box - ForgeDesk')

@section('content')
{{-- What the QR code on a box label opens: the box's full contents. --}}
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle"><a href="/box-labels">Box Labels</a></div>
          <h1 class="page-title" id="boxTitle">Loading…</h1>
          <div class="text-muted" id="boxSub"></div>
        </div>
        <div class="col-auto ms-auto btn-list d-print-none">
          <div class="btn-group">
            <button class="btn btn-primary" id="boxPrint" data-print-default><i class="ti ti-printer me-1"></i>Print label</button>
            <button class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="Choose printer"></button>
            <div class="dropdown-menu dropdown-menu-end box-printer-menu" id="boxPrinterMenu">
              <div class="dropdown-divider"></div>
              <button class="dropdown-item" id="boxPdf"><i class="ti ti-file-type-pdf me-1"></i>Download PDF</button>
            </div>
          </div>
          <button class="btn" id="boxEdit" data-permission-any="inventory.edit,box_labels.manage"><i class="ti ti-edit me-1"></i>Edit</button>
          <button class="btn btn-outline-danger" id="boxDelete" data-permission-any="inventory.edit,box_labels.manage"><i class="ti ti-trash"></i></button>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-xl">
      <div class="row row-cards">
        <div class="col-lg-8">
          <div class="card">
            <div class="card-header"><h3 class="card-title">Contents</h3></div>
            <div class="table-responsive">
              <table class="table table-vcenter card-table">
                <thead><tr><th>Part</th><th>Description</th><th class="text-end">Qty (eaches)</th></tr></thead>
                <tbody id="boxItems"></tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="col-lg-4">
          <div class="card"><div class="card-body" id="boxDetails"></div></div>
        </div>
      </div>
    </div>
  </main>
</div>
@include('box-labels._editor')
@endsection

@push('scripts')
<script>
  const BOX_ID = {{ $boxId }};
  let currentBox = null;

  function renderBox(b) {
    currentBox = b;
    document.title = `${b.box_number} - ForgeDesk`;
    document.getElementById('boxTitle').textContent = b.name ? `${b.name}` : b.box_number;
    document.getElementById('boxSub').textContent = b.name ? b.box_number : '';
    document.getElementById('boxItems').innerHTML = b.items.length ? b.items.map(i => `<tr>
        <td>${i.product ? `<strong>${escapeHtml(i.product.sku)}</strong>` : '<span class="text-muted">—</span>'}</td>
        <td>${escapeHtml(i.product ? (i.product.description || '') : i.description)}</td>
        <td class="text-end"><span class="fw-bold">${escapeHtml(i.eaches || boxQty(i.quantity))}</span>${i.pack ? `<div class="small text-muted">(${escapeHtml(i.pack)})</div>` : ''}</td></tr>`).join('')
      : '<tr><td colspan="3" class="text-muted">No lines.</td></tr>';
    const row = (k, v) => `<div class="mb-2"><div class="text-muted small">${k}</div><div>${v}</div></div>`;
    const loc = b.storage_location;
    document.getElementById('boxDetails').innerHTML = [
      b.missing_at ? `<div class="alert alert-danger">Missing since ${escapeHtml(new Date(b.missing_at).toLocaleDateString())}. Its parts still count as on hand. If you've found it, set where it's stored, or mark it found on <a href="/cycle-counting">Cycle Counting</a>.</div>` : '',
      row('Stored at', loc ? `<a href="/storage-locations?location=${loc.id}">${escapeHtml(loc.code || loc.name)}</a><div class="small text-muted">${escapeHtml(loc.full_path || '')}</div>` : '<span class="text-muted">Not set</span>'),
      row('Shipment', b.shipment ? `<a href="/shipments/${b.shipment.id}">${escapeHtml(b.shipment.shipment_number)}</a>${b.shipment.ship_date ? ` <span class="text-muted small">${escapeHtml(b.shipment.ship_date)}</span>` : ''}` : '<span class="text-muted">Not set</span>'),
      b.notes ? row('Notes', `<div style="white-space:pre-wrap">${escapeHtml(b.notes)}</div>`) : '',
      row('Created', `${escapeHtml(new Date(b.created_at).toLocaleString())}${b.creator ? ' by ' + escapeHtml(b.creator.name) : ''}${b.source === 'field_app' ? ' (mobile app)' : ''}`),
      row('Last printed', b.last_printed_at ? escapeHtml(new Date(b.last_printed_at).toLocaleString()) : '<span class="text-muted">Never</span>'),
    ].join('');
  }

  async function loadBox() {
    try {
      renderBox(await authenticatedFetch(`/box-labels/${BOX_ID}`));
    } catch (e) {
      document.getElementById('boxTitle').textContent = 'Box not found';
      document.getElementById('boxItems').innerHTML = `<tr><td colspan="3" class="text-danger">${escapeHtml(e.message || 'Could not load this box.')}</td></tr>`;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('boxPrint').addEventListener('click', async () => { if (await printBox(BOX_ID)) loadBox(); });
    document.getElementById('boxPrinterMenu').addEventListener('click', async e => {
      const b = e.target.closest('[data-print-to]');
      if (b && await printBox(BOX_ID, b.dataset.printTo)) loadBox();
    });
    document.getElementById('boxPdf').addEventListener('click', () => window.open(`${API_BASE}/box-labels/${BOX_ID}/pdf`, '_blank'));
    document.getElementById('boxEdit').addEventListener('click', () => currentBox && openBoxEditor(currentBox, renderBox));
    document.getElementById('boxDelete').addEventListener('click', async () => {
      if (!currentBox || !confirm(`Delete ${currentBox.box_number}? Printed labels will stop opening it.${currentBox.storage_location ? ' The stock it holds at ' + (currentBox.storage_location.code || currentBox.storage_location.name) + ' comes out of inventory.' : ''}`)) return;
      try {
        await authenticatedFetch(`/box-labels/${BOX_ID}`, { method: 'DELETE' });
        location.href = '/box-labels';
      } catch (e) { showNotification(e.message || 'Could not delete.', 'danger'); }
    });
    loadBox();
  });
</script>
@endpush
