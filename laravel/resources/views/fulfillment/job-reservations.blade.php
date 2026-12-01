@extends('layouts.app')

@section('title', 'Job Reservations - ForgeDesk')

@section('styles')
.card.bg-light { background: var(--tblr-bg-surface-secondary) !important; }
th.sortable { cursor: pointer; user-select: none; white-space: nowrap; }
th.sortable:hover { color: var(--tblr-primary); }
.sort-icon { opacity: 0.4; font-size: 0.8rem; }
th.sortable.sort-active .sort-icon { opacity: 1; }
@endsection

@section('content')
    <div class="page-wrapper">
      <div class="page-header d-print-none">
        <div class="container-xl">
          <div class="row g-2 align-items-center">
            <div class="col">
              <div class="page-pretitle">Fulfillment</div>
              <h1 class="page-title">Job Reservations</h1>
            </div>
            <div class="col-auto ms-auto">
              <div class="btn-list">
                <button type="button" class="btn btn-secondary" onclick="openManualReservationModal()" data-permission="orders.create">
                  <i class="ti ti-edit me-1"></i>
                  Manual Reservation
                </button>
                <a href="/fulfillment/material-check" class="btn btn-primary" data-permission="jobs.view">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 5l0 14" /><path d="M5 12l14 0" /></svg>
                  New Material Check
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>

      <main id="content" class="page-body">
        <div class="container-xl">
          <!-- Status Filter Cards -->
          <div class="row row-deck row-cards mb-3">
            <div class="col-md-6 col-lg-2">
              <div class="card card-link" onclick="filterByStatus('')">
                <div class="card-body">
                  <div class="subheader">Total Reservations</div>
                  <div class="h2 mb-0" id="statTotal">0</div>
                </div>
              </div>
            </div>
            <div class="col-md-6 col-lg-2">
              <div class="card card-link" onclick="filterByStatus('draft')">
                <div class="card-body">
                  <div class="subheader">Requested</div>
                  <div class="h2 mb-0 text-secondary" id="statDraft">0</div>
                </div>
              </div>
            </div>
            <div class="col-md-6 col-lg-2">
              <div class="card card-link" onclick="filterByStatus('active')">
                <div class="card-body">
                  <div class="subheader">Active</div>
                  <div class="h2 mb-0 text-primary" id="statActive">0</div>
                </div>
              </div>
            </div>
            <div class="col-md-6 col-lg-2">
              <div class="card card-link" onclick="filterByStatus('in_progress')">
                <div class="card-body">
                  <div class="subheader">In Progress</div>
                  <div class="h2 mb-0 text-info" id="statInProgress">0</div>
                </div>
              </div>
            </div>
            <div class="col-md-6 col-lg-2">
              <div class="card card-link" onclick="filterByStatus('fulfilled')">
                <div class="card-body">
                  <div class="subheader">Fulfilled</div>
                  <div class="h2 mb-0 text-success" id="statFulfilled">0</div>
                </div>
              </div>
            </div>
          </div>

          <!-- Reservations List -->
          <div class="row">
            <div class="col-12">
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Job Reservations</h3>
                  <div class="col-auto ms-auto">
                    <div class="d-flex gap-2">
                      <input type="text" class="form-control form-control-sm" id="searchInput" placeholder="Search..." onkeyup="filterReservations()">
                      <select class="form-select form-select-sm" id="statusFilter" onchange="filterReservations()">
                        <option value="">All Status</option>
                        <option value="draft">Requested (Draft)</option>
                        <option value="active">Active</option>
                        <option value="in_progress">In Progress</option>
                        <option value="fulfilled">Fulfilled</option>
                        <option value="on_hold">On Hold</option>
                        <option value="cancelled">Cancelled</option>
                      </select>
                    </div>
                  </div>
                </div>
                <div class="table-responsive">
                  <table class="table table-vcenter card-table">
                    <thead>
                      <tr>
                        <th class="sortable" onclick="sortBy('job_number')">Job # <i class="ti ti-selector sort-icon" id="sortIcon-job_number"></i></th>
                        <th class="sortable" onclick="sortBy('job_name')">Job Name <i class="ti ti-selector sort-icon" id="sortIcon-job_name"></i></th>
                        <th class="sortable" onclick="sortBy('release_number')">Release <i class="ti ti-selector sort-icon" id="sortIcon-release_number"></i></th>
                        <th class="sortable" onclick="sortBy('status')">Status <i class="ti ti-selector sort-icon" id="sortIcon-status"></i></th>
                        <th class="sortable" onclick="sortBy('requested_by')">Requested By <i class="ti ti-selector sort-icon" id="sortIcon-requested_by"></i></th>
                        <th class="sortable" onclick="sortBy('needed_by')">Needed By <i class="ti ti-selector sort-icon" id="sortIcon-needed_by"></i></th>
                        <th class="sortable" onclick="sortBy('items_count')">Items <i class="ti ti-selector sort-icon" id="sortIcon-items_count"></i></th>
                        <th class="sortable" onclick="sortBy('total_committed')">Committed <i class="ti ti-selector sort-icon" id="sortIcon-total_committed"></i></th>
                        <th class="sortable" onclick="sortBy('total_consumed')">Consumed <i class="ti ti-selector sort-icon" id="sortIcon-total_consumed"></i></th>
                        <th class="sortable" onclick="sortBy('created_at')">Created <i class="ti ti-selector sort-icon" id="sortIcon-created_at"></i></th>
                        <th class="w-1"></th>
                      </tr>
                    </thead>
                    <tbody id="reservationsTableBody">
                      <tr>
                        <td colspan="11" class="text-center text-muted">Loading...</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      </main>
    </div>

    <!-- Reservation Detail Modal -->
    <div class="modal modal-blur fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="detailModalTitle">Reservation Details</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" id="detailModalBody">
            <!-- Content loaded dynamically -->
          </div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
            <div id="detailModalActions"></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Status Change Modal -->
    <div class="modal modal-blur fade" id="statusModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Change Status</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="statusChangeReservationId">
            <div class="mb-3">
              <label class="form-label">New Status</label>
              <select class="form-select" id="newStatus">
                <option value="active">Active</option>
                <option value="in_progress">In Progress</option>
                <option value="fulfilled">Fulfilled</option>
                <option value="on_hold">On Hold</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>
            <div id="statusWarnings" class="alert alert-warning" style="display: none;"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="confirmStatusChange()">Change Status</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Complete Job Modal -->
    <div class="modal modal-blur fade" id="completeModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Complete Job</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="completeReservationId">
            <div class="alert alert-info">
              Enter the actual consumed quantities for each item. Items will be deducted from inventory.
            </div>
            <div class="table-responsive">
              <table class="table table-sm">
                <thead>
                  <tr>
                    <th>Part #</th>
                    <th>Finish</th>
                    <th>Committed</th>
                    <th>Already Consumed</th>
                    <th>Actual Consumed</th>
                    <th>To Release</th>
                  </tr>
                </thead>
                <tbody id="completeItemsTable">
                </tbody>
              </table>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" onclick="confirmComplete()">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 12l5 5l10 -10" /></svg>
              Complete Job
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Edit Reservation Modal -->
    <div class="modal modal-blur fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="editModalTitle">Edit Reservation</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="editReservationId">

            <!-- Reservation Header -->
            <div class="card mb-3">
              <div class="card-header">
                <h3 class="card-title">Reservation Information</h3>
              </div>
              <div class="card-body">
                <div class="row">
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Job Number <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" id="editJobNumber" readonly>
                      <small class="form-text">Job number cannot be changed</small>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Release Number <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" id="editReleaseNumber" readonly>
                      <small class="form-text">Release number cannot be changed</small>
                    </div>
                  </div>
                </div>
                <div class="row">
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Job Name</label>
                      <input type="text" class="form-control" id="editJobName" placeholder="Enter job name">
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Requested By</label>
                      <select class="form-select" id="editRequestedBy" data-sort></select>
                    </div>
                  </div>
                </div>
                <div class="row">
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Needed By</label>
                      <input type="date" class="form-control" id="editNeededBy">
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Status</label>
                      <input type="text" class="form-control" id="editStatus" readonly>
                      <small class="form-text">Use "Change Status" button to modify status</small>
                    </div>
                  </div>
                </div>
                                <div class="mb-3">
                  <label class="form-check">
                    <input type="checkbox" class="form-check-input" id="editNotifySpecial">
                    <span class="form-check-label">Notify people when all special-order items are received</span>
                  </label>
                  <div id="editNotifyUsersWrap" class="mt-2 d-none">
                    <label class="form-label">Who to notify</label>
                    <select class="form-select" id="editNotifyUsers" multiple size="5" data-sort></select>
                    <small class="form-text text-muted">Hold Ctrl/Cmd to pick several. They get an email (if they have an address on file) and an in-app notice once, when every special-order line is in stock.</small>
                    <div class="small text-success mt-1 d-none" id="editNotifySentNote"></div>
                  </div>
                </div>
