@extends('layouts.app')

@section('content')
<div class="page-wrapper">
<div class="container-xl">
  <!-- Page header -->
  <div class="page-header d-print-none">
    <div class="row g-2 align-items-center">
      <div class="col">
        <h2 class="page-title">
          <i class="ti ti-shopping-cart me-2"></i>Purchase Orders
        </h2>
        <div class="text-muted mt-1">Material receiving and purchase order management</div>
      </div>
      <div class="col-auto ms-auto d-print-none">
        <div class="btn-list">
          <button class="btn btn-primary" onclick="showCreatePOModal()">
            <i class="ti ti-plus me-1"></i>Create Purchase Order
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Statistics Cards -->
  <style>
    .po-stat { display: flex; align-items: baseline; gap: 6px; }
    .po-stat .n { font-size: 1.4rem; font-weight: 600; line-height: 1; }
    .po-stat .l { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: var(--tblr-secondary-color); }
    #poContent .table { font-size: .8125rem; }
    #poContent .table > :not(caption) > * > *, #viewPOItemsTable > :not(caption) > * > * { padding: .25rem .6rem; line-height: 1.3; }
    #poContent .progress { height: 12px !important; font-size: .65rem; }
    #poContent .btn-group .btn { padding: .1rem .35rem; }
    #poContent .badge { font-size: .7rem; padding: .15rem .4rem; }
    .po-cnt:not(:empty) { margin-left: 4px; font-size: .7rem; opacity: .7; }
    .po-kv { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: .75rem 1.5rem; margin-bottom: 1rem; }
    .po-kv .l { font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; color: var(--tblr-secondary-color); }
    .po-kv .v { font-weight: 500; min-height: 1.4em; }
    .po-section { font-size: .7rem; text-transform: uppercase; letter-spacing: .06em; font-weight: 600; color: var(--tblr-secondary-color); margin: 1rem 0 .5rem; }
  </style>
  <div class="page-body">
    <div class="card mb-3">
      <div class="card-body py-2 d-flex flex-wrap gap-4 align-items-center">
        <div class="po-stat"><span class="n" id="statTotalOrders">-</span><span class="l">Orders</span></div>
        <div class="po-stat"><span class="n text-primary" id="statOpenOrders">-</span><span class="l">Open</span></div>
        <div class="po-stat"><span class="n text-warning" id="statPendingValue">-</span><span class="l">Pending value</span></div>
        <div class="po-stat"><span class="n text-success" id="statTotalValue">-</span><span class="l">Total value</span></div>
      </div>
    </div>

    <!-- Filters -->
    <div class="card mb-3">
      <div class="card-body py-2">
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <div class="btn-group" id="poStatusTabs">
            <button type="button" class="btn active" data-status="">All</button>
            <button type="button" class="btn" data-status="draft">Draft <span class="po-cnt" data-cnt="draft"></span></button>
            <button type="button" class="btn" data-status="submitted">Submitted <span class="po-cnt" data-cnt="submitted"></span></button>
            <button type="button" class="btn" data-status="approved">Approved <span class="po-cnt" data-cnt="approved"></span></button>
            <button type="button" class="btn" data-status="partially_received">Partial <span class="po-cnt" data-cnt="partially_received"></span></button>
            <button type="button" class="btn" data-status="received">Received</button>
            <button type="button" class="btn" data-status="cancelled">Cancelled</button>
          </div>
          <select class="form-select" id="filterStatus" onchange="loadPurchaseOrders()" style="display:none">
            <option value="">All Statuses</option>
            <option value="draft">Draft</option>
            <option value="submitted">Submitted</option>
            <option value="approved">Approved</option>
            <option value="partially_received">Partially Received</option>
            <option value="received">Received</option>
            <option value="cancelled">Cancelled</option>
          </select>
          <select class="form-select ms-auto" id="filterSupplier" onchange="loadPurchaseOrders()" style="width:auto;max-width:240px" data-sort>
            <option value="">All suppliers</option>
          </select>
          <div class="input-icon" style="min-width:220px">
            <span class="input-icon-addon"><i class="ti ti-search"></i></span>
            <input type="text" class="form-control" id="filterSearch" placeholder="PO number, notes…" onkeyup="debounceSearch()" autocomplete="off">
          </div>
          <button class="btn btn-link" id="clearFiltersBtn" onclick="clearFilters()" style="display:none"><i class="ti ti-x me-1"></i>Clear</button>
        </div>
      </div>
    </div>

    <!-- Purchase Orders Table -->
    <div class="row">
      <div class="col-12">
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Purchase Orders</h3>
            <span class="text-muted small ms-auto" id="poResultCount"></span>
          </div>
          <div id="poLoading" class="card-body text-center py-5">
            <div class="spinner-border" role="status"></div>
            <div class="text-muted mt-2">Loading purchase orders...</div>
          </div>
          <div id="poContent" style="display: none;">
            <div class="table-responsive">
              <table class="table table-vcenter card-table">
                <thead>
                  <tr>
                    <th>PO Number</th>
                    <th>Supplier</th>
                    <th>Order Date</th>
                    <th>Expected Date</th>
                    <th class="text-end">Total Amount</th>
                    <th>Status</th>
                    <th>Progress</th>
                    <th class="w-1">Actions</th>
                  </tr>
                </thead>
                <tbody id="poTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Create/Edit PO Modal -->
<div class="modal modal-blur fade" id="createPOModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Create Purchase Order</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="poForm">
          <input type="hidden" id="poId">
          <div class="po-section" style="margin-top:0">Order</div>
          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label required">Supplier</label>
              <select class="form-select" id="poSupplier" required onchange="onSupplierChange()" data-sort>
                <option value="">Select supplier...</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label required">Order Date</label>
              <input type="date" class="form-control" id="poOrderDate" required>
            </div>
            <div class="col-md-3">
              <label class="form-label">Expected Date</label>
              <input type="date" class="form-control" id="poExpectedDate">
            </div>
          </div>
          <div class="po-section">Shipping</div>
          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label">Ship To Location</label>
              <select class="form-select" id="poShipToLocation" data-sort>
                <option value="">Primary company location</option>
              </select>
              <small class="form-text">Company locations are managed in Admin &rarr; System Settings.</small>
            </div>
            <div class="col-md-6">
              <label class="form-label">Ship To (free text)</label>
              <input type="text" class="form-control" id="poShipTo" placeholder="Only if not a saved location">
            </div>
          </div>
          <div class="po-section">Notes</div>
          <div class="row mb-3">
            <div class="col-md-12">
              <textarea class="form-control" id="poNotes" rows="2" placeholder="Internal notes or special instructions"></textarea>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="po-section m-0">Line items</div>
            <button type="button" class="btn btn-sm btn-primary" onclick="addPOLineItem()">
              <i class="ti ti-plus me-1"></i>Add Item
            </button>
          </div>

          <div class="table-responsive">
            <table class="table table-sm">
              <thead>
                <tr>
                  <th style="width: 30%">Product</th>
                  <th style="width: 12%">Quantity</th>
                  <th style="width: 12%">List Price</th>
                  <th style="width: 12%">Total</th>
                  <th style="width: 12%">Location</th>
                  <th style="width: 12%">Cost Code</th>
                  <th style="width: 5%"></th>
                </tr>
              </thead>
              <tbody id="poLineItems">
                <tr>
                  <td colspan="7" class="text-center text-muted">No items added. Click "Add Item" to add products.</td>
                </tr>
              </tbody>
              <tfoot>
                <tr>
                  <td colspan="3" class="text-end"><strong>Total:</strong></td>
                  <td><strong id="poTotalAmount">$0.00</strong></td>
                  <td colspan="3"></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="savePurchaseOrder()">Create Purchase Order</button>
      </div>
    </div>
  </div>
