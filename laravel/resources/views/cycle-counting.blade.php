@extends('layouts.app')

@section('content')
<div class="page-wrapper">
<div class="container-xl">
  <!-- Page header -->
  <div class="page-header d-print-none">
    <div class="row g-2 align-items-center">
      <div class="col">
        <h2 class="page-title">
          <i class="ti ti-clipboard-check me-2"></i>Cycle Counting
        </h2>
        <div class="text-muted mt-1">Physical inventory counting and variance management</div>
      </div>
      <div class="col-auto ms-auto d-print-none">
        <div class="btn-list">
          <button class="btn btn-primary" onclick="showCreateSessionModal()">
            <i class="ti ti-plus me-1"></i>Create Count Session
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Statistics Cards -->
  <div class="page-body">
    <div class="row row-deck row-cards mb-3">
      <div class="col-md-3">
        <div class="card">
          <div class="card-body">
            <div class="d-flex align-items-center">
              <div class="subheader">Total Sessions</div>
            </div>
            <div class="h1 mb-0" id="statTotalSessions">-</div>
          </div>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card">
          <div class="card-body">
            <div class="d-flex align-items-center">
              <div class="subheader">Active Sessions</div>
            </div>
            <div class="h1 mb-0 text-primary" id="statActiveSessions">-</div>
          </div>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card">
          <div class="card-body">
            <div class="d-flex align-items-center">
              <div class="subheader">Items Counted (Month)</div>
            </div>
            <div class="h1 mb-0 text-success" id="statItemsCounted">-</div>
          </div>
        </div>
      </div>
      <div class="col-md-3">
        <div class="card">
          <div class="card-body">
            <div class="d-flex align-items-center">
              <div class="subheader">Accuracy (Month)</div>
            </div>
            <div class="h1 mb-0 text-info" id="statAccuracy">-</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Filters -->
    <div class="row mb-3">
      <div class="col-md-12">
        <div class="card">
          <div class="card-body">
            <div class="row g-2">
              <div class="col-md-3">
                <label class="form-label">Status</label>
                <select class="form-select" id="filterStatus" onchange="loadCycleCounts()">
                  <option value="">All Statuses</option>
                  <option value="planned">Planned</option>
                  <option value="in_progress">In Progress</option>
                  <option value="completed">Completed</option>
                  <option value="cancelled">Cancelled</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Date Range</label>
                <select class="form-select" id="filterDaysAgo" onchange="loadCycleCounts()">
                  <option value="">All Time</option>
                  <option value="30">Last 30 days</option>
                  <option value="60">Last 60 days</option>
                  <option value="90">Last 90 days</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Location</label>
                <input type="text" class="form-control" id="filterLocation" placeholder="Location..." onkeyup="debounceSearch()">
              </div>
              <div class="col-md-2">
                <label class="form-label">Search</label>
                <input type="text" class="form-control" id="filterSearch" placeholder="Session number..." onkeyup="debounceSearch()">
              </div>
              <div class="col-md-1">
                <label class="form-label">&nbsp;</label>
                <button class="btn btn-secondary w-100" onclick="clearFilters()">
                  <i class="ti ti-x me-1"></i>Clear
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Cycle Count Sessions Table -->
    <div class="row">
      <div class="col-12">
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Cycle Count Sessions</h3>
          </div>
          <div id="sessionLoading" class="card-body text-center py-5">
            <div class="spinner-border" role="status"></div>
            <div class="text-muted mt-2">Loading cycle count sessions...</div>
          </div>
          <div id="sessionContent" style="display: none;">
            <div class="table-responsive">
              <table class="table table-vcenter card-table">
                <thead>
                  <tr>
                    <th>Session #</th>
                    <th>Location</th>
                    <th>Scheduled Date</th>
                    <th>Assigned To</th>
                    <th>Status</th>
                    <th>Progress</th>
                    <th>Accuracy</th>
                    <th class="w-1">Actions</th>
                  </tr>
                </thead>
                <tbody id="sessionTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Boxes a count couldn't find: their stock is held until they're found or written off -->
    <div class="row mt-3 d-none" id="missingBoxes">
      <div class="col-12">
        <div class="card">
          <div class="card-status-top bg-danger"></div>
          <div class="card-header">
            <div>
              <h3 class="card-title">Missing Boxes</h3>
              <div class="card-subtitle text-muted small">Not where they should be at the last count. Their parts still count as on hand until a box is found or written off.</div>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Box</th><th>Should be at</th><th>Missing since</th><th>Count</th><th class="w-1"></th></tr></thead>
              <tbody id="missingBoxRows"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Last counted (ABC) -->
    <div class="row mt-3">
      <div class="col-12">
        <div class="card">
          <div class="card-header">
            <div>
              <h3 class="card-title">Last Counted</h3>
              <div class="card-subtitle text-muted small" id="covSummary">When each active item was last counted, with its ABC class.</div>
            </div>
            <div class="card-actions btn-list">
              <button class="btn btn-outline-secondary btn-sm" onclick="downloadCoverageCsv()" data-permission="cycle-count.export">
                <i class="ti ti-download me-1"></i>Export CSV
              </button>
            </div>
          </div>
          <div class="card-body border-bottom py-2">
            <div class="row g-2 align-items-end">
              <div class="col-md-3">
                <label class="form-label">Show</label>
                <select class="form-select form-select-sm" id="covDue" onchange="loadCoverage()">
                  <option value="overdue">Not counted in the last…</option>
                  <option value="never">Never counted</option>
                  <option value="">All items</option>
                </select>
              </div>
              <div class="col-md-2" id="covDaysWrap">
                <label class="form-label">Days</label>
                <select class="form-select form-select-sm" id="covDays" onchange="loadCoverage()">
                  <option value="30">30</option><option value="60">60</option><option value="90" selected>90</option>
                  <option value="180">180</option><option value="365">365</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">ABC class</label>
                <select class="form-select form-select-sm" id="covAbc" onchange="loadCoverage()">
                  <option value="">All</option><option value="A">A: top 80% of usage value</option>
                  <option value="B">B: next 15%</option><option value="C">C: the rest</option>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="text" class="form-control form-control-sm" id="covSearch" placeholder="SKU, description, category…" oninput="clearTimeout(window.covT); window.covT = setTimeout(loadCoverage, 300)">
              </div>
            </div>
            <div class="form-hint mt-1">ABC ranks items by annual usage value (average daily use × 365 × cost per each). Items with no usage or cost are C.</div>
          </div>
          <div class="table-responsive" style="max-height: 32rem; overflow: auto;">
            <table class="table table-vcenter card-table table-sm">
              <thead class="sticky-top bg-body"><tr>
                <th>SKU</th><th>Description</th><th>ABC</th><th class="text-end">Usage value / yr</th><th class="text-end">On hand</th>
                <th>Last counted</th><th class="text-end">Days</th><th>Counted by</th><th class="text-end">Counts</th>
              </tr></thead>
              <tbody id="covBody"><tr><td colspan="9" class="text-center text-muted py-4">Loading…</td></tr></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Create Session Modal -->
<div class="modal modal-blur fade" id="createSessionModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Create Cycle Count Session</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="sessionForm">
          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label">Storage Locations (Optional)</label>
              <select class="form-select" id="sessionStorageLocations" multiple size="8" style="font-family: monospace; font-size: 0.875rem;" data-sort>
                <option value="">Loading...</option>
              </select>
              <small class="form-text">Hold Ctrl/Cmd to select multiple. Leave empty to count all locations</small>
            </div>
            <div class="col-md-6">
              <label class="form-label">Category (Optional)</label>
              <select class="form-select" id="sessionCategory" data-sort>
                <option value="">All Categories</option>
              </select>
              <small class="form-text">Filter products by category</small>
            </div>
          </div>
          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label required">Scheduled Date</label>
              <input type="date" class="form-control" id="sessionDate" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Assigned To</label>
              <select class="form-select" id="sessionAssignedTo" data-sort>
                <option value="">Select user...</option>
              </select>
            </div>
          </div>
          <div class="row mb-3">
            <div class="col-md-12">
              <label class="form-label">Notes</label>
              <textarea class="form-control" id="sessionNotes" rows="2" placeholder="Optional notes about this count session..."></textarea>
            </div>
          </div>
          <div class="row mb-3">
            <div class="col-md-12">
              <label class="form-label">Product Selection (Optional)</label>
              <select class="form-select" id="sessionProducts" multiple size="10" data-sort>
              </select>
              <small class="form-text">Hold Ctrl/Cmd to select multiple products. Leave empty to count all products matching filters.</small>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="createCycleCountSession()">Create Session</button>
      </div>
    </div>
  </div>
</div>

<!-- Count Entry Modal -->
<div class="modal modal-blur fade" id="countEntryModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Cycle Count - <span id="countSessionNumber"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="countSessionId">

        <!-- Session Info -->
        <div class="row mb-3">
          <div class="col-md-12">
            <div class="alert alert-info">
              <strong>Location:</strong> <span id="countLocation"></span> |
              <strong>Progress:</strong> <span id="countProgress"></span> |
              <strong>Variances:</strong> <span id="countVariances"></span>
            </div>
          </div>
        </div>

        <!-- Count Entry Table -->
        <div class="table-responsive">
          <table class="table table-vcenter">
            <thead>
              <tr>
                <th style="width: 80px;">Skip</th>
                <th class="sortable-count" data-sort="sku" style="cursor: pointer;">SKU <span class="sort-icon"></span></th>
                <th class="sortable-count" data-sort="description" style="cursor: pointer;">Description <span class="sort-icon"></span></th>
                <th class="sortable-count" data-sort="location" style="cursor: pointer;">Location <span class="sort-icon"></span></th>
                <th class="text-end sortable-count" data-sort="system_quantity" style="cursor: pointer;">System Qty <span class="sort-icon"></span></th>
                <th class="text-end">Counted Qty</th>
                <th class="text-end sortable-count" data-sort="variance" style="cursor: pointer;">Variance <span class="sort-icon"></span></th>
                <th class="sortable-count" data-sort="status" style="cursor: pointer;">Status <span class="sort-icon"></span></th>
                <th>Notes</th>
              </tr>
            </thead>
            <tbody id="countEntryTable"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-info" onclick="printCycleCountReport()">
          <i class="ti ti-printer me-1"></i>Print Report
        </button>
        <button type="button" class="btn btn-danger" id="cancelSessionBtn" onclick="cancelCurrentSession()" style="display: none;">
          <i class="ti ti-x me-1"></i>Cancel Session
        </button>
        <button type="button" class="btn btn-warning" onclick="showVarianceReview()">Review Variances</button>
        <button type="button" class="btn btn-success" onclick="completeSession()">Complete Session</button>
      </div>
    </div>
  </div>
