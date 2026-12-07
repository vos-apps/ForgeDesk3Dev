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
              <p class="text-muted">Quality-issue reports matched to work order elevations, and door / frame inspection sign-offs from the shop floor</p>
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
                    <select class="form-select" id="qr-d-problem-type" onchange="qrOnProblemTypeChange()"></select>
                  </div>
                  <div class="col-md-6 mb-3" id="qr-d-problem-type-other-wrap" style="display:none;">
                    <label class="form-label">Type (other)</label>
                    <input type="text" class="form-control" id="qr-d-problem-type-other" placeholder="Describe the problem type">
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
@endsection

@push('scripts')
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

/** Problem type options, verbatim as they appear on the source PDF form (see QualityReportPdfExtractor); "Other" reveals a free-text box since the form itself offers it as a catch-all. */
const QR_PROBLEM_TYPES = [
  'Extrusion Defect', 'Hardware Fitment Issue', 'Hardware Prep Issue', 'Missing Hardware',
  'Missing Vinyl', 'Missing Accessories (Setting blocks, screws, ect)', 'Missing Stops',
  'Length/Size Issue', 'Other',
];

function qrRenderProblemTypeOptions(selectedType) {
  const known = QR_PROBLEM_TYPES.includes(selectedType) ? selectedType : (selectedType ? 'Other' : '');
  const options = ['<option value="">— Select —</option>']
    .concat(QR_PROBLEM_TYPES.map(t => `<option value="${escapeHtml(t)}" ${t === known ? 'selected' : ''}>${escapeHtml(t)}</option>`));
  document.getElementById('qr-d-problem-type').innerHTML = options.join('');
  document.getElementById('qr-d-problem-type-other-wrap').style.display = known === 'Other' ? '' : 'none';
  document.getElementById('qr-d-problem-type-other').value = known === 'Other' ? (selectedType || '') : '';
}

function qrOnProblemTypeChange() {
  const isOther = document.getElementById('qr-d-problem-type').value === 'Other';
  document.getElementById('qr-d-problem-type-other-wrap').style.display = isOther ? '' : 'none';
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
      problem_type: problemTypeVal === 'Other'
        ? (document.getElementById('qr-d-problem-type-other').value.trim() || 'Other')
        : (problemTypeVal || null),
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

  const problemTypeVal = document.getElementById('qr-d-problem-type').value;
  const problemType = problemTypeVal === 'Other'
    ? (document.getElementById('qr-d-problem-type-other').value.trim() || 'Other')
    : problemTypeVal;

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

// Open straight on the tab from a link (e.g. /fabrication/quality#door-inspections).
document.addEventListener('DOMContentLoaded', () => {
  if (location.hash === '#door-inspections') {
    document.getElementById('qr-tab-btn-doors').click();   // shows the tab and loads it
  }
  document.getElementById('qr-tab-btn-reports').addEventListener('click', () => history.replaceState(null, '', location.pathname + location.search));
});
</script>
@endpush