</div>

<!-- View PO Details Modal -->
<div class="modal modal-blur fade" id="viewPOModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Purchase Order Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="po-kv">
          <div><div class="l">PO Number</div><div class="v" id="viewPONumber"></div></div>
          <div><div class="l">Supplier</div><div class="v" id="viewPOSupplier"></div></div>
          <div><div class="l">Status</div><div class="v" id="viewPOStatus"></div></div>
          <div><div class="l">Total</div><div class="v" id="viewPOTotal"></div></div>
          <div><div class="l">Order date</div><div class="v" id="viewPOOrderDate"></div></div>
          <div><div class="l">Expected date</div><div class="v" id="viewPOExpectedDate"></div></div>
          <div><div class="l">Created by</div><div class="v" id="viewPOCreator"></div></div>
          <div><div class="l">Approved by</div><div class="v" id="viewPOApprover"></div></div>
          <div><div class="l">Send for approval to</div><div class="v" id="viewPOAssignedApprover"></div></div>
          <div>
            <div class="l">Job</div>
            <div class="input-group input-group-sm">
              <input type="text" class="form-control form-control-sm" id="viewPOJobInput" placeholder="Job name">
              <button class="btn btn-outline-secondary btn-sm" type="button" onclick="savePOJob()" title="Save job">
                <i class="ti ti-device-floppy"></i>
              </button>
            </div>
          </div>
        </div>

        <div class="mb-3" id="viewPONotesSection" style="display: none;">
          <strong>Notes:</strong>
          <p id="viewPONotes" class="text-muted"></p>
        </div>

        <!-- Edit details panel (draft / submitted only) -->
        <div class="card card-body bg-muted-lt mb-3" id="viewPOEditPanel" style="display:none;">
          <h4 class="mb-3">Edit Details</h4>
          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label">Supplier</label>
              <select class="form-select form-select-sm" id="editPOSupplier" data-sort></select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Order Date</label>
              <input type="date" class="form-control form-control-sm" id="editPOOrderDate">
            </div>
            <div class="col-md-3">
              <label class="form-label">Expected Date</label>
              <input type="date" class="form-control form-control-sm" id="editPOExpectedDate">
            </div>
            <div class="col-md-6">
              <label class="form-label">Ship To Location</label>
              <select class="form-select form-select-sm" id="editPOShipToLocation" data-sort>
                <option value="">Primary company location</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Send To For Approval</label>
              <select class="form-select form-select-sm" id="editPOApprover" data-sort>
                <option value="">Not set</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Ship To (free text)</label>
              <input type="text" class="form-control form-control-sm" id="editPOShipTo" placeholder="Only if not a saved location">
            </div>
            <div class="col-md-4">
              <label class="form-label">Buyer Contact</label>
              <input type="text" class="form-control form-control-sm" id="editPOContactName" placeholder="Name">
            </div>
            <div class="col-md-4">
              <label class="form-label">Contact Email</label>
              <input type="email" class="form-control form-control-sm" id="editPOContactEmail">
            </div>
            <div class="col-md-4">
              <label class="form-label">Contact Phone</label>
              <input type="text" class="form-control form-control-sm" id="editPOContactPhone">
            </div>
            <div class="col-12">
              <label class="form-label">Notes</label>
              <textarea class="form-control form-control-sm" id="editPONotes" rows="2"></textarea>
            </div>
          </div>
          <div class="mt-3">
            <button class="btn btn-sm btn-primary" onclick="savePODetails()"><i class="ti ti-device-floppy me-1"></i>Save Details</button>
            <button class="btn btn-sm btn-link" onclick="togglePOEditPanel(false)">Cancel</button>
          </div>
        </div>

        <div class="po-section">Line items</div>
        <div class="table-responsive">
          <table class="table table-vcenter" id="viewPOItemsTable">
            <thead>
              <tr>
                <th>Product</th>
                <th class="text-end">Ordered</th>
                <th class="text-end">Received</th>
                <th class="text-end">Remaining</th>
                <th class="text-end">Unit Price</th>
                <th class="text-end">Total</th>
                <th>Progress</th>
                <th id="viewPOItemsActionCol" style="display:none"></th>
              </tr>
            </thead>
            <tbody id="viewPOItems"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
        <div id="poActionButtons"></div>
      </div>
    </div>
  </div>
</div>

<!-- Receive Materials Modal -->
<div class="modal modal-blur fade" id="receiveModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Receive Materials</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="receivePOId">
        <div class="mb-3">
          <label class="form-label">Received Date</label>
          <input type="date" class="form-control" id="receiveDate">
        </div>

        <h5>Select items to receive:</h5>
        <div class="table-responsive">
          <table class="table table-vcenter">
            <thead>
              <tr>
                <th style="width: 5%">
                  <input type="checkbox" class="form-check-input" onchange="toggleAllReceiveItems(this)">
                </th>
                <th>Product</th>
                <th class="text-end">Remaining</th>
                <th class="text-end">Receive Qty</th>
                <th>Location</th>
              </tr>
            </thead>
            <tbody id="receiveItemsTable"></tbody>
          </table>
        </div>

        <div class="mb-3">
          <label class="form-label">Notes</label>
          <textarea class="form-control" id="receiveNotes" rows="2" placeholder="Optional receiving notes..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" onclick="submitReceive()">
          <i class="ti ti-check me-1"></i>Receive Materials
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Cancel PO Confirmation Modal -->
<div class="modal modal-blur fade" id="cancelPOModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Cancel Purchase Order</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="cancelPOId">
        <p>Cancelling this purchase order will release any on-order quantities. This action cannot be undone.</p>
        <div class="mb-3">
          <label class="form-label required">Confirm your password to continue</label>
          <input type="password" class="form-control" id="cancelPOPassword" autocomplete="current-password" placeholder="Your password">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Back</button>
        <button type="button" class="btn btn-danger" onclick="confirmCancelPO()">
          <i class="ti ti-ban me-1"></i>Cancel Purchase Order
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Submit for Approval Modal -->
<div class="modal modal-blur fade" id="submitApprovalModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Submit for Approval</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="submitApprovalPoId">
        <div id="submitApprovalBody"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="confirmSubmitPO()">
          <i class="ti ti-send me-1"></i>Submit for Approval
        </button>
      </div>
    </div>
  </div>
</div>

<script>
let currentPO = null;
let allProducts = [];
let allSuppliers = [];
let lineItemCounter = 0;
let searchTimeout = null;

// Safe modal helpers
function safeShowModal(modalId) {
  const modalElement = document.getElementById(modalId);
  if (!modalElement) return;

  // Try using Bootstrap if available
  if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Modal) {
    const modal = new window.bootstrap.Modal(modalElement);
    modal.show();
    return modal;
  }

  // Fallback: manual modal display
  const backdrop = document.createElement('div');
  backdrop.className = 'modal-backdrop fade show';
  backdrop.id = 'backdrop-' + modalId;
  document.body.appendChild(backdrop);

  modalElement.style.display = 'block';
  modalElement.classList.add('show');
  modalElement.setAttribute('aria-modal', 'true');
  modalElement.removeAttribute('aria-hidden');
  document.body.classList.add('modal-open');

  // Close on backdrop click
  backdrop.addEventListener('click', () => safeHideModal(modalId));

  // Add close button listeners
  const closeButtons = modalElement.querySelectorAll('[data-bs-dismiss="modal"]');
  closeButtons.forEach(btn => {
    btn.onclick = () => safeHideModal(modalId);
  });

  return null;
}

