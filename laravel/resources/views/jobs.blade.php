@extends('layouts.app')

@section('title', 'Jobs Management - ForgeDesk')

@section('styles')
.job-expand-wrap {
    background: var(--tblr-bg-surface-secondary, var(--tblr-light));
}
.job-tx-form-wrap {
    background: var(--tblr-bg-surface, var(--tblr-body-bg));
    border: 1px solid var(--tblr-border-color);
}
.card.bg-light {
    background: var(--tblr-bg-surface-secondary) !important;
}

/* --- Jobs dashboard polish --- */
.jobs-stats .card { border: 0; box-shadow: var(--tblr-card-box-shadow, 0 1px 2px rgba(0,0,0,.06)); }
.jobs-stats .card-body { padding: .85rem 1rem; }
.jobs-stats .stat-value { font-size: 1.65rem; font-weight: 600; line-height: 1.1; }
.jobs-stats .stat-label { font-size: .8rem; }

#jobsTable table { margin-bottom: 0; }
#jobsTable thead th {
    font-size: .7rem; letter-spacing: .04em; text-transform: uppercase;
    color: var(--tblr-secondary, #667382); font-weight: 600;
    border-bottom: 1px solid var(--tblr-border-color);
    white-space: nowrap;
}
#jobsTable tbody tr.job-row { cursor: pointer; }
#jobsTable tbody tr.job-row:hover > td { background: var(--tblr-bg-surface-secondary, #f6f7f9); }
#jobsTable td.col-meta { color: var(--tblr-secondary, #667382); white-space: nowrap; }
#jobsTable .chevron { transition: transform .15s ease; font-size: .85rem; color: var(--tblr-secondary); }
#jobsTable .job-count { min-width: 1.6rem; display: inline-block; text-align: center; }

