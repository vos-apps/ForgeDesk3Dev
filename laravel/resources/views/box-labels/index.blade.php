@extends('layouts.app')

@section('title', 'Box Labels - ForgeDesk')

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Inventory</div>
          <h1 class="page-title">Box Labels</h1>
          <div class="text-muted small">List what's in a box and print a label. A box kept at a storage location adds its parts to inventory there; a box with no location holds no stock. Shipment is optional.</div>
        </div>
        <div class="col-auto ms-auto d-print-none">
          <button class="btn btn-primary" id="newBoxBtn" data-permission-any="inventory.edit,box_labels.manage"><i class="ti ti-plus me-1"></i>New box</button>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-xl">
      <div class="card">
        <div class="card-header gap-2">
          <div class="input-icon flex-fill">
            <span class="input-icon-addon"><i class="ti ti-search"></i></span>
            <input type="text" class="form-control" id="boxSearch" placeholder="Search box number, name, part or description" autocomplete="off">
          </div>
          <span class="badge bg-azure-lt d-none" id="boxFilter"></span>
        </div>
        <div class="table-responsive">
          <table class="table table-vcenter card-table">
            <thead><tr><th>Box</th><th>Lines</th><th>Stored at</th><th>Shipment</th><th>Created</th><th class="w-1"></th></tr></thead>
            <tbody id="boxRows"><tr><td colspan="6" class="text-muted">Loading…</td></tr></tbody>
          </table>
        </div>
      </div>
    </div>
  </main>
</div>
@include('box-labels._editor')
@endsection

@push('scripts')
<script>
  const boxParams = new URLSearchParams(location.search);
  const boxFilters = {};
  ['storage_location_id', 'shipment_id'].forEach(k => { if (boxParams.get(k)) boxFilters[k] = boxParams.get(k); });

  async function loadBoxes() {
    await boxPrintersLoaded; // printer names for each row's print menu
    const p = new URLSearchParams({ per_page: 100, ...boxFilters });
    const q = document.getElementById('boxSearch').value.trim();
    if (q) p.set('search', q);
    const tb = document.getElementById('boxRows');
    try {
      const d = await authenticatedFetch(`/box-labels?${p}`);
      const rows = d.data || [];
      tb.innerHTML = rows.length ? rows.map(b => `<tr>
          <td><a href="/box-labels/${b.id}"><strong>${escapeHtml(b.box_number)}</strong></a>${b.missing_at ? ' <span class="badge bg-danger-lt">Missing</span>' : ''}${b.name ? `<div class="text-muted small">${escapeHtml(b.name)}</div>` : ''}</td>
          <td>${b.items_count}</td>
          <td>${b.storage_location ? escapeHtml(b.storage_location.code || b.storage_location.name) : '<span class="text-muted">—</span>'}</td>
          <td>${b.shipment ? `<a href="/shipments/${b.shipment.id}">${escapeHtml(b.shipment.shipment_number)}</a>` : '<span class="text-muted">—</span>'}</td>
          <td class="text-muted small">${escapeHtml(new Date(b.created_at).toLocaleDateString())}${b.creator ? ' · ' + escapeHtml(b.creator.name) : ''}</td>
          <td><div class="btn-group">
            <button class="btn btn-sm" data-print="${b.id}" title="Prints to ${escapeHtml(boxPrinterName(boxDefaultPrinter()))}"><i class="ti ti-printer me-1"></i>Print</button>
            <button class="btn btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="Choose printer"></button>
            <div class="dropdown-menu dropdown-menu-end">${boxPrinterItems(`data-print="${b.id}"`)}</div></div></td></tr>`).join('')
        : `<tr><td colspan="6" class="text-muted">${q || Object.keys(boxFilters).length ? 'No boxes match.' : 'No boxes yet. Use “New box” to make one.'}</td></tr>`;
    } catch (e) {
      tb.innerHTML = `<tr><td colspan="6" class="text-danger">${escapeHtml(e.message || 'Could not load boxes.')}</td></tr>`;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (Object.keys(boxFilters).length) {
      const f = document.getElementById('boxFilter');
      f.innerHTML = `Filtered by ${boxFilters.shipment_id ? 'shipment' : 'location'} <a href="/box-labels" class="ms-1">clear</a>`;
      f.classList.remove('d-none');
    }
    let t;
    document.getElementById('boxSearch').addEventListener('input', () => { clearTimeout(t); t = setTimeout(loadBoxes, 300); });
    document.getElementById('newBoxBtn').addEventListener('click', () => openBoxEditor(null, saved => { location.href = `/box-labels/${saved.id}`; }));
    document.getElementById('boxRows').addEventListener('click', e => {
      const b = e.target.closest('[data-print]');
      if (b) printBox(b.dataset.print, b.dataset.printTo || boxDefaultPrinter());
    });
    loadBoxes();
  });
</script>
@endpush