function safeHideModal(modalId) {
  const modalElement = document.getElementById(modalId);
  if (!modalElement) return;

  // Try using Bootstrap if available
  if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Modal) {
    const modal = window.bootstrap.Modal.getInstance(modalElement);
    if (modal) {
      modal.hide();
      return;
    }
  }

  // Fallback: manual modal hide
  modalElement.style.display = 'none';
  modalElement.classList.remove('show');
  modalElement.setAttribute('aria-hidden', 'true');
  modalElement.removeAttribute('aria-modal');
  document.body.classList.remove('modal-open');

  const backdrop = document.getElementById('backdrop-' + modalId);
  if (backdrop) backdrop.remove();
}

let pendingSupplierFilter = '';

// Initialize
document.addEventListener('DOMContentLoaded', () => {
  const urlQ = new URLSearchParams(location.search);
  if (urlQ.get('status')) document.getElementById('filterStatus').value = urlQ.get('status');
  if (urlQ.get('q')) document.getElementById('filterSearch').value = urlQ.get('q');
  pendingSupplierFilter = urlQ.get('supplier') || '';
  loadSuppliers();
  loadProducts();
  loadCompanyLocations();
  loadApprovers();
  loadPurchaseOrders();
  loadStatistics();

  // Deep link from dashboard widgets: ?po=<id>
  const deepPO = parseInt(new URLSearchParams(location.search).get('po'), 10);
  if (deepPO) viewPODetails(deepPO);

  // Set today's date as default
  document.getElementById('poOrderDate').value = new Date().toISOString().split('T')[0];
  document.getElementById('receiveDate').value = new Date().toISOString().split('T')[0];
});

// Load purchase orders
async function loadPurchaseOrders() {
  try {
    document.getElementById('poLoading').style.display = 'block';
    document.getElementById('poContent').style.display = 'none';

    const params = new URLSearchParams();
    const status = document.getElementById('filterStatus').value;
    const supplier = document.getElementById('filterSupplier').value;
    const search = document.getElementById('filterSearch').value;

    if (status) params.append('status', status);
    if (supplier) params.append('supplier_id', supplier);
    if (search) params.append('search', search);

    const response = await authenticatedFetch(`/purchase-orders?${params.toString()}`);
    const orders = response.data || response;

    renderPurchaseOrders(orders);
    syncFilterUi(orders.length);

    document.getElementById('poLoading').style.display = 'none';
    document.getElementById('poContent').style.display = 'block';
  } catch (error) {
    console.error('Error loading purchase orders:', error);
    showNotification('Error loading purchase orders', 'danger');
  }
}

