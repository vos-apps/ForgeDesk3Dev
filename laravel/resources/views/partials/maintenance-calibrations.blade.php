{{-- Calibration tab of the Maintenance Hub. Logic: public/maintenance-calibrations.js --}}
<style>
  .cal-chart { --cal-1:#257de0; --cal-2:#f47230; --cal-3:#00b894; --cal-4:#f2a600; --cal-5:#ee7fac; --cal-6:#008a17; --cal-7:#6a4ce2; --cal-8:#ec4647; position:relative; }
  [data-bs-theme="dark"] .cal-chart { --cal-1:#338ced; --cal-2:#e76624; --cal-3:#00a888; --cal-4:#d28e05; --cal-5:#e24d8b; --cal-6:#0aac23; --cal-7:#9887ef; --cal-8:#eb6263; }
  .cal-chart svg { display:block; width:100%; height:260px; overflow:visible; }
  .cal-chart text { fill:var(--tblr-secondary-color, #667382); font-size:11px; }
  .cal-swatch { display:inline-block; width:14px; height:3px; border-radius:2px; vertical-align:middle; margin-right:6px; }
  .cal-tip { position:absolute; top:0; pointer-events:none; background:var(--tblr-bg-surface, #fff); border:1px solid var(--tblr-border-color, #dce1e7); border-radius:4px; padding:6px 10px; font-size:12px; box-shadow:0 2px 8px rgba(0,0,0,.12); display:none; white-space:nowrap; z-index:5; }
</style>
<div id="calListView">
  <div class="d-flex mb-3">
    <button type="button" class="btn btn-primary" data-permission="maintenance.manage" onclick="openCalibrationModal()"><i class="ti ti-plus icon"></i> Schedule Calibration</button>
  </div>
  <div class="table-responsive">
    <table class="table table-vcenter">
      <thead><tr><th>Machine</th><th>Calibration</th><th>Frequency</th><th>Last Done</th><th>Last Result</th><th>Next Due</th><th></th></tr></thead>
      <tbody id="calibrationsTable"></tbody>
    </table>
  </div>
</div>
<div id="calDetailView" style="display:none">
  <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
    <button type="button" class="btn btn-outline-secondary" onclick="closeCalibration()"><i class="ti ti-arrow-left me-1"></i>All calibrations</button>
    <div><h3 class="mb-0" id="calDetailTitle"></h3><div class="text-muted small" id="calDetailMeta"></div></div>
    <div class="btn-list ms-auto" data-permission="maintenance.manage">
      <button type="button" class="btn" onclick="openCalibrationModal(calCurrent.id)"><i class="ti ti-edit me-1"></i>Edit</button>
      <button type="button" class="btn btn-primary" onclick="openCalibrationRun(calCurrent.id)"><i class="ti ti-ruler-measure me-1"></i>Record</button>
    </div>
  </div>
  <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
    <h4 class="mb-0">Variance over time</h4>
    <select class="form-select form-select-sm w-auto ms-auto" id="calSeriesFilter" aria-label="Dimension" onchange="renderCalibrationChart()"></select>
    <select class="form-select form-select-sm w-auto" id="calRangeFilter" aria-label="Period" onchange="renderCalibrationChart()">
      <option value="">All time</option><option value="90">Last 90 days</option><option value="180">Last 6 months</option><option value="365">Last year</option>
    </select>
  </div>
  <div class="cal-chart mb-4" id="calChart"></div>
  <h4>Results</h4>
  <div class="table-responsive">
    <table class="table table-vcenter table-sm">
      <thead><tr><th>Date</th><th>Dimension</th><th class="text-end">Expected</th><th class="text-end">Actual</th><th class="text-end">Variance</th><th></th><th></th></tr></thead>
      <tbody id="calRunsTable"></tbody>
    </table>
  </div>
</div>
