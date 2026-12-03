<!-- Configurator: Frame System Modal -->
<div class="modal modal-blur fade" id="cfg-system-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="cfg-system-form">
        <div class="modal-header"><h5 class="modal-title">Frame System</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="cfg-system-id">
          <div class="mb-3"><label class="form-label">Name</label><input type="text" class="form-control" id="cfg-system-name" required></div>
          <div class="mb-3"><label class="form-label">Code</label><input type="text" class="form-control" id="cfg-system-code" required></div>
          <div class="mb-3"><label class="form-label">Manufacturer</label><select class="form-select" id="cfg-system-manufacturer">@foreach (\App\Services\Configurator\BackerSelection::MANUFACTURERS as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select></div>
          <div class="mb-3"><label class="form-label">Sort Order</label><input type="number" class="form-control" id="cfg-system-sort" value="0"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Configurator: Frame Series Modal -->
<div class="modal modal-blur fade" id="cfg-series-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="cfg-series-form">
        <div class="modal-header"><h5 class="modal-title" id="cfg-series-modal-title">Frame Series</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="cfg-series-id">
          <input type="hidden" id="cfg-series-dup-from">
          <div class="alert alert-info py-2 d-none" id="cfg-series-dup-hint"></div>
          <div class="mb-3"><label class="form-label">Name</label><input type="text" class="form-control" id="cfg-series-name" required></div>
          <div class="mb-3"><label class="form-label">Code</label><input type="text" class="form-control" id="cfg-series-code" required></div>
          <div class="mb-3"><label class="form-label">Duty</label><select class="form-select" id="cfg-series-duty">@foreach (\App\Services\Configurator\BackerSelection::DUTIES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
          <div class="mb-3"><label class="form-label">Sort Order</label><input type="number" class="form-control" id="cfg-series-sort" value="0"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>