// Render purchase orders table
function renderPurchaseOrders(orders) {
  const tbody = document.getElementById('poTableBody');

  if (orders.length === 0) {
    tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No purchase orders found</td></tr>';
    return;
  }

  tbody.innerHTML = orders.map(po => {
    const statusBadge = getStatusBadge(po.status);
    const progress = calculatePOProgress(po);

    return `
      <tr>
        <td><a href="#" class="fw-bold text-reset" onclick="viewPODetails(${po.id}); return false;">${escapeHtml(po.po_number)}</a></td>
        <td>${po.supplier ? escapeHtml(po.supplier.name) : '-'}</td>
        <td>${formatDate(po.order_date)}</td>
        <td>${po.expected_date ? formatDate(po.expected_date) : '-'}</td>
        <td class="text-end">${formatCurrency(po.total_amount)}</td>
        <td>${statusBadge}</td>
        <td>
          <div class="progress" style="height: 20px;">
            <div class="progress-bar ${progress.color}" style="width: ${progress.percentage}%">
              ${progress.percentage}%
            </div>
          </div>
        </td>
        <td>
          <div class="btn-group">
            <button class="btn btn-sm btn-ghost-primary" onclick="viewPODetails(${po.id})" title="View Details">
              <i class="ti ti-eye"></i>
            </button>
            ${po.status === 'approved' || po.status === 'partially_received' ? `
              <button class="btn btn-sm btn-ghost-success" onclick="showReceiveModal(${po.id})" title="Receive">
                <i class="ti ti-package"></i>
              </button>
            ` : ''}
            <button class="btn btn-sm btn-ghost-secondary" onclick="exportPurchaseOrderPdf(${po.id})" title="Download PDF">
              <i class="ti ti-file-type-pdf"></i>
            </button>
            ${isTubelitePO(po) ? `
              <button class="btn btn-sm btn-ghost-secondary" onclick="exportEzEstimate(${po.id})" title="Export as EZ Estimate">
                <i class="ti ti-file-spreadsheet"></i>
              </button>
            ` : ''}
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

// Load suppliers
async function loadSuppliers() {
  try {
    const response = await authenticatedFetch('/suppliers?is_active=1&per_page=all');
    allSuppliers = response.data || response;

    const selects = ['poSupplier', 'filterSupplier'];
    selects.forEach(selectId => {
      const select = document.getElementById(selectId);
      const currentValue = select.value;

      if (selectId === 'poSupplier') {
        select.innerHTML = '<option value="">Select supplier...</option>';
      } else {
        select.innerHTML = '<option value="">All suppliers</option>';
      }

      allSuppliers.forEach(supplier => {
        const option = document.createElement('option');
        option.value = supplier.id;
        option.textContent = supplier.name;
        select.appendChild(option);
      });

      if (currentValue) select.value = currentValue;
    });

    // A supplier carried in the URL can only be applied once the options exist
    if (pendingSupplierFilter) {
      document.getElementById('filterSupplier').value = pendingSupplierFilter;
      pendingSupplierFilter = '';
      loadPurchaseOrders();
    }
  } catch (error) {
    console.error('Error loading suppliers:', error);
  }
}

// Load company locations for the Ship-To picker
let allCompanyLocations = [];
async function loadCompanyLocations() {
  try {
    const response = await authenticatedFetch('/company-locations');
    allCompanyLocations = response.data || response || [];
    const select = document.getElementById('poShipToLocation');
    if (!select) return;
    const current = select.value;
    select.innerHTML = '<option value="">Primary company location</option>';
    allCompanyLocations.forEach(loc => {
      const option = document.createElement('option');
      option.value = loc.id;
      option.textContent = loc.name + (loc.is_primary ? ' (primary)' : '');
      select.appendChild(option);
    });
    if (current) select.value = current;
  } catch (error) {
    console.error('Error loading company locations:', error);
  }
}

// Load users eligible to approve POs, for the "Send To For Approval" picker
let allApprovers = [];
async function loadApprovers() {
  try {
    allApprovers = await authenticatedFetch('/purchase-orders-eligible-approvers');
  } catch (error) {
    console.error('Error loading eligible approvers:', error);
  }
}

// Load products
async function loadProducts() {
  try {
    const response = await authenticatedFetch('/products?is_active=1&per_page=all');
    allProducts = response.data || response;
  } catch (error) {
    console.error('Error loading products:', error);
  }
}

// Load statistics
async function loadStatistics() {
  try {
    const stats = await authenticatedFetch('/purchase-orders-statistics');

    document.getElementById('statTotalOrders').textContent = stats.total_orders;
    document.getElementById('statOpenOrders').textContent =
      stats.approved + stats.partially_received;
    document.getElementById('statPendingValue').textContent = formatCurrency(stats.pending_value);
    document.getElementById('statTotalValue').textContent = formatCurrency(stats.total_value);
    document.querySelectorAll('.po-cnt').forEach(el => {
      const n = stats[el.dataset.cnt] || 0;
      el.textContent = n ? n : '';
    });
  } catch (error) {
    console.error('Error loading statistics:', error);
  }
}

// Show create PO modal
function showCreatePOModal() {
  document.getElementById('poForm').reset();
  document.getElementById('poId').value = '';
  document.getElementById('poOrderDate').value = new Date().toISOString().split('T')[0];
  document.getElementById('poLineItems').innerHTML = '<tr><td colspan="7" class="text-center text-muted">No items added. Click "Add Item" to add products.</td></tr>';
  document.getElementById('poTotalAmount').textContent = '$0.00';
  lineItemCounter = 0;

  safeShowModal('createPOModal');
}

// Get products filtered by the currently selected supplier
function getSupplierProducts() {
  const supplierId = parseInt(document.getElementById('poSupplier').value);
  if (!supplierId) return [];
  return allProducts.filter(p => p.supplier_id === supplierId);
}

// Build product <option> HTML for a given product list
function buildProductOptions(products) {
  if (products.length === 0) {
    return '<option value="" disabled>No products for this supplier</option>';
  }
  return products.map(p => `<option value="${p.id}"
    data-cost="${p.net_cost ?? p.unit_cost ?? 0}"
    data-pack="${p.pack_size || 1}"
    data-pack-uom="${escapeHtml(p.purchase_uom || 'EA')}"
    data-cost-code="${escapeHtml(p.cost_code || '')}"
  >${escapeHtml(p.sku)} - ${escapeHtml(p.description)}</option>`).join('');
}

// Called when supplier selection changes — clear line items and reset the table
function onSupplierChange() {
  const tbody = document.getElementById('poLineItems');
  tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No items added. Click "Add Item" to add products.</td></tr>';
  document.getElementById('poTotalAmount').textContent = '$0.00';
  lineItemCounter = 0;
}

// Add PO line item
function addPOLineItem() {
  const supplierId = document.getElementById('poSupplier').value;
  if (!supplierId) {
    showNotification('Please select a supplier before adding items', 'warning');
    return;
  }

  lineItemCounter++;
  const tbody = document.getElementById('poLineItems');

  // Remove "no items" message if it exists
  if (tbody.querySelector('.text-center')) {
    tbody.innerHTML = '';
  }

  const supplierProducts = getSupplierProducts();
  const productOptionsHtml = buildProductOptions(supplierProducts);

  const row = document.createElement('tr');
  row.id = `lineItem${lineItemCounter}`;
  row.innerHTML = `
    <td>
      <select class="form-select form-select-sm" id="product${lineItemCounter}" onchange="updateLineItemCost(${lineItemCounter})" required>
        <option value="">Select product...</option>
        ${productOptionsHtml}
      </select>
    </td>
    <td>
      <input type="number" class="form-control form-control-sm" id="quantity${lineItemCounter}" min="1" value="1" onchange="updateLineItemCost(${lineItemCounter})" required>
    </td>
    <td>
      <input type="number" class="form-control form-control-sm" id="unitCost${lineItemCounter}" min="0" step="0.01" onchange="updateLineItemCost(${lineItemCounter})" required>
    </td>
    <td>
      <input type="text" class="form-control form-control-sm" id="lineTotal${lineItemCounter}" readonly>
    </td>
    <td>
      <input type="text" class="form-control form-control-sm" id="location${lineItemCounter}" placeholder="Optional">
    </td>
    <td>
      <input type="text" class="form-control form-control-sm" id="costCode${lineItemCounter}" placeholder="Cost code">
    </td>
    <td>
      <button type="button" class="btn btn-sm btn-ghost-danger" onclick="removePOLineItem(${lineItemCounter})">
        <i class="ti ti-trash"></i>
      </button>
    </td>
  `;

  tbody.appendChild(row);
}

// Remove PO line item
function removePOLineItem(itemId) {
  document.getElementById(`lineItem${itemId}`).remove();
  updatePOTotal();

  // Show "no items" message if no items left
  const tbody = document.getElementById('poLineItems');
  if (tbody.children.length === 0) {
    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No items added. Click "Add Item" to add products.</td></tr>';
  }
}

// Update line item cost
function updateLineItemCost(itemId) {
  const productSelect = document.getElementById(`product${itemId}`);
  const quantityInput = document.getElementById(`quantity${itemId}`);
  const unitCostInput = document.getElementById(`unitCost${itemId}`);
  const lineTotalInput = document.getElementById(`lineTotal${itemId}`);
  const costCodeInput = document.getElementById(`costCode${itemId}`);

  // Auto-fill net cost and show pack context when a product is selected
  if (productSelect.value) {
    const selectedOption = productSelect.options[productSelect.selectedIndex];
    if (!unitCostInput.value || unitCostInput.dataset.autoFilled) {
      unitCostInput.value = parseFloat(selectedOption.dataset.cost || 0).toFixed(2);
      unitCostInput.dataset.autoFilled = '1';
    }
    if (costCodeInput && (!costCodeInput.value || costCodeInput.dataset.autoFilled)) {
      costCodeInput.value = selectedOption.dataset.costCode || '';
      costCodeInput.dataset.autoFilled = '1';
    }
    const packSize = parseInt(selectedOption.dataset.pack || 1);
    const packUom  = selectedOption.dataset.packUom || 'EA';
    let packHint   = document.getElementById(`packHint${itemId}`);
    if (!packHint) {
      packHint = document.createElement('small');
      packHint.id = `packHint${itemId}`;
      packHint.className = 'text-muted d-block mt-1';
      quantityInput.parentNode.appendChild(packHint);
    }
    packHint.textContent = packSize > 1 ? `packs of ${packSize} ${packUom}` : '';
  }

  // Calculate line total
  const quantity = parseFloat(quantityInput.value) || 0;
  const unitCost = parseFloat(unitCostInput.value) || 0;
  lineTotalInput.value = formatCurrency(quantity * unitCost);

  updatePOTotal();
}

// Update PO total
function updatePOTotal() {
  let total = 0;
  const tbody = document.getElementById('poLineItems');

  Array.from(tbody.children).forEach(row => {
    if (row.querySelector('.form-select')) {
      const itemId = row.id.replace('lineItem', '');
      const quantity = parseFloat(document.getElementById(`quantity${itemId}`).value) || 0;
      const unitCost = parseFloat(document.getElementById(`unitCost${itemId}`).value) || 0;
      total += quantity * unitCost;
    }
  });

  // The supplier's sales tax is added when the PO is saved; show it here too.
  const supplier = allSuppliers.find(x => String(x.id) === document.getElementById('poSupplier').value);
  const rate = parseFloat(supplier?.tax_rate) || 0;
  const tax = Math.round(total * rate) / 100;
  document.getElementById('poTotalAmount').innerHTML = formatCurrency(total + tax)
    + (rate ? `<div class="small text-muted fw-normal">incl. ${formatCurrency(tax)} tax (${rate}%)</div>` : '');
}

// Save purchase order
async function savePurchaseOrder() {
  try {
    const tbody = document.getElementById('poLineItems');
    const items = [];

    // Collect line items
    Array.from(tbody.children).forEach(row => {
      if (row.querySelector('.form-select')) {
        const itemId = row.id.replace('lineItem', '');
        const productId = document.getElementById(`product${itemId}`).value;
        const quantity = document.getElementById(`quantity${itemId}`).value;
        const unitCost = document.getElementById(`unitCost${itemId}`).value;
        const location = document.getElementById(`location${itemId}`).value;
        const costCode = document.getElementById(`costCode${itemId}`)?.value || '';

        if (productId && quantity && unitCost) {
          items.push({
            product_id: parseInt(productId),
            quantity: parseInt(quantity),
            unit_cost: parseFloat(unitCost),
            destination_location: location || null,
            cost_code: costCode || null,
          });
        }
      }
    });

    if (items.length === 0) {
      showNotification('Please add at least one item', 'warning');
      return;
    }

    const data = {
      supplier_id: parseInt(document.getElementById('poSupplier').value),
      order_date: document.getElementById('poOrderDate').value,
      expected_date: document.getElementById('poExpectedDate').value || null,
      ship_to: document.getElementById('poShipTo').value || null,
      ship_to_location_id: parseInt(document.getElementById('poShipToLocation').value) || null,
      notes: document.getElementById('poNotes').value || null,
      items: items,
    };

    await authenticatedFetch('/purchase-orders', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    });

    showNotification('Purchase order created successfully', 'success');
    safeHideModal('createPOModal');
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    console.error('Error creating purchase order:', error);
    showNotification(error.message || 'Error creating purchase order', 'danger');
  }
}

// View PO details
async function viewPODetails(poId) {
  try {
    const po = await authenticatedFetch(`/purchase-orders/${poId}`);
    currentPO = po;

    // Header info
    document.getElementById('viewPONumber').textContent = po.po_number;
    document.getElementById('viewPOSupplier').textContent = po.supplier ? po.supplier.name : '-';
    document.getElementById('viewPOOrderDate').textContent = formatDate(po.order_date);
    document.getElementById('viewPOExpectedDate').textContent = po.expected_date ? formatDate(po.expected_date) : '-';
    document.getElementById('viewPOStatus').innerHTML = getStatusBadge(po.status);
    document.getElementById('viewPOTotal').textContent = formatCurrency(po.total_amount);
    if (parseFloat(po.tax_amount)) {
      document.getElementById('viewPOTotal').insertAdjacentHTML('beforeend',
        `<div class="small text-muted fw-normal">incl. ${formatCurrency(po.tax_amount)} tax (${parseFloat(po.tax_rate)}%)</div>`);
    }
    document.getElementById('viewPOCreator').textContent = po.creator ? po.creator.name : '-';
    document.getElementById('viewPOApprover').textContent = po.approver ? po.approver.name : '-';
    document.getElementById('viewPOAssignedApprover').textContent = po.assigned_approver ? po.assigned_approver.name : '-';
    document.getElementById('viewPOJobInput').value = po.job_name || '';

    // Notes
    if (po.notes) {
      document.getElementById('viewPONotes').textContent = po.notes;
      document.getElementById('viewPONotesSection').style.display = 'block';
    } else {
      document.getElementById('viewPONotesSection').style.display = 'none';
    }

    // Items — editable while draft or submitted (i.e. up to approval)
    const isEditable = ['draft', 'submitted'].includes(po.status);
    document.getElementById('viewPOItemsActionCol').style.display = isEditable ? '' : 'none';

    const itemsBody = document.getElementById('viewPOItems');
    const itemRows = po.items.map(item => {
      const remaining = item.quantity_ordered - item.quantity_received;
      const progress = item.quantity_ordered > 0
        ? Math.round((item.quantity_received / item.quantity_ordered) * 100)
        : 0;
      const rowEditable = isEditable && item.quantity_received === 0;

      const qtyCell = rowEditable
        ? `<input type="number" class="form-control form-control-sm text-end" id="editQty${item.id}" min="1"
                  value="${item.quantity_ordered}" style="width:80px; display:inline-block"
                  onchange="updateDraftLineItem(${po.id}, ${item.id})">
           ${item.product.pack_size > 1 ? `<br><small class="text-muted">packs of ${item.product.pack_size} ${item.product.purchase_uom || 'EA'}</small>` : ''}`
        : `${item.quantity_ordered}
           ${item.product.pack_size > 1 ? `<br><small class="text-muted">packs of ${item.product.pack_size} ${item.product.purchase_uom || 'EA'}</small>` : ''}`;

      const costCell = rowEditable
        ? `<input type="number" class="form-control form-control-sm text-end" id="editCost${item.id}" min="0" step="0.01"
                  value="${item.unit_cost}" style="width:100px; display:inline-block"
                  onchange="updateDraftLineItem(${po.id}, ${item.id})">
           ${item.product.pack_size > 1 ? `<br><small class="text-muted">/pack</small>` : ''}`
        : `${formatCurrency(item.unit_cost)}
           ${item.product.pack_size > 1 ? `<br><small class="text-muted">/pack</small>` : ''}`;

      const costCodeCell = rowEditable
        ? `<input type="text" class="form-control form-control-sm" id="editCostCode${item.id}"
                  value="${escapeHtml(item.cost_code || '')}" placeholder="Cost code" style="width:120px"
                  onchange="updateDraftLineItem(${po.id}, ${item.id})">`
        : (item.cost_code ? `<small class="text-muted">${escapeHtml(item.cost_code)}</small>` : '');

      return `
        <tr>
          <td>
            <strong>${escapeHtml(item.product.sku)}</strong><br>
            <small class="text-muted">${escapeHtml(item.product.description)}</small><br>
            ${costCodeCell}
          </td>
          <td class="text-end">${qtyCell}</td>
          <td class="text-end text-success">${item.quantity_received}</td>
          <td class="text-end ${remaining > 0 ? 'text-warning' : ''}">${remaining}</td>
          <td class="text-end">${costCell}</td>
          <td class="text-end">${formatCurrency(item.total_cost)}</td>
          <td>
            <div class="progress" style="height: 20px;">
              <div class="progress-bar ${progress === 100 ? 'bg-success' : 'bg-primary'}" style="width: ${progress}%">
                ${progress}%
              </div>
            </div>
          </td>
          ${isEditable ? `<td><button class="btn btn-sm btn-ghost-danger" onclick="removeDraftLineItem(${po.id}, ${item.id})" title="Remove"><i class="ti ti-trash"></i></button></td>` : '<td></td>'}
        </tr>
      `;
    });

    // Add-item row for editable POs
    if (isEditable) {
      itemRows.push(`
        <tr id="addLineItemRow">
          <td style="min-width:260px; position:relative;">
            <input type="text" class="form-control form-control-sm" id="newItemProductInput"
                   placeholder="Search by SKU or description…" autocomplete="off">
            <div id="newItemProductResults" class="list-group shadow-sm mt-1"
                 style="display:none; position:absolute; z-index:1050; width:100%; max-height:220px; overflow-y:auto;"></div>
            <input type="hidden" id="newItemProduct">
            <input type="text" class="form-control form-control-sm mt-1" id="newItemCostCode" placeholder="Cost code">
          </td>
          <td class="text-end" style="vertical-align:top; padding-top:8px;">
            <input type="number" class="form-control form-control-sm text-end" id="newItemQty" min="1" value="1" style="width:80px">
          </td>
          <td class="text-end text-muted align-middle">—</td>
          <td class="text-end text-muted align-middle">—</td>
          <td class="text-end" style="vertical-align:top; padding-top:8px;">
            <input type="number" class="form-control form-control-sm text-end" id="newItemCost" min="0" step="0.01" value="0.00" style="width:100px">
          </td>
          <td class="text-end text-muted align-middle">—</td>
          <td></td>
          <td style="vertical-align:top; padding-top:6px;">
            <button class="btn btn-sm btn-primary" onclick="addDraftLineItem(${po.id})">
              <i class="ti ti-plus me-1"></i>Add
            </button>
          </td>
        </tr>
      `);
    }

    itemsBody.innerHTML = itemRows.join('');

    if (isEditable) initDraftProductSearch();

    // Edit-details panel — populate but keep hidden until toggled
    togglePOEditPanel(false);
    if (isEditable) populatePOEditPanel(po);

    // Action buttons
    const actionsDiv = document.getElementById('poActionButtons');
    actionsDiv.innerHTML = '';

    const editDetailsBtn = isEditable
      ? `<button class="btn btn-outline-primary" onclick="togglePOEditPanel()">
           <i class="ti ti-edit me-1"></i>Edit Details
         </button>`
      : '';

    const tubeliteExportBtn = isTubelitePO(po)
      ? `<button class="btn btn-outline-secondary" onclick="exportEzEstimate(${po.id})">
           <i class="ti ti-file-spreadsheet me-1"></i>Export EZ Estimate
         </button>`
      : '';

    const pdfBtn = `<button class="btn btn-outline-secondary" onclick="exportPurchaseOrderPdf(${po.id})">
         <i class="ti ti-file-type-pdf me-1"></i>Download PDF
       </button>`;

    if (po.status === 'draft') {
      actionsDiv.innerHTML = `
        ${pdfBtn}
        ${tubeliteExportBtn}
        ${editDetailsBtn}
        <button class="btn btn-primary" onclick="submitPO(${po.id})">
          <i class="ti ti-send me-1"></i>Submit for Approval
        </button>
        <button class="btn btn-danger" onclick="deletePO(${po.id})">
          <i class="ti ti-trash me-1"></i>Delete
        </button>
      `;
    } else if (po.status === 'submitted') {
      actionsDiv.innerHTML = `
        ${pdfBtn}
        ${tubeliteExportBtn}
        ${editDetailsBtn}
        <button class="btn btn-success" onclick="approvePO(${po.id})">
          <i class="ti ti-check me-1"></i>Approve
        </button>
        <button class="btn btn-danger" onclick="cancelPO(${po.id})">
          <i class="ti ti-x me-1"></i>Cancel
        </button>
      `;
    } else if (po.status === 'approved' || po.status === 'partially_received') {
      actionsDiv.innerHTML = `
        ${pdfBtn}
        ${tubeliteExportBtn}
        <button class="btn btn-success" onclick="showReceiveModal(${po.id})">
          <i class="ti ti-package me-1"></i>Receive Materials
        </button>
        <button class="btn btn-danger" onclick="cancelPO(${po.id})">
          <i class="ti ti-x me-1"></i>Cancel
        </button>
      `;
    } else {
      actionsDiv.innerHTML = `${pdfBtn} ${tubeliteExportBtn}`;
    }

    safeShowModal('viewPOModal');
  } catch (error) {
    console.error('Error loading PO details:', error);
    showNotification('Error loading PO details', 'danger');
  }
}

// Submit PO — opens an in-app modal instead of a browser confirm(); if no
// approver is set yet, lets the user pick one right there before submitting.
function submitPO(poId) {
  const po = (currentPO && currentPO.id === poId) ? currentPO : null;
  document.getElementById('submitApprovalPoId').value = poId;

  const body = document.getElementById('submitApprovalBody');
  const hasApprover = po && po.approver_id;

  if (hasApprover) {
    const approverName = po.assigned_approver ? po.assigned_approver.name : 'the assigned approver';
    body.innerHTML = `
      <p>Submit this purchase order for approval to <strong>${escapeHtml(approverName)}</strong>?</p>
    `;
  } else {
    const options = (allApprovers || [])
      .map(u => `<option value="${u.id}">${escapeHtml(u.name)}</option>`)
      .join('');
    body.innerHTML = `
      <div class="alert alert-warning">No approver is set on this purchase order — no one will be notified unless you pick one now.</div>
      <label class="form-label">Approver</label>
      <select id="submitApprovalApproverSelect" class="form-select" data-sort>
        <option value="">No approver — submit anyway</option>
        ${options}
      </select>
    `;
  }

  safeShowModal('submitApprovalModal');
}

async function confirmSubmitPO() {
  const poId = parseInt(document.getElementById('submitApprovalPoId').value, 10);
  const approverSelect = document.getElementById('submitApprovalApproverSelect');

  try {
    if (approverSelect && approverSelect.value) {
      await authenticatedFetch(`/purchase-orders/${poId}`, {
        method: 'PUT',
        body: JSON.stringify({ approver_id: parseInt(approverSelect.value, 10) }),
      });
    }

    await authenticatedFetch(`/purchase-orders/${poId}/submit`, { method: 'POST' });
    showNotification('Purchase order submitted successfully', 'success');
    safeHideModal('submitApprovalModal');
    safeHideModal('viewPOModal');
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    console.error('Error submitting PO:', error);
    showNotification(error.message || 'Error submitting PO', 'danger');
  }
}

// Approve PO
async function approvePO(poId) {
  if (!confirm('Approve this purchase order?')) return;

  try {
    await authenticatedFetch(`/purchase-orders/${poId}/approve`, { method: 'POST' });
    showNotification('Purchase order approved successfully', 'success');
    safeHideModal('viewPOModal');
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    console.error('Error approving PO:', error);
    showNotification(error.message || 'Error approving PO', 'danger');
  }
}

// Cancel PO — opens a password-confirmation modal before the destructive call
function cancelPO(poId) {
  document.getElementById('cancelPOId').value = poId;
  document.getElementById('cancelPOPassword').value = '';
  safeShowModal('cancelPOModal');
}

async function confirmCancelPO() {
  const poId = document.getElementById('cancelPOId').value;
  const password = document.getElementById('cancelPOPassword').value;

  if (!password) {
    showNotification('Please enter your password to confirm', 'warning');
    return;
  }

  try {
    await authenticatedFetch(`/purchase-orders/${poId}/cancel`, {
      method: 'POST',
      body: JSON.stringify({ current_password: password }),
    });
    showNotification('Purchase order cancelled successfully', 'success');
    safeHideModal('cancelPOModal');
    safeHideModal('viewPOModal');
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    console.error('Error cancelling PO:', error);
    showNotification(error.message || 'Error cancelling PO', 'danger');
  }
}

// Delete PO
async function deletePO(poId) {
  if (!confirm('Delete this draft purchase order? This action cannot be undone.')) return;

  try {
    await authenticatedFetch(`/purchase-orders/${poId}`, { method: 'DELETE' });
    showNotification('Purchase order deleted successfully', 'success');
    safeHideModal('viewPOModal');
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    console.error('Error deleting PO:', error);
    showNotification(error.message || 'Error deleting PO', 'danger');
  }
}

// Initialise the live-search product picker in the draft add-item row
function initDraftProductSearch() {
  const input   = document.getElementById('newItemProductInput');
  const results = document.getElementById('newItemProductResults');
  if (!input) return;

  let searchTimeout = null;

  input.addEventListener('input', function () {
    const term = this.value.trim();
    // Clear any previous selection when the user starts typing again
    document.getElementById('newItemProduct').value = '';

    clearTimeout(searchTimeout);

    if (term.length < 2) {
      results.style.display = 'none';
      return;
    }

    searchTimeout = setTimeout(async () => {
      try {
        const response = await authenticatedFetch(`/products?search=${encodeURIComponent(term)}&is_active=1&per_page=15`);
        const products = Array.isArray(response) ? response : (response.data || []);

        if (products.length === 0) {
          results.innerHTML = '<div class="list-group-item text-muted small py-2">No products found</div>';
          results.style.display = 'block';
          return;
        }

        results.innerHTML = products.map(p => {
            const netCost = p.net_cost ?? p.unit_cost ?? 0;
            const packSize = p.pack_size || 1;
            const packUom  = p.purchase_uom || 'EA';
            const packLabel = packSize > 1
              ? `<span class="badge bg-blue-lt ms-1">pack of ${packSize} ${packUom}</span>`
              : '';
            return `
              <a href="#" class="list-group-item list-group-item-action py-2 px-3"
                 data-id="${p.id}"
                 data-sku="${escapeHtml(p.sku)}"
                 data-desc="${escapeHtml(p.description)}"
                 data-cost="${netCost}"
                 data-pack="${packSize}"
                 data-pack-uom="${escapeHtml(packUom)}"
                 data-cost-code="${escapeHtml(p.cost_code || '')}">
                <div class="d-flex justify-content-between align-items-center">
                  <div>
                    <strong class="small">${escapeHtml(p.sku)}</strong>
                    <span class="text-muted small"> — ${escapeHtml(p.description)}</span>
                    ${packLabel}
                  </div>
                  <span class="text-muted small ms-2">${formatCurrency(netCost)}${packSize > 1 ? '/pack' : ''}</span>
                </div>
              </a>
            `;
          }).join('');
        results.style.display = 'block';

        results.querySelectorAll('a').forEach(a => {
          a.addEventListener('click', function (e) {
            e.preventDefault();
            document.getElementById('newItemProduct').value = this.dataset.id;
            input.value = `${this.dataset.sku} — ${this.dataset.desc}`;
            document.getElementById('newItemCost').value = parseFloat(this.dataset.cost).toFixed(2);
            const newItemCostCodeInput = document.getElementById('newItemCostCode');
            if (newItemCostCodeInput && !newItemCostCodeInput.value) {
              newItemCostCodeInput.value = this.dataset.costCode || '';
            }
            results.style.display = 'none';

            // Show pack hint below qty input
            const packSize = parseInt(this.dataset.pack || 1);
            const packUom  = this.dataset.packUom || 'EA';
            let hint = document.getElementById('newItemPackHint');
            if (!hint) {
              hint = document.createElement('small');
              hint.id = 'newItemPackHint';
              hint.className = 'text-muted d-block mt-1';
              document.getElementById('newItemQty').parentNode.appendChild(hint);
            }
            hint.textContent = packSize > 1 ? `packs of ${packSize} ${packUom}` : '';
          });
        });
      } catch (err) {
        console.error('Product search error:', err);
      }
    }, 300);
  });

  // Close dropdown on outside click
  document.addEventListener('click', function (e) {
    if (!input.contains(e.target) && !results.contains(e.target)) {
      results.style.display = 'none';
    }
  });
}

// Add a line item to a draft PO
async function addDraftLineItem(poId) {
  const productId = document.getElementById('newItemProduct').value;
  const qty       = parseInt(document.getElementById('newItemQty').value, 10);
  const cost      = parseFloat(document.getElementById('newItemCost').value);
  const costCode  = document.getElementById('newItemCostCode').value || null;

  if (!productId) { showNotification('Please search and select a product', 'warning'); return; }
  if (!qty || qty < 1) { showNotification('Quantity must be at least 1', 'warning'); return; }
  if (isNaN(cost) || cost < 0) { showNotification('Invalid unit cost', 'warning'); return; }

  try {
    await authenticatedFetch(`/purchase-orders/${poId}/items`, {
      method: 'POST',
      body: JSON.stringify({ product_id: parseInt(productId, 10), quantity: qty, unit_cost: cost, cost_code: costCode }),
    });
    showNotification('Line item added', 'success');
    viewPODetails(poId);
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    showNotification(error.message || 'Error adding line item', 'danger');
  }
}

// Remove a line item from an editable PO
async function removeDraftLineItem(poId, itemId) {
  if (!confirm('Remove this line item?')) return;

  try {
    await authenticatedFetch(`/purchase-orders/${poId}/items/${itemId}`, { method: 'DELETE' });
    showNotification('Line item removed', 'success');
    viewPODetails(poId);
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    showNotification(error.message || 'Error removing line item', 'danger');
  }
}

// Update qty / unit cost of an existing line item (draft or submitted PO)
async function updateDraftLineItem(poId, itemId) {
  const qty = parseInt(document.getElementById(`editQty${itemId}`)?.value, 10);
  const cost = parseFloat(document.getElementById(`editCost${itemId}`)?.value);
  const costCode = document.getElementById(`editCostCode${itemId}`)?.value || null;

  if (!qty || qty < 1) { showNotification('Quantity must be at least 1', 'warning'); return; }
  if (isNaN(cost) || cost < 0) { showNotification('Invalid unit cost', 'warning'); return; }

  try {
    await authenticatedFetch(`/purchase-orders/${poId}/items/${itemId}`, {
      method: 'PATCH',
      body: JSON.stringify({ quantity: qty, unit_cost: cost, cost_code: costCode }),
    });
    showNotification('Line item updated', 'success');
    viewPODetails(poId);
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    showNotification(error.message || 'Error updating line item', 'danger');
  }
}

// ── Edit PO header / addresses / shipping (draft or submitted) ──────────────
function togglePOEditPanel(show) {
  const panel = document.getElementById('viewPOEditPanel');
  if (!panel) return;
  const visible = show === undefined ? panel.style.display === 'none' : show;
  panel.style.display = visible ? 'block' : 'none';
}

function populatePOEditPanel(po) {
  const supplierSel = document.getElementById('editPOSupplier');
  supplierSel.innerHTML = (allSuppliers || [])
    .map(s => `<option value="${s.id}" ${s.id === po.supplier_id ? 'selected' : ''}>${escapeHtml(s.name)}</option>`)
    .join('');

  const locSel = document.getElementById('editPOShipToLocation');
  locSel.innerHTML = '<option value="">Primary company location</option>' + (allCompanyLocations || [])
    .map(l => `<option value="${l.id}" ${l.id === po.ship_to_location_id ? 'selected' : ''}>${escapeHtml(l.name)}${l.is_primary ? ' (primary)' : ''}</option>`)
    .join('');

  const approverSel = document.getElementById('editPOApprover');
  approverSel.innerHTML = '<option value="">Not set</option>' + (allApprovers || [])
    .map(u => `<option value="${u.id}" ${u.id === po.approver_id ? 'selected' : ''}>${escapeHtml(u.name)}</option>`)
    .join('');

  document.getElementById('editPOOrderDate').value = po.order_date ? po.order_date.split('T')[0] : '';
  document.getElementById('editPOExpectedDate').value = po.expected_date ? po.expected_date.split('T')[0] : '';
  document.getElementById('editPOShipTo').value = po.ship_to || '';
  document.getElementById('editPOContactName').value = po.contact_name || '';
  document.getElementById('editPOContactEmail').value = po.contact_email || '';
  document.getElementById('editPOContactPhone').value = po.contact_phone || '';
  document.getElementById('editPONotes').value = po.notes || '';
}

async function savePODetails() {
  if (!currentPO) return;
  const payload = {
    supplier_id: parseInt(document.getElementById('editPOSupplier').value, 10),
    order_date: document.getElementById('editPOOrderDate').value,
    expected_date: document.getElementById('editPOExpectedDate').value || null,
    ship_to_location_id: parseInt(document.getElementById('editPOShipToLocation').value, 10) || null,
    ship_to: document.getElementById('editPOShipTo').value || null,
    approver_id: parseInt(document.getElementById('editPOApprover').value, 10) || null,
    contact_name: document.getElementById('editPOContactName').value || null,
    contact_email: document.getElementById('editPOContactEmail').value || null,
    contact_phone: document.getElementById('editPOContactPhone').value || null,
    notes: document.getElementById('editPONotes').value || null,
  };

  try {
    await authenticatedFetch(`/purchase-orders/${currentPO.id}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    });
    showNotification('Purchase order details saved', 'success');
    viewPODetails(currentPO.id);
    loadPurchaseOrders();
  } catch (error) {
    showNotification(error.message || 'Error saving details', 'danger');
  }
}

