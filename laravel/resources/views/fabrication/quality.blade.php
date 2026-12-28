@extends('layouts.app')

@section('title', 'Quality')

@section('content')
    <style>
      .qr-sortable { cursor: pointer; user-select: none; white-space: nowrap; }
      .qr-sortable:hover { color: var(--tblr-primary); }
      #qr-table-wrap { max-height: 60vh; overflow-y: auto; }
      #qr-table-wrap thead th { position: sticky; top: 0; z-index: 2; background: var(--tblr-bg-surface, #fff); }
      #qr-table-wrap table > :not(caption) > * > * { padding-top: 0.5rem; padding-bottom: 0.5rem; }
    </style>
    <div class="page-wrapper">
      <div class="page-header d-print-none">
        <div class="container-xl">
          <div class="row g-2 align-items-center">
            <div class="col">
              <div class="page-pretitle">Fabrication</div>
              <h1 class="page-title">Quality</h1>
              <p class="text-muted">Quality-issue reports matched to work order elevations, door / frame inspection sign-offs, and fabrication QC and first article inspections</p>
            </div>
            <div class="col-auto ms-auto d-print-none">
              <div class="btn-list">
                <button class="btn btn-primary" id="qr-upload-btn" data-permission="quality.create">
                  <i class="ti ti-upload me-1"></i>Upload PDF
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <main id="content" class="page-body">
        <div class="container-xl">
          <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item"><button class="nav-link active" id="qr-tab-btn-reports" data-bs-toggle="tab" data-bs-target="#qr-tab-reports" type="button" role="tab">Quality Reports</button></li>
            <li class="nav-item"><button class="nav-link" id="qr-tab-btn-doors" data-bs-toggle="tab" data-bs-target="#qr-tab-doors" type="button" role="tab" onclick="diActivate()">Door Inspections</button></li>
            <li class="nav-item" data-permission="quality.inspections.view"><button class="nav-link" id="qr-tab-btn-inspections" data-bs-toggle="tab" data-bs-target="#qr-tab-inspections" type="button" role="tab" onclick="qiActivate()">Inspections <span class="badge bg-red text-white ms-1" id="qi-due-badge" style="display:none"></span></button></li>
          </ul>
          <div class="tab-content">
          <div class="tab-pane active show" id="qr-tab-reports" role="tabpanel">
          <div class="d-flex justify-content-end gap-2 mb-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="qrOpenReportSettings()">
              <i class="ti ti-settings me-1"></i>Report Settings
            </button>
            <button class="btn btn-outline-secondary btn-sm" id="qr-analytics-pdf-btn" onclick="qrExportAnalyticsPdf()">
              <i class="ti ti-file-type-pdf me-1"></i>Save charts as PDF
            </button>
          </div>
          <div class="row row-deck row-cards mb-3">
            <div class="col-12 col-xl-4">
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Incident rate by month</h3>
                  <button class="btn btn-icon btn-sm ms-auto" title="Export as image" onclick="qrDownloadChartImage('qr-chart-incident-rate', 'incident-rate-by-month')">
                    <i class="ti ti-download"></i>
                  </button>
                  <button class="btn btn-icon btn-sm" title="View full size" onclick="qrExpandChart('qr-chart-incident-rate', 'Incident rate by month')">
                    <i class="ti ti-arrows-maximize"></i>
                  </button>
                </div>
                <div class="card-body" style="height: 300px;">
                  <canvas id="qr-chart-incident-rate"></canvas>
                </div>
              </div>
            </div>
            <div class="col-12 col-xl-4">
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Problem types (rolling 13 weeks)</h3>
                  <button class="btn btn-icon btn-sm ms-auto" title="Export as image" onclick="qrDownloadChartImage('qr-chart-problem-types', 'problem-types-13-week')">
                    <i class="ti ti-download"></i>
                  </button>
                  <button class="btn btn-icon btn-sm" title="View full size" onclick="qrExpandChart('qr-chart-problem-types', 'Problem types (rolling 13 weeks)')">
                    <i class="ti ti-arrows-maximize"></i>
                  </button>
                </div>
                <div class="card-body" style="height: 300px;">
                  <canvas id="qr-chart-problem-types"></canvas>
                </div>
              </div>
            </div>
            <div class="col-12 col-xl-4">
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Weekly cases (13-week trend)</h3>
                  <button class="btn btn-icon btn-sm ms-auto" title="Export as image" onclick="qrDownloadChartImage('qr-chart-weekly-trend', 'weekly-cases-13-week-trend')">
                    <i class="ti ti-download"></i>
                  </button>
                  <button class="btn btn-icon btn-sm" title="View full size" onclick="qrExpandChart('qr-chart-weekly-trend', 'Weekly cases (13-week trend)')">
                    <i class="ti ti-arrows-maximize"></i>
                  </button>
                </div>
                <div class="card-body" style="height: 300px;">
                  <canvas id="qr-chart-weekly-trend"></canvas>
                </div>
              </div>
            </div>
          </div>

          <div class="row">
            <div class="col-12">
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Reports</h3>
                  <div class="ms-auto d-flex gap-2">
                    <select class="form-select form-select-sm" id="qr-status-filter" style="width: auto;">
                      <option value="" selected>All statuses</option>
                      <option value="pending_review">Pending verification</option>
                      <option value="verified">Verified</option>
                      <option value="reviewed">Reviewed</option>
                      <option value="rejected">Rejected</option>
                    </select>
                    <button class="btn btn-outline-secondary btn-sm" onclick="qrExportReports('csv')">
                      <i class="ti ti-file-spreadsheet me-1"></i>CSV
                    </button>
                    <button class="btn btn-outline-secondary btn-sm" onclick="qrExportReports('pdf')">
                      <i class="ti ti-file-type-pdf me-1"></i>PDF
                    </button>
                  </div>
                </div>
                <div class="card-body">
                  <div class="loading" id="qr-loading">
                    <div class="spinner-border" role="status"></div>
                    <div>Loading quality reports...</div>
                  </div>

                  <div class="table-responsive" id="qr-table-wrap" style="display:none;">
                    <table class="table table-vcenter card-table table-striped">
                      <thead>
                        <tr>
                          <th class="qr-sortable" onclick="qrSortBy('created_at')">Uploaded <i class="ti qr-sort-icon" id="qr-sort-icon-created_at"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('work_order_label')">Work Order <i class="ti qr-sort-icon" id="qr-sort-icon-work_order_label"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('elevation_tag')">Elevation <i class="ti qr-sort-icon" id="qr-sort-icon-elevation_tag"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('report_date')">Issue Date <i class="ti qr-sort-icon" id="qr-sort-icon-report_date"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('inspector_name')">Reported By <i class="ti qr-sort-icon" id="qr-sort-icon-inspector_name"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('problem_type')">Problem Type <i class="ti qr-sort-icon" id="qr-sort-icon-problem_type"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('replacement_needed')">Replacement? <i class="ti qr-sort-icon" id="qr-sort-icon-replacement_needed"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('match_confidence')">Match <i class="ti qr-sort-icon" id="qr-sort-icon-match_confidence"></i></th>
                          <th class="qr-sortable" onclick="qrSortBy('status')">Status <i class="ti qr-sort-icon" id="qr-sort-icon-status"></i></th>
                          <th></th>
                        </tr>
                      </thead>
                      <tbody id="qr-table-body"></tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>
          </div>{{-- /#qr-tab-reports --}}

          <div class="tab-pane" id="qr-tab-doors" role="tabpanel">
            <div class="card mb-3">
              <div class="card-body">
                <div class="row g-2 align-items-end">
                  <div class="col-md-3">
                    <label class="form-label">Job</label>
                    <select class="form-select" id="di-job" onchange="diJobChanged()"><option value="">Recent activity (all jobs)</option></select>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Work order</label>
                    <select class="form-select" id="di-wo" onchange="diLoad()"><option value="">All work orders</option></select>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select class="form-select" id="di-status" onchange="diLoad()">
                      <option value="">Any</option>
                      <option value="outstanding">Not signed off</option>
                      <option value="in_progress">In progress</option>
                      <option value="signed_off">Signed off</option>
                      <option value="corrected">Failed &amp; corrected</option>
                      <option value="failed">Failing now</option>
                      <option value="unverified">Signed off, no supervisor check</option>
                      <option value="issue">Supervisor issue</option>
                    </select>
                  </div>
                  <div class="col-md-2">
                    <label class="form-label">Search</label>
                    <input type="search" class="form-control" id="di-search" placeholder="Tag or job" oninput="diSearchChanged()">
                  </div>
                  <div class="col-md-2 d-flex gap-2 justify-content-end">
                    <button class="btn btn-outline-secondary" onclick="diExportCsv()" title="Export the list as CSV"><i class="ti ti-file-spreadsheet"></i></button>
                    <button class="btn btn-primary" id="di-report-btn" onclick="diScopeReport()" disabled title="Choose a job or work order"><i class="ti ti-file-type-pdf me-1"></i>Report</button>
                  </div>
                </div>
              </div>
            </div>

            <div class="row row-cards mb-3" id="di-totals"></div>

            <div class="card">
              <div class="table-responsive">
                <table class="table table-vcenter card-table">
                  <thead>
                    <tr>
                      <th>Work Order</th>
                      <th>Tag</th>
                      <th>Type</th>
                      <th>Status</th>
                      <th>Points</th>
                      <th>Signed Off</th>
                      <th>Supervisor Check</th>
                      <th class="w-1"></th>
                    </tr>
                  </thead>
                  <tbody id="di-body"><tr><td colspan="8" class="text-muted text-center py-4">Loading…</td></tr></tbody>
                </table>
              </div>
              <div class="card-footer text-muted small" id="di-foot" style="display:none"></div>
            </div>
          </div>{{-- /#qr-tab-doors --}}

          <div class="tab-pane" id="qr-tab-inspections" role="tabpanel">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
              <div class="btn-group" role="group" id="qi-views">
                <button class="btn btn-outline-primary active" data-view="due" onclick="qiView('due')"><i class="ti ti-list-check me-1"></i>Due</button>
                <button class="btn btn-outline-primary" data-view="log" onclick="qiView('log')"><i class="ti ti-history me-1"></i>Log</button>
                <button class="btn btn-outline-primary" data-view="compliance" onclick="qiView('compliance')"><i class="ti ti-report-analytics me-1"></i>Compliance</button>
                <button class="btn btn-outline-primary" data-view="sheets" onclick="qiView('sheets')"><i class="ti ti-clipboard-list me-1"></i>Check sheets</button>
              </div>
              <div class="ms-auto btn-list">
                <button class="btn btn-outline-secondary" onclick="qiBlank('fai')"><i class="ti ti-printer me-1"></i>Blank FAI sheet</button>
                <button class="btn btn-outline-secondary" onclick="qiBlank('elevation')"><i class="ti ti-printer me-1"></i>Blank QC sheet</button>
              </div>
            </div>

            {{-- Due --}}
            <div id="qi-view-due">
              <div class="alert alert-warning" id="qi-not-enforced" style="display:none">The QC shipping hold is switched off (QC_ENFORCE_SHIPPING=false): picked elevations can ship without an inspection.</div>
              <div class="card mb-3" id="qi-holds-card" style="display:none">
                <div class="card-header"><h3 class="card-title"><i class="ti ti-truck-off text-danger me-1"></i>Shipments held for QC</h3></div>
                <div class="table-responsive"><table class="table table-vcenter card-table">
                  <thead><tr><th>Shipment</th><th>Ship date</th><th>Waiting on</th><th class="w-1"></th></tr></thead>
                  <tbody id="qi-holds-body"></tbody>
                </table></div>
              </div>
              <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Finished elevations to QC inspect</h3>
                  <div class="card-subtitle ms-2 text-muted">Picked at work order upload; shown once marked complete. A picked elevation cannot ship until it passes.</div></div>
                <div class="table-responsive"><table class="table table-vcenter card-table">
                  <thead><tr><th>Elevation</th><th>Type</th><th>Work order</th><th>Completed</th><th>Ships</th><th>Status</th><th class="w-1"></th></tr></thead>
                  <tbody id="qi-due-body"><tr><td colspan="7" class="text-muted text-center py-3">Loading…</td></tr></tbody>
                </table></div>
              </div>
              <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">First article inspections due</h3>
                  <div class="card-subtitle ms-2 text-muted">A CNC program's first run on each job. Opened when the programmer records the program on a line.</div></div>
                <div class="table-responsive"><table class="table table-vcenter card-table">
                  <thead><tr><th>Program</th><th>Machine</th><th>Job</th><th>First line</th><th>Opened</th><th>Status</th><th class="w-1"></th></tr></thead>
                  <tbody id="qi-fai-body"></tbody>
                </table></div>
              </div>
              <div class="card mb-3" id="qi-upcoming-card" style="display:none">
                <div class="card-header"><h3 class="card-title"><i class="ti ti-eye-off me-1"></i>Picked, not complete yet <span class="badge bg-secondary-lt ms-1">Admins only</span></h3>
                  <div class="card-subtitle ms-2 text-muted">Nobody else sees these until the elevation is marked complete.</div></div>
                <div class="table-responsive"><table class="table table-vcenter card-table">
                  <thead><tr><th>Elevation</th><th>Type</th><th>Work order</th><th>Ships</th><th>Rate</th></tr></thead>
                  <tbody id="qi-upcoming-body"></tbody>
                </table></div>
              </div>
            </div>

            {{-- Log --}}
            <div id="qi-view-log" style="display:none">
              <div class="card mb-3"><div class="card-body"><div class="row g-2 align-items-end">
                <div class="col-md-2"><label class="form-label">Kind</label><select class="form-select" id="qi-f-kind" onchange="qiLoadLog(1)"><option value="">All</option><option value="elevation">QC</option><option value="fai">First article</option></select></div>
                <div class="col-md-2"><label class="form-label">Result</label><select class="form-select" id="qi-f-result" onchange="qiLoadLog(1)"><option value="">All</option><option value="pass">Pass</option><option value="fail">Fail</option></select></div>
                <div class="col-md-2"><label class="form-label">From</label><input type="date" class="form-control" id="qi-f-from" onchange="qiLoadLog(1)"></div>
                <div class="col-md-2"><label class="form-label">To</label><input type="date" class="form-control" id="qi-f-to" onchange="qiLoadLog(1)"></div>
                <div class="col-md-2"><label class="form-check"><input type="checkbox" class="form-check-input" id="qi-f-self" onchange="qiLoadLog(1)"><span class="form-check-label">Self-inspected only</span></label></div>
                <div class="col-md-2 text-end"><button class="btn btn-outline-primary" onclick="qiCsv()"><i class="ti ti-file-spreadsheet me-1"></i>CSV</button></div>
              </div></div></div>
              <div class="card">
                <div class="table-responsive"><table class="table table-vcenter card-table table-hover">
                  <thead><tr><th>When</th><th>Kind</th><th>What</th><th>Inspector</th><th>Result</th><th></th></tr></thead>
                  <tbody id="qi-log-body"></tbody>
                </table></div>
                <div class="card-footer d-flex align-items-center"><span class="text-muted" id="qi-log-count"></span><div class="ms-auto btn-list" id="qi-log-pages"></div></div>
              </div>
            </div>

            {{-- Compliance --}}
            <div id="qi-view-compliance" style="display:none">
              <div class="card mb-3"><div class="card-body"><div class="row g-2 align-items-end">
                <div class="col-md-3"><label class="form-label">From</label><input type="date" class="form-control" id="qi-c-from"></div>
                <div class="col-md-3"><label class="form-label">To</label><input type="date" class="form-control" id="qi-c-to"></div>
                <div class="col-md-6 btn-list justify-content-end">
                  <button class="btn btn-primary" onclick="qiLoadCompliance()"><i class="ti ti-refresh me-1"></i>Run</button>
                  <button class="btn btn-outline-primary" onclick="qiAuditPdf()"><i class="ti ti-file-type-pdf me-1"></i>Audit PDF</button>
                  <button class="btn btn-outline-primary" onclick="qiCsv(true)"><i class="ti ti-file-spreadsheet me-1"></i>Log CSV</button>
                </div>
              </div></div></div>
              <div id="qi-compliance-body"></div>
            </div>

            {{-- Check sheets --}}
            <div id="qi-view-sheets" style="display:none">
              <div class="card">
                <div class="card-header">
                  <select class="form-select w-auto" id="qi-s-kind" onchange="qiRenderSheets()"><option value="elevation">QC (finished elevation)</option><option value="fai">First article</option></select>
                  <div class="card-subtitle ms-3 text-muted">Door / frame lines with a configured packet are checked against the packet's own inspection points.</div>
                  <button class="btn btn-primary ms-auto" data-permission="quality.inspections.configure" onclick="qiEditCriterion(null)"><i class="ti ti-plus me-1"></i>Add line</button>
                </div>
                <div class="table-responsive"><table class="table table-vcenter card-table">
                  <thead><tr><th>Section</th><th>Check</th><th>Input</th><th>Tolerance</th><th>Types</th><th>Flags</th><th class="w-1"></th></tr></thead>
                  <tbody id="qi-sheets-body"></tbody>
                </table></div>
              </div>
            </div>
          </div>{{-- /#qr-tab-inspections --}}
          </div>{{-- /.tab-content --}}
        </div>
      </main>

    <!-- Door inspection detail -->
    <div class="modal" id="di-modal" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <div>
              <h5 class="modal-title" id="di-m-title"></h5>
              <div class="text-muted small" id="di-m-sub"></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body" id="di-m-body"></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary me-auto" id="di-m-pdf"><i class="ti ti-file-type-pdf me-1"></i>Door report</button>
            <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>
    </div>

    <!-- Upload modal -->
    <div class="modal" id="qr-upload-modal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Upload quality report</h5>
            <button type="button" class="btn-close" onclick="qrHideModal('qr-upload-modal')"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label">PDF file</label>
              <input type="file" class="form-control" id="qr-upload-file" accept="application/pdf">
            </div>
            <div class="mb-3">
              <label class="form-label">Elevation (optional — leave blank to auto-match after upload)</label>
              <select class="form-select" id="qr-upload-elevation" data-sort>
                <option value="">Not sure yet</option>
              </select>
              <div class="form-text">If left blank, or if no confident match is found, the report is flagged Pre-Forge for manual job/elevation entry on review.</div>
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn" onclick="qrHideModal('qr-upload-modal')">Cancel</button>
            <button class="btn btn-primary" id="qr-upload-submit" onclick="qrUploadFile()">
              <i class="ti ti-upload me-1"></i>Upload
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Report settings modal -->
    <div class="modal" id="qr-settings-modal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Report settings</h5>
            <button type="button" class="btn-close" onclick="qrHideModal('qr-settings-modal')"></button>
          </div>
          <div class="modal-body">
            <label class="form-label">Incident rate by month — date basis</label>
            <select class="form-select" id="qr-settings-incident-basis">
              <option value="report_date">Date Reported</option>
              <option value="completed_date">Date Completed</option>
            </select>
            <div class="form-text mt-1">
              Which date drives the incident-rate line: when the issue was reported, or when the underlying job/elevation was completed.
              The two 13-week charts always use date reported.
            </div>

            <div class="form-check form-switch mt-3">
              <input class="form-check-input" type="checkbox" id="qr-settings-show-projection">
              <label class="form-check-label" for="qr-settings-show-projection">Show month-to-date projection on incident rate chart</label>
            </div>
            <div class="form-text mt-1">
              A dashed run-rate estimate for the current, still-in-progress month. Off by default — early-month projections
              can swing wildly on a handful of cases.
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn" onclick="qrHideModal('qr-settings-modal')">Cancel</button>
            <button class="btn btn-primary" id="qr-settings-save-btn" onclick="qrSaveReportSettings()">Save</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Full-size chart modal -->
    <div class="modal" id="qr-chart-modal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="qr-chart-modal-title">Chart</h5>
            <button type="button" class="btn-close" onclick="qrHideModal('qr-chart-modal')"></button>
          </div>
          <div class="modal-body" style="height: 70vh;">
            <canvas id="qr-chart-modal-canvas"></canvas>
          </div>
        </div>
      </div>
    </div>

    <!-- In-app PDF viewer -->
    <div class="modal" id="qr-pdf-modal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="qr-pdf-modal-title">Report PDF</h5>
            <button type="button" class="btn-close" onclick="qrHideModal('qr-pdf-modal')"></button>
          </div>
          <div class="modal-body p-0" style="height: 80vh;">
            <iframe id="qr-pdf-modal-frame" src="" style="width:100%; height:100%; border:0;"></iframe>
          </div>
        </div>
      </div>
    </div>

    <!-- Detail / edit modal -->
    <div class="modal" id="qr-detail-modal" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Quality report</h5>
            <button type="button" class="btn-close" onclick="qrHideModal('qr-detail-modal')"></button>
          </div>
          <div class="modal-body">
            <div class="row">
              <!-- Form -->
              <div class="col-lg-6">
                <div class="row">
                  <div class="col-md-6 mb-3" id="qr-d-job-select-wrap">
                    <label class="form-label">Job</label>
                    <select class="form-select" id="qr-d-job" onchange="qrOnJobChange()" data-sort></select>
                    <div class="form-text mt-1" id="qr-d-job-source"></div>
                  </div>
                  <div class="col-md-6 mb-3" id="qr-d-job-text-wrap" style="display:none;">
                    <label class="form-label">Job name</label>
                    <input type="text" class="form-control" id="qr-d-job-text-guess" placeholder="Job name (parsed from the PDF)">
                    <div class="form-text mt-1">Pre-Forge — no tracked job. Pre-filled from the PDF; edit as needed.</div>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label">Date issue discovered</label>
                    <input type="date" class="form-control" id="qr-d-report-date">
                  </div>
                  <div class="col-md-6 mb-3" id="qr-d-elevation-select-wrap">
                    <label class="form-label">Elevation</label>
                    <select class="form-select" id="qr-d-elevation" onchange="qrToggleDetailPreForgeFields()" data-sort></select>
                  </div>
                  <div class="col-md-6 mb-3" id="qr-d-elevation-text-wrap" style="display:none;">
                    <label class="form-label">Elevation</label>
                    <input type="text" class="form-control" id="qr-d-elevation-text-guess" placeholder="Elevation (parsed from the PDF)">
                    <div class="form-text mt-1">Pre-filled from the PDF; edit as needed.</div>
                  </div>
                  <div class="col-md-6 mb-3" id="qr-d-preforge-date-wrap" style="display:none;">
                    <label class="form-label">Completed date</label>
                    <input type="date" class="form-control" id="qr-d-preforge-date">
                    <div class="form-text mt-1">Drives the incident-rate trend in place of a tracked elevation's completion date.</div>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label">Reported by</label>
                    <input type="text" class="form-control" id="qr-d-inspector">
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label">Date Reported</label>
                    <input type="text" class="form-control" id="qr-d-completed-at" disabled>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label">Problem type</label>
                    <select class="form-select" id="qr-d-problem-type"></select>
                    <div class="form-hint">Missing Hardware is door hardware (hinges, locks, closers, pivots). Missing screws, bolts, shear clips, brackets or setting blocks are Missing Accessories. For "Other", say what it was in the description.</div>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label">Replacement needed?</label>
                    <select class="form-select" id="qr-d-replacement">
                      <option value="">Unknown</option>
                      <option value="1">Yes</option>
                      <option value="0">No</option>
                    </select>
                  </div>
                  <div class="col-md-6 mb-3" style="display:none;">
                    <label class="form-label">Match confidence</label>
                    <input type="text" class="form-control" id="qr-d-confidence" disabled>
                  </div>
                  <div class="col-12 mb-3">
                    <label class="form-label">Issue description</label>
                    <textarea class="form-control" id="qr-d-description" rows="4"></textarea>
                  </div>
                  <div class="col-12">
                    <div id="qr-d-files"></div>
                  </div>
                </div>
              </div>

              <!-- PDF reader (side-by-side with the form) -->
              <div class="col-lg-6">
                <div class="d-flex align-items-center justify-content-between mb-2">
                  <label class="form-label mb-0">Report PDF</label>
                  <div class="btn-list" id="qr-d-pdf-actions" style="display:none;">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="qrExpandInlinePdf()">
                      <i class="ti ti-arrows-maximize me-1"></i>View
                    </button>
                    <a href="#" id="qr-d-pdf-download" class="btn btn-sm btn-outline-secondary">
                      <i class="ti ti-download me-1"></i>Download
                    </a>
                  </div>
                </div>
                <div id="qr-d-pdf-empty" class="text-muted small">No files</div>
                <iframe id="qr-d-pdf-frame" src="" style="width:100%; height:65vh; border:1px solid var(--tblr-border-color); border-radius:4px; display:none;"></iframe>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-danger me-auto" id="qr-d-delete-btn" data-permission="quality.delete" onclick="qrDeleteReport()">Delete</button>
            <button class="btn btn-outline-primary" id="qr-d-copy-btn" style="display:none;" onclick="qrCopyRow()">
              <i class="ti ti-copy me-1"></i>Copy row
            </button>
            <button class="btn btn-outline-danger" id="qr-d-reject-btn" data-permission="quality.verify" onclick="qrRejectReport()">Reject</button>
            <button class="btn btn-success" id="qr-d-verify-btn" data-permission="quality.verify" onclick="qrVerifyReport()">Verify</button>
            <button class="btn btn-primary" id="qr-d-review-btn" style="display:none;" data-permission="quality.verify" onclick="qrReviewReport()">Mark reviewed</button>
            <button class="btn btn-primary" id="qr-d-save-btn" data-permission="quality.edit" onclick="qrSaveReport()">Save</button>
          </div>
        </div>
      </div>
    </div>

    <div class="modal modal-blur fade" id="qi-form-modal" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header"><div><h5 class="modal-title" id="qi-form-title">Inspection</h5><div class="text-muted small" id="qi-form-sub"></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
          <div class="modal-body">
            <div class="row g-2 mb-2" id="qi-fai-header" style="display:none">
              <div class="col-md-3"><label class="form-label">Machine</label><select class="form-select" id="qi-h-machine"><option value="">—</option></select></div>
              <div class="col-md-3"><label class="form-label">Part / profile</label><input class="form-control" id="qi-h-part"></div>
              <div class="col-md-3"><label class="form-label">Finish</label><input class="form-control" id="qi-h-finish"></div>
              <div class="col-md-3"><label class="form-label">Operator</label><input class="form-control" id="qi-h-operator"></div>
            </div>
            <div id="qi-form-body"></div>
          </div>
          <div class="modal-footer">
            <span class="me-auto text-muted" id="qi-form-summary"></span>
            <button class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary" id="qi-form-submit" onclick="qiSubmit()"><i class="ti ti-check me-1"></i>Submit inspection</button>
          </div>
        </div>
      </div>
    </div>

    <div class="modal modal-blur fade" id="qi-detail-modal" tabindex="-1">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header"><h5 class="modal-title" id="qi-d-title">Inspection</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
          <div class="modal-body" id="qi-d-body"></div>
          <div class="modal-footer" id="qi-d-foot"></div>
        </div>
      </div>
    </div>

    <div class="modal modal-blur fade" id="qi-criterion-modal" tabindex="-1">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header"><h5 class="modal-title">Check sheet line</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
          <div class="modal-body">
            <input type="hidden" id="qi-cr-id">
            <div class="row g-2">
              <div class="col-md-5"><label class="form-label">Section</label><input class="form-control" id="qi-cr-section" placeholder="e.g. Dimensions"></div>
              <div class="col-md-7"><label class="form-label">Check</label><input class="form-control" id="qi-cr-label"></div>
              <div class="col-md-4"><label class="form-label">Input</label><select class="form-select" id="qi-cr-input" onchange="qiCrInputChanged()"><option value="pass_fail">Pass / fail</option><option value="measurement">Measurement</option><option value="text">Text</option></select></div>
              <div class="col-md-2 qi-cr-meas"><label class="form-label">Unit</label><input class="form-control" id="qi-cr-unit" placeholder="in"></div>
              <div class="col-md-3 qi-cr-meas"><label class="form-label">Tol +</label><input type="number" step="0.0001" min="0" class="form-control" id="qi-cr-plus"></div>
              <div class="col-md-3 qi-cr-meas"><label class="form-label">Tol −</label><input type="number" step="0.0001" min="0" class="form-control" id="qi-cr-minus" placeholder="same"></div>
              <div class="col-12" id="qi-cr-types-wrap"><label class="form-label">Elevation types (none ticked = all)</label><div id="qi-cr-types" class="d-flex flex-wrap gap-3"></div></div>
              <div class="col-12 d-flex flex-wrap gap-3">
                <label class="form-check"><input type="checkbox" class="form-check-input" id="qi-cr-required" checked><span class="form-check-label">Required</span></label>
                <label class="form-check"><input type="checkbox" class="form-check-input" id="qi-cr-critical"><span class="form-check-label">Critical</span></label>
                <label class="form-check"><input type="checkbox" class="form-check-input" id="qi-cr-photo"><span class="form-check-label">Photo required</span></label>
              </div>
            </div>
          </div>
          <div class="modal-footer"><button class="btn btn-link" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" onclick="qiSaveCriterion()">Save</button></div>
        </div>
      </div>
    </div>
@endsection

@push('scripts')
@include('partials.qc-inspection-form')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script>
let qrReports = [];
let qrElevations = [];
let qrJobs = [];
let qrEditingId = null;
let qrDetailSelectedElevationId = null;
let qrCharts = {};
let qrSortKey = 'created_at';
let qrSortDir = 'desc';
let qrIncidentBasis = (typeof currentUser !== 'undefined' && currentUser?.quality_report_prefs?.incident_rate_basis) || 'report_date';
let qrShowProjection = (typeof currentUser !== 'undefined' && currentUser?.quality_report_prefs?.incident_rate_show_projection) || false;

document.addEventListener('DOMContentLoaded', () => {
  qrLoadReports();
  qrLoadElevations();
  qrLoadAnalytics();
  document.getElementById('qr-status-filter').addEventListener('change', qrLoadReports);
  document.getElementById('qr-upload-btn').addEventListener('click', () => {
    document.getElementById('qr-upload-elevation').value = '';
    qrSearchSelectSync('qr-upload-elevation');
    qrShowModal('qr-upload-modal');
  });
});

async function qrLoadAnalytics() {
  try {
    const [incident, problemTypes, weeklyTrend] = await Promise.all([
      qrApiJson(`/quality-reports/analytics/incident-rate?basis=${qrIncidentBasis}`),
      qrApiJson('/quality-reports/analytics/problem-types'),
      qrApiJson('/quality-reports/analytics/weekly-trend'),
    ]);
    qrRenderIncidentRateChart(incident?.data ?? []);
    qrRenderProblemTypesChart(problemTypes?.data ?? []);
    qrRenderWeeklyTrendChart(weeklyTrend?.data ?? []);
  } catch (e) {
    console.error('Failed to load quality analytics', e);
  }
}

function qrOpenReportSettings() {
  document.getElementById('qr-settings-incident-basis').value = qrIncidentBasis;
  document.getElementById('qr-settings-show-projection').checked = qrShowProjection;
  qrShowModal('qr-settings-modal');
}

async function qrSaveReportSettings() {
  const basis = document.getElementById('qr-settings-incident-basis').value;
  const showProjection = document.getElementById('qr-settings-show-projection').checked;
  const btn = document.getElementById('qr-settings-save-btn');
  btn.disabled = true;
  try {
    await qrApiJson('/user/quality-report-prefs', {
      method: 'PUT',
      body: JSON.stringify({ incident_rate_basis: basis, incident_rate_show_projection: showProjection }),
    });

    qrIncidentBasis = basis;
    qrShowProjection = showProjection;
    if (typeof currentUser !== 'undefined' && currentUser) {
      currentUser.quality_report_prefs = {
        ...(currentUser.quality_report_prefs || {}),
        incident_rate_basis: basis,
        incident_rate_show_projection: showProjection,
      };
      try { localStorage.setItem('userData', JSON.stringify(currentUser)); } catch (e) { /* best-effort */ }
    }

    qrHideModal('qr-settings-modal');
    showNotification('Report settings saved', 'success');
    qrLoadAnalytics();
  } catch (e) {
    showNotification(e.message || 'Failed to save settings', 'danger');
  } finally {
    btn.disabled = false;
  }
}

/** Fills the canvas white behind everything — otherwise exported PNGs/PDF images are transparent (black in many viewers). */
const qrBackgroundPlugin = {
  id: 'qrBackground',
  beforeDraw(chart) {
    const { ctx, width, height } = chart;
    ctx.save();
    ctx.globalCompositeOperation = 'destination-over';
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, width, height);
    ctx.restore();
  },
};

/** Draws values permanently on the incident rate chart (joint counts inside bars, rate % above points) so they show in exports, not just tooltips. */
const qrValueLabelsPlugin = {
  id: 'qrValueLabels',
  afterDatasetsDraw(chart) {
    const { ctx } = chart;
    ctx.save();
    ctx.font = '11px sans-serif';
    ctx.textAlign = 'center';
    chart.data.datasets.forEach((ds, di) => {
      const meta = chart.getDatasetMeta(di);
      if (meta.hidden) return;
      const isBar = ds.type === 'bar';
      const isRate = ds.label === 'Incident rate (%)';
      if (!isBar && !isRate) return;
      meta.data.forEach((el, i) => {
        const v = ds.data[i];
        if (v == null) return;
        if (isBar) {
          ctx.fillStyle = '#1b4f8f';
          ctx.textBaseline = 'bottom';
          ctx.fillText(String(v), el.x, el.base - 4);
        } else {
          ctx.fillStyle = '#d63939';
          ctx.textBaseline = 'bottom';
          ctx.fillText(Number(v).toFixed(1) + '%', el.x, el.y - 6);
        }
      });
    });
    ctx.restore();
  },
};

function qrChart(canvasId, config) {
  if (qrCharts[canvasId]) qrCharts[canvasId].destroy();
  config.plugins = [qrBackgroundPlugin, ...(config.plugins || [])];
  qrCharts[canvasId] = new Chart(document.getElementById(canvasId), config);
}

let qrModalChart = null;

/** Re-renders the same chart's data/options into a larger modal canvas — Chart.js doesn't support resizing a chart across canvases, so this is a fresh instance, not the original moved. */
function qrExpandChart(canvasId, title) {
  const source = qrCharts[canvasId];
  if (!source) return;

  document.getElementById('qr-chart-modal-title').textContent = title;

  const config = {
    data: JSON.parse(JSON.stringify(source.config.data)),
    options: JSON.parse(JSON.stringify(source.config.options || {})),
  };
  if (source.config.type) config.type = source.config.type;
  config.options.maintainAspectRatio = false;
  config.plugins = source.config.plugins || [];

  if (qrModalChart) qrModalChart.destroy();
  qrModalChart = new Chart(document.getElementById('qr-chart-modal-canvas'), config);

  qrShowModal('qr-chart-modal');
}

function qrRenderIncidentRateChart(rows) {
  const n = rows.length;
  const lastProjected = n > 0 ? rows[n - 1].projected_incident_rate : null;

  const datasets = [
    {
      type: 'bar',
      label: 'Joints completed',
      data: rows.map(r => r.joint_count),
      backgroundColor: 'rgba(32, 107, 196, 0.5)',
      yAxisID: 'y',
    },
    {
      type: 'line',
      label: 'Incident rate (%)',
      data: rows.map(r => r.incident_rate),
      borderColor: '#d63939',
      backgroundColor: '#d63939',
      yAxisID: 'y1',
      tension: 0.3,
    },
    {
      type: 'line',
      label: 'Goal (1.5%)',
      data: rows.map(() => 1.5),
      borderColor: '#2fb344',
      backgroundColor: '#2fb344',
      borderDash: [6, 4],
      pointRadius: 0,
      yAxisID: 'y1',
    },
  ];

  // Month-to-date run rate for the in-progress month only: a short dashed
  // segment branching off the last completed month's actual point. Off by
  // default (Report Settings) — early-month projections can swing wildly on
  // a handful of cases. Also omitted entirely (not just hidden) when the
  // backend suppressed it — no cases reported yet this month, or the month
  // just isn't in the window.
  if (qrShowProjection && lastProjected != null) {
    datasets.push({
      type: 'line',
      label: 'Projected (month to date)',
      data: rows.map((r, i) => {
        if (i === n - 1) return lastProjected;
        if (i === n - 2) return r.incident_rate;
        return null;
      }),
      borderColor: '#d63939',
      backgroundColor: '#d63939',
      borderDash: [4, 3],
      pointRadius: (ctx) => ctx.dataIndex === n - 1 ? 4 : 0,
      yAxisID: 'y1',
      tension: 0,
    });
  }

  qrChart('qr-chart-incident-rate', {
    plugins: [qrValueLabelsPlugin],
    data: {
      labels: rows.map(r => r.month_label),
      datasets,
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        y: { beginAtZero: true, position: 'left', title: { display: true, text: 'Joints completed' } },
        y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Incident rate (%)' } },
      },
      plugins: {
        tooltip: {
          callbacks: {
            afterLabel: (item) => {
              if (item.dataset.label !== 'Incident rate (%)') return undefined;
              const cases = rows[item.dataIndex]?.case_count;
              return cases != null ? `Cases reported: ${cases}` : undefined;
            },
          },
        },
      },
    },
  });
}

function qrRenderProblemTypesChart(rows) {
  qrChart('qr-chart-problem-types', {
    type: 'bar',
    data: {
      labels: rows.map(r => r.problem_type),
      datasets: [{
        label: 'Reports',
        data: rows.map(r => r.count),
        backgroundColor: 'rgba(32, 107, 196, 0.5)',
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      indexAxis: 'y',
      scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
      plugins: { legend: { display: false } },
    },
  });
}

function qrRenderWeeklyTrendChart(rows) {
  qrChart('qr-chart-weekly-trend', {
    data: {
      labels: rows.map(r => r.week),
      datasets: [
        {
          type: 'bar',
          label: 'Cases',
          data: rows.map(r => r.case_count),
          backgroundColor: 'rgba(32, 107, 196, 0.5)',
        },
        {
          type: 'line',
          label: '13-week trend',
          data: rows.map(r => r.trend_value),
          borderColor: '#d63939',
          backgroundColor: '#d63939',
          tension: 0,
          pointRadius: 0,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
      plugins: {
        tooltip: {
          callbacks: {
            afterBody: (items) => {
              const lag = rows[items[0]?.dataIndex]?.avg_lag_weeks;
              return lag != null ? [`Avg. completion → report lag: ${lag}wk`] : [];
            },
          },
        },
      },
    },
  });
}

async function qrApiJson(endpoint, options = {}) {
  const response = await apiCall(endpoint, options);
  if (!response.ok) {
    if (response.status === 401) return;
    const err = await response.json().catch(() => ({ message: 'Request failed' }));
    throw new Error(err.error || err.message || `HTTP ${response.status}`);
  }
  return response.json();
}

async function qrApiMultipart(endpoint, formData, method = 'POST') {
  const headers = {
    'Accept': 'application/json',
    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
  };
  const response = await fetch(`${API_BASE}${endpoint}`, { method, headers, body: formData, credentials: 'include' });
  if (!response.ok) {
    if (response.status === 401) { showLogin(); return null; }
    const err = await response.json().catch(() => ({ message: 'Request failed' }));
    throw new Error(err.error || err.message || `HTTP ${response.status}`);
  }
  return response.json();
}

function qrShowModal(id) { new bootstrap.Modal(document.getElementById(id)).show(); }
function qrHideModal(id) {
  const el = document.getElementById(id);
  const modal = bootstrap.Modal.getInstance(el);
  if (modal) modal.hide();
}

async function qrLoadReports() {
  try {
    const status = document.getElementById('qr-status-filter').value;
    const params = new URLSearchParams();
    if (status) params.append('status', status);

    const data = await qrApiJson(`/quality-reports?${params}`);
    qrReports = data?.data ?? [];
    qrRenderTable();
  } catch (e) {
    console.error(e);
    showNotification('Failed to load quality reports', 'danger');
  } finally {
    document.getElementById('qr-loading').style.display = 'none';
    document.getElementById('qr-table-wrap').style.display = 'block';
  }
}

/** Work order labels are "{jobNumber}-{releaseToken}" (e.g. "4250403-WO6"); just the release token (everything after the last "-") is what distinguishes elevations within the same job. */
function qrWorkOrderSuffix(workOrderLabel, workOrderId) {
  if (!workOrderLabel) return 'WO #' + workOrderId;
  const parts = workOrderLabel.split('-');
  return parts.length > 1 ? parts[parts.length - 1] : workOrderLabel;
}

/** "Pre-Forge" picker option for jobs that predate ForgeDesk tracking entirely (or that no confident auto-match was found for) — self-disables a year after the historical-data changeover so it doesn't linger indefinitely. Lives on the Job dropdown (not Elevation) since it's fundamentally "no tracked job", not "no tracked elevation". */
const QR_PRE_FORGE_CUTOFF = new Date('2027-09-16T00:00:00');
function qrPreForgeAvailable() { return new Date() < QR_PRE_FORGE_CUTOFF; }
const QR_PRE_FORGE_OPTION = '<option value="pre-forge">Pre-Forge (pre-tracking)</option>';

/** The only problem types a report can have (QualityReport::PROBLEM_TYPES); details of an "Other" go in the description. */
const QR_PROBLEM_TYPES = @json(\App\Models\QualityReport::PROBLEM_TYPES);

function qrRenderProblemTypeOptions(selectedType) {
  const known = QR_PROBLEM_TYPES.includes(selectedType) ? selectedType : (selectedType ? 'Other' : '');
  const options = ['<option value="">— Select —</option>']
    .concat(QR_PROBLEM_TYPES.map(t => `<option value="${escapeHtml(t)}" ${t === known ? 'selected' : ''}>${escapeHtml(t)}</option>`));
  document.getElementById('qr-d-problem-type').innerHTML = options.join('');
}


/**
 * Two cases swap the Elevation select for free-text entry:
 *  - Job = "Pre-Forge": no tracked job/elevation at all — the Job select
 *    itself is also swapped for free-text, and the completed-date field
 *    appears in place of a tracked elevation's completion date.
 *  - Elevation = "Other — not tracked yet": a real, selected job whose
 *    elevation for this issue just isn't entered in ForgeDesk yet (a large
 *    job mid-flight). The Job select stays a real job either way.
 */
function qrToggleDetailPreForgeFields() {
  const isPreForge = document.getElementById('qr-d-job').value === 'pre-forge';
  const manualElevation = !isPreForge && document.getElementById('qr-d-elevation').value === 'manual';

  document.getElementById('qr-d-job-text-wrap').style.display = isPreForge ? '' : 'none';
  document.getElementById('qr-d-elevation-select-wrap').style.display = isPreForge ? 'none' : '';
  document.getElementById('qr-d-elevation-text-wrap').style.display = (isPreForge || manualElevation) ? '' : 'none';
  document.getElementById('qr-d-preforge-date-wrap').style.display = isPreForge ? '' : 'none';
}

// ── Searchable elevation pickers ──
// Layers a type-to-search box over a <select>. The select stays in the DOM (hidden) and remains the
// source of truth, so existing code reading .value / .selectedIndex and onchange handlers keep working.
function qrSearchSelectInit(id) {
  const sel = document.getElementById(id);
  if (!sel || sel._qrSearch) return;
  const wrap = document.createElement('div');
  wrap.className = 'position-relative';
  wrap.innerHTML = '<input type="search" class="form-control" autocomplete="off" placeholder="Search elevation, work order or job…">'
    + '<div class="list-group position-absolute w-100 shadow" style="z-index:1060;max-height:260px;overflow-y:auto;display:none"></div>';
  sel.style.display = 'none';
  sel.after(wrap);
  const input = wrap.querySelector('input');
  const list = wrap.querySelector('.list-group');
  sel._qrSearch = { input, list };

  const render = (query) => {
    const matches = [...sel.options].filter(o => fdSearch.match(query, o.dataset.search, o.text));
    list.innerHTML = '';
    matches.slice(0, 50).forEach(o => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'list-group-item list-group-item-action py-1' + (o.value === '' || o.value === 'manual' ? ' text-muted' : '');
      b.textContent = o.text;
      b.addEventListener('mousedown', (e) => {
        e.preventDefault();
        sel.value = o.value;
        sel.dispatchEvent(new Event('change'));
        qrSearchSelectSync(id);
        list.style.display = 'none';
        input.blur();
      });
      list.appendChild(b);
    });
    if (matches.length > 50) {
      const more = document.createElement('div');
      more.className = 'list-group-item text-muted small py-1';
      more.textContent = `${matches.length - 50} more — keep typing to narrow`;
      list.appendChild(more);
    }
    if (!matches.length) list.innerHTML = '<div class="list-group-item text-muted">No matches</div>';
    list.style.display = '';
  };
  input.addEventListener('focus', () => { input.select(); render(''); });
  input.addEventListener('input', () => render(input.value));
  input.addEventListener('blur', () => { list.style.display = 'none'; qrSearchSelectSync(id); });
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
  qrSearchSelectSync(id);
}
/** Re-reads the select (after its options were rebuilt or its value set) into the visible box. */
function qrSearchSelectSync(id) {
  const sel = document.getElementById(id);
  if (!sel) return;
  if (!sel._qrSearch) { qrSearchSelectInit(id); return; }
  const opt = sel.options[sel.selectedIndex];
  sel._qrSearch.input.value = opt ? opt.text : '';
}

async function qrLoadElevations() {
  try {
    const data = await qrApiJson('/quality-reports/elevation-options');
    qrElevations = (data?.data ?? []).map(el => ({
      id: el.id,
      jobId: el.business_job_id ?? null,
      jobName: el.business_job_name || '',
      elevationTag: el.elevation_tag,
      search: el.business_job_name || '',
      label: `${el.elevation_tag} (${qrWorkOrderSuffix(el.work_order_label, el.work_order_id)})${el.work_order_status === 'complete' ? ' – completed' : (el.work_order_archived ? ' – archived' : '')}`,
    })).sort((a, b) => a.elevationTag.localeCompare(b.elevationTag, undefined, { numeric: true, sensitivity: 'base' }));

    // Every in-flight job goes in the picker, not just ones with a tracked
    // elevation already — a large job mid-flight may have none entered yet.
    const jobMap = new Map();
    qrElevations.forEach(el => {
      if (el.jobId != null && !jobMap.has(el.jobId)) jobMap.set(el.jobId, el.jobName);
    });
    (data?.jobs ?? []).forEach(j => jobMap.set(j.id, j.job_name || ''));
    qrJobs = [...jobMap.entries()].map(([id, name]) => ({ id, name })).sort((a, b) => a.name.localeCompare(b.name));

    const options = ['<option value="">Not sure yet</option>']
      .concat(qrElevations.map(el => `<option value="${el.id}" data-search="${escapeHtml(el.search)}">${escapeHtml(el.label)}</option>`));
    document.getElementById('qr-upload-elevation').innerHTML = options.join('');
    qrSearchSelectSync('qr-upload-elevation');
  } catch (e) {
    console.error('Failed to load elevations for matching', e);
  }
}

/** Rebuilds the Job dropdown; called once per detail-modal open with the recommended job (or "pre-forge") pre-selected. */
function qrRenderJobOptions(recommendedJobId) {
  const options = ['<option value="">All jobs (unfiltered)</option>'];
  if (qrPreForgeAvailable()) {
    options.push(`<option value="pre-forge" ${recommendedJobId === 'pre-forge' ? 'selected' : ''}>Pre-Forge (pre-tracking)</option>`);
  }
  options.push(...qrJobs.map(j => `<option value="${j.id}" ${j.id === recommendedJobId ? 'selected' : ''}>${escapeHtml(j.name)}</option>`));
  document.getElementById('qr-d-job').innerHTML = options.join('');
}

function qrOnJobChange() {
  qrRenderElevationOptions();
  qrToggleDetailPreForgeFields();
}

/**
 * Narrows the detail modal's elevation dropdown to elevations on the
 * selected job, since the full list can span many unrelated jobs. Also
 * offers "Other — not tracked yet" for a real, selected job whose elevation
 * for this issue isn't entered in ForgeDesk yet (see qrToggleDetailPreForgeFields()).
 */
function qrRenderElevationOptions() {
  const jobId = document.getElementById('qr-d-job').value;
  const isPreForge = jobId === 'pre-forge';

  let pool = qrElevations;
  if (jobId !== '' && !isPreForge) {
    pool = qrElevations.filter(el => String(el.jobId) === jobId);
  }

  const options = ['<option value="">Unassigned</option>'];
  if (!isPreForge) {
    options.push(`<option value="manual" ${qrDetailSelectedElevationId === 'manual' ? 'selected' : ''}>Other — not tracked yet (enter manually)</option>`);
  }
  options.push(...pool.map(el => `<option value="${el.id}" data-search="${escapeHtml(el.search)}" ${el.id === qrDetailSelectedElevationId ? 'selected' : ''}>${escapeHtml(el.label)}</option>`));
  document.getElementById('qr-d-elevation').innerHTML = options.join('');
  qrSearchSelectSync('qr-d-elevation');
}

/** Toggles asc/desc on repeat clicks of the same column; switching columns starts asc. */
function qrSortBy(key) {
  if (qrSortKey === key) {
    qrSortDir = qrSortDir === 'asc' ? 'desc' : 'asc';
  } else {
    qrSortKey = key;
    qrSortDir = 'asc';
  }
  qrRenderTable();
}

function qrUpdateSortIcons() {
  document.querySelectorAll('.qr-sort-icon').forEach(el => el.className = 'ti qr-sort-icon');
  const icon = document.getElementById(`qr-sort-icon-${qrSortKey}`);
  if (icon) icon.classList.add(qrSortDir === 'asc' ? 'ti-arrow-up' : 'ti-arrow-down');
}

/** Nulls/blanks always sort last regardless of direction — a missing value isn't meaningfully "low". */
function qrSortedReports() {
  const dir = qrSortDir === 'asc' ? 1 : -1;
  return [...qrReports].sort((a, b) => {
    let av = a[qrSortKey];
    let bv = b[qrSortKey];
    const aEmpty = av === null || av === undefined || av === '';
    const bEmpty = bv === null || bv === undefined || bv === '';
    if (aEmpty && bEmpty) return 0;
    if (aEmpty) return 1;
    if (bEmpty) return -1;

    if (qrSortKey === 'replacement_needed') { av = av ? 1 : 0; bv = bv ? 1 : 0; }
    if (typeof av === 'string' && typeof bv === 'string') {
      return av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' }) * dir;
    }
    return (av > bv ? 1 : av < bv ? -1 : 0) * dir;
  });
}

function qrRenderTable() {
  qrUpdateSortIcons();
  const tbody = document.getElementById('qr-table-body');
  if (qrReports.length === 0) {
    tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-5">No quality reports found</td></tr>';
    return;
  }

  const statusBadge = {
    pending_review: '<span class="badge bg-warning-lt text-warning">Pending verification</span>',
    verified: '<span class="badge bg-success-lt text-success">Verified</span>',
    reviewed: '<span class="badge bg-blue-lt text-blue">Reviewed</span>',
    rejected: '<span class="badge bg-danger-lt text-danger">Rejected</span>',
  };

  tbody.innerHTML = qrSortedReports().map(r => {
    const confidence = r.match_confidence != null
      ? `<span class="badge ${r.match_confidence < 40 ? 'bg-danger-lt text-danger' : 'bg-blue-lt text-blue'}">${Math.round(r.match_confidence)}%</span>`
      : '<span class="text-muted">-</span>';
    const replacement = r.replacement_needed === true ? 'Yes' : (r.replacement_needed === false ? 'No' : '<span class="text-muted">-</span>');

    return `
    <tr onclick="qrOpenDetail(${r.id})" style="cursor:pointer;">
      <td>${new Date(r.created_at).toLocaleDateString()}</td>
      <td>${r.work_order_label ? escapeHtml(r.work_order_label) : (r.is_pre_forge ? '<span class="badge bg-secondary-lt text-secondary">Pre-Forge</span>' : '<span class="text-muted">-</span>')}</td>
      <td>${r.elevation_tag ? escapeHtml(r.elevation_tag) : '<span class="text-muted">Unassigned</span>'}</td>
      <td>${r.report_date ? escapeHtml(r.report_date) : '<span class="text-muted">-</span>'}</td>
      <td>${r.inspector_name ? escapeHtml(r.inspector_name) : '<span class="text-muted">-</span>'}</td>
      <td>${r.problem_type ? escapeHtml(r.problem_type) : '<span class="text-muted">-</span>'}</td>
      <td>${replacement}</td>
      <td>${confidence}</td>
      <td>${statusBadge[r.status] || r.status}</td>
    </tr>
  `;
  }).join('');
}

async function qrUploadFile() {
  const fileInput = document.getElementById('qr-upload-file');
  if (!fileInput.files.length) { showNotification('Please choose a PDF file', 'warning'); return; }

  const btn = document.getElementById('qr-upload-submit');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Uploading…';

  try {
    const fd = new FormData();
    fd.append('file', fileInput.files[0]);
    const elevationId = document.getElementById('qr-upload-elevation').value;
    if (elevationId) fd.append('elevation_id', elevationId);

    const result = await qrApiMultipart('/quality-reports', fd);
    if (!result) return;

    qrHideModal('qr-upload-modal');
    fileInput.value = '';
    showNotification('Quality report uploaded', 'success');
    qrLoadReports();
  } catch (e) {
    showNotification(e.message || 'Upload failed', 'danger');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="ti ti-upload me-1"></i>Upload';
  }
}

async function qrOpenDetail(id) {
  try {
    const r = await qrApiJson(`/quality-reports/${id}`);
    qrEditingId = id;

    qrDetailSelectedElevationId = r.elevation_id != null
      ? r.elevation_id
      : (!r.is_pre_forge && r.business_job_id != null) ? 'manual' : '';
    qrRenderJobOptions(r.is_pre_forge ? 'pre-forge' : (r.business_job_id ?? ''));
    qrRenderElevationOptions();
    qrToggleDetailPreForgeFields();

    const pdfJobText = r.extracted_fields?.job_text || '';
    const pdfElevationText = r.extracted_fields?.elevation_tag_guess || '';
    document.getElementById('qr-d-job-source').textContent = (pdfJobText && r.elevation_id != null)
      ? `Reference: "${pdfJobText}"`
      : '';
    document.getElementById('qr-d-job-text-guess').value = r.job_text_guess || pdfJobText || '';
    document.getElementById('qr-d-elevation-text-guess').value = r.elevation_tag_guess || pdfElevationText || '';

    document.getElementById('qr-d-report-date').value = r.report_date || '';
    document.getElementById('qr-d-inspector').value = r.inspector_name || '';
    document.getElementById('qr-d-completed-at').value = r.completed_at ? new Date(r.completed_at).toLocaleDateString() : '';
    qrRenderProblemTypeOptions(r.problem_type || '');
    document.getElementById('qr-d-replacement').value = r.replacement_needed === true ? '1' : (r.replacement_needed === false ? '0' : '');
    document.getElementById('qr-d-confidence').value = r.match_confidence != null
      ? `${Math.round(r.match_confidence)}%${r.auto_matched ? ' (auto-matched)' : ' (manually assigned)'}`
      : '';
    document.getElementById('qr-d-description').value = r.issue_description || '';
    document.getElementById('qr-d-preforge-date').value = r.pre_forge_completed_date || '';

    const files = r.files || [];
    const fileRows = files.map((f, i) => `
      <div class="d-flex align-items-center gap-2 mb-1">
        <i class="ti ti-file-text"></i>
        <span class="flex-fill">${escapeHtml(f.original_name)}</span>
        <button type="button" class="btn btn-sm ${i === 0 ? 'btn-primary' : 'btn-outline-secondary'}" id="qr-d-file-view-${f.id}" onclick="qrShowPdfInline(${r.id}, ${f.id}, ${escapeHtml(JSON.stringify(f.original_name || 'Report PDF'))}, ${escapeHtml(JSON.stringify(f.download_url))})">
          <i class="ti ti-eye me-1"></i>View
        </button>
        <a href="${escapeHtml(f.download_url)}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-download"></i></a>
      </div>
    `).join('');
    document.getElementById('qr-d-files').innerHTML = fileRows || '<span class="text-muted">No files</span>';

    if (files.length) {
      qrShowPdfInline(r.id, files[0].id, files[0].original_name || 'Report PDF', files[0].download_url);
    } else {
      document.getElementById('qr-d-pdf-frame').style.display = 'none';
      document.getElementById('qr-d-pdf-frame').src = '';
      document.getElementById('qr-d-pdf-actions').style.display = 'none';
      document.getElementById('qr-d-pdf-empty').style.display = '';
    }

    const isPending = r.status === 'pending_review';
    document.getElementById('qr-d-verify-btn').style.display = isPending ? '' : 'none';
    document.getElementById('qr-d-reject-btn').style.display = isPending ? '' : 'none';
    document.getElementById('qr-d-review-btn').style.display = r.status === 'verified' ? '' : 'none';
    document.getElementById('qr-d-copy-btn').style.display = (r.status === 'verified' || r.status === 'reviewed') ? '' : 'none';

    qrShowModal('qr-detail-modal');
  } catch (e) {
    showNotification(e.message || 'Failed to load report', 'danger');
  }
}

async function qrSaveReport() {
  try {
    const replacementVal = document.getElementById('qr-d-replacement').value;
    const jobVal = document.getElementById('qr-d-job').value;
    const isPreForge = jobVal === 'pre-forge';
    const elevationVal = document.getElementById('qr-d-elevation').value;
    const manualElevation = !isPreForge && elevationVal === 'manual';
    const problemTypeVal = document.getElementById('qr-d-problem-type').value;

    const payload = {
      is_pre_forge: isPreForge,
      elevation_id: (isPreForge || manualElevation) ? null : (elevationVal || null),
      // Real, tracked job with no matched elevation yet (large job mid-flight) — keep the direct job link.
      business_job_id: (!isPreForge && manualElevation) ? (jobVal || null) : null,
      report_date: document.getElementById('qr-d-report-date').value || null,
      inspector_name: document.getElementById('qr-d-inspector').value.trim() || null,
      problem_type: problemTypeVal || null,
      replacement_needed: replacementVal === '' ? null : replacementVal === '1',
      issue_description: document.getElementById('qr-d-description').value.trim() || null,
    };
    if (isPreForge) {
      payload.job_text_guess = document.getElementById('qr-d-job-text-guess').value.trim() || null;
      payload.elevation_tag_guess = document.getElementById('qr-d-elevation-text-guess').value.trim() || null;
      payload.pre_forge_completed_date = document.getElementById('qr-d-preforge-date').value || null;
    } else if (manualElevation) {
      payload.elevation_tag_guess = document.getElementById('qr-d-elevation-text-guess').value.trim() || null;
    }
    await qrApiJson(`/quality-reports/${qrEditingId}`, { method: 'PUT', body: JSON.stringify(payload) });
    qrHideModal('qr-detail-modal');
    showNotification('Report updated', 'success');
    qrLoadReports();
  } catch (e) {
    showNotification(e.message || 'Save failed', 'danger');
  }
}

async function qrVerifyReport() {
  try {
    await qrApiJson(`/quality-reports/${qrEditingId}/verify`, { method: 'POST' });
    document.getElementById('qr-d-verify-btn').style.display = 'none';
    document.getElementById('qr-d-reject-btn').style.display = 'none';
    document.getElementById('qr-d-review-btn').style.display = '';
    document.getElementById('qr-d-copy-btn').style.display = '';
    showNotification('Report verified — you can now copy the summary row', 'success');
    qrLoadReports();
  } catch (e) {
    showNotification(e.message || 'Verify failed', 'danger');
  }
}

async function qrReviewReport() {
  try {
    await qrApiJson(`/quality-reports/${qrEditingId}/review`, { method: 'POST' });
    document.getElementById('qr-d-review-btn').style.display = 'none';
    showNotification('Report marked reviewed', 'success');
    qrLoadReports();
  } catch (e) {
    showNotification(e.message || 'Review failed', 'danger');
  }
}

let qrInlinePdfUrl = null;
let qrInlinePdfTitle = null;

/** Loads a file into the detail modal's side-by-side PDF pane (so the form and the PDF are visible together) instead of a separate popup. */
function qrShowPdfInline(reportId, fileId, title, downloadUrl) {
  qrInlinePdfUrl = `${API_BASE}/quality-reports/${reportId}/files/${fileId}/view`;
  qrInlinePdfTitle = title;

  const frame = document.getElementById('qr-d-pdf-frame');
  frame.src = qrInlinePdfUrl;
  frame.style.display = '';
  document.getElementById('qr-d-pdf-empty').style.display = 'none';
  document.getElementById('qr-d-pdf-actions').style.display = '';
  document.getElementById('qr-d-pdf-download').href = downloadUrl || `${API_BASE}/quality-reports/${reportId}/files/${fileId}/download`;

  document.querySelectorAll('[id^="qr-d-file-view-"]').forEach(btn => {
    btn.classList.toggle('btn-primary', btn.id === `qr-d-file-view-${fileId}`);
    btn.classList.toggle('btn-outline-secondary', btn.id !== `qr-d-file-view-${fileId}`);
  });
}

/**
 * Full-size popup of whichever file is currently loaded in the side-by-side
 * pane — for zooming in without shrinking the form. Opened from inside the
 * already-open detail modal, so Bootstrap's default equal z-index across
 * modals would otherwise paint this one behind the detail modal (both sit
 * at the same stacking level, and the detail modal comes later in the DOM);
 * bump this modal and its own backdrop above the detail modal's.
 */
function qrExpandInlinePdf() {
  if (!qrInlinePdfUrl) return;
  document.getElementById('qr-pdf-modal-title').textContent = qrInlinePdfTitle || 'Report PDF';
  document.getElementById('qr-pdf-modal-frame').src = qrInlinePdfUrl;

  const pdfModalEl = document.getElementById('qr-pdf-modal');
  pdfModalEl.style.zIndex = 1075;
  qrShowModal('qr-pdf-modal');

  requestAnimationFrame(() => {
    const backdrops = document.querySelectorAll('.modal-backdrop');
    const topBackdrop = backdrops[backdrops.length - 1];
    if (topBackdrop) topBackdrop.style.zIndex = 1070;
  });
}

document.getElementById('qr-pdf-modal').addEventListener('hidden.bs.modal', (e) => {
  document.getElementById('qr-pdf-modal-frame').src = '';
  e.target.style.zIndex = '';
});

/** Downloads the chart's canvas as a PNG at its own native aspect ratio — no PDF/DOM roundtrip needed since Chart.js draws straight to a <canvas>. */
function qrDownloadChartImage(canvasId, filename) {
  const chart = qrCharts[canvasId];
  if (!chart) { showNotification('Chart not ready yet', 'warning'); return; }

  const a = document.createElement('a');
  a.href = chart.toBase64Image('image/png', 1);
  a.download = `${filename}-${new Date().toISOString().split('T')[0]}.png`;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
}

/** Tab-separated so it pastes as individual spreadsheet cells: date reported, job, elevation, replacement needed, problem type, description, reported by. Reads live from the modal's fields, not the cached report, so an edited-but-unsaved value is reflected. */
function qrCopyRow() {
  const jobSelect = document.getElementById('qr-d-job');
  const isPreForge = jobSelect.value === 'pre-forge';
  const jobName = jobSelect.selectedIndex >= 0 ? jobSelect.options[jobSelect.selectedIndex].text : '';
  const jobLabel = isPreForge
    ? (document.getElementById('qr-d-job-text-guess').value.trim() || jobName)
    : (jobSelect.value === '' ? '' : jobName);

  const elevationSelect = document.getElementById('qr-d-elevation');
  let elevationTag = '';
  if (isPreForge || (!isPreForge && elevationSelect.value === 'manual')) {
    elevationTag = document.getElementById('qr-d-elevation-text-guess').value.trim();
  } else {
    const elevationId = elevationSelect.value ? parseInt(elevationSelect.value, 10) : null;
    const elevation = qrElevations.find(el => el.id === elevationId);
    elevationTag = elevation ? elevation.elevationTag : '';
  }

  const replacementVal = document.getElementById('qr-d-replacement').value;
  const replacement = replacementVal === '1' ? 'Yes' : (replacementVal === '0' ? 'No' : '');

  const problemType = document.getElementById('qr-d-problem-type').value;

  const cells = [
    document.getElementById('qr-d-report-date').value || '',
    jobLabel,
    elevationTag,
    replacement,
    problemType,
    document.getElementById('qr-d-description').value.trim(),
    document.getElementById('qr-d-inspector').value.trim(),
  ];
  const row = cells.join('\t');

  navigator.clipboard.writeText(row).then(() => {
    showNotification('Row copied to clipboard', 'success');
  }).catch(() => {
    showNotification('Could not copy — your browser blocked clipboard access', 'danger');
  });
}

async function qrRejectReport() {
  const reason = prompt('Reason for rejecting this report (optional):') || '';
  try {
    await qrApiJson(`/quality-reports/${qrEditingId}/reject`, { method: 'POST', body: JSON.stringify({ reason }) });
    qrHideModal('qr-detail-modal');
    showNotification('Report rejected', 'success');
    qrLoadReports();
  } catch (e) {
    showNotification(e.message || 'Reject failed', 'danger');
  }
}

async function qrDeleteReport() {
  if (!confirm('Delete this quality report? This cannot be undone.')) return;
  try {
    await qrApiJson(`/quality-reports/${qrEditingId}`, { method: 'DELETE' });
    qrHideModal('qr-detail-modal');
    showNotification('Report deleted', 'success');
    qrLoadReports();
  } catch (e) {
    showNotification(e.message || 'Delete failed', 'danger');
  }
}

async function qrDownloadBlob(response, filename) {
  const blob = await response.blob();
  const url = window.URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  window.URL.revokeObjectURL(url);
}

async function qrExportReports(type) {
  try {
    const status = document.getElementById('qr-status-filter').value;
    const params = new URLSearchParams();
    if (status) params.append('status', status);

    const response = await fetch(`${API_BASE}/quality-reports/export/${type}?${params}`, {
      credentials: 'include',
      headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    });
    if (!response.ok) throw new Error('Export failed');

    await qrDownloadBlob(response, `quality-reports-${new Date().toISOString().split('T')[0]}.${type}`);
  } catch (e) {
    showNotification(e.message || 'Export failed', 'danger');
  }
}

async function qrExportAnalyticsPdf() {
  const btn = document.getElementById('qr-analytics-pdf-btn');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Building PDF…';

  try {
    const payload = {
      incident_chart: qrCharts['qr-chart-incident-rate']?.toBase64Image() || null,
      problem_types_chart: qrCharts['qr-chart-problem-types']?.toBase64Image() || null,
      weekly_chart: qrCharts['qr-chart-weekly-trend']?.toBase64Image() || null,
      basis: qrIncidentBasis,
    };

    const response = await fetch(`${API_BASE}/quality-reports/analytics/export-pdf`, {
      method: 'POST',
      credentials: 'include',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      },
      body: JSON.stringify(payload),
    });
    if (!response.ok) throw new Error('Export failed');

    await qrDownloadBlob(response, `quality-analytics-${new Date().toISOString().split('T')[0]}.pdf`);
  } catch (e) {
    showNotification(e.message || 'Export failed', 'danger');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="ti ti-file-type-pdf me-1"></i>Save charts as PDF';
  }
}

// ── Door inspections (digital packet sign-offs from the shop floor) ──────────
let diJobs = [];
let diLoaded = false;
let diSearchTimer = null;
let diCurrent = null;   // elevation id open in the detail modal

const DI_RESULT = { pass: ['Pass', 'success'], fail: ['Fail', 'danger'], na: ['N/A', 'secondary'] };
const DI_STATUS = { not_started: ['Not started', 'secondary'], in_progress: ['In progress', 'yellow'], signed_off: ['Signed off', 'green'] };

function diEsc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function diTime(iso) {
  return iso ? new Date(iso).toLocaleString([], { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
}

async function diActivate() {
  if (location.hash !== '#door-inspections') history.replaceState(null, '', '#door-inspections');
  if (diLoaded) return;
  diLoaded = true;
  try {
    diJobs = (await qrApiJson('/door-inspections/filters'))?.jobs ?? [];
    const sel = document.getElementById('di-job');
    diJobs.forEach(j => sel.add(new Option(j.name || `Job #${j.id}`, j.id)));
  } catch (e) {
    console.error(e);
  }
  await diLoad();
}

function diJobChanged() {
  const job = diJobs.find(j => String(j.id) === document.getElementById('di-job').value);
  const wo = document.getElementById('di-wo');
  wo.innerHTML = '<option value="">All work orders</option>';
  (job?.work_orders || []).forEach(w => wo.add(new Option(w.name + (w.archived ? ' (archived)' : ''), w.id)));
  diLoad();
}

function diSearchChanged() {
  clearTimeout(diSearchTimer);
  diSearchTimer = setTimeout(diLoad, 300);
}

function diParams() {
  const p = new URLSearchParams();
  const job = document.getElementById('di-job').value;
  const wo = document.getElementById('di-wo').value;
  const status = document.getElementById('di-status').value;
  const search = document.getElementById('di-search').value.trim();
  if (job) p.append('business_job_id', job);
  if (wo) p.append('work_order_id', wo);
  if (status) p.append('status', status);
  if (search) p.append('search', search);
  return p;
}

async function diLoad() {
  const body = document.getElementById('di-body');
  const job = document.getElementById('di-job').value;
  const wo = document.getElementById('di-wo').value;
  const btn = document.getElementById('di-report-btn');
  btn.disabled = !job && !wo;
  btn.title = wo ? 'Report for this work order' : (job ? 'Report for this job' : 'Choose a job or work order');
  try {
    const data = await qrApiJson(`/door-inspections?${diParams()}`);
    if (!data) return;
    diRenderTotals(data.totals);
    const rows = data.rows || [];
    if (!rows.length) {
      body.innerHTML = `<tr><td colspan="8" class="text-muted text-center py-4">${job || wo
        ? 'No configured door or frame lines match.'
        : 'No inspections recorded yet. Choose a job to see every line, including ones not started.'}</td></tr>`;
    } else {
      body.innerHTML = rows.map(diRow).join('');
    }
    const foot = document.getElementById('di-foot');
    foot.style.display = data.truncated ? '' : 'none';
    foot.textContent = data.truncated ? 'Showing the first 1000 lines — narrow the filters to see the rest.' : '';
  } catch (e) {
    console.error(e);
    body.innerHTML = '<tr><td colspan="8" class="text-danger text-center py-4">Failed to load door inspections.</td></tr>';
  }
}

function diRenderTotals(t) {
  const tile = (label, value, color) => `<div class="col-6 col-md-4 col-xl-2"><div class="card card-sm"><div class="card-body">
    <div class="text-muted small">${label}</div><div class="h2 mb-0 ${color && value ? 'text-' + color : ''}">${value}</div></div></div></div>`;
  document.getElementById('di-totals').innerHTML = t ? [
    tile('Lines', t.lines), tile('Signed off', t.signed_off, 'green'), tile('Not signed off', t.outstanding),
    tile('Failed &amp; corrected', t.corrected, 'orange'), tile('Supervisor checked', t.verified), tile('Supervisor issues', t.issues, 'red'),
  ].join('') : '';
}

function diStatusBadge(status) {
  const [label, color] = DI_STATUS[status] || [status, 'secondary'];
  return `<span class="badge bg-${color}-lt text-${color}">${label}</span>`;
}

function diVerifyBadge(i) {
  if (!i?.verify_result) return '<span class="text-muted">—</span>';
  return i.verify_result === 'ok'
    ? `<span class="badge bg-green-lt text-green">OK</span> <span class="small">${diEsc(i.verified_by || '')}</span>`
    : `<span class="badge bg-red-lt text-red">Issue</span> <span class="small">${diEsc(i.verified_by || '')}</span>`;
}

function diRow(r) {
  const i = r.inspection;
  const points = i
    ? `${i.checked}/${i.total}${i.failed ? ` <span class="badge bg-red-lt text-red">${i.failed} failing</span>` : ''}${i.corrected ? ` <span class="badge bg-orange-lt text-orange" title="Failed, then fixed and re-checked">${i.corrected} corrected</span>` : ''}`
    : '<span class="text-muted">—</span>';
  const signed = i?.signed_off_by ? `${diEsc(i.signed_off_by)}<div class="text-muted small">${diTime(i.signed_off_at)}</div>` : '<span class="text-muted">—</span>';
  return `<tr style="cursor:pointer" onclick="diOpen(${r.elevation_id})">
    <td>${diEsc(r.work_order || '')}<div class="text-muted small">${diEsc(r.job || '')}</div></td>
    <td><strong>${diEsc(r.tag)}</strong></td>
    <td>${diEsc(r.kind || '')}</td>
    <td>${diStatusBadge(r.status)}</td>
    <td>${points}</td>
    <td>${signed}</td>
    <td>${diVerifyBadge(i)}</td>
    <td><button class="btn btn-sm btn-ghost-secondary" title="Door report (PDF)" onclick="event.stopPropagation(); diReport('door', ${r.elevation_id})"><i class="ti ti-file-type-pdf"></i></button></td>
  </tr>`;
}

async function diOpen(elevationId) {
  diCurrent = elevationId;
  document.getElementById('di-m-title').textContent = 'Loading…';
  document.getElementById('di-m-sub').textContent = '';
  document.getElementById('di-m-body').innerHTML = '<div class="text-center py-4"><div class="spinner-border"></div></div>';
  document.getElementById('di-m-pdf').onclick = () => diReport('door', elevationId);
  qrShowModal('di-modal');
  try {
    diRenderDetail(await qrApiJson(`/door-inspections/${elevationId}`));
  } catch (e) {
    document.getElementById('di-m-body').innerHTML = `<div class="text-danger">${diEsc(e.message || 'Failed to load.')}</div>`;
  }
}

function diRenderDetail(data) {
  if (!data) return;
  const { line, inspection: i } = data;
  document.getElementById('di-m-title').textContent = `${line.kind || ''} ${line.tag}`.trim();
  document.getElementById('di-m-sub').textContent = [line.work_order, line.job, i?.sheet_title || line.sheet_title].filter(Boolean).join(' · ');
  if (!i) {
    document.getElementById('di-m-body').innerHTML = '<div class="text-muted">This line has no packet sheet to inspect.</div>';
    return;
  }

  const items = i.items.length ? `<table class="table table-sm table-vcenter">
      <thead><tr><th>Check</th><th>Should be</th><th>Result</th><th>Checked by</th><th>Note</th></tr></thead>
      <tbody>${i.items.map(it => {
        const [label, color] = DI_RESULT[it.result] || ['—', 'secondary'];
        return `<tr class="${it.result === 'fail' ? 'table-danger' : ''}">
          <td>${diEsc(it.label)}</td>
          <td class="text-nowrap fw-bold">${diEsc(it.expected)}</td>
          <td><span class="badge bg-${color}-lt text-${color}">${label}</span>${it.ever_failed && it.result !== 'fail' ? ' <span class="text-orange small">failed earlier</span>' : ''}</td>
          <td>${diEsc(it.checked_by || '')}<div class="text-muted small">${diTime(it.checked_at)}</div></td>
          <td class="small">${diEsc(it.note || '')}</td>
        </tr>`;
      }).join('')}</tbody></table>`
    : '<div class="text-muted mb-3">No inspection points on this sheet.</div>';

  const signed = i.status === 'signed_off'
    ? `<div class="alert alert-success py-2">Signed off by <strong>${diEsc(i.signed_off_by || '')}</strong> · ${diTime(i.signed_off_at)}</div>`
    : `<div class="alert alert-secondary py-2">${diStatusBadge(i.status)} ${i.checked}/${i.total} checked — not signed off yet.</div>`;

  const verified = i.verify_result
    ? `<div class="alert ${i.verify_result === 'ok' ? 'alert-success' : 'alert-danger'} py-2">Supervisor check: <strong>${i.verify_result === 'ok' ? 'OK' : 'Issue'}</strong>
        by ${diEsc(i.verified_by || '')} · ${diTime(i.verified_at)}${i.verify_note ? `<div class="mt-1">${diEsc(i.verify_note)}</div>` : ''}</div>` : '';

  const canVerify = i.status === 'signed_off' && (typeof hasPermission !== 'function' || hasPermission('quality.verify'));
  const verifyForm = canVerify ? `<div class="card card-sm mb-3"><div class="card-body">
      <div class="fw-bold mb-2">${i.verify_result ? 'Update supervisor check' : 'Supervisor check'} <span class="text-muted fw-normal small">— optional; the fabricator's sign-off stands either way</span></div>
      <textarea class="form-control mb-2" id="di-verify-note" rows="2" placeholder="Note (required for an issue)">${diEsc(i.verify_note || '')}</textarea>
      <div class="d-flex gap-2">
        <button class="btn btn-success" onclick="diVerify('ok')"><i class="ti ti-check me-1"></i>Checked OK</button>
        <button class="btn btn-outline-danger" onclick="diVerify('issue')"><i class="ti ti-alert-triangle me-1"></i>Issue found</button>
      </div></div></div>` : '';

  const logs = (i.logs || []).length ? `<div class="fw-bold mt-3 mb-1">History</div><ul class="list-unstyled small mb-0">${i.logs.map(l =>
      `<li class="mb-1"><span class="text-muted">${diTime(l.at)}</span> — ${diEsc(l.message)}</li>`).join('')}</ul>` : '';

  document.getElementById('di-m-body').innerHTML = signed + verified + verifyForm + items + logs;
}

async function diVerify(result) {
  const note = document.getElementById('di-verify-note')?.value.trim() || '';
  if (result === 'issue' && !note) {
    showNotification('Describe the issue in the note.', 'warning');
    return;
  }
  try {
    diRenderDetail(await qrApiJson(`/door-inspections/${diCurrent}/verify`, { method: 'POST', body: JSON.stringify({ result, note: note || null }) }));
    showNotification(result === 'ok' ? 'Inspection checked OK.' : 'Issue recorded.', result === 'ok' ? 'success' : 'warning');
    diLoad();
  } catch (e) {
    showNotification(e.message || 'Could not save the check.', 'danger');
  }
}

function diScopeReport() {
  const wo = document.getElementById('di-wo').value;
  const job = document.getElementById('di-job').value;
  if (wo) diReport('work_order', wo);
  else if (job) diReport('job', job);
}

async function diReport(scope, id) {
  try {
    const response = await fetch(`${API_BASE}/door-inspections/report?scope=${scope}&id=${id}`, {
      credentials: 'include',
      headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    });
    if (!response.ok) throw new Error(response.status === 404 ? 'Nothing to report.' : 'Report failed');
    await qrDownloadBlob(response, `door-inspections-${scope}-${id}.pdf`);
  } catch (e) {
    showNotification(e.message || 'Report failed', 'danger');
  }
}

async function diExportCsv() {
  try {
    const response = await fetch(`${API_BASE}/door-inspections/export/csv?${diParams()}`, {
      credentials: 'include',
      headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    });
    if (!response.ok) throw new Error('Export failed');
    await qrDownloadBlob(response, `door-inspections-${new Date().toISOString().split('T')[0]}.csv`);
  } catch (e) {
    showNotification(e.message || 'Export failed', 'danger');
  }
}

// ── Fabrication inspections (QC sample + first article) ─────────────────────
let qiLoaded = false, qiCriteria = [], qiTypes = [], qiTarget = null, qiLogPage = 1;
const qiCan = p => typeof hasPermission !== 'function' || hasPermission(p);
const qiDate = iso => iso ? new Date(iso.length === 10 ? iso + 'T12:00:00' : iso).toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' }) : '—';
const qiResult = r => r === 'pass' ? '<span class="badge bg-green-lt">Pass</span>' : r === 'fail' ? '<span class="badge bg-red-lt">Fail</span>' : '';
const QI_STATUS = { required: '<span class="badge bg-yellow-lt">Due</span>', failed: '<span class="badge bg-red-lt">Failed — re-inspect</span>' };

async function qiActivate() {
  if (location.hash !== '#inspections') history.replaceState(null, '', '#inspections');
  if (qiLoaded) return;
  qiLoaded = true;
  const today = new Date(), from = new Date(Date.now() - 29 * 864e5);
  document.getElementById('qi-c-to').value = today.toISOString().slice(0, 10);
  document.getElementById('qi-c-from').value = from.toISOString().slice(0, 10);
  await qiLoadDue();
}

function qiView(v) {
  document.querySelectorAll('#qi-views button').forEach(b => b.classList.toggle('active', b.dataset.view === v));
  ['due', 'log', 'compliance', 'sheets'].forEach(x => document.getElementById('qi-view-' + x).style.display = x === v ? '' : 'none');
  if (v === 'due') qiLoadDue();
  if (v === 'log') qiLoadLog(1);
  if (v === 'compliance') qiLoadCompliance();
  if (v === 'sheets') qiLoadSheets();
}

async function qiLoadDue() {
  try {
    const d = await qrApiJson('/quality-inspections/due');
    if (!d) return;
    const perform = qiCan('quality.inspections.perform');
    document.getElementById('qi-not-enforced').style.display = d.enforced ? 'none' : '';
    const badge = document.getElementById('qi-due-badge');
    const n = d.elevations.length + d.fai.length;
    badge.textContent = n; badge.style.display = n ? '' : 'none';

    document.getElementById('qi-due-body').innerHTML = d.elevations.length ? d.elevations.map(e => `<tr>
        <td><strong>${diEsc(e.tag || '#' + e.elevation_id)}</strong>${e.packet ? ' <span class="badge bg-azure-lt">packet</span>' : ''}<div class="text-muted small">${diEsc(e.job_name || '')}</div></td>
        <td>${diEsc(e.type || '')}</td><td>${diEsc(e.work_order || '')}</td><td>${qiDate(e.completed_on)}</td>
        <td>${e.shipment_number ? `${diEsc(e.shipment_number)}<div class="text-muted small">${qiDate(e.ship_date)}</div>` : '<span class="text-muted">—</span>'}</td>
        <td>${QI_STATUS[e.status] || diEsc(e.status)}</td>
        <td class="text-nowrap">${perform ? `<button class="btn btn-sm btn-primary" onclick="qiOpenElevation(${e.elevation_id})">Inspect</button>` : ''}</td></tr>`).join('')
      : '<tr><td colspan="7" class="text-muted text-center py-3">Nothing waiting for a QC inspection.</td></tr>';

    document.getElementById('qi-fai-body').innerHTML = d.fai.length ? d.fai.map(f => `<tr>
        <td><strong>${diEsc(f.program)}</strong></td><td>${diEsc(f.machine || '—')}</td>
        <td>${diEsc(f.job_number || '')} ${diEsc(f.job_name || '')}</td><td>${diEsc([f.work_order, f.tag].filter(Boolean).join(' '))}</td>
        <td>${qiDate(f.created_at)}</td><td>${QI_STATUS[f.status] || diEsc(f.status)}</td>
        <td class="text-nowrap">${perform ? `<button class="btn btn-sm btn-primary" onclick="qiOpenFai(${f.requirement_id})">Inspect</button>` : ''}
          ${qiCan('quality.inspections.configure') ? `<button class="btn btn-sm btn-outline-secondary" data-label="${diEsc(f.program)}" onclick="qiWaive(${f.requirement_id}, this.dataset.label)">Waive</button>` : ''}</td></tr>`).join('')
      : '<tr><td colspan="7" class="text-muted text-center py-3">No first article inspections due.</td></tr>';

    const override = qiCan('quality.inspections.override');
    document.getElementById('qi-holds-card').style.display = d.qc_holds.length ? '' : 'none';
    document.getElementById('qi-holds-body').innerHTML = d.qc_holds.map(h => `<tr>
        <td><a href="/shipments/${h.id}">${diEsc(h.shipment_number)}</a></td><td>${qiDate(h.ship_date)}</td>
        <td>${h.blockers.map(b => `<div>${diEsc(b.label)} ${QI_STATUS[b.status] || ''}</div>`).join('')}</td>
        <td class="text-nowrap">${override ? h.blockers.filter(b => b.sample_id).map(b => `<button class="btn btn-sm btn-outline-danger mb-1" data-label="${diEsc(b.label)}" onclick="qiOverride(${b.sample_id}, this.dataset.label)">Release ${diEsc(b.tag || '')}</button>`).join('<br>') : ''}</td></tr>`).join('');

    const up = document.getElementById('qi-upcoming-card');
    up.style.display = d.upcoming ? '' : 'none';
    if (d.upcoming) {
      document.getElementById('qi-upcoming-body').innerHTML = d.upcoming.length ? d.upcoming.map(e => `<tr>
          <td><strong>${diEsc(e.tag || '#' + e.elevation_id)}</strong><div class="text-muted small">${diEsc(e.job_name || '')}</div></td>
          <td>${diEsc(e.type || '')}</td><td>${diEsc(e.work_order || '')}</td>
          <td>${e.shipment_number ? `${diEsc(e.shipment_number)} · ${qiDate(e.ship_date)}` : '—'}</td><td>${e.rate}%</td></tr>`).join('')
        : '<tr><td colspan="5" class="text-muted text-center py-3">None.</td></tr>';
    }
  } catch (e) {
    showNotification(e.message || 'Could not load inspections', 'danger');
  }
}

// ── Recording ──
async function qiOpenElevation(elevationId) {
  try {
    const d = await qrApiJson(`/quality-inspections/elevations/${elevationId}/checklist`);
    if (!d) return;
    qiTarget = { kind: 'elevation', id: elevationId };
    const t = d.target;
    document.getElementById('qi-form-title').textContent = `QC inspection — ${t.tag || 'Elevation #' + elevationId}${t.type ? ' (' + t.type + ')' : ''}`;
    document.getElementById('qi-form-sub').textContent = [t.work_order, t.job_name, t.quantity > 1 ? `check one of ${t.quantity} units` : '', d.source === 'packet' ? 'Re-checking the packet inspection points the fabricator signed off' : ''].filter(Boolean).join(' · ');
    document.getElementById('qi-fai-header').style.display = 'none';
    qiShowForm(d);
  } catch (e) { showNotification(e.message, 'danger'); }
}

async function qiOpenFai(requirementId) {
  try {
    const d = await qrApiJson(`/quality-inspections/fai/${requirementId}/checklist`);
    if (!d) return;
    qiTarget = { kind: 'fai', id: requirementId };
    const t = d.target;
    document.getElementById('qi-form-title').textContent = `First article — program ${t.program}`;
    document.getElementById('qi-form-sub').textContent = [`${t.job_number || ''} ${t.job_name || ''}`.trim(), t.work_order, t.tag].filter(Boolean).join(' · ');
    document.getElementById('qi-fai-header').style.display = '';
    const sel = document.getElementById('qi-h-machine');
    sel.innerHTML = '<option value="">—</option>';
    (d.machines || []).forEach(m => sel.add(new Option(m.name, m.id)));
    sel.value = t.machine_id || '';
    ['part', 'finish', 'operator'].forEach(k => document.getElementById('qi-h-' + k).value = '');
    qiShowForm(d);
  } catch (e) { showNotification(e.message, 'danger'); }
}

function qiShowForm(sheet) {
  QcForm.render(document.getElementById('qi-form-body'), sheet);
  document.getElementById('qi-form-summary').textContent = `${sheet.items.length} checks`;
  qrShowModal('qi-form-modal');
}

async function qiSubmit() {
  const btn = document.getElementById('qi-form-submit');
  let fd;
  try {
    fd = await QcForm.formData(qiTarget.kind === 'fai' ? {
      machine_id: document.getElementById('qi-h-machine').value, part: document.getElementById('qi-h-part').value.trim(),
      finish: document.getElementById('qi-h-finish').value.trim(), operator: document.getElementById('qi-h-operator').value.trim(),
    } : {});
  } catch (e) { showNotification(e.message, 'warning'); return; }
  btn.disabled = true;
  try {
    const url = qiTarget.kind === 'fai' ? `/quality-inspections/fai/${qiTarget.id}` : `/quality-inspections/elevations/${qiTarget.id}`;
    const res = await qrApiMultipart(url, fd);
    if (!res) return;
    qrHideModal('qi-form-modal');
    showNotification(res.result === 'pass' ? 'Inspection passed.' : 'Inspection failed. It stays open until a re-inspection passes.', res.result === 'pass' ? 'success' : 'warning');
    qiLoadDue();
    if (res.result === 'fail') qiShowDetail(res.id);
  } catch (e) {
    showNotification(e.message, 'danger');
  } finally { btn.disabled = false; }
}

async function qiWaive(id, program) {
  const reason = prompt(`Waive the first article inspection of ${program} on this job? Give the reason (logged on the audit):`);
  if (!reason) return;
  try { await qrApiJson(`/quality-inspections/fai/${id}/waive`, { method: 'POST', body: JSON.stringify({ reason }) }); showNotification('Waived.', 'success'); qiLoadDue(); }
  catch (e) { showNotification(e.message, 'danger'); }
}

async function qiOverride(sampleId, label) {
  const reason = prompt(`Release ${label} to ship WITHOUT a passed QC inspection? This is logged on the compliance audit. Reason:`);
  if (!reason) return;
  try { await qrApiJson(`/quality-inspections/samples/${sampleId}/override`, { method: 'POST', body: JSON.stringify({ reason }) }); showNotification('Released.', 'success'); qiLoadDue(); }
  catch (e) { showNotification(e.message, 'danger'); }
}

// ── Log & detail ──
function qiParams(withRange) {
  const p = new URLSearchParams();
  const v = id => document.getElementById(id).value;
  if (withRange) { if (v('qi-c-from')) p.append('from', v('qi-c-from')); if (v('qi-c-to')) p.append('to', v('qi-c-to')); return p; }
  if (v('qi-f-kind')) p.append('kind', v('qi-f-kind'));
  if (v('qi-f-result')) p.append('result', v('qi-f-result'));
  if (v('qi-f-from')) p.append('from', v('qi-f-from'));
  if (v('qi-f-to')) p.append('to', v('qi-f-to'));
  if (document.getElementById('qi-f-self').checked) p.append('self_inspected', '1');
  return p;
}

async function qiLoadLog(page) {
  qiLogPage = page || qiLogPage;
  const p = qiParams(false); p.append('page', qiLogPage);
  try {
    const d = await qrApiJson(`/quality-inspections?${p}`);
    if (!d) return;
    document.getElementById('qi-log-body').innerHTML = d.data.length ? d.data.map(i => `<tr style="cursor:pointer" onclick="qiShowDetail(${i.id})">
        <td>${diTime(i.inspected_at)}</td><td>${i.kind === 'fai' ? 'First article' : 'QC'}</td>
        <td>${i.kind === 'fai' ? 'Program ' + diEsc(i.program || '') : diEsc([i.work_order, i.elevation_tag].filter(Boolean).join(' '))}<div class="text-muted small">${diEsc(i.job_name || '')}</div></td>
        <td>${diEsc(i.inspector || '')}${i.self_inspected ? ' <span class="badge bg-orange-lt" title="Worked on this line">self</span>' : ''}</td>
        <td>${qiResult(i.result)}${i.supersedes_id ? ' <span class="text-muted small">re-inspection</span>' : ''}</td><td><i class="ti ti-chevron-right"></i></td></tr>`).join('')
      : '<tr><td colspan="6" class="text-muted text-center py-3">No inspections.</td></tr>';
    document.getElementById('qi-log-count').textContent = `${d.total} inspection${d.total === 1 ? '' : 's'}`;
    document.getElementById('qi-log-pages').innerHTML = d.last_page > 1
      ? `<button class="btn btn-sm" ${d.page <= 1 ? 'disabled' : ''} onclick="qiLoadLog(${d.page - 1})">Prev</button><span class="px-2">${d.page} / ${d.last_page}</span><button class="btn btn-sm" ${d.page >= d.last_page ? 'disabled' : ''} onclick="qiLoadLog(${d.page + 1})">Next</button>` : '';
  } catch (e) { showNotification(e.message, 'danger'); }
}

async function qiShowDetail(id) {
  try {
    const i = await qrApiJson(`/quality-inspections/${id}`);
    if (!i) return;
    const img = pid => `<a href="${API_BASE}/quality-inspections/${i.id}/photos/${pid}" target="_blank"><img src="${API_BASE}/quality-inspections/${i.id}/photos/${pid}" style="height:64px;border-radius:4px;margin:2px"></a>`;
    document.getElementById('qi-d-title').innerHTML = `${i.kind === 'fai' ? 'First article' : 'QC inspection'} #${i.id} ${qiResult(i.result)}`;
    const head = i.kind === 'fai'
      ? `Program <strong>${diEsc(i.program)}</strong>${i.machine ? ' on ' + diEsc(i.machine) : ''} · ${diEsc(i.job_name || '')}${Object.entries(i.header || {}).map(([k, v]) => ` · ${diEsc(k)}: ${diEsc(v)}`).join('')}`
      : `<strong>${diEsc([i.work_order, i.elevation_tag].filter(Boolean).join(' '))}</strong> ${diEsc(i.elevation_type || '')} · ${diEsc(i.job_name || '')}${i.source === 'packet' ? ' · packet points' : ''}`;
    const rows = i.items.map(it => `<tr class="${it.result === 'fail' ? 'table-danger' : ''}">
        <td>${diEsc(it.label)}${it.critical ? ' <span class="badge bg-red-lt">critical</span>' : ''}<div class="text-muted small">${diEsc(it.section || '')}</div></td>
        <td>${it.input_type === 'measurement' && it.measured !== null ? `${it.measured} vs ${it.nominal} ${diEsc(it.unit || '')} <span class="text-muted small">(±${it.tol_plus ?? 0})</span>` : diEsc(it.expected ? 'should be ' + it.expected : (it.value || ''))}</td>
        <td>${it.result === 'na' ? '<span class="badge">N/A</span>' : qiResult(it.result)}</td>
        <td>${diEsc(it.comment || '')}${it.photo_ids.map(img).join('')}</td></tr>`).join('');
    const loose = i.photo_ids.filter(pid => !i.items.some(it => it.photo_ids.includes(pid)));
    document.getElementById('qi-d-body').innerHTML = `<p>${head}</p>
      <p class="text-muted">${diEsc(i.inspector || '')} (${i.inspector_kind}) · ${diTime(i.inspected_at)}${i.self_inspected ? ' · <span class="text-orange">self-inspection (worked on this line)</span>' : ''}
        ${i.supersedes_id ? ` · re-inspection of <a href="#" onclick="qiShowDetail(${i.supersedes_id});return false">#${i.supersedes_id}</a>` : ''}
        ${i.superseded_by_id ? ` · superseded by <a href="#" onclick="qiShowDetail(${i.superseded_by_id});return false">#${i.superseded_by_id}</a>` : ''}</p>
      <table class="table table-sm"><thead><tr><th>Check</th><th>Value</th><th>Result</th><th>Comment / photos</th></tr></thead><tbody>${rows}</tbody></table>
      ${loose.length ? `<div>${loose.map(img).join('')}</div>` : ''}
      ${i.notes ? `<p><strong>Notes:</strong> ${diEsc(i.notes)}</p>` : ''}
      ${i.has_signature ? `<p><strong>Signed${i.signed_by_name ? ' by ' + diEsc(i.signed_by_name) : ''}:</strong><br><img src="${API_BASE}/quality-inspections/${i.id}/signature" style="max-height:90px;border:1px solid #ddd;border-radius:4px;background:#fff"></p>` : ''}`;
    document.getElementById('qi-d-foot').innerHTML = `${i.result === 'fail' && !i.quality_report_id && qiCan('quality.create')
        ? `<button class="btn btn-outline-danger me-auto" onclick="qiRaiseReport(${i.id})"><i class="ti ti-alert-triangle me-1"></i>Raise quality report</button>` : ''}
      ${i.quality_report_id ? `<span class="me-auto text-muted">Quality report #${i.quality_report_id} raised</span>` : ''}
      <button class="btn" data-bs-dismiss="modal">Close</button>`;
    qrShowModal('qi-detail-modal');
  } catch (e) { showNotification(e.message, 'danger'); }
}

async function qiRaiseReport(id) {
  try {
    const r = await qrApiJson(`/quality-inspections/${id}/quality-report`, { method: 'POST' });
    showNotification(`Quality report #${r.quality_report_id} opened for review.`, 'success');
    qrHideModal('qi-detail-modal');
  } catch (e) { showNotification(e.message, 'danger'); }
}

async function qiDownload(path, filename) {
  try {
    const response = await fetch(`${API_BASE}${path}`, { credentials: 'include', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
    if (!response.ok) throw new Error('Download failed');
    await qrDownloadBlob(response, filename);
  } catch (e) { showNotification(e.message || 'Download failed', 'danger'); }
}
function qiCsv(range) { qiDownload(`/quality-inspections/export/csv?${qiParams(range === true)}`, `inspections-${new Date().toISOString().slice(0, 10)}.csv`); }
function qiAuditPdf() { qiDownload(`/quality-inspections/export/audit-pdf?${qiParams(true)}`, `inspection-audit-${new Date().toISOString().slice(0, 10)}.pdf`); }
function qiBlank(kind) { qiDownload(`/quality-inspections/blank-sheet/${kind}`, `${kind === 'fai' ? 'first-article' : 'qc-inspection'}-sheet.pdf`); }

// ── Compliance ──
async function qiLoadCompliance() {
  const box = document.getElementById('qi-compliance-body');
  box.innerHTML = '<div class="text-center p-4"><div class="spinner-border"></div></div>';
  try {
    const d = await qrApiJson(`/quality-inspections/compliance?${qiParams(true)}`);
    if (!d) return;
    const pct = v => v === null || v === undefined ? '—' : `${v}%`;
    const breaches = d.shipped_without_pass.filter(r => r.breach);
    const tile = (v, l, bad) => `<div class="col-6 col-md"><div class="card card-sm"><div class="card-body text-center"><div class="h1 mb-0 ${bad ? 'text-danger' : ''}">${v}</div><div class="text-muted small">${l}</div></div></div></div>`;
    const t = d.sampling.totals;
    box.innerHTML = `<div class="row g-2 mb-3">
        ${tile(`${t.selected} / ${t.drawn}`, 'Elevations picked / drawn')}
        ${tile(t.passed, 'QC passed')}
        ${tile(breaches.length, 'Shipped without a passed QC (no override)', breaches.length)}
        ${tile(d.overrides.length, 'Holds overridden')}
        ${tile(d.fai.totals.ran_before_fai, 'Programs run before FAI passed', d.fai.totals.ran_before_fai)}
        ${tile(pct(d.inspections.self_inspected_pct), 'QC self-inspected')}
      </div>
      <div class="card mb-3"><div class="card-header"><h3 class="card-title">QC sampling by type</h3></div><div class="table-responsive"><table class="table card-table table-sm">
        <thead><tr><th>Type</th><th>Target</th><th>Drawn</th><th>Picked</th><th>Actual</th><th>Not complete</th><th>Awaiting</th><th>Passed</th><th>1st time</th><th>Failed (open)</th><th>Overridden</th><th>Avg hrs to pass</th></tr></thead>
        <tbody>${d.sampling.by_type.map(r => `<tr><td>${diEsc(r.type)}</td><td>${r.target_rate}%</td><td>${r.drawn}</td><td>${r.selected}</td><td>${pct(r.selected_pct)}</td><td>${r.not_complete}</td><td>${r.awaiting}</td><td>${r.passed}</td><td>${r.passed_first_time}</td><td class="${r.failed_open ? 'text-danger' : ''}">${r.failed_open}</td><td>${r.overridden}</td><td>${r.avg_hours_to_pass ?? '—'}</td></tr>`).join('') || '<tr><td colspan="12" class="text-muted text-center">No elevations drawn in this period.</td></tr>'}</tbody></table></div></div>
      ${d.shipped_without_pass.length ? `<div class="card mb-3"><div class="card-header"><h3 class="card-title">Shipped without a passed QC inspection</h3></div><div class="table-responsive"><table class="table card-table table-sm">
        <thead><tr><th>Shipped</th><th>Shipment</th><th>Elevation</th><th>Status</th><th>By</th><th>Reason</th></tr></thead>
        <tbody>${d.shipped_without_pass.map(r => `<tr class="${r.breach ? 'table-danger' : ''}"><td>${qiDate(r.shipped_at)}</td><td>${diEsc(r.shipment_number)}</td><td>${diEsc(r.elevation_label || '')}</td><td>${diEsc(r.outcome)}</td><td>${diEsc(r.override_by || '')}</td><td>${diEsc(r.override_reason || '')}</td></tr>`).join('')}</tbody></table></div></div>` : ''}
      <div class="card mb-3"><div class="card-header"><h3 class="card-title">First article inspections</h3><div class="card-subtitle ms-2 text-muted">opened ${d.fai.totals.opened} · passed ${d.fai.totals.passed} · open ${d.fai.totals.open} · waived ${d.fai.totals.waived} · first-pass yield ${pct(d.fai.totals.first_pass_yield)}</div></div><div class="table-responsive"><table class="table card-table table-sm">
        <thead><tr><th>Program</th><th>Job</th><th>Status</th><th>Passed</th><th>Attempts</th><th>Production started</th><th>Ran before FAI</th></tr></thead>
        <tbody>${d.fai.rows.map(r => `<tr><td>${diEsc(r.program)}</td><td>${diEsc(r.job)}</td><td>${diEsc(r.status)}${r.waive_reason ? `<div class="text-muted small">${diEsc(r.waived_by || '')}: ${diEsc(r.waive_reason)}</div>` : ''}</td><td>${r.passed_at ? diTime(r.passed_at) : '—'}</td><td>${r.attempts}</td><td>${r.production_started_at ? diTime(r.production_started_at) : '—'}</td><td class="${r.ran_before_fai ? 'text-danger fw-bold' : ''}">${r.ran_before_fai ? 'Yes' : 'No'}</td></tr>`).join('') || '<tr><td colspan="7" class="text-muted text-center">None opened in this period.</td></tr>'}</tbody></table></div>
        ${d.fai.programs_not_recorded.length ? `<div class="card-footer text-danger">${d.fai.programs_not_recorded.length} line(s) finished programming with no program recorded: ${d.fai.programs_not_recorded.slice(0, 20).map(r => diEsc(`${r.job_number || ''} ${r.elevation_tag || ''}`.trim())).join(', ')}</div>` : ''}</div>
      <div class="row g-3">
        <div class="col-md-6"><div class="card"><div class="card-header"><h3 class="card-title">By inspector</h3></div><table class="table card-table table-sm"><thead><tr><th>Inspector</th><th>QC</th><th>FAI</th><th>Failed</th><th>Self</th></tr></thead>
          <tbody>${d.inspections.by_inspector.map(r => `<tr><td>${diEsc(r.inspector)}</td><td>${r.qc}</td><td>${r.fai}</td><td>${r.failed}</td><td>${r.self_inspected}</td></tr>`).join('') || '<tr><td colspan="5" class="text-muted text-center">None.</td></tr>'}</tbody></table></div></div>
        <div class="col-md-6"><div class="card"><div class="card-header"><h3 class="card-title">Overrides</h3></div><table class="table card-table table-sm"><thead><tr><th>When</th><th>Elevation</th><th>By</th><th>Reason</th></tr></thead>
          <tbody>${d.overrides.map(o => `<tr><td>${qiDate(o.at)}</td><td>${diEsc(o.elevation || '')}</td><td>${diEsc(o.by || '')}</td><td>${diEsc(o.reason || '')}</td></tr>`).join('') || '<tr><td colspan="4" class="text-muted text-center">None.</td></tr>'}</tbody></table></div></div>
      </div>
      <div class="card mt-3"><div class="card-header"><h3 class="card-title">Nonconformances</h3></div><table class="table card-table table-sm"><thead><tr><th>#</th><th>When</th><th>What</th><th>Failed items</th><th>Resolved</th></tr></thead>
        <tbody>${d.nonconformances.map(n => `<tr style="cursor:pointer" onclick="qiShowDetail(${n.id})"><td>${n.id}</td><td>${diTime(n.inspected_at)}</td><td>${n.kind === 'fai' ? 'FAI · ' : 'QC · '}${diEsc(n.what)}</td><td>${n.failed_items.map(diEsc).join('<br>')}</td><td>${n.resolved ? '<span class="text-success">Yes</span>' : '<span class="text-danger">No</span>'}</td></tr>`).join('') || '<tr><td colspan="5" class="text-muted text-center">No failed inspections.</td></tr>'}</tbody></table></div>`;
  } catch (e) { box.innerHTML = ''; showNotification(e.message, 'danger'); }
}

// ── Check sheets ──
async function qiLoadSheets() {
  try {
    [qiCriteria, qiTypes] = await Promise.all([qrApiJson('/quality-inspections/criteria'), qrApiJson('/elevation-types').then(r => r?.elevation_types ?? r?.data ?? r ?? [])]);
    qiRenderSheets();
  } catch (e) { showNotification(e.message, 'danger'); }
}

function qiRenderSheets() {
  const kind = document.getElementById('qi-s-kind').value;
  const canEdit = qiCan('quality.inspections.configure');
  const typeName = id => (Array.isArray(qiTypes) ? qiTypes : []).find(t => t.id === id)?.name || '#' + id;
  const rows = qiCriteria.filter(c => c.kind === kind && c.is_active);
  document.getElementById('qi-sheets-body').innerHTML = rows.length ? rows.map(c => `<tr>
      <td>${diEsc(c.section || '')}</td><td>${diEsc(c.label)}</td>
      <td>${{ pass_fail: 'Pass / fail', measurement: 'Measurement', text: 'Text' }[c.input_type] || c.input_type}</td>
      <td>${c.input_type === 'measurement' ? `+${c.tol_plus ?? 0} / −${c.tol_minus ?? c.tol_plus ?? 0} ${diEsc(c.unit || '')}` : ''}</td>
      <td>${c.elevation_type_ids ? c.elevation_type_ids.map(typeName).map(diEsc).join(', ') : '<span class="text-muted">All</span>'}</td>
      <td>${c.critical ? '<span class="badge bg-red-lt">critical</span> ' : ''}${c.photo_required ? '<span class="badge bg-blue-lt">photo</span> ' : ''}${c.required ? '' : '<span class="badge">optional</span>'}</td>
      <td class="text-nowrap">${canEdit ? `<button class="btn btn-sm" onclick="qiEditCriterion(${c.id})">Edit</button> <button class="btn btn-sm btn-ghost-danger" onclick="qiRemoveCriterion(${c.id})"><i class="ti ti-trash"></i></button>` : ''}</td></tr>`).join('')
    : '<tr><td colspan="7" class="text-muted text-center py-3">No lines on this sheet.</td></tr>';
}

function qiCrInputChanged() {
  document.querySelectorAll('.qi-cr-meas').forEach(el => el.style.display = document.getElementById('qi-cr-input').value === 'measurement' ? '' : 'none');
}

function qiEditCriterion(id) {
  const c = qiCriteria.find(x => x.id === id) || { input_type: 'pass_fail', required: true };
  const kind = document.getElementById('qi-s-kind').value;
  document.getElementById('qi-cr-id').value = id || '';
  document.getElementById('qi-cr-section').value = c.section || '';
  document.getElementById('qi-cr-label').value = c.label || '';
  document.getElementById('qi-cr-input').value = c.input_type;
  document.getElementById('qi-cr-unit').value = c.unit || '';
  document.getElementById('qi-cr-plus').value = c.tol_plus ?? '';
  document.getElementById('qi-cr-minus').value = c.tol_minus ?? '';
  document.getElementById('qi-cr-required').checked = !!c.required;
  document.getElementById('qi-cr-critical').checked = !!c.critical;
  document.getElementById('qi-cr-photo').checked = !!c.photo_required;
  document.getElementById('qi-cr-types-wrap').style.display = (c.kind || kind) === 'elevation' ? '' : 'none';
  document.getElementById('qi-cr-types').innerHTML = (Array.isArray(qiTypes) ? qiTypes : []).map(t => `<label class="form-check"><input type="checkbox" class="form-check-input" value="${t.id}" ${c.elevation_type_ids?.includes(t.id) ? 'checked' : ''}><span class="form-check-label">${diEsc(t.name)}</span></label>`).join('');
  qiCrInputChanged();
  qrShowModal('qi-criterion-modal');
}

async function qiSaveCriterion() {
  const id = document.getElementById('qi-cr-id').value;
  const num = v => v === '' ? null : +v;
  const body = {
    section: document.getElementById('qi-cr-section').value.trim() || null, label: document.getElementById('qi-cr-label').value.trim(),
    input_type: document.getElementById('qi-cr-input').value, unit: document.getElementById('qi-cr-unit').value.trim() || null,
    tol_plus: num(document.getElementById('qi-cr-plus').value), tol_minus: num(document.getElementById('qi-cr-minus').value),
    required: document.getElementById('qi-cr-required').checked, critical: document.getElementById('qi-cr-critical').checked,
    photo_required: document.getElementById('qi-cr-photo').checked,
    elevation_type_ids: [...document.querySelectorAll('#qi-cr-types input:checked')].map(i => +i.value),
  };
  if (!id) body.kind = document.getElementById('qi-s-kind').value;
  if (!body.label) { showNotification('Enter the check.', 'warning'); return; }
  try {
    await qrApiJson(id ? `/quality-inspections/criteria/${id}` : '/quality-inspections/criteria', { method: id ? 'PUT' : 'POST', body: JSON.stringify(body) });
    qrHideModal('qi-criterion-modal');
    qiLoadSheets();
  } catch (e) { showNotification(e.message, 'danger'); }
}

async function qiRemoveCriterion(id) {
  if (!confirm('Remove this line from the check sheet? Past inspections keep their own copy.')) return;
  try { await qrApiJson(`/quality-inspections/criteria/${id}`, { method: 'DELETE' }); qiLoadSheets(); }
  catch (e) { showNotification(e.message, 'danger'); }
}

// Open straight on the tab from a link (e.g. /fabrication/quality#door-inspections).
document.addEventListener('DOMContentLoaded', () => {
  if (location.hash === '#door-inspections') {
    document.getElementById('qr-tab-btn-doors').click();   // shows the tab and loads it
  }
  if (location.hash === '#inspections') document.getElementById('qr-tab-btn-inspections').click();
  document.getElementById('qr-tab-btn-reports').addEventListener('click', () => history.replaceState(null, '', location.pathname + location.search));
});
</script>
@endpush
