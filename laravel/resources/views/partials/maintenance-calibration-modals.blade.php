<div class="modal fade" id="calibrationModal" tabindex="-1" aria-labelledby="calibrationModalTitle">
  <div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="calibrationModalTitle">Schedule Calibration</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="calibrationForm">
      <div class="modal-body">
        <div class="row">
          <div class="col-md-6 mb-3"><label class="form-label required" for="calMachineId">Machine</label><select class="form-select" id="calMachineId" required></select></div>
          <div class="col-md-6 mb-3"><label class="form-label required" for="calName">Name</label><input type="text" class="form-control" id="calName" maxlength="255" placeholder="Stop accuracy" required></div>
        </div>
        <div class="row">
          <div class="col-md-5 mb-3"><label class="form-label required" for="calIntervalCount">Repeats every</label>
            <div class="input-group"><input type="number" class="form-control" id="calIntervalCount" min="1" max="365" required>
              <select class="form-select" id="calIntervalUnit" aria-label="Interval"><option value="day">Day(s)</option><option value="week">Week(s)</option><option value="month">Month(s)</option><option value="year">Year(s)</option></select></div></div>
          <div class="col-md-4 mb-3"><label class="form-label required" for="calStartDate">First one due</label><input type="date" class="form-control" id="calStartDate" required></div>
          <div class="col-md-3 mb-3"><label class="form-label" for="calUnit">Measured in</label><select class="form-select" id="calUnit"><option value="in">Inches</option><option value="mm">Millimeters</option><option value="deg">Degrees</option></select></div>
        </div>
        <label class="form-label required">Dimensions to check</label>
        <table class="table table-sm mb-1"><thead><tr><th>Name</th><th>Expected</th><th>Tolerance (±)</th><th></th></tr></thead><tbody id="calPoints"></tbody></table>
        <button type="button" class="btn btn-sm mb-2" onclick="calAddRow('calPoints')"><i class="ti ti-plus me-1"></i>Add dimension</button>
        <div class="form-hint mb-3">Type dimensions as 48.375 or 48 3/8. Leave the tolerance blank to only track the variance.</div>
        <div class="mb-3"><label class="form-label" for="calInstructions">Instructions</label><textarea class="form-control" id="calInstructions" rows="2" maxlength="5000"></textarea></div>
        <label class="form-check"><input type="checkbox" class="form-check-input" id="calActive"><span class="form-check-label">Active (untick to pause the schedule)</span></label>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-danger me-auto" id="calDeleteBtn" onclick="deleteCalibration()">Delete</button><button type="button" class="btn" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
    </form>
  </div></div>
</div>

<div class="modal fade" id="calibrationRunModal" tabindex="-1" aria-labelledby="calibrationRunTitle">
  <div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="calibrationRunTitle">Record Calibration</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form id="calibrationRunForm">
      <div class="modal-body">
        <div class="alert alert-info" id="calRunInstructions" style="white-space:pre-line"></div>
        <div class="row">
          <div class="col-md-6 mb-3"><label class="form-label required" for="calRunDate">Date</label><input type="date" class="form-control" id="calRunDate" required></div>
          <div class="col-md-6 mb-3"><label class="form-label" for="calRunBy">Done by</label><select class="form-select" id="calRunBy"></select></div>
        </div>
        <div class="table-responsive"><table class="table table-sm mb-1"><thead><tr><th>Dimension</th><th>Expected</th><th>Actual</th><th>Tolerance (±)</th><th class="text-end">Variance</th><th></th></tr></thead><tbody id="calReadings"></tbody></table></div>
        <button type="button" class="btn btn-sm mb-3" onclick="calAddRow('calReadings')"><i class="ti ti-plus me-1"></i>Add dimension</button>
        <div><label class="form-label" for="calRunNotes">Notes</label><textarea class="form-control" id="calRunNotes" rows="2" maxlength="5000" placeholder="Adjustments made, blade changed…"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
    </form>
  </div></div>
</div>
