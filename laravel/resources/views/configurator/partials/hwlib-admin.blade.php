<div class="mb-3">
  <h3 class="mb-1">Hardware Library</h3>
  <p class="text-muted mb-0">Categories, variables, items, backers, and fasteners used to resolve prep values and generate a hardware BOM in the <a href="/config">Configurator</a>.</p>
</div>

<ul class="nav nav-pills mb-3" role="tablist">
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-categories" class="nav-link active" data-bs-toggle="tab" role="tab">Categories</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-variables" class="nav-link" data-bs-toggle="tab" role="tab">Variables</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-functions" class="nav-link" data-bs-toggle="tab" role="tab">Functions</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-items" class="nav-link" data-bs-toggle="tab" role="tab">Items &amp; Backers</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-backers" class="nav-link" data-bs-toggle="tab" role="tab">Backers &amp; Fasteners</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-sets" class="nav-link" data-bs-toggle="tab" role="tab">Sets</a>
  </li>
</ul>

<div class="tab-content">

  <!-- Categories -->
  <div class="tab-pane active show" id="hwlib-tab-categories" role="tabpanel">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Categories</h3>
        <div class="card-actions">
          <button class="btn btn-sm btn-primary" onclick="hwCatOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Category</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Name</th><th>Description</th><th>Variables</th><th>Items</th><th class="w-1"></th></tr></thead>
          <tbody id="hwlib-cat-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Variables -->
  <div class="tab-pane" id="hwlib-tab-variables" role="tabpanel">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Variables</h3>
        <div class="card-actions">
          <button class="btn btn-sm btn-primary" onclick="hwVarOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Variable</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Code</th><th>Label</th><th>Group</th><th>Type</th><th>Flags</th><th class="w-1"></th></tr></thead>
          <tbody id="hwlib-var-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Functions -->
  <div class="tab-pane" id="hwlib-tab-functions" role="tabpanel">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Functions</h3>
        <div class="card-actions">
          <p class="text-muted mb-0 me-3">Hardware options/modes (e.g. EO, NL, DT, QEL, CD) that items can be tagged as supporting, then selected per hardware link on a configuration. Functions sharing a Group are mutually exclusive when selected.</p>
          <button class="btn btn-sm btn-primary" onclick="hwFuncOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Function</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Code</th><th>Label</th><th>Group</th><th>Active</th><th class="w-1"></th></tr></thead>
          <tbody id="hwlib-func-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Items & Backers workspace -->
  <div class="tab-pane" id="hwlib-tab-items" role="tabpanel">
    <div class="row row-cards">
      <div class="col-12 col-xl-5">
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Items</h3>
            <div class="card-actions">
              <button class="btn btn-sm btn-primary" onclick="hwItemOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Item</button>
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2 align-items-center px-3 py-2 border-bottom">
            <select class="form-select form-select-sm" id="hwlib-item-catfilter" style="width:220px" onchange="hwItemRender()" data-sort>
              <option value="">All Categories</option>
            </select>
            <label class="form-check mb-0">
              <input class="form-check-input" type="checkbox" id="hwlib-item-reviewfilter" onchange="hwItemRender()">
              <span class="form-check-label">Needs review only</span>
            </label>
          </div>
          <div class="table-responsive">
            <table class="table table-vcenter table-hover card-table">
              <thead><tr><th>Item</th><th>Category</th><th>Backers</th></tr></thead>
              <tbody id="hwlib-item-tbody"></tbody>
            </table>
          </div>
        </div>
      </div>
      <div class="col-12 col-xl-7">
        <div class="card hwws-panel" id="hwws-panel">
          <div class="card-body text-muted">Select an item to see and edit its backers.</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Backers & Fasteners workspace -->
  <div class="tab-pane" id="hwlib-tab-backers" role="tabpanel">
    <div class="row row-cards">
      <div class="col-12 col-xl-5">
        <div class="card mb-3">
          <div class="card-header">
            <h3 class="card-title">Backers</h3>
            <div class="card-actions">
              <button class="btn btn-sm btn-primary" onclick="hwBackerOpenModal(null, true)" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Backer</button>
            </div>
          </div>
          <div class="table-responsive hwbk-list">
            <table class="table table-vcenter table-hover card-table">
              <thead><tr><th>Backer</th><th>Fasteners</th><th>Used by</th></tr></thead>
              <tbody id="hwlib-backer-tbody"></tbody>
            </table>
          </div>
        </div>
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Fasteners</h3>
            <div class="card-actions">
              <button class="btn btn-sm btn-primary" onclick="hwFastenerOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Fastener</button>
            </div>
          </div>
          <div class="table-responsive hwbk-list">
            <table class="table table-vcenter table-hover card-table">
              <thead><tr><th>Fastener</th><th>Used on</th></tr></thead>
              <tbody id="hwlib-fastener-tbody"></tbody>
            </table>
          </div>
        </div>
      </div>
      <div class="col-12 col-xl-7">
        <div class="card hwws-panel" id="hwbk-panel"></div>
      </div>
    </div>
  </div>

  <!-- Sets -->
  <div class="tab-pane" id="hwlib-tab-sets" role="tabpanel">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Sets <span class="text-muted ms-1">(job-scoped — manage &amp; apply them from that job's dashboard)</span></h3>
        <div class="card-actions">
          <button class="btn btn-sm btn-primary" onclick="hwSetOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Set</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Name</th><th>Job</th><th>Items</th><th>Pair</th><th class="w-1"></th></tr></thead>
          <tbody id="hwlib-set-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<style>
  .hwt-scroll { max-height: 68vh; overflow: auto; }
  .hwt-scroll.hwbk-list { max-height: 36vh; }
  .hwt-scroll thead th { position: sticky; top: 0; z-index: 2; background: var(--tblr-bg-surface, #fff); box-shadow: 0 1px 0 var(--tblr-border-color, #e6e7e9); }
  .hwt-sortable { cursor: pointer; user-select: none; white-space: nowrap; }
  .hwt-sortable:hover { color: var(--tblr-primary, #206bc4); }
  .hwws-row { cursor: pointer; }
  .hwws-row.table-active td { box-shadow: none; }
  .hwws-panel { position: sticky; top: .75rem; }
  .hwws-body { max-height: 68vh; overflow-y: auto; }
  .hwws-grid td, .hwws-grid th { padding: .25rem .4rem; }
  .hwws-grid input[type=number] { min-width: 4.5rem; }
  .hwws-results { max-height: 240px; overflow-y: auto; }
</style>