</div>

<!-- Variance Review Modal -->
<div class="modal modal-blur fade" id="varianceModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Variance Review - <span id="varianceSessionNumber"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="varianceSessionId">

        <!-- Summary -->
        <div class="row mb-3">
          <div class="col-md-3">
            <div class="card card-sm">
              <div class="card-body">
                <div class="text-muted">Items with Variance</div>
                <div class="h2 mb-0" id="varianceSummaryItems">-</div>
              </div>
            </div>
          </div>
          <div class="col-md-3">
            <div class="card card-sm">
              <div class="card-body">
                <div class="text-muted">Total Variance</div>
                <div class="h2 mb-0" id="varianceSummaryTotal">-</div>
              </div>
            </div>
          </div>
          <div class="col-md-3">
            <div class="card card-sm">
              <div class="card-body">
                <div class="text-muted">Positive Variance</div>
                <div class="h2 mb-0 text-success" id="varianceSummaryPositive">-</div>
              </div>
            </div>
          </div>
          <div class="col-md-3">
            <div class="card card-sm">
              <div class="card-body">
                <div class="text-muted">Negative Variance</div>
                <div class="h2 mb-0 text-danger" id="varianceSummaryNegative">-</div>
              </div>
            </div>
          </div>
        </div>

        <!-- Variance Items -->
        <div class="mb-3">
          <button class="btn btn-sm btn-success" onclick="approveAllVariances()">
            <i class="ti ti-check me-1"></i>Approve All Variances
          </button>
        </div>

        <div class="table-responsive">
          <table class="table table-vcenter">
            <thead>
              <tr>
                <th style="width: 5%">
                  <input type="checkbox" class="form-check-input" onchange="toggleAllVariances(this)">
                </th>
                <th>SKU</th>
                <th>Description</th>
                <th>Location</th>
                <th class="text-end">System</th>
                <th class="text-end">Counted</th>
                <th class="text-end">Variance</th>
                <th class="text-end">%</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="varianceTable"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-info" onclick="downloadVariancePdfReport()">
          <i class="ti ti-file-download me-1"></i>Download PDF Report
        </button>
        <button type="button" class="btn btn-success" onclick="approveSelectedVariances()">
          <i class="ti ti-check me-1"></i>Approve Selected
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Guided Count View (full-screen overlay, iPad-optimized) -->
<style>
  /* ── Outer shell ───────────────────────────────────────────── */
  #guidedCountView {
    position: fixed;
    inset: 0;
    z-index: 1100;
    background: var(--tblr-body-bg);
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
  }

  /* ── Sticky header ─────────────────────────────────────────── */
  #guidedHeader {
    position: sticky;
    top: 0;
    z-index: 10;
    background: var(--tblr-bg-surface);
    border-bottom: 3px solid var(--tblr-purple);
    box-shadow: 0 2px 10px rgba(0,0,0,.12);
  }
  #guidedHeader .header-inner {
    max-width: 920px;
    margin: 0 auto;
    padding: 0.75rem 1rem 0.6rem;
  }

  /* ── Main scroll area ──────────────────────────────────────── */
  #guidedMain {
    max-width: 920px;
    margin: 0 auto;
    padding: 1rem;
  }

  /* ── Location banner ───────────────────────────────────────── */
  /* Purple background intentional — white text works in both modes */
  .guided-location-banner {
    background: var(--tblr-purple);
    color: #fff;
    border-radius: var(--tblr-border-radius-lg);
    padding: 0.9rem 1.25rem;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.75rem;
  }

  /* ── Product card ──────────────────────────────────────────── */
  .guided-product-card {
    border-radius: var(--tblr-border-radius-lg);
    overflow: hidden;
    margin-bottom: 1rem;
  }
  .guided-product-inner {
    display: flex;
    flex-direction: row;
  }
  .guided-photo-col {
    width: 200px;
    min-width: 200px;
    background: var(--tblr-bg-surface-secondary, var(--tblr-light));
    border-right: 1px solid var(--tblr-border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 190px;
    padding: 1rem;
  }
  .guided-info-col {
    flex: 1;
    padding: 1.25rem;
    min-width: 0;
  }

  /* ── Count input ───────────────────────────────────────────── */
  .guided-count-card {
    border-radius: var(--tblr-border-radius-lg);
    margin-bottom: 1rem;
  }
  /* Extend Bootstrap's .form-control — only non-colour properties here */
  #guidedCountInput {
    font-size: 2.8rem;
    font-weight: 700;
    height: 84px;
    text-align: center;
    border-width: 2px;
    border-radius: var(--tblr-border-radius-lg);
    transition: border-color .15s, box-shadow .15s;
    flex: 1;
  }
  #guidedCountInput:focus {
    border-color: var(--tblr-purple) !important;
    box-shadow: 0 0 0 0.25rem color-mix(in oklab, var(--tblr-purple) 20%, transparent) !important;
    outline: none;
  }

  /* ── Unit label box ────────────────────────────────────────── */
  .guided-unit-box {
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--tblr-bg-surface-secondary, var(--tblr-light));
    border: 2px solid var(--tblr-border-color);
    border-radius: var(--tblr-border-radius-lg);
    min-width: 70px;
    font-weight: 600;
    font-size: 0.9rem;
    color: var(--tblr-secondary-color, var(--tblr-muted));
    padding: 0 0.75rem;
  }

  /* ── Action buttons ────────────────────────────────────────── */
  .guided-save-btn {
    height: 64px;
    font-size: 1.2rem;
    font-weight: 700;
    border-radius: var(--tblr-border-radius-lg);
    letter-spacing: 0.03em;
    width: 100%;
  }
  .guided-nav-btn {
    height: 52px;
    border-radius: var(--tblr-border-radius);
    flex: 1;
    font-size: 0.95rem;
  }

  /* ── All-items panel ───────────────────────────────────────── */
  .guided-items-card {
    border-radius: var(--tblr-border-radius-lg);
    overflow: hidden;
    margin-bottom: 2rem;
  }

  /* ── Portrait: stack photo above info ─────────────────────── */
  @media (max-width: 600px) {
    .guided-product-inner { flex-direction: column; }
    .guided-photo-col {
      width: 100%;
      min-width: 0;
      border-right: none;
      border-bottom: 1px solid var(--tblr-border-color);
      min-height: 160px;
    }
  }
</style>

<div id="guidedCountView" style="display:none;">

  <!-- Sticky header -->
  <div id="guidedHeader">
    <div class="header-inner">
      <!-- Row 1: exit / title / actions -->
      <div class="d-flex align-items-center gap-2 mb-2">
        <button class="btn btn-outline-secondary d-flex align-items-center justify-content-center"
                style="min-width:44px; min-height:44px; padding:0; flex-shrink:0;"
                onclick="closeGuidedCount()" title="Exit">
          <i class="ti ti-x" style="font-size:1.2rem;"></i>
        </button>
        <div class="flex-grow-1 ms-1 overflow-hidden">
          <div class="fw-bold text-truncate" style="font-size:1rem; color:var(--tblr-purple);">
            <i class="ti ti-hand-click me-1"></i>Guided Count
          </div>
          <div class="text-muted text-truncate" style="font-size:0.78rem;" id="guidedSessionLabel"></div>
        </div>
        <button class="btn btn-primary d-flex align-items-center gap-1"
                style="min-height:44px; flex-shrink:0;"
                onclick="scanBoxLabel()" title="Scan a box label">
          <i class="ti ti-qrcode"></i>
          <span class="d-none d-sm-inline">Scan box</span>
        </button>
        <button class="btn btn-outline-warning d-flex align-items-center gap-1"
                style="min-height:44px; flex-shrink:0;"
                onclick="showVarianceReviewFromGuided()">
          <i class="ti ti-alert-triangle"></i>
          <span class="d-none d-sm-inline">Variances</span>
        </button>
        <button class="btn btn-success d-flex align-items-center gap-1"
                style="min-height:44px; flex-shrink:0;"
                onclick="completeSessionFromGuided()">
          <i class="ti ti-clipboard-check"></i>
          <span class="d-none d-sm-inline">Complete</span>
        </button>
      </div>
      <!-- Row 2: progress -->
      <div>
        <div class="d-flex justify-content-between mb-1" style="font-size:0.8rem;">
          <span class="text-muted fw-semibold" id="guidedProgressText">Item 1 of 0</span>
          <span class="text-success fw-semibold" id="guidedProgressPct">0 counted (0%)</span>
        </div>
        <div class="progress" style="height:7px; border-radius:4px;">
          <div class="progress-bar bg-success" id="guidedProgressBar" style="width:0%; transition:width .4s ease;"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Scrollable main content -->
  <div id="guidedMain">

    <!-- Location banner -->
    <div class="guided-location-banner">
      <i class="ti ti-map-pin" style="font-size:1.75rem; flex-shrink:0;"></i>
      <div style="min-width:0;">
        <div style="font-size:0.7rem; opacity:0.7; text-transform:uppercase; letter-spacing:.07em; margin-bottom:2px;">Location</div>
        <div style="font-size:1.4rem; font-weight:700; line-height:1.2; word-break:break-word;" id="guidedLocation">—</div>
        <div id="guidedBox" style="font-size:1.1rem; font-weight:600; display:none;"></div>
      </div>
    </div>

    <!-- A scanned box that isn't where the count is: say where it is -->
    <div class="card guided-count-card border-warning" id="guidedScanPrompt" style="display:none;">
      <div class="card-body p-3">
        <div class="fw-semibold mb-3" id="guidedScanText" style="font-size:1.05rem;"></div>
        <div class="d-flex flex-wrap gap-2" id="guidedScanActions"></div>
      </div>
    </div>

    <!-- Product card -->
    <div class="card guided-product-card">
      <div class="guided-product-inner">
        <!-- Photo -->
        <div class="guided-photo-col">
          <div id="guidedPhotoWrap" style="width:100%; display:flex; align-items:center; justify-content:center; min-height:160px;">
            <div class="text-muted text-center">
              <i class="ti ti-photo" style="font-size:3rem; opacity:.2;"></i>
            </div>
          </div>
        </div>
        <!-- Info -->
        <div class="guided-info-col">
          <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
            <span class="badge text-bg-dark" style="font-size:1rem; padding:.3em .65em;" id="guidedSku">—</span>
            <span class="badge text-bg-secondary" style="font-size:0.8rem;" id="guidedUnitLabel"></span>
            <span class="ms-auto" id="guidedStatusBadge"></span>
          </div>
          <div class="fw-semibold mb-2" style="font-size:1.15rem; line-height:1.35;" id="guidedDescription">—</div>
          <div class="text-muted" style="font-size:0.88rem;">
            System qty: <strong id="guidedSystemQty">—</strong><span id="guidedPackInfo" class="ms-1"></span>
          </div>
        </div>
      </div>
    </div>

    <!-- Whole-box answers -->
    <div class="card guided-count-card" id="guidedBoxActions" style="display:none;">
      <div class="card-body p-3">
        <div class="text-muted mb-2" id="guidedBoxNote"></div>
        <div class="d-flex flex-wrap gap-2">
          <button class="btn btn-success guided-nav-btn" style="min-width:200px; height:64px;" onclick="guidedBoxResult('sealed')">
            <i class="ti ti-package me-2"></i>Sealed, matches label
          </button>
          <button class="btn btn-outline-danger guided-nav-btn" style="min-width:200px; height:64px;" onclick="guidedBoxResult('missing')">
            <i class="ti ti-package-off me-2"></i>Box not here
          </button>
        </div>
      </div>
    </div>

    <!-- Count entry card -->
    <div class="card guided-count-card">
      <div class="card-body p-3">
        <label class="form-label fw-semibold mb-2" style="font-size:0.95rem;">
          <i class="ti ti-123 me-1" style="color:var(--tblr-purple);"></i><span id="guidedCountLabel">How many did you count?</span>
        </label>
        <div class="row g-2 mb-2" id="guidedPackEntry" style="display:none;">
          <div class="col-6">
            <label class="form-label small mb-1" for="guidedPacks" id="guidedPacksLabel"></label>
            <input type="number" class="form-control form-control-lg text-center" id="guidedPacks" inputmode="numeric" min="0" oninput="guidedPackTotal()">
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="guidedLoose">Loose pieces</label>
            <input type="number" class="form-control form-control-lg text-center" id="guidedLoose" inputmode="numeric" min="0" oninput="guidedPackTotal()">
          </div>
        </div>
        <div class="d-flex gap-2 mb-2">
          <input type="number"
                 id="guidedCountInput"
                 class="form-control"
                 inputmode="numeric"
                 pattern="[0-9]*"
                 min="0"
                 placeholder="0"
                 autocomplete="off">
          <div class="guided-unit-box" id="guidedCountUnit"></div>
        </div>
        <input type="text"
               id="guidedNotes"
               class="form-control"
               placeholder="Notes (optional)"
               style="border-radius: var(--tblr-border-radius); height:44px;">
      </div>
    </div>

    <!-- Action buttons card -->
    <div class="card guided-count-card">
      <div class="card-body p-3">
        <button class="btn btn-primary guided-save-btn mb-2" id="guidedSaveBtn" onclick="guidedSave()">
          <i class="ti ti-check me-2"></i>Save &amp; Next
        </button>
        <div class="d-flex gap-2">
          <button class="btn btn-outline-secondary guided-nav-btn" id="guidedPrevBtn" onclick="guidedNavigate(-1)">
            <i class="ti ti-chevron-left"></i> Prev
          </button>
          <button class="btn btn-outline-warning guided-nav-btn" onclick="guidedSkip()">
            Skip
          </button>
          <button class="btn btn-outline-secondary guided-nav-btn" id="guidedNextBtn" onclick="guidedNavigate(1)">
            Next <i class="ti ti-chevron-right"></i>
          </button>
        </div>
      </div>
    </div>

    <!-- All items collapsible -->
    <div class="guided-items-card card">
      <div class="card-header" style="cursor:pointer; user-select:none; -webkit-user-select:none;" onclick="toggleGuidedList()">
        <div class="d-flex align-items-center justify-content-between">
          <span class="fw-semibold"><i class="ti ti-list-check me-2" style="color:var(--tblr-purple);"></i>All Items</span>
          <div class="d-flex align-items-center gap-2">
            <span class="badge text-bg-success" id="guidedCountedBadge">0 counted</span>
            <i class="ti ti-chevron-down" id="guidedListChevron" style="transition:transform .2s; color:var(--tblr-secondary-color);"></i>
          </div>
        </div>
      </div>
      <div id="guidedListBody" style="display:none; max-height:340px; overflow-y:auto; -webkit-overflow-scrolling:touch;">
        <div class="list-group list-group-flush" id="guidedItemList"></div>
      </div>
    </div>

  </div><!-- /guidedMain -->
