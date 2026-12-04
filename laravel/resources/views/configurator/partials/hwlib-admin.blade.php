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
  @if (\App\Models\ConfiguratorHwlibFunction::exists())
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-functions" class="nav-link" data-bs-toggle="tab" role="tab">Functions</a>
  </li>
  @endif
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-items" class="nav-link" data-bs-toggle="tab" role="tab">Items &amp; Backers</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-backers" class="nav-link" data-bs-toggle="tab" role="tab">Backers &amp; Fasteners</a>
  </li>
  <li class="nav-item" role="presentation">
    <a href="#hwlib-tab-sets" class="nav-link" data-bs-toggle="tab" role="tab">Sets</a>
  </li>
  @unless (\App\Models\ConfiguratorHwlibFunction::exists())
  <li class="nav-item dropdown" role="presentation">
    <a href="#" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" role="button" aria-expanded="false">More</a>
    <div class="dropdown-menu"><a class="dropdown-item" href="#hwlib-tab-functions" data-bs-toggle="tab" role="tab">Functions</a></div>
  </li>
  @endunless
</ul>

<div class="tab-content">

  <!-- Categories -->
  <div class="tab-pane active show" id="hwlib-tab-categories" role="tabpanel">
    <div class="card hwt-card">
      <div class="card-header">
        <h3 class="card-title">Categories</h3>
        <div class="card-actions">
          <button class="btn btn-sm btn-primary" onclick="hwCatOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Category</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table hwt-tight">
          <thead><tr><th>Name</th><th>Subcategories</th><th>Variables</th><th>Items</th><th class="w-1"></th></tr></thead>
          <tbody id="hwlib-cat-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Variables -->
  <div class="tab-pane" id="hwlib-tab-variables" role="tabpanel">
    <div class="card hwt-card">
      <div class="card-header">
        <h3 class="card-title">Variables</h3>
        <div class="card-actions">
          <button class="btn btn-sm btn-primary" onclick="hwVarOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Variable</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table hwt-tight">
          <thead><tr><th>Code</th><th>Label</th><th>Group</th><th>Type</th><th>Flags</th><th class="w-1"></th></tr></thead>
          <tbody id="hwlib-var-tbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Functions -->
  <div class="tab-pane" id="hwlib-tab-functions" role="tabpanel">
    <div class="card hwt-card">
      <div class="card-header">
        <h3 class="card-title">Functions</h3>
        <div class="card-actions">
          <p class="text-muted mb-0 me-3">Hardware options/modes (e.g. EO, NL, DT, QEL, CD) that items can be tagged as supporting, then selected per hardware link on a configuration. Functions sharing a Group are mutually exclusive when selected.</p>
          <button class="btn btn-sm btn-primary" onclick="hwFuncOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Function</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table hwt-tight">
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

  <!-- Sets: jobs and their sets on the left, the selected set on the right -->
  <div class="tab-pane" id="hwlib-tab-sets" role="tabpanel">
    <div class="row row-cards">
      <div class="col-12 col-lg-5 col-xl-4">
        <div class="card">
          <div class="card-header">
            <h3 class="card-title">Sets</h3>
            <div class="card-actions">
              <button class="btn btn-sm btn-primary" onclick="hwSetOpenModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add Set</button>
            </div>
          </div>
          <div class="d-flex gap-2 align-items-center px-3 py-2 border-bottom">
            <input type="search" class="form-control form-control-sm" id="hwlib-set-search" placeholder="Search job, set or hardware…" aria-label="Search sets" autocomplete="off" oninput="hwSetRender()">
            <div class="btn-group">
              <button type="button" class="btn btn-sm btn-icon" title="Expand all" aria-label="Expand all" onclick="hwSetOpenAll(true)"><i class="ti ti-arrows-diagonal"></i></button>
              <button type="button" class="btn btn-sm btn-icon" title="Collapse all" aria-label="Collapse all" onclick="hwSetOpenAll(false)"><i class="ti ti-arrows-diagonal-minimize-2"></i></button>
            </div>
          </div>
          <div class="p-2 hwset-tree" id="hwlib-set-tree"></div>
          <div class="card-footer text-muted small py-2" id="hwlib-set-count"></div>
        </div>
      </div>
      <div class="col-12 col-lg-7 col-xl-8">
        <div class="card hwws-panel" id="hwset-panel"></div>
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
  /* Short lists: one line per row, and not stretched across a wide screen. */
  .hwt-card { max-width: 72rem; }
  .table.hwt-tight > tbody > tr > td { padding-top: .125rem; padding-bottom: .125rem; }
  .hwt-tight td:last-child { white-space: nowrap; }
  .hwt-tight .btn-icon { min-width: 1.5rem; min-height: 1.5rem; padding: 0; border-color: transparent; background: transparent; box-shadow: none; }
  .hwset-tree { max-height: 62vh; overflow-y: auto; }
  .hwset-tree summary, .hwset-row { display: flex; align-items: center; gap: .375rem; width: 100%; padding: .25rem .5rem; border: 0; border-radius: var(--tblr-border-radius); background: none; color: inherit; text-align: start; cursor: pointer; }
  .hwset-tree summary::-webkit-details-marker { display: none; }
  .hwset-tree summary:hover, .hwset-row:hover { background: var(--tblr-bg-surface-secondary); }
  .hwset-row.active { background: var(--tblr-primary-lt); }
  .hwset-tree details:not([open]) .ti-chevron-down { transform: rotate(-90deg); }
  .hwset-sets { margin-left: .875rem; padding-left: .5rem; border-left: 1px solid var(--tblr-border-color); }
  .hwws-row { cursor: pointer; }
  .hwws-row.table-active td { box-shadow: none; background: var(--tblr-primary-lt); }
  .hwws-panel { position: sticky; top: .75rem; }
  .hwws-body { max-height: 68vh; overflow-y: auto; }
  .hwws-grid td, .hwws-grid th { padding: .25rem .4rem; }
  .hwws-grid input[type=number] { min-width: 4.5rem; }
  .hwws-results { max-height: 240px; overflow-y: auto; }
</style>