// Update the free-text job reference — allowed at any PO status, including after approval
async function savePOJob() {
  if (!currentPO) return;
  const jobName = document.getElementById('viewPOJobInput').value || null;

  try {
    await authenticatedFetch(`/purchase-orders/${currentPO.id}/job`, {
      method: 'PATCH',
      body: JSON.stringify({ job_name: jobName }),
    });
    currentPO.job_name = jobName;
    showNotification('Job updated', 'success');
    loadPurchaseOrders();
  } catch (error) {
    showNotification(error.message || 'Error updating job', 'danger');
  }
}

// Show receive modal
async function showReceiveModal(poId) {
  // Show loading notification
  const loadingToast = showNotification('Loading purchase order...', 'info', false);

  try {
    const po = await authenticatedFetch(`/purchase-orders/${poId}`);

    // Dismiss loading notification
    if (loadingToast && loadingToast.hide) loadingToast.hide();

    document.getElementById('receivePOId').value = po.id;
    document.getElementById('receiveDate').value = new Date().toISOString().split('T')[0];
    document.getElementById('receiveNotes').value = '';

    const tbody = document.getElementById('receiveItemsTable');
    tbody.innerHTML = po.items
      .filter(item => item.quantity_received < item.quantity_ordered)
      .map(item => {
        const remaining = item.quantity_ordered - item.quantity_received;
        return `
          <tr>
            <td>
              <input type="checkbox" class="form-check-input receive-item-check" data-item-id="${item.id}" checked>
            </td>
            <td>
              <strong>${escapeHtml(item.product.sku)}</strong><br>
              <small class="text-muted">${escapeHtml(item.product.description)}</small>
            </td>
            <td class="text-end">${remaining}</td>
            <td>
              <input type="number" class="form-control form-control-sm" id="receiveQty${item.id}"
                     min="1" max="${remaining}" value="${remaining}" style="width: 100px;">
            </td>
            <td>
              <input type="text" class="form-control form-control-sm" id="receiveLocation${item.id}"
                     value="${item.destination_location || ''}" placeholder="Location" style="width: 150px;">
            </td>
          </tr>
        `;
      }).join('');

    // Hide view modal if open
    safeHideModal('viewPOModal');

    safeShowModal('receiveModal');
  } catch (error) {
    // Dismiss loading notification
    if (loadingToast && loadingToast.hide) loadingToast.hide();

    console.error('Error loading receive modal:', error);
    showNotification('Error loading receive modal', 'danger');
  }
}