.job-expand-wrap .job-expand-head {
    background: var(--tblr-bg-surface, var(--tblr-body-bg));
    border-bottom: 1px solid var(--tblr-border-color);
}
.job-expand-wrap .nav-tabs { border-bottom: 1px solid var(--tblr-border-color); }
.job-expand-wrap .nav-tabs .nav-link { padding: .5rem .85rem; }
.job-expand-wrap .job-detail-table { margin-bottom: 0; }
.job-expand-wrap .job-detail-table thead th {
    font-size: .68rem; letter-spacing: .04em; text-transform: uppercase;
    color: var(--tblr-secondary, #667382); font-weight: 600; white-space: nowrap;
}
.job-expand-wrap .job-detail-table td.col-meta { color: var(--tblr-secondary, #667382); white-space: nowrap; }
.job-expand-wrap .job-detail-empty { color: var(--tblr-secondary); font-size: .875rem; padding: .75rem .25rem; }
.job-tx-form-wrap .tx-results { max-height: 240px; overflow-y: auto; }

.jobs-toolbar { gap: .5rem; flex-wrap: nowrap; }
.jobs-toolbar .search-wrap { min-width: 200px; }
@media (max-width: 575.98px) {
    .jobs-toolbar { width: 100%; flex-wrap: wrap; }
    .jobs-toolbar .search-wrap { flex: 1 1 auto; }
}

/* --- Overhaul: slim stats, sortable headers, tighter rows --- */
.jobs-strip .js-stat { display: flex; align-items: baseline; gap: 6px; cursor: default; }
.jobs-strip .js-stat .n { font-size: 1.4rem; font-weight: 600; line-height: 1; }
.jobs-strip .js-stat .l { font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: var(--tblr-secondary-color); }
.jobs-strip .js-stat.clickable { cursor: pointer; }
.jobs-strip .js-stat.clickable:hover .l { color: var(--tblr-primary); }
#jobsTableEl { font-size: .8125rem; }
#jobsTableEl > :not(caption) > tr.job-row > * { padding-top: .3rem; padding-bottom: .3rem; }
#jobsTableEl .badge { font-size: .7rem; padding: .15rem .4rem; }
#jobsTableEl thead th[data-col] { cursor: pointer; user-select: none; }
#jobsTableEl thead th[data-col]:hover { color: var(--tblr-primary); }
#jobsTableEl thead th .sort-ind { margin-left: 3px; font-size: .7rem; }
.jobs-tabs .btn { font-size: .8125rem; }
.jobs-tabs .jt-cnt { margin-left: 4px; font-size: .7rem; opacity: .7; }
@endsection

@section('content')
    <div class="page-wrapper">
      <div class="page-header d-print-none">
        <div class="container-xl">
          <div class="row g-2 align-items-center">
            <div class="col">
              <div class="page-pretitle">Production</div>
              <h1 class="page-title">Jobs & Projects</h1>
            </div>
            <div class="col-auto ms-auto d-print-none">
              <div class="btn-list">
                <button class="btn btn-primary" onclick="showAddJobModal()">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-2"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 5l0 14" /><path d="M5 12l14 0" /></svg>
                  Add Job
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <main id="content" class="page-body">
        <div class="container-xl">
          <!-- Stats -->
          <div class="card mb-3 jobs-strip">
            <div class="card-body py-2 d-flex flex-wrap gap-4 align-items-center">
              <div class="js-stat"><span class="n" id="statTotalJobs">–</span><span class="l">Jobs</span></div>
              <div class="js-stat"><span class="n text-success" id="statActiveJobs">–</span><span class="l">Active</span></div>
              <div class="js-stat"><span class="n text-warning" id="statOnHoldJobs">–</span><span class="l">On hold</span></div>
              <div class="js-stat"><span class="n text-info" id="statCompletedJobs">–</span><span class="l">Completed</span></div>
              <div class="js-stat clickable ms-auto" onclick="setStatusFilter('overdue')" title="Active or on-hold jobs past their target date">
                <span class="n text-danger" id="statOverdueJobs">–</span><span class="l">Overdue</span></div>
              <div class="js-stat" title="Active jobs due within 7 days"><span class="n text-warning" id="statDueSoonJobs">–</span><span class="l">Due ≤ 7 days</span></div>
            </div>
          </div>

          <!-- Job Table -->
          <div class="row">
            <div class="col-12">
              <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                  <div class="btn-group jobs-tabs" id="jobsStatusTabs">
                    <button type="button" class="btn active" data-status="">All <span class="jt-cnt" data-jt="all"></span></button>
                    <button type="button" class="btn" data-status="active">Active <span class="jt-cnt" data-jt="active"></span></button>
                    <button type="button" class="btn" data-status="on_hold">On hold <span class="jt-cnt" data-jt="on_hold"></span></button>
                    <button type="button" class="btn" data-status="overdue">Overdue <span class="jt-cnt" data-jt="overdue"></span></button>
                    <button type="button" class="btn" data-status="completed">Completed <span class="jt-cnt" data-jt="completed"></span></button>
                    <button type="button" class="btn" data-status="cancelled">Cancelled <span class="jt-cnt" data-jt="cancelled"></span></button>
                    <button type="button" class="btn" data-status="permanent">Permanent <span class="jt-cnt" data-jt="permanent"></span></button>
                  </div>
                  <select id="filterStatus" style="display:none">
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="on_hold">On Hold</option>
                    <option value="overdue">Overdue</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="permanent">Permanent</option>
                  </select>
                  <span class="text-muted small ms-auto" id="jobsResultCount"></span>
                  <div class="jobs-toolbar d-flex align-items-center">
                    <div class="input-group input-group-sm search-wrap">
                      <span class="input-group-text">
                        <i class="ti ti-search"></i>
                      </span>
                      <input type="text" class="form-control" placeholder="Search job #, name, customer…" id="searchInput" autocomplete="off">
                    </div>
                    <div class="dropdown">
                      <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="jobs-columns-btn"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                        <i class="ti ti-columns me-1"></i>Columns
                      </button>
                      <div class="dropdown-menu dropdown-menu-end p-2" id="jobs-columns-menu" style="min-width:14rem;max-height:24rem;overflow:auto"></div>
                    </div>
                  </div>
                </div>
                <div class="card-body">
                  <div class="loading" id="loadingIndicator">
                    <div class="text-muted">Loading jobs...</div>
                  </div>

                  <div id="jobsTable" style="display: none;">
                    <div class="table-responsive">
                      <table class="table table-vcenter card-table table-hover" id="jobsTableEl">
                        <thead>
                          <tr>
                            <th data-col="job_number">Job&nbsp;#</th>
                            <th data-col="name">Name</th>
                            <th data-col="customer">Customer</th>
                            <th data-col="status">Status</th>
                            <th class="text-center" data-col="reservations">Res.</th>
                            <th class="text-center" data-col="work_orders">WOs</th>
                            <th class="text-center" data-col="shipments">Ship.</th>
                            <th data-col="start">Start</th>
                            <th data-col="target">Target</th>
                            <th class="text-end" data-col="days_left">Days&nbsp;left</th>
                            <th class="w-1"></th>
                          </tr>
                        </thead>
                        <tbody id="jobsTableBody">
                        </tbody>
                      </table>
                    </div>
                  </div>

                  <div id="emptyState" style="display: none;">
                    <div class="empty">
                      <div class="empty-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M14 3v4a1 1 0 0 0 1 1h4" /><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z" /></svg>
                      </div>
                      <p class="empty-title">No jobs found</p>
                      <p class="empty-subtitle text-muted">
                        Get started by creating your first job
                      </p>
                      <div class="empty-action">
                        <button class="btn btn-primary" onclick="showAddJobModal()">
                          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 5l0 14" /><path d="M5 12l14 0" /></svg>
                          Add Job
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </main>
    </div>

    <!-- Add/Edit Job Modal -->
    <div class="modal fade" id="jobModal" tabindex="-1">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="jobModalTitle">Add Job</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <form id="jobForm">
              <input type="hidden" id="jobId">

              <div id="jobCoreLockNote" class="alert alert-info py-2 mb-3" style="display:none">
                You can edit status and notes. Changing the job number, name, customer,
                project manager or dates needs the <strong>Jobs: Edit Core Details</strong> permission.
              </div>

              <!-- Basic Information -->
              <div class="card mb-3">
                <div class="card-header">
                  <h3 class="card-title">Basic Information</h3>
                </div>
                <div class="card-body">
                  <div class="row mb-3">
                    <div class="col-md-6">
                      <label class="form-label required">Job Number</label>
                      <input type="text" class="form-control" id="jobNumber" required>
                      <small class="form-text">Unique identifier for this job</small>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label required">Job Name</label>
                      <input type="text" class="form-control" id="jobName" required>
                    </div>
                  </div>

                  <div class="row mb-3">
                    <div class="col-md-4">
                      <label class="form-label">Customer Name</label>
                      <input type="text" class="form-control" id="customerName">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Project Manager</label>
                      <select class="form-select" id="projectManager" data-sort></select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Superintendent</label>
                      <select class="form-select" id="superintendent" data-sort></select>
                    </div>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Site Address</label>
                    <textarea class="form-control" id="siteAddress" rows="2"></textarea>
                  </div>
                </div>
              </div>

              <!-- Contact Information -->
              <div class="card mb-3">
                <div class="card-header">
                  <h3 class="card-title">Contact Information</h3>
                </div>
                <div class="card-body">
                  <div class="row mb-3">
                    <div class="col-md-6">
                      <label class="form-label">Contact Name</label>
                      <input type="text" class="form-control" id="contactName">
                    </div>
                    <div class="col-md-6">
                      <label class="form-label">Contact Phone</label>
                      <input type="tel" class="form-control" id="contactPhone">
                    </div>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Contact Email</label>
                    <input type="email" class="form-control" id="contactEmail">
                  </div>
                </div>
              </div>

              <!-- Project Details -->
              <div class="card mb-3">
                <div class="card-header">
                  <h3 class="card-title">Project Details</h3>
                </div>
                <div class="card-body">
                  <div class="row mb-3">
                    <div class="col-md-4">
                      <label class="form-label">Status</label>
                      <select class="form-select" id="status">
                        <option value="active">Active</option>
                        <option value="on_hold">On Hold</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="permanent">Permanent (never auto-completes)</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Start Date</label>
                      <input type="date" class="form-control" id="startDate">
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Target Completion</label>
                      <input type="date" class="form-control" id="targetCompletionDate">
                    </div>
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea class="form-control" id="notes" rows="3"></textarea>
                  </div>
                </div>
              </div>
            </form>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="saveJob()">Save Job</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Quick New Work Order Modal (from Job Details) -->
    <div class="modal fade" id="quickWoModal" tabindex="-1">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">New Work Order</h5>
            <button type="button" class="btn-close" onclick="hideModal(document.getElementById('quickWoModal'))"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="quickWoJobId">
            <div class="mb-3">
              <label class="form-label">Job</label>
              <input type="text" class="form-control" id="quickWoJobLabel" readonly>
            </div>
            <div class="mb-3">
              <label class="form-label">Date Issued</label>
              <input type="date" class="form-control" id="quickWoDateIssued">
            </div>
            <div class="mb-3">
              <label class="form-label">Material Delivery</label>
              <div class="input-group">
                <input type="text" class="form-control" id="quickWoMaterial" placeholder="Date, In Shop, or SOF">
                <button type="button" class="btn btn-outline-success" onclick="document.getElementById('quickWoMaterial').value='In Shop'">In Shop</button>
                <button type="button" class="btn btn-outline-warning" onclick="document.getElementById('quickWoMaterial').value='SOF'">SOF</button>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label">Notes</label>
              <textarea class="form-control" id="quickWoNotes" rows="2"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="hideModal(document.getElementById('quickWoModal'))">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="saveQuickWO()">Create Work Order</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Hardware Set Modal (shared across all job rows) -->
    <div class="modal fade" id="jobHwSetModal" tabindex="-1">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="job-hwset-modal-title">New Hardware Set</h5>
            <button type="button" class="btn-close" onclick="hideJobHwSetForm()"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="job-hwset-id">
            <div class="row g-2">
              <div class="col-md-8">
                <label class="form-label form-label-sm mb-1">Name</label>
                <input type="text" class="form-control form-control-sm" id="job-hwset-name">
              </div>
              <div class="col-md-4 d-flex align-items-end">
                <label class="form-check"><input class="form-check-input" type="checkbox" id="job-hwset-ispair" onchange="toggleJobHwSetLeafVisibility()"><span class="form-check-label">Pair</span></label>
              </div>
              <div class="col-12">
                <label class="form-label form-label-sm mb-1">Notes</label>
                <input type="text" class="form-control form-control-sm" id="job-hwset-notes" placeholder="Optional">
              </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-3 mb-1">
              <label class="form-label form-label-sm mb-0">Items</label>
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick="jobHwSetAddItemRow()"><i class="ti ti-plus"></i> Item</button>
            </div>
            <div id="job-hwset-items"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="hideJobHwSetForm()">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="submitJobHwSet()">Save Set</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Door Config Modal (shared across all job rows) -->
    <div class="modal fade" id="jobDoorConfigModal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">New Door/Frame Configuration</h5>
            <button type="button" class="btn-close" onclick="hideJobDoorConfigForm()"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label">Scope</label>
              <select class="form-select" id="job-doorcfg-scope">
                <option value="door_and_frame">Door and Frame</option>
                <option value="frame_only">Frame Only</option>
                <option value="door_only">Door Only</option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Door Tags (comma separated)</label>
              <input type="text" class="form-control" id="job-doorcfg-tags" placeholder="D1, D2">
              <div class="form-text">One tag per physical opening — this also sets the quantity (2 tags = qty 2) and becomes this configuration's name.</div>
            </div>
            <div class="mb-3">
              <label class="form-label">Notes</label>
              <input type="text" class="form-control" id="job-doorcfg-notes" placeholder="Optional">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="hideJobDoorConfigForm()">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="submitJobDoorConfig()">Create</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Add Reservation Modal -->
    <div class="modal fade" id="addReservationModal" tabindex="-1">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">New Manual Reservation</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <form id="addReservationForm">
              <input type="hidden" id="reservationJobId">

              <div class="row mb-3">
                <div class="col-md-6">
                  <label class="form-label required">Requested By</label>
                  <select class="form-select" id="reservationRequestedBy" required data-sort></select>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Needed By</label>
                  <input type="date" class="form-control" id="reservationNeededBy">
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Notes</label>
                <textarea class="form-control" id="reservationNotes" rows="2"></textarea>
              </div>

              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Items to Reserve</h3>
                  <div class="card-actions">
                    <button type="button" class="btn btn-sm btn-primary" onclick="showNewResAddItemForm()" id="newResAddItemBtn">
                      <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-sm"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 5l0 14" /><path d="M5 12l14 0" /></svg>
                      Add Item
                    </button>
                  </div>
                </div>
                <div class="card-body">
                  <!-- Inline add item form -->
                  <div id="newResAddItemForm" class="mb-3" style="display: none;">
                    <div class="card bg-light">
                      <div class="card-body">
                        <h4 class="card-title">Add Item</h4>
                        <div class="row">
                          <div class="col-md-8">
                            <div class="mb-3">
                              <label class="form-label">Product (Search by SKU, Part #, or Description)</label>
                              <input type="text" class="form-control" id="newResItemSearch" placeholder="Type to search...">
                              <input type="hidden" id="newResItemProductId">
                            </div>
                            <div id="newResSearchResults" class="list-group mb-3" style="max-height: 200px; overflow-y: auto; display: none;"></div>
                            <div id="newResSelectedProduct" style="display: none;" class="alert alert-success mb-3">
                              <strong>Selected:</strong> <span id="newResProductInfo"></span>
                            </div>
                          </div>
                          <div class="col-md-2">
                            <div class="mb-3">
                              <label class="form-label">Requested Qty</label>
                              <input type="number" class="form-control" id="newResItemRequestedQty" min="0.1" step="0.1" value="1">
                            </div>
                          </div>
                          <div class="col-md-2">
                            <div class="mb-3">
                              <label class="form-label">Committed Qty</label>
                              <input type="number" class="form-control" id="newResItemCommittedQty" min="0" step="0.1" value="0">
                              <small class="form-text">0 = auto</small>
                            </div>
                          </div>
                        </div>
                        <div class="d-flex gap-2">
                          <button type="button" class="btn btn-success" onclick="addItemToNewReservation()">
                            <i class="ti ti-check me-1"></i>Add Item
                          </button>
                          <button type="button" class="btn" onclick="hideNewResAddItemForm()">Cancel</button>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Items display -->
                  <div id="reservationItemsContainer">
                    <p class="text-muted">No items added yet. Click "Add Item" to begin.</p>
                  </div>
                </div>
              </div>
            </form>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="createJobReservation()">Create Reservation</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Material Check Modal -->
    <div class="modal modal-blur fade" id="materialCheckModal" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Material Check</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <!-- Upload Section -->
            <div class="card mb-3">
              <div class="card-body">
                <div class="mb-3">
                  <label class="form-label">Select File</label>
                  <input type="file" class="form-control" id="materialCheckFile" accept=".xlsx,.xlsm,.csv">
                  <small class="form-text">
                    <strong>EZ Estimate (.xlsx/.xlsm)</strong> — quantities in packs.<br>
                    <strong>CSV (.csv)</strong> — quantities in eaches; columns: <code>Qty</code>, <code>Part Number</code>, <code>Color Code</code> (optional).
                  </small>
                </div>
                <div class="mb-3">
                  <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="jobBoneyardSharedMode">
                    <span class="form-check-label fw-medium">Boneyard &amp; Shared Components only</span>
                  </label>
                  <small class="text-muted d-block mt-1">When enabled, availability is checked only against Boneyard items and Shared Components. Regular stock inventory is excluded from results.</small>
                </div>
                <button id="checkJobMaterialsBtn" class="btn btn-primary" onclick="checkJobMaterials()">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon me-2"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 11l3 3l8 -8" /><path d="M20 12v6a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2h9" /></svg>
                  Check Materials
                </button>
              </div>
            </div>

            <!-- Results Section -->
            <div id="materialCheckResults" style="display: none;">
              <div id="jobBoneyardSharedBanner" class="alert alert-warning d-flex align-items-center mb-3" style="display: none !important;">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon me-2"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 9v4" /><path d="M10.363 3.591l-8.106 13.534a1.914 1.914 0 0 0 1.636 2.871h16.214a1.914 1.914 0 0 0 1.636 -2.87l-8.106 -13.536a1.914 1.914 0 0 0 -3.274 0z" /><path d="M12 16h.01" /></svg>
                <strong>Boneyard &amp; Shared mode</strong>&nbsp;— Results show only Boneyard items and Shared Components. Parts available only in regular stock are reported as Not Found.
              </div>
              <!-- Summary Cards -->
              <div class="row row-deck row-cards mb-3">
                <div class="col-sm-6 col-lg-3">
                  <div class="card card-sm">
                    <div class="card-body">
                      <div class="subheader">Total Items</div>
                      <div class="h2 text-primary" id="mcStatTotal">0</div>
                    </div>
                  </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                  <div class="card card-sm">
                    <div class="card-body">
                      <div class="subheader">Available</div>
                      <div class="h2 text-success" id="mcStatAvailable">0</div>
                    </div>
                  </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                  <div class="card card-sm">
                    <div class="card-body">
                      <div class="subheader">Partial</div>
                      <div class="h2 text-warning" id="mcStatPartial">0</div>
                    </div>
                  </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                  <div class="card card-sm">
                    <div class="card-body">
                      <div class="subheader">Unavailable</div>
                      <div class="h2 text-danger" id="mcStatUnavailable">0</div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Results Table -->
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Material Check Results</h3>
                  <div class="ms-auto">
                    <button class="btn btn-success btn-sm" id="mcCommitButton" onclick="showCommitModal()" style="display: none;">
                      <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 12l5 5l10 -10" /></svg>
                      Create Reservation from Selected
                    </button>
                  </div>
                </div>
                <div class="card-body">
                  <div class="table-responsive">
                    <table class="table table-vcenter table-sm">
                      <thead>
                        <tr>
                          <th width="40"><input type="checkbox" id="mcSelectAll" onchange="toggleMcSelectAll()"></th>
                          <th>Status</th>
                          <th>Part #</th>
                          <th>Finish</th>
                          <th>SKU</th>
                          <th>Description</th>
                          <th>Required</th>
                          <th>Available</th>
                          <th>Shortage</th>
                        </tr>
                      </thead>
                      <tbody id="materialCheckTableBody">
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Commit Materials Modal -->
    <div class="modal fade" id="commitMaterialsModal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Create Reservation from Materials</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label required">Requested By</label>
              <select class="form-select" id="mcRequestedBy" required data-sort></select>
            </div>
            <div class="mb-3">
              <label class="form-label">Needed By</label>
              <input type="date" class="form-control" id="mcNeededBy">
            </div>
            <div class="mb-3">
              <label class="form-label">Notes</label>
              <textarea class="form-control" id="mcNotes" rows="3"></textarea>
            </div>
            <div class="alert alert-info">
              <strong id="mcSelectedCount">0</strong> items selected for reservation
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" onclick="commitJobMaterials()">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 12l5 5l10 -10" /></svg>
              Create Reservation
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Reservation Detail Modal -->
    <div class="modal modal-blur fade" id="reservationDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="reservationDetailTitle">Reservation Details</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" id="reservationDetailBody">
            <!-- Loaded dynamically -->
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <div id="reservationDetailActions" class="d-flex gap-2"></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Reservation Status Change Modal -->
    <div class="modal modal-blur fade" id="reservationStatusModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Change Reservation Status</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="resStatusChangeId">
            <div class="mb-3">
              <label class="form-label">New Status</label>
              <select class="form-select" id="resNewStatus">
                <option value="active">Active</option>
                <option value="in_progress">In Progress</option>
                <option value="fulfilled">Fulfilled</option>
                <option value="on_hold">On Hold</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>
            <div id="resStatusWarnings" class="alert alert-warning" style="display: none;"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="confirmReservationStatusChange()">Change Status</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Complete Reservation Modal -->
    <div class="modal modal-blur fade" id="reservationCompleteModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Complete Reservation</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="completeResId">
            <div class="alert alert-info">
              Enter the actual consumed quantities for each item. Items will be deducted from inventory. If nothing has been fulfilled yet, quantities start at the committed amounts.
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
                <tbody id="completeResItemsTable"></tbody>
              </table>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-success" onclick="confirmReservationComplete()">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 12l5 5l10 -10" /></svg>
              Complete Reservation
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Edit Reservation Modal -->
    <div class="modal modal-blur fade" id="editReservationModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Edit Reservation</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="editResId">

            <div class="card mb-3">
              <div class="card-header">
                <h3 class="card-title">Reservation Details</h3>
              </div>
              <div class="card-body">
                <div class="row">
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Requested By</label>
                      <select class="form-select" id="editResRequestedBy" data-sort></select>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="mb-3">
                      <label class="form-label">Needed By</label>
                      <input type="date" class="form-control" id="editResNeededBy">
                    </div>
                  </div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Notes</label>
                  <textarea class="form-control" id="editResNotes" rows="2" placeholder="Add any notes..."></textarea>
                </div>
              </div>
            </div>

            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Line Items</h3>
                <div class="card-actions">
                  <button type="button" class="btn btn-sm btn-primary" onclick="showEditResAddItemForm()" id="editResAddItemBtn">
                    <i class="ti ti-plus me-1"></i>Add Item
                  </button>
                </div>
              </div>
              <div class="card-body">
                <div id="editResAddItemFormContainer" class="mb-3" style="display: none;">
                  <div class="card bg-light">
                    <div class="card-body">
                      <h4 class="card-title">Add New Item</h4>
                      <div class="row">
                        <div class="col-md-6">
                          <label class="form-label">Product SKU</label>
                          <input type="text" class="form-control" id="editResNewItemSKU" placeholder="Enter SKU...">
                          <input type="hidden" id="editResNewItemProductId">
                        </div>
                        <div class="col-md-3">
                          <label class="form-label">Requested Qty</label>
                          <input type="number" class="form-control" id="editResNewItemRequestedQty" min="0.1" step="0.1" value="1">
                        </div>
                        <div class="col-md-3">
                          <label class="form-label">Committed Qty</label>
                          <input type="number" class="form-control" id="editResNewItemCommittedQty" min="0" step="0.1" value="0">
                        </div>
                      </div>
                      <div class="d-flex gap-2 mt-2">
                        <button type="button" class="btn btn-success" onclick="addItemToEditReservation()">
                          <i class="ti ti-check me-1"></i>Add Item
                        </button>
                        <button type="button" class="btn" onclick="hideEditResAddItemForm()">Cancel</button>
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
                    <tbody id="editResItemsBody"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="saveEditedReservation()">
              <i class="ti ti-device-floppy me-1"></i>Save Changes
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Edit Replace Item Modal -->
    <div class="modal modal-blur fade" id="editReplaceItemModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Replace Item</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="editReplaceItemIndex">
            <div class="alert alert-info">
              <strong>Replacing:</strong> <span id="editReplaceOldProduct"></span>
            </div>
            <div class="mb-3">
              <label class="form-label">Search for Replacement Product (by SKU, Part #, or Description)</label>
              <input type="text" class="form-control" id="editReplaceProductSearch" placeholder="Type to search...">
              <input type="hidden" id="editReplaceNewProductId">
            </div>
            <div id="editReplaceSearchResults" class="list-group mb-3" style="max-height: 300px; overflow-y: auto; display: none;"></div>
            <div id="editReplaceSelectedProduct" style="display: none;">
              <div class="card bg-light">
                <div class="card-body">
                  <h4 class="card-title">Selected Replacement</h4>
                  <div id="editReplaceProductDetails"></div>
                </div>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label">Reason for Replacement (Optional)</label>
              <textarea class="form-control" id="editReplaceReason" rows="2" placeholder="e.g., Finish color change requested"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="confirmEditReplaceItem()">
              <i class="ti ti-replace me-1"></i>Replace Item
            </button>
          </div>
        </div>
      </div>
    </div>

    @include('configurator.partials.panic-companions')
    <script>
        const jobsCsrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
        const jobsAPI = (url, opts = {}) => fetch(url, {
            ...opts,
            credentials: 'include',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': jobsCsrf(),
                ...(opts.headers || {}),
            },
        });
        // Prefers the first field-level validation message (e.g. from a 422's
        // `errors` object) over the generic top-level `message`, so specific
        // failures (like a hardware-set/opening type mismatch) are actually
        // legible instead of just "Validation failed".
        const apiErrorDetail = (err) => (err?.errors ? Object.values(err.errors).flat()[0] : null) || err?.message;

        let allJobs = [];
        let currentJob = null;
        let jobSort = { col: '', dir: 'asc' };

        const isOverdueJob = j => ['active', 'on_hold'].includes(j.status) && j.days_until_completion != null && Math.floor(Number(j.days_until_completion)) < 0;
        const isDueSoonJob = j => j.status === 'active' && j.days_until_completion != null && Math.floor(Number(j.days_until_completion)) >= 0 && Math.floor(Number(j.days_until_completion)) <= 7;

        const JOB_SORTERS = {
            job_number:   (a, b) => String(a.job_number).localeCompare(String(b.job_number), undefined, { numeric: true }),
            name:         (a, b) => String(a.job_name || '').localeCompare(String(b.job_name || '')),
            customer:     (a, b) => String(a.customer_name || '').localeCompare(String(b.customer_name || '')),
            status:       (a, b) => String(a.status_label || a.status).localeCompare(String(b.status_label || b.status)),
            reservations: (a, b) => (a.reservations_count || 0) - (b.reservations_count || 0),
            work_orders:  (a, b) => (a.work_orders_count || 0) - (b.work_orders_count || 0),
            shipments:    (a, b) => (a.shipments_count || 0) - (b.shipments_count || 0),
            start:        (a, b) => String(a.start_date || '').localeCompare(String(b.start_date || '')),
            target:       (a, b) => String(a.target_completion_date || '').localeCompare(String(b.target_completion_date || '')),
            days_left:    (a, b) => Number(a.days_until_completion) - Number(b.days_until_completion),
        };
        // Jobs missing the sorted value always sink to the bottom, either direction
        const JOB_SORT_VALUE = {
            start: j => j.start_date, target: j => j.target_completion_date,
            days_left: j => j.days_until_completion, customer: j => j.customer_name,
        };

        document.addEventListener('DOMContentLoaded', function() {
            const urlQ = new URLSearchParams(location.search);
            if (urlQ.get('status')) document.getElementById('filterStatus').value = urlQ.get('status');
            if (urlQ.get('q')) document.getElementById('searchInput').value = urlQ.get('q');
            if (JOB_SORTERS[urlQ.get('sort')]) jobSort = { col: urlQ.get('sort'), dir: urlQ.get('dir') === 'desc' ? 'desc' : 'asc' };
            initJobsColumnPrefs();
            loadJobs().then(() => {
                // Deep link from dashboard widgets: ?job=<id>
                const deepJob = parseInt(new URLSearchParams(location.search).get('job'), 10);
                if (deepJob && allJobs.some(j => j.id === deepJob)) {
                    toggleJobRow(deepJob);
                    document.querySelector(`tr[data-job-id="${deepJob}"]`)?.scrollIntoView({ block: 'center' });
                }
            });

            // Search and filter
            document.getElementById('searchInput').addEventListener('input', filterJobs);
            document.getElementById('filterStatus').addEventListener('change', filterJobs);

            document.getElementById('jobsStatusTabs').addEventListener('click', e => {
                const btn = e.target.closest('[data-status]');
                if (btn) setStatusFilter(btn.dataset.status);
            });
            document.querySelector('#jobsTableEl thead').addEventListener('click', e => {
                const th = e.target.closest('th[data-col]');
                if (!th) return;
                const col = th.dataset.col;
                if (jobSort.col === col) jobSort.dir = jobSort.dir === 'asc' ? 'desc' : 'asc';
                else jobSort = { col, dir: 'asc' };
                filterJobs();
            });
        });

        async function loadJobs() {
            try {
                document.getElementById('loadingIndicator').style.display = 'block';
                document.getElementById('jobsTable').style.display = 'none';
                document.getElementById('emptyState').style.display = 'none';

                const response = await jobsAPI('/api/v1/business-jobs');

                if (!response.ok) {
                    throw new Error('Failed to load jobs');
                }

                const data = await response.json();
                allJobs = data.jobs;

                updateStats();
                filterJobs();

                document.getElementById('loadingIndicator').style.display = 'none';

                if (allJobs.length === 0) {
                    document.getElementById('emptyState').style.display = 'block';
                } else {
                    document.getElementById('jobsTable').style.display = 'block';
                }
            } catch (error) {
                console.error('Error loading jobs:', error);
                alert('Failed to load jobs');
                document.getElementById('loadingIndicator').style.display = 'none';
            }
        }

        function updateStats() {
            const total = allJobs.length;
            const active = allJobs.filter(j => j.status === 'active').length;
            const onHold = allJobs.filter(j => j.status === 'on_hold').length;
            const completed = allJobs.filter(j => j.status === 'completed').length;

            document.getElementById('statTotalJobs').textContent = total;
            document.getElementById('statActiveJobs').textContent = active;
            document.getElementById('statOnHoldJobs').textContent = onHold;
            document.getElementById('statCompletedJobs').textContent = completed;
            document.getElementById('statOverdueJobs').textContent = allJobs.filter(isOverdueJob).length;
            document.getElementById('statDueSoonJobs').textContent = allJobs.filter(isDueSoonJob).length;

            const counts = { all: total, active, on_hold: onHold, completed,
                cancelled: allJobs.filter(j => j.status === 'cancelled').length,
                permanent: allJobs.filter(j => j.status === 'permanent').length,
                overdue: allJobs.filter(isOverdueJob).length };
            document.querySelectorAll('[data-jt]').forEach(el => { el.textContent = counts[el.dataset.jt] ?? ''; });
        }

        function setStatusFilter(status) {
            document.getElementById('filterStatus').value = status;
            filterJobs();
        }

        function displayJobs(jobs) {
            const tbody = document.getElementById('jobsTableBody');
            tbody.innerHTML = '';

            jobs.forEach(job => {
                const resCount = job.reservations_count || 0;
                const woCount = job.work_orders_count || 0;

                // Main row
                const tr = document.createElement('tr');
                tr.className = 'job-row';
                tr.dataset.jobId = job.id;
                tr.onclick = function(e) {
                    if (!e.target.closest('.action-buttons')) {
                        toggleJobRow(job.id);
                    }
                };
                const countCell = (n, cls) => n > 0
                    ? `<span class="badge ${cls} job-count">${n}</span>`
                    : `<span class="text-secondary job-count">–</span>`;
                tr.innerHTML = `
                    <td class="text-nowrap" data-col="job_number">
                        <i id="chevron-${job.id}" class="ti ti-chevron-right me-1 chevron"></i>
                        <strong>${escapeHtml(job.job_number)}</strong>
                    </td>
                    <td data-col="name">${escapeHtml(job.job_name)}</td>
                    <td class="col-meta" data-col="customer">${escapeHtml(job.customer_name || '–')}</td>
                    <td data-col="status"><span class="badge bg-${getStatusColor(job.status)}">${job.status_label}</span></td>
                    <td class="text-center" data-col="reservations">${countCell(resCount, 'bg-blue-lt text-blue')}</td>
                    <td class="text-center" data-col="work_orders">${countCell(woCount, 'bg-purple-lt text-purple')}</td>
                    <td class="text-center" data-col="shipments">${job.shipments_count ? `<span class="badge ${job.shipments_issues_count ? 'bg-red-lt text-red' : job.shipments_transit_count ? 'bg-cyan-lt text-cyan' : 'bg-azure-lt text-azure'} job-count" title="${job.shipments_transit_count ? job.shipments_transit_count + ' in transit' : ''}${job.shipments_issues_count ? ' ' + job.shipments_issues_count + ' with delivery issues' : ''}">${job.shipments_count}</span>` : '<span class="text-secondary job-count">–</span>'}</td>
                    <td class="col-meta" data-col="start">${jobDate(job.start_date)}</td>
                    <td class="col-meta" data-col="target">${jobDate(job.target_completion_date)}</td>
                    <td class="text-end" data-col="days_left">${getDaysRemaining(job.days_until_completion)}</td>
                    <td class="action-buttons text-end">
                        <div class="btn-list flex-nowrap justify-content-end">
                            <button class="btn btn-sm btn-icon btn-ghost-secondary" onclick="editJob(${job.id})" title="Edit" data-permission="jobs.edit">
                                <i class="ti ti-pencil"></i>
                            </button>
                            <button class="btn btn-sm btn-icon btn-ghost-danger" onclick="deleteJob(${job.id})" title="Delete" data-permission="jobs.delete">
                                <i class="ti ti-trash"></i>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);

                // Detail expand row
                const detailTr = document.createElement('tr');
                detailTr.id = `job-detail-${job.id}`;
                detailTr.style.display = 'none';
                detailTr.innerHTML = `
                    <td colspan="11" id="job-detail-cell-${job.id}" class="p-0">
                        <div class="border-top border-bottom job-expand-wrap">
                            <!-- Job header bar -->
                            <div class="job-expand-head d-flex flex-wrap align-items-center gap-2 px-3 py-2">
                                <strong>${escapeHtml(job.job_number)}</strong>
                                <span class="text-truncate">${escapeHtml(job.job_name)}</span>
                                <span class="badge bg-${getStatusColor(job.status)}">${job.status_label}</span>
                                <span class="text-secondary small">
                                    ${job.customer_name ? escapeHtml(job.customer_name) : 'No customer'}${job.project_manager ? ' · PM: ' + escapeHtml(job.project_manager) : ''}${job.superintendent ? ' · Super: ' + escapeHtml(job.superintendent) : ''}
                                </span>
                                <span class="text-secondary small">${jobDate(job.start_date)} → ${jobDate(job.target_completion_date)}</span>
                                <div class="ms-auto btn-list" id="job-tab-actions-${job.id}"></div>
                            </div>
                            <!-- Tabs -->
                            <ul class="nav nav-tabs px-3" id="job-tabs-${job.id}" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="job-tab-wo-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'wo')" type="button">
                                        <i class="ti ti-tool me-1"></i>Work Orders
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-wo-badge-${job.id}">${job.work_orders_count || 0}</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="job-tab-res-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'res')" type="button">
                                        <i class="ti ti-clipboard-list me-1"></i>Reservations
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-res-badge-${job.id}">${job.reservations_count || 0}</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="job-tab-tx-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'tx')" type="button">
                                        <i class="ti ti-receipt me-1"></i>Transactions
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-tx-badge-${job.id}">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation" data-permission="jobs.documents.view">
                                    <button class="nav-link" id="job-tab-doc-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'doc')" type="button">
                                        <i class="ti ti-files me-1"></i>Documents
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-doc-badge-${job.id}">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation" data-permission="configurator.view">
                                    <button class="nav-link" id="job-tab-doorcfg-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'doorcfg')" type="button">
                                        <i class="ti ti-door me-1"></i>Door Configs
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-doorcfg-badge-${job.id}">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation" data-permission="configurator.view">
                                    <button class="nav-link" id="job-tab-hwsets-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'hwsets')" type="button">
                                        <i class="ti ti-tools me-1"></i>Hardware Sets
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-hwsets-badge-${job.id}">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation" data-permission="shipments.view">
                                    <button class="nav-link" id="job-tab-ship-btn-${job.id}"
                                        onclick="switchJobTab(${job.id}, 'ship')" type="button">
                                        <i class="ti ti-package me-1"></i>Shipments
                                        <span class="badge bg-secondary-lt text-secondary ms-1" id="job-ship-badge-${job.id}">${job.shipments_count || 0}</span>
                                    </button>
                                </li>
                            </ul>
                            <!-- Tab panes -->
                            <div class="px-3 py-2">
                                <!-- Work Orders pane (default active) -->
                                <div id="job-pane-wo-${job.id}">
                                    <div id="detail-wo-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-wo-content-${job.id}" style="display:none;"></div>
                                </div>
                                <!-- Reservations pane -->
                                <div id="job-pane-res-${job.id}" style="display:none;">
                                    <div id="detail-res-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-res-content-${job.id}" style="display:none;"></div>
                                </div>
                                <!-- Transactions pane -->
                                <div id="job-pane-tx-${job.id}" style="display:none;">
                                    <div id="detail-tx-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-tx-content-${job.id}" style="display:none;"></div>
                                    <!-- Add transaction inline form -->
                                    <div id="job-tx-form-${job.id}" style="display:none;" class="mt-2 p-3 rounded job-tx-form-wrap">
                                        <h6 class="mb-2">New Transaction</h6>
                                        <div class="row g-2">
                                            <div class="col-12">
                                                <label class="form-label form-label-sm mb-1">Product</label>
                                                <input type="text" class="form-control form-control-sm" id="job-tx-product-search-${job.id}"
                                                    placeholder="Search SKU, part #, description…" autocomplete="off">
                                                <input type="hidden" id="job-tx-product-id-${job.id}">
                                                <div id="job-tx-product-results-${job.id}" class="list-group tx-results mt-1 border rounded" style="display:none;"></div>
                                                <div id="job-tx-product-selected-${job.id}" class="text-success small mt-1" style="display:none;"></div>
                                            </div>
                                            <div class="col-6 col-md-4">
                                                <label class="form-label form-label-sm mb-1">Type</label>
                                                <select class="form-select form-select-sm" id="job-tx-type-${job.id}">
                                                    <option value="job_issue">Issue (remove)</option>
                                                    <option value="receipt">Receipt (add)</option>
                                                    <option value="adjustment">Adjustment</option>
                                                    <option value="job_material_transfer">Return</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-3">
                                                <label class="form-label form-label-sm mb-1">Quantity</label>
                                                <input type="number" class="form-control form-control-sm" id="job-tx-qty-${job.id}"
                                                    inputmode="numeric" min="1" value="1">
                                            </div>
                                            <div class="col-12 col-md-5">
                                                <label class="form-label form-label-sm mb-1">Notes</label>
                                                <input type="text" class="form-control form-control-sm" id="job-tx-notes-${job.id}" placeholder="Optional">
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 mt-2">
                                            <button class="btn btn-primary btn-sm" onclick="submitJobTransaction(${job.id})">Save transaction</button>
                                            <button class="btn btn-link btn-sm text-secondary p-0" onclick="hideJobTxForm(${job.id})">Cancel</button>
                                        </div>
                                    </div>
                                </div>
                                <!-- Documents pane -->
                                <div id="job-pane-doc-${job.id}" style="display:none;">
                                    <div id="detail-doc-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-doc-content-${job.id}" style="display:none;"></div>
                                    <!-- Upload inline form -->
                                    <div id="job-doc-form-${job.id}" style="display:none;" class="mt-2 p-3 rounded job-tx-form-wrap">
                                        <h6 class="mb-2">Upload document</h6>
                                        <div class="row g-2">
                                            <div class="col-12 col-md-4">
                                                <label class="form-label form-label-sm mb-1">Type</label>
                                                <select class="form-select form-select-sm" id="job-doc-type-${job.id}" onchange="onJobDocTypeChange(${job.id})">
                                                    <option value="sof">SOF</option>
                                                    <option value="work_order">Work Order</option>
                                                    <option value="ez_estimate">EZ Estimate</option>
                                                    <option value="purchase_order">Purchase Order</option>
                                                    <option value="other">Other</option>
                                                </select>
                                            </div>
                                            <div class="col-12 col-md-8">
                                                <label class="form-label form-label-sm mb-1" id="job-doc-label-lbl-${job.id}">Label <span class="text-secondary">(optional)</span></label>
                                                <input type="text" class="form-control form-control-sm" id="job-doc-label-${job.id}" placeholder="e.g. PO #4821, revised SOF…">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label form-label-sm mb-1">File</label>
                                                <input type="file" class="form-control form-control-sm" id="job-doc-file-${job.id}"
                                                    accept=".pdf,.xlsx,.xlsm,.xls,.csv,.doc,.docx,.png,.jpg,.jpeg,.webp,.gif,.txt">
                                                <div class="form-text mt-1">PDF, Excel, Word, image or text — up to 25&nbsp;MB.</div>
                                            </div>
                                        </div>
                                        <div class="d-flex gap-2 mt-2">
                                            <button class="btn btn-primary btn-sm" id="job-doc-save-${job.id}" onclick="submitJobDocument(${job.id})">Upload</button>
                                            <button class="btn btn-link btn-sm text-secondary p-0" onclick="hideJobDocForm(${job.id})">Cancel</button>
                                        </div>
                                    </div>
                                </div>
                                <!-- Door Configs pane -->
                                <div id="job-pane-doorcfg-${job.id}" style="display:none;">
                                    <div id="detail-doorcfg-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-doorcfg-content-wrap-${job.id}" style="display:none;">
                                        <div class="d-flex justify-content-end mb-2">
                                            <button class="btn btn-sm btn-outline-primary" data-permission="configurator.edit" onclick="showJobDoorConfigForm(${job.id})"><i class="ti ti-plus me-1"></i>New Config</button>
                                        </div>
                                        <div id="detail-doorcfg-content-${job.id}"></div>
                                    </div>
                                </div>
                                <!-- Hardware Sets pane -->
                                <div id="job-pane-hwsets-${job.id}" style="display:none;">
                                    <div id="detail-hwsets-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-hwsets-content-${job.id}" style="display:none;">
                                        <div class="d-flex justify-content-end mb-2">
                                            <button class="btn btn-sm btn-outline-primary" data-permission="configurator.catalog.manage" onclick="showJobHwSetForm(${job.id})"><i class="ti ti-plus me-1"></i>New Set</button>
                                        </div>
                                        <div id="job-hwsets-list-${job.id}"></div>
                                        <div class="form-text mt-2">Sets are applied to openings from the Configurator's Hardware tab.</div>
                                    </div>
                                </div>
                                <!-- Shipments pane -->
                                <div id="job-pane-ship-${job.id}" style="display:none;">
                                    <div id="detail-ship-loading-${job.id}" class="text-muted small py-2">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Loading…
                                    </div>
                                    <div id="detail-ship-content-${job.id}" style="display:none;"></div>
                                </div>
                            </div>
                        </div>
                    </td>
                `;
                tbody.appendChild(detailTr);
            });

            applyJobsColumnOrder();
        }

        function filterJobs() {
            const search = document.getElementById('searchInput').value.trim();
            const statusFilter = document.getElementById('filterStatus').value;

            let filtered = allJobs;

            if (search) {
                filtered = fdSearch.filter(filtered, search, job => [job.job_number, job.job_name, job.customer_name]);
            }

            if (statusFilter === 'overdue') {
                filtered = filtered.filter(isOverdueJob);
            } else if (statusFilter) {
                filtered = filtered.filter(job => job.status === statusFilter);
            }

            if (jobSort.col && JOB_SORTERS[jobSort.col]) {
                const getVal = JOB_SORT_VALUE[jobSort.col];
                const dir = jobSort.dir === 'desc' ? -1 : 1;
                filtered = [...filtered].sort((a, b) => {
                    if (getVal) {
                        const am = getVal(a) == null || getVal(a) === '', bm = getVal(b) == null || getVal(b) === '';
                        if (am || bm) return am === bm ? 0 : (am ? 1 : -1);
                    }
                    return dir * JOB_SORTERS[jobSort.col](a, b);
                });
            }

            displayJobs(filtered);
            syncJobsUi(filtered.length, statusFilter, search);
        }

        function syncJobsUi(shown, statusFilter, search) {
            document.querySelectorAll('#jobsStatusTabs [data-status]').forEach(b => b.classList.toggle('active', b.dataset.status === statusFilter));
            document.getElementById('jobsResultCount').textContent = shown === allJobs.length ? `${allJobs.length} jobs` : `${shown} of ${allJobs.length} jobs`;
            document.querySelectorAll('#jobsTableEl thead th[data-col]').forEach(th => {
                th.querySelector('.sort-ind')?.remove();
                if (th.dataset.col === jobSort.col) {
                    th.insertAdjacentHTML('beforeend', `<i class="ti ti-chevron-${jobSort.dir === 'asc' ? 'up' : 'down'} sort-ind text-primary"></i>`);
                }
            });
            const q = new URLSearchParams(location.search); // keep ?job= for a pending deep link
            const set = (k, v) => v ? q.set(k, v) : q.delete(k);
            set('status', statusFilter);
            set('q', search);
            set('sort', jobSort.col);
            set('dir', jobSort.col && jobSort.dir === 'desc' ? 'desc' : '');
            history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
        }

        // ===== TABBED DETAIL HELPERS =====

        function switchJobTab(jobId, tab) {
            // Update button active states
            ['wo', 'res', 'tx', 'doc', 'doorcfg', 'hwsets', 'ship'].forEach(t => {
                const btn = document.getElementById(`job-tab-${t}-btn-${jobId}`);
                const pane = document.getElementById(`job-pane-${t}-${jobId}`);
                if (btn) btn.classList.toggle('active', t === tab);
                if (pane) pane.style.display = t === tab ? '' : 'none';
            });

            updateJobTabActions(jobId, tab);

            const key = `${jobId}-${tab}`;
            if (!jobTabLoaded[key]) {
                jobTabLoaded[key] = true;
                if (tab === 'wo') loadJobWorkOrders(jobId);
                else if (tab === 'res') loadJobReservationsInline(jobId);
                else if (tab === 'tx') loadJobTransactions(jobId);
                else if (tab === 'doc') loadJobDocuments(jobId);
                else if (tab === 'doorcfg') loadJobDoorConfigs(jobId);
                else if (tab === 'hwsets') loadJobHwSets(jobId);
                else if (tab === 'ship') loadJobShipments(jobId);
            }
        }

        function updateJobTabActions(jobId, tab) {
            const actionsEl = document.getElementById(`job-tab-actions-${jobId}`);
            if (!actionsEl) return;

            if (tab === 'wo') {
                actionsEl.innerHTML = typeof openNewWOForJob === 'function' ? `
                    <button class="btn btn-sm btn-outline-primary" onclick="currentJobForReservations = allJobs.find(j=>j.id===${jobId}); openNewWOForJob()" data-permission="fabrication.work-orders.create">
                        <i class="ti ti-plus me-1"></i>New Work Order
                    </button>` : '';
            } else if (tab === 'res') {
                actionsEl.innerHTML = `
                    <button class="btn btn-sm btn-outline-secondary" onclick="currentJobForReservations = allJobs.find(j=>j.id===${jobId}); showMaterialCheckModal()">
                        <i class="ti ti-clipboard-check me-1"></i>Material Check
                    </button>
                    <button class="btn btn-sm btn-outline-primary" onclick="currentJobForReservations = allJobs.find(j=>j.id===${jobId}); showAddReservationModal()">
                        <i class="ti ti-plus me-1"></i>New Reservation
                    </button>`;
            } else if (tab === 'tx') {
                actionsEl.innerHTML = `
                    <button class="btn btn-sm btn-outline-primary" onclick="showJobTxForm(${jobId})">
                        <i class="ti ti-plus me-1"></i>Add Transaction
                    </button>`;
            } else if (tab === 'ship') {
                actionsEl.innerHTML = `<a class="btn btn-sm btn-outline-secondary" data-permission="shipments.view" href="/shipments/queue"><i class="ti ti-calendar-event me-1"></i>Shipping Queue</a>
                    <a class="btn btn-sm btn-outline-primary" data-permission="shipments.manage" href="/shipments?job=${jobId}"><i class="ti ti-plus me-1"></i>New Shipment</a>`;
            } else if (tab === 'doc') {
                actionsEl.innerHTML = jobDocCanManage() ? `
                    <button class="btn btn-sm btn-outline-primary" data-permission="jobs.documents.manage" onclick="showJobDocForm(${jobId})">
                        <i class="ti ti-upload me-1"></i>Upload
                    </button>` : '';
            }
        }

        async function loadJobReservationsInline(jobId) {
            const loadingEl = document.getElementById(`detail-res-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-res-content-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'block';
            if (contentEl) contentEl.style.display = 'none';

            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/reservations`);
                const data = await r.json();
                const reservations = data.reservations || [];

                const badge = document.getElementById(`job-res-badge-${jobId}`);
                if (badge) badge.textContent = reservations.length;

                if (loadingEl) loadingEl.style.display = 'none';
                if (!contentEl) return;
                contentEl.style.display = 'block';

                if (reservations.length === 0) {
                    contentEl.innerHTML = '<p class="text-muted small mb-0">No reservations yet.</p>';
                    return;
                }

                contentEl.innerHTML = `
                    <div class="table-responsive">
                        <table class="table table-sm table-vcenter mb-0">
                            <thead>
                                <tr>
                                    <th>#</th><th>Status</th><th>Requested By</th>
                                    <th>Needed By</th><th>Items</th><th>Committed</th><th>Consumed</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody>
                                ${reservations.map(res => `
                                    <tr>
                                        <td><strong>#${res.reservation_id}</strong></td>
                                        <td><span class="badge bg-${getReservationStatusColor(res.status)}">${res.status_label}</span></td>
                                        <td>${escapeHtml(res.requested_by)}</td>
                                        <td>${res.needed_by || '-'}</td>
                                        <td>${res.items_count}</td>
                                        <td>${res.total_committed}</td>
                                        <td>${res.total_consumed}</td>
                                        <td>
                                            <button class="btn btn-sm btn-info" onclick="viewReservationDetails(${res.id})" title="View">
                                                <i class="ti ti-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>`;
            } catch (e) {
                console.error(e);
                if (loadingEl) loadingEl.style.display = 'none';
            }
        }

        async function loadJobTransactions(jobId) {
            const loadingEl = document.getElementById(`detail-tx-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-tx-content-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'block';
            if (contentEl) contentEl.style.display = 'none';

            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/transactions`);
                const data = await r.json();
                const txs = data.transactions || [];

                const badge = document.getElementById(`job-tx-badge-${jobId}`);
                if (badge) badge.textContent = txs.length;

                if (loadingEl) loadingEl.style.display = 'none';
                if (!contentEl) return;
                contentEl.style.display = 'block';

                if (txs.length === 0) {
                    contentEl.innerHTML = '<p class="text-muted small mb-0">No transactions recorded for this job yet.</p>';
                    return;
                }

                contentEl.innerHTML = `
                    <div class="table-responsive">
                        <table class="table table-sm table-vcenter mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th><th>Type</th><th>Product</th>
                                    <th class="text-end">Qty</th><th class="text-end">Before</th><th class="text-end">After</th>
                                    <th>Notes</th><th>By</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${txs.map(tx => {
                                    const qtyClass = tx.quantity >= 0 ? 'text-success' : 'text-danger';
                                    const qtySign  = tx.quantity >= 0 ? '+' : '';
                                    const typeColor = {
                                        job_issue: 'danger', receipt: 'success', adjustment: 'warning',
                                        job_material_transfer: 'info'
                                    }[tx.type] || 'secondary';
                                    return `<tr>
                                        <td class="text-muted small">${tx.transaction_date}</td>
                                        <td><span class="badge bg-${typeColor}">${escapeHtml(tx.type_label)}</span></td>
                                        <td>
                                            ${tx.product
                                                ? `<code>${escapeHtml(tx.product.sku)}</code> ${escapeHtml(tx.product.part_number || '')} ${escapeHtml(tx.product.finish || '')}`
                                                : '<span class="text-muted">—</span>'}
                                        </td>
                                        <td class="text-end fw-bold ${qtyClass}">${qtySign}${tx.quantity}</td>
                                        <td class="text-end text-muted small">${tx.quantity_before}</td>
                                        <td class="text-end text-muted small">${tx.quantity_after}</td>
                                        <td class="text-muted small">${escapeHtml(tx.notes || '')}</td>
                                        <td class="text-muted small">${escapeHtml(tx.user_name || '—')}</td>
                                    </tr>`;
                                }).join('')}
                            </tbody>
                        </table>
                    </div>`;
            } catch (e) {
                console.error(e);
                if (loadingEl) loadingEl.style.display = 'none';
            }
        }

        function showJobTxForm(jobId) {
            document.getElementById(`job-tx-form-${jobId}`).style.display = 'block';
        }
        function hideJobTxForm(jobId) {
            document.getElementById(`job-tx-form-${jobId}`).style.display = 'none';
            document.getElementById(`job-tx-product-id-${jobId}`).value = '';
            document.getElementById(`job-tx-product-search-${jobId}`).value = '';
            document.getElementById(`job-tx-product-selected-${jobId}`).style.display = 'none';
            document.getElementById(`job-tx-qty-${jobId}`).value = 1;
            document.getElementById(`job-tx-notes-${jobId}`).value = '';
        }

        // ===== JOB DOCUMENTS =====
        const JOB_DOC_TYPES = { sof: 'SOF', work_order: 'Work Order', ez_estimate: 'EZ Estimate', purchase_order: 'Purchase Order', other: 'Other' };

        function jobDocCanManage() {
            if (typeof isAdmin === 'function' && isAdmin()) return true;
            return typeof hasPermission === 'function' && hasPermission('jobs.documents.manage');
        }

        function fmtFileSize(bytes) {
            const b = Number(bytes) || 0;
            if (b < 1024) return b + ' B';
            if (b < 1048576) return (b / 1024).toFixed(0) + ' KB';
            return (b / 1048576).toFixed(1) + ' MB';
        }

        const SHIP_STATUS = {
            draft: ['Draft', 'secondary'], pre_check_done: ['Pre-check done', 'blue'], shipped: ['Shipped', 'cyan'], awaiting_verification: ['Awaiting verification', 'orange'],
            delivered: ['Delivered', 'success'], delivered_issues: ['Delivered – issues', 'danger'], cancelled: ['Cancelled', 'secondary'],
        };

        async function loadJobShipments(jobId) {
            const loadingEl = document.getElementById(`detail-ship-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-ship-content-${jobId}`);
            try {
                const r = await jobsAPI(`/api/v1/shipments?job_id=${jobId}`);
                if (!r.ok) {
                    contentEl.innerHTML = '<div class="job-detail-empty">You don’t have access to shipments.</div>';
                } else {
                    const rows = await r.json();
                    const badge = document.getElementById(`job-ship-badge-${jobId}`);
                    if (badge) badge.textContent = rows.filter(x => x.status !== 'cancelled').length;
                    contentEl.innerHTML = rows.length ? `<div class="table-responsive"><table class="table table-sm table-vcenter mb-0">
                        <thead><tr><th>Shipment</th><th>Loads</th><th>Status</th><th>Ship date</th><th>Destination</th></tr></thead><tbody>${rows.map(x => {
                            const st = SHIP_STATUS[x.status] || [x.status, 'secondary'];
                            return `<tr style="cursor:pointer" onclick="location.href='/shipments/${x.id}'">
                                <td class="fw-bold text-nowrap"><a href="/shipments/${x.id}">${escapeHtml(x.shipment_number)}</a></td>
                                <td>${x.loads.map(l => `<span class="badge bg-azure-lt">${escapeHtml(l.type.name)}</span>`).join(' ')}</td>
                                <td><span class="badge bg-${st[1]}-lt">${st[0]}</span></td>
                                <td>${x.ship_date ? x.ship_date.substring(0, 10) : '–'}</td>
                                <td class="text-secondary">${escapeHtml(x.destination || '')}</td></tr>`;
                        }).join('')}</tbody></table></div>` : '<div class="job-detail-empty">No shipments for this job yet.</div>';
                }
            } catch (e) {
                console.error(e);
                contentEl.innerHTML = '<div class="job-detail-empty">Failed to load shipments.</div>';
            } finally {
                if (loadingEl) loadingEl.style.display = 'none';
                if (contentEl) contentEl.style.display = 'block';
            }
        }

        async function loadJobDocuments(jobId) {
            const loadingEl = document.getElementById(`detail-doc-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-doc-content-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'block';
            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/documents`);
                if (!r.ok) {
                    if (contentEl) contentEl.innerHTML = '<div class="job-detail-empty">You don’t have access to this job’s documents.</div>';
                } else {
                    const data = await r.json();
                    renderJobDocuments(jobId, data.documents || []);
                }
            } catch (e) {
                console.error(e);
                if (contentEl) contentEl.innerHTML = '<div class="job-detail-empty">Failed to load documents.</div>';
            } finally {
                if (loadingEl) loadingEl.style.display = 'none';
                if (contentEl) contentEl.style.display = 'block';
            }
        }

        function renderJobDocuments(jobId, docs) {
            const contentEl = document.getElementById(`detail-doc-content-${jobId}`);
            if (!contentEl) return;
            const badge = document.getElementById(`job-doc-badge-${jobId}`);
            if (badge) badge.textContent = docs.length;
            const canManage = jobDocCanManage();

            const section = (typeKey) => {
                const rows = docs.filter(d => d.doc_type === typeKey);
                const items = rows.length ? rows.map(d => `
                    <div class="d-flex align-items-center gap-2 py-1">
                        <i class="ti ti-file-text text-secondary"></i>
                        <a href="${d.download_url}" target="_blank" rel="noopener" class="fw-medium text-decoration-none">${escapeHtml(d.original_name)}</a>
                        ${d.label ? `<span class="text-secondary small">— ${escapeHtml(d.label)}</span>` : ''}
                        <span class="text-secondary small ms-auto">${fmtFileSize(d.file_size)} · ${jobDate(d.created_at)}${d.uploaded_by_name ? ' · ' + escapeHtml(d.uploaded_by_name) : ''}</span>
                        ${canManage ? `<button class="btn btn-sm btn-icon btn-ghost-danger" data-permission="jobs.documents.manage" title="Delete" onclick="deleteJobDocument(${jobId}, ${d.id})"><i class="ti ti-trash"></i></button>` : ''}
                    </div>`).join('')
                    : '<div class="text-secondary small py-1">None</div>';
                return `
                    <div class="mb-3">
                        <div class="subheader mb-1">${JOB_DOC_TYPES[typeKey]}</div>
                        ${items}
                    </div>`;
            };

            contentEl.innerHTML = Object.keys(JOB_DOC_TYPES).map(section).join('');
        }

        async function loadJobDoorConfigs(jobId) {
            const loadingEl = document.getElementById(`detail-doorcfg-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-doorcfg-content-${jobId}`);
            const wrapEl = document.getElementById(`detail-doorcfg-content-wrap-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'block';
            try {
                const r = await jobsAPI(`/api/v1/door-frame-configurations?business_job_id=${jobId}`);
                if (!r.ok) {
                    if (contentEl) contentEl.innerHTML = '<div class="job-detail-empty">You don’t have access to this job’s door configurations.</div>';
                } else {
                    const data = await r.json();
                    renderJobDoorConfigs(jobId, data.configurations || []);
                }
            } catch (e) {
                console.error(e);
                if (contentEl) contentEl.innerHTML = '<div class="job-detail-empty">Failed to load door configurations.</div>';
            } finally {
                if (loadingEl) loadingEl.style.display = 'none';
                if (wrapEl) wrapEl.style.display = 'block';
            }
        }

        function doorConfigStatusBadgeClass(status) {
            if (status === 'reserved') return 'bg-blue-lt';
            if (status === 'pre_released') return 'bg-cyan-lt';
            if (status === 'released' || status === 'in_progress' || status === 'completed') return 'bg-green-lt';
            return 'bg-yellow-lt';
        }

        function renderJobDoorConfigs(jobId, configs) {
            const contentEl = document.getElementById(`detail-doorcfg-content-${jobId}`);
            if (!contentEl) return;
            const badge = document.getElementById(`job-doorcfg-badge-${jobId}`);
            if (badge) badge.textContent = configs.length;

            if (!configs.length) {
                contentEl.innerHTML = '<div class="job-detail-empty">No door/frame configurations for this job yet.</div>';
                return;
            }

            const rows = configs.map(c => `
                <tr>
                    <td>${escapeHtml(c.door_tags || '—')}</td>
                    <td>${escapeHtml(c.scope_label)}</td>
                    <td><span class="badge ${doorConfigStatusBadgeClass(c.status)}">${escapeHtml(c.status_label)}</span></td>
                    <td>${c.quantity}</td>
                    <td>${c.work_order_release_token ? `<span class="badge bg-blue-lt">${escapeHtml(c.work_order_release_token)}</span>` : '<span class="text-secondary">—</span>'}</td>
                    <td class="text-end">
                        <a href="/config?job=${jobId}&config=${c.id}" class="btn btn-sm btn-outline-primary">Open</a>
                    </td>
                </tr>`).join('');

            contentEl.innerHTML = `
                <table class="table table-sm job-detail-table">
                    <thead><tr><th>Configuration</th><th>Scope</th><th>Status</th><th>Qty</th><th>WO</th><th></th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>`;
        }

        // Tracks which job's Door Config modal is currently open (shared
        // modal, same pattern as currentHwSetJobId for the Hardware Set modal).
        let currentDoorConfigJobId = null;

        async function showJobDoorConfigForm(jobId) {
            currentDoorConfigJobId = jobId;
            document.getElementById('job-doorcfg-scope').value = 'door_and_frame';
            document.getElementById('job-doorcfg-tags').value = '';
            document.getElementById('job-doorcfg-notes').value = '';
            showModal(document.getElementById('jobDoorConfigModal'));
        }

        function hideJobDoorConfigForm() {
            hideModal(document.getElementById('jobDoorConfigModal'));
        }

        async function submitJobDoorConfig() {
            const jobId = currentDoorConfigJobId;
            const tags = document.getElementById('job-doorcfg-tags').value.split(',').map(s => s.trim()).filter(Boolean);
            if (!tags.length) { showNotification('At least one door tag is required', 'warning'); return; }
            const payload = {
                business_job_id: jobId,
                job_scope: document.getElementById('job-doorcfg-scope').value,
                door_tags: tags,
                notes: document.getElementById('job-doorcfg-notes').value || null,
            };
            try {
                const res = await jobsAPI('/api/v1/door-frame-configurations', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
                });
                if (!res.ok) { const err = await res.json().catch(() => ({})); showNotification(apiErrorDetail(err) || 'Failed to create configuration', 'danger'); return; }
                const data = await res.json();
                const configId = data.configuration.id;

                hideJobDoorConfigForm();
                showNotification('Door/frame configuration created', 'success');
                // Refresh only this job's door-config list/badge — never the jobs table
                // itself, so the expanded row and active tab don't move.
                await loadJobDoorConfigs(jobId);
            } catch (err) { console.error(err); showNotification('Failed to create configuration', 'danger'); }
        }

        // ===== HARDWARE SETS =====

        let jobHwSets = {};
        let jobHwConfigsCache = {};
        let hwlibCategoriesCache = null;

        async function hwlibLoadItemsForPicker() {
            if (hwlibCategoriesCache) return hwlibCategoriesCache;
            const r = await jobsAPI('/api/v1/config/hwlib-catalog');
            const data = r.ok ? await r.json() : { categories: [] };
            hwlibCategoriesCache = (data.categories || []).slice().sort((a, b) => a.name.localeCompare(b.name));
            return hwlibCategoriesCache;
        }

        function hwlibFindItem(id) {
            for (const c of (hwlibCategoriesCache || [])) {
                const item = (c.items || []).find(i => i.id == id);
                if (item) return item;
            }
            return null;
        }

        // Categories with subcategories flatten into one option per
        // subcategory ("Category - Subcategory"); a category with
        // uncategorized items keeps/gets a plain "Category" option. Option
        // values are "c<id>" (category, no subcategory filter) or
        // "s<id>" (a specific subcategory) — mirrors the frame configurator's
        // hardware picker (resources/views/configurator/frame.blade.php).
        function hwlibBuildCategoryOptions() {
            const options = [];
            (hwlibCategoriesCache || []).forEach(c => {
                const items = c.items || [];
                const subs = c.subcategories || [];
                subs.forEach(s => {
                    if (items.some(i => i.subcategory_id == s.id)) {
                        options.push({ value: `s${s.id}`, label: `${c.name} - ${s.name}`, categoryId: c.id, subcategoryId: s.id });
                    }
                });
                if (items.some(i => !i.subcategory_id)) {
                    options.push({ value: `c${c.id}`, label: c.name, categoryId: c.id, subcategoryId: null });
                }
            });
            return options;
        }

        function hwlibCategoryOptionForItem(item) {
            if (!item) return null;
            const options = hwlibBuildCategoryOptions();
            return options.find(o => o.categoryId == item.category_id && o.subcategoryId == (item.subcategory_id || null));
        }

        function jobHwsiItemsForCategory(rowEl) {
            const value = rowEl.querySelector('.job-hwsi-category').value;
            const selected = hwlibBuildCategoryOptions().find(o => o.value === value);
            const cat = selected ? (hwlibCategoriesCache || []).find(c => c.id == selected.categoryId) : null;
            let items = cat?.items || [];
            if (selected) {
                items = selected.subcategoryId
                    ? items.filter(i => i.subcategory_id == selected.subcategoryId)
                    : items.filter(i => !i.subcategory_id);
            }
            return items;
        }

        function jobHwsiRenderCategorySelect(rowEl) {
            const catSelect = rowEl.querySelector('.job-hwsi-category');
            const current = catSelect.value;
            const options = hwlibBuildCategoryOptions();
            catSelect.innerHTML = options.map(o => `<option value="${o.value}">${escapeHtml(o.label)}</option>`).join('');
            if (options.some(o => o.value === current)) catSelect.value = current;
            jobHwsiFilterItems(rowEl);
        }

        function jobHwsiFilterItems(rowEl) {
            const items = jobHwsiItemsForCategory(rowEl);
            const mfrSelect = rowEl.querySelector('.job-hwsi-manufacturer');
            const mfrs = Array.from(new Set(items.map(i => i.manufacturer || ''))).sort((a, b) => a.localeCompare(b));
            mfrSelect.innerHTML = mfrs.map(m => `<option value="${escapeHtml(m)}">${m ? escapeHtml(m) : '(none)'}</option>`).join('');
            jobHwsiOnManufacturerChange(rowEl);
        }

        function jobHwsiOnManufacturerChange(rowEl) {
            const items = jobHwsiItemsForCategory(rowEl);
            const manufacturer = rowEl.querySelector('.job-hwsi-manufacturer').value;
            const filtered = items.filter(i => (i.manufacturer || '') === manufacturer);
            const itemSelect = rowEl.querySelector('.job-hwsi-item');
            itemSelect.innerHTML = filtered.map(i =>
                `<option value="${i.id}">${escapeHtml(i.name)}${i.pn ? ' — ' + escapeHtml(i.pn) : ''}${i.needs_review ? ' (needs review)' : ''}</option>`
            ).join('');
            jobHwsiRenderFunctionPicker(rowEl);
        }

        // Functions sharing a group_name render as a mutually-exclusive radio
        // group (with a "None" option); ungrouped functions render as
        // independent checkboxes. Radio group names are scoped per row (via
        // data-row-seq) so multiple item rows don't collide.
        function jobHwsiRenderFunctionPicker(rowEl, preselectedIds) {
            const seq = rowEl.dataset.rowSeq;
            const itemId = rowEl.querySelector('.job-hwsi-item').value;
            const item = itemId ? hwlibFindItem(itemId) : null;
            PanicCompanions.render(rowEl.querySelector('.job-hwsi-companions'), item, hwlibCategoriesCache || [],
                [...document.querySelectorAll('#job-hwset-items .job-hwsi-item')].map(s => s.value));
            const functions = item?.functions || [];
            const wrap = rowEl.querySelector('.job-hwsi-functions-wrap');
            const container = rowEl.querySelector('.job-hwsi-functions');
            if (!functions.length) {
                wrap.style.display = 'none';
                container.innerHTML = '';
                return;
            }
            const selected = new Set((preselectedIds || []).map(id => String(id)));
            const byGroup = {};
            functions.forEach(f => { (byGroup[f.group_name || ''] ||= []).push(f); });
            container.innerHTML = Object.keys(byGroup).sort().map(group => {
                const groupFns = byGroup[group];
                if (group) {
                    const name = `job-hwsi-func-group-${seq}-${group.replace(/[^a-z0-9]/gi, '_')}`;
                    const noneChecked = !groupFns.some(f => selected.has(String(f.id)));
                    return `<div>
                        <div class="text-muted small mb-1">${escapeHtml(group)}</div>
                        <div class="d-flex flex-wrap gap-2">
                            <label class="form-check form-check-inline"><input class="form-check-input job-hwsi-func-radio" type="radio" name="${name}" value="" ${noneChecked ? 'checked' : ''}><span class="form-check-label text-muted">None</span></label>
                            ${groupFns.map(f => `<label class="form-check form-check-inline"><input class="form-check-input job-hwsi-func-radio" type="radio" name="${name}" value="${f.id}" ${selected.has(String(f.id)) ? 'checked' : ''}><span class="form-check-label">${escapeHtml(f.label)} <span class="text-muted small">(${escapeHtml(f.code)})</span></span></label>`).join('')}
                        </div>
                    </div>`;
                }
                return `<div>
                    <div class="text-muted small mb-1">Options</div>
                    <div class="d-flex flex-wrap gap-2">
                        ${groupFns.map(f => `<label class="form-check form-check-inline"><input class="form-check-input job-hwsi-func-cb" type="checkbox" value="${f.id}" ${selected.has(String(f.id)) ? 'checked' : ''}><span class="form-check-label">${escapeHtml(f.label)} <span class="text-muted small">(${escapeHtml(f.code)})</span></span></label>`).join('')}
                    </div>
                </div>`;
            }).join('');
            wrap.style.display = '';
        }

        function jobHwsiCollectFunctionIds(rowEl) {
            const radios = Array.from(rowEl.querySelectorAll('.job-hwsi-func-radio:checked')).map(r => r.value).filter(Boolean);
            const checks = Array.from(rowEl.querySelectorAll('.job-hwsi-func-cb:checked')).map(c => c.value);
            return [...radios, ...checks].map(v => parseInt(v, 10));
        }

        let jobHwSetRowSeq = 0;

        // Populates a freshly-inserted row's Category/Manufacturer/Part
        // selects (and function picker), pre-selecting the existing item
        // when editing. Runs after the row's HTML is in the DOM since it
        // depends on the row's own elements.
        function jobHwsiInitRow(rowEl, row) {
            const item = row?.item_id ? hwlibFindItem(row.item_id) : (row?.item ? hwlibFindItem(row.item.id) : null);
            const catOption = hwlibCategoryOptionForItem(item);
            jobHwsiRenderCategorySelect(rowEl);
            if (catOption) {
                rowEl.querySelector('.job-hwsi-category').value = catOption.value;
                jobHwsiFilterItems(rowEl);
            }
            if (item) {
                rowEl.querySelector('.job-hwsi-manufacturer').value = item.manufacturer || '';
                jobHwsiOnManufacturerChange(rowEl);
                rowEl.querySelector('.job-hwsi-item').value = item.id;
            }
            const preselectedIds = (row?.functions || []).map(f => f.id);
            jobHwsiRenderFunctionPicker(rowEl, preselectedIds);
            // A saved row's strike and trim are rows of their own; only a newly picked panic asks.
            if (item) rowEl.querySelector('.job-hwsi-companions').innerHTML = '';
        }

        async function loadJobHwSets(jobId) {
            const loadingEl = document.getElementById(`detail-hwsets-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-hwsets-content-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'block';
            try {
                const [setsRes, configsRes] = await Promise.all([
                    jobsAPI(`/api/v1/config/hwlib-sets?business_job_id=${jobId}`),
                    jobsAPI(`/api/v1/door-frame-configurations?business_job_id=${jobId}`),
                ]);
                if (!setsRes.ok) {
                    if (contentEl) contentEl.innerHTML = '<div class="job-detail-empty">You don’t have access to this job’s hardware sets.</div>';
                } else {
                    const setsData = await setsRes.json();
                    const configsData = configsRes.ok ? await configsRes.json() : { configurations: [] };
                    jobHwSets[jobId] = setsData.sets || [];
                    jobHwConfigsCache[jobId] = configsData.configurations || [];
                    await hwlibLoadItemsForPicker();
                    renderJobHwSets(jobId);
                }
            } catch (e) {
                console.error(e);
                if (contentEl) contentEl.innerHTML = '<div class="job-detail-empty">Failed to load hardware sets.</div>';
            } finally {
                if (loadingEl) loadingEl.style.display = 'none';
                if (contentEl) contentEl.style.display = 'block';
            }
        }

        function renderJobHwSets(jobId) {
            const listEl = document.getElementById(`job-hwsets-list-${jobId}`);
            if (!listEl) return;
            const sets = jobHwSets[jobId] || [];
            const badge = document.getElementById(`job-hwsets-badge-${jobId}`);
            if (badge) badge.textContent = sets.length;

            if (!sets.length) {
                listEl.innerHTML = '<div class="job-detail-empty">No hardware sets for this job yet.</div>';
                return;
            }

            const appliedLabel = (c) => (c.doors || []).map(d => d.door_tag).filter(Boolean).join(', ') || `#${c.id}`;

            listEl.innerHTML = `
                <table class="table table-sm job-detail-table">
                    <thead><tr><th>Name</th><th>Items</th><th>Pair</th><th>Applied To</th><th></th></tr></thead>
                    <tbody>
                        ${sets.map(s => `
                            <tr>
                                <td>${escapeHtml(s.name)}</td>
                                <td>${(s.set_items || []).length}</td>
                                <td>${s.is_pair ? 'Yes' : 'No'}</td>
                                <td>${(s.applied_configurations || []).length
                                    ? s.applied_configurations.map(c => `<span class="badge bg-blue-lt">${escapeHtml(appliedLabel(c))}</span>`).join(' ')
                                    : '<span class="text-secondary">None</span>'}</td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-icon" data-permission="configurator.catalog.manage" onclick="editJobHwSet(${jobId}, ${s.id})"><i class="ti ti-pencil"></i></button>
                                    <button class="btn btn-sm btn-icon" data-permission="configurator.catalog.manage" title="Duplicate set" aria-label="Duplicate set" onclick="duplicateJobHwSet(${jobId}, ${s.id})"><i class="ti ti-copy"></i></button>
                                    <button class="btn btn-sm btn-icon text-danger" data-permission="configurator.catalog.manage" onclick="deleteJobHwSet(${jobId}, ${s.id})"><i class="ti ti-trash"></i></button>
                                </td>
                            </tr>`).join('')}
                    </tbody>
                </table>`;
            applyActionPermissions();
        }

        function jobHwSetItemRowHtml(seq) {
            const isPair = document.getElementById('job-hwset-ispair')?.checked;
            return `
                <div class="border rounded p-2 mb-2 job-hwset-item-row" data-row-seq="${seq}">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3"><label class="form-label form-label-sm mb-1">Category</label><select class="form-select form-select-sm job-hwsi-category" data-sort onchange="jobHwsiFilterItems(this.closest('.job-hwset-item-row'))"></select></div>
                        <div class="col-md-2"><label class="form-label form-label-sm mb-1">Manufacturer</label><select class="form-select form-select-sm job-hwsi-manufacturer" data-sort onchange="jobHwsiOnManufacturerChange(this.closest('.job-hwset-item-row'))"></select></div>
                        <div class="col-md-3"><label class="form-label form-label-sm mb-1">Part</label><select class="form-select form-select-sm job-hwsi-item" data-sort onchange="jobHwsiRenderFunctionPicker(this.closest('.job-hwset-item-row'))"></select></div>
                        <div class="col-md-1"><label class="form-label form-label-sm mb-1">Qty</label><input type="number" min="1" class="form-control form-control-sm job-hwsi-qty" value="1"></div>
                        <div class="d-none"><label class="form-label form-label-sm mb-1">Series</label><select class="form-select form-select-sm job-hwsi-series">
                            <option value="Standard" selected>Standard</option>
                            <option value="Thermal">Thermal</option>
                            <option value="Monumental">Heavy Duty</option>
                        </select></div>
                        <div class="col-md-1 job-hwsi-leaf-wrap" style="${isPair ? '' : 'display:none'}"><label class="form-label form-label-sm mb-1">Leaf</label><select class="form-select form-select-sm job-hwsi-leaf">
                            <option value="both" selected>Both</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select></div>
                        <div class="col-md-1 d-flex align-items-end"><button type="button" class="btn btn-sm btn-icon text-danger" onclick="this.closest('.job-hwset-item-row').remove()"><i class="ti ti-x"></i></button></div>
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col-md-8"><input type="text" class="form-control form-control-sm job-hwsi-notes" placeholder="notes"></div>
                    </div>
                    <div class="job-hwsi-companions"></div>
                    <div class="job-hwsi-functions-wrap mt-2" style="display:none">
                        <div class="job-hwsi-functions"></div>
                    </div>
                </div>`;
        }

        function jobHwSetAddItemRow(row) {
            const seq = ++jobHwSetRowSeq;
            document.getElementById('job-hwset-items').insertAdjacentHTML('beforeend', jobHwSetItemRowHtml(seq));
            const rowEl = document.querySelector(`#job-hwset-items .job-hwset-item-row[data-row-seq="${seq}"]`);
            if (row) {
                rowEl.querySelector('.job-hwsi-qty').value = row.quantity ?? 1;
                rowEl.querySelector('.job-hwsi-series').value = row.series || 'Standard';
                rowEl.querySelector('.job-hwsi-leaf').value = row.leaf || 'both';
                rowEl.querySelector('.job-hwsi-notes').value = row.notes || '';
            }
            jobHwsiInitRow(rowEl, row);
        }

        // Leaf (active/inactive/both) only applies to paired openings; hide it
        // entirely for single (non-pair) hardware sets rather than leaving a
        // control on the row that has no effect.
        function toggleJobHwSetLeafVisibility() {
            const isPair = document.getElementById('job-hwset-ispair')?.checked;
            document.querySelectorAll('#job-hwset-items .job-hwsi-leaf-wrap').forEach(el => {
                el.style.display = isPair ? '' : 'none';
            });
        }

        function jobHwSetCollectItems() {
            const rows = Array.from(document.querySelectorAll('#job-hwset-items .job-hwset-item-row')).map(row => ({ el: row.querySelector('.job-hwsi-companions'), row: {
                item_id: row.querySelector('.job-hwsi-item').value,
                quantity: parseInt(row.querySelector('.job-hwsi-qty').value || 1, 10),
                series: row.querySelector('.job-hwsi-series').value,
                leaf: row.querySelector('.job-hwsi-leaf').value,
                notes: row.querySelector('.job-hwsi-notes').value || null,
                function_ids: jobHwsiCollectFunctionIds(row),
            } })).filter(r => r.row.item_id);
            return PanicCompanions.expand(rows);
        }

        // Tracks which job's Hardware Set modal is currently open, since the
        // modal itself is a single shared DOM element (one per page, not one
        // per job row) rather than duplicated per job like the old inline form.
        let currentHwSetJobId = null;

        function showJobHwSetForm(jobId) {
            currentHwSetJobId = jobId;
            document.getElementById('job-hwset-modal-title').textContent = 'New Hardware Set';
            document.getElementById('job-hwset-id').value = '';
            document.getElementById('job-hwset-name').value = '';
            document.getElementById('job-hwset-notes').value = '';
            document.getElementById('job-hwset-ispair').checked = false;
            document.getElementById('job-hwset-items').innerHTML = '';
            toggleJobHwSetLeafVisibility();
            showModal(document.getElementById('jobHwSetModal'));
        }

        function hideJobHwSetForm() {
            hideModal(document.getElementById('jobHwSetModal'));
        }

        function editJobHwSet(jobId, setId) {
            const s = (jobHwSets[jobId] || []).find(x => x.id === setId);
            if (!s) return;
            showJobHwSetForm(jobId);
            document.getElementById('job-hwset-modal-title').textContent = 'Edit Hardware Set';
            document.getElementById('job-hwset-id').value = s.id;
            document.getElementById('job-hwset-name').value = s.name;
            document.getElementById('job-hwset-notes').value = s.notes || '';
            document.getElementById('job-hwset-ispair').checked = !!s.is_pair;
            document.getElementById('job-hwset-items').innerHTML = '';
            (s.set_items || []).forEach(row => jobHwSetAddItemRow(row));
            toggleJobHwSetLeafVisibility();
        }

        async function submitJobHwSet() {
            const jobId = currentHwSetJobId;
            const id = document.getElementById('job-hwset-id').value;
            const payload = {
                business_job_id: jobId,
                name: document.getElementById('job-hwset-name').value,
                notes: document.getElementById('job-hwset-notes').value || null,
                is_pair: document.getElementById('job-hwset-ispair').checked,
            };
            if (!payload.name) { showNotification('Set name is required', 'warning'); return; }
            try {
                const res = await jobsAPI(id ? `/api/v1/config/hwlib-sets/${id}` : '/api/v1/config/hwlib-sets', {
                    method: id ? 'PUT' : 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
                });
                if (!res.ok) { const err = await res.json().catch(() => ({})); showNotification(err.message || 'Failed to save set', 'danger'); return; }
                const data = await res.json();
                const setId = id || data.set.id;
                const itemsRes = await jobsAPI(`/api/v1/config/hwlib-sets/${setId}/items`, {
                    method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ items: jobHwSetCollectItems() }),
                });
                if (!itemsRes.ok) { const err = await itemsRes.json().catch(() => ({})); showNotification(err.message || 'Failed to save set items', 'danger'); return; }
                const itemsData = await itemsRes.json();
                if ((itemsData.skipped_released || []).length) {
                    showNotification(`Set saved. ${itemsData.skipped_released.length} released opening(s) were not updated.`, 'warning');
                } else {
                    showNotification('Hardware set saved', 'success');
                }
                hideJobHwSetForm();
                // Refresh only this job's sets list/badge — the job row and its
                // active tab stay exactly as they were (no full table reload).
                await loadJobHwSets(jobId);
            } catch (err) { console.error(err); showNotification('Failed to save hardware set', 'danger'); }
        }

        // Copy a set (items, prep values, functions; not its openings) and open the copy to rename/adjust.
        async function duplicateJobHwSet(jobId, setId) {
            try {
                const res = await jobsAPI(`/api/v1/config/hwlib-sets/${setId}/duplicate`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
                if (!res.ok) { const err = await res.json().catch(() => ({})); showNotification(err.message || 'Failed to duplicate set', 'danger'); return; }
                const data = await res.json();
                await loadJobHwSets(jobId);
                showNotification(`Created "${data.set.name}" — rename it and adjust as needed`, 'success');
                editJobHwSet(jobId, data.set.id);
            } catch (err) { console.error(err); showNotification('Failed to duplicate hardware set', 'danger'); }
        }

        async function deleteJobHwSet(jobId, setId) {
            if (!confirm('Delete this hardware set? Openings using it keep their current hardware but lose the link to this set.')) return;
            try {
                const res = await jobsAPI(`/api/v1/config/hwlib-sets/${setId}`, { method: 'DELETE' });
                if (!res.ok) { const err = await res.json().catch(() => ({})); showNotification(err.message || 'Failed to delete set', 'danger'); return; }
                await loadJobHwSets(jobId);
            } catch (err) { console.error(err); showNotification('Failed to delete hardware set', 'danger'); }
        }

        function showJobDocForm(jobId) {
            document.getElementById(`job-doc-form-${jobId}`).style.display = 'block';
            onJobDocTypeChange(jobId);
        }
        function hideJobDocForm(jobId) {
            document.getElementById(`job-doc-form-${jobId}`).style.display = 'none';
            document.getElementById(`job-doc-type-${jobId}`).value = 'sof';
            document.getElementById(`job-doc-label-${jobId}`).value = '';
            document.getElementById(`job-doc-file-${jobId}`).value = '';
        }
        function onJobDocTypeChange(jobId) {
            const isOther = document.getElementById(`job-doc-type-${jobId}`).value === 'other';
            document.getElementById(`job-doc-label-lbl-${jobId}`).innerHTML =
                isOther ? 'Label <span class="text-danger">*</span>' : 'Label <span class="text-secondary">(optional)</span>';
        }

        async function submitJobDocument(jobId) {
            const type = document.getElementById(`job-doc-type-${jobId}`).value;
            const label = document.getElementById(`job-doc-label-${jobId}`).value.trim();
            const fileInput = document.getElementById(`job-doc-file-${jobId}`);
            const file = fileInput.files[0];

            if (!file) { alert('Choose a file to upload.'); return; }
            if (type === 'other' && !label) { alert('A label is required for "Other" documents.'); return; }

            const fd = new FormData();
            fd.append('doc_type', type);
            if (label) fd.append('label', label);
            fd.append('file', file);

            const btn = document.getElementById(`job-doc-save-${jobId}`);
            btn.disabled = true; btn.textContent = 'Uploading…';
            try {
                const r = await authenticatedUpload(`/business-jobs/${jobId}/documents`, fd);
                const data = await r.json().catch(() => ({}));
                if (!r.ok) { alert(data.error || (data.errors ? Object.values(data.errors).flat().join(' ') : 'Upload failed')); return; }
                hideJobDocForm(jobId);
                delete jobTabLoaded[`${jobId}-doc`];
                jobTabLoaded[`${jobId}-doc`] = true;
                await loadJobDocuments(jobId);
            } catch (e) {
                console.error(e);
                alert('Upload failed.');
            } finally {
                btn.disabled = false; btn.textContent = 'Upload';
            }
        }

        async function deleteJobDocument(jobId, docId) {
            if (!confirm('Delete this document? This cannot be undone.')) return;
            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/documents/${docId}`, { method: 'DELETE' });
                if (!r.ok) { const d = await r.json().catch(() => ({})); alert(d.error || d.message || 'Delete failed'); return; }
                delete jobTabLoaded[`${jobId}-doc`];
                jobTabLoaded[`${jobId}-doc`] = true;
                await loadJobDocuments(jobId);
            } catch (e) { console.error(e); alert('Delete failed.'); }
        }

        function wireJobTxProductSearch(jobId) {
            const searchInput = document.getElementById(`job-tx-product-search-${jobId}`);
            if (!searchInput || searchInput._wired) return;
            searchInput._wired = true;
            let timeout;
            searchInput.addEventListener('input', function() {
                clearTimeout(timeout);
                timeout = setTimeout(() => searchJobTxProduct(jobId, this.value), 300);
            });
            document.addEventListener('click', function(e) {
                if (!e.target.closest(`#job-tx-product-results-${jobId}`) && !e.target.closest(`#job-tx-product-search-${jobId}`)) {
                    const r = document.getElementById(`job-tx-product-results-${jobId}`);
                    if (r) r.style.display = 'none';
                }
            });
        }

        async function searchJobTxProduct(jobId, query) {
            const resultsEl = document.getElementById(`job-tx-product-results-${jobId}`);
            if (!query || query.length < 2) { if (resultsEl) resultsEl.style.display = 'none'; return; }
            try {
                const r = await jobsAPI(`/api/v1/job-reservations/search-products?q=${encodeURIComponent(query)}&per_page=8`);
                const data = await r.json();
                const products = data.data || [];
                if (!resultsEl) return;
                if (!products.length) { resultsEl.innerHTML = '<div class="list-group-item">No results</div>'; resultsEl.style.display = 'block'; return; }
                resultsEl.innerHTML = products.map(p => `
                    <button type="button" class="list-group-item list-group-item-action py-1 px-2"
                        onclick="selectJobTxProduct(${jobId}, ${p.id}, '${escapeHtml(p.sku)}', '${escapeHtml(p.part_number || '')}', '${escapeHtml(p.finish || '')}', ${p.quantity_available})">
                        <div class="d-flex justify-content-between">
                            <strong class="small">${escapeHtml(p.sku)}</strong>
                            <span class="badge bg-${p.quantity_available > 0 ? 'success' : 'warning'} ms-2">${p.quantity_available} avail</span>
                        </div>
                        <small class="text-muted">${escapeHtml(p.part_number || '')} ${escapeHtml(p.finish || '')} — ${escapeHtml(p.description || '')}</small>
                    </button>`).join('');
                resultsEl.style.display = 'block';
            } catch (e) { console.error(e); }
        }

        function selectJobTxProduct(jobId, productId, sku, partNumber, finish, available) {
            document.getElementById(`job-tx-product-id-${jobId}`).value = productId;
            document.getElementById(`job-tx-product-search-${jobId}`).value = sku;
            const resultsEl = document.getElementById(`job-tx-product-results-${jobId}`);
            if (resultsEl) resultsEl.style.display = 'none';
            const selectedEl = document.getElementById(`job-tx-product-selected-${jobId}`);
            if (selectedEl) {
                selectedEl.textContent = `${sku} — ${partNumber} ${finish} (${available} available)`;
                selectedEl.style.display = 'block';
            }
        }

        async function submitJobTransaction(jobId) {
            const productId = document.getElementById(`job-tx-product-id-${jobId}`).value;
            const type      = document.getElementById(`job-tx-type-${jobId}`).value;
            const qty       = parseInt(document.getElementById(`job-tx-qty-${jobId}`).value);
            const notes     = document.getElementById(`job-tx-notes-${jobId}`).value;

            if (!productId) { alert('Please select a product'); return; }
            if (!qty || qty < 1) { alert('Quantity must be at least 1'); return; }

            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/transactions`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ product_id: productId, type, quantity: qty, notes: notes || null }),
                });
                if (!r.ok) {
                    const err = await r.json();
                    throw new Error(err.message || 'Failed to create transaction');
                }
                hideJobTxForm(jobId);
                // Reload the transactions tab (force reload)
                const key = `${jobId}-tx`;
                delete jobTabLoaded[key];
                jobTabLoaded[key] = true;
                await loadJobTransactions(jobId);
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }

        // Job identity fields — editing these on an existing job needs jobs.edit-core.
        const JOB_CORE_FIELDS = ['jobNumber', 'jobName', 'customerName', 'siteAddress',
            'contactName', 'contactPhone', 'contactEmail', 'projectManager', 'superintendent', 'startDate', 'targetCompletionDate'];

        function setJobCoreFieldsEnabled(enabled) {
            JOB_CORE_FIELDS.forEach(id => {
                const el = document.getElementById(id);
                if (el) el.disabled = !enabled;
            });
            document.getElementById('jobCoreLockNote').style.display = enabled ? 'none' : '';
        }

        function showAddJobModal() {
            currentJob = null;
            document.getElementById('jobModalTitle').textContent = 'Add Job';
            document.getElementById('jobForm').reset();
            document.getElementById('jobId').value = '';
            document.getElementById('status').value = 'active';
            populatePeopleSelect(document.getElementById('projectManager'), '', { placeholder: '— Select PM —' });
            populatePeopleSelect(document.getElementById('superintendent'), '', { placeholder: '— Select superintendent —' });
            setJobCoreFieldsEnabled(true); // creating a job always allows the core fields

            showModal(document.getElementById('jobModal'));
        }

        async function editJob(id) {
            try {
                const response = await jobsAPI(`/api/v1/business-jobs/${id}`);

                if (!response.ok) {
                    const errBody = await response.json().catch(() => ({}));
                    throw new Error(errBody.message || errBody.error || `Server error ${response.status}`);
                }

                const data = await response.json();
                currentJob = data.job;

                document.getElementById('jobModalTitle').textContent = 'Edit Job';
                document.getElementById('jobId').value = currentJob.id;
                document.getElementById('jobNumber').value = currentJob.job_number;
                document.getElementById('jobName').value = currentJob.job_name;
                document.getElementById('customerName').value = currentJob.customer_name || '';
                document.getElementById('siteAddress').value = currentJob.site_address || '';
                document.getElementById('contactName').value = currentJob.contact_name || '';
                document.getElementById('contactPhone').value = currentJob.contact_phone || '';
                document.getElementById('contactEmail').value = currentJob.contact_email || '';
                populatePeopleSelect(document.getElementById('projectManager'), currentJob.project_manager_id, { placeholder: '— Select PM —', legacyLabel: currentJob.project_manager });
                populatePeopleSelect(document.getElementById('superintendent'), currentJob.superintendent_id, { placeholder: '— Select superintendent —', legacyLabel: currentJob.superintendent });
                document.getElementById('status').value = currentJob.status;
                document.getElementById('startDate').value = currentJob.start_date || '';
                document.getElementById('targetCompletionDate').value = currentJob.target_completion_date || '';
                document.getElementById('notes').value = currentJob.notes || '';

                setJobCoreFieldsEnabled(
                    typeof hasPermission === 'function' ? hasPermission('jobs.edit-core') : true
                );

                showModal(document.getElementById('jobModal'));
            } catch (error) {
                console.error('Error loading job:', error);
                alert('Failed to load job details: ' + error.message);
            }
        }

        async function saveJob() {
            const jobId = document.getElementById('jobId').value;
            const isEdit = jobId !== '';

            const jobData = {
                job_number: document.getElementById('jobNumber').value,
                job_name: document.getElementById('jobName').value,
                customer_name: document.getElementById('customerName').value || null,
                project_manager_id: document.getElementById('projectManager').value || null,
                superintendent_id: document.getElementById('superintendent').value || null,
                site_address: document.getElementById('siteAddress').value || null,
                contact_name: document.getElementById('contactName').value || null,
                contact_phone: document.getElementById('contactPhone').value || null,
                contact_email: document.getElementById('contactEmail').value || null,
                status: document.getElementById('status').value,
                start_date: document.getElementById('startDate').value || null,
                target_completion_date: document.getElementById('targetCompletionDate').value || null,
                notes: document.getElementById('notes').value || null,
            };

            try {
                const url = isEdit ? `/api/v1/business-jobs/${jobId}` : '/api/v1/business-jobs';
                const method = isEdit ? 'PUT' : 'POST';

                const response = await jobsAPI(url, {
                    method: method,
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(jobData),
                });

                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(data.message || 'Failed to save job');
                }

                hideModal(document.getElementById('jobModal'));

                await loadJobs();
                alert(data.message || (isEdit ? 'Job updated successfully' : 'Job created successfully'));
            } catch (error) {
                console.error('Error saving job:', error);
                alert(error.message);
            }
        }

        async function deleteJob(id) {
            if (!confirm('Are you sure you want to delete this job? This action cannot be undone.')) {
                return;
            }

            try {
                const response = await jobsAPI(`/api/v1/business-jobs/${id}`, {
                    method: 'DELETE',
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Failed to delete job');
                }

                await loadJobs();
                alert('Job deleted successfully');
            } catch (error) {
                console.error('Error deleting job:', error);
                alert(error.message);
            }
        }

        function getStatusColor(status) {
            const colors = {
                'active': 'success',
                'on_hold': 'warning',
                'completed': 'info',
                'cancelled': 'danger',
                'permanent': 'purple',
            };
            return colors[status] || 'secondary';
        }

        // 'YYYY-MM-DD' -> 'MMM D, YYYY'; em-dash when empty.
        function jobDate(d) {
            if (!d) return '–';
            const [y, m, day] = String(d).slice(0, 10).split('-').map(Number);
            if (!y || !m || !day) return String(d);
            const mon = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][m - 1];
            return `${mon} ${day}, ${y}`;
        }

        function getDaysRemaining(days) {
            if (days === null || days === undefined) {
                return '-';
            }

            // Guard against a fractional value from the API — show whole days.
            days = Math.floor(Number(days));

            if (days < 0) {
                return `<span class="text-danger">${Math.abs(days)} days overdue</span>`;
            } else if (days === 0) {
                return '<span class="text-warning">Due today</span>';
            } else if (days <= 7) {
                return `<span class="text-warning">${days} days</span>`;
            } else {
                return `<span class="text-muted">${days} days</span>`;
            }
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        // ============================================================
        // Jobs table column order + visibility — persisted per-user
        // ============================================================
        const JOBS_COLUMNS = [
            { key: 'job_number',   label: 'Job #' },
            { key: 'name',         label: 'Name' },
            { key: 'customer',     label: 'Customer' },
            { key: 'status',       label: 'Status' },
            { key: 'reservations', label: 'Res.' },
            { key: 'work_orders',  label: 'WOs' },
            { key: 'shipments',    label: 'Ship.' },
            { key: 'start',        label: 'Start' },
            { key: 'target',       label: 'Target' },
            { key: 'days_left',    label: 'Days left' },
        ];
        let jobsColumnOrder = JOBS_COLUMNS.map(c => c.key);
        let jobsHiddenColumns = new Set();
        let _jobsColDragKey = null;

        function initJobsColumnPrefs() {
            applyStoredJobsColumnPrefs(currentUser?.jobs_column_prefs);
            renderJobsColumnsMenu();
            applyJobsColumnOrder();
        }

        function applyStoredJobsColumnPrefs(prefs) {
            const validKeys = JOBS_COLUMNS.map(c => c.key);
            const storedOrder = Array.isArray(prefs?.order) ? prefs.order.filter(k => validKeys.includes(k)) : [];
            // Any column not in the saved order (e.g. newly added) is appended
            // at the end so it still shows up rather than silently vanishing.
            validKeys.forEach(k => { if (!storedOrder.includes(k)) storedOrder.push(k); });
            jobsColumnOrder = storedOrder;
            jobsHiddenColumns = new Set(Array.isArray(prefs?.hidden) ? prefs.hidden : []);
        }

        function renderJobsColumnsMenu() {
            const menu = document.getElementById('jobs-columns-menu');
            if (!menu) return;
            const cols = jobsColumnOrder.map(key => JOBS_COLUMNS.find(c => c.key === key)).filter(Boolean);
            menu.innerHTML = cols.map(c => `
                <div class="d-flex align-items-center gap-2 py-1 jobs-col-row" draggable="true" data-col-key="${c.key}"
                    ondragstart="jobsColDragStart(event)" ondragover="jobsColDragOver(event)" ondrop="jobsColDrop(event)" ondragend="jobsColDragEnd(event)">
                    <i class="ti ti-grip-vertical text-muted" style="cursor:grab"></i>
                    <label class="form-check mb-0 flex-fill">
                        <input class="form-check-input" type="checkbox" ${jobsHiddenColumns.has(c.key) ? '' : 'checked'}
                            onchange="toggleJobsColumn('${c.key}', this.checked)">
                        <span class="form-check-label">${escapeHtml(c.label)}</span>
                    </label>
                </div>
            `).join('');
        }

        function jobsColDragStart(e) {
            _jobsColDragKey = e.currentTarget.dataset.colKey;
            e.dataTransfer.effectAllowed = 'move';
        }

        function jobsColDragOver(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
        }

        function jobsColDrop(e) {
            e.preventDefault();
            const targetKey = e.currentTarget.dataset.colKey;
            if (!_jobsColDragKey || _jobsColDragKey === targetKey) return;
            const from = jobsColumnOrder.indexOf(_jobsColDragKey);
            const to = jobsColumnOrder.indexOf(targetKey);
            if (from === -1 || to === -1) return;
            jobsColumnOrder.splice(from, 1);
            jobsColumnOrder.splice(to, 0, _jobsColDragKey);
            renderJobsColumnsMenu();
            applyJobsColumnOrder();
            saveJobsColumnPrefs();
        }

        function jobsColDragEnd() {
            _jobsColDragKey = null;
        }

        function toggleJobsColumn(key, visible) {
            if (visible) jobsHiddenColumns.delete(key);
            else jobsHiddenColumns.add(key);
            applyJobsColumnVisibility();
            saveJobsColumnPrefs();
        }

        function applyJobsColumnVisibility() {
            JOBS_COLUMNS.forEach(c => {
                const hidden = jobsHiddenColumns.has(c.key);
                document.querySelectorAll(`#jobsTableEl [data-col="${c.key}"]`).forEach(el => {
                    el.style.display = hidden ? 'none' : '';
                });
            });
        }

        // Reorders a row's <td>/<th> children to match jobsColumnOrder. Cells
        // with no data-col (e.g. the trailing actions column, or the single
        // colspan detail-expand cell) are left exactly where they are.
        function reorderJobsRowCells(row) {
            const cells = Array.from(row.children);
            const colIndices = [];
            cells.forEach((cell, idx) => { if (cell.dataset.col) colIndices.push(idx); });
            if (!colIndices.length) return;

            const sorted = colIndices
                .map(idx => cells[idx])
                .sort((a, b) => jobsColumnOrder.indexOf(a.dataset.col) - jobsColumnOrder.indexOf(b.dataset.col));
            colIndices.forEach((idx, i) => { cells[idx] = sorted[i]; });
            cells.forEach(cell => row.appendChild(cell));
        }

        function applyJobsColumnOrder() {
            const headRow = document.querySelector('#jobsTableEl thead tr');
            if (headRow) reorderJobsRowCells(headRow);
            document.querySelectorAll('#jobsTableBody > tr').forEach(reorderJobsRowCells);
            applyJobsColumnVisibility();
        }

        let _jobsColumnSaveTimeout = null;
        function saveJobsColumnPrefs() {
            if (currentUser) {
                currentUser.jobs_column_prefs = { order: [...jobsColumnOrder], hidden: [...jobsHiddenColumns] };
                try { localStorage.setItem('userData', JSON.stringify(currentUser)); } catch (e) { /* best-effort */ }
            }
            clearTimeout(_jobsColumnSaveTimeout);
            _jobsColumnSaveTimeout = setTimeout(async () => {
                try {
                    await jobsAPI('/api/v1/user/jobs-column-prefs', {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ order: [...jobsColumnOrder], hidden: [...jobsHiddenColumns] }),
                    });
                } catch (e) { console.error('Failed to save jobs column preferences:', e); }
            }, 400);
        }

        // ===== INLINE JOB EXPAND =====
        let expandedJobId = null;
        let jobTabLoaded = {};
        let currentJobForReservations = null;
        let jobReservations = [];
        let jobWorkOrders = [];
        let reservationItems = [];

        function fmtQty(n) {
            const v = parseFloat(n) || 0;
            return Number.isInteger(v) ? v.toString() : v.toFixed(1).replace(/\.0$/, '');
        }

        function toggleJobRow(jobId) {
            const detailRow = document.getElementById(`job-detail-${jobId}`);
            if (!detailRow) return;

            if (expandedJobId === jobId) {
                // Collapse
                detailRow.style.display = 'none';
                expandedJobId = null;
                const chevron = document.getElementById(`chevron-${jobId}`);
                if (chevron) chevron.style.transform = '';
                // Clean up loaded state so it reloads fresh next time
                Object.keys(jobTabLoaded).forEach(k => { if (k.startsWith(jobId + '-')) delete jobTabLoaded[k]; });
                return;
            }

            // Collapse previously expanded
            if (expandedJobId) {
                const prev = document.getElementById(`job-detail-${expandedJobId}`);
                if (prev) prev.style.display = 'none';
                const prevChevron = document.getElementById(`chevron-${expandedJobId}`);
                if (prevChevron) prevChevron.style.transform = '';
                Object.keys(jobTabLoaded).forEach(k => { if (k.startsWith(expandedJobId + '-')) delete jobTabLoaded[k]; });
            }

            expandedJobId = jobId;
            currentJobForReservations = allJobs.find(j => j.id === jobId);
            detailRow.style.display = '';
            const chevron = document.getElementById(`chevron-${jobId}`);
            if (chevron) chevron.style.transform = 'rotate(90deg)';

            loadJobDetail(jobId);
        }

        async function loadJobDetail(jobId) {
            currentJobForReservations = allJobs.find(j => j.id === jobId);
            updateJobTabActions(jobId, 'wo');
            // Eagerly load every tab's data so tab-label badge counts are correct
            // as soon as the job opens, not just after each tab is clicked.
            const eagerLoaders = {
                wo: loadJobWorkOrders,
                res: loadJobReservationsInline,
                tx: loadJobTransactions,
                doc: loadJobDocuments,
                doorcfg: loadJobDoorConfigs,
                hwsets: loadJobHwSets,
            };
            await Promise.all(Object.entries(eagerLoaders).map(([tab, loader]) => {
                const key = `${jobId}-${tab}`;
                if (jobTabLoaded[key]) return Promise.resolve();
                jobTabLoaded[key] = true;
                return loader(jobId);
            }));
            // Wire product search for transaction form
            wireJobTxProductSearch(jobId);
        }

        async function loadJobReservations(jobId) {
            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/reservations`);
                const data = await r.json();
                jobReservations = data.reservations || [];
                displayJobReservations(jobId);
            } catch (e) {
                console.error(e);
            }
        }

        async function loadJobWorkOrders(jobId) {
            try {
                const r = await jobsAPI(`/api/v1/business-jobs/${jobId}/work-orders`);
                const data = await r.json();
                jobWorkOrders = data.work_orders || [];
                displayJobWorkOrders(jobId);
            } catch (e) {
                console.error(e);
            }
        }

        function displayJobReservations(jobId) {
            const loadingEl = document.getElementById(`detail-res-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-res-content-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'none';
            if (!contentEl) return;
            contentEl.style.display = 'block';

            if (jobReservations.length === 0) {
                contentEl.innerHTML = '<div class="job-detail-empty">No reservations yet.</div>';
                return;
            }

            contentEl.innerHTML = `
                <div class="table-responsive">
                    <table class="table table-sm table-vcenter card-table job-detail-table">
                        <thead>
                            <tr>
                                <th>#</th><th>Status</th><th>Requested by</th><th>Needed</th>
                                <th class="text-center">Items</th><th class="text-center">Committed</th><th class="text-center">Consumed</th>
                                <th class="w-1"></th>
                            </tr>
                        </thead>
                        <tbody>
                            ${jobReservations.map(res => {
                                const editable = res.status !== 'fulfilled' && res.status !== 'cancelled';
                                return `
                                <tr>
                                    <td><strong>#${res.reservation_id}</strong></td>
                                    <td><span class="badge bg-${getReservationStatusColor(res.status)}">${res.status_label}</span></td>
                                    <td class="col-meta">${escapeHtml(res.requested_by || '–')}</td>
                                    <td class="col-meta">${jobDate(res.needed_by)}</td>
                                    <td class="text-center">${res.items_count}</td>
                                    <td class="text-center">${res.total_committed}</td>
                                    <td class="text-center">${res.total_consumed}</td>
                                    <td class="text-end">
                                        <div class="btn-list flex-nowrap justify-content-end">
                                            <button class="btn btn-sm btn-icon btn-ghost-secondary" onclick="viewReservationDetails(${res.id})" title="View">
                                                <i class="ti ti-eye"></i>
                                            </button>
                                            ${editable ? `
                                                <button class="btn btn-sm btn-icon btn-ghost-secondary" onclick="openEditReservationModal(${res.id})" title="Edit">
                                                    <i class="ti ti-pencil"></i>
                                                </button>
                                                <button class="btn btn-sm btn-icon btn-ghost-secondary" onclick="showReservationStatusModal(${res.id}, '${res.status}')" title="Change status">
                                                    <i class="ti ti-arrows-exchange"></i>
                                                </button>
                                                ${res.status === 'in_progress' ? `
                                                    <button class="btn btn-sm btn-icon btn-ghost-success" onclick="showReservationCompleteModal(${res.id})" title="Complete">
                                                        <i class="ti ti-check"></i>
                                                    </button>
                                                ` : ''}
                                                <button class="btn btn-sm btn-icon btn-ghost-danger" onclick="deleteReservation(${res.reservation_id})" title="Delete">
                                                    <i class="ti ti-trash"></i>
                                                </button>
                                            ` : ''}
                                        </div>
                                    </td>
                                </tr>`;
                            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        function displayJobWorkOrders(jobId) {
            const loadingEl = document.getElementById(`detail-wo-loading-${jobId}`);
            const contentEl = document.getElementById(`detail-wo-content-${jobId}`);
            if (loadingEl) loadingEl.style.display = 'none';
            if (!contentEl) return;
            contentEl.style.display = 'block';

            if (jobWorkOrders.length === 0) {
                contentEl.innerHTML = '<div class="job-detail-empty">No work orders yet.</div>';
                return;
            }

            contentEl.innerHTML = `
                <div class="table-responsive">
                    <table class="table table-sm table-vcenter card-table job-detail-table">
                        <thead>
                            <tr>
                                <th>Work Order</th><th>Issued</th><th>Material</th>
                                <th class="text-center">Elevations</th><th class="w-1"></th>
                            </tr>
                        </thead>
                        <tbody>
                            ${jobWorkOrders.map(wo => {
                                const mat = wo.material_delivery;
                                let matBadge = '<span class="text-secondary">–</span>';
                                if (mat === 'In Shop') matBadge = '<span class="badge bg-green-lt text-green">In Shop</span>';
                                else if (mat === 'SOF') matBadge = '<span class="badge bg-orange-lt text-orange">SOF</span>';
                                else if (mat) matBadge = `<span class="badge bg-blue-lt text-blue">${escapeHtml(mat)}</span>`;
                                const done = wo.elevation_count > 0 && wo.elevations_complete >= wo.elevation_count;
                                const progress = wo.elevation_count > 0
                                    ? `<span class="badge ${done ? 'bg-green-lt text-green' : 'bg-blue-lt text-blue'}">${wo.elevations_complete}/${wo.elevation_count}</span>`
                                    : '<span class="text-secondary">–</span>';
                                return `<tr>
                                    <td><strong>${escapeHtml(wo.release_label)}</strong></td>
                                    <td class="col-meta">${jobDate(wo.date_issued)}</td>
                                    <td>${matBadge}</td>
                                    <td class="text-center">${progress}</td>
                                    <td class="text-end">
                                        <a href="/fabrication/work-orders?wo=${wo.id}" class="btn btn-sm btn-ghost-secondary">
                                            Open <i class="ti ti-external-link ms-1"></i>
                                        </a>
                                    </td>
                                </tr>`;
                            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        function openNewWOForJob() {
            if (!currentJobForReservations) return;
            document.getElementById('quickWoJobId').value = currentJobForReservations.id;
            document.getElementById('quickWoJobLabel').value =
                `${currentJobForReservations.job_number} – ${currentJobForReservations.job_name}`;
            document.getElementById('quickWoDateIssued').value = '';
            document.getElementById('quickWoMaterial').value = '';
            document.getElementById('quickWoNotes').value = '';
            showModal(document.getElementById('quickWoModal'));
        }

        async function saveQuickWO() {
            const jobId = document.getElementById('quickWoJobId').value;
            const body = {
                business_job_id: parseInt(jobId),
                date_issued: document.getElementById('quickWoDateIssued').value || null,
                material_delivery: document.getElementById('quickWoMaterial').value || null,
                notes: document.getElementById('quickWoNotes').value || null,
            };
            try {
                const r = await jobsAPI('/api/v1/work-orders', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(body),
                });
                if (!r.ok) throw new Error('Failed to create work order');
                hideModal(document.getElementById('quickWoModal'));
                await loadJobWorkOrders(jobId);
                await loadJobs();
            } catch (e) {
                alert('Failed to create work order');
            }
        }

        function getReservationStatusColor(status) {
            const colors = {
                'draft': 'secondary',
                'active': 'primary',
                'in_progress': 'info',
                'fulfilled': 'success',
                'on_hold': 'warning',
                'cancelled': 'dark',
            };
            return colors[status] || 'secondary';
        }

        function showAddReservationModal() {
            if (!currentJobForReservations) return;

            document.getElementById('reservationJobId').value = currentJobForReservations.id;
            populatePeopleSelect(document.getElementById('reservationRequestedBy'), (typeof currentUser!=='undefined'&&currentUser)?currentUser.id:'', { placeholder: '— Select requester —' });
            document.getElementById('reservationNeededBy').value = '';
            document.getElementById('reservationNotes').value = '';
            reservationItems = [];
            updateReservationItemsDisplay();
            hideNewResAddItemForm();

            showModal(document.getElementById('addReservationModal'));
        }

        let newResItemSearchTimeout;

        function showNewResAddItemForm() {
            document.getElementById('newResAddItemForm').style.display = 'block';
            document.getElementById('newResAddItemBtn').style.display = 'none';
            document.getElementById('newResItemSearch').value = '';
            document.getElementById('newResItemProductId').value = '';
            document.getElementById('newResItemRequestedQty').value = 1;
            document.getElementById('newResItemCommittedQty').value = 0;
            document.getElementById('newResSearchResults').style.display = 'none';
            document.getElementById('newResSelectedProduct').style.display = 'none';

            const searchInput = document.getElementById('newResItemSearch');
            searchInput.oninput = function() {
                clearTimeout(newResItemSearchTimeout);
                newResItemSearchTimeout = setTimeout(() => searchNewResProduct(this.value), 300);
            };
        }

        function hideNewResAddItemForm() {
            document.getElementById('newResAddItemForm').style.display = 'none';
            document.getElementById('newResAddItemBtn').style.display = 'block';
        }

        async function searchNewResProduct(query) {
            if (query.length < 2) {
                document.getElementById('newResSearchResults').style.display = 'none';
                return;
            }

            try {
                const response = await jobsAPI(`/api/v1/job-reservations/search-products?q=${encodeURIComponent(query)}&per_page=10`);

                if (response.ok) {
                    const data = await response.json();
                    const resultsDiv = document.getElementById('newResSearchResults');

                    if (data.data && data.data.length > 0) {
                        resultsDiv.innerHTML = data.data.map(product => `
                            <button type="button" class="list-group-item list-group-item-action"
                                    onclick="selectNewResProduct(${product.id}, '${escapeHtml(product.sku)}', '${escapeHtml(product.part_number || '')}', '${escapeHtml(product.finish || '')}', ${JSON.stringify(product.description || '').replace(/"/g, '&quot;')}, ${product.quantity_available})">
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

        function selectNewResProduct(productId, sku, partNumber, finish, description, available) {
            document.getElementById('newResItemProductId').value = productId;
            document.getElementById('newResSearchResults').style.display = 'none';
            document.getElementById('newResItemSearch').value = sku;
            document.getElementById('newResProductInfo').textContent = `${sku} - ${partNumber} ${finish} (${available} available)`;
            document.getElementById('newResSelectedProduct').style.display = 'block';
            window._tempNewResProduct = { productId, sku, partNumber, finish, description, available };
        }

        function addItemToNewReservation() {
            const productId = document.getElementById('newResItemProductId').value;
            const requestedQty = Math.round(parseFloat(document.getElementById('newResItemRequestedQty').value) * 10) / 10;
            const committedQty = Math.round(parseFloat(document.getElementById('newResItemCommittedQty').value) * 10) / 10;

            if (!productId) { alert('Please select a product'); return; }
            if (requestedQty < 0.1) { alert('Requested quantity must be at least 0.1'); return; }
            if (reservationItems.some(item => item.product_id == productId)) {
                alert('This product is already in the reservation');
                return;
            }

            const product = window._tempNewResProduct;
            reservationItems.push({
                product_id: productId,
                sku: product.sku,
                part_number: product.partNumber,
                finish: product.finish,
                description: product.description,
                requested_qty: requestedQty,
                committed_qty: committedQty,
                available: product.available,
            });

            updateReservationItemsDisplay();
            hideNewResAddItemForm();
        }

        function updateReservationItemsDisplay() {
            const container = document.getElementById('reservationItemsContainer');

            if (reservationItems.length === 0) {
                container.innerHTML = '<p class="text-muted">No items added yet. Click "Add Item" to begin.</p>';
                return;
            }

            container.innerHTML = `
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Part #</th>
                            <th>Finish</th>
                            <th>Description</th>
                            <th>Requested</th>
                            <th>Available</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        ${reservationItems.map((item, index) => `
                            <tr>
                                <td><code>${escapeHtml(item.sku)}</code></td>
                                <td>${escapeHtml(item.part_number)}</td>
                                <td>${item.finish || '-'}</td>
                                <td>${escapeHtml(item.description)}</td>
                                <td>${fmtQty(item.requested_qty)}</td>
                                <td><span class="badge bg-${item.available > 0 ? 'success' : 'warning'}">${fmtQty(item.available)}</span></td>
                                <td>
                                    <button class="btn btn-sm btn-ghost-danger" onclick="removeReservationItem(${index})">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 7l16 0" /><path d="M10 11l0 6" /><path d="M14 11l0 6" /><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12" /><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3" /></svg>
                                    </button>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        }

        function removeReservationItem(index) {
            reservationItems.splice(index, 1);
            updateReservationItemsDisplay();
        }

        async function createJobReservation() {
            const jobId = document.getElementById('reservationJobId').value;
            const requestedById = document.getElementById('reservationRequestedBy').value;
            const neededBy = document.getElementById('reservationNeededBy').value;
            const notes = document.getElementById('reservationNotes').value;

            if (!requestedById) {
                alert('Please enter who requested this reservation');
                return;
            }

            if (reservationItems.length === 0) {
                alert('Please add at least one item to the reservation');
                return;
            }

            try {
                const response = await jobsAPI(`/api/v1/business-jobs/${jobId}/reservations`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        requested_by_id: requestedById,
                        needed_by: neededBy || null,
                        notes: notes || null,
                        items: reservationItems.map(item => ({
                            product_id: item.product_id,
                            requested_qty: item.requested_qty,
                            committed_qty: item.committed_qty,
                        })),
                    }),
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Failed to create reservation');
                }

                const data = await response.json();

                hideModal(document.getElementById('addReservationModal'));
                await loadJobReservations(currentJobForReservations.id);
                await loadJobs();

                alert(`Reservation #${data.reservation.reservation_id} created successfully!`);
            } catch (error) {
                console.error('Error creating reservation:', error);
                alert(error.message);
            }
        }

        async function viewReservationDetails(reservationId) {
            try {
                const response = await jobsAPI(`/api/v1/job-reservations/${reservationId}`);

                if (!response.ok) {
                    throw new Error('Failed to load reservation details');
                }

                const data = await response.json();
                showReservationDetailModal(data);
            } catch (error) {
                console.error('Error loading reservation details:', error);
                alert('Failed to load reservation details');
            }
        }

        function showReservationDetailModal(data) {
            const res = data.reservation;
            const items = data.items;

            document.getElementById('reservationDetailTitle').textContent =
                `Reservation #${res.reservation_id} — ${res.status_label}`;

            const itemsRows = items.map(item => `
                <tr>
                    <td><code>${escapeHtml(item.product.sku || '-')}</code></td>
                    <td><strong>${escapeHtml(item.product.part_number)}</strong></td>
                    <td>${escapeHtml(item.product.finish || '-')}</td>
                    <td>${escapeHtml(item.product.description || '-')}</td>
                    <td class="text-end">${fmtQty(item.requested_qty)}</td>
                    <td class="text-end">${fmtQty(item.committed_qty)}</td>
                    <td class="text-end">${fmtQty(item.consumed_qty)}</td>
                    <td class="text-end">${item.released_qty}</td>
                    <td class="text-end">${Math.floor(Number(item.product.quantity_on_hand) || 0)}</td>
                    <td class="text-end">${item.product.quantity_available}</td>
                    <td>${escapeHtml(item.product.location || '-')}</td>
                </tr>
            `).join('');

            document.getElementById('reservationDetailBody').innerHTML = `
                <div class="row mb-3">
                    <div class="col-md-6">
                        <dl class="row">
                            <dt class="col-5">Release #:</dt>
                            <dd class="col-7"><strong>${res.reservation_id}</strong></dd>
                            <dt class="col-5">Status:</dt>
                            <dd class="col-7"><span class="badge bg-${getReservationStatusColor(res.status)}">${res.status_label}</span></dd>
                            <dt class="col-5">Requested By:</dt>
                            <dd class="col-7">${escapeHtml(res.requested_by || '-')}</dd>
                            <dt class="col-5">Needed By:</dt>
                            <dd class="col-7">${res.needed_by || '-'}</dd>
                        </dl>
                    </div>
                    <div class="col-md-6">
                        <dl class="row">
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
                                <th>SKU</th><th>Part #</th><th>Finish</th><th>Description</th>
                                <th class="text-end">Requested</th><th class="text-end">Committed</th>
                                <th class="text-end">Consumed</th><th class="text-end">Released</th>
                                <th class="text-end">On Hand</th><th class="text-end">Available</th>
                                <th>Location</th>
                            </tr>
                        </thead>
                        <tbody>${itemsRows}</tbody>
                    </table>
                </div>
            `;

            const actionsDiv = document.getElementById('reservationDetailActions');
            if (!['fulfilled', 'cancelled'].includes(res.status)) {
                actionsDiv.innerHTML = `
                    <button type="button" class="btn btn-primary" onclick="openEditReservationModal(${res.id})">
                        <i class="ti ti-edit me-1"></i>Edit
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="showReservationStatusModal(${res.id}, '${res.status}')">
                        Change Status
                    </button>
                    ${res.status === 'in_progress' ? `
                        <button type="button" class="btn btn-success" onclick="showReservationCompleteModal(${res.id})">
                            <i class="ti ti-check me-1"></i>Complete
                        </button>
                    ` : ''}
                `;
            } else {
                actionsDiv.innerHTML = '';
            }

            showModal(document.getElementById('reservationDetailModal'));
        }

        async function deleteReservation(reservationId) {
            if (!currentJobForReservations) return;

            if (!confirm(`Are you sure you want to delete Reservation #${reservationId}? This action cannot be undone.`)) {
                return;
            }

            try {
                const response = await jobsAPI(`/api/v1/business-jobs/${currentJobForReservations.id}/reservations/${reservationId}`, {
                    method: 'DELETE',
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Failed to delete reservation');
                }

                // Refresh reservations list
                await loadJobReservations(currentJobForReservations.id);
                await loadJobs(); // Refresh main jobs list to update counts

                alert('Reservation deleted successfully');
            } catch (error) {
                console.error('Error deleting reservation:', error);
                alert(error.message);
            }
        }

        // ===== RESERVATION STATUS CHANGE =====

        function showReservationStatusModal(id, currentStatus) {
            document.getElementById('resStatusChangeId').value = id;
            document.getElementById('resNewStatus').value = currentStatus;
            document.getElementById('resStatusWarnings').style.display = 'none';
            showModal(document.getElementById('reservationStatusModal'));
        }

        async function confirmReservationStatusChange() {
            const id = document.getElementById('resStatusChangeId').value;
            const status = document.getElementById('resNewStatus').value;

            try {
                const response = await jobsAPI(`/api/v1/job-reservations/${id}/status`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ status })
                });

                if (response.ok) {
                    const data = await response.json();

                    if (data.warnings && data.warnings.length > 0) {
                        const warningsDiv = document.getElementById('resStatusWarnings');
                        warningsDiv.innerHTML = data.warnings.join('<br>');
                        warningsDiv.style.display = 'block';

                        if (data.insufficient_items && data.insufficient_items.length > 0) {
                            const items = data.insufficient_items.map(item =>
                                `${item.part_number}-${item.finish}: need ${item.shortage} more`
                            ).join(', ');
                            warningsDiv.innerHTML += `<br><strong>Insufficient items:</strong> ${items}`;
                        }

                        if (!confirm('There are warnings. Do you want to proceed anyway?')) {
                            return;
                        }
                    }

                    hideModal(document.getElementById('reservationStatusModal'));
                    if (currentJobForReservations) await loadJobReservations(currentJobForReservations.id);
                    await loadJobs();
                    alert(`Status updated to: ${data.reservation.new_status}`);
                } else {
                    const error = await response.json();
                    alert('Error updating status: ' + (error.message || error.error));
                }
            } catch (error) {
                console.error('Error updating status:', error);
                alert('Error updating status: ' + error.message);
            }
        }

        // ===== COMPLETE RESERVATION =====
        let completeResItems = [];

        async function showReservationCompleteModal(id) {
            try {
                const response = await jobsAPI(`/api/v1/job-reservations/${id}`);

                if (!response.ok) { alert('Error loading reservation details'); return; }

                const data = await response.json();
                const items = data.items;

                document.getElementById('completeResId').value = id;
                completeResItems = items;

                const tbody = document.getElementById('completeResItemsTable');
                // Nothing fulfilled yet on any line: prefill the expected usage (the committed qty) so the user only edits exceptions.
                const nothingFulfilled = items.every(item => !(parseFloat(item.consumed_qty) > 0));
                tbody.innerHTML = items.map(item => {
                    const prefill = nothingFulfilled ? item.committed_qty : item.consumed_qty;
                    const toRelease = Math.round((item.committed_qty - prefill) * 10) / 10;
                    return `
                        <tr>
                            <td><strong>${escapeHtml(item.product.part_number)}</strong></td>
                            <td>${escapeHtml(item.product.finish || '-')}</td>
                            <td>${fmtQty(item.committed_qty)}</td>
                            <td>${fmtQty(item.consumed_qty)}</td>
                            <td>
                                <input type="number" class="form-control form-control-sm"
                                    id="resConsumed_${item.product_id}"
                                    data-product-id="${item.product_id}"
                                    data-committed="${item.committed_qty}"
                                    data-already-consumed="${item.consumed_qty}"
                                    value="${prefill}"
                                    min="${item.consumed_qty}"
                                    step="0.1"
                                    onchange="updateResRelease(${item.product_id})"
                                    style="width: 100px;">
                            </td>
                            <td>
                                <span id="resRelease_${item.product_id}" class="badge bg-success-lt">${fmtQty(toRelease)}</span>
                            </td>
                        </tr>
                    `;
                }).join('');

                showModal(document.getElementById('reservationCompleteModal'));
            } catch (error) {
                console.error('Error loading reservation:', error);
                alert('Error loading reservation details');
            }
        }

        function updateResRelease(productId) {
            const input = document.getElementById(`resConsumed_${productId}`);
            const consumed = Math.round((parseFloat(input.value) || 0) * 10) / 10;
            const committed = parseFloat(input.dataset.committed);
            const alreadyConsumed = parseFloat(input.dataset.alreadyConsumed);

            if (consumed < alreadyConsumed) {
                alert(`Cannot reduce consumed quantity below already consumed (${fmtQty(alreadyConsumed)})`);
                input.value = alreadyConsumed;
                return;
            }

            const badge = document.getElementById(`resRelease_${productId}`);
            if (consumed > committed) {
                badge.textContent = `-${fmtQty(Math.round((consumed - committed) * 10) / 10)}`;
                badge.className = 'badge bg-warning-lt';
            } else {
                badge.textContent = fmtQty(Math.round((committed - consumed) * 10) / 10);
                badge.className = 'badge bg-success-lt';
            }
        }

        async function confirmReservationComplete() {
            const id = document.getElementById('completeResId').value;
            const consumedQuantities = {};

            completeResItems.forEach(item => {
                const input = document.getElementById(`resConsumed_${item.product_id}`);
                consumedQuantities[item.product_id] = Math.round((parseFloat(input.value) || 0) * 10) / 10;
            });

            try {
                const response = await jobsAPI(`/api/v1/job-reservations/${id}/complete`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ consumed_quantities: consumedQuantities })
                });

                if (response.ok) {
                    const data = await response.json();
                    hideModal(document.getElementById('reservationCompleteModal'));
                    if (currentJobForReservations) await loadJobReservations(currentJobForReservations.id);
                    await loadJobs();

                    const summary = data.items.map(item =>
                        `${item.part_number}-${item.finish}: Consumed ${item.consumed}, Released ${item.released}`
                    ).join('\n');
                    alert(`✅ Reservation completed!\n\nTotal Consumed: ${data.reservation.total_consumed}\nTotal Released: ${data.reservation.total_released}\n\n${summary}`);
                } else {
                    const error = await response.json();
                    alert('Error completing reservation: ' + (error.message || error.error));
                }
            } catch (error) {
                console.error('Error completing reservation:', error);
                alert('Error completing reservation: ' + error.message);
            }
        }

        // ===== EDIT RESERVATION =====
        let editingResReservation = null;
        let editingResItems = [];

        async function openEditReservationModal(id) {
            try {
                const response = await jobsAPI(`/api/v1/job-reservations/${id}`);

                if (!response.ok) { alert('Error loading reservation for editing'); return; }

                const data = await response.json();
                editingResReservation = data.reservation;
                editingResItems = data.items;

                document.getElementById('editResId').value = editingResReservation.id;
                populatePeopleSelect(document.getElementById('editResRequestedBy'), editingResReservation.requested_by_id, { legacyLabel: editingResReservation.requested_by });
                document.getElementById('editResNeededBy').value = editingResReservation.needed_by || '';
                document.getElementById('editResNotes').value = editingResReservation.notes || '';

                hideEditResAddItemForm();
                renderEditResItems();

                // Close detail modal if open, then show edit modal
                hideModal(document.getElementById('reservationDetailModal'));
                showModal(document.getElementById('editReservationModal'));
            } catch (error) {
                console.error('Error loading reservation:', error);
                alert('Error loading reservation for editing');
            }
        }

        function renderEditResItems() {
            const tbody = document.getElementById('editResItemsBody');

            if (editingResItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted">No items</td></tr>';
                return;
            }

            tbody.innerHTML = editingResItems.map((item, index) => `
                <tr>
                    <td><code>${escapeHtml(item.product.sku || '-')}</code></td>
                    <td>${escapeHtml(item.product.part_number || '-')}</td>
                    <td>${escapeHtml(item.product.finish || '-')}</td>
                    <td>${escapeHtml(item.product.description || '-')}</td>
                    <td class="text-end">
                        <input type="number" class="form-control form-control-sm"
                               value="${item.requested_qty}" min="0.1" step="0.1"
                               onchange="updateEditResItemQty(${index}, 'requested_qty', this.value)"
                               style="width: 80px;">
                    </td>
                    <td class="text-end">
                        <input type="number" class="form-control form-control-sm"
                               value="${item.committed_qty}" min="${item.consumed_qty || 0}" step="0.1"
                               onchange="updateEditResItemQty(${index}, 'committed_qty', this.value)"
                               style="width: 80px;">
                    </td>
                    <td class="text-end">${fmtQty(item.consumed_qty)}</td>
                    <td class="text-end">${Math.floor(Number(item.product.quantity_on_hand) || 0)}</td>
                    <td class="text-center">
                        ${item.consumed_qty === 0 ? `
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-ghost-primary" onclick="showEditReplaceItemModal(${index})" title="Replace">
                                    <i class="ti ti-replace"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-ghost-danger" onclick="removeEditResItem(${index})" title="Remove">
                                    <i class="ti ti-trash"></i>
                                </button>
                            </div>
                        ` : '<span class="text-muted" title="Cannot modify consumed item">-</span>'}
                    </td>
                </tr>
            `).join('');
        }

        function updateEditResItemQty(index, field, value) {
            const item = editingResItems[index];
            const numValue = Math.round(parseFloat(value) * 10) / 10;

            if (field === 'committed_qty' && numValue < parseFloat(item.consumed_qty)) {
                alert(`Cannot reduce committed quantity below already consumed (${fmtQty(item.consumed_qty)})`);
                renderEditResItems();
                return;
            }

            item[field] = numValue;
        }

        function showEditResAddItemForm() {
            document.getElementById('editResAddItemFormContainer').style.display = 'block';
            document.getElementById('editResAddItemBtn').style.display = 'none';
            document.getElementById('editResNewItemSKU').value = '';
            document.getElementById('editResNewItemProductId').value = '';
            document.getElementById('editResNewItemRequestedQty').value = 1;
            document.getElementById('editResNewItemCommittedQty').value = 0;
        }

        function hideEditResAddItemForm() {
            document.getElementById('editResAddItemFormContainer').style.display = 'none';
            document.getElementById('editResAddItemBtn').style.display = 'block';
        }

        async function addItemToEditReservation() {
            const sku = document.getElementById('editResNewItemSKU').value.trim();
            const requestedQty = Math.round(parseFloat(document.getElementById('editResNewItemRequestedQty').value) * 10) / 10;
            const committedQty = Math.round(parseFloat(document.getElementById('editResNewItemCommittedQty').value) * 10) / 10;

            if (!sku) { alert('Please enter a product SKU'); return; }

            try {
                const response = await jobsAPI(`/api/v1/job-reservations/search-product?sku=${encodeURIComponent(sku)}`);

                if (!response.ok) { alert('Product not found'); return; }

                const data = await response.json();
                const product = data.product;

                if (!product) { alert('Product not found with SKU: ' + sku); return; }

                if (editingResItems.some(item => item.product_id === product.id)) {
                    alert('This product is already in the reservation');
                    return;
                }

                editingResItems.push({
                    id: null,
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

                renderEditResItems();
                hideEditResAddItemForm();
            } catch (error) {
                console.error('Error finding product:', error);
                alert('Error finding product');
            }
        }

        function removeEditResItem(index) {
            if (confirm('Are you sure you want to remove this item?')) {
                editingResItems.splice(index, 1);
                renderEditResItems();
            }
        }

        async function saveEditedReservation() {
            const id = document.getElementById('editResId').value;
            const requestedById = document.getElementById('editResRequestedBy').value;
            const neededBy = document.getElementById('editResNeededBy').value;
            const notes = document.getElementById('editResNotes').value;

            try {
                const headerResponse = await jobsAPI(`/api/v1/job-reservations/${id}`, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ requested_by_id: requestedById || null, needed_by: neededBy || null, notes: notes || null })
                });

                if (!headerResponse.ok) {
                    const error = await headerResponse.json();
                    alert('Error updating reservation: ' + (error.message || error.error));
                    return;
                }

                for (const item of editingResItems) {
                    const rqty = Math.round(parseFloat(item.requested_qty) * 10) / 10;
                    const cqty = Math.round(parseFloat(item.committed_qty) * 10) / 10;

                    if (item.id === null) {
                        const addResponse = await jobsAPI(`/api/v1/job-reservations/${id}/items`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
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
                        const updateResponse = await jobsAPI(`/api/v1/job-reservations/${id}/items/${item.id}`, {
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/json' },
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

                hideModal(document.getElementById('editReservationModal'));
                if (currentJobForReservations) await loadJobReservations(currentJobForReservations.id);
                await loadJobs();
                alert('Reservation updated successfully');
            } catch (error) {
                console.error('Error saving reservation:', error);
                alert('Error saving reservation: ' + error.message);
            }
        }

        // ===== REPLACE ITEM (in edit modal) =====
        let editReplaceItemProductSearch;

        function showEditReplaceItemModal(itemIndex) {
            const item = editingResItems[itemIndex];
            document.getElementById('editReplaceItemIndex').value = itemIndex;
            document.getElementById('editReplaceOldProduct').textContent =
                `${item.product.sku} - ${item.product.part_number} ${item.product.finish || ''} (${item.product.description})`;

            document.getElementById('editReplaceProductSearch').value = '';
            document.getElementById('editReplaceNewProductId').value = '';
            document.getElementById('editReplaceReason').value = '';
            document.getElementById('editReplaceSearchResults').style.display = 'none';
            document.getElementById('editReplaceSelectedProduct').style.display = 'none';

            const searchInput = document.getElementById('editReplaceProductSearch');
            clearTimeout(editReplaceItemProductSearch);
            searchInput.oninput = function() {
                clearTimeout(editReplaceItemProductSearch);
                editReplaceItemProductSearch = setTimeout(() => searchEditReplaceProduct(this.value), 300);
            };

            showModal(document.getElementById('editReplaceItemModal'));
        }

        async function searchEditReplaceProduct(query) {
            if (query.length < 2) {
                document.getElementById('editReplaceSearchResults').style.display = 'none';
                return;
            }

            try {
                const response = await jobsAPI(`/api/v1/job-reservations/search-products?q=${encodeURIComponent(query)}&per_page=10`);

                if (response.ok) {
                    const data = await response.json();
                    const resultsDiv = document.getElementById('editReplaceSearchResults');

                    if (data.data && data.data.length > 0) {
                        resultsDiv.innerHTML = data.data.map(product => `
                            <button type="button" class="list-group-item list-group-item-action"
                                    onclick="selectEditReplaceProduct(${product.id}, '${escapeHtml(product.sku)}', '${escapeHtml(product.part_number || '')}', '${escapeHtml(product.finish || '')}', ${JSON.stringify(product.description || '').replace(/"/g, '&quot;')}, ${product.quantity_on_hand}, ${product.quantity_available})">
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

        function selectEditReplaceProduct(productId, sku, partNumber, finish, description, onHand, available) {
            document.getElementById('editReplaceNewProductId').value = productId;
            document.getElementById('editReplaceSearchResults').style.display = 'none';
            document.getElementById('editReplaceProductSearch').value = sku;

            document.getElementById('editReplaceProductDetails').innerHTML = `
                <div class="row">
                    <div class="col-md-6">
                        <strong>SKU:</strong> ${escapeHtml(sku)}<br>
                        <strong>Part#:</strong> ${escapeHtml(partNumber)}<br>
                        <strong>Finish:</strong> ${escapeHtml(finish) || 'N/A'}
                    </div>
                    <div class="col-md-6">
                        <strong>Description:</strong> ${escapeHtml(description)}<br>
                        <strong>On Hand:</strong> ${Math.floor(Number(onHand) || 0)}<br>
                        <strong>Available:</strong> <span class="badge bg-${available > 0 ? 'success' : 'danger'}">${available}</span>
                    </div>
                </div>
            `;
            document.getElementById('editReplaceSelectedProduct').style.display = 'block';
        }

        async function confirmEditReplaceItem() {
            const itemIndex = parseInt(document.getElementById('editReplaceItemIndex').value);
            const newProductId = document.getElementById('editReplaceNewProductId').value;
            const reason = document.getElementById('editReplaceReason').value;

            if (!newProductId) { alert('Please select a replacement product'); return; }

            const item = editingResItems[itemIndex];

            try {
                const response = await jobsAPI(`/api/v1/job-reservations/${editingResReservation.id}/items/${item.id}/replace`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ new_product_id: newProductId, reason: reason })
                });

                if (response.ok) {
                    const data = await response.json();
                    editingResItems[itemIndex].product = data.new_product;
                    editingResItems[itemIndex].product_id = data.new_product.id || data.new_product.product_id;

                    renderEditResItems();
                    hideModal(document.getElementById('editReplaceItemModal'));
                    alert(`Item replaced successfully`);
                } else {
                    const error = await response.json();
                    alert('Error: ' + (error.message || error.error));
                }
            } catch (error) {
                console.error('Error replacing item:', error);
                alert('Error replacing item: ' + error.message);
            }
        }

        // ===== MATERIAL CHECK FUNCTIONS =====
        let materialCheckResults = [];
        let selectedMaterialItems = new Set();
        let materialCheckFileToken = null;

        function showMaterialCheckModal() {
            // Reset modal state
            document.getElementById('materialCheckFile').value = '';
            document.getElementById('jobBoneyardSharedMode').checked = false;
            document.getElementById('jobBoneyardSharedBanner').style.display = 'none';
            document.getElementById('materialCheckResults').style.display = 'none';
            materialCheckResults = [];
            materialCheckFileToken = null;
            selectedMaterialItems.clear();

            showModal(document.getElementById('materialCheckModal'));
        }

        async function checkJobMaterials() {
            const fileInput = document.getElementById('materialCheckFile');
            const file = fileInput.files[0];

            if (!file) {
                alert('Please select a file');
                return;
            }

            const btn = document.getElementById('checkJobMaterialsBtn');
            btn.disabled = true;
            btn.classList.remove('btn-primary');
            btn.classList.add('btn-warning');
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Checking Materials…';

            const isCsv = file.name.toLowerCase().endsWith('.csv');
            const boneyardSharedMode = document.getElementById('jobBoneyardSharedMode').checked;
            const formData = new FormData();
            formData.append('file', file);

            let url;
            if (isCsv) {
                url = '/api/v1/fulfillment/material-check-csv';
            } else {
                url = '/api/v1/fulfillment/material-check';
                formData.append('mode', 'ez_estimate');
                formData.append('boneyard_shared_only', boneyardSharedMode ? '1' : '0');
            }

            try {
                const response = await jobsAPI(url, {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.error || error.message || 'Failed to check materials');
                }

                const data = await response.json();
                materialCheckResults = data.results;
                materialCheckFileToken = data.material_check_file_token || null;
                const banner = document.getElementById('jobBoneyardSharedBanner');
                if (banner) banner.style.display = (!isCsv && data.boneyard_shared_only) ? '' : 'none';
                displayMaterialCheckResults(data.results, data.summary);
            } catch (error) {
                console.error('Error checking materials:', error);
                alert('Error checking materials: ' + error.message);
            } finally {
                btn.disabled = false;
                btn.classList.remove('btn-warning');
                btn.classList.add('btn-primary');
                btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon me-2"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 11l3 3l8 -8" /><path d="M20 12v6a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2h9" /></svg>Check Materials';
            }
        }

        function displayMaterialCheckResults(results, summary) {
            // Update summary cards
            document.getElementById('mcStatTotal').textContent = summary.total;
            document.getElementById('mcStatAvailable').textContent = summary.available;
            document.getElementById('mcStatPartial').textContent = summary.partial;
            document.getElementById('mcStatUnavailable').textContent = summary.unavailable + summary.not_found;

            // Show results section
            document.getElementById('materialCheckResults').style.display = 'block';

            // Build table
            const tbody = document.getElementById('materialCheckTableBody');
            tbody.innerHTML = '';

            results.forEach((item, index) => {
                const row = document.createElement('tr');

                let statusBadge = '';
                let statusClass = '';
                let canCommit = false;

                if (item.status === 'available') {
                    statusBadge = '<span class="badge bg-success-lt">Available</span>';
                    canCommit = true;
                } else if (item.status === 'partial') {
                    statusBadge = '<span class="badge bg-warning-lt">Partial</span>';
                    statusClass = 'table-warning';
                    canCommit = true;
                } else if (item.status === 'unavailable') {
                    statusBadge = '<span class="badge bg-danger-lt">Out of Stock</span>';
                    statusClass = 'table-danger';
                    canCommit = true;
                } else if (item.status === 'not_found') {
                    statusBadge = '<span class="badge bg-secondary-lt text-secondary">Not Found</span>';
                    statusClass = 'table-secondary';
                }

                // Only show checkbox for items found in inventory
                const checkboxHtml = item.product_id && canCommit
                    ? `<input type="checkbox" class="mc-item-checkbox" data-index="${index}" onchange="toggleMcItemSelection(${index})">`
                    : '';

                // Format quantities
                const packSize = item.pack_size || 1;
                const hasPackSize = packSize > 1;

                const reqPacks = item.required_qty_packs ?? item.required_quantity ?? 0;
                const reqEaches = item.required_qty_eaches ?? item.required_quantity ?? 0;
                const requiredDisplay = hasPackSize
                    ? `${reqPacks} pk<br><small class="text-muted">${reqEaches} ea</small>`
                    : reqEaches;

                const availPacks = item.available_qty_packs ?? 0;
                const availEaches = item.available_qty_eaches ?? item.available_quantity ?? 0;
                const availableDisplay = item.status === 'not_found'
                    ? '-'
                    : (hasPackSize
                        ? `${availPacks} pk<br><small class="text-muted">${availEaches} ea</small>`
                        : availEaches);

                const shortEaches = item.shortage_eaches ?? item.shortage ?? 0;
                const shortPacks = item.shortage_packs ?? item.shortage ?? 0;
                const shortageDisplay = shortEaches > 0
                    ? (hasPackSize
                        ? `<span class="text-danger">${shortPacks} pk<br><small>${shortEaches} ea</small></span>`
                        : `<span class="text-danger">${shortEaches}</span>`)
                    : '-';

                row.className = statusClass;
                row.innerHTML = `
                    <td>${checkboxHtml}</td>
                    <td>${statusBadge}</td>
                    <td><strong>${escapeHtml(item.part_number)}</strong></td>
                    <td>${escapeHtml(item.finish || '-')}</td>
                    <td><code>${escapeHtml(item.sku || '-')}</code></td>
                    <td>${escapeHtml(item.description || '-')}</td>
                    <td class="text-end">${requiredDisplay}</td>
                    <td class="text-end">${availableDisplay}</td>
                    <td class="text-end">${shortageDisplay}</td>
                `;

                tbody.appendChild(row);
            });

            updateMcCommitButton();
        }

        function toggleMcItemSelection(index) {
            if (selectedMaterialItems.has(index)) {
                selectedMaterialItems.delete(index);
            } else {
                selectedMaterialItems.add(index);
            }
            updateMcCommitButton();
        }

        function toggleMcSelectAll() {
            const selectAll = document.getElementById('mcSelectAll');
            const checkboxes = document.querySelectorAll('.mc-item-checkbox');

            selectedMaterialItems.clear();
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
                if (selectAll.checked) {
                    const index = parseInt(checkbox.dataset.index);
                    selectedMaterialItems.add(index);
                }
            });

            updateMcCommitButton();
        }

        function updateMcCommitButton() {
            const commitButton = document.getElementById('mcCommitButton');
            if (selectedMaterialItems.size > 0) {
                commitButton.style.display = 'inline-flex';
            } else {
                commitButton.style.display = 'none';
            }
        }

        function showCommitModal() {
            if (selectedMaterialItems.size === 0) {
                alert('Please select items to commit');
                return;
            }

            // Update selected count
            document.getElementById('mcSelectedCount').textContent = selectedMaterialItems.size;

            // Reset form
            populatePeopleSelect(document.getElementById('mcRequestedBy'), (typeof currentUser!=='undefined'&&currentUser)?currentUser.id:'', { placeholder: '— Select requester —' });
            document.getElementById('mcNeededBy').value = '';
            document.getElementById('mcNotes').value = '';

            showModal(document.getElementById('commitMaterialsModal'));
        }

        async function commitJobMaterials() {
            if (!currentJobForReservations) {
                alert('No job selected');
                return;
            }

            const requestedById = document.getElementById('mcRequestedBy').value;
            const neededBy = document.getElementById('mcNeededBy').value;
            const notes = document.getElementById('mcNotes').value;

            if (!requestedById) {
                alert('Please enter who requested this reservation');
                return;
            }

            // Prepare items array - commit in EACHES (not packs)
            const items = [];
            selectedMaterialItems.forEach(index => {
                const item = materialCheckResults[index];
                if (item.product_id) {
                    // Use eaches values for commitment
                    const requiredEaches = item.required_qty_eaches ?? item.required_quantity ?? 0;
                    const availableEaches = item.available_qty_eaches ?? item.available_quantity ?? 0;

                    items.push({
                        product_id: item.product_id,
                        requested_qty: requiredEaches,
                        committed_qty: requiredEaches
                    });
                }
            });

            if (items.length === 0) {
                alert('No valid items to commit');
                return;
            }

            try {
                const response = await jobsAPI(`/api/v1/business-jobs/${currentJobForReservations.id}/reservations`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        requested_by_id: requestedById,
                        needed_by: neededBy || null,
                        notes: notes || null,
                        items: items,
                        material_check_file_token: materialCheckFileToken
                    })
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Failed to create reservation');
                }

                const data = await response.json();

                // Close modals
                hideModal(document.getElementById('commitMaterialsModal'));
                hideModal(document.getElementById('materialCheckModal'));

                // Refresh reservations list
                if (currentJobForReservations) await loadJobReservations(currentJobForReservations.id);
                await loadJobs(); // Update counts

                alert(`✅ Reservation #${data.reservation.reservation_id} created successfully from material check!\n\nTotal items: ${items.length}`);
            } catch (error) {
                console.error('Error creating reservation:', error);
                alert('Error creating reservation: ' + error.message);
            }
        }
    </script>
@endsection