</div><!-- /guidedCountView -->

<!-- Session Details Modal -->
<div class="modal modal-blur fade" id="sessionDetailsModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Session Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row mb-3">
          <div class="col-md-6">
            <table class="table table-sm">
              <tr>
                <th>Session #:</th>
                <td id="detailSessionNumber"></td>
              </tr>
              <tr>
                <th>Location:</th>
                <td id="detailLocation"></td>
              </tr>
              <tr>
                <th>Status:</th>
                <td id="detailStatus"></td>
              </tr>
              <tr>
                <th>Scheduled:</th>
                <td id="detailScheduled"></td>
              </tr>
            </table>
          </div>
          <div class="col-md-6">
            <table class="table table-sm">
              <tr>
                <th>Total Items:</th>
                <td id="detailTotalItems"></td>
              </tr>
              <tr>
                <th>Items Counted:</th>
                <td id="detailCountedItems"></td>
              </tr>
              <tr>
                <th>Variances:</th>
                <td id="detailVariances"></td>
              </tr>
              <tr>
                <th>Accuracy:</th>
                <td id="detailAccuracy"></td>
              </tr>
            </table>
          </div>
        </div>

        <div id="detailNotesSection" style="display: none;">
          <strong>Notes:</strong>
          <p id="detailNotes" class="text-muted"></p>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="{{ asset('js/qr-scanner.js') }}?v={{ filemtime(public_path('js/qr-scanner.js')) }}"></script>
<script>
let currentSession = null;
let countSortBy = null;
let countSortDir = 'asc';
let allCategories = [];
let allProducts = [];
let allUsers = [];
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


// ---- Last counted / ABC ---------------------------------------------------------------
function coverageQuery(format) {
  const due = document.getElementById('covDue').value;
  document.getElementById('covDaysWrap').classList.toggle('d-none', due !== 'overdue');
  const p = new URLSearchParams();
  if (due) p.set('due', due);
  p.set('days', document.getElementById('covDays').value);
  const abc = document.getElementById('covAbc').value; if (abc) p.set('abc', abc);
  const q = document.getElementById('covSearch').value.trim(); if (q) p.set('search', q);
  if (format) p.set('format', format);
  return '/cycle-counts-coverage?' + p.toString();
}

async function loadCoverage() {
  const body = document.getElementById('covBody');
  try {
    const d = await authenticatedFetch(coverageQuery());
    const s = d.summary;
    document.getElementById('covSummary').textContent =
      `${s.active_items} active items · ${s.never_counted} never counted · ${s.overdue} not counted in ${s.days} days · A ${s.by_class.A} / B ${s.by_class.B} / C ${s.by_class.C}`;
    const tone = { A: 'red', B: 'yellow', C: 'secondary' };
    const money = v => v > 0 ? '$' + Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 }) : '—';
    body.innerHTML = d.items.length ? d.items.map(r => `<tr>
        <td class="text-nowrap"><strong>${escapeHtml(r.sku || '')}</strong></td>
        <td class="text-truncate" style="max-width: 22rem" title="${escapeHtml(r.description || '')}">${escapeHtml(r.description || '')}${r.category ? ` <span class="text-muted small">· ${escapeHtml(r.category)}</span>` : ''}</td>
        <td><span class="badge bg-${tone[r.abc]}-lt">${r.abc}</span></td>
        <td class="text-end">${money(r.annual_usage_value)}</td>
        <td class="text-end">${r.quantity_on_hand}</td>
        <td class="text-nowrap">${r.last_counted_at ? new Date(r.last_counted_at).toLocaleDateString() : '<span class="badge bg-orange-lt">Never</span>'}</td>
        <td class="text-end">${r.days_since_count ?? '—'}</td>
        <td>${escapeHtml(r.last_counted_by || '')}</td>
        <td class="text-end">${r.times_counted}</td></tr>`).join('')
      : '<tr><td colspan="9" class="text-center text-muted py-4">Nothing matches. Every item in this view has been counted recently.</td></tr>';
  } catch (e) {
    body.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-4">${escapeHtml(e.message || 'Could not load the report')}</td></tr>`;
  }
}

async function downloadCoverageCsv() {
  try {
    const res = await fetch('/api/v1' + coverageQuery('csv'), { credentials: 'include', headers: { 'Accept': 'text/csv',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } });
    if (!res.ok) throw new Error('Export failed (' + res.status + ')');
    const url = URL.createObjectURL(await res.blob());
    const a = Object.assign(document.createElement('a'), { href: url, download: `last-counted-${new Date().toISOString().slice(0, 10)}.csv` });
    document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
  } catch (e) { showNotification(e.message, 'danger'); }
}

// Initialize
document.addEventListener('DOMContentLoaded', () => {
  loadCategories();
  loadCoverage();
  loadProducts();
  loadUsers();
  loadCycleCounts();
  loadMissingBoxes();
  loadStatistics();

  // Deep link from dashboard widgets: ?session=<id>
  const deepSession = parseInt(new URLSearchParams(location.search).get('session'), 10);
  if (deepSession) viewSessionDetails(deepSession);

  // Set today's date as default
  document.getElementById('sessionDate').value = new Date().toISOString().split('T')[0];

  // Add event listeners for sortable count columns
  document.querySelectorAll('.sortable-count').forEach(th => {
    th.addEventListener('click', function() {
      const column = this.dataset.sort;
      if (column) {
        sortCountItems(column);
      }
    });
  });
});

// Load cycle count sessions
async function loadCycleCounts() {
  try {
    document.getElementById('sessionLoading').style.display = 'block';
    document.getElementById('sessionContent').style.display = 'none';

    const params = new URLSearchParams();
    const status   = document.getElementById('filterStatus').value;
    const daysAgo  = document.getElementById('filterDaysAgo').value;
    const location = document.getElementById('filterLocation').value;
    const search   = document.getElementById('filterSearch').value;

    if (status)   params.append('status', status);
    if (daysAgo)  params.append('days_ago', daysAgo);
    if (location) params.append('location', location);
    if (search)   params.append('search', search);

    const response = await authenticatedFetch(`/cycle-counts?${params.toString()}`);
    const sessions = response.data || response;

    renderCycleCounts(sessions);

    document.getElementById('sessionLoading').style.display = 'none';
    document.getElementById('sessionContent').style.display = 'block';
  } catch (error) {
    console.error('Error loading cycle counts:', error);
    showNotification('Error loading cycle counts', 'danger');
  }
}