<div class="mb-3">
                  <label class="form-label">Notes</label>
                  <textarea class="form-control" id="editNotes" rows="3" placeholder="Add any notes..."></textarea>
                </div>
              </div>
            </div>

            <!-- Line Items -->
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Line Items</h3>
                <div class="card-actions">
                  <button type="button" class="btn btn-sm btn-primary" onclick="showAddItemForm()" id="addItemBtn">
                    <i class="ti ti-plus me-1"></i>Add Item
                  </button>
                </div>
              </div>
              <div class="card-body">
                <div id="addItemForm" class="mb-3" style="display: none;">
                  <div class="card bg-light">
                    <div class="card-body">
                      <h4 class="card-title">Add New Item</h4>
                      <div class="row">
                        <div class="col-md-6">
                          <div class="mb-3">
                            <label class="form-label">Product (search SKU, part #, finish or description)</label>
                            <input type="text" class="form-control" id="newItemSKU" placeholder="Type to search..." autocomplete="off">
                            <input type="hidden" id="newItemProductId">
                          </div>
                          <div id="newItemResults" class="list-group mb-3" style="max-height: 200px; overflow-y: auto; display: none;"></div>
                          <div id="newItemSelected" style="display: none;" class="alert alert-success mb-3"><strong>Selected:</strong> <span id="newItemInfo"></span></div>
                        </div>
                        <div class="col-md-2">
                          <div class="mb-3">
                            <label class="form-label">Unit</label>
                            <select class="form-select" id="newItemUnit" disabled><option value="each">Each</option></select>
                          </div>
                        </div>
                        <div class="col-md-2">
                          <div class="mb-3">
                            <label class="form-label">Requested Qty</label>
                            <input type="number" class="form-control" id="newItemRequestedQty" min="0.1" step="0.1" value="1">
                          </div>
                        </div>
                        <div class="col-md-2">
                          <div class="mb-3">
                            <label class="form-label">Committed Qty</label>
                            <input type="number" class="form-control" id="newItemCommittedQty" min="0" step="0.1" value="0">
                          </div>
                        </div>
                      </div>
                      <div class="d-flex gap-2">
                        <button type="button" class="btn btn-success" onclick="addNewItem()">
                          <i class="ti ti-check me-1"></i>Add Item
                        </button>
                        <button type="button" class="btn" onclick="hideAddItemForm()">Cancel</button>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="table-responsive">
                  <table class="table table-sm table-hover">
                    <thead>
                      <tr>
                        <th>SKU</th>
                        <th>Part #</th>
                        <th>Finish</th>
                        <th>Description</th>
                        <th class="text-end">Requested</th>
                        <th class="text-end">Committed</th>
                        <th class="text-end">Consumed</th>
                        <th class="text-end">On Hand</th>
                        <th class="text-center">Actions</th>
                      </tr>
                    </thead>
                    <tbody id="editItemsBody">
                      <!-- Items loaded dynamically -->
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="saveReservation()">
              <i class="ti ti-device-floppy me-1"></i>Save Changes
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Replace Item Modal -->
    <div class="modal modal-blur fade" id="replaceItemModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Replace Item</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="replaceItemIndex">
            <div class="alert alert-info">
              <strong>Replacing:</strong> <span id="replaceOldProduct"></span>
            </div>
            <div class="mb-3">
              <label class="form-label">Search for Replacement Product (by SKU, Part #, or Description)</label>
              <input type="text" class="form-control" id="replaceProductSearch" placeholder="Type to search...">
              <input type="hidden" id="replaceNewProductId">
            </div>
            <div id="replaceSearchResults" class="list-group mb-3" style="max-height: 300px; overflow-y: auto; display: none;">
              <!-- Search results populated here -->
            </div>
            <div id="replaceSelectedProduct" style="display: none;">
              <div class="card bg-light">
                <div class="card-body">
                  <h4 class="card-title">Selected Replacement</h4>
                  <div id="replaceProductDetails"></div>
                </div>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label">Reason for Replacement (Optional)</label>
              <textarea class="form-control" id="replaceReason" rows="2" placeholder="e.g., Finish color change requested"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="confirmReplaceItem()">
              <i class="ti ti-replace me-1"></i>Replace Item
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Create Manual Reservation Modal -->
    <div class="modal modal-blur fade" id="manualReservationModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Create Manual Reservation</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <!-- Job Information -->
            <div class="card mb-3">
              <div class="card-header">
                <h3 class="card-title">Job Information</h3>
              </div>
              <div class="card-body">
                <div class="row">
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Job Number <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" id="manualJobNumber" required>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Release Number</label>
                      <input type="number" class="form-control" id="manualReleaseNumber" min="1" placeholder="Auto-assigned">
                      <small class="text-muted" id="manualReleaseNumberHint"></small>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Needed By</label>
                      <input type="date" class="form-control" id="manualNeededBy">
                    </div>
                  </div>
                </div>
                <div class="row">
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Job Name <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" id="manualJobName" required>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Requested By <span class="text-danger">*</span></label>
                      <select class="form-select" id="manualRequestedBy" required data-sort></select>
                    </div>
                  </div>
                </div>
                                <div class="mb-3">
                  <label class="form-check">
                    <input type="checkbox" class="form-check-input" id="manualNotifySpecial">
                    <span class="form-check-label">Notify people when all special-order items are received</span>
                  </label>
                  <div id="manualNotifyUsersWrap" class="mt-2 d-none">
                    <label class="form-label">Who to notify</label>
                    <select class="form-select" id="manualNotifyUsers" multiple size="5" data-sort></select>
                    <small class="form-text text-muted">Hold Ctrl/Cmd to pick several. They get an email (if they have an address on file) and an in-app notice once, when every special-order line is in stock.</small>
                    <div class="small text-success mt-1 d-none" id="manualNotifySentNote"></div>
                  </div>
                </div>
<div class="mb-3">
                  <label class="form-label">Notes</label>
                  <textarea class="form-control" id="manualNotes" rows="2"></textarea>
                </div>
              </div>
            </div>

            <!-- Line Items -->
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Line Items</h3>
                <div class="card-actions">
                  <button type="button" class="btn btn-sm btn-primary" onclick="showManualAddItemForm()" id="manualAddItemBtn">
                    <i class="ti ti-plus me-1"></i>Add Item
                  </button>
                </div>
              </div>
              <div class="card-body">
                <div id="manualAddItemForm" class="mb-3" style="display: none;">
                  <div class="card bg-light">
                    <div class="card-body">
                      <h4 class="card-title">Add Item</h4>
                      <div class="row">
                        <div class="col-md-6">
                          <div class="mb-3">
                            <label class="form-label">Product (Search by SKU, Part #, Finish or Description)</label>
                            <input type="text" class="form-control" id="manualItemSearch" placeholder="Type to search...">
                            <input type="hidden" id="manualItemProductId">
                          </div>
                          <div id="manualSearchResults" class="list-group mb-3" style="max-height: 200px; overflow-y: auto; display: none;">
                            <!-- Search results -->
                          </div>
                          <div id="manualSelectedProduct" style="display: none;" class="alert alert-success mb-3">
                            <strong>Selected:</strong> <span id="manualProductInfo"></span>
                          </div>
                        </div>
                        <div class="col-md-2">
                          <div class="mb-3">
                            <label class="form-label">Unit</label>
                            <select class="form-select" id="manualItemUnit" disabled><option value="each">Each</option></select>
                          </div>
                        </div>
                        <div class="col-md-2">
                          <div class="mb-3">
                            <label class="form-label">Requested Qty</label>
                            <input type="number" class="form-control" id="manualItemRequestedQty" min="0.1" step="0.1" value="1">
                          </div>
                        </div>
                        <div class="col-md-2">
                          <div class="mb-3">
                            <label class="form-label">Committed Qty</label>
                            <input type="number" class="form-control" id="manualItemCommittedQty" min="0" step="0.1" value="0">
                            <small class="form-text">Leave 0 for auto</small>
                          </div>
                        </div>
                      </div>
                      <div class="d-flex gap-2">
                        <button type="button" class="btn btn-success" onclick="addManualItem()">
                          <i class="ti ti-check me-1"></i>Add Item
                        </button>
                        <button type="button" class="btn" onclick="hideManualAddItemForm()">Cancel</button>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="table-responsive">
                  <table class="table table-sm table-hover">
                    <thead>
                      <tr>
                        <th>SKU</th>
                        <th>Part #</th>
                        <th>Finish</th>
                        <th>Description</th>
                        <th class="text-end">Requested</th>
                        <th class="text-end">Committed</th>
                        <th class="text-end">Available</th>
                        <th class="text-center">Actions</th>
                      </tr>
                    </thead>
                    <tbody id="manualItemsBody">
                      <tr>
                        <td colspan="8" class="text-center text-muted">No items added yet. Click "Add Item" to begin.</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="createManualReservation()">
              <i class="ti ti-device-floppy me-1"></i>Create Reservation
            </button>
          </div>
        </div>
      </div>
    </div>

    <script>
        let reservations = [];
        let filteredReservations = [];
        let completeItems = [];
        let editingReservation = null;
        let editingItems = [];
        let sortColumn = 'created_at';
        let sortDirection = 'desc';

        // Format a quantity to 1 decimal, dropping trailing .0 for whole numbers
        function fmtQty(n) {
            const v = parseFloat(n) || 0;
            return Number.isInteger(v) ? v.toString() : v.toFixed(1).replace(/\.0$/, '');
        }

        // Build bin packing breakdown HTML for a reservation item
        function buildBinPackingHtml(item) {
            const bins = item.bin_locations;
            if (!bins || bins.length === 0) return '';

            let remaining = parseFloat(item.committed_qty);
            const rows = bins.map(bin => {
                if (remaining <= 0) return null;
                const avail = parseFloat(bin.quantity_available);
                const pull = Math.min(remaining, avail > 0 ? avail : 0);
                remaining = Math.round((remaining - pull) * 10) / 10;
                const rowClass = pull > 0 ? '' : 'text-muted';
                const primaryBadge = bin.is_primary ? '<span class="badge bg-blue-lt ms-1" style="font-size:0.65rem">primary</span>' : '';
                return `<div class="d-flex justify-content-between align-items-center py-0 ${rowClass}" style="font-size:0.8rem">
                    <span><i class="ti ti-package me-1 text-muted"></i>${bin.bin}${primaryBadge}</span>
                    <span class="ms-3 font-monospace">${fmtQty(pull)} <span class="text-muted">/ ${fmtQty(bin.quantity_available)} avail</span></span>
                </div>`;
            }).filter(Boolean);

            if (remaining > 0) {
                rows.push(`<div class="d-flex justify-content-between py-0 text-danger" style="font-size:0.8rem">
                    <span><i class="ti ti-alert-triangle me-1"></i>Shortfall</span>
                    <span class="font-monospace">${fmtQty(remaining)}</span>
                </div>`);
            }

            return `<div class="border rounded p-1 bg-light" style="min-width:200px">${rows.join('')}</div>`;
        }

        function toggleBins(btn) {
            const breakdown = btn.closest('div').parentElement.querySelector('.bin-breakdown');
            if (!breakdown) return;
            const shown = breakdown.style.display !== 'none';
            breakdown.style.display = shown ? 'none' : 'block';
            btn.querySelector('i').className = shown ? 'ti ti-stack-2' : 'ti ti-stack-2-filled';
        }

        // Helper function to close modal
        function closeModal(modalId) {
            const modalElement = document.getElementById(modalId);
            modalElement.classList.remove('show');
            modalElement.style.display = 'none';
            modalElement.setAttribute('aria-hidden', 'true');
            modalElement.removeAttribute('aria-modal');
            document.body.classList.remove('modal-open');

            // Remove backdrop
            const backdrop = document.querySelector(`.modal-backdrop[data-modal-id="${modalId}"]`);
            if (backdrop) {
                backdrop.remove();
            }
        }

        // Load reservations on page load
        document.addEventListener('DOMContentLoaded', function() {
            window.sessionReady.then(function() {
                if (!hasPermission('reservations.dashboard.view')) {
                    document.getElementById('content').innerHTML = `
                        <div class="container-xl py-6 text-center">
                            <p class="empty-title h3">Access restricted</p>
                            <p class="empty-subtitle text-muted">You don't have permission to view the Job Reservations dashboard.</p>
                            <a href="/" class="btn btn-primary mt-3">Return to Dashboard</a>
                        </div>`;
                    return;
                }
                updateSortIcons();
                loadReservations();
            });

            // Add close button handlers for all modals
            document.querySelectorAll('[data-bs-dismiss="modal"]').forEach(button => {
                button.addEventListener('click', function(e) {
                    const modal = this.closest('.modal');
                    if (modal) {
                        closeModal(modal.id);
                    }
                });
            });
        });

        async function loadReservations() {
            try {
                const response = await fetch('/api/v1/job-reservations', {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    reservations = data.reservations;
                    filteredReservations = [...reservations];
                    applySort();
                    displayReservations();
                    updateStats();
                    updateSortIcons();
                } else {
                    const error = await response.json();
                    console.error('Error loading reservations:', error);
                    document.getElementById('reservationsTableBody').innerHTML = '<tr><td colspan="11" class="text-center text-danger">Error loading reservations</td></tr>';
                }
            } catch (error) {
                console.error('Error loading reservations:', error);
                document.getElementById('reservationsTableBody').innerHTML = '<tr><td colspan="11" class="text-center text-danger">Error loading reservations</td></tr>';
            }
        }

        function displayReservations() {
            const tbody = document.getElementById('reservationsTableBody');

            if (filteredReservations.length === 0) {
                tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted">No reservations found</td></tr>';
                return;
            }

            tbody.innerHTML = filteredReservations.map(res => {
                const statusBadge = getStatusBadge(res.status);
                const rowClass = res.status === 'fulfilled' ? 'table-success' : res.status === 'cancelled' ? 'table-secondary' : '';

                return `
                    <tr class="${rowClass}">
                        <td><strong>${escapeHtml(res.job_number)}</strong></td>
                        <td>${escapeHtml(res.job_name)}</td>
                        <td>${escapeHtml(res.release_number)}</td>
                        <td>${statusBadge}</td>
                        <td>${escapeHtml(res.requested_by)}</td>
                        <td>${res.needed_by || '-'}</td>
                        <td>${res.items_count}</td>
                        <td>${fmtQty(res.total_committed)}</td>
                        <td>${fmtQty(res.total_consumed)}</td>
                        <td><small class="text-muted">${new Date(res.created_at).toLocaleDateString()}</small></td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <button class="btn btn-sm btn-primary" onclick="viewDetails(${res.id})" title="View Details">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-sm"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0" /><path d="M21 12c-2.4 4 -5.4 6 -9 6c-3.6 0 -6.6 -2 -9 -6c2.4 -4 5.4 -6 9 -6c3.6 0 6.6 2 9 6" /></svg>
                                </button>
                                ${res.status === 'draft' && hasPermission('jobs.manage-reservations') ? `
                                    <button class="btn btn-sm btn-warning" onclick="activateDraftReservation(${res.id})" title="Activate Reservation">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-sm"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 3l9 18h-18z" /></svg>
                                    </button>
                                ` : ''}
                                ${['active', 'in_progress', 'on_hold'].includes(res.status) && hasPermission('jobs.manage-reservations') ? `
                                    <button class="btn btn-sm btn-success" onclick="showCompleteModal(${res.id})" title="Complete Job">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-sm"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 12l5 5l10 -10" /></svg>
                                    </button>
                                ` : ''}
                                ${res.status !== 'draft' && res.status !== 'fulfilled' && res.status !== 'cancelled' && hasPermission('jobs.manage-reservations') ? `
                                    <button class="btn btn-sm btn-secondary" onclick="showStatusModal(${res.id}, '${res.status}')" title="Change Status">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-sm"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-12a2 2 0 0 0 -2 -2h-2" /><path d="M9 3m0 2a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v0a2 2 0 0 1 -2 2h-2a2 2 0 0 1 -2 -2z" /><path d="M9 12l2 2l4 -4" /></svg>
                                    </button>
                                ` : ''}
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function getStatusBadge(status) {
            const badges = {
                'draft': '<span class="badge text-bg-secondary">Draft</span>',
                'active': '<span class="badge bg-primary-lt">Active</span>',
                'in_progress': '<span class="badge bg-info-lt">In Progress</span>',
                'fulfilled': '<span class="badge bg-success-lt">Fulfilled</span>',
                'on_hold': '<span class="badge bg-warning-lt">On Hold</span>',
                'cancelled': '<span class="badge text-bg-dark">Cancelled</span>',
            };
            return badges[status] || `<span class="badge">${status}</span>`;
        }

        function updateStats() {
            const stats = {
                total: reservations.length,
                draft: reservations.filter(r => r.status === 'draft').length,
                active: reservations.filter(r => r.status === 'active').length,
                in_progress: reservations.filter(r => r.status === 'in_progress').length,
                fulfilled: reservations.filter(r => r.status === 'fulfilled').length,
            };

            document.getElementById('statTotal').textContent = stats.total;
            document.getElementById('statDraft').textContent = stats.draft;
            document.getElementById('statActive').textContent = stats.active;
            document.getElementById('statInProgress').textContent = stats.in_progress;
            document.getElementById('statFulfilled').textContent = stats.fulfilled;
        }

        async function activateDraftReservation(id) {
            if (!confirm('Activate this reservation? Inventory will be committed immediately.')) return;
            try {
                const response = await fetch(`/api/v1/job-reservations/${id}/status`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ status: 'active' }),
                });
                if (response.ok) {
                    loadReservations();
                } else {
                    const data = await response.json();
                    alert(data.message || 'Error activating reservation');
                }
            } catch (error) {
                console.error('Error activating reservation:', error);
                alert('Error activating reservation');
            }
        }

        function filterReservations() {
            const searchTerm = document.getElementById('searchInput').value.trim();
            const statusFilter = document.getElementById('statusFilter').value;

            filteredReservations = reservations.filter(res => {
                const matchesSearch = fdSearch.match(searchTerm, res.job_number, res.job_name, res.requested_by);

                const matchesStatus = !statusFilter || res.status === statusFilter;

                return matchesSearch && matchesStatus;
            });

            applySort();
            displayReservations();
        }

        function filterByStatus(status) {
            document.getElementById('statusFilter').value = status;
            filterReservations();
        }

        function sortBy(column) {
            if (sortColumn === column) {
                sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                sortColumn = column;
                sortDirection = 'asc';
            }
            applySort();
            displayReservations();
            updateSortIcons();
        }

        const numericSortColumns = new Set(['items_count', 'total_committed', 'total_consumed']);
        const dateSortColumns = new Set(['needed_by', 'created_at']);

        function applySort() {
            const dir = sortDirection === 'asc' ? 1 : -1;

            filteredReservations.sort((a, b) => {
                let valA = a[sortColumn];
                let valB = b[sortColumn];

                if (numericSortColumns.has(sortColumn)) {
                    valA = parseFloat(valA) || 0;
                    valB = parseFloat(valB) || 0;
                    return (valA - valB) * dir;
                }

                if (dateSortColumns.has(sortColumn)) {
                    valA = valA ? new Date(valA).getTime() : 0;
                    valB = valB ? new Date(valB).getTime() : 0;
                    return (valA - valB) * dir;
                }

                valA = (valA ?? '').toString().toLowerCase();
                valB = (valB ?? '').toString().toLowerCase();
                return valA.localeCompare(valB) * dir;
            });
        }

        function updateSortIcons() {
            document.querySelectorAll('th.sortable').forEach(th => th.classList.remove('sort-active'));
            const icon = document.getElementById(`sortIcon-${sortColumn}`);
            if (!icon) return;
            icon.closest('th').classList.add('sort-active');
            icon.className = `ti sort-icon ${sortDirection === 'asc' ? 'ti-sort-ascending' : 'ti-sort-descending'}`;
        }

        async function viewDetails(id) {
            try {
                const response = await fetch(`/api/v1/job-reservations/${id}`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    showDetailsModal(data);
                } else {
                    alert('Error loading reservation details');
                }
            } catch (error) {
                console.error('Error loading details:', error);
                alert('Error loading reservation details');
            }
        }

        const fmtMoney = (v, maxDp = 2) => v == null ? '—' : '$' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: maxDp });

        async function loadReservationCost(id) {
            const box = document.getElementById('reservationCostSection');
            try {
                const response = await fetch(`/api/v1/job-reservations/${id}/cost`, {
                    credentials: 'include',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                });
                if (!response.ok) throw new Error('Could not load the price summary');
                const d = await response.json();
                const rows = d.rows.map(r => `<tr class="${r.net_price > 0 ? '' : 'table-warning'}">
                    <td><strong>${escapeHtml(r.part_number)}</strong>${r.finish ? ' <span class="text-muted">' + escapeHtml(r.finish) + '</span>' : ''}<div class="text-muted small">${escapeHtml(r.description || '')}</div></td>
                    <td class="text-end">${fmtQty(r.quantity)}</td>
                    <td class="text-end">${r.net_price > 0 ? fmtMoney(r.net_price, 4) + (r.pack_size > 1 ? `<div class="text-muted small">${fmtMoney(r.pack_net_price)} / pack of ${r.pack_size}</div>` : '') : '<span class="badge bg-yellow-lt">no net price</span>'}</td>
                    <td class="text-end">${fmtMoney(r.extended)}</td></tr>`).join('');
                box.innerHTML = `<div class="d-flex justify-content-between align-items-center mb-2">
                        <h4 class="mb-0">Price Summary</h4>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="exportReservationCost(${id})"><i class="ti ti-file-type-pdf me-1"></i>Export PDF</button>
                    </div>
                    ${d.missing_price ? `<div class="alert alert-warning py-2">${d.missing_price} item(s) have no net price and are counted at $0 — the total is understated.</div>` : ''}
                    <div class="table-responsive"><table class="table table-sm">
                        <thead><tr><th>Part</th><th class="text-end">Qty</th><th class="text-end">Net price</th><th class="text-end">Extended</th></tr></thead>
                        <tbody>${rows}</tbody>
                        <tfoot><tr><th colspan="3" class="text-end">Material total</th><th class="text-end">${fmtMoney(d.total)}</th></tr>
                        ${d.consumed_total > 0 ? `<tr><td colspan="3" class="text-end text-muted">Consumed so far</td><td class="text-end text-muted">${fmtMoney(d.consumed_total)}</td></tr>` : ''}</tfoot>
                    </table></div>
                    <div class="text-muted small">Requested quantity x the item's Net Price (per piece for pack items, from the pack price).</div>`;
            } catch (e) {
                box.innerHTML = `<h4>Price Summary</h4><div class="alert alert-danger">${escapeHtml(e.message)}</div>`;
            }
        }

        async function exportReservationCost(id) {
            try {
                const response = await fetch(`/api/v1/job-reservations/${id}/cost/export`, {
                    credentials: 'include',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                });
                if (!response.ok) throw new Error('Export failed');
                const name = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || `Reservation_Cost_${id}.pdf`;
                const url = URL.createObjectURL(await response.blob());
                const a = Object.assign(document.createElement('a'), { href: url, download: name });
                document.body.appendChild(a); a.click(); a.remove();
                URL.revokeObjectURL(url);
            } catch (e) { alert(e.message); }
        }

        function showDetailsModal(data) {
            const res = data.reservation;
            const items = data.items;

            document.getElementById('detailModalTitle').textContent = `Reservation #${res.id} - ${res.job_number} Release ${res.release_number}`;

            const itemsTable = items.map(item => {
                const binHtml = buildBinPackingHtml(item);
                return `
                <tr>
                    <td><code>${escapeHtml(item.product.sku || '-')}</code></td>
                    <td><strong>${escapeHtml(item.product.part_number)}</strong></td>
                    <td>${escapeHtml(item.product.finish || '-')}</td>
                    <td>${escapeHtml(item.product.description || '-')}</td>
                    <td>${fmtQty(item.requested_qty)}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span>${fmtQty(item.committed_qty)}</span>
                            ${binHtml ? `<button type="button" class="btn btn-sm btn-ghost-secondary py-0 px-1" onclick="toggleBins(this)" title="Show bin breakdown"><i class="ti ti-stack-2"></i></button>` : ''}
                        </div>
                        ${binHtml ? `<div class="bin-breakdown mt-1" style="display:none">${binHtml}</div>` : ''}
                    </td>
                    <td>${fmtQty(item.consumed_qty)}</td>
                    <td>${fmtQty(item.released_qty)}</td>
                    <td>${Math.floor(Number(item.product.quantity_on_hand) || 0)}</td>
                    <td>${fmtQty(item.product.quantity_available)}</td>
                    <td>${item.product.location || '-'}</td>
                </tr>
                `;
            }).join('');

            document.getElementById('detailModalBody').innerHTML = `
                <div class="row mb-3">
                    <div class="col-md-6">
                        <dl class="row">
                            <dt class="col-5">Job Number:</dt>
                            <dd class="col-7"><strong>${escapeHtml(res.job_number)}</strong></dd>
                            <dt class="col-5">Release Number:</dt>
                            <dd class="col-7">${escapeHtml(res.release_number)}</dd>
                            <dt class="col-5">Job Name:</dt>
                            <dd class="col-7">${escapeHtml(res.job_name)}</dd>
                            <dt class="col-5">Status:</dt>
                            <dd class="col-7">${getStatusBadge(res.status)}</dd>
                            ${res.status === 'fulfilled' ? `
                            <dt class="col-5">Fulfilled By:</dt>
                            <dd class="col-7">${escapeHtml(res.fulfilled_by_name || '-')}</dd>
                            <dt class="col-5">Fulfilled At:</dt>
                            <dd class="col-7">${res.fulfilled_at ? new Date(res.fulfilled_at).toLocaleString() : '-'}</dd>
                            ` : ''}
                        </dl>
                    </div>
                    <div class="col-md-6">
                        <dl class="row">
                            <dt class="col-5">Requested By:</dt>
                            <dd class="col-7">${escapeHtml(res.requested_by)}</dd>
                            <dt class="col-5">Needed By:</dt>
                            <dd class="col-7">${res.needed_by || '-'}</dd>
                            <dt class="col-5">Created:</dt>
                            <dd class="col-7">${new Date(res.created_at).toLocaleString()}</dd>
                            <dt class="col-5">Updated:</dt>
                            <dd class="col-7">${new Date(res.updated_at).toLocaleString()}</dd>
                        </dl>
                    </div>
                </div>
                ${res.notes ? `<div class="mb-3"><strong>Notes:</strong> ${escapeHtml(res.notes)}</div>` : ''}
                <h4>Line Items</h4>
                <div class="table-responsive">
                    <table class="table table-sm table-vcenter">
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th>Part #</th>
                                <th>Finish</th>
                                <th>Description</th>
                                <th>Requested</th>
                                <th>Committed</th>
                                <th>Consumed</th>
                                <th>Released</th>
                                <th>On Hand</th>
                                <th>Available</th>
                                <th>Location</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${itemsTable}
                        </tbody>
                    </table>
                </div>
                ${hasPermission('reservations.cost.view') && canViewPricing() ? `<div id="reservationCostSection" class="mt-4"><h4>Price Summary</h4><div class="text-muted">Loading…</div></div>` : ''}
            `;
            if (hasPermission('reservations.cost.view') && canViewPricing()) loadReservationCost(res.id);

            // Add Edit / Complete buttons if not in terminal state — writers only
            const detailModalActions = document.getElementById('detailModalActions');
            if (!['fulfilled', 'cancelled'].includes(res.status) && hasPermission('jobs.manage-reservations')) {
                const completeButton = ['active', 'in_progress', 'on_hold'].includes(res.status) ? `
                    <button type="button" class="btn btn-success" onclick="closeModal('detailModal'); showCompleteModal(${res.id})">
                        <i class="ti ti-checkbox me-1"></i>Complete Job
                    </button>
                ` : '';
                detailModalActions.innerHTML = `
                    <button type="button" class="btn btn-primary" onclick="openEditModal(${res.id})">
                        <i class="ti ti-edit me-1"></i>Edit Reservation
                    </button>
                    ${completeButton}
                `;
            } else {
                detailModalActions.innerHTML = '';
            }

            // Show modal using DOM manipulation
            const modalElement = document.getElementById('detailModal');
            modalElement.classList.add('show');
            modalElement.style.display = 'block';
            modalElement.setAttribute('aria-modal', 'true');
            modalElement.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');

            // Add backdrop
            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.setAttribute('data-modal-id', 'detailModal');
            document.body.appendChild(backdrop);
        }

        function showStatusModal(id, currentStatus) {
            document.getElementById('statusChangeReservationId').value = id;
            document.getElementById('newStatus').value = currentStatus;
            document.getElementById('statusWarnings').style.display = 'none';

            // Show modal using DOM manipulation
            const modalElement = document.getElementById('statusModal');
            modalElement.classList.add('show');
            modalElement.style.display = 'block';
            modalElement.setAttribute('aria-modal', 'true');
            modalElement.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');

            // Add backdrop
            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.setAttribute('data-modal-id', 'statusModal');
            document.body.appendChild(backdrop);
        }

        async function confirmStatusChange() {
            const id = document.getElementById('statusChangeReservationId').value;
            const status = document.getElementById('newStatus').value;

            try {
                const response = await fetch(`/api/v1/job-reservations/${id}/status`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ status })
                });

                if (response.ok) {
                    const data = await response.json();

                    // Show warnings if any
                    if (data.warnings && data.warnings.length > 0) {
                        const warningsDiv = document.getElementById('statusWarnings');
                        warningsDiv.innerHTML = data.warnings.join('<br>');
                        warningsDiv.style.display = 'block';

                        if (data.insufficient_items && data.insufficient_items.length > 0) {
                            const items = data.insufficient_items.map(item =>
                                `${escapeHtml(item.part_number)}-${escapeHtml(item.finish)}: need ${item.shortage} more`
                            ).join(', ');
                            warningsDiv.innerHTML += `<br><strong>Insufficient items:</strong> ${items}`;
                        }

                        // Ask for confirmation
                        if (!confirm('There are warnings. Do you want to proceed anyway?')) {
                            return;
                        }
                    }

                    // Close modal
                    const modalElement = document.getElementById('statusModal');
                    modalElement.classList.remove('show');
                    modalElement.style.display = 'none';
                    modalElement.setAttribute('aria-hidden', 'true');
                    modalElement.removeAttribute('aria-modal');
                    document.body.classList.remove('modal-open');

                    // Remove backdrop
                    const backdrop = document.querySelector('.modal-backdrop[data-modal-id="statusModal"]');
                    if (backdrop) {
                        backdrop.remove();
                    }

                    // Reload reservations
                    await loadReservations();

                    alert(`✅ Status updated to: ${data.reservation.new_status}`);
                } else {
                    const error = await response.json();
                    alert('Error updating status: ' + (error.message || error.error));
                }
            } catch (error) {
                console.error('Error updating status:', error);
                alert('Error updating status: ' + error.message);
            }
        }

        // Transitions a reservation to in_progress, surfacing any insufficient-stock
        // warnings the way confirmStatusChange does. Returns false if the transition
        // failed or the user backed out of a warning.
        async function transitionToInProgress(id) {
            try {
                const response = await fetch(`/api/v1/job-reservations/${id}/status`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ status: 'in_progress' }),
                });

                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || 'Error starting fulfillment for this reservation');
                    return false;
                }

                if (data.warnings && data.warnings.length > 0) {
                    let message = data.warnings.join('\n');
                    if (data.insufficient_items && data.insufficient_items.length > 0) {
                        message += '\n\nInsufficient items:\n' + data.insufficient_items
                            .map(item => `${item.part_number}-${item.finish}: need ${item.shortage} more`)
                            .join('\n');
                    }
                    if (!confirm(message + '\n\nContinue anyway?')) {
                        return false;
                    }
                }

                return true;
            } catch (error) {
                console.error('Error starting fulfillment:', error);
                alert('Error starting fulfillment for this reservation');
                return false;
            }
        }

        async function showCompleteModal(id) {
            // Show loading indicator
            const loadingDiv = document.createElement('div');
            loadingDiv.id = 'completeModalLoading';
            loadingDiv.className = 'position-fixed top-50 start-50 translate-middle text-center';
            loadingDiv.style.zIndex = '9999';
            loadingDiv.innerHTML = '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div><p class="mt-2">Loading reservation...</p>';
            document.body.appendChild(loadingDiv);

            try {
                const response = await fetch(`/api/v1/job-reservations/${id}`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                // Remove loading indicator
                loadingDiv.remove();

                if (response.ok) {
                    let data = await response.json();

                    if (data.reservation.status === 'draft') {
                        alert('This reservation must be activated before it can be completed.');
                        return;
                    }

                    if (['fulfilled', 'cancelled'].includes(data.reservation.status)) {
                        alert(`This reservation is already ${data.reservation.status}.`);
                        return;
                    }

                    // Fulfilling starts the job — transition active/on_hold reservations to
                    // in_progress automatically instead of making the user do it as a separate step.
                    if (data.reservation.status !== 'in_progress') {
                        const started = await transitionToInProgress(id);
                        if (!started) {
                            return;
                        }

                        const refreshed = await fetch(`/api/v1/job-reservations/${id}`, {
                            method: 'GET',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            }
                        });
                        if (!refreshed.ok) {
                            alert('Error loading reservation details');
                            return;
                        }
                        data = await refreshed.json();
                    }

                    const items = data.items;

                    document.getElementById('completeReservationId').value = id;
                    completeItems = items;

                    const tbody = document.getElementById('completeItemsTable');
                    tbody.innerHTML = items.map((item, index) => {
                        const toRelease = item.committed_qty - item.consumed_qty;
                        return `
                            <tr>
                                <td><strong>${escapeHtml(item.product.part_number)}</strong></td>
                                <td>${escapeHtml(item.product.finish || '-')}</td>
                                <td>${fmtQty(item.committed_qty)}</td>
                                <td>${fmtQty(item.consumed_qty)}</td>
                                <td>
                                    <input type="number"
                                        class="form-control form-control-sm"
                                        id="consumed_${item.product_id}"
                                        data-product-id="${item.product_id}"
                                        data-committed="${item.committed_qty}"
                                        data-already-consumed="${item.consumed_qty}"
                                        value="${item.consumed_qty}"
                                        min="${item.consumed_qty}"
                                        step="0.1"
                                        onchange="updateToRelease(${item.product_id})"
                                        style="width: 100px;"
                                        title="Can consume more than committed if needed">
                                </td>
                                <td>
                                    <span id="release_${item.product_id}" class="badge bg-success-lt" title="">${fmtQty(toRelease)}</span>
                                </td>
                            </tr>
                        `;
                    }).join('');

                    // Show modal using DOM manipulation
                    const modalElement = document.getElementById('completeModal');
                    modalElement.classList.add('show');
                    modalElement.style.display = 'block';
                    modalElement.setAttribute('aria-modal', 'true');
                    modalElement.removeAttribute('aria-hidden');
                    document.body.classList.add('modal-open');

                    // Add backdrop
                    const backdrop = document.createElement('div');
                    backdrop.className = 'modal-backdrop fade show';
                    backdrop.setAttribute('data-modal-id', 'completeModal');
                    document.body.appendChild(backdrop);
                } else {
                    alert('Error loading reservation details');
                }
            } catch (error) {
                // Remove loading indicator
                const loading = document.getElementById('completeModalLoading');
                if (loading) loading.remove();

                console.error('Error loading reservation:', error);
                alert('Error loading reservation details');
            }
        }

        function updateToRelease(productId) {
            const input = document.getElementById(`consumed_${productId}`);
            const consumed = Math.round((parseFloat(input.value) || 0) * 10) / 10;
            const committed = parseFloat(input.dataset.committed);
            const alreadyConsumed = parseFloat(input.dataset.alreadyConsumed);

            // Validate constraints
            if (consumed < alreadyConsumed) {
                alert(`Cannot reduce consumed quantity below already consumed (${fmtQty(alreadyConsumed)})`);
                input.value = alreadyConsumed;
                return;
            }

            // Allow over-consumption but warn
            if (consumed > committed) {
                const overConsumption = Math.round((consumed - committed) * 10) / 10;
                const badge = document.getElementById(`release_${productId}`);
                badge.textContent = `-${fmtQty(overConsumption)}`;
                badge.className = 'badge bg-warning-lt';
                badge.title = `Over-consuming by ${fmtQty(overConsumption)} units`;
            } else {
                // Update to release badge
                const toRelease = Math.round((committed - consumed) * 10) / 10;
                const badge = document.getElementById(`release_${productId}`);
                badge.textContent = fmtQty(toRelease);
                badge.className = 'badge bg-success-lt';
                badge.title = '';
            }
        }

        async function confirmComplete() {
            const id = document.getElementById('completeReservationId').value;
            const consumedQuantities = {};

            // Gather all consumed quantities
            completeItems.forEach(item => {
                const input = document.getElementById(`consumed_${item.product_id}`);
                consumedQuantities[item.product_id] = Math.round((parseFloat(input.value) || 0) * 10) / 10;
            });

            try {
                const response = await fetch(`/api/v1/job-reservations/${id}/complete`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ consumed_quantities: consumedQuantities })
                });

                if (response.ok) {
                    const data = await response.json();

                    // Close modal
                    const modalElement = document.getElementById('completeModal');
                    modalElement.classList.remove('show');
                    modalElement.style.display = 'none';
                    modalElement.setAttribute('aria-hidden', 'true');
                    modalElement.removeAttribute('aria-modal');
                    document.body.classList.remove('modal-open');

                    // Remove backdrop
                    const backdrop = document.querySelector('.modal-backdrop[data-modal-id="completeModal"]');
                    if (backdrop) {
                        backdrop.remove();
                    }

                    // Reload reservations
                    await loadReservations();

                    // Show success message
                    const summary = data.items.map(item =>
                        `${item.part_number}-${item.finish}: Consumed ${item.consumed}, Released ${item.released}`
                    ).join('\n');

                    alert(`✅ Job completed successfully!\n\nJob: ${data.reservation.job_number} Release ${data.reservation.release_number}\nTotal Consumed: ${data.reservation.total_consumed}\nTotal Released: ${data.reservation.total_released}\n\n${summary}`);
                } else {
                    const error = await response.json();
                    alert('Error completing job: ' + (error.message || error.error));
                }
            } catch (error) {
                console.error('Error completing job:', error);
                alert('Error completing job: ' + error.message);
            }
        }

        // ===== EDIT RESERVATION FUNCTIONS =====

        async function openEditModal(id) {
            try {
                const response = await fetch(`/api/v1/job-reservations/${id}`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    editingReservation = data.reservation;
                    editingItems = data.items;
                    showEditModal();
                    closeModal('detailModal'); // Close detail modal
                } else {
                    alert('Error loading reservation for editing');
                }
            } catch (error) {
                console.error('Error loading reservation:', error);
                alert('Error loading reservation for editing');
            }
        }

        // ── Special-order notification picker (shared by edit + manual-create modals) ──
        async function initNotifyPicker(prefix, enabled, userIds, sentAt) {
            const cb = document.getElementById(prefix + 'NotifySpecial');
            const wrap = document.getElementById(prefix + 'NotifyUsersWrap');
            const sel = document.getElementById(prefix + 'NotifyUsers');
            const people = (await fetchPeople()).filter(p => !p.disabled || (userIds || []).includes(p.id));
            sel.innerHTML = people.map(p => `<option value="${p.id}" ${(userIds || []).includes(p.id) ? 'selected' : ''}>${escapeHtml(p.label)}</option>`).join('');
            cb.checked = !!enabled;
            wrap.classList.toggle('d-none', !cb.checked);
            cb.onchange = () => wrap.classList.toggle('d-none', !cb.checked);
            const note = document.getElementById(prefix + 'NotifySentNote');
            if (note) { note.textContent = sentAt ? 'Notice sent ' + sentAt + '.' : ''; note.classList.toggle('d-none', !sentAt); }
        }
        function readNotifyPicker(prefix) {
            const on = document.getElementById(prefix + 'NotifySpecial').checked;
            const ids = [...document.getElementById(prefix + 'NotifyUsers').selectedOptions].map(o => parseInt(o.value, 10));
            if (on && ids.length === 0) { alert('Pick at least one person to notify, or turn the option off.'); return null; }
            return { notify_special_received: on, notify_user_ids: ids };
        }

        async function showEditModal() {
            const res = editingReservation;

            // Populate form fields
            document.getElementById('editReservationId').value = res.id;
            document.getElementById('editJobNumber').value = res.job_number;
            document.getElementById('editReleaseNumber').value = res.release_number;
            document.getElementById('editJobName').value = res.job_name || '';
            await populatePeopleSelect(document.getElementById('editRequestedBy'), res.requested_by_id, { legacyLabel: res.requested_by });
            document.getElementById('editNeededBy').value = res.needed_by || '';
            document.getElementById('editStatus').value = res.status_label || res.status;
            document.getElementById('editNotes').value = res.notes || '';
            await initNotifyPicker('edit', res.notify_special_received, res.notify_user_ids, res.special_received_notified_at);

            // Reset add item form
            hideAddItemForm();

            // Populate line items
            renderEditItems();

            // Show modal
            const modalElement = document.getElementById('editModal');
            modalElement.classList.add('show');
            modalElement.style.display = 'block';
            modalElement.setAttribute('aria-modal', 'true');
            modalElement.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');

            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.setAttribute('data-modal-id', 'editModal');
            document.body.appendChild(backdrop);
        }

        function renderEditItems() {
            const tbody = document.getElementById('editItemsBody');

            if (editingItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted">No items</td></tr>';
                return;
            }

            tbody.innerHTML = editingItems.map((item, index) => `
                <tr>
                    <td><code>${item.product.sku || '-'}</code></td>
                    <td>${item.product.part_number || '-'}</td>
                    <td>${item.product.finish || '-'}</td>
                    <td>${item.product.description || '-'}</td>
                    <td class="text-end">
                        <input type="number" class="form-control form-control-sm"
                               value="${item.requested_qty}"
                               min="0.1" step="0.1"
                               onchange="updateItemQuantity(${index}, 'requested_qty', this.value)"
                               style="width: 80px;">
                    </td>
                    <td class="text-end">
                        <input type="number" class="form-control form-control-sm"
                               value="${item.committed_qty}"
                               min="0" step="0.1"
                               onchange="updateItemQuantity(${index}, 'committed_qty', this.value)"
                               style="width: 80px;"
                               ${item.consumed_qty > 0 ? `min="${item.consumed_qty}"` : ''}>
                    </td>
                    <td class="text-end">${fmtQty(item.consumed_qty)}</td>
                    <td class="text-end">${Math.floor(Number(item.product.quantity_on_hand) || 0)}</td>
                    <td class="text-center">
                        ${item.consumed_qty === 0 ? `
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-ghost-primary"
                                        onclick="showReplaceItemModal(${index})"
                                        title="Replace with different part/finish">
                                    <i class="ti ti-replace"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-ghost-danger"
                                        onclick="removeEditItem(${index})"
                                        title="Remove item">
                                    <i class="ti ti-trash"></i>
                                </button>
                            </div>
                        ` : '<span class="text-muted" title="Cannot modify consumed item">-</span>'}
                    </td>
                </tr>
            `).join('');
        }

        function updateItemQuantity(index, field, value) {
            const item = editingItems[index];
            const numValue = Math.round(parseFloat(value) * 10) / 10;

            if (field === 'committed_qty' && numValue < item.consumed_qty) {
                alert(`Cannot reduce committed quantity below already consumed (${item.consumed_qty})`);
                renderEditItems();
                return;
            }

            // Committing more than is available is allowed (overcommit): it drives replenishment demand.

            item[field] = numValue;
        }

        function showAddItemForm() {
            document.getElementById('addItemForm').style.display = 'block';
            document.getElementById('addItemBtn').style.display = 'none';
            document.getElementById('newItemSKU').value = '';
            document.getElementById('newItemProductId').value = '';
            document.getElementById('newItemRequestedQty').value = 1;
            document.getElementById('newItemCommittedQty').value = 0;
            document.getElementById('newItemResults').style.display = 'none';
            document.getElementById('newItemSelected').style.display = 'none';
            window.tempNewItemProduct = null;
            setUnitSelect('newItemUnit', null);
            attachProductSearch('newItemSKU', 'newItemResults', (p) => {
                window.tempNewItemProduct = p;
                document.getElementById('newItemProductId').value = p ? p.id : '';
                setUnitSelect('newItemUnit', p);
                document.getElementById('newItemSelected').style.display = p ? 'block' : 'none';
                if (p) document.getElementById('newItemInfo').textContent = `${productLabel(p)} (${p.quantity_available} available)`;
            });
        }

        function hideAddItemForm() {
            document.getElementById('addItemForm').style.display = 'none';
            document.getElementById('addItemBtn').style.display = 'block';
        }

        async function addNewItem() {
            const sku = document.getElementById('newItemSKU').value.trim();
            let product = window.tempNewItemProduct || null;
            const factor = unitFactor('newItemUnit', product);
            const requestedQty = Math.round(parseFloat(document.getElementById('newItemRequestedQty').value) * factor * 10) / 10;
            const committedQty = Math.round((parseFloat(document.getElementById('newItemCommittedQty').value) || 0) * factor * 10) / 10;

            if (!sku) {
                alert('Please search for and select a product');
                return;
            }

            try {
                // A typed SKU that was never picked from the list falls back to an exact SKU match.
                if (!product) {
                    const response = await fetch(`/api/v1/job-reservations/search-product?sku=${encodeURIComponent(sku)}`, {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    });
                    if (!response.ok) {
                        alert('Pick a product from the search results');
                        return;
                    }
                    product = (await response.json()).product;
                    if (!product) {
                        alert('Product not found with SKU: ' + sku);
                        return;
                    }
                }

                // Check if already in list
                if (editingItems.some(item => item.product_id === product.id)) {
                    alert('This product is already in the reservation');
                    return;
                }

                // Overcommitting beyond available is allowed; the shortfall shows up in replenishment.

                // Add to items array
                editingItems.push({
                    id: null, // New item, no ID yet
                    product_id: product.id,
                    requested_qty: requestedQty,
                    committed_qty: committedQty,
                    consumed_qty: 0,
                    product: {
                        id: product.id,
                        sku: product.sku,
                        part_number: product.part_number,
                        finish: product.finish,
                        description: product.description,
                        quantity_on_hand: product.quantity_on_hand,
                        quantity_available: product.quantity_available
                    }
                });

                renderEditItems();
                hideAddItemForm();

            } catch (error) {
                console.error('Error finding product:', error);
                alert('Error finding product');
            }
        }

        function removeEditItem(index) {
            if (confirm('Are you sure you want to remove this item?')) {
                editingItems.splice(index, 1);
                renderEditItems();
            }
        }

        async function saveReservation() {
            const id = document.getElementById('editReservationId').value;
            const jobName = document.getElementById('editJobName').value;
            const requestedById = document.getElementById('editRequestedBy').value;
            const neededBy = document.getElementById('editNeededBy').value;
            const notes = document.getElementById('editNotes').value;
            const notify = readNotifyPicker('edit');
            if (notify === null) return;

            try {
                // Update reservation header
                const headerResponse = await fetch(`/api/v1/job-reservations/${id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        job_name: jobName,
                        requested_by_id: requestedById || null,
                        needed_by: neededBy,
                        notes: notes,
                        ...notify
                    })
                });

                if (!headerResponse.ok) {
                    const error = await headerResponse.json();
                    alert('Error updating reservation: ' + (error.message || error.error));
                    return;
                }

                // Update/add/remove items
                for (const item of editingItems) {
                    const rqty = Math.round(parseFloat(item.requested_qty) * 10) / 10;
                    const cqty = Math.round(parseFloat(item.committed_qty) * 10) / 10;

                    if (item.id === null) {
                        // New item - add it
                        const addResponse = await fetch(`/api/v1/job-reservations/${id}/items`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                product_id: item.product_id,
                                requested_qty: rqty,
                                committed_qty: cqty
                            })
                        });

                        if (!addResponse.ok) {
                            const error = await addResponse.json();
                            alert('Error adding item: ' + (error.message || error.error) + (error.details ? '\n' + JSON.stringify(error.details) : ''));
                            return;
                        }
                    } else {
                        // Existing item - update it
                        const updateResponse = await fetch(`/api/v1/job-reservations/${id}/items/${item.id}`, {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                requested_qty: rqty,
                                committed_qty: cqty
                            })
                        });

                        if (!updateResponse.ok) {
                            const error = await updateResponse.json();
                            alert('Error updating item: ' + (error.message || error.error) + (error.details ? '\n' + JSON.stringify(error.details) : ''));
                            return;
                        }
                    }
                }

                // Success
                alert('Reservation updated successfully');
                closeModal('editModal');
                loadReservations(); // Reload the list

            } catch (error) {
                console.error('Error saving reservation:', error);
                alert('Error saving reservation: ' + error.message);
            }
        }

        // ===== REPLACE ITEM FUNCTIONS =====
        let replaceItemProductSearch;

        function showReplaceItemModal(itemIndex) {
            const item = editingItems[itemIndex];
            document.getElementById('replaceItemIndex').value = itemIndex;
            document.getElementById('replaceOldProduct').textContent =
                `${item.product.sku} - ${item.product.part_number} ${item.product.finish || ''} (${item.product.description})`;

            // Reset search
            document.getElementById('replaceProductSearch').value = '';
            document.getElementById('replaceNewProductId').value = '';
            document.getElementById('replaceReason').value = '';
            document.getElementById('replaceSearchResults').style.display = 'none';
            document.getElementById('replaceSelectedProduct').style.display = 'none';

            // Setup search handler
            const searchInput = document.getElementById('replaceProductSearch');
            clearTimeout(replaceItemProductSearch);
            searchInput.oninput = function() {
                clearTimeout(replaceItemProductSearch);
                replaceItemProductSearch = setTimeout(() => searchReplaceProduct(this.value), 300);
            };

            // Show modal using DOM manipulation
            const modalElement = document.getElementById('replaceItemModal');
            modalElement.classList.add('show');
            modalElement.style.display = 'block';
            modalElement.setAttribute('aria-modal', 'true');
            modalElement.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');

            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.setAttribute('data-modal-id', 'replaceItemModal');
            document.body.appendChild(backdrop);
        }

        async function searchReplaceProduct(query) {
            if (query.length < 2) {
                document.getElementById('replaceSearchResults').style.display = 'none';
                return;
            }

            try {
                const response = await fetch(`/api/v1/job-reservations/search-products?q=${encodeURIComponent(query)}&per_page=10`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    const resultsDiv = document.getElementById('replaceSearchResults');

                    if (data.data && data.data.length > 0) {
                        resultsDiv.innerHTML = data.data.map(product => `
                            <button type="button" class="list-group-item list-group-item-action" onclick="selectReplaceProduct(${product.id}, ${escapeHtml(JSON.stringify(product.sku))}, ${escapeHtml(JSON.stringify(product.part_number || ''))}, ${escapeHtml(JSON.stringify(product.finish || ''))}, ${escapeHtml(JSON.stringify(product.description || ''))}, ${Number(product.quantity_on_hand) || 0}, ${Number(product.quantity_available) || 0})">
                                <div class="d-flex w-100 justify-content-between">
                                    <strong>${escapeHtml(product.sku)}</strong>
                                    <span class="badge bg-${product.quantity_available > 0 ? 'success' : 'danger'}">${product.quantity_available} avail</span>
                                </div>
                                <small>${escapeHtml(product.part_number || '')} ${escapeHtml(product.finish || '')} - ${escapeHtml(product.description)}</small>
                            </button>
                        `).join('');
                        resultsDiv.style.display = 'block';
                    } else {
                        resultsDiv.innerHTML = '<div class="list-group-item">No products found</div>';
                        resultsDiv.style.display = 'block';
                    }
                }
            } catch (error) {
                console.error('Error searching products:', error);
            }
        }

        function selectReplaceProduct(productId, sku, partNumber, finish, description, onHand, available) {
            document.getElementById('replaceNewProductId').value = productId;
            document.getElementById('replaceSearchResults').style.display = 'none';
            document.getElementById('replaceProductSearch').value = sku;

            const detailsDiv = document.getElementById('replaceProductDetails');
            detailsDiv.innerHTML = `
                <div class="row">
                    <div class="col-md-6">
                        <strong>SKU:</strong> ${escapeHtml(sku)}<br>
                        <strong>Part#:</strong> ${escapeHtml(partNumber)}<br>
                        <strong>Finish:</strong> ${finish || 'N/A'}
                    </div>
                    <div class="col-md-6">
                        <strong>Description:</strong> ${escapeHtml(description)}<br>
                        <strong>On Hand:</strong> ${Math.floor(Number(onHand) || 0)}<br>
                        <strong>Available:</strong> <span class="badge bg-${available > 0 ? 'success' : 'danger'}">${available}</span>
                    </div>
                </div>
            `;
            document.getElementById('replaceSelectedProduct').style.display = 'block';
        }

        async function confirmReplaceItem() {
            const itemIndex = parseInt(document.getElementById('replaceItemIndex').value);
            const newProductId = document.getElementById('replaceNewProductId').value;
            const reason = document.getElementById('replaceReason').value;

            if (!newProductId) {
                alert('Please select a replacement product');
                return;
            }

            const item = editingItems[itemIndex];

            try {
                const response = await fetch(`/api/v1/job-reservations/${editingReservation.id}/items/${item.id}/replace`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        new_product_id: newProductId,
                        reason: reason
                    })
                });

                if (response.ok) {
                    const data = await response.json();
                    alert(`✅ ${data.message}\n\nOld: ${data.old_product.sku}\nNew: ${data.new_product.sku}`);

                    // Update the item in editing items array
                    editingItems[itemIndex].product = data.new_product;
                    editingItems[itemIndex].product_id = data.new_product.product_id;

                    // Re-render the items table
                    renderEditItems();

                    closeModal('replaceItemModal');
                } else {
                    const error = await response.json();
                    alert('Error: ' + (error.message || error.error));
                    if (error.details) {
                        console.error('Replace error details:', error.details);
                    }
                }
            } catch (error) {
                console.error('Error replacing item:', error);
                alert('Error replacing item: ' + error.message);
            }
        }

        // ===== MANUAL RESERVATION FUNCTIONS =====
        // ── Shared product search + Each/Pack unit helpers (manual + edit add-item forms) ──
        function productLabel(p) {
            return `${p.sku} - ${p.part_number || ''} ${p.finish || ''}`.replace(/\s+/g, ' ').trim();
        }
        // Wires a search box to /search-products. onPick(product) fires when a result is chosen.
        function attachProductSearch(inputId, resultsId, onPick) {
            const input = document.getElementById(inputId);
            const box = document.getElementById(resultsId);
            let timer, seq = 0;
            input.oninput = function () {
                onPick(null); // typing again clears the previous selection
                clearTimeout(timer);
                const q = this.value.trim();
                if (q.length < 2) { box.style.display = 'none'; return; }
                timer = setTimeout(async () => {
                    const mine = ++seq;
                    try {
                        const res = await fetch(`/api/v1/job-reservations/search-products?q=${encodeURIComponent(q)}&per_page=10`, {
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        });
                        if (!res.ok || mine !== seq) return;
                        const list = (await res.json()).data || [];
                        box.innerHTML = list.length ? list.map((p, i) => `
                            <button type="button" class="list-group-item list-group-item-action" data-i="${i}">
                                <div class="d-flex w-100 justify-content-between">
                                    <strong>${escapeHtml(p.sku)}</strong>
                                    <span class="badge bg-${p.quantity_available > 0 ? 'success' : 'warning'}">${p.quantity_available} avail${p.pack_size > 1 ? ` · pack of ${p.pack_size}` : ''}</span>
                                </div>
                                <small>${escapeHtml(p.part_number || '')} ${escapeHtml(p.finish || '')} - ${escapeHtml(p.description || '')}</small>
                            </button>`).join('') : '<div class="list-group-item">No products found</div>';
                        box.querySelectorAll('button[data-i]').forEach(btn => btn.onclick = () => {
                            const p = list[parseInt(btn.dataset.i, 10)];
                            input.value = p.sku;
                            box.style.display = 'none';
                            onPick(p);
                        });
                        box.style.display = 'block';
                    } catch (e) { console.error('Error searching products:', e); }
                }, 250);
            };
        }
        // Shows/hides the Pack option for the chosen product; quantities are always stored in eaches.
        function setUnitSelect(selectId, product) {
            const sel = document.getElementById(selectId);
            const pack = product && product.pack_size > 1 ? product.pack_size : 0;
            sel.innerHTML = '<option value="each">Each</option>' + (pack ? `<option value="pack">Pack (${pack})</option>` : '');
            sel.value = 'each';
            sel.disabled = !pack;
        }
        function unitFactor(selectId, product) {
            const pack = product && product.pack_size > 1 ? product.pack_size : 1;
            return document.getElementById(selectId).value === 'pack' ? pack : 1;
        }

        let manualItems = [];
        let manualItemSearchTimeout;

        function openManualReservationModal() {
            // Reset form
            document.getElementById('manualJobNumber').value = '';
            document.getElementById('manualReleaseNumber').value = '';
            document.getElementById('manualReleaseNumberHint').textContent = '';
            document.getElementById('manualJobName').value = '';
            populatePeopleSelect(document.getElementById('manualRequestedBy'), (typeof currentUser !== 'undefined' && currentUser) ? currentUser.id : '', { placeholder: '— Select requester —' });
            document.getElementById('manualNeededBy').value = '';
            initNotifyPicker('manual', false, [], null);
            document.getElementById('manualNotes').value = '';

            manualItems = [];
            renderManualItems();
            hideManualAddItemForm();

            // Show modal using DOM manipulation
            const modalElement = document.getElementById('manualReservationModal');
            modalElement.classList.add('show');
            modalElement.style.display = 'block';
            modalElement.setAttribute('aria-modal', 'true');
            modalElement.removeAttribute('aria-hidden');
            document.body.classList.add('modal-open');

            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.setAttribute('data-modal-id', 'manualReservationModal');
            document.body.appendChild(backdrop);
        }

        // Auto-suggest next release number when job number is entered
        document.getElementById('manualJobNumber').addEventListener('blur', async function () {
            const jobNumber = this.value.trim();
            const hint = document.getElementById('manualReleaseNumberHint');
            const releaseInput = document.getElementById('manualReleaseNumber');
            if (!jobNumber) {
                hint.textContent = '';
                return;
            }
            try {
                const res = await fetch(`/api/v1/job-reservations?job_number=${encodeURIComponent(jobNumber)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (res.ok) {
                    const data = await res.json();
                    const existing = (data.reservations || []).filter(r => r.job_number == jobNumber);
                    const maxRelease = existing.reduce((max, r) => Math.max(max, r.release_number || 0), 0);
                    const nextRelease = maxRelease + 1;
                    if (!releaseInput.value) {
                        releaseInput.value = nextRelease;
                    }
                    hint.textContent = existing.length > 0
                        ? `Job has ${existing.length} existing release(s). Next: R${nextRelease}`
                        : 'New job — will be Release 1';
                    hint.className = 'text-muted small';
                }
            } catch (e) {
                hint.textContent = '';
            }
        });

        function showManualAddItemForm() {
            document.getElementById('manualAddItemForm').style.display = 'block';
            document.getElementById('manualAddItemBtn').style.display = 'none';

            // Reset form
            document.getElementById('manualItemSearch').value = '';
            document.getElementById('manualItemProductId').value = '';
            document.getElementById('manualItemRequestedQty').value = '1';
            document.getElementById('manualItemCommittedQty').value = '0';
            document.getElementById('manualSearchResults').style.display = 'none';
            document.getElementById('manualSelectedProduct').style.display = 'none';

            window.tempManualProduct = null;
            setUnitSelect('manualItemUnit', null);
            attachProductSearch('manualItemSearch', 'manualSearchResults', (p) => {
                window.tempManualProduct = null;
                document.getElementById('manualItemProductId').value = '';
                document.getElementById('manualSelectedProduct').style.display = 'none';
                setUnitSelect('manualItemUnit', p);
                if (p) selectManualProduct(p.id, p.sku, p.part_number || '', p.finish || '', p.description || '', Number(p.quantity_available) || 0, p.pack_size || 1);
            });
        }

        function hideManualAddItemForm() {
            document.getElementById('manualAddItemForm').style.display = 'none';
            document.getElementById('manualAddItemBtn').style.display = 'block';
        }

        async function searchManualProduct(query) {
            if (query.length < 2) {
                document.getElementById('manualSearchResults').style.display = 'none';
                return;
            }

            try {
                const response = await fetch(`/api/v1/job-reservations/search-products?q=${encodeURIComponent(query)}&per_page=10`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    const resultsDiv = document.getElementById('manualSearchResults');

                    if (data.data && data.data.length > 0) {
                        resultsDiv.innerHTML = data.data.map(product => `
                            <button type="button" class="list-group-item list-group-item-action" onclick="selectManualProduct(${product.id}, ${escapeHtml(JSON.stringify(product.sku))}, ${escapeHtml(JSON.stringify(product.part_number || ''))}, ${escapeHtml(JSON.stringify(product.finish || ''))}, ${escapeHtml(JSON.stringify(product.description || ''))}, ${Number(product.quantity_available) || 0})">
                                <div class="d-flex w-100 justify-content-between">
                                    <strong>${escapeHtml(product.sku)}</strong>
                                    <span class="badge bg-${product.quantity_available > 0 ? 'success' : 'warning'}">${product.quantity_available} avail</span>
                                </div>
                                <small>${escapeHtml(product.part_number || '')} ${escapeHtml(product.finish || '')} - ${escapeHtml(product.description)}</small>
                            </button>
                        `).join('');
                        resultsDiv.style.display = 'block';
                    } else {
                        resultsDiv.innerHTML = '<div class="list-group-item">No products found</div>';
                        resultsDiv.style.display = 'block';
                    }
                }
            } catch (error) {
                console.error('Error searching products:', error);
            }
        }

        function selectManualProduct(productId, sku, partNumber, finish, description, available, packSize) {
            document.getElementById('manualItemProductId').value = productId;
            document.getElementById('manualSearchResults').style.display = 'none';
            document.getElementById('manualItemSearch').value = sku;
            document.getElementById('manualProductInfo').textContent = `${sku} - ${partNumber} ${finish} (${available} available)`;
            document.getElementById('manualSelectedProduct').style.display = 'block';

            // Store product details for later
            window.tempManualProduct = { productId, sku, partNumber, finish, description, available, pack_size: packSize || 1 };
        }

        function addManualItem() {
            const productId = document.getElementById('manualItemProductId').value;
            const mProduct = window.tempManualProduct;
            const mFactor = unitFactor('manualItemUnit', mProduct);
            const requestedQty = Math.round(parseFloat(document.getElementById('manualItemRequestedQty').value) * mFactor * 10) / 10;
            const committedQty = Math.round((parseFloat(document.getElementById('manualItemCommittedQty').value) || 0) * mFactor * 10) / 10;

            if (!productId) {
                alert('Please select a product');
                return;
            }

            if (requestedQty < 0.1) {
                alert('Requested quantity must be at least 0.1');
                return;
            }

            // Check if product already in list
            if (manualItems.some(item => item.product_id == productId)) {
                alert('This product is already in the reservation');
                return;
            }

            const product = window.tempManualProduct;
            manualItems.push({
                product_id: productId,
                sku: product.sku,
                part_number: product.partNumber,
                finish: product.finish,
                description: product.description,
                requested_qty: requestedQty,
                committed_qty: committedQty,
                available: product.available
            });

            renderManualItems();
            hideManualAddItemForm();
        }

        function renderManualItems() {
            const tbody = document.getElementById('manualItemsBody');

            if (manualItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No items added yet. Click "Add Item" to begin.</td></tr>';
                return;
            }

            tbody.innerHTML = manualItems.map((item, index) => `
                <tr>
                    <td><code>${escapeHtml(item.sku)}</code></td>
                    <td>${escapeHtml(item.part_number)}</td>
                    <td>${escapeHtml(item.finish || '-')}</td>
                    <td>${escapeHtml(item.description)}</td>
                    <td class="text-end">${fmtQty(item.requested_qty)}</td>
                    <td class="text-end">${item.committed_qty ? fmtQty(item.committed_qty) : 'Auto'}</td>
                    <td class="text-end"><span class="badge bg-${item.available > 0 ? 'success' : 'warning'}">${item.available}</span></td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-ghost-danger" onclick="removeManualItem(${index})" title="Remove">
                            <i class="ti ti-trash"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        }

        function removeManualItem(index) {
            manualItems.splice(index, 1);
            renderManualItems();
        }

        async function createManualReservation() {
            // Validate form
            const jobNumber = document.getElementById('manualJobNumber').value.trim();
            const releaseNumberRaw = document.getElementById('manualReleaseNumber').value.trim();
            const releaseNumber = releaseNumberRaw ? parseInt(releaseNumberRaw) : null;
            const jobName = document.getElementById('manualJobName').value.trim();
            const requestedById = document.getElementById('manualRequestedBy').value;
            const neededBy = document.getElementById('manualNeededBy').value;
            const notes = document.getElementById('manualNotes').value.trim();
            const notify = readNotifyPicker('manual');
            if (notify === null) return;

            if (!jobNumber) {
                alert('Job Number is required');
                return;
            }

            if (!jobName) {
                alert('Job Name is required');
                return;
            }

            if (!requestedById) {
                alert('Requested By is required');
                return;
            }

            if (manualItems.length === 0) {
                alert('Please add at least one item to the reservation');
                return;
            }

            try {
                const response = await fetch('/api/v1/job-reservations/create-manual', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        job_number: jobNumber,
                        ...(releaseNumber ? { release_number: releaseNumber } : {}),
                        job_name: jobName,
                        requested_by_id: requestedById,
                        needed_by: neededBy || null,
                        notes: notes || null,
                        ...notify,
                        items: manualItems
                    })
                });

                if (response.ok) {
                    const data = await response.json();
                    let message = `✅ Manual reservation created successfully!\n\nJob: ${data.reservation.job_number}-${data.reservation.release_number}\nStatus: ${data.reservation.status_label}\nItems: ${data.items.length}`;

                    if (data.warnings && data.warnings.length > 0) {
                        message += '\n\n⚠️ Warnings:\n';
                        data.warnings.forEach(w => {
                            message += `- ${w.message}\n`;
                        });
                    }

                    alert(message);
                    closeModal('manualReservationModal');
                    loadReservations();
                } else {
                    const error = await response.json();
                    alert('Error: ' + (error.message || error.error));
                    if (error.details) {
                        console.error('Error details:', error.details);
                    }
                }
            } catch (error) {
                console.error('Error creating manual reservation:', error);
                alert('Error creating manual reservation: ' + error.message);
            }
        }
    </script>
@endsection