// Toggle all receive items
function toggleAllReceiveItems(checkbox) {
  document.querySelectorAll('.receive-item-check').forEach(cb => {
    cb.checked = checkbox.checked;
  });
}

// Submit receive
async function submitReceive() {
  try {
    const poId = document.getElementById('receivePOId').value;
    const receiveDate = document.getElementById('receiveDate').value;
    const notes = document.getElementById('receiveNotes').value;

    const items = [];
    document.querySelectorAll('.receive-item-check:checked').forEach(checkbox => {
      const itemId = checkbox.getAttribute('data-item-id');
      const quantity = document.getElementById(`receiveQty${itemId}`).value;
      const location = document.getElementById(`receiveLocation${itemId}`).value;

      if (quantity && parseInt(quantity) > 0) {
        items.push({
          item_id: parseInt(itemId),
          quantity: parseInt(quantity),
          location: location || null,
          notes: notes,
        });
      }
    });

    if (items.length === 0) {
      showNotification('Please select at least one item to receive', 'warning');
      return;
    }

    await authenticatedFetch(`/purchase-orders/${poId}/receive`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        received_date: receiveDate,
        items: items,
      }),
    });

    showNotification('Materials received successfully', 'success');
    safeHideModal('receiveModal');
    loadPurchaseOrders();
    loadStatistics();
  } catch (error) {
    console.error('Error receiving materials:', error);
    showNotification(error.message || 'Error receiving materials', 'danger');
  }
}

