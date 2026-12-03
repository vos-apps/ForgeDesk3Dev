@extends('layouts.app')

@section('title', 'Dashboard - ForgeDesk')

@section('content')
    {{-- layouts.app's `styles` section lives inside a <style> block, so the vendored CSS is linked here. --}}
    <link rel="stylesheet" href="/assets/gridstack/gridstack.min.css">
    <style>
      /* Widgets fill their grid cell; the remove (x) only shows while editing. */
      #dashboardGrid .grid-stack-item-content { overflow: hidden; inset: 4px; }
      #dashboardGrid .dash-widget-body { position: relative; min-height: 0; }
      /* Compact stat cards: the title wraps to two lines instead of forcing a wide card. */
      #dashboardGrid .dash-title-wrap { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.2; }
      #dashboardGrid .dash-widget-stat > .card-body { padding: .75rem 1rem; }
      /* Three figures fit across a two-column card; labels may take two lines, numbers stay level. */
      #dashboardGrid .dash-multistat { display: grid; grid-template-columns: repeat(auto-fit, minmax(4rem, 1fr)); gap: .25rem .5rem; }
      #dashboardGrid .dash-multistat > div { display: flex; flex-direction: column; justify-content: space-between; min-width: 0; }
      #dashboardGrid .dash-multistat-label { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.2; }
      #dashboardGrid .dash-chart { position: absolute; inset: 0; }
      #dashboardGrid .dash-table thead th { position: sticky; top: 0; background: var(--tblr-bg-surface, #fff); z-index: 1; }
      #dashboardGrid .dash-table tbody tr[data-href] { cursor: pointer; }
      #dashboardGrid .dash-wk { font-size: .75rem; cursor: pointer; }
      #dashboardGrid .dash-wk-head, #dashboardGrid .dash-wk-row { display: grid; }
      #dashboardGrid .dash-wk-head { position: sticky; top: 0; z-index: 2; background: var(--tblr-bg-surface, #fff); font-weight: 600; text-align: center; }
      #dashboardGrid .dash-wk-head > div { padding: .2rem .3rem; border-bottom: 1px solid var(--tblr-border-color); }
      #dashboardGrid .dash-wk-head > div.today, #dashboardGrid .dash-wk-c.today { background: var(--tblr-primary-lt); }
      #dashboardGrid .dash-wk-row { border-bottom: 1px solid var(--tblr-border-color); grid-auto-rows: minmax(1.8rem, auto); }
      #dashboardGrid .dash-wk-u { grid-column: 1; padding: .2rem .3rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
      #dashboardGrid .dash-wk-c { border-left: 1px solid var(--tblr-border-color); }
      #dashboardGrid .dash-wk-bar { position: relative; z-index: 1; margin-top: 2px; margin-bottom: 2px; padding: 1px 5px; border-radius: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.5; }
      #dashboardGrid .dash-remove, #dashboardGrid .dash-settings { display: none; }
      #dashboardGrid.dash-editing .dash-remove { display: inline-block; }
      #dashboardGrid.dash-editing .dash-settings { display: inline-flex; }
      #dashboardGrid.dash-editing .grid-stack-item-content { outline: 2px dashed var(--tblr-border-color, #ccc); outline-offset: -2px; cursor: move; }
    </style>
    <div class="page-wrapper">
      <div class="page-header d-print-none">
        <div class="container-xl">
          <div class="row g-2 align-items-center">
            <div class="col">
              <div class="page-pretitle">Overview</div>
              <h1 class="page-title">Dashboard</h1>
            </div>
            <div class="col-auto ms-auto d-print-none">
              {{-- Editing is desktop-only: on phones the grid collapses to one column. --}}
              <div id="dashViewButtons" class="btn-list d-none d-md-flex">
                <button type="button" class="btn" id="dashCustomize">
                  <i class="ti ti-layout-dashboard me-1"></i>Customize
                </button>
              </div>
              <div id="dashEditButtons" class="btn-list d-none">
                <button type="button" class="btn" id="dashAddWidget"><i class="ti ti-plus me-1"></i>Add widget</button>
                <span class="small text-secondary me-1" id="dashSaveStatus" role="status" aria-live="polite">Changes save automatically</span>
                <button type="button" class="btn btn-outline-secondary" id="dashReset">Reset</button>
                <button type="button" class="btn btn-outline-secondary d-none" id="dashSaveDefault">Save as default</button>
                <button type="button" class="btn btn-primary" id="dashDone">Done</button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="page-body">
        <div class="container-xl">
          <div id="dashboardGrid" class="grid-stack"></div>
          <div id="dashboardEmpty" class="empty d-none">
            <p class="empty-title">No widgets yet</p>
            <p class="empty-subtitle text-secondary">Click Customize, then Add widget to build your dashboard.</p>
          </div>
        </div>
      </div>
    </div>

    <div class="modal modal-blur fade" id="dashSettingsModal" tabindex="-1" aria-labelledby="dashSettingsTitle" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="dashSettingsTitle">Widget settings</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" id="dashSettingsBody"></div>
          <div class="modal-footer">
            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" id="dashSettingsApply">Apply</button>
          </div>
        </div>
      </div>
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="dashCatalogPanel" aria-labelledby="dashCatalogTitle">
      <div class="offcanvas-header">
        <h2 class="offcanvas-title" id="dashCatalogTitle">Add widget</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
      </div>
      <div class="offcanvas-body">
        <input type="search" class="form-control" id="dashCatalogSearch" placeholder="Search widgets…" autocomplete="off">
        <div id="dashCatalogList"></div>
      </div>
    </div>
@endsection

@push('scripts')
<script src="/assets/gridstack/gridstack-all.js"></script>
<script src="/assets/chartjs/chart.umd.min.js"></script>
<script src="/js/dashboard-widgets.js"></script>
@endpush
