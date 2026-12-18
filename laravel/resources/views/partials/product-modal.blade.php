{{-- Shared product view/edit modal and all supporting JavaScript --}}
{{-- Include this partial on any page that needs the product details modal --}}

  <style>
    #viewProductModal #productTabs { position: sticky; top: -1rem; z-index: 5; background: var(--tblr-modal-bg, var(--tblr-bg-surface)); padding-top: .5rem; margin-top: -.5rem; }
    #viewProductModal .pm-strip { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; padding: .5rem .75rem; margin-bottom: 1rem; border: 1px solid var(--tblr-border-color); border-radius: var(--tblr-border-radius); background: var(--tblr-bg-surface-secondary); }
    #viewProductModal .pm-strip .pm-stat { display: flex; align-items: baseline; gap: .4rem; }
    #viewProductModal .pm-strip .n { font-size: 1.15rem; font-weight: 600; line-height: 1; }
    #viewProductModal .pm-strip .l { font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; color: var(--tblr-secondary-color); }
    #viewProductModal .pm-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: .75rem; }
    #viewProductModal .pm-toolbar h4 { margin: 0; }
  </style>

  <div class="modal modal-blur fade" id="viewProductModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title text-truncate" id="viewProductModalTitle">Product Details</h5>
          <button class="btn btn-primary btn-sm ms-auto me-2" id="editProductBtn" onclick="toggleEditMode()" data-permission="inventory.edit">
            <i class="ti ti-edit me-1"></i>Edit
          </button>
          <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <!-- Tabs -->
          <ul class="nav nav-tabs mb-3" id="productTabs" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active" id="details-tab" data-bs-toggle="tab" data-bs-target="#details" type="button" role="tab">
                <i class="ti ti-info-circle me-1"></i>Details
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="locations-tab" data-bs-toggle="tab" data-bs-target="#locations" type="button" role="tab">
                <i class="ti ti-map-pin me-1"></i>Locations <span class="badge text-bg-primary ms-1" id="locationsCount">0</span>
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="reservations-tab" data-bs-toggle="tab" data-bs-target="#reservations" type="button" role="tab">
                <i class="ti ti-clipboard-check me-1"></i>Reservations <span class="badge text-bg-warning ms-1" id="reservationsCount">0</span>
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="activity-tab" data-bs-toggle="tab" data-bs-target="#activity" type="button" role="tab">
                <i class="ti ti-history me-1"></i>Activity
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="configurator-tab" data-bs-toggle="tab" data-bs-target="#configurator" type="button" role="tab">
                <i class="ti ti-box-model me-1"></i>Configurator <span class="badge text-bg-info ms-1" id="bomCount">0</span>
              </button>
            </li>
          </ul>

          <!-- Tab Content -->
          <div class="tab-content" id="productTabContent">
            <!-- Details Tab -->
            <div class="tab-pane fade show active" id="details" role="tabpanel">
              <div id="productDetailsView"></div>
              <div id="productEditForm" style="display: none;"></div>
            </div>

            <!-- Locations Tab -->
            <div class="tab-pane fade" id="locations" role="tabpanel">
              <div class="mb-3">
                <div class="pm-toolbar">
                  <h4>Inventory Locations</h4>
                  <div class="ms-auto d-flex flex-wrap gap-2">
                    <button class="btn btn-sm btn-warning" onclick="showIssueToJobForm()" data-permission="inventory.adjust">
                      <i class="ti ti-package-export me-1"></i>Issue to Job
                    </button>
                    <button class="btn btn-sm btn-outline-primary" onclick="showTransferForm()" data-permission="inventory.adjust">
                      <i class="ti ti-arrows-transfer-down me-1"></i>Transfer
                    </button>
                    <button class="btn btn-sm btn-primary" onclick="showAddLocationForm()" data-permission="inventory.edit">
                      <i class="ti ti-plus me-1"></i>Add Location
                    </button>
                  </div>
                </div>

                <!-- Location Statistics -->
                <div class="pm-strip" id="locationStatsCards">
                  <div class="pm-stat"><span class="n" id="statTotalLocations">-</span><span class="l">Locations</span></div>
                  <div class="pm-stat"><span class="n" id="statTotalQuantity">-</span><span class="l">Quantity</span></div>
                  <div class="pm-stat" title="Held by open job reservations, across all locations"><span class="n" id="statTotalCommitted">-</span><span class="l">Committed</span></div>
                  <div class="pm-stat" title="Quantity less what open job reservations hold"><span class="n text-success" id="statTotalAvailable">-</span><span class="l">Available</span></div>
                </div>

                <!-- Add/Edit Location Form (Hidden by default) -->
                <div class="card mb-3" id="locationFormCard" style="display: none;">
                  <div class="card-header">
                    <h4 class="card-title mb-0" id="locationFormTitle">Add Location</h4>
                  </div>
                  <div class="card-body">
                    <form id="locationForm">
                      <input type="hidden" id="locationId" name="location_id">
                      <input type="hidden" id="storageLocationId" name="storage_location_id">
                      <div class="row mb-3">
                        <div class="col-md-6">
                          <label class="form-label required">Storage Location</label>
                          <div class="position-relative">
                            <input type="text" class="form-control" id="storageLocationSelect" autocomplete="off"
                                   placeholder="Type to search locations..." oninput="searchStorageLocations(this.value)"
                                   onfocus="searchStorageLocations(this.value)" onkeydown="storageLocationKeydown(event)">
                            <div class="list-group position-absolute w-100 shadow" id="storageLocationResults"
                                 style="display:none; z-index:1060; max-height:260px; overflow-y:auto;"></div>
                          </div>
                          <small class="form-text">Start typing a name, code or path, then pick a match</small>
                        </div>
                        <div class="col-md-3">
                          <label class="form-label required">Quantity</label>
                          <input type="number" class="form-control" id="locationQuantity" name="quantity" min="0" required>
                        </div>
                      </div>
                      <div class="row mb-3">
                        <div class="col-md-6">
                          <label class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="locationPrimary" name="is_primary">
                            <span class="form-check-label">Set as Primary Location</span>
                          </label>
                        </div>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" id="locationNotes" name="notes" rows="2" placeholder="Optional notes about this location"></textarea>
                      </div>
                      <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary" id="saveLocationBtn">
                          <i class="ti ti-check me-1"></i>Save Location
                        </button>
                        <button type="button" class="btn btn-link" onclick="hideLocationForm()">Cancel</button>
                      </div>
                    </form>
                  </div>
                </div>

                <!-- Locations List -->
                <div class="card">
                  <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                      <thead>
                        <tr>
                          <th>Location</th>
                          <th class="text-end">Quantity</th>
                          <th>Distribution</th>
                          <th>Status</th>
                          <th class="w-1"></th>
                        </tr>
                      </thead>
                      <tbody id="locationsTableBody">
                        <tr>
                          <td colspan="5" class="text-center text-muted py-5">
                            <i class="ti ti-map-pin" style="font-size: 2rem;"></i>
                            <p class="mb-0">No locations added yet</p>
                            <button class="btn btn-sm btn-primary mt-2" onclick="showAddLocationForm()">Add First Location</button>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>

                <!-- Transfer Modal -->
                <div class="card mt-3" id="transferCard" style="display: none;">
                  <div class="card-header">
                    <h4 class="card-title mb-0">Transfer Inventory</h4>
                  </div>
                  <div class="card-body">
                    <form id="transferForm">
                      <div class="row mb-3">
                        <div class="col-md-5">
                          <label class="form-label required">From Location</label>
                          <select class="form-select" id="transferFrom" name="from_location_id" required data-sort>
                            <option value="">Select source...</option>
                          </select>
                          <small class="text-muted" id="transferFromAvailable"></small>
                        </div>
                        <div class="col-md-2 text-center d-flex align-items-center justify-content-center">
                          <i class="ti ti-arrow-right" style="font-size: 2rem;"></i>
                        </div>
                        <div class="col-md-5">
                          <label class="form-label required">To Location</label>
                          <select class="form-select" id="transferTo" name="to_location_id" required data-sort>
                            <option value="">Select destination...</option>
                          </select>
                        </div>
                      </div>
                      <div class="row mb-3">
                        <div class="col-md-4">
                          <label class="form-label required">Quantity to Transfer</label>
                          <input type="number" class="form-control" id="transferQuantity" name="quantity" min="1" required>
                        </div>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <input type="text" class="form-control" id="transferNotes" name="notes" placeholder="Optional transfer notes">
                      </div>
                      <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                          <i class="ti ti-arrows-transfer-down me-1"></i>Transfer
                        </button>
                        <button type="button" class="btn btn-link" onclick="hideTransferForm()">Cancel</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
            </div>

            <!-- Reservations Tab -->
            <div class="tab-pane fade" id="reservations" role="tabpanel">
              <div class="mb-3">
                <div class="pm-toolbar">
                  <h4>Job Reservations</h4>
                  <button class="btn btn-sm btn-primary ms-auto" onclick="showAddReservationForm()" data-permission="orders.create">
                    <i class="ti ti-plus me-1"></i>Reserve Inventory
                  </button>
                </div>

                <!-- Reservation Statistics -->
                <div class="pm-strip">
                  <div class="pm-stat"><span class="n" id="statActiveReservations">-</span><span class="l">Active</span></div>
                  <div class="pm-stat"><span class="n" id="statQuantityCommitted">-</span><span class="l">Committed</span></div>
                  <div class="pm-stat"><span class="n text-success" id="statATP">-</span><span class="l">ATP</span></div>
                  <div class="pm-stat"><span class="n text-danger" id="statOverdueReservations">-</span><span class="l">Overdue</span></div>
                  <div class="pm-stat"><span class="n text-warning" id="statUpcomingReservations">-</span><span class="l">Due this week</span></div>
                </div>

                <!-- Add/Edit Reservation Form (Hidden by default) -->
                <div class="card mb-3" id="reservationFormCard" style="display: none;">
                  <div class="card-header">
                    <h4 class="card-title mb-0" id="reservationFormTitle">Reserve Inventory</h4>
                  </div>
                  <div class="card-body">
                    <form id="reservationForm">
                      <input type="hidden" id="reservationId" name="reservation_id">
                      <div class="row mb-3">
                        <div class="col-md-6">
                          <label class="form-label required">Job Number</label>
                          <input type="text" class="form-control" id="reservationJobNumber" name="job_number" placeholder="e.g., JOB-2024-001" required list="existingJobs">
                          <datalist id="existingJobs" data-sort></datalist>
                        </div>
                        <div class="col-md-6">
                          <label class="form-label">Job Name</label>
                          <input type="text" class="form-control" id="reservationJobName" name="job_name" placeholder="Optional job description">
                        </div>
                      </div>
                      <div class="row mb-3">
                        <div class="col-md-4">
                          <label class="form-label required">Quantity to Reserve</label>
                          <input type="number" class="form-control" id="reservationQuantity" name="quantity_reserved" min="1" required>
                          <small class="text-muted" id="availableForReservation"></small>
                        </div>
                        <div class="col-md-4">
                          <label class="form-label required">Reserved Date</label>
                          <input type="date" class="form-control" id="reservationDate" name="reserved_date" required>
                        </div>
                        <div class="col-md-4">
                          <label class="form-label">Required Date</label>
                          <input type="date" class="form-control" id="reservationRequiredDate" name="required_date">
                        </div>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" id="reservationNotes" name="notes" rows="2" placeholder="Optional notes about this reservation"></textarea>
                      </div>
                      <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary" id="saveReservationBtn">
                          <i class="ti ti-check me-1"></i>Reserve
                        </button>
                        <button type="button" class="btn btn-link" onclick="hideReservationForm()">Cancel</button>
                      </div>
                    </form>
                  </div>
                </div>

                <!-- Reservations List -->
                <div class="card">
                  <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="reservationFilterTabs">
                      <li class="nav-item">
                        <a class="nav-link active" href="#" data-filter="all" onclick="filterReservations('all'); return false;">All</a>
                      </li>
                      <li class="nav-item">
                        <a class="nav-link" href="#" data-filter="active" onclick="filterReservations('active'); return false;">Active</a>
                      </li>
                      <li class="nav-item">
                        <a class="nav-link" href="#" data-filter="fulfilled" onclick="filterReservations('fulfilled'); return false;">Fulfilled</a>
                      </li>
                      <li class="nav-item">
                        <a class="nav-link" href="#" data-filter="cancelled" onclick="filterReservations('cancelled'); return false;">Cancelled</a>
                      </li>
                    </ul>
                  </div>
                  <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                      <thead>
                        <tr>
                          <th>Job #</th>
                          <th>Reserved</th>
                          <th>Required</th>
                          <th class="text-end">Qty</th>
                          <th class="text-end">Fulfilled</th>
                          <th class="text-end">Remaining</th>
                          <th>Status</th>
                          <th class="w-1"></th>
                        </tr>
                      </thead>
                      <tbody id="reservationsTableBody">
                        <tr>
                          <td colspan="8" class="text-center text-muted py-5">
                            <i class="ti ti-clipboard-check" style="font-size: 2rem;"></i>
                            <p class="mb-0">No reservations yet</p>
                            <button class="btn btn-sm btn-primary mt-2" onclick="showAddReservationForm()">Reserve First Item</button>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>

            <!-- Activity Tab -->
            <div class="tab-pane fade" id="activity" role="tabpanel">
              <div class="pm-toolbar">
                <h4>Activity History</h4>
                <select class="form-select form-select-sm ms-auto" style="width:auto" id="activityTypeFilter" onchange="loadProductActivity(currentProductId)">
                  <option value="">All Types</option>
                  <option value="receipt">Receipts</option>
                  <option value="shipment">Shipments</option>
                  <option value="adjustment">Adjustments</option>
                  <option value="transfer">Transfers</option>
                  <option value="return">Returns</option>
                  <option value="cycle_count">Cycle Counts</option>
                </select>
                <button class="btn btn-sm btn-primary" onclick="exportProductTransactions(currentProductId)">
                  <i class="ti ti-download me-1"></i>Export
                </button>
              </div>

              <div class="loading" id="activityLoading" style="display: none;">
                <div class="text-muted">Loading activity...</div>
              </div>

              <div id="activityContent">
                <div class="table-responsive">
                  <table class="table table-sm table-vcenter">
                    <thead>
                      <tr>
                        <th class="sortable-activity" data-col="transaction_date" style="cursor:pointer;">Date <span class="activity-sort-icon" data-col="transaction_date"></span></th>
                        <th class="sortable-activity" data-col="type" style="cursor:pointer;">Type <span class="activity-sort-icon" data-col="type"></span></th>
                        <th class="text-end sortable-activity" data-col="quantity" style="cursor:pointer;">Quantity <span class="activity-sort-icon" data-col="quantity"></span></th>
                        <th class="text-end sortable-activity" data-col="quantity_before" style="cursor:pointer;">Before <span class="activity-sort-icon" data-col="quantity_before"></span></th>
                        <th class="text-end sortable-activity" data-col="quantity_after" style="cursor:pointer;">After <span class="activity-sort-icon" data-col="quantity_after"></span></th>
                        <th class="sortable-activity" data-col="reference_number" style="cursor:pointer;">Reference <span class="activity-sort-icon" data-col="reference_number"></span></th>
                        <th>User</th>
                        <th>Notes</th>
                      </tr>
                    </thead>
                    <tbody id="activityTableBody">
                      <tr>
                        <td colspan="8" class="text-center text-muted">No activity records</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

            <!-- Configurator Tab -->
            <div class="tab-pane fade" id="configurator" role="tabpanel">
              <!-- Physical Specs (shared across finish variants) -->
              <div class="mb-4">
                <h4 class="mb-1"><i class="ti ti-ruler-3 me-2"></i>Physical Specs</h4>
                <p class="text-muted mb-3">Stock length and weight don't change with finish/color — saving here updates every product sharing this part number.</p>
                <div class="row g-2 align-items-end">
                  <div class="col-md-3">
                    <label class="form-label">Stock Length (in)</label>
                    <input type="number" step="0.0001" min="0" class="form-control" id="configuratorLength">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Weight per Inch (lb)</label>
                    <input type="number" step="0.0001" min="0" class="form-control" id="configuratorWeightPerInch">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Face Width (in)</label>
                    <input type="number" step="0.0001" min="0" class="form-control" id="configuratorWidth" title="Jamb / vertical face width — used by the sill quarter-point report (blank = 2&quot; default)">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label"><strong>Dimensions</strong></label>
                    <div id="configuratorDimensions" class="text-muted">-</div>
                  </div>
                  <div class="col-auto">
                    <button type="button" class="btn btn-primary" onclick="saveConfiguratorSpecs()" data-permission="inventory.edit">
                      <i class="ti ti-device-floppy me-1"></i>Save
                    </button>
                  </div>
                  <div class="col-12">
                    <label class="form-check">
                      <input class="form-check-input" type="checkbox" id="configuratorIsLengthBased">
                      <span class="form-check-label">Length-based (sold/stocked in fixed-length sticks) — when reserved from a cut length, rounds up to the next 1/10th of the Stock Length above.</span>
                    </label>
                  </div>
                </div>
                <div class="row g-2 align-items-end mt-2">
                  <div class="col-12">
                    <label class="form-check form-switch">
                      <input class="form-check-input" type="checkbox" id="configuratorDropRack" onchange="toggleDropRackFields()">
                      <span class="form-check-label"><strong>Drop Rack</strong> — Cut Flow racks the offcut from each stick (tagged to the nearest 5" below) instead of scrapping it.</span>
                    </label>
                  </div>
                  <div class="col-md-3 drop-rack-field d-none">
                    <label class="form-label">Min Drop (in)</label>
                    <input type="number" step="0.0001" min="0" class="form-control" id="configuratorMinDropLength" placeholder="e.g. 72">
                    <div class="form-text">Shorter than this is scrapped.</div>
                  </div>
                  <div class="col-md-3 drop-rack-field d-none">
                    <label class="form-label">Min Split (in)</label>
                    <input type="number" step="0.0001" min="0" class="form-control" id="configuratorDropMinSplit" placeholder="e.g. 120">
                    <div class="form-text">Piece cut off an oversized drop. Leave blank (with Max Drop) to never cut drops.</div>
                  </div>
                  <div class="col-md-3 drop-rack-field d-none">
                    <label class="form-label">Max Drop (in)</label>
                    <input type="number" step="0.0001" min="0" class="form-control" id="configuratorDropMaxLength" placeholder="e.g. 144">
                    <div class="form-text">Longer than this gets split.</div>
                  </div>
                </div>
                <div class="mt-2 small text-muted" id="configuratorLinkedVariants"></div>
              </div>

              <!-- Door/Frame Catalog usage (reverse lookup by part_number) -->
              <div class="mb-4">
                <h4 class="mb-1"><i class="ti ti-door me-2"></i>Used in Door/Frame Catalog</h4>
                <p class="text-muted mb-2">Configurator catalog rows referencing this part number.</p>
                <div id="doorCatalogUsage" class="small text-muted">-</div>
              </div>

              <hr>

              <!-- BOM (Required Parts) -->
              <div class="mb-3">
                <div class="row g-2 align-items-center">
                  <div class="col">
                    <h4 class="mb-0"><i class="ti ti-list-details me-2"></i>Bill of Materials (BOM)</h4>
                    <p class="text-muted mb-0">Parts required to build this product</p>
                  </div>
                  <div class="col-auto">
                    <button class="btn btn-sm btn-primary" onclick="showAddRequiredPartForm()" data-permission="inventory.edit">
                      <i class="ti ti-plus me-1"></i>Add Part
                    </button>
                    <button class="btn btn-sm btn-info" onclick="checkBOMAvailability(currentProductId)" data-permission="inventory.view">
                      <i class="ti ti-check me-1"></i>Check Availability
                    </button>
                    <button class="btn btn-sm btn-secondary" onclick="explodeBOM(currentProductId)" data-permission="inventory.view">
                      <i class="ti ti-sitemap me-1"></i>Explode BOM
                    </button>
                  </div>
                </div>
              </div>

              <!-- Add Required Part Form (Hidden by default) -->
              <div class="card mb-3" id="addRequiredPartForm" style="display: none;">
                <div class="card-header">
                  <h5 class="card-title mb-0">Add Required Part</h5>
                </div>
                <div class="card-body">
                  <form id="requiredPartForm">
                    <input type="hidden" id="requiredPartId">
                    <div class="row mb-3">
                      <div class="col-md-6">
                        <label class="form-label required">Part/Product</label>
                        <select class="form-select" id="requiredProductId" required data-sort>
                          <option value="">Search and select...</option>
                        </select>
                        <small class="form-text">Select the part needed</small>
                      </div>
                      <div class="col-md-3">
                        <label class="form-label required">Quantity</label>
                        <input type="number" class="form-control" id="requiredQuantity" step="0.01" min="0" required>
                        <small class="form-text">Quantity per unit</small>
                      </div>
                      <div class="col-md-3">
                        <label class="form-label">Sort Order</label>
                        <input type="number" class="form-control" id="requiredSortOrder" value="0">
                      </div>
                    </div>
                    <div class="row mb-3">
                      <div class="col-md-4">
                        <label class="form-label required">Finish Policy</label>
                        <select class="form-select" id="requiredFinishPolicy" required>
                          <option value="same_as_parent">Same as Parent</option>
                          <option value="specific">Specific Finish</option>
                          <option value="any">Any Finish</option>
                        </select>
                      </div>
                      <div class="col-md-4" id="specificFinishGroup" style="display: none;">
                        <label class="form-label">Specific Finish</label>
                        <select class="form-select" id="requiredSpecificFinish" data-sort>
                          <option value="">Select...</option>
                        </select>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label">Optional Part</label>
                        <div class="form-check form-switch mt-2">
                          <input class="form-check-input" type="checkbox" id="requiredIsOptional">
                          <label class="form-check-label" for="requiredIsOptional">Is Optional</label>
                        </div>
                      </div>
                    </div>
                    <div class="row mb-3">
                      <div class="col-md-12">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" id="requiredNotes" rows="2"></textarea>
                      </div>
                    </div>
                    <div class="row">
                      <div class="col-md-12">
                        <button type="button" class="btn" onclick="hideRequiredPartForm()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Part</button>
                      </div>
                    </div>
                  </form>
                </div>
              </div>

              <!-- BOM List -->
              <div class="loading" id="bomLoading" style="display: none;">
                <div class="text-muted">Loading BOM...</div>
              </div>

              <div id="bomContent">
                <div class="table-responsive">
                  <table class="table table-vcenter">
                    <thead>
                      <tr>
                        <th>Part SKU</th>
                        <th>Description</th>
                        <th class="text-end">Qty/Unit</th>
                        <th>Finish Policy</th>
                        <th>Optional</th>
                        <th>Notes</th>
                        <th class="w-1">Actions</th>
                      </tr>
                    </thead>
                    <tbody id="bomTableBody">
                      <tr>
                        <td colspan="7" class="text-center text-muted">No parts in BOM</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              <!-- Where Used -->
              <div class="mt-4">
                <h5 class="mb-3"><i class="ti ti-arrow-up me-2"></i>Where Used</h5>
                <div id="whereUsedContent">
                  <p class="text-muted">Loading where-used information...</p>
                </div>
              </div>
            </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-link" data-bs-dismiss="modal">Close</button>
          <div id="editProductFooterActions" style="display: none;" class="ms-auto d-flex gap-2">
            <button type="button" class="btn btn-link" onclick="cancelEditMode()">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="saveProductChanges()" data-permission="inventory.edit">
              <i class="ti ti-check me-1"></i>Save Changes
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
  <!-- Issue Material to Job Modal -->
  <div class="modal modal-blur fade" id="issueToJobModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Issue Material to Job</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="issueToJobForm">
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label fw-bold">Product</label>
              <p id="issueJobProductInfo" class="mb-0">-</p>
            </div>
            <div class="mb-3">
              <label class="form-label">Available Quantity</label>
              <p id="issueJobAvailable" class="text-success h3 mb-0">0</p>
            </div>
            <div class="mb-3">
              <label class="form-label required">Job Name</label>
              <input type="text" class="form-control" name="job_name" id="issueJobName" placeholder="Enter job name or number" required>
              <small class="form-text">Enter the job name or number this material is being issued to</small>
            </div>
            <div class="mb-3">
              <label class="form-label required">Quantity to Issue</label>
              <input type="number" class="form-control" name="quantity" id="issueJobQuantity" placeholder="0" min="1" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Notes (Optional)</label>
              <textarea class="form-control" name="notes" id="issueJobNotes" rows="2" placeholder="Additional notes..."></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-warning" id="issueJobBtn">
              <i class="ti ti-package-export me-1"></i>
              Issue Material
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
@push('scripts')
  <script>
    // Config data — populated by loadConfigurations() on pages that call it,
    // or lazy-loaded inside renderEditForm on pages that don't.
    let categories = [];
    let finishCodes = [];
    let unitOfMeasures = [];
    let suppliers = [];

    /** Committed eaches from open reservations, live: on hand less available (the stored column can lag). */
    function committedEachesOf(product) {
      return Math.round(((Number(product.quantity_on_hand) || 0) - (Number(product.quantity_available) || 0)) * 10) / 10;
    }

    function formatCommittedDisplay(product, linkable = true) {
      const committedEaches = committedEachesOf(product);
      const packSize = product.pack_size || 1;
      // Packs needed to cover the committed eaches (rounded up), as the inventory list computes them.
      const committedPacks = product.quantity_committed_packs ?? Math.ceil(committedEaches / packSize);
      const hasPackSize = packSize > 1;
      const countingUnit = product.counting_unit || 'EA';

      if (committedEaches === 0) {
        return hasPackSize ? '0 packs' : '0';
      }

      let display;
      let title;

      if (hasPackSize) {
        // Show packs with eaches in tooltip
        const packLabel = committedPacks === 1 ? 'pack' : 'packs';
        display = `${committedPacks.toLocaleString()} ${packLabel}`;
        title = `${committedEaches.toLocaleString()} eaches total (${packSize} per pack)`;
      } else {
        display = committedEaches.toLocaleString();
        title = `${committedEaches.toLocaleString()} ${countingUnit}`;
      }

      if (linkable && committedEaches > 0) {
        return `<a href="#" class="text-decoration-none" onclick="viewProductReservations(${product.id}); return false;" title="${title}">${display}</a>`;
      }

      return `<span title="${title}">${display}</span>`;
    }

    /**
     * Format on-hand quantity display
     * Shows full packs if product has pack_size > 1, with eaches in tooltip
     */
    function formatOnHandDisplay(product) {
      const onHandEaches = Math.floor(Number(product.quantity_on_hand) || 0); // whole units only; stored value keeps fractions
      const onHandPacks = product.quantity_on_hand_packs || onHandEaches;
      const packSize = product.pack_size || 1;
      const hasPackSize = packSize > 1;

      if (hasPackSize) {
        const packLabel = onHandPacks === 1 ? 'pack' : 'packs';
        const title = `${onHandEaches.toLocaleString()} eaches total (${packSize} per pack)`;
        return `<span title="${title}">${onHandPacks.toLocaleString()} ${packLabel}</span>`;
      }

      return onHandEaches.toLocaleString();
    }

    /**
     * Format available quantity display
     * Shows available packs if product has pack_size > 1
     * Available packs = on-hand packs - committed packs (can be 0 or negative)
     */
    function formatAvailableDisplay(product) {
      const availableEaches = product.quantity_available || 0;
      const packSize = product.pack_size || 1;
      const hasPackSize = packSize > 1;

      if (hasPackSize) {
        // Calculate available packs: on-hand full packs minus committed packs needed
        // Use nullish coalescing (??) to properly handle 0 values
        const onHandPacks = product.quantity_on_hand_packs ?? Math.floor((product.quantity_on_hand || 0) / packSize);
        const committedPacks = product.quantity_committed_packs ?? Math.ceil(committedEachesOf(product) / packSize);
        const availablePacks = product.quantity_available_packs ?? Math.max(0, onHandPacks - committedPacks);
        const packLabel = availablePacks === 1 ? 'pack' : 'packs';
        const title = `${availableEaches.toLocaleString()} eaches available (${onHandPacks} on hand - ${committedPacks} committed)`;
        return `<span title="${title}">${availablePacks.toLocaleString()} ${packLabel}</span>`;
      }

      return availableEaches.toLocaleString();
    }

    function getStatusBadge(status, onOrderQty = 0) {
      const badges = {
        'in_stock':     '<span class="badge text-bg-success status-badge">In Stock</span>',
        'low':          '<span class="badge text-bg-warning status-badge">Low Stock</span>',
        'very_low':     '<span class="badge text-bg-orange status-badge">Very Low</span>',
        'critical':     '<span class="badge text-bg-danger status-badge">Critical</span>',
        'out_of_stock': '<span class="badge text-bg-dark status-badge">Out of Stock</span>',
        'on_order':     '<span class="badge text-bg-info status-badge">On Order</span>'
      };
      let badge = badges[status] || badges['in_stock'];

      // Add a secondary "On Order" indicator when there's pending PO quantity that
      // the primary status doesn't already convey.
      if (status !== 'on_order' && onOrderQty && onOrderQty > 0) {
        badge += ` <span class="badge text-bg-info status-badge" title="${onOrderQty} on order">On Order</span>`;
      }

      return badge;
    }
    let currentProductId = null;
    let currentProductLocations = [];

    // View product and open reservations tab directly
    async function viewProductReservations(id) {
      await viewProduct(id);
      // Switch to reservations tab after modal opens
      setTimeout(() => {
        const reservationsTab = document.getElementById('reservations-tab');
        if (reservationsTab) {
          reservationsTab.click();
        }
      }, 100);
    }

    async function viewProduct(id) {
      resetProductModal();
      try {
        currentProductId = id;
        const response = await apiCall(`/products/${id}`);
        const product = await response.json();

        // Set modal title
        document.getElementById('viewProductModalTitle').textContent = `${product.sku} - ${product.description}`;

        // Populate details tab
        const onOrderQty = product.on_order_qty || 0;
        // Mirror model's needsReorder(): trigger when available + on_order <= reorder_point
        const needsReorder = product.reorder_point && (product.quantity_available + onOrderQty) <= product.reorder_point;
        const daysUntilStockout = product.days_until_stockout;
        const suggestedOrderQty = product.suggested_order_qty || 0;

        document.getElementById('productDetailsView').innerHTML = `
          <!-- Header: identity + status -->
          <div class="d-flex align-items-start gap-3 mb-3">
            ${product.photo_url ? `
              <div class="flex-shrink-0">
                <img src="${product.photo_url}" alt="Product photo" class="rounded" style="width:80px;height:80px;object-fit:contain;border:1px solid var(--tblr-border-color);padding:3px;">
                <div class="text-center mt-1">
                  <a href="#" class="text-muted small" onclick="event.preventDefault();triggerProductPhotoUpload(${product.id})"><i class="ti ti-photo-edit"></i> Change</a>
                </div>
                <input type="file" id="productPhotoInput_${product.id}" accept="image/*" style="display:none" onchange="uploadProductPhoto(${product.id}, this)">
              </div>
            ` : `
              <div class="flex-shrink-0 text-center" style="width:80px;">
                <div class="rounded d-flex align-items-center justify-content-center text-muted" style="width:80px;height:80px;border:1px dashed var(--tblr-border-color);background:var(--tblr-bg-surface-secondary);">
                  <i class="ti ti-photo" style="font-size:1.5rem;"></i>
                </div>
                <a href="#" class="text-muted small" onclick="event.preventDefault();triggerProductPhotoUpload(${product.id})"><i class="ti ti-upload"></i> Upload</a>
                <input type="file" id="productPhotoInput_${product.id}" accept="image/*" style="display:none" onchange="uploadProductPhoto(${product.id}, this)">
              </div>
            `}
            <div class="flex-grow-1">
              <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <span class="fw-bold fs-5">${escapeHtml(product.sku)}</span>
                ${getStatusBadge(product.status, product.on_order_qty)}
                ${product.categories && product.categories.length > 0
                  ? product.categories.map(c => `<span class="badge text-bg-info">${escapeHtml(c.name)}</span>`).join('')
                  : ''}
              </div>
              <div class="text-body-secondary mb-1">${escapeHtml(product.description)}</div>
              ${product.long_description ? `<div class="text-muted small">${product.long_description}</div>` : ''}
              <div class="mt-1 small text-muted">
                ${product.part_number ? `Part #: <strong class="text-body">${escapeHtml(product.part_number)}</strong>` : ''}
                ${product.part_number && product.finish ? ' &nbsp;·&nbsp; ' : ''}
                ${product.finish ? `Finish: <strong class="text-body">${product.finish}${product.finish_name ? ' – ' + product.finish_name : ''}</strong>` : ''}
              </div>
            </div>
          </div>

          <!-- Inventory quantities -->
          <div class="row g-2 mb-3">
            <div class="col-6 col-md-3">
              <div class="card card-sm">
                <div class="card-body py-2 px-3">
                  <div class="subheader">On Hand${product.pack_size > 1 ? ' (packs)' : ''}</div>
                  <div class="h3 mb-0">${formatOnHandDisplay(product)}</div>
                  ${product.pack_size > 1 ? `<div class="text-muted small">${Math.floor(Number(product.quantity_on_hand) || 0).toLocaleString()} ea</div>` : ''}
                </div>
              </div>
            </div>
            <div class="col-6 col-md-3">
              <div class="card card-sm">
                <div class="card-body py-2 px-3">
                  <div class="subheader">Committed</div>
                  <div class="h3 mb-0">${formatCommittedDisplay(product, false)}</div>
                  ${product.pack_size > 1 ? `<div class="text-muted small">${committedEachesOf(product).toLocaleString()} ea</div>` : ''}
                </div>
              </div>
            </div>
            <div class="col-6 col-md-3">
              <div class="card card-sm">
                <div class="card-body py-2 px-3">
                  <div class="subheader">Available</div>
                  <div class="h3 mb-0 text-success">${formatAvailableDisplay(product)}</div>
                  ${product.pack_size > 1 ? `<div class="text-muted small">${(product.quantity_available ?? 0).toLocaleString()} ea</div>` : ''}
                </div>
              </div>
            </div>
            <div class="col-6 col-md-3">
              <div class="card card-sm">
                <div class="card-body py-2 px-3">
                  <div class="subheader">On Order</div>
                  <div class="h3 mb-0">${(product.on_order_qty ?? 0).toLocaleString()}</div>
                </div>
              </div>
            </div>
          </div>

          ${needsReorder ? `
            <div class="alert alert-warning mb-3">
              <h4 class="alert-title"><i class="ti ti-alert-triangle me-2"></i>Reorder Alert</h4>
              <p class="mb-0">
                Available <strong>${product.quantity_available}</strong>${onOrderQty > 0 ? ` + ${onOrderQty} on order` : ''} is at or below reorder point of <strong>${product.reorder_point}</strong>.
                ${suggestedOrderQty > 0 ? `<strong>Suggested order: ${suggestedOrderQty} ${product.pack_size > 1 ? 'eaches' : 'units'}.</strong>` : ''}
              </p>
            </div>
          ` : ''}
          ${daysUntilStockout && daysUntilStockout <= 30 ? `
            <div class="alert alert-${daysUntilStockout <= 7 ? 'danger' : 'info'} mb-3">
              <h4 class="alert-title"><i class="ti ti-clock-exclamation me-2"></i>Stockout Warning</h4>
              <p class="mb-0">Estimated stockout in <strong>${daysUntilStockout} days</strong> at current usage rate.</p>
            </div>
          ` : ''}

          <!-- Details grid -->
          <div class="row g-3">
            <!-- Pricing -->
            <div class="price-only col-md-6">
              <div class="card card-sm h-100">
                <div class="card-header py-2"><strong>Pricing</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-6">
                      <div class="text-muted small">List Price</div>
                      <div><span class="${canViewPricing() ? 'price-visible' : 'price-masked'}" aria-label="${canViewPricing() ? '' : 'Price hidden'}">${formatPrice(product.unit_cost)}</span></div>
                    </div>
                    <div class="col-6">
                      <div class="text-muted small">Net Price</div>
                      <div><span class="${canViewPricing() ? 'price-visible' : 'price-masked'}" aria-label="${canViewPricing() ? '' : 'Price hidden'}">${product.net_cost ? formatPrice(product.net_cost) : (canViewPricing() ? 'Not set' : formatPrice(null))}</span></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <!-- Supplier -->
            <div class="col-md-6">
              <div class="card card-sm h-100">
                <div class="card-header py-2"><strong>Supplier</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-5">
                      <div class="text-muted small">Supplier</div>
                      <div>${product.supplier ? product.supplier.name : '-'}</div>
                    </div>
                    <div class="col-4">
                      <div class="text-muted small">Supplier SKU</div>
                      <div>${product.supplier_sku || '-'}</div>
                    </div>
                    <div class="col-3">
                      <div class="text-muted small">Lead Time</div>
                      <div>${product.lead_time_days ? product.lead_time_days + 'd' : '-'}</div>
                    </div>
                    <div class="col-12">
                      <div class="text-muted small">Cost Code</div>
                      <div>${product.cost_code || '-'}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <!-- Stock management -->
            <div class="col-md-6">
              <div class="card card-sm h-100">
                <div class="card-header py-2"><strong>Stock Management</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-3">
                      <div class="text-muted small">Min</div>
                      <div>${product.minimum_quantity ?? '-'}</div>
                    </div>
                    <div class="col-3">
                      <div class="text-muted small">Max</div>
                      <div>${product.maximum_quantity || '-'}</div>
                    </div>
                    <div class="col-3">
                      <div class="text-muted small">Reorder Pt.</div>
                      <div>${product.reorder_point || '-'}</div>
                    </div>
                    <div class="col-3">
                      <div class="text-muted small">Safety Stock</div>
                      <div>${product.safety_stock || '-'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Avg Daily Use</div>
                      <div>${product.average_daily_use || '-'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Last Counted</div>
                      <div>${product.last_count
                        ? `${new Date(product.last_count.at).toLocaleDateString()} <span class="text-muted small">${escapeHtml([product.last_count.by, product.last_count.session].filter(Boolean).join(' · '))}</span>`
                        : '<span class="badge bg-orange-lt">Never</span>'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Type</div>
                      <div>${product.nonsof ? '<span class="badge text-bg-secondary">Boneyard</span>' : '<span class="badge text-bg-success">Stock</span>'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Door Shim</div>
                      <div>${product.cp_part ? '<span class="badge text-bg-info">Door Shim</span>' : '<span class="badge text-bg-secondary">No</span>'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Shared Component</div>
                      <div>${product.is_shared ? '<span class="badge text-bg-purple">Shared</span>' : '<span class="badge text-bg-secondary">No</span>'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Special Order</div>
                      <div>${product.is_special_order ? '<span class="badge text-bg-purple">Special Order</span>' : '<span class="badge text-bg-secondary">No</span>'}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <!-- UOM -->
            <div class="col-md-6">
              <div class="card card-sm h-100">
                <div class="card-header py-2"><strong>Unit of Measure</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-6">
                      <div class="text-muted small">Stock UOM</div>
                      <div>${product.unit_of_measure}${product.uom_name ? ' – ' + product.uom_name : ''}</div>
                    </div>
                    <div class="col-3">
                      <div class="text-muted small">Pack Size</div>
                      <div>${product.pack_size || 1}</div>
                    </div>
                    <div class="col-3">
                      <div class="text-muted small">Min Order</div>
                      <div>${product.min_order_qty || '-'}</div>
                    </div>
                    <div class="col-6 mt-2">
                      <div class="text-muted small">Order Multiple</div>
                      <div>${product.order_multiple || '-'}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        `;

        // Load locations and reservations
        await loadProductLocations(id);
        await loadProductReservations(id);
        await loadProductActivity(id);
        await loadProductBOM(id);

        // Populate configurator settings
        const dimensions = [];
        if (product.dimension_height) dimensions.push(`H: ${product.dimension_height}`);
        if (product.dimension_depth) dimensions.push(`D: ${product.dimension_depth}`);
        document.getElementById('configuratorDimensions').textContent = dimensions.length > 0 ? dimensions.join(', ') : '-';
        document.getElementById('configuratorLength').value = product.configurator_length ?? '';
        document.getElementById('configuratorWeightPerInch').value = product.configurator_weight_per_inch ?? '';
        document.getElementById('configuratorWidth').value = product.dimension_width ?? '';
        document.getElementById('configuratorMinDropLength').value = product.minimum_drop_length ?? '';
        document.getElementById('configuratorDropRack').checked = !!product.drop_rack_enabled;
        document.getElementById('configuratorDropMinSplit').value = product.drop_min_split ?? '';
        document.getElementById('configuratorDropMaxLength').value = product.drop_max_length ?? '';
        toggleDropRackFields();
        document.getElementById('configuratorIsLengthBased').checked = !!product.is_length_based;
        document.getElementById('configuratorLinkedVariants').textContent = '';
        if (product.part_number) {
          loadConfiguratorLinkedVariants(product.part_number, product.id);
        }
        loadDoorCatalogUsage(product.part_number);

        // Show modal
        showModal(document.getElementById('viewProductModal'));
      } catch (error) {
        console.error('Error loading product:', error);
        showNotification('Failed to load product details', 'danger');
      }
    }

    let currentProductData = null;
    let isEditMode = false;

    // Reset modal content completely — called on close and before each open
    function resetProductModal() {
      // Clear all content panes
      document.getElementById('productDetailsView').innerHTML = '';
      document.getElementById('productEditForm').innerHTML = '';

      // Reset edit mode state and buttons
      isEditMode = false;
      document.getElementById('editProductBtn').style.display = '';
      document.getElementById('editProductFooterActions').style.display = 'none';
      document.getElementById('productDetailsView').style.display = 'block';
      document.getElementById('productEditForm').style.display = 'none';

      // Reset tab back to Details
      const detailsTab = document.getElementById('details-tab');
      if (detailsTab && window.bootstrap) {
        window.bootstrap.Tab.getOrCreateInstance(detailsTab).show();
      }

      // Reset badge counts
      document.getElementById('locationsCount').textContent = '0';
      document.getElementById('reservationsCount').textContent = '0';
      document.getElementById('bomCount').textContent = '0';

      // Reset modal title
      document.getElementById('viewProductModalTitle').textContent = 'Product Details';
    }

    // Always reset on close — guards against dismissed-without-saving and stale data
    document.getElementById('viewProductModal').addEventListener('hidden.bs.modal', function () {
      resetProductModal();
    });

    async function toggleEditMode() {
      isEditMode = true;
      const detailsTabBtn = document.getElementById('details-tab');
      if (detailsTabBtn && window.bootstrap) window.bootstrap.Tab.getOrCreateInstance(detailsTabBtn).show();
      document.getElementById('editProductBtn').style.display = 'none';
      document.getElementById('productDetailsView').style.display = 'none';
      // Show form area with a spinner while data loads; Save button stays hidden until ready
      document.getElementById('productEditForm').style.display = 'block';
      document.getElementById('productEditForm').innerHTML =
        '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading…</div>';

      try {
        const response = await apiCall(`/products/${currentProductId}`);
        currentProductData = await response.json();
        await renderEditForm(currentProductData);
        // Only reveal Save/Cancel after the form is fully in the DOM
        document.getElementById('editProductFooterActions').style.display = 'flex';
      } catch (error) {
        console.error('Error loading product for edit:', error);
        showNotification('Failed to load product for editing', 'danger');
        cancelEditMode();
      }
    }

    function cancelEditMode() {
      isEditMode = false;
      document.getElementById('editProductBtn').style.display = '';
      document.getElementById('editProductFooterActions').style.display = 'none';
      document.getElementById('productDetailsView').style.display = 'block';
      document.getElementById('productEditForm').style.display = 'none';
    }

    async function renderEditForm(product) {
      // Store references to global config data before destructuring to avoid temporal dead zone
      const globalFinishes = finishCodes;
      const globalCategories = categories;
      const globalSuppliers = suppliers;
      const globalUoms = unitOfMeasures;

      // Load options for dropdowns - use cached data if available
      const [finishes, cats, sups, uoms] = await Promise.all([
        globalFinishes.length > 0 ? Promise.resolve(globalFinishes) :
          apiCall('/finish-codes').then(r => r.json()).then(data => Array.isArray(data) ? data : []).catch(() => []),
        globalCategories.length > 0 ? Promise.resolve(globalCategories) :
          apiCall('/categories-tree').then(r => r.json()).then(data => Array.isArray(data) ? data : []).catch(() => []),
        globalSuppliers.length > 0 ? Promise.resolve(globalSuppliers) :
          apiCall('/suppliers?per_page=all').then(r => r.json()).then(data => Array.isArray(data) ? data : (data.data || [])).catch(() => []),
        globalUoms.length > 0 ? Promise.resolve(globalUoms) :
          apiCall('/unit-of-measures').then(r => r.json()).then(data => Array.isArray(data) ? data : []).catch(() => [])
      ]);

      // Build hierarchical category options (tree format with indentation)
      const selectedCatIds = product.categories ? product.categories.map(c => c.id) : [];
      function buildCategoryOptions(nodes, level = 0) {
        return nodes.map(c => {
          const indent = '\u00A0'.repeat(level * 4);
          const selected = selectedCatIds.includes(c.id) ? 'selected' : '';
          const childOpts = c.children && c.children.length > 0 ? buildCategoryOptions(c.children, level + 1) : '';
          return `<option value="${c.id}" ${selected}>${indent}${escapeHtml(c.name)}</option>${childOpts}`;
        }).join('');
      }
      const categoryOptions = buildCategoryOptions(cats);

      document.getElementById('productEditForm').innerHTML = `
        <form id="editProductFormElement">
          <!-- Identity header — mirrors view layout -->
          <div class="d-flex align-items-start gap-3 mb-3">
            <div class="flex-shrink-0 text-center" style="width:80px;">
              <div id="editPhotoPreview">
                ${product.photo_url ? `
                  <img src="${product.photo_url}" alt="Product photo" class="rounded" style="width:80px;height:80px;object-fit:contain;border:1px solid var(--tblr-border-color);padding:3px;">
                ` : `
                  <div class="rounded d-flex align-items-center justify-content-center text-muted" style="width:80px;height:80px;border:1px dashed var(--tblr-border-color);background:var(--tblr-bg-surface-secondary);">
                    <i class="ti ti-photo" style="font-size:1.5rem;"></i>
                  </div>
                `}
              </div>
              <label class="text-muted small mt-1" style="cursor:pointer;">
                <i class="ti ti-upload"></i> ${product.photo_url ? 'Change' : 'Upload'}
                <input type="file" id="editPhotoFileInput" accept="image/*" style="display:none" onchange="handleEditPhotoSelect(${product.id}, this)">
              </label>
              ${product.photo_url ? `
                <div><a href="#" class="text-danger small" onclick="event.preventDefault();deleteProductPhoto(${product.id})"><i class="ti ti-trash"></i> Remove</a></div>
              ` : ''}
            </div>
            <div class="flex-grow-1">
              <div class="row g-2 mb-2">
                <div class="col-3">
                  <label class="form-label small text-muted mb-1">SKU</label>
                  <input type="text" class="form-control form-control-sm" name="sku" value="" readonly>
                </div>
                <div class="col-3">
                  <label class="form-label small text-muted mb-1">Part Number</label>
                  <input type="text" class="form-control form-control-sm" name="part_number" value="" placeholder="e.g., ABC-123">
                </div>
                <div class="col-3">
                  <label class="form-label small text-muted mb-1">Finish</label>
                  <select class="form-select form-select-sm" name="finish" data-sort>
                    <option value="">None</option>
                    ${finishes.map(f => `<option value="${escapeHtml(f.code)}" ${product.finish === f.code ? 'selected' : ''}>${escapeHtml(f.code)} – ${escapeHtml(f.name)}</option>`).join('')}
                  </select>
                </div>
                <div class="col-3">
                  <label class="form-label small text-muted mb-1">Active</label>
                  <select class="form-select form-select-sm" name="is_active">
                    <option value="1" ${product.is_active ? 'selected' : ''}>Active</option>
                    <option value="0" ${!product.is_active ? 'selected' : ''}>Inactive</option>
                  </select>
                </div>
              </div>
              <div class="mb-2">
                <label class="form-label small text-muted mb-1">Description <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm" name="description" value="" required>
              </div>
              <div class="mb-2">
                <label class="form-label small text-muted mb-1">Long Description</label>
                <textarea class="form-control form-control-sm" name="long_description" rows="2"></textarea>
              </div>
              <div>
                <label class="form-label small text-muted mb-1">Categories</label>
                <select class="form-select form-select-sm" name="category_ids" multiple size="4">
                  ${categoryOptions}
                </select>
                <small class="form-text">Hold Ctrl/Cmd to select multiple. Indented items are subcategories.</small>
              </div>
            </div>
          </div>

          <!-- Details grid — mirrors view layout -->
          <div class="row g-3">
            <!-- Pricing -->
            <div class="price-only col-md-6">
              <div class="card card-sm">
                <div class="card-header py-2"><strong>Pricing</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-6">
                      <label class="form-label small text-muted mb-1">List Price</label>
                      <div class="input-group input-group-sm">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control" name="unit_cost" value="${product.unit_cost || ''}" step="0.01" min="0" placeholder="0.00">
                      </div>
                    </div>
                    <div class="col-6">
                      <label class="form-label small text-muted mb-1">Net Price</label>
                      <div class="input-group input-group-sm">
                        <span class="input-group-text">$</span>
                        <input type="number" class="form-control" name="net_cost" value="${product.net_cost || ''}" step="0.01" min="0" placeholder="0.00">
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <!-- Supplier -->
            <div class="col-md-6">
              <div class="card card-sm">
                <div class="card-header py-2"><strong>Supplier</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-5">
                      <label class="form-label small text-muted mb-1 required">Supplier</label>
                      <select class="form-select form-select-sm" name="supplier_id" required data-sort>
                        ${sups.map(s => `<option value="${s.id}" ${product.supplier_id === s.id ? 'selected' : ''}>${escapeHtml(s.name)}</option>`).join('')}
                      </select>
                    </div>
                    <div class="col-4">
                      <label class="form-label small text-muted mb-1">Supplier SKU</label>
                      <input type="text" class="form-control form-control-sm" name="supplier_sku" value="">
                    </div>
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Lead Time (d)</label>
                      <input type="number" class="form-control form-control-sm" name="lead_time_days" value="${product.lead_time_days || ''}" min="0">
                    </div>
                    <div class="col-12">
                      <label class="form-label small text-muted mb-1">Cost Code</label>
                      <input type="text" class="form-control form-control-sm" name="cost_code" value="" placeholder="Auto-fills PO line items for this part">
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <!-- Stock Management -->
            <div class="col-md-6">
              <div class="card card-sm">
                <div class="card-header py-2"><strong>Stock Management</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Min</label>
                      <input type="number" class="form-control form-control-sm" name="minimum_quantity" value="${product.minimum_quantity ?? ''}" min="0" step="0.01">
                    </div>
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Max</label>
                      <input type="number" class="form-control form-control-sm" name="maximum_quantity" value="${product.maximum_quantity || ''}" min="0" step="0.01">
                    </div>
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Reorder Pt.</label>
                      <input type="number" class="form-control form-control-sm" name="reorder_point" value="${product.reorder_point || ''}" min="0" step="0.01">
                    </div>
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Safety Stock</label>
                      <input type="number" class="form-control form-control-sm" name="safety_stock" value="${product.safety_stock || ''}" min="0" step="0.01">
                    </div>
                    <div class="col-6 mt-2">
                      <label class="form-label small text-muted mb-1">Avg Daily Use <span class="text-muted" style="font-size:0.7em">(auto-calculated)</span></label>
                      <input type="number" class="form-control form-control-sm bg-body-secondary" name="average_daily_use" value="${product.average_daily_use || ''}" min="0" step="0.01" readonly tabindex="-1">
                    </div>
                    <div class="col-3 mt-2">
                      <label class="form-label small text-muted mb-1">Type</label>
                      <div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" name="nonsof" id="editNonsof" ${product.nonsof ? 'checked' : ''}>
                        <label class="form-check-label" for="editNonsof" id="editNonsofLabel">${product.nonsof ? 'Boneyard' : 'Stock'}</label>
                      </div>
                    </div>
                    <div class="col-3 mt-2">
                      <label class="form-label small text-muted mb-1">Door Shim</label>
                      <div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" name="cp_part" id="editCpPart" ${product.cp_part ? 'checked' : ''}>
                        <label class="form-check-label" for="editCpPart" id="editCpPartLabel">${product.cp_part ? 'Yes' : 'No'}</label>
                      </div>
                    </div>
                    <div class="col-3 mt-2">
                      <label class="form-label small text-muted mb-1">Shared Component</label>
                      <div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" name="is_shared" id="editIsShared" ${product.is_shared ? 'checked' : ''}>
                        <label class="form-check-label" for="editIsShared" id="editIsSharedLabel">${product.is_shared ? 'Yes' : 'No'}</label>
                      </div>
                    </div>
                    <div class="col-3 mt-2">
                      <label class="form-label small text-muted mb-1">Special Order</label>
                      <div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" name="is_special_order" id="editIsSpecialOrder" ${product.is_special_order ? 'checked' : ''}>
                        <label class="form-check-label" for="editIsSpecialOrder" id="editIsSpecialOrderLabel">${product.is_special_order ? 'Yes' : 'No'}</label>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <!-- Unit of Measure -->
            <div class="col-md-6">
              <div class="card card-sm">
                <div class="card-header py-2"><strong>Unit of Measure</strong></div>
                <div class="card-body py-2">
                  <div class="row g-2">
                    <div class="col-6">
                      <label class="form-label small text-muted mb-1">Stock UOM</label>
                      <select class="form-select form-select-sm" name="unit_of_measure" data-sort>
                        ${uoms.map(u => `<option value="${escapeHtml(u.code)}" ${product.unit_of_measure === u.code ? 'selected' : ''}>${escapeHtml(u.code)} – ${escapeHtml(u.name)}</option>`).join('')}
                      </select>
                    </div>
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Pack Size</label>
                      <input type="number" class="form-control form-control-sm" name="pack_size" value="${product.pack_size || 1}" min="1" step="1">
                    </div>
                    <div class="col-3">
                      <label class="form-label small text-muted mb-1">Min Order</label>
                      <input type="number" class="form-control form-control-sm" name="min_order_qty" value="${product.min_order_qty || ''}" min="1">
                    </div>
                    <div class="col-6 mt-2">
                      <label class="form-label small text-muted mb-1">Order Multiple</label>
                      <input type="number" class="form-control form-control-sm" name="order_multiple" value="${product.order_multiple || ''}" min="1">
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </form>
      `;

      // Set text field values programmatically so special characters like " (inch marks)
      // in descriptions don't break the HTML attribute and corrupt the saved value.
      const editForm = document.getElementById('editProductFormElement');
      editForm.querySelector('[name="sku"]').value          = product.sku || '';
      editForm.querySelector('[name="part_number"]').value  = product.part_number || '';
      editForm.querySelector('[name="description"]').value  = product.description || '';
      editForm.querySelector('[name="long_description"]').value = product.long_description || '';
      editForm.querySelector('[name="supplier_sku"]').value = product.supplier_sku || '';
      editForm.querySelector('[name="cost_code"]').value = product.cost_code || '';

      const nonsofCb = editForm.querySelector('[name="nonsof"]');
      const nonsofLabel = document.getElementById('editNonsofLabel');
      if (nonsofCb && nonsofLabel) {
        nonsofCb.addEventListener('change', () => {
          nonsofLabel.textContent = nonsofCb.checked ? 'Boneyard' : 'Stock';
        });
      }

      const cpPartCb = editForm.querySelector('[name="cp_part"]');
      const cpPartLabel = document.getElementById('editCpPartLabel');
      if (cpPartCb && cpPartLabel) {
        cpPartCb.addEventListener('change', () => {
          cpPartLabel.textContent = cpPartCb.checked ? 'Yes' : 'No';
        });
      }

      const isSharedCb = editForm.querySelector('[name="is_shared"]');
      const isSharedLabel = document.getElementById('editIsSharedLabel');
      if (isSharedCb && isSharedLabel) {
        isSharedCb.addEventListener('change', () => {
          isSharedLabel.textContent = isSharedCb.checked ? 'Yes' : 'No';
        });
      }

      const isSpecialOrderCb = editForm.querySelector('[name="is_special_order"]');
      const isSpecialOrderLabel = document.getElementById('editIsSpecialOrderLabel');
      if (isSpecialOrderCb && isSpecialOrderLabel) {
        isSpecialOrderCb.addEventListener('change', () => {
          isSpecialOrderLabel.textContent = isSpecialOrderCb.checked ? 'Yes' : 'No';
        });
      }
    }

    function triggerProductPhotoUpload(productId) {
      const input = document.getElementById(`productPhotoInput_${productId}`);
      if (input) input.click();
    }

    async function uploadProductPhoto(productId, input) {
      if (!input.files || !input.files[0]) return;
      const file = input.files[0];
      const formData = new FormData();
      formData.append('photo', file);

      try {
        const response = await fetch(`${API_BASE}/products/${productId}/photo`, {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
          },
          body: formData,
        });
        if (!response.ok) throw new Error('Upload failed');
        showNotification('Photo uploaded successfully', 'success');
        await viewProduct(productId);
      } catch (err) {
        showNotification('Failed to upload photo: ' + err.message, 'danger');
      }
    }

    async function handleEditPhotoSelect(productId, input) {
      if (!input.files || !input.files[0]) return;
      const file = input.files[0];
      // Show local preview immediately
      const reader = new FileReader();
      reader.onload = (e) => {
        const preview = document.getElementById('editPhotoPreview');
        if (preview) {
          preview.innerHTML = `<img src="${e.target.result}" class="img-fluid rounded mb-2" style="max-height: 150px; max-width: 100%; object-fit: contain; border: 1px solid var(--tblr-border-color); padding: 4px; display: block;">`;
        }
      };
      reader.readAsDataURL(file);

      // Upload immediately
      const formData = new FormData();
      formData.append('photo', file);
      try {
        const response = await fetch(`${API_BASE}/products/${productId}/photo`, {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
          },
          body: formData,
        });
        if (!response.ok) throw new Error('Upload failed');
        showNotification('Photo uploaded successfully', 'success');
      } catch (err) {
        showNotification('Failed to upload photo: ' + err.message, 'danger');
      }
    }

    async function deleteProductPhoto(productId) {
      if (!confirm('Remove product photo?')) return;
      try {
        const response = await apiCall(`/products/${productId}/photo`, { method: 'DELETE' });
        if (!response.ok) throw new Error('Delete failed');
        showNotification('Photo removed', 'success');
        await viewProduct(productId);
      } catch (err) {
        showNotification('Failed to remove photo: ' + err.message, 'danger');
      }
    }

    async function saveProductChanges() {
      try {
        const form = document.getElementById('editProductFormElement');
        if (!form) {
          showNotification('Edit form not ready — please try again', 'warning');
          return;
        }
        const formData = new FormData(form);
        const data = {};

        formData.forEach((value, key) => {
          if (key === 'is_active') {
            data[key] = value === '1';
          } else if (key !== 'category_ids' && value !== '') {
            data[key] = value;
          }
        });

        // Checkbox — unchecked values don't appear in FormData
        data.nonsof    = !!form.querySelector('[name="nonsof"]')?.checked;
        data.cp_part   = !!form.querySelector('[name="cp_part"]')?.checked;
        data.is_shared = !!form.querySelector('[name="is_shared"]')?.checked;
        data.is_special_order = !!form.querySelector('[name="is_special_order"]')?.checked;

        // Handle multiple category selection
        const categorySelect = form.querySelector('[name="category_ids"]');
        if (categorySelect) {
          const selectedCategories = Array.from(categorySelect.selectedOptions).map(option => parseInt(option.value));
          if (selectedCategories.length > 0) {
            data.category_ids = selectedCategories;
            // Keep first selected as primary, or use the first category from current product
            data.primary_category_id = selectedCategories[0];
          } else {
            data.category_ids = [];
          }
        }
        // Remove old single category_id if present
        delete data.category_id;

        const response = await apiCall(`/products/${currentProductId}`, {
          method: 'PUT',
          headers: {
            'Content-Type': 'application/json'
          },
          body: JSON.stringify(data)
        });

        if (response.ok) {
          const updatedProduct = await response.json();
          showNotification('Product updated successfully', 'success');
          cancelEditMode();

          // Reload the product view with updated data
          await viewProduct(currentProductId);

          // Refresh the dashboard table
          if (typeof refreshTable === 'function') refreshTable();
        } else {
          const error = await response.json();
          throw new Error(error.message || 'Failed to update product');
        }
      } catch (error) {
        console.error('Error saving product:', error);
        showNotification('Failed to save changes: ' + error.message, 'danger');
      }
    }

    // Shows door/frame catalog rows (rails, lugs, glass specs, etc.) whose
    // plain PN string matches this product's part_number — those tables have
    // no product_id FK, so this is a live lookup, not a stored link.
    async function loadDoorCatalogUsage(partNumber) {
      const el = document.getElementById('doorCatalogUsage');
      if (!partNumber) {
        el.textContent = 'This product has no part number.';
        return;
      }
      el.textContent = 'Checking…';
      try {
        const response = await apiCall(`/config/part-number-usage?part_number=${encodeURIComponent(partNumber)}`);
        if (!response.ok) {
          el.textContent = '';
          return;
        }
        const data = await response.json();
        const usages = data.usages || [];
        if (usages.length === 0) {
          el.textContent = 'Not referenced by any door/frame catalog row.';
          return;
        }
        el.innerHTML = usages.map(u =>
          `<span class="badge text-bg-secondary me-1 mb-1">${escapeHtml(u.entity)}: ${escapeHtml(u.label)} (${escapeHtml(u.field)})</span>`
        ).join('');
      } catch (error) {
        el.textContent = '';
      }
    }

    // Shows the other finish variants (same part_number) that Save will also update.
    async function loadConfiguratorLinkedVariants(partNumber, currentId) {
      const el = document.getElementById('configuratorLinkedVariants');
      try {
        const response = await apiCall(`/products?search=${encodeURIComponent(partNumber)}&per_page=50`);
        if (!response.ok) return;
        const data = await response.json();
        const matches = (data.data || []).filter(p => p.part_number === partNumber);
        if (matches.length <= 1) {
          el.textContent = 'No other finish variants share this part number.';
          return;
        }
        const labels = matches.map(p => `${p.sku || p.part_number}${p.id == currentId ? ' (this one)' : ''}`);
        el.innerHTML = `<strong>Linked finish variants (saved together):</strong> ${labels.join(', ')}`;
      } catch (error) {
        el.textContent = '';
      }
    }

    function toggleDropRackFields() {
      const on = document.getElementById('configuratorDropRack').checked;
      document.querySelectorAll('.drop-rack-field').forEach(el => el.classList.toggle('d-none', !on));
    }

    async function saveConfiguratorSpecs() {
      try {
        const length = document.getElementById('configuratorLength').value;
        const weightPerInch = document.getElementById('configuratorWeightPerInch').value;
        const faceWidth = document.getElementById('configuratorWidth').value;
        const minDropLength = document.getElementById('configuratorMinDropLength').value;
        const dropMinSplit = document.getElementById('configuratorDropMinSplit').value;
        const dropMaxLength = document.getElementById('configuratorDropMaxLength').value;

        const response = await apiCall(`/products/${currentProductId}/configurator-specs`, {
          method: 'PUT',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            configurator_length: length === '' ? null : length,
            configurator_weight_per_inch: weightPerInch === '' ? null : weightPerInch,
            dimension_width: faceWidth === '' ? null : faceWidth,
            minimum_drop_length: minDropLength === '' ? null : minDropLength,
            drop_rack_enabled: document.getElementById('configuratorDropRack').checked,
            drop_min_split: dropMinSplit === '' ? null : dropMinSplit,
            drop_max_length: dropMaxLength === '' ? null : dropMaxLength,
            is_length_based: document.getElementById('configuratorIsLengthBased').checked,
          }),
        });

        if (!response.ok) {
          const error = await response.json();
          throw new Error(error.message || 'Failed to save configurator specs');
        }

        const result = await response.json();
        const linked = result.linked_products || [];
        const el = document.getElementById('configuratorLinkedVariants');
        if (linked.length <= 1) {
          el.textContent = 'No other finish variants share this part number.';
        } else {
          const labels = linked.map(p => `${p.sku || p.part_number}${p.id == currentProductId ? ' (this one)' : ''}`);
          el.innerHTML = `<strong>Updated ${linked.length} linked finish variant(s):</strong> ${labels.join(', ')}`;
        }

        showNotification(`Saved${linked.length > 1 ? ` — applied to ${linked.length} finish variants` : ''}`, 'success');
        if (typeof refreshTable === 'function') refreshTable();
      } catch (error) {
        console.error('Error saving configurator specs:', error);
        showNotification('Failed to save: ' + error.message, 'danger');
      }
    }

    async function loadProductLocations(productId) {
      try {
        const response = await apiCall(`/products/${productId}/locations`);

        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }

        const data = await response.json();

        // Ensure we have an array
        currentProductLocations = Array.isArray(data) ? data : [];

        // Update locations count badge
        document.getElementById('locationsCount').textContent = currentProductLocations.length;

        // Load location statistics
        await loadLocationStatistics(productId);

        // Render locations table
        renderLocationsTable();

        // Load all existing locations for autocomplete
        await loadAllLocations();
      } catch (error) {
        console.error('Error loading locations:', error);
        currentProductLocations = [];
        document.getElementById('locationsCount').textContent = '0';
        renderLocationsTable();
        showNotification('Failed to load locations', 'danger');
      }
    }

    async function loadLocationStatistics(productId) {
      try {
        const response = await apiCall(`/products/${productId}/locations/statistics`);
        const stats = await response.json();

        document.getElementById('statTotalLocations').textContent = stats.total_locations;
        document.getElementById('statTotalQuantity').textContent = stats.total_quantity.toLocaleString();
        document.getElementById('statTotalCommitted').textContent = stats.total_committed.toLocaleString();
        document.getElementById('statTotalAvailable').textContent = stats.total_available.toLocaleString();
      } catch (error) {
        console.error('Error loading statistics:', error);
      }
    }

    let allStorageLocations = [];
    let storageLocationActiveIdx = -1;

    async function loadAllLocations() {
      try {
        const response = await apiCall('/storage-locations-tree?active_only=1');
        const tree = await response.json();
        allStorageLocations = [];
        (function flatten(nodes) {
          nodes.forEach(n => {
            allStorageLocations.push({ id: n.id, name: n.name, code: n.code, type: n.type, path: n.full_path || n.name });
            flatten(n.children || []);
          });
        })(tree);
      } catch (error) {
        console.error('Error loading all locations:', error);
      }
    }

    function searchStorageLocations(query) {
      const input = document.getElementById('storageLocationSelect');
      const results = document.getElementById('storageLocationResults');
      // Typing invalidates any previously picked location until a match is chosen again
      if (document.getElementById('storageLocationId').value && input.dataset.picked !== input.value) {
        document.getElementById('storageLocationId').value = '';
      }
      const matches = allStorageLocations
        .filter(l => fdSearch.match(query, l.path, l.code))
        .slice(0, 12);
      storageLocationActiveIdx = matches.length ? 0 : -1;
      results.innerHTML = matches.length ? matches.map((l, i) => `
        <button type="button" class="list-group-item list-group-item-action ${i === 0 ? 'active' : ''}" data-id="${l.id}" data-path="${escapeHtml(l.path)}">
          <div class="d-flex justify-content-between"><strong>${escapeHtml(l.name)}</strong><span class="badge bg-azure-lt">${escapeHtml(l.type)}</span></div>
          <small class="${i === 0 ? '' : 'text-muted'}">${escapeHtml(l.path)}${l.code ? ' · ' + escapeHtml(l.code) : ''}</small>
        </button>`).join('') : '<div class="list-group-item text-muted">No matching locations</div>';
      results.style.display = 'block';
    }

    function pickStorageLocation(id, path) {
      const input = document.getElementById('storageLocationSelect');
      input.value = path;
      input.dataset.picked = path;
      document.getElementById('storageLocationId').value = id;
      document.getElementById('storageLocationResults').style.display = 'none';
    }

    function storageLocationKeydown(e) {
      const results = document.getElementById('storageLocationResults');
      const items = [...results.querySelectorAll('button')];
      if (e.key === 'Escape') { results.style.display = 'none'; return; }
      if (!items.length || results.style.display === 'none') return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        storageLocationActiveIdx = (storageLocationActiveIdx + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((el, i) => el.classList.toggle('active', i === storageLocationActiveIdx));
        items[storageLocationActiveIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') {
        e.preventDefault(); // don't submit the form while choosing
        const el = items[storageLocationActiveIdx];
        if (el) pickStorageLocation(el.dataset.id, el.dataset.path);
      }
    }

    document.getElementById('storageLocationResults').addEventListener('mousedown', e => {
      const el = e.target.closest('button[data-id]');
      if (el) { e.preventDefault(); pickStorageLocation(el.dataset.id, el.dataset.path); }
    });
    document.addEventListener('click', e => {
      if (!e.target.closest('#storageLocationSelect, #storageLocationResults')) {
        document.getElementById('storageLocationResults').style.display = 'none';
      }
    });

    function renderLocationsTable() {
      const tbody = document.getElementById('locationsTableBody');

      if (currentProductLocations.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="5" class="text-center text-muted py-5">
              <i class="ti ti-map-pin" style="font-size: 2rem;"></i>
              <p class="mb-0">No locations added yet</p>
              <button class="btn btn-sm btn-primary mt-2" onclick="showAddLocationForm()">Add First Location</button>
            </td>
          </tr>
        `;
        return;
      }

      tbody.innerHTML = currentProductLocations.map(location => {
        const primaryBadge = location.is_primary
          ? '<span class="badge text-bg-primary ms-1">Primary</span>'
          : '';

        // Share of the product's stock in this bin (bins below zero count as none).
        const total = currentProductLocations.reduce((sum, l) => sum + Math.max(0, parseFloat(l.quantity) || 0), 0);
        const percentage = total > 0 ? Math.round(Math.max(0, parseFloat(location.quantity) || 0) / total * 1000) / 10 : 0;

        const locationDisplay = location.storage_location
          ? escapeHtml(location.storage_location.full_path || location.storage_location.name)
          : '<span class="text-muted fst-italic">Unknown location</span>';

        // Stock packed in a box kept at this location: name the box and link to it.
        const box = location.box_label;
        const boxBadge = box
          ? ` <a href="/box-labels/${box.id}" class="badge bg-azure-lt text-decoration-none ms-1" title="Packed in this box: edit the box to change it"><i class="ti ti-box me-1"></i>${escapeHtml(box.box_number)}${box.name ? ' · ' + escapeHtml(box.name) : ''}</a>`
          : '';
        const rowActions = box
          ? `<a class="btn btn-sm btn-ghost-secondary" href="/box-labels/${box.id}" title="Open the box to change what it holds"><i class="ti ti-box me-1"></i>Box</a>`
          : `<button class="btn btn-sm btn-icon btn-ghost-primary" onclick="editLocation(${location.id})" title="Edit" data-permission="inventory.edit">
                <i class="ti ti-edit"></i>
              </button>
              <button class="btn btn-sm btn-icon btn-ghost-danger" onclick="deleteLocation(${location.id})" title="Delete" data-permission="inventory.delete">
                <i class="ti ti-trash"></i>
              </button>`;

        return `
          <tr>
            <td>
              <strong>${locationDisplay}</strong>${primaryBadge}${boxBadge}
              ${location.notes ? `<br><small class="text-muted">${escapeHtml(location.notes)}</small>` : ''}
            </td>
            <td class="text-end"><strong>${Number(location.quantity).toLocaleString()}</strong></td>
            <td>
              <div class="progress" style="height: 20px;">
                <div class="progress-bar" role="progressbar" style="width: ${percentage}%;"
                     aria-valuenow="${percentage}" aria-valuemin="0" aria-valuemax="100">
                  ${percentage}%
                </div>
              </div>
            </td>
            <td>
              ${location.quantity > 0 ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Empty</span>'}
            </td>
            <td class="table-actions">
              ${rowActions}
            </td>
          </tr>
        `;
      }).join('');

      // Update transfer dropdowns
      updateTransferDropdowns();

      // Apply action permissions to dynamically created buttons
      if (typeof applyActionPermissions === 'function') {
        applyActionPermissions();
      }
    }

    function showAddLocationForm() {
      document.getElementById('locationFormTitle').textContent = 'Add Location';
      document.getElementById('locationForm').reset();
      document.getElementById('locationId').value = '';
      document.getElementById('storageLocationId').value = '';
      const slInput = document.getElementById('storageLocationSelect');
      slInput.value = '';
      slInput.dataset.picked = '';
      document.getElementById('locationFormCard').style.display = 'block';
      document.getElementById('storageLocationSelect').focus();
    }

    function hideLocationForm() {
      document.getElementById('locationFormCard').style.display = 'none';
      document.getElementById('locationForm').reset();
    }

    function editLocation(locationId) {
      const location = currentProductLocations.find(l => l.id === locationId);
      if (!location) return;

      document.getElementById('locationFormTitle').textContent = 'Edit Location';
      document.getElementById('locationId').value = location.id;
      document.getElementById('storageLocationId').value = location.storage_location_id || '';

      const slPath = location.storage_location ? (location.storage_location.full_path || location.storage_location.name) : '';
      const slInputEdit = document.getElementById('storageLocationSelect');
      slInputEdit.value = slPath;
      slInputEdit.dataset.picked = slPath;

      document.getElementById('locationQuantity').value = location.quantity;
      document.getElementById('locationPrimary').checked = location.is_primary;
      document.getElementById('locationNotes').value = location.notes || '';
      document.getElementById('locationFormCard').style.display = 'block';
      document.getElementById('storageLocationSelect').focus();
    }

    async function deleteLocation(locationId) {
      const location = currentProductLocations.find(l => l.id === locationId);
      if (!location) return;

      if (location.quantity > 0) {
        showNotification('Cannot delete location with inventory. Please transfer or adjust quantity to zero first.', 'warning');
        return;
      }

      const locationName = location.storage_location
        ? (location.storage_location.full_path || location.storage_location.name)
        : 'this location';
      if (!confirm(`Are you sure you want to delete "${locationName}"?`)) {
        return;
      }

      try {
        const response = await apiCall(`/products/${currentProductId}/locations/${locationId}`, {
          method: 'DELETE'
        });

        if (response.ok) {
          showNotification('Location deleted successfully', 'success');
          await loadProductLocations(currentProductId);
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to delete location', 'danger');
        }
      } catch (error) {
        console.error('Error deleting location:', error);
        showNotification('Failed to delete location', 'danger');
      }
    }

    // Location Form Submit
    document.getElementById('locationForm').addEventListener('submit', async (e) => {
      e.preventDefault();

      const locationId = document.getElementById('locationId').value;
      const storageLocationId = document.getElementById('storageLocationId').value;

      if (!storageLocationId) {
        showNotification('Please pick a storage location from the suggestions', 'warning');
        return;
      }

      const formData = {
        storage_location_id: storageLocationId,
        quantity: parseInt(document.getElementById('locationQuantity').value),
        is_primary: document.getElementById('locationPrimary').checked,
        notes: document.getElementById('locationNotes').value
      };

      try {
        const saveBtn = document.getElementById('saveLocationBtn');
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';

        let response;
        if (locationId) {
          // Update existing location
          response = await apiCall(`/products/${currentProductId}/locations/${locationId}`, {
            method: 'PUT',
            body: JSON.stringify(formData)
          });
        } else {
          // Create new location
          response = await apiCall(`/products/${currentProductId}/locations`, {
            method: 'POST',
            body: JSON.stringify(formData)
          });
        }

        if (response.ok) {
          showNotification(locationId ? 'Location updated successfully' : 'Location added successfully', 'success');
          hideLocationForm();
          await loadProductLocations(currentProductId);
          if (typeof refreshTable === 'function') refreshTable(); // Refresh page table
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to save location', 'danger');
        }
      } catch (error) {
        console.error('Error saving location:', error);
        showNotification('Failed to save location', 'danger');
      } finally {
        const saveBtn = document.getElementById('saveLocationBtn');
        saveBtn.disabled = false;
        saveBtn.innerHTML = '<i class="ti ti-check me-1"></i>Save Location';
      }
    });

    function updateTransferDropdowns() {
      const fromSelect = document.getElementById('transferFrom');
      const toSelect = document.getElementById('transferTo');

      fromSelect.innerHTML = '<option value="">Select source...</option>';
      toSelect.innerHTML = '<option value="">Select destination...</option>';

      currentProductLocations.forEach(location => {
        const locationName = (location.storage_location
          ? (location.storage_location.full_path || location.storage_location.name)
          : 'Unknown location') + (location.box_label ? ` (box ${location.box_label.box_number})` : '');

        if (location.quantity > 0) {
          const option = document.createElement('option');
          option.value = location.id;
          option.textContent = `${locationName} (${Number(location.quantity).toLocaleString()} here)`;
          fromSelect.appendChild(option);
        }

        const toOption = document.createElement('option');
        toOption.value = location.id;
        toOption.textContent = locationName;
        toSelect.appendChild(toOption);
      });
    }

    function showTransferForm() {
      updateTransferDropdowns();
      document.getElementById('transferCard').style.display = 'block';
    }

    function hideTransferForm() {
      document.getElementById('transferCard').style.display = 'none';
      document.getElementById('transferForm').reset();
    }

    // Update available quantity when source location changes
    document.getElementById('transferFrom').addEventListener('change', function() {
      const locationId = parseInt(this.value);
      if (!locationId) {
        document.getElementById('transferFromAvailable').textContent = '';
        return;
      }

      const location = currentProductLocations.find(l => l.id === locationId);
      if (location) {
        document.getElementById('transferFromAvailable').textContent =
          `${Number(location.quantity).toLocaleString()} here`;
        document.getElementById('transferQuantity').max = location.quantity;
      }
    });

    // Transfer Form Submit
    document.getElementById('transferForm').addEventListener('submit', async (e) => {
      e.preventDefault();

      const formData = {
        from_location_id: parseInt(document.getElementById('transferFrom').value),
        to_location_id: parseInt(document.getElementById('transferTo').value),
        quantity: parseInt(document.getElementById('transferQuantity').value),
        notes: document.getElementById('transferNotes').value
      };

      if (formData.from_location_id === formData.to_location_id) {
        showNotification('Source and destination must be different', 'warning');
        return;
      }

      try {
        const response = await apiCall(`/products/${currentProductId}/locations/transfer`, {
          method: 'POST',
          body: JSON.stringify(formData)
        });

        if (response.ok) {
          showNotification('Inventory transferred successfully', 'success');
          hideTransferForm();
          await loadProductLocations(currentProductId);
          if (typeof refreshTable === 'function') refreshTable(); // Refresh page table
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to transfer inventory', 'danger');
        }
      } catch (error) {
        console.error('Error transferring inventory:', error);
        showNotification('Failed to transfer inventory', 'danger');
      }
    });

    // ========== ISSUE TO JOB ==========
    function showIssueToJobForm() {
      if (!currentProductId) {
        showNotification('No product selected', 'danger');
        return;
      }

      const product = currentProductData;
      if (!product) {
        showNotification('Product data not loaded', 'danger');
        return;
      }

      // Populate modal with product info
      document.getElementById('issueJobProductInfo').innerHTML =
        `<strong>${escapeHtml(product.sku)}</strong> - ${escapeHtml(product.description)}`;
      document.getElementById('issueJobAvailable').textContent = product.quantity_available || 0;

      // Reset form
      document.getElementById('issueToJobForm').reset();

      // Show modal
      showModal(document.getElementById('issueToJobModal'));
    }

    document.getElementById('issueToJobForm').addEventListener('submit', async function(e) {
      e.preventDefault();

      const formData = new FormData(e.target);
      const data = {
        job_name: formData.get('job_name'),
        quantity: parseInt(formData.get('quantity')),
        notes: formData.get('notes') || null,
      };

      // Validate quantity doesn't exceed available
      const product = currentProductData;
      if (data.quantity > product.quantity_available) {
        showNotification(`Cannot issue ${data.quantity}. Only ${product.quantity_available} available.`, 'danger');
        return;
      }

      const btn = document.getElementById('issueJobBtn');
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Issuing...';

      try {
        const response = await apiCall(`/products/${currentProductId}/issue-to-job`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
          },
          body: JSON.stringify(data)
        });

        if (response.ok) {
          showNotification('Material issued to job successfully', 'success');
          hideModal(document.getElementById('issueToJobModal'));

          // Reload product data
          await viewProduct(currentProductId);
          if (typeof refreshTable === 'function') refreshTable(); // Refresh page table
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to issue material', 'danger');
        }
      } catch (error) {
        console.error('Error issuing material:', error);
        showNotification('Failed to issue material', 'danger');
      } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="ti ti-package-export me-1"></i>Issue Material';
      }
    });

    // ========== RESERVATION MANAGEMENT ==========
    let currentProductReservations = [];
    let currentReservationFilter = 'all';

    async function loadProductReservations(productId) {
      try {
        const response = await apiCall(`/products/${productId}/reservations`);
        currentProductReservations = await response.json();

        // Update reservations count badge
        const activeCount = currentProductReservations.filter(r => r.status === 'active' || r.status === 'partially_fulfilled').length;
        document.getElementById('reservationsCount').textContent = activeCount;

        // Load reservation statistics
        await loadReservationStatistics(productId);

        // Render reservations table
        renderReservationsTable();

        // Load all existing jobs for autocomplete
        await loadAllJobs();

        // Set today's date as default
        document.getElementById('reservationDate').valueAsDate = new Date();
      } catch (error) {
        console.error('Error loading reservations:', error);
        showNotification('Failed to load reservations', 'danger');
      }
    }

    // ========== ACTIVITY/TRANSACTIONS ==========
    let currentProductTransactions = [];
    let activitySortCol = 'transaction_date';
    let activitySortDir = 'desc';

    function sortActivityTable(col) {
      if (activitySortCol === col) {
        activitySortDir = activitySortDir === 'asc' ? 'desc' : 'asc';
      } else {
        activitySortCol = col;
        activitySortDir = col === 'transaction_date' ? 'desc' : 'asc';
      }
      renderProductActivity();
      updateActivitySortIcons();
    }

    function updateActivitySortIcons() {
      document.querySelectorAll('.activity-sort-icon').forEach(icon => {
        const col = icon.dataset.col;
        if (col === activitySortCol) {
          icon.textContent = activitySortDir === 'asc' ? ' ↑' : ' ↓';
        } else {
          icon.textContent = '';
        }
      });
    }

    async function loadProductActivity(productId) {
      try {
        document.getElementById('activityLoading').style.display = 'block';
        document.getElementById('activityContent').style.display = 'none';

        const typeFilter = document.getElementById('activityTypeFilter').value;
        let url = `/products/${productId}/transactions?per_page=all`;

        if (typeFilter) {
          url += `&type=${typeFilter}`;
        }

        const response = await apiCall(url);
        const data = await response.json();
        currentProductTransactions = Array.isArray(data) ? data : (data.data || []);
        renderProductActivity();
        updateActivitySortIcons();

        document.getElementById('activityLoading').style.display = 'none';
        document.getElementById('activityContent').style.display = 'block';
      } catch (error) {
        console.error('Error loading product activity:', error);
        document.getElementById('activityLoading').style.display = 'none';
        document.getElementById('activityContent').innerHTML = '<div class="alert alert-danger">Error loading activity</div>';
      }
    }

    function renderProductActivity() {
      const tbody = document.getElementById('activityTableBody');

      if (currentProductTransactions.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No activity records</td></tr>';
        return;
      }

      const sorted = [...currentProductTransactions].sort((a, b) => {
        let valA = a[activitySortCol] ?? '';
        let valB = b[activitySortCol] ?? '';
        if (activitySortCol === 'transaction_date') {
          valA = new Date(valA).getTime();
          valB = new Date(valB).getTime();
        } else if (typeof valA === 'string') {
          valA = valA.toLowerCase();
          valB = (valB + '').toLowerCase();
        }
        if (valA < valB) return activitySortDir === 'asc' ? -1 : 1;
        if (valA > valB) return activitySortDir === 'asc' ? 1 : -1;
        return 0;
      });

      tbody.innerHTML = sorted.map(transaction => {
        const date = new Date(transaction.transaction_date);
        const formattedDate = date.toLocaleDateString() + ' ' + date.toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit'});

        const typeBadge = getTransactionTypeBadge(transaction.type);
        const quantityClass = transaction.quantity >= 0 ? 'text-success' : 'text-danger';
        const quantitySign = transaction.quantity >= 0 ? '+' : '';

        return `
          <tr>
            <td><small>${formattedDate}</small></td>
            <td>${typeBadge}</td>
            <td class="text-end ${quantityClass}"><strong>${quantitySign}${transaction.quantity}</strong></td>
            <td class="text-end">${transaction.quantity_before}</td>
            <td class="text-end">${transaction.quantity_after}</td>
            <td>${transaction.reference_number ? escapeHtml(transaction.reference_number) : '-'}</td>
            <td><small>${transaction.user_display_name ? escapeHtml(transaction.user_display_name) : '-'}</small></td>
            <td><small>${transaction.notes ? escapeHtml(transaction.notes) : '-'}</small></td>
          </tr>
        `;
      }).join('');
    }

    // Replaces the shared one on pages that include this modal, so quotes have to be escaped here too.
    function escapeHtml(text) {
      const div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function fmtQty(n) {
      const v = parseFloat(n) || 0;
      return Number.isInteger(v) ? v.toString() : v.toFixed(1).replace(/\.0$/, '');
    }

    function getTransactionTypeBadge(type) {
      const badges = {
        'receipt': '<span class="badge text-bg-success">Receipt</span>',
        'shipment': '<span class="badge text-bg-info">Shipment</span>',
        'adjustment': '<span class="badge text-bg-warning">Adjustment</span>',
        'transfer': '<span class="badge text-bg-primary">Transfer</span>',
        'return': '<span class="badge text-bg-secondary">Return</span>',
        'cycle_count': '<span class="badge text-bg-purple">Cycle Count</span>',
        'job_issue': '<span class="badge text-bg-orange">Job Issue</span>',
      };
      return badges[type] || '<span class="badge">' + type + '</span>';
    }

    async function exportProductTransactions(productId) {
      try {
        const typeFilter = document.getElementById('activityTypeFilter').value;
        let url = `/transactions-export?product_id=${productId}`;

        if (typeFilter) {
          url += `&type=${typeFilter}`;
        }

        const response = await fetch(`${API_BASE}${url}`, {
          method: 'GET',
          headers: {
            'Accept': 'text/csv'
          }
        });

        if (!response.ok) {
          throw new Error('Export failed');
        }

        const blob = await response.blob();
        const downloadUrl = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = downloadUrl;
        a.download = `transactions_export_${productId}_${new Date().toISOString().split('T')[0]}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(downloadUrl);

        showNotification('Transactions exported successfully', 'success');
      } catch (error) {
        console.error('Error exporting transactions:', error);
        showNotification('Error exporting transactions: ' + error.message, 'danger');
      }
    }

    // ========== CONFIGURATOR & BOM ==========
    let currentBOM = [];
    let allProducts = []; // For part selector

    async function loadProductBOM(productId) {
      try {
        document.getElementById('bomLoading').style.display = 'block';
        document.getElementById('bomContent').style.display = 'none';

        const response = await apiCall(`/products/${productId}/required-parts`);
        const data = await response.json();
        currentBOM = Array.isArray(data) ? data : (data.data || []);
        renderBOM();

        document.getElementById('bomCount').textContent = currentBOM.length;
        document.getElementById('bomLoading').style.display = 'none';
        document.getElementById('bomContent').style.display = 'block';

        // Load where-used
        loadWhereUsed(productId);
      } catch (error) {
        console.error('Error loading BOM:', error);
        document.getElementById('bomLoading').style.display = 'none';
        document.getElementById('bomContent').innerHTML = '<div class="alert alert-danger">Error loading BOM</div>';
      }
    }

    function renderBOM() {
      const tbody = document.getElementById('bomTableBody');

      if (currentBOM.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No parts in BOM</td></tr>';
        return;
      }

      tbody.innerHTML = currentBOM.map(part => {
        const finishPolicyBadge = getFinishPolicyBadge(part.finish_policy, part.specific_finish);
        const optionalBadge = part.is_optional
          ? '<span class="badge text-bg-secondary">Optional</span>'
          : '<span class="badge text-bg-success">Required</span>';

        return `
          <tr>
            <td><strong>${escapeHtml(part.required_product.sku)}</strong></td>
            <td>${escapeHtml(part.required_product.description)}</td>
            <td class="text-end">${part.quantity}</td>
            <td>${finishPolicyBadge}</td>
            <td>${optionalBadge}</td>
            <td><small>${part.notes ? escapeHtml(part.notes) : '-'}</small></td>
            <td>
              <div class="btn-group">
                <button class="btn btn-sm btn-ghost-primary" onclick="editRequiredPart(${part.id})" data-permission="inventory.edit">
                  <i class="ti ti-edit"></i>
                </button>
                <button class="btn btn-sm btn-ghost-danger" onclick="deleteRequiredPart(${part.id})" data-permission="inventory.delete">
                  <i class="ti ti-trash"></i>
                </button>
              </div>
            </td>
          </tr>
        `;
      }).join('');

      // Apply action permissions to dynamically created buttons
      if (typeof applyActionPermissions === 'function') {
        applyActionPermissions();
      }
    }

    function getFinishPolicyBadge(policy, specificFinish) {
      const badges = {
        'same_as_parent': '<span class="badge text-bg-primary">Same as Parent</span>',
        'specific': `<span class="badge text-bg-info">Specific: ${specificFinish || '?'}</span>`,
        'any': '<span class="badge text-bg-secondary">Any</span>',
      };
      return badges[policy] || policy;
    }

    async function loadWhereUsed(productId) {
      try {
        const response = await apiCall(`/products/${productId}/where-used`);
        const data = await response.json();
        const whereUsed = Array.isArray(data) ? data : (data.data || []);

        const container = document.getElementById('whereUsedContent');

        if (whereUsed.length === 0) {
          container.innerHTML = '<p class="text-muted">This part is not used in any other products</p>';
          return;
        }

        container.innerHTML = `
          <div class="table-responsive">
            <table class="table table-sm">
              <thead>
                <tr>
                  <th>Product SKU</th>
                  <th>Description</th>
                  <th class="text-end">Quantity</th>
                  <th>Finish Policy</th>
                </tr>
              </thead>
              <tbody>
                ${whereUsed.map(item => `
                  <tr>
                    <td>${escapeHtml(item.sku)}</td>
                    <td>${escapeHtml(item.description)}</td>
                    <td class="text-end">${item.quantity}</td>
                    <td>${getFinishPolicyBadge(item.finish_policy)}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        `;
      } catch (error) {
        console.error('Error loading where-used:', error);
        document.getElementById('whereUsedContent').innerHTML = '<p class="text-danger">Error loading where-used information</p>';
      }
    }

    function showAddRequiredPartForm() {
      document.getElementById('requiredPartId').value = '';
      document.getElementById('requiredPartForm').reset();
      document.getElementById('addRequiredPartForm').style.display = 'block';
      document.getElementById('specificFinishGroup').style.display = 'none';

      // Load product list for selector
      loadProductsForSelector();
    }

    function hideRequiredPartForm() {
      document.getElementById('addRequiredPartForm').style.display = 'none';
    }

    async function loadProductsForSelector() {
      try {
        const response = await apiCall('/products?per_page=all&is_active=1');
        allProducts = response.data || response;

        const select = document.getElementById('requiredProductId');
        select.innerHTML = '<option value="">Search and select...</option>';

        allProducts.forEach(product => {
          const option = document.createElement('option');
          option.value = product.id;
          option.textContent = `${product.sku} - ${product.description}`;
          select.appendChild(option);
        });
      } catch (error) {
        console.error('Error loading products:', error);
      }
    }

    // Handle finish policy change
    document.addEventListener('DOMContentLoaded', () => {
      const finishPolicySelect = document.getElementById('requiredFinishPolicy');
      if (finishPolicySelect) {
        finishPolicySelect.addEventListener('change', function() {
          const specificGroup = document.getElementById('specificFinishGroup');
          if (this.value === 'specific') {
            specificGroup.style.display = 'block';
            // Populate finish codes
            const finishSelect = document.getElementById('requiredSpecificFinish');
            finishSelect.innerHTML = '<option value="">Select...</option>';
            Object.entries(finishCodes).forEach(([code, name]) => {
              const option = document.createElement('option');
              option.value = code;
              option.textContent = `${code} - ${name}`;
              finishSelect.appendChild(option);
            });
          } else {
            specificGroup.style.display = 'none';
          }
        });
      }

      // Handle form submission
      const requiredPartForm = document.getElementById('requiredPartForm');
      if (requiredPartForm) {
        requiredPartForm.addEventListener('submit', handleRequiredPartSubmit);
      }
    });

    async function handleRequiredPartSubmit(e) {
      e.preventDefault();

      const formData = {
        required_product_id: parseInt(document.getElementById('requiredProductId').value),
        quantity: parseFloat(document.getElementById('requiredQuantity').value),
        finish_policy: document.getElementById('requiredFinishPolicy').value,
        specific_finish: document.getElementById('requiredSpecificFinish').value || null,
        is_optional: document.getElementById('requiredIsOptional').checked,
        notes: document.getElementById('requiredNotes').value || null,
        sort_order: parseInt(document.getElementById('requiredSortOrder').value) || 0,
      };

      try {
        const partId = document.getElementById('requiredPartId').value;

        if (partId) {
          // Update existing part
          await apiCall(`/products/${currentProductId}/required-parts/${partId}`, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formData),
          });
          showNotification('Required part updated successfully', 'success');
        } else {
          // Add new part
          await apiCall(`/products/${currentProductId}/required-parts`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formData),
          });
          showNotification('Required part added successfully', 'success');
        }

        hideRequiredPartForm();
        loadProductBOM(currentProductId);
      } catch (error) {
        console.error('Error saving required part:', error);
        showNotification(error.message || 'Error saving required part', 'danger');
      }
    }

    async function editRequiredPart(partId) {
      const part = currentBOM.find(p => p.id === partId);
      if (!part) return;

      document.getElementById('requiredPartId').value = part.id;
      document.getElementById('requiredProductId').value = part.required_product_id;
      document.getElementById('requiredQuantity').value = part.quantity;
      document.getElementById('requiredFinishPolicy').value = part.finish_policy;
      document.getElementById('requiredSpecificFinish').value = part.specific_finish || '';
      document.getElementById('requiredIsOptional').checked = part.is_optional;
      document.getElementById('requiredNotes').value = part.notes || '';
      document.getElementById('requiredSortOrder').value = part.sort_order || 0;

      if (part.finish_policy === 'specific') {
        document.getElementById('specificFinishGroup').style.display = 'block';
      }

      document.getElementById('addRequiredPartForm').style.display = 'block';
      await loadProductsForSelector();
    }

    async function deleteRequiredPart(partId) {
      if (!confirm('Are you sure you want to remove this part from the BOM?')) {
        return;
      }

      try {
        await apiCall(`/products/${currentProductId}/required-parts/${partId}`, {
          method: 'DELETE',
        });
        showNotification('Required part removed successfully', 'success');
        loadProductBOM(currentProductId);
      } catch (error) {
        console.error('Error deleting required part:', error);
        showNotification(error.message || 'Error deleting required part', 'danger');
      }
    }

    async function explodeBOM(productId) {
      try {
        const response = await apiCall(`/products/${productId}/bom-explosion?quantity=1`);

        // Display explosion results in a modal or alert
        let message = `BOM Explosion for ${response.product.sku}\n\n`;
        message += `Total unique parts: ${response.total_parts}\n\n`;
        message += 'Summary:\n';
        response.summary.forEach(part => {
          message += `- ${part.sku}: ${part.total_quantity} ${part.finish ? '(' + part.finish + ')' : ''}\n`;
        });

        alert(message);
      } catch (error) {
        console.error('Error exploding BOM:', error);
        showNotification('Error exploding BOM', 'danger');
      }
    }

    async function checkBOMAvailability(productId) {
      try {
        const response = await apiCall(`/products/${productId}/bom-availability?quantity=1`);

        let message = `BOM Availability Check\n\n`;
        message += response.all_available ? '✓ All parts available!\n\n' : '⚠ Some parts not available\n\n';

        response.parts.forEach(part => {
          const icon = part.is_available ? '✓' : '✗';
          message += `${icon} ${part.sku}: Need ${part.required}, Have ${part.available}`;
          if (part.shortage > 0) {
            message += ` (Short: ${part.shortage})`;
          }
          message += '\n';
        });

        alert(message);
      } catch (error) {
        console.error('Error checking availability:', error);
        showNotification('Error checking BOM availability', 'danger');
      }
    }

    async function loadReservationStatistics(productId) {
      try {
        const response = await apiCall(`/products/${productId}/reservations/statistics`);
        const stats = await response.json();

        document.getElementById('statActiveReservations').textContent = stats.active_reservations_count;
        document.getElementById('statQuantityCommitted').textContent = stats.quantity_committed.toLocaleString();
        document.getElementById('statATP').textContent = stats.atp.toLocaleString();
        document.getElementById('statOverdueReservations').textContent = stats.overdue_reservations;
        document.getElementById('statUpcomingReservations').textContent = stats.upcoming_reservations;

        // Update available for reservation message
        document.getElementById('availableForReservation').textContent =
          `${stats.atp} units available to reserve`;
      } catch (error) {
        console.error('Error loading reservation statistics:', error);
      }
    }

    async function loadAllJobs() {
      try {
        const response = await apiCall('/jobs');
        const jobs = await response.json();

        const datalist = document.getElementById('existingJobs');
        datalist.innerHTML = '';
        jobs.forEach(job => {
          const option = document.createElement('option');
          option.value = job.job_number;
          option.setAttribute('data-name', job.job_name || '');
          datalist.appendChild(option);
        });
      } catch (error) {
        console.error('Error loading jobs:', error);
      }
    }

    function renderReservationsTable() {
      const tbody = document.getElementById('reservationsTableBody');

      // Filter reservations based on current filter
      let filteredReservations = currentProductReservations;
      if (currentReservationFilter !== 'all') {
        filteredReservations = currentProductReservations.filter(r => r.status === currentReservationFilter);
      }

      if (filteredReservations.length === 0) {
        tbody.innerHTML = `
          <tr>
            <td colspan="8" class="text-center text-muted py-5">
              <i class="ti ti-clipboard-check" style="font-size: 2rem;"></i>
              <p class="mb-0">No ${currentReservationFilter !== 'all' ? currentReservationFilter : ''} reservations</p>
              ${currentReservationFilter === 'all' ? '<button class="btn btn-sm btn-primary mt-2" onclick="showAddReservationForm()">Reserve First Item</button>' : ''}
            </td>
          </tr>
        `;
        return;
      }

      tbody.innerHTML = filteredReservations.map(reservation => {
        const statusBadge = getReservationStatusBadge(reservation.status);
        const remaining = reservation.quantity_reserved - reservation.quantity_fulfilled;
        const reservedBy = reservation.reserved_by ? `by ${reservation.reserved_by.name}` : '';
        const requiredDate = reservation.required_date ? new Date(reservation.required_date).toLocaleDateString() : '-';
        const isOverdue = reservation.required_date && new Date(reservation.required_date) < new Date() && (reservation.status === 'active' || reservation.status === 'partially_fulfilled');

        return `
          <tr ${isOverdue ? 'class="table-danger"' : ''}>
            <td>
              <strong>${reservation.job_number}</strong>
              ${reservation.job_name ? `<br><small class="text-muted">${reservation.job_name}</small>` : ''}
              ${reservedBy ? `<br><small class="text-muted">${reservedBy}</small>` : ''}
            </td>
            <td>${new Date(reservation.reserved_date).toLocaleDateString()}</td>
            <td>${requiredDate}${isOverdue ? ' <span class="badge text-bg-danger">OVERDUE</span>' : ''}</td>
            <td class="text-end">${fmtQty(reservation.quantity_reserved)}</td>
            <td class="text-end">${fmtQty(reservation.quantity_fulfilled)}</td>
            <td class="text-end"><strong>${fmtQty(remaining)}</strong></td>
            <td>${statusBadge}</td>
            <td class="table-actions">
              <div class="btn-group">
                ${(reservation.status === 'active' || reservation.status === 'partially_fulfilled') ? `
                  <button class="btn btn-sm btn-icon btn-ghost-success" onclick="showFulfillModal(${reservation.id})" title="Fulfill" data-permission="orders.edit">
                    <i class="ti ti-check"></i>
                  </button>
                  <button class="btn btn-sm btn-icon btn-ghost-warning" onclick="releaseReservation(${reservation.id})" title="Release/Cancel" data-permission="orders.edit">
                    <i class="ti ti-x"></i>
                  </button>
                  <button class="btn btn-sm btn-icon btn-ghost-primary" onclick="editReservation(${reservation.id})" title="Edit" data-permission="orders.edit">
                    <i class="ti ti-edit"></i>
                  </button>
                ` : ''}
                ${(reservation.status === 'fulfilled' || reservation.status === 'cancelled') ? `
                  <button class="btn btn-sm btn-icon btn-ghost-danger" onclick="deleteReservation(${reservation.id})" title="Delete" data-permission="orders.delete">
                    <i class="ti ti-trash"></i>
                  </button>
                ` : ''}
              </div>
            </td>
          </tr>
        `;
      }).join('');

      // Apply action permissions to dynamically created buttons
      if (typeof applyActionPermissions === 'function') {
        applyActionPermissions();
      }
    }

    function getReservationStatusBadge(status) {
      const badges = {
        'active': '<span class="badge text-bg-warning">Active</span>',
        'partially_fulfilled': '<span class="badge text-bg-info">Partially Fulfilled</span>',
        'fulfilled': '<span class="badge text-bg-success">Fulfilled</span>',
        'cancelled': '<span class="badge text-bg-secondary">Cancelled</span>'
      };
      return badges[status] || badges['active'];
    }

    function filterReservations(filter) {
      currentReservationFilter = filter;

      // Update active tab
      document.querySelectorAll('#reservationFilterTabs .nav-link').forEach(link => {
        link.classList.remove('active');
        if (link.getAttribute('data-filter') === filter) {
          link.classList.add('active');
        }
      });

      renderReservationsTable();
    }

    function showAddReservationForm() {
      document.getElementById('reservationFormTitle').textContent = 'Reserve Inventory';
      document.getElementById('reservationForm').reset();
      document.getElementById('reservationId').value = '';
      document.getElementById('reservationDate').valueAsDate = new Date();
      document.getElementById('reservationFormCard').style.display = 'block';
      document.getElementById('reservationJobNumber').focus();
    }

    function hideReservationForm() {
      document.getElementById('reservationFormCard').style.display = 'none';
      document.getElementById('reservationForm').reset();
    }

    function editReservation(reservationId) {
      const reservation = currentProductReservations.find(r => r.id === reservationId);
      if (!reservation) return;

      document.getElementById('reservationFormTitle').textContent = 'Edit Reservation';
      document.getElementById('reservationId').value = reservation.id;
      document.getElementById('reservationJobNumber').value = reservation.job_number;
      document.getElementById('reservationJobName').value = reservation.job_name || '';
      document.getElementById('reservationQuantity').value = reservation.quantity_reserved;
      document.getElementById('reservationDate').value = reservation.reserved_date;
      document.getElementById('reservationRequiredDate').value = reservation.required_date || '';
      document.getElementById('reservationNotes').value = reservation.notes || '';
      document.getElementById('reservationFormCard').style.display = 'block';
      document.getElementById('reservationJobNumber').focus();
    }

    async function releaseReservation(reservationId) {
      const reservation = currentProductReservations.find(r => r.id === reservationId);
      if (!reservation) return;

      const notes = prompt(`Release reservation for ${reservation.job_number}?\n\nEnter notes (optional):`);
      if (notes === null) return; // User cancelled

      try {
        const response = await apiCall(`/products/${currentProductId}/reservations/${reservationId}/release`, {
          method: 'POST',
          body: JSON.stringify({ notes: notes || '' })
        });

        if (response.ok) {
          showNotification('Reservation released successfully', 'success');
          await loadProductReservations(currentProductId);
          if (typeof refreshTable === 'function') refreshTable(); // Refresh page table
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to release reservation', 'danger');
        }
      } catch (error) {
        console.error('Error releasing reservation:', error);
        showNotification('Failed to release reservation', 'danger');
      }
    }

    function showFulfillModal(reservationId) {
      const reservation = currentProductReservations.find(r => r.id === reservationId);
      if (!reservation) return;

      const remaining = Math.round((parseFloat(reservation.quantity_reserved) - parseFloat(reservation.quantity_fulfilled)) * 10) / 10;
      const quantity = prompt(`Fulfill reservation for ${reservation.job_number}\n\nRemaining: ${fmtQty(remaining)} units\nEnter quantity to fulfill:`);

      if (quantity === null) return; // User cancelled

      const qtyNum = Math.round(parseFloat(quantity) * 10) / 10;
      if (isNaN(qtyNum) || qtyNum <= 0) {
        showNotification('Please enter a valid quantity', 'warning');
        return;
      }

      fulfillReservation(reservationId, qtyNum);
    }

    async function fulfillReservation(reservationId, quantity) {
      try {
        const response = await apiCall(`/products/${currentProductId}/reservations/${reservationId}/fulfill`, {
          method: 'POST',
          body: JSON.stringify({
            quantity_fulfilled: quantity,
            notes: `Fulfilled ${quantity} units`
          })
        });

        if (response.ok) {
          showNotification('Reservation fulfilled successfully', 'success');
          await loadProductReservations(currentProductId);
          if (typeof refreshTable === 'function') refreshTable(); // Refresh page table
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to fulfill reservation', 'danger');
        }
      } catch (error) {
        console.error('Error fulfilling reservation:', error);
        showNotification('Failed to fulfill reservation', 'danger');
      }
    }

    async function deleteReservation(reservationId) {
      const reservation = currentProductReservations.find(r => r.id === reservationId);
      if (!reservation) return;

      if (!confirm(`Delete reservation for ${reservation.job_number}?\n\nThis action cannot be undone.`)) {
        return;
      }

      try {
        const response = await apiCall(`/products/${currentProductId}/reservations/${reservationId}`, {
          method: 'DELETE'
        });

        if (response.ok) {
          showNotification('Reservation deleted successfully', 'success');
          await loadProductReservations(currentProductId);
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to delete reservation', 'danger');
        }
      } catch (error) {
        console.error('Error deleting reservation:', error);
        showNotification('Failed to delete reservation', 'danger');
      }
    }

    // Reservation Form Submit
    document.getElementById('reservationForm').addEventListener('submit', async (e) => {
      e.preventDefault();

      const reservationId = document.getElementById('reservationId').value;
      const formData = {
        job_number: document.getElementById('reservationJobNumber').value,
        job_name: document.getElementById('reservationJobName').value,
        quantity_reserved: parseInt(document.getElementById('reservationQuantity').value),
        reserved_date: document.getElementById('reservationDate').value,
        required_date: document.getElementById('reservationRequiredDate').value || null,
        notes: document.getElementById('reservationNotes').value
      };

      try {
        const saveBtn = document.getElementById('saveReservationBtn');
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';

        let response;
        if (reservationId) {
          // Update existing reservation
          response = await apiCall(`/products/${currentProductId}/reservations/${reservationId}`, {
            method: 'PUT',
            body: JSON.stringify(formData)
          });
        } else {
          // Create new reservation
          response = await apiCall(`/products/${currentProductId}/reservations`, {
            method: 'POST',
            body: JSON.stringify(formData)
          });
        }

        if (response.ok) {
          showNotification(reservationId ? 'Reservation updated successfully' : 'Inventory reserved successfully', 'success');
          hideReservationForm();
          await loadProductReservations(currentProductId);
          if (typeof refreshTable === 'function') refreshTable(); // Refresh page table
        } else {
          const error = await response.json();
          showNotification(error.message || 'Failed to save reservation', 'danger');
        }
      } catch (error) {
        console.error('Error saving reservation:', error);
        showNotification('Failed to save reservation', 'danger');
      } finally {
        const saveBtn = document.getElementById('saveReservationBtn');
        saveBtn.disabled = false;
        saveBtn.innerHTML = '<i class="ti ti-check me-1"></i>Reserve';
      }
    });

    // Activity table sort click handlers
    document.querySelectorAll('.sortable-activity').forEach(th => {
      th.addEventListener('click', function() {
        const col = this.dataset.col;
        if (col) sortActivityTable(col);
      });
    });
  </script>
@endpush