// Clear filters
function syncFilterUi(count) {
  const status = document.getElementById('filterStatus').value;
  const supplier = document.getElementById('filterSupplier').value;
  const search = document.getElementById('filterSearch').value.trim();
  document.querySelectorAll('#poStatusTabs [data-status]').forEach(b => b.classList.toggle('active', b.dataset.status === status));
  document.getElementById('clearFiltersBtn').style.display = (status || supplier || search) ? '' : 'none';
  document.getElementById('poResultCount').textContent = `${count} order${count === 1 ? '' : 's'}`;
  const q = new URLSearchParams();
  if (status) q.set('status', status);
  if (supplier) q.set('supplier', supplier);
  if (search) q.set('q', search);
  history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
}

document.getElementById('poStatusTabs').addEventListener('click', e => {
  const btn = e.target.closest('[data-status]');
  if (!btn) return;
  document.getElementById('filterStatus').value = btn.dataset.status;
  loadPurchaseOrders();
});

function clearFilters() {
  document.getElementById('filterStatus').value = '';
  document.getElementById('filterSupplier').value = '';
  document.getElementById('filterSearch').value = '';
  loadPurchaseOrders();
}

// Debounce search
function debounceSearch() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    loadPurchaseOrders();
  }, 500);
}

// Helper functions
function getStatusBadge(status) {
  const badges = {
    'draft': '<span class="badge text-bg-secondary">Draft</span>',
    'submitted': '<span class="badge text-bg-info">Submitted</span>',
    'approved': '<span class="badge text-bg-primary">Approved</span>',
    'partially_received': '<span class="badge text-bg-warning">Partially Received</span>',
    'received': '<span class="badge text-bg-success">Received</span>',
    'cancelled': '<span class="badge text-bg-danger">Cancelled</span>',
  };
  return badges[status] || status;
}