// Render cycle count sessions
function renderCycleCounts(sessions) {
  const tbody = document.getElementById('sessionTableBody');

  if (sessions.length === 0) {
    tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No cycle count sessions found</td></tr>';
    return;
  }

  tbody.innerHTML = sessions.map(session => {
    const statusBadge = getSessionStatusBadge(session.status);
    const progress = session.total_items > 0
      ? Math.round((session.counted_items / session.total_items) * 100)
      : 0;

    return `
      <tr>
        <td><strong>${escapeHtml(session.session_number)}</strong></td>
        <td>${session.location || 'All Locations'}</td>
        <td>${formatDate(session.scheduled_date)}</td>
        <td>${session.assigned_user ? escapeHtml(session.assigned_user.name) : '-'}</td>
        <td>${statusBadge}</td>
        <td>
          <div class="progress" style="height: 20px;">
            <div class="progress-bar ${progress === 100 ? 'bg-success' : 'bg-primary'}" style="width: ${progress}%">
              ${progress}%
            </div>
          </div>
        </td>
        <td>
          ${session.status === 'completed' ? `
            <span class="badge ${session.accuracy_percentage >= 95 ? 'text-bg-success' : session.accuracy_percentage >= 90 ? 'text-bg-warning' : 'text-bg-danger'}">
              ${session.accuracy_percentage}%
            </span>
          ` : '-'}
        </td>
        <td>
          <div class="btn-group">
            <button class="btn btn-sm btn-ghost-primary" onclick="viewSessionDetails(${session.id})" title="View">
              <i class="ti ti-eye"></i>
            </button>
            ${session.status === 'planned' || session.status === 'in_progress' ? `
              <button class="btn btn-sm btn-ghost-success" onclick="enterCounts(${session.id})" title="List Count">
                <i class="ti ti-clipboard-check"></i>
              </button>
              <button class="btn btn-sm btn-ghost-purple" onclick="enterGuidedCount(${session.id})" title="Guided Count">
                <i class="ti ti-hand-click"></i>
              </button>
            ` : ''}
            ${session.status === 'completed' ? `
              <button class="btn btn-sm btn-ghost-info" onclick="viewVarianceReport(${session.id})" title="Variance Report">
                <i class="ti ti-chart-bar"></i>
              </button>
              <button class="btn btn-sm btn-ghost-success" onclick="downloadPdfReport(${session.id})" title="Download PDF Report">
                <i class="ti ti-file-download"></i>
              </button>
            ` : ''}
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

// Load categories
async function loadCategories() {
  try {
    const response = await authenticatedFetch('/categories?is_active=1&per_page=all');
    allCategories = response.data || response;

    const select = document.getElementById('sessionCategory');
    select.innerHTML = '<option value="">All Categories</option>';

    allCategories.forEach(category => {
      const option = document.createElement('option');
      option.value = category.id;
      option.textContent = category.name;
      select.appendChild(option);
    });
  } catch (error) {
    console.error('Error loading categories:', error);
  }
}

// Load products
async function loadProducts() {
  try {
    const response = await authenticatedFetch('/products?is_active=1&per_page=all');
    allProducts = response.data || response;

    const select = document.getElementById('sessionProducts');
    select.innerHTML = '';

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

// Load users
async function loadUsers() {
  try {
    const [currentUser, allUsersResp] = await Promise.all([
      authenticatedFetch('/user'),
      authenticatedFetch('/users?is_active=active&per_page=500'),
    ]);

    const users = Array.isArray(allUsersResp) ? allUsersResp : (allUsersResp.data || []);

    const select = document.getElementById('sessionAssignedTo');
    select.innerHTML = '<option value="">Select user...</option>';

    users.forEach(u => {
      const option = document.createElement('option');
      option.value = u.id;
      option.textContent = u.name;
      if (u.id === currentUser.id) option.selected = true;
      select.appendChild(option);
    });
  } catch (error) {
    console.error('Error loading users:', error);
  }
}

// Load statistics
async function loadStatistics() {
  try {
    const stats = await authenticatedFetch('/cycle-counts-statistics');

    document.getElementById('statTotalSessions').textContent = stats.total_sessions;
    document.getElementById('statActiveSessions').textContent = stats.active_sessions;
    document.getElementById('statItemsCounted').textContent = stats.items_counted_this_month;
    document.getElementById('statAccuracy').textContent = stats.accuracy_this_month + '%';
  } catch (error) {
    console.error('Error loading statistics:', error);
  }
}

// Show create session modal
async function showCreateSessionModal() {
  document.getElementById('sessionForm').reset();
  document.getElementById('sessionDate').value = new Date().toISOString().split('T')[0];

  // Load storage locations
  await loadStorageLocationsForSession();

  safeShowModal('createSessionModal');
}

// Load storage locations for the session modal
async function loadStorageLocationsForSession() {
  try {
    const locations = await authenticatedFetch('/storage-locations-tree');
    const select = document.getElementById('sessionStorageLocations');
    select.innerHTML = '';

    // Recursive function to render tree
    function renderLocationOptions(locations, level = 0) {
      locations.forEach(location => {
        const indent = '\u00A0'.repeat(level * 4); // Non-breaking spaces for indentation
        const option = document.createElement('option');
        option.value = location.id;
        option.textContent = indent + location.name;
        select.appendChild(option);

        if (location.children && location.children.length > 0) {
          renderLocationOptions(location.children, level + 1);
        }
      });
    }

    renderLocationOptions(locations);
  } catch (error) {
    console.error('Error loading storage locations:', error);
    const select = document.getElementById('sessionStorageLocations');
    select.innerHTML = '<option value="">Error loading locations</option>';
  }
}

// Create cycle count session
async function createCycleCountSession() {
  try {
    const storageLocationSelect = document.getElementById('sessionStorageLocations');
    const storageLocationIds = Array.from(storageLocationSelect.selectedOptions).map(opt => parseInt(opt.value));
    const categoryId = document.getElementById('sessionCategory').value;
    const scheduledDate = document.getElementById('sessionDate').value;
    const assignedTo = document.getElementById('sessionAssignedTo').value;
    const notes = document.getElementById('sessionNotes').value;
    const productSelect = document.getElementById('sessionProducts');
    const productIds = Array.from(productSelect.selectedOptions).map(opt => parseInt(opt.value));

    const data = {
      storage_location_ids: storageLocationIds.length > 0 ? storageLocationIds : null,
      category_id: categoryId ? parseInt(categoryId) : null,
      scheduled_date: scheduledDate,
      assigned_to: assignedTo ? parseInt(assignedTo) : null,
      notes: notes || null,
      product_ids: productIds.length > 0 ? productIds : null,
    };

    console.log('Creating cycle count session with data:', data);

    await authenticatedFetch('/cycle-counts', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    });

    showNotification('Cycle count session created successfully', 'success');
    safeHideModal('createSessionModal');
    loadCycleCounts();
    loadStatistics();
  } catch (error) {
    console.error('Error creating cycle count session:', error);
    showNotification(error.message || 'Error creating cycle count session', 'danger');
  }
}

// Enter counts
async function enterCounts(sessionId) {
  try {
    // Validate session ID parameter
    if (!sessionId || sessionId === 'undefined') {
      showNotification('Error: Invalid session ID', 'danger');
      return;
    }

    const session = await authenticatedFetch(`/cycle-counts/${sessionId}`);
    currentSession = session;

    // Validate session has an ID
    if (!session.id) {
      showNotification('Error: Session data is invalid. The session may have been deleted. Please refresh the page.', 'danger');
      setTimeout(() => {
        loadCycleCounts();
      }, 2000);
      return;
    }

    document.getElementById('countSessionId').value = session.id;
    document.getElementById('countSessionNumber').textContent = session.session_number;
    document.getElementById('countLocation').textContent = session.location || 'All Locations';
    document.getElementById('countProgress').textContent = `${session.counted_items} / ${session.total_items} items`;
    document.getElementById('countVariances').textContent = `${session.variance_items} items`;

    // Render count items
    const tbody = document.getElementById('countEntryTable');

    if (!session.items || session.items.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No items to count. This session may have been created with filters that matched no products.</td></tr>';

      // Disable Complete button when there are no items
      const completeButton = document.querySelector('#countEntryModal .btn-success[onclick="completeSession()"]');
      if (completeButton) {
        completeButton.disabled = true;
        completeButton.title = 'Cannot complete session without items';
      }

      // Show Cancel button for empty sessions
      const cancelButton = document.getElementById('cancelSessionBtn');
      if (cancelButton) {
        cancelButton.style.display = 'inline-block';
      }

      safeShowModal('countEntryModal');
      showNotification('Warning: This session has no items to count', 'warning');
      return;
    }

    // Enable Complete button when there are items
    const completeButton = document.querySelector('#countEntryModal .btn-success[onclick="completeSession()"]');
    if (completeButton) {
      completeButton.disabled = false;
      completeButton.title = '';
    }

    // Hide Cancel button when there are items
    const cancelButton = document.getElementById('cancelSessionBtn');
    if (cancelButton) {
      cancelButton.style.display = 'none';
    }

    // Render the count items table, in walking order with each box's parts together
    session.items = guidedSortItems(session.items);
    countSortBy = null;
    renderCountItems(session);
    updateCountSortIcons();

    safeShowModal('countEntryModal');
  } catch (error) {
    console.error('Error loading count session:', error);
    showNotification('Error loading count session', 'danger');
  }
}

// Toggle skip checkbox
function toggleSkip(itemId) {
  const skipCheckbox = document.getElementById(`skip${itemId}`);
  const countedInput = document.getElementById(`counted${itemId}`);
  const notesInput = document.getElementById(`notes${itemId}`);
  const row = document.getElementById(`row${itemId}`);

  if (skipCheckbox.checked) {
    // Disable inputs when skipped
    countedInput.disabled = true;
    notesInput.disabled = true;
    countedInput.style.backgroundColor = 'var(--tblr-bg-surface-secondary)';
    notesInput.style.backgroundColor = 'var(--tblr-bg-surface-secondary)';
    row.classList.add('bg-light');
  } else {
    // Enable inputs when not skipped
    countedInput.disabled = false;
    notesInput.disabled = false;
    countedInput.style.backgroundColor = '';
    notesInput.style.backgroundColor = '';
    row.classList.remove('bg-light');
  }
}

// Sort count items by column
function sortCountItems(column) {
  if (!currentSession || !currentSession.items) return;

  if (countSortBy === column) {
    // Toggle direction if same column
    countSortDir = countSortDir === 'asc' ? 'desc' : 'asc';
  } else {
    countSortBy = column;
    countSortDir = 'asc';
  }

  // Sort the items
  const sortedItems = [...currentSession.items].sort((a, b) => {
    let aVal, bVal;

    switch (column) {
      case 'sku':
        aVal = a.product?.sku || '';
        bVal = b.product?.sku || '';
        break;
      case 'description':
        aVal = a.product?.description || '';
        bVal = b.product?.description || '';
        break;
      case 'location':
        aVal = countPlaceText(a);
        bVal = countPlaceText(b);
        break;
      case 'system_quantity':
        aVal = a.system_quantity || 0;
        bVal = b.system_quantity || 0;
        break;
      case 'variance':
        aVal = a.counted_quantity !== null ? (a.counted_quantity - a.system_quantity) : -999999;
        bVal = b.counted_quantity !== null ? (b.counted_quantity - b.system_quantity) : -999999;
        break;
      case 'status':
        aVal = a.variance_status || '';
        bVal = b.variance_status || '';
        break;
      default:
        return 0;
    }

    // Compare values
    let comparison = 0;
    if (typeof aVal === 'string') {
      comparison = aVal.localeCompare(bVal);
    } else {
      comparison = aVal - bVal;
    }

    return countSortDir === 'asc' ? comparison : -comparison;
  });

  // Update session with sorted items
  currentSession.items = sortedItems;

  // Re-render the table
  renderCountItems(currentSession);
  updateCountSortIcons();
}

// Update sort icons in count table headers
function updateCountSortIcons() {
  document.querySelectorAll('.sortable-count').forEach(th => {
    const icon = th.querySelector('.sort-icon');
    const column = th.dataset.sort;
    if (column === countSortBy) {
      icon.innerHTML = countSortDir === 'asc'
        ? '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon ms-1"><path d="M12 5l0 14"/><path d="M18 11l-6 -6"/><path d="M6 11l6 -6"/></svg>'
        : '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon ms-1"><path d="M12 5l0 14"/><path d="M18 13l-6 6"/><path d="M6 13l6 6"/></svg>';
    } else {
      icon.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon ms-1 text-muted"><path d="M8 9l4 -4l4 4"/><path d="M16 15l-4 4l-4 -4"/></svg>';
    }
  });
}

// Render count items into table
function renderCountItems(session) {
  const tbody = document.getElementById('countEntryTable');

  if (!session.items || session.items.length === 0) {
    tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted">No items to count.</td></tr>';
    return;
  }

  tbody.innerHTML = session.items.map(countRowHtml).join('');
}

// One line of the list view
function countRowHtml(item) {
  const variance = item.counted_quantity !== null
    ? item.counted_quantity - item.system_quantity
    : 0;

  let varianceClass = '';
  if (variance > 0) varianceClass = 'text-success';
  else if (variance < 0) varianceClass = 'text-danger';

  // Determine counting unit (packs or eaches)
  const packSize = item.pack_size || item.product?.pack_size || 1;
  const hasPackSize = packSize > 1;
  const countingUnit = item.counting_unit || (hasPackSize ? 'packs' : 'EA');
  const unitLabel = hasPackSize ? 'packs' : '';
  const packInfo = hasPackSize ? ` <small class="text-muted">(${packSize}/pack)</small>` : '';

  return `
    <tr id="row${item.id}">
      <td>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="skip${item.id}" onchange="toggleSkip(${item.id})">
          <label class="form-check-label" for="skip${item.id}">
            <small class="text-muted">Skip</small>
          </label>
        </div>
      </td>
      <td><strong>${escapeHtml(item.product.sku)}</strong></td>
      <td>${escapeHtml(item.product.description)}${packInfo}</td>
      <td>${countPlaceHtml(item)}</td>
      <td class="text-end" id="system${item.id}">
        ${item.system_quantity}${unitLabel ? ` <small class="text-muted">${unitLabel}</small>` : ''}
      </td>
      <td>
        <div class="input-group input-group-sm" style="width: 140px;">
          <input type="number" class="form-control form-control-sm" id="counted${item.id}"
                 value="${item.counted_quantity !== null ? item.counted_quantity : ''}"
                 ${item.bin_gone ? 'disabled' : ''} min="0" inputmode="numeric" pattern="[0-9]*" onchange="recordItemCount(${item.id})"
                 data-unit="${unitLabel}">
          ${unitLabel ? `<span class="input-group-text">${unitLabel}</span>` : ''}
        </div>
      </td>
      <td class="text-end ${varianceClass}">
        <strong id="variance${item.id}">${item.counted_quantity !== null ? (variance > 0 ? '+' : '') + variance + (unitLabel ? ' ' + unitLabel : '') : '-'}</strong>
      </td>
      <td>
        <span class="badge ${getVarianceStatusBadge(item.variance_status)}" id="status${item.id}">
          ${formatVarianceStatus(item.variance_status)}
        </span>
        ${boxResultHtml(item)}
      </td>
      <td>
        <input type="text" class="form-control form-control-sm" id="notes${item.id}"
               value="${escapeHtml(item.count_notes || '')}" placeholder="Notes..." style="width: 150px;">
      </td>
    </tr>
  `;
}

// Where a line's stock is: the storage location, then the box it's packed in
function countPlaceText(item) {
  const place = item.location?.storage_location?.name || (item.bin_gone ? 'No longer in stock' : '-');
  return item.box_label ? `${place} / ${item.box_label.box_number}` : place;
}

function countPlaceHtml(item) {
  const b = item.box_label;
  const place = item.location?.storage_location?.name || (item.bin_gone ? 'No longer in stock' : '-');
  return escapeHtml(place) + (b ? `
    <div><span class="badge bg-purple-lt"><i class="ti ti-package me-1"></i>${escapeHtml(b.box_number)}</span>
    ${b.name ? `<small class="text-muted">${escapeHtml(b.name)}</small>` : ''}</div>` : '');
}

function boxResultHtml(item, buttons = true) {
  if (!item.box_label) return '';
  const said = { sealed: ['Confirmed sealed', 'text-success'], counted: ['Contents counted', 'text-muted'], missing: ['Box missing', 'text-danger'] }[item.box_result];
  const flagged = item.box_label.missing_at && item.box_result !== 'missing' ? '<div class="small text-danger">Reported missing earlier</div>' : '';
  return (said ? `<div class="small ${said[1]}">${said[0]}</div>` : flagged) + (buttons && !item.bin_gone ? `
    <div class="btn-list mt-1 flex-nowrap">
      <button class="btn btn-sm btn-outline-success" onclick="listBoxResult(${item.box_label.id}, 'sealed')" title="The whole box is sealed and matches its label">Sealed</button>
      <button class="btn btn-sm btn-outline-danger" onclick="listBoxResult(${item.box_label.id}, 'missing')" title="The box isn't here">Not here</button>
    </div>` : '');
}

// Settle a whole box (sealed or missing), for every part in it
async function postBoxResult(sessionId, boxId, result, notes) {
  if (result === 'missing' && !confirm('Report this box missing? Once approved, its stock is held and the box is listed as missing until someone finds it or writes it off.')) return null;
  return authenticatedFetch(`/cycle-counts/${sessionId}/boxes/${boxId}/result`, { method: 'POST', body: JSON.stringify({ result, notes: notes || null }) });
}

async function listBoxResult(boxId, result) {
  try {
    const res = await postBoxResult(document.getElementById('countSessionId').value, boxId, result);
    if (!res) return;
    res.items.forEach(item => {
      const i = currentSession.items.findIndex(x => x.id === item.id);
      if (i < 0) return;
      currentSession.items[i] = item;
      document.getElementById(`row${item.id}`).outerHTML = countRowHtml(item);
    });
    await refreshCountProgress();
    showNotification(res.message, 'success');
  } catch (error) {
    showNotification(error.message || 'Error recording the box', 'danger');
  }
}

async function refreshCountProgress() {
  const session = await authenticatedFetch(`/cycle-counts/${document.getElementById('countSessionId').value}`);
  document.getElementById('countProgress').textContent = `${session.counted_items} / ${session.total_items} items`;
  document.getElementById('countVariances').textContent = `${session.variance_items} items`;
}

// Record item count
async function recordItemCount(itemId) {
  try {
    const countedQty = document.getElementById(`counted${itemId}`).value;
    const notes = document.getElementById(`notes${itemId}`).value;

    if (!countedQty || countedQty === '') return;

    const sessionId = document.getElementById('countSessionId').value;

    const response = await authenticatedFetch(`/cycle-counts/${sessionId}/record-count`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        item_id: itemId,
        counted_quantity: parseInt(countedQty),
        notes: notes || null,
      }),
    });

    // Update only this row's variance and status without refreshing the whole table
    const item = response.item;
    const at = currentSession?.items?.findIndex(x => x.id === item.id) ?? -1;
    if (at >= 0) currentSession.items[at] = item;
    const variance = item.counted_quantity - item.system_quantity;
    const unitLabel = document.getElementById(`counted${itemId}`).getAttribute('data-unit');

    // What the system expects is refreshed when a line is counted
    document.getElementById(`system${itemId}`).innerHTML = `${item.system_quantity}${unitLabel ? ` <small class="text-muted">${unitLabel}</small>` : ''}`;

    // Update variance display
    let varianceClass = '';
    if (variance > 0) varianceClass = 'text-success';
    else if (variance < 0) varianceClass = 'text-danger';

    const varianceCell = document.getElementById(`variance${itemId}`);
    varianceCell.className = varianceClass;
    varianceCell.innerHTML = `<strong>${variance > 0 ? '+' : ''}${variance}${unitLabel ? ' ' + unitLabel : ''}</strong>`;

    // Update status badge
    const statusCell = document.getElementById(`status${itemId}`);
    statusCell.className = `badge ${getVarianceStatusBadge(item.variance_status)}`;
    statusCell.textContent = formatVarianceStatus(item.variance_status);

    // Update progress in header
    await refreshCountProgress();

    showNotification('Count recorded successfully', 'success');
  } catch (error) {
    console.error('Error recording count:', error);
    showNotification(error.message || 'Error recording count', 'danger');
  }
}

// Show variance review
async function showVarianceReview() {
  const sessionId = document.getElementById('countSessionId').value;
  await viewVarianceReport(sessionId);
}

// View variance report
async function viewVarianceReport(sessionId) {
  try {
    const report = await authenticatedFetch(`/cycle-counts/${sessionId}/variance-report`);

    document.getElementById('varianceSessionId').value = sessionId;
    document.getElementById('varianceSessionNumber').textContent = report.session.session_number;

    // Summary
    document.getElementById('varianceSummaryItems').textContent = report.summary.items_with_variance;
    document.getElementById('varianceSummaryTotal').textContent = report.summary.total_variance;
    document.getElementById('varianceSummaryPositive').textContent = '+' + report.summary.positive_variance;
    document.getElementById('varianceSummaryNegative').textContent = report.summary.negative_variance;

    // Variance items
    const tbody = document.getElementById('varianceTable');
    tbody.innerHTML = report.variances.map(item => {
      const variancePercent = item.system_quantity > 0
        ? Math.round((item.variance / item.system_quantity) * 100)
        : 0;

      // Determine counting unit (packs or eaches)
      const packSize = item.pack_size || item.product?.pack_size || 1;
      const hasPackSize = packSize > 1;
      const unitLabel = hasPackSize ? 'packs' : '';
      const packInfo = hasPackSize ? ` <small class="text-muted">(${packSize}/pk)</small>` : '';

      // Calculate eaches for display in tooltip
      const systemEaches = hasPackSize ? item.system_quantity * packSize : item.system_quantity;
      const countedEaches = hasPackSize ? item.counted_quantity * packSize : item.counted_quantity;
      const varianceEaches = hasPackSize ? item.variance * packSize : item.variance;
      const eachesInfo = hasPackSize ? ` title="System: ${systemEaches} ea, Counted: ${countedEaches} ea, Variance: ${varianceEaches > 0 ? '+' : ''}${varianceEaches} ea"` : '';

      return `
        <tr${eachesInfo}>
          <td>
            ${item.variance_status !== 'approved' ? `
              <input type="checkbox" class="form-check-input variance-check" data-item-id="${item.id}" checked>
            ` : ''}
          </td>
          <td><strong>${escapeHtml(item.product.sku)}</strong>${packInfo}</td>
          <td>${escapeHtml(item.product.description)}</td>
          <td>${countPlaceHtml(item)}</td>
          <td class="text-end">${item.system_quantity}${unitLabel ? ` <small>${unitLabel}</small>` : ''}</td>
          <td class="text-end">${item.counted_quantity}${unitLabel ? ` <small>${unitLabel}</small>` : ''}</td>
          <td class="text-end ${item.variance > 0 ? 'text-success' : 'text-danger'}">
            <strong>${item.variance > 0 ? '+' : ''}${item.variance}</strong>${unitLabel ? ` <small>${unitLabel}</small>` : ''}
          </td>
          <td class="text-end ${Math.abs(variancePercent) > 10 ? 'text-danger' : 'text-warning'}">
            ${variancePercent}%
          </td>
          <td>
            <span class="badge ${getVarianceStatusBadge(item.variance_status)}">
              ${formatVarianceStatus(item.variance_status)}
            </span>
            ${item.box_result === 'missing' ? '<div class="small text-danger">Box missing: stock held, not adjusted</div>' : boxResultHtml(item, false)}
          </td>
        </tr>
      `;
    }).join('');

    // Hide count entry modal if open
    safeHideModal('countEntryModal');

    safeShowModal('varianceModal');
  } catch (error) {
    console.error('Error loading variance report:', error);
    showNotification('Error loading variance report', 'danger');
  }
}

// Approve selected variances
async function approveSelectedVariances() {
  try {
    const sessionId = document.getElementById('varianceSessionId').value;
    const itemIds = [];

    document.querySelectorAll('.variance-check:checked').forEach(checkbox => {
      itemIds.push(parseInt(checkbox.getAttribute('data-item-id')));
    });

    if (itemIds.length === 0) {
      showNotification('Please select at least one variance to approve', 'warning');
      return;
    }

    if (!confirm(`Approve ${itemIds.length} variance(s)? This adjusts inventory by the differences found. Missing boxes keep their stock and are listed as missing.`)) return;

    await authenticatedFetch(`/cycle-counts/${sessionId}/approve-variances`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ item_ids: itemIds }),
    });

    showNotification('Variances approved and adjustments created', 'success');
    viewVarianceReport(sessionId); // Refresh
    loadMissingBoxes();
  } catch (error) {
    console.error('Error approving variances:', error);
    showNotification(error.message || 'Error approving variances', 'danger');
  }
}

// Approve all variances
async function approveAllVariances() {
  const itemIds = [];
  document.querySelectorAll('.variance-check').forEach(checkbox => {
    itemIds.push(parseInt(checkbox.getAttribute('data-item-id')));
    checkbox.checked = true;
  });

  await approveSelectedVariances();
}

// Toggle all variances
function toggleAllVariances(checkbox) {
  document.querySelectorAll('.variance-check').forEach(cb => {
    cb.checked = checkbox.checked;
  });
}

// Complete session
async function completeSession() {
  const sessionId = document.getElementById('countSessionId').value;

  // Validate session ID
  if (!sessionId || sessionId === 'undefined' || sessionId === '') {
    showNotification('Error: Session ID is missing. Please close and reopen the count modal.', 'danger');
    return;
  }

  // Check if current session has items
  if (!currentSession || !currentSession.items || currentSession.items.length === 0) {
    showNotification('Cannot complete session: No items to count', 'danger');
    return;
  }

  // Block completion if any variances have not been approved
  const unapprovedVariances = currentSession.items.filter(
    item => item.variance !== 0 && item.variance_status !== 'approved'
  );
  if (unapprovedVariances.length > 0) {
    showNotification(`Cannot complete: ${unapprovedVariances.length} variance(s) must be approved first. Use "Review Variances" to approve them.`, 'warning');
    return;
  }

  if (!confirm('Complete this cycle count session?')) return;

  try {
    await authenticatedFetch(`/cycle-counts/${sessionId}/complete`, { method: 'POST' });

    showNotification('Cycle count session completed successfully', 'success');
    safeHideModal('countEntryModal');
    loadCycleCounts();
    loadStatistics();
  } catch (error) {
    showNotification(error.message || 'Error completing session', 'danger');
  }
}

// Print cycle count report
function printCycleCountReport() {
  const sessionId = document.getElementById('countSessionId').value;

  // Validate session ID
  if (!sessionId || sessionId === 'undefined' || sessionId === '') {
    showNotification('Error: Session ID is missing. Please close and reopen the count modal.', 'danger');
    return;
  }

  // Open PDF in new window/tab
  const apiUrl = window.location.origin + '/api/v1/cycle-counts/' + sessionId + '/pdf';

  // Create a temporary link to download the PDF
  fetch(apiUrl, {
    headers: {
      'Accept': 'application/pdf',
    }
  })
  .then(response => {
    if (!response.ok) {
      throw new Error('Failed to generate PDF report');
    }
    return response.blob();
  })
  .then(blob => {
    // Create a blob URL and download
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'cycle-count-' + (currentSession?.session_number || sessionId) + '.pdf';
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(url);
    document.body.removeChild(a);
    showNotification('Generating PDF report...', 'info');
  })
  .catch(error => {
    console.error('Error generating PDF:', error);
    showNotification('Error generating PDF report', 'danger');
  });
}

// Download PDF report for a completed session (from main table)
function downloadPdfReport(sessionId) {
  // Validate session ID
  if (!sessionId || sessionId === 'undefined' || sessionId === '') {
    showNotification('Error: Invalid session ID', 'danger');
    return;
  }

  // Open PDF in new window/tab
  const apiUrl = window.location.origin + '/api/v1/cycle-counts/' + sessionId + '/pdf';

  // Create a temporary link to download the PDF
  fetch(apiUrl, {
    headers: {
      'Accept': 'application/pdf',
    }
  })
  .then(response => {
    if (!response.ok) {
      throw new Error('Failed to generate PDF report');
    }
    return response.blob();
  })
  .then(blob => {
    // Create a blob URL and download
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'cycle-count-report-' + sessionId + '.pdf';
    document.body.appendChild(a);
    a.click();
    window.URL.revokeObjectURL(url);
    document.body.removeChild(a);
    showNotification('PDF report downloaded successfully', 'success');
  })
  .catch(error => {
    console.error('Error generating PDF:', error);
    showNotification('Error generating PDF report', 'danger');
  });
}

// Download PDF report from variance modal
function downloadVariancePdfReport() {
  const sessionId = document.getElementById('varianceSessionId').value;

  // Validate session ID
  if (!sessionId || sessionId === 'undefined' || sessionId === '') {
    showNotification('Error: Session ID is missing', 'danger');
    return;
  }

  downloadPdfReport(sessionId);
}

// Cancel current session
async function cancelCurrentSession() {
  const sessionId = document.getElementById('countSessionId').value;

  // Validate session ID
  if (!sessionId || sessionId === 'undefined' || sessionId === '') {
    showNotification('Error: Session ID is missing', 'danger');
    return;
  }

  if (!confirm('Cancel this cycle count session? This action cannot be undone.')) return;

  try {
    await authenticatedFetch(`/cycle-counts/${sessionId}/cancel`, { method: 'POST' });

    showNotification('Cycle count session cancelled successfully', 'success');
    safeHideModal('countEntryModal');
    loadCycleCounts();
    loadStatistics();
  } catch (error) {
    showNotification(error.message || 'Error cancelling session', 'danger');
  }
}

// View session details
async function viewSessionDetails(sessionId) {
  try {
    const session = await authenticatedFetch(`/cycle-counts/${sessionId}`);

    document.getElementById('detailSessionNumber').textContent = session.session_number;
    document.getElementById('detailLocation').textContent = session.location || 'All Locations';
    document.getElementById('detailStatus').innerHTML = getSessionStatusBadge(session.status);
    document.getElementById('detailScheduled').textContent = formatDate(session.scheduled_date);
    document.getElementById('detailTotalItems').textContent = session.total_items;
    document.getElementById('detailCountedItems').textContent = session.counted_items;
    document.getElementById('detailVariances').textContent = session.variance_items;
    document.getElementById('detailAccuracy').textContent = session.accuracy_percentage + '%';

    if (session.notes) {
      document.getElementById('detailNotes').textContent = session.notes;
      document.getElementById('detailNotesSection').style.display = 'block';
    } else {
      document.getElementById('detailNotesSection').style.display = 'none';
    }

    safeShowModal('sessionDetailsModal');
  } catch (error) {
    console.error('Error loading session details:', error);
    showNotification('Error loading session details', 'danger');
  }
}

// Clear filters
function clearFilters() {
  document.getElementById('filterStatus').value = '';
  document.getElementById('filterDaysAgo').value = '';
  document.getElementById('filterLocation').value = '';
  document.getElementById('filterSearch').value = '';
  loadCycleCounts();
}

// Debounce search
function debounceSearch() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    loadCycleCounts();
  }, 500);
}

// Helper functions
function getSessionStatusBadge(status) {
  const badges = {
    'planned': '<span class="badge text-bg-secondary">Planned</span>',
    'in_progress': '<span class="badge text-bg-primary">In Progress</span>',
    'completed': '<span class="badge text-bg-success">Completed</span>',
    'cancelled': '<span class="badge text-bg-danger">Cancelled</span>',
  };
  return badges[status] || status;
}

function getVarianceStatusBadge(status) {
  const colors = {
    'pending': 'text-bg-secondary',
    'within_tolerance': 'text-bg-success',
    'requires_review': 'text-bg-warning',
    'approved': 'text-bg-primary',
    'rejected': 'text-bg-danger',
  };
  return colors[status] || 'text-bg-secondary';
}

function formatVarianceStatus(status) {
  const labels = {
    'pending': 'Pending',
    'within_tolerance': 'Within Tolerance',
    'requires_review': 'Requires Review',
    'approved': 'Approved',
    'rejected': 'Rejected',
  };
  return labels[status] || status;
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

// ============================================================
// GUIDED COUNT VIEW
// ============================================================
let guidedSession = null;
let guidedItems = [];    // sorted items
let guidedIndex = 0;     // current item index

function guidedLocationSortKey(item) {
  const sl = item.location?.storage_location;
  if (!sl) return null; // unlocated items sort to the end
  return {
    sortOrder: sl.sort_order ?? 0,
    path: sl.path || '',
    aisle: sl.aisle || '',
    bay: sl.bay || '',
    level: sl.level || '',
    position: sl.position || '',
    name: (sl.name || item.location?.location || '').toLowerCase(),
  };
}

function guidedSortItems(items) {
  return [...items].sort((a, b) => {
    const keyA = guidedLocationSortKey(a);
    const keyB = guidedLocationSortKey(b);

    // Unlocated items always sort after located ones
    if (!keyA && !keyB) { /* fall through to SKU tiebreak */ }
    else if (!keyA) return 1;
    else if (!keyB) return -1;
    else {
      // Physical layout order: explicit sort_order, then hierarchy path,
      // then aisle/bay/level/position, then name as a final tiebreak.
      if (keyA.sortOrder !== keyB.sortOrder) return keyA.sortOrder - keyB.sortOrder;
      if (keyA.path !== keyB.path) return keyA.path.localeCompare(keyB.path);
      if (keyA.aisle !== keyB.aisle) return String(keyA.aisle).localeCompare(String(keyB.aisle));
      if (keyA.bay !== keyB.bay) return String(keyA.bay).localeCompare(String(keyB.bay));
      if (keyA.level !== keyB.level) return String(keyA.level).localeCompare(String(keyB.level));
      if (keyA.position !== keyB.position) return String(keyA.position).localeCompare(String(keyB.position));
      if (keyA.name !== keyB.name) return keyA.name.localeCompare(keyB.name);
    }

    // Within a location: loose stock first, then box by box
    const boxA = a.box_label?.box_number || '', boxB = b.box_label?.box_number || '';
    if (boxA !== boxB) return boxA.localeCompare(boxB);

    const skuA = (a.product?.sku || '').toLowerCase();
    const skuB = (b.product?.sku || '').toLowerCase();
    return skuA.localeCompare(skuB);
  });
}

async function enterGuidedCount(sessionId) {
  try {
    const session = await authenticatedFetch(`/cycle-counts/${sessionId}`);
    if (!session || !session.id) {
      showNotification('Error loading session', 'danger');
      return;
    }
    guidedSession = session;
    guidedItems = guidedSortItems(session.items || []);
    // Start at first uncounted item
    guidedIndex = guidedItems.findIndex(guidedToCount);
    if (guidedIndex < 0) guidedIndex = 0;

    document.getElementById('guidedSessionLabel').textContent =
      `${session.session_number} · ${session.location || 'All Locations'}`;
    document.getElementById('countSessionId').value = session.id;

    hideScanPrompt();
    renderGuidedItem();
    renderGuidedList();
    updateGuidedProgress();

    document.getElementById('guidedCountView').style.display = 'block';
    // Scroll guided view to top
    document.getElementById('guidedCountView').scrollTop = 0;

    // Bind Enter key on count input to save
    const inp = document.getElementById('guidedCountInput');
    inp.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); guidedSave(); } };
  } catch (err) {
    console.error('Error starting guided count:', err);
    showNotification('Error loading session', 'danger');
  }
}

function closeGuidedCount() {
  document.getElementById('guidedCountView').style.display = 'none';
  loadCycleCounts();
  loadStatistics();
}

function renderGuidedItem() {
  if (!guidedItems.length) return;
  const item = guidedItems[guidedIndex];
  const product = item.product || {};

  // Location
  const locName = item.location?.storage_location?.name || (item.bin_gone ? 'No longer in stock' : '—');
  document.getElementById('guidedLocation').textContent = locName;

  // Box: confirm it whole, report it missing, or count what's in it (in eaches, with packs + loose as a helper)
  const box = item.box_label;
  const boxEl = document.getElementById('guidedBox');
  boxEl.style.display = box ? '' : 'none';
  boxEl.innerHTML = box ? `<i class="ti ti-package me-1"></i>${escapeHtml(box.box_number)}${box.name ? ' · ' + escapeHtml(box.name) : ''}` : '';
  document.getElementById('guidedBoxActions').style.display = box && !item.bin_gone ? '' : 'none';
  if (box) {
    const parts = guidedItems.filter(i => i.box_label?.id === box.id && !i.bin_gone);
    document.getElementById('guidedBoxNote').innerHTML =
      (box.missing_at ? '<div class="text-danger fw-semibold">Reported missing in an earlier count.</div>' : '')
      + (parts.length > 1 ? `Answers for the whole box, all ${parts.length} parts in it.` : 'Answer for the whole box, or count its contents below.');
  }
  document.getElementById('guidedCountLabel').textContent = box ? 'Contents: how many pieces?' : 'How many did you count?';
  const boxPack = box && Number(product.pack_size) > 1 ? Number(product.pack_size) : 0;
  document.getElementById('guidedPackEntry').style.display = boxPack ? '' : 'none';
  document.getElementById('guidedPacksLabel').textContent = `Full packs (${boxPack} each)`;
  document.getElementById('guidedPacks').value = '';
  document.getElementById('guidedLoose').value = '';
  document.getElementById('guidedSaveBtn').disabled = !!item.bin_gone;

  // SKU + description
  document.getElementById('guidedSku').textContent = product.sku || '-';
  document.getElementById('guidedDescription').textContent = product.description || '-';

  // Pack info
  const packSize = item.pack_size || product.pack_size || 1;
  const hasPackSize = packSize > 1;
  const unitLabel = hasPackSize ? 'packs' : (box ? 'pieces' : '');
  const unitLabelEl = document.getElementById('guidedUnitLabel');
  unitLabelEl.textContent = hasPackSize ? `${packSize} per pack` : '';
  unitLabelEl.style.display = hasPackSize ? '' : 'none';
  document.getElementById('guidedSystemQty').textContent = item.system_quantity + (unitLabel ? ' ' + unitLabel : '');
  document.getElementById('guidedPackInfo').textContent = hasPackSize ? `(${item.system_quantity * packSize} ea total)` : '';
  const countUnitEl = document.getElementById('guidedCountUnit');
  countUnitEl.textContent = unitLabel;
  countUnitEl.style.display = unitLabel ? '' : 'none';

  // Photo
  const photoWrap = document.getElementById('guidedPhotoWrap');
  if (product.photo_url) {
    photoWrap.innerHTML = `<img src="${escapeHtml(product.photo_url)}" alt="Product" style="max-height:170px; max-width:100%; object-fit:contain; border-radius: var(--tblr-border-radius); display:block;">`;
  } else {
    photoWrap.innerHTML = `<div class="text-muted text-center"><i class="ti ti-photo" style="font-size:3.5rem; opacity:.2;"></i><div class="small mt-2" style="font-size:0.78rem;">No photo</div></div>`;
  }

  // Count input
  const countInput = document.getElementById('guidedCountInput');
  countInput.value = item.counted_quantity !== null ? item.counted_quantity : '';
  document.getElementById('guidedNotes').value = item.count_notes || '';

  // Status badge
  const statusEl = document.getElementById('guidedStatusBadge');
  if (item.counted_quantity !== null) {
    statusEl.innerHTML = `<span class="badge ${getVarianceStatusBadge(item.variance_status)}">${formatVarianceStatus(item.variance_status)}</span>${boxResultHtml(item, false)}`;
  } else if (item.bin_gone) {
    statusEl.innerHTML = '<span class="badge text-bg-secondary">No longer in stock: nothing to count</span>';
  } else {
    statusEl.innerHTML = `<span class="badge text-bg-secondary">Not counted</span>`;
  }

  // Nav buttons
  document.getElementById('guidedPrevBtn').disabled = guidedIndex === 0;
  document.getElementById('guidedNextBtn').disabled = guidedIndex === guidedItems.length - 1;
}

function renderGuidedList() {
  const list = document.getElementById('guidedItemList');
  list.innerHTML = guidedItems.map((item, idx) => {
    const product = item.product || {};
    const isCurrent = idx === guidedIndex;
    const isCounted = !guidedToCount(item);
    return `
      <button type="button" class="list-group-item list-group-item-action py-2 px-3 ${isCurrent ? 'active' : ''}"
              onclick="guidedJumpTo(${idx})" style="${isCurrent ? 'background:var(--tblr-purple); border-color:var(--tblr-purple);' : ''}">
        <div class="d-flex align-items-center gap-2">
          <i class="ti ${isCounted ? 'ti-circle-check text-success' : 'ti-circle'}" style="${isCurrent ? 'color:#fff' : ''}"></i>
          <div class="flex-grow-1 text-start">
            <div class="small fw-bold">${escapeHtml(product.sku || '-')}</div>
            <div class="small opacity-75">${escapeHtml(countPlaceText(item))}</div>
          </div>
          ${item.box_result === 'missing' ? '<span class="badge text-bg-danger">Missing</span>' : isCounted ? `<span class="badge text-bg-success">${item.counted_quantity ?? '—'}</span>` : ''}
        </div>
      </button>
    `;
  }).join('');
}

function updateGuidedProgress() {
  const total = guidedItems.length;
  const counted = guidedItems.filter(i => !guidedToCount(i)).length;
  const pct = total > 0 ? Math.round((counted / total) * 100) : 0;
  document.getElementById('guidedProgressText').textContent = `Item ${guidedIndex + 1} of ${total}`;
  document.getElementById('guidedProgressPct').textContent = `${counted} counted (${pct}%)`;
  document.getElementById('guidedProgressBar').style.width = pct + '%';
  document.getElementById('guidedCountedBadge').textContent = `${counted} counted`;
}

// A line still to count (one whose stock has since been removed has nothing to count)
function guidedToCount(item) {
  return item.counted_quantity === null && !item.bin_gone;
}

function guidedPackTotal() {
  const item = guidedItems[guidedIndex];
  const packs = document.getElementById('guidedPacks').value, loose = document.getElementById('guidedLoose').value;
  document.getElementById('guidedCountInput').value = packs === '' && loose === '' ? ''
    : (parseInt(packs) || 0) * Number(item.product.pack_size) + (parseInt(loose) || 0);
}

// Put lines back from the server; lines new to the session are sorted in without losing the current one
function mergeGuidedItems(items) {
  const currentId = guidedItems[guidedIndex]?.id;
  items.forEach(item => {
    const i = guidedItems.findIndex(x => x.id === item.id);
    if (i >= 0) guidedItems[i] = item; else guidedItems.push(item);
  });
  guidedItems = guidedSortItems(guidedItems);
  guidedIndex = Math.max(0, guidedItems.findIndex(x => x.id === currentId));
}

function guidedAdvance() {
  let next = guidedItems.findIndex((x, i) => i > guidedIndex && guidedToCount(x));
  if (next < 0) next = guidedItems.findIndex(guidedToCount);
  if (next >= 0) guidedIndex = next;
  else showNotification('All items counted! Review and approve variances before completing.', 'success');
  renderGuidedItem();
  renderGuidedList();
  updateGuidedProgress();
}

async function guidedBoxResult(result) {
  const box = guidedItems[guidedIndex].box_label;
  try {
    const res = await postBoxResult(guidedSession.id, box.id, result, document.getElementById('guidedNotes').value);
    if (!res) return;
    mergeGuidedItems(res.items);
    showNotification(res.message, 'success');
    guidedAdvance();
    document.getElementById('guidedCountView').scrollTop = 0;
  } catch (e) {
    showNotification(e.message || 'Error recording the box', 'danger');
  }
}

// ── Scanning box labels ──────────────────────────────────────────
function scanBoxLabel() {
  hideScanPrompt();
  openQrScanner({
    title: 'Scan box label',
    hint: 'Point the camera at the QR code on the box label.',
    placeholder: 'Or enter the box number, e.g. BOX-00019',
    onCode: async code => {
      const found = await authenticatedFetch(`/cycle-counts/${guidedSession.id}/scan-box?code=${encodeURIComponent(code)}`);
      const { box } = found;
      if (!box.has_parts && !found.items.length) return `${box.box_number} lists no inventory parts, so there is nothing to count.`;
      showScannedBox(found);
      return true;
    },
  });
}

function hideScanPrompt() {
  document.getElementById('guidedScanPrompt').style.display = 'none';
}

// A box in this count and at the location being counted opens straight away; otherwise ask where it is
function showScannedBox({ box, items }) {
  const here = guidedItems[guidedIndex]?.location?.storage_location || null;
  const atHere = here && Number(box.storage_location_id) === Number(here.id);
  const live = items.filter(i => !i.bin_gone);
  mergeGuidedItems(items);
  if (live.length && (atHere || !here)) { openGuidedBox(box.id); return; }

  const actions = [];
  let text;
  if (atHere) {
    text = `${box.box_number} is kept here but isn't in this count.`;
    actions.push(['Add it to this count', 'btn-primary', () => placeScannedBox(box, here.id)]);
  } else {
    text = box.storage_location_id ? `${box.box_number} should be at ${box.location_name}${here ? `, and you're counting ${here.name}` : ''}. Where is it?`
      : `${box.box_number} has no storage location, so its parts aren't in stock.${here ? ` Storing it at ${here.name} adds them.` : ' Give it one on its page first.'}`;
    if (here && (canEdit('inventory') || hasPermission('box_labels.manage'))) {
      actions.push([box.storage_location_id ? `It's at ${here.name}: move it` : `Store it at ${here.name}`, 'btn-primary', () => placeScannedBox(box, here.id)]);
    } else if (here) {
      text += ' You don\'t have permission to move boxes, so tell someone who can edit box labels.';
    }
    if (box.storage_location_id) {
      actions.push([`It's at ${box.location_name}: count it there`, 'btn-outline-primary',
        () => live.length ? openGuidedBox(box.id) : placeScannedBox(box, box.storage_location_id)]);
    }
  }
  actions.push(['Never mind', 'btn-outline-secondary', hideScanPrompt]);

  document.getElementById('guidedScanText').textContent = text;
  const wrap = document.getElementById('guidedScanActions');
  wrap.replaceChildren(...actions.map(([label, cls, run]) => {
    const b = document.createElement('button');
    b.className = `btn ${cls}`;
    b.style.minHeight = '48px';
    b.textContent = label;
    b.onclick = run;
    return b;
  }));
  document.getElementById('guidedScanPrompt').style.display = '';
  document.getElementById('guidedCountView').scrollTop = 0;
}

function openGuidedBox(boxId) {
  hideScanPrompt();
  const inBox = x => x.box_label?.id === boxId && !x.bin_gone;
  let i = guidedItems.findIndex(x => inBox(x) && guidedToCount(x));
  if (i < 0) i = guidedItems.findIndex(inBox);
  if (i >= 0) guidedIndex = i;
  renderGuidedItem();
  renderGuidedList();
  updateGuidedProgress();
  document.getElementById('guidedCountView').scrollTop = 0;
}

async function placeScannedBox(box, locationId) {
  try {
    const res = await authenticatedFetch(`/cycle-counts/${guidedSession.id}/boxes/${box.id}/place`, { method: 'POST', body: JSON.stringify({ storage_location_id: locationId }) });
    mergeGuidedItems(res.items);
    showNotification(res.message, 'success');
    openGuidedBox(box.id);
  } catch (e) {
    showNotification(e.message || 'Error moving the box', 'danger');
  }
}

// ── Missing boxes ────────────────────────────────────────────────
async function loadMissingBoxes() {
  const card = document.getElementById('missingBoxes');
  if (!hasPermission('inventory.view')) return;
  try {
    const rows = (await authenticatedFetch('/box-labels?missing=1&per_page=200')).data;
    card.classList.toggle('d-none', !rows.length);
    const canMove = canEdit('inventory') || hasPermission('box_labels.manage');
    document.getElementById('missingBoxRows').innerHTML = rows.map(b => `<tr>
      <td><a href="/box-labels/${b.id}"><strong>${escapeHtml(b.box_number)}</strong></a>${b.name ? `<div class="text-muted small">${escapeHtml(b.name)}</div>` : ''}</td>
      <td>${escapeHtml(b.storage_location?.name || '—')}</td>
      <td>${escapeHtml(new Date(b.missing_at).toLocaleDateString())}</td>
      <td>${escapeHtml(b.missing_session || '—')}</td>
      <td><div class="btn-list flex-nowrap">
        ${canMove ? `<button class="btn btn-sm btn-success" onclick="resolveMissingBox(${b.id}, 'found')">Found, where it should be</button>
        <a class="btn btn-sm" href="/box-labels/${b.id}" title="Edit the box and change where it's stored">Found elsewhere</a>` : ''}
        ${hasPermission('cycle-count.approve') ? `<button class="btn btn-sm btn-outline-danger" onclick="resolveMissingBox(${b.id}, 'write-off')">Write off</button>` : ''}
      </div></td></tr>`).join('');
  } catch (e) {
    console.error('Error loading missing boxes:', e);
  }
}

async function resolveMissingBox(id, how) {
  if (how === 'write-off' && !confirm('Write this box off? Its parts come out of inventory. If it turns up later, storing it at a location puts them back.')) return;
  try {
    await authenticatedFetch(`/box-labels/${id}/${how}`, { method: 'POST', body: JSON.stringify({}) });
    showNotification(how === 'found' ? 'Box marked found.' : 'Box written off.', 'success');
    loadMissingBoxes();
  } catch (e) {
    showNotification(e.message || 'Could not update the box.', 'danger');
  }
}

function guidedNavigate(delta) {
  const newIdx = guidedIndex + delta;
  if (newIdx < 0 || newIdx >= guidedItems.length) return;
  guidedIndex = newIdx;
  renderGuidedItem();
  renderGuidedList();
  updateGuidedProgress();
  // Auto-focus count input
  setTimeout(() => { document.getElementById('guidedCountInput').focus(); }, 100);
}

function guidedJumpTo(idx) {
  guidedIndex = idx;
  renderGuidedItem();
  renderGuidedList();
  updateGuidedProgress();
  // Close list panel on small screens
  document.getElementById('guidedListBody').style.display = 'none';
  setTimeout(() => { document.getElementById('guidedCountInput').focus(); }, 100);
}

function guidedSkip() {
  // Move to next uncounted item, or next item if none
  let nextIdx = -1;
  for (let i = guidedIndex + 1; i < guidedItems.length; i++) {
    if (guidedToCount(guidedItems[i])) { nextIdx = i; break; }
  }
  if (nextIdx < 0) {
    // try from beginning
    for (let i = 0; i < guidedIndex; i++) {
      if (guidedToCount(guidedItems[i])) { nextIdx = i; break; }
    }
  }
  if (nextIdx >= 0) {
    guidedIndex = nextIdx;
    renderGuidedItem();
    renderGuidedList();
    updateGuidedProgress();
  } else {
    showNotification('All items have been counted!', 'success');
  }
  setTimeout(() => { document.getElementById('guidedCountInput').focus(); }, 100);
}

async function guidedSave() {
  const countInput = document.getElementById('guidedCountInput');
  const notesInput = document.getElementById('guidedNotes');
  const countVal = countInput.value.trim();

  if (countVal === '' || isNaN(parseInt(countVal))) {
    showNotification('Please enter a count before saving', 'warning');
    countInput.focus();
    return;
  }

  const item = guidedItems[guidedIndex];
  const sessionId = guidedSession.id;

  try {
    const response = await authenticatedFetch(`/cycle-counts/${sessionId}/record-count`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        item_id: item.id,
        counted_quantity: parseInt(countVal),
        notes: notesInput.value || null,
      }),
    });

    mergeGuidedItems([response.item]);
    guidedAdvance();
    setTimeout(() => { document.getElementById('guidedCountInput').focus(); }, 100);
  } catch (err) {
    console.error('Error saving count:', err);
    showNotification(err.message || 'Error saving count', 'danger');
  }
}

function toggleGuidedList() {
  const body = document.getElementById('guidedListBody');
  const chevron = document.getElementById('guidedListChevron');
  const isOpen = body.style.display !== 'none';
  body.style.display = isOpen ? 'none' : 'block';
  if (chevron) chevron.style.transform = isOpen ? '' : 'rotate(180deg)';
}

async function showVarianceReviewFromGuided() {
  const sessionId = guidedSession?.id;
  if (!sessionId) return;
  document.getElementById('countSessionId').value = sessionId;
  document.getElementById('guidedCountView').style.display = 'none';
  document.body.style.overflow = '';
  await viewVarianceReport(sessionId);
}

async function completeSessionFromGuided() {
  const sessionId = guidedSession?.id;
  if (!sessionId) return;
  document.getElementById('countSessionId').value = sessionId;
  currentSession = guidedSession;
  currentSession.items = guidedItems;
  await completeSession();
  if (document.getElementById('guidedCountView').style.display !== 'none') {
    closeGuidedCount();
  }
}
</script>
</div>
@endsection