function calculatePOProgress(po) {
  const totalOrdered = po.items ? po.items.reduce((sum, item) => sum + item.quantity_ordered, 0) : 0;
  const totalReceived = po.items ? po.items.reduce((sum, item) => sum + item.quantity_received, 0) : 0;

  const percentage = totalOrdered > 0 ? Math.round((totalReceived / totalOrdered) * 100) : 0;
  let color = 'text-bg-secondary';

  if (percentage > 0 && percentage < 100) color = 'bg-warning';
  else if (percentage === 100) color = 'bg-success';

  return { percentage, color };
}

function formatCurrency(value) {
  // Use the global formatPrice function which handles permission-based masking
  if (typeof formatPrice === 'function') {
    return formatPrice(value);
  }
  // Fallback if formatPrice not available
  return '$' + parseFloat(value).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
}

function formatDate(dateString) {
  if (!dateString) return '-';
  return new Date(dateString).toLocaleDateString();
}

function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

function isTubelitePO(po) {
  return (po.supplier?.name || '').toLowerCase().includes('tubelite');
}

async function exportPurchaseOrderPdf(poId) {
  try {
    showNotification('Generating purchase order PDF...', 'info');
    const response = await apiCall(`/purchase-orders/${poId}/pdf`);
    if (!response.ok) {
      const err = await response.json().catch(() => ({}));
      showNotification(err.message || 'PDF export failed', 'danger');
      return;
    }
    const blob = await response.blob();
    const disposition = response.headers.get('Content-Disposition') || '';
    const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
    const filename = match ? match[1].replace(/['"]/g, '') : `PO_${poId}.pdf`;
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  } catch (err) {
    console.error('PO PDF export error:', err);
    showNotification('Failed to export purchase order PDF', 'danger');
  }
}

async function exportEzEstimate(poId) {
  try {
    showNotification('Generating EZ Estimate export...', 'info');
    const response = await apiCall(`/purchase-orders/${poId}/ez-estimate-export`);
    if (!response.ok) {
      const err = await response.json().catch(() => ({}));
      showNotification(err.message || 'Export failed', 'danger');
      return;
    }
    const blob = await response.blob();
    const contentDisposition = response.headers.get('Content-Disposition') || '';
    const filenameMatch = contentDisposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
    const filename = filenameMatch ? filenameMatch[1].replace(/['"]/g, '') : `EZ_Estimate_${poId}.xlsx`;
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  } catch (err) {
    console.error('EZ Estimate export error:', err);
    showNotification('Failed to export EZ Estimate', 'danger');
  }
}
</script>
</div>
@endsection
