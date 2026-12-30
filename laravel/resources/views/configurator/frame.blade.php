@extends('layouts.app')

@section('title', 'Entry Builder')

@section('content')
@php
  // Split layout (default at /config): job/entry tree on the left, builder on the right. Classic layout lives at /config/classic. Same page, same JS.
  $split = $split ?? true;
@endphp
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Configurator</div>
          <h1 class="page-title">Entry Builder</h1>
          <p class="text-muted">Configure an opening and generate its frame extrusion / hardware BOM from the catalog</p>
        </div>
        <div class="col-auto ms-auto d-print-none">
          <div class="btn-list">
            <a href="{{ $split ? '/config/classic' : '/config' }}" class="btn btn-outline-secondary" title="Switch layout"><i class="ti {{ $split ? 'ti-layout-rows' : 'ti-layout-sidebar' }} me-1"></i>{{ $split ? 'Classic Layout' : 'Split Layout' }}</a>
            <a href="/config/admin" class="btn btn-outline-secondary" data-permission="configurator.catalog.manage"><i class="ti ti-settings me-1"></i>Catalog Admin</a>
            <button class="btn btn-outline-primary" onclick="fbOpenScheduleImport()" data-permission="configurator.edit"><i class="ti ti-table-import me-1"></i>Import Door Schedule</button>
            <button class="btn btn-primary" onclick="fbOpenNewModal()" data-permission="configurator.edit"><i class="ti ti-plus me-1"></i>New Configuration</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="{{ $split ? 'container-fluid' : 'container-xl' }}">
      <div class="row row-cards">
        {{-- Entry selection: one wide bar (job -> entry) so the working area below gets the full width. --}}
        <div class="col-12 {{ $split ? 'd-none' : '' }}">
          <div class="card" id="fb-entry-bar">
            <div class="card-body py-2">
              <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-xl-3">
                  <label class="form-label mb-1 small text-secondary" for="fb-list-job-filter">Job</label>
                  <select class="form-select" id="fb-list-job-filter" onchange="fbOnJobChange()" data-sort>
                    <option value="">All Jobs</option>
                  </select>
                </div>
                <div class="col-12 col-md-5 col-xl-5">
                  <label class="form-label mb-1 small text-secondary" for="fb-entry-select">Entry / Door <span class="text-muted" id="fb-entry-count"></span></label>
                  <div class="input-group">
                    <button type="button" class="btn btn-icon" id="fb-entry-prev" onclick="fbStep(-1)" title="Previous entry" aria-label="Previous entry"><i class="ti ti-chevron-left"></i></button>
                    <select class="form-select" id="fb-entry-select" onchange="fbOnEntryChange()" data-sort>
                      <option value="">Select an entry&hellip;</option>
                    </select>
                    <button type="button" class="btn btn-icon" id="fb-entry-next" onclick="fbStep(1)" title="Next entry" aria-label="Next entry"><i class="ti ti-chevron-right"></i></button>
                  </div>
                </div>
                <div class="col-12 col-md-auto d-flex align-items-center gap-2 pb-1" id="fb-entry-badges"></div>
              </div>
            </div>
          </div>
        </div>

        @if($split)
        <div class="col-lg-3 col-xl-2">
          <div class="card fb-pane" id="fb-tree-card">
            <div class="card-header flex-column align-items-stretch gap-2">
              <div class="input-icon">
                <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                <input type="text" class="form-control" placeholder="Search job, name or door tag..." id="fb-tree-search" autocomplete="off" oninput="fbRenderTree()">
              </div>
              <div class="d-flex gap-2 align-items-center">
                <select class="form-select form-select-sm" id="fb-tree-status" onchange="fbRenderTree()">
                  <option value="">All statuses</option>
                  <option value="draft">Draft</option>
                  <option value="reserved">Reserved</option>
                  <option value="pre_released">Pre-released (doors)</option>
                  <option value="awaiting_wo">Pre-released, awaiting WO</option>
                  <option value="cut_released">Cut released</option>
                  <option value="released">Released</option>
                  <option value="in_progress">In progress</option>
                  <option value="completed">Completed</option>
                </select>
                <div class="btn-group">
                  <button class="btn btn-sm btn-icon" title="Expand all" onclick="fbSetAllJobs(true)"><i class="ti ti-arrows-diagonal"></i></button>
                  <button class="btn btn-sm btn-icon" title="Collapse all" onclick="fbSetAllJobs(false)"><i class="ti ti-arrows-diagonal-minimize-2"></i></button>
                </div>
              </div>
            </div>
            <div class="card-body p-2 fb-scroll"><div id="fb-tree"></div></div>
            <div class="card-footer text-muted small" id="fb-tree-count"></div>
          </div>
        </div>
        @endif

        <div class="{{ $split ? 'col-lg-9 col-xl-10' : 'col-12' }}" id="fb-empty">
          <div class="card">
            <div class="empty">
              <div class="empty-icon"><i class="ti ti-door fs-1"></i></div>
              <p class="empty-title">Choose a job and an entry</p>
              <p class="empty-subtitle text-secondary">Pick one above to configure its frame, door and hardware, or create a new entry.</p>
            </div>
          </div>
        </div>

        <div class="{{ $split ? 'col-lg-9 col-xl-10' : 'col-12' }}" id="fb-detail-col" style="display:none">
          <div class="card mb-3">
            <div class="card-header flex-wrap row-gap-2">
              <div>
                <h3 class="card-title" id="fb-detail-title">—</h3>
                <div class="text-muted" id="fb-detail-subtitle"></div>
              </div>
              <div class="card-actions d-flex flex-wrap align-items-center gap-2">
                <span class="badge" id="fb-status-badge"></span>
                <button class="btn btn-outline-secondary" id="fb-cost-btn" onclick="fbOpenCost()" data-permission="pricing.view" title="Material cost from the BOM and each item's net price"><i class="ti ti-currency-dollar me-1"></i>Cost</button>
                <button class="btn btn-success" id="fb-release-btn" onclick="fbOpenRelease('full')" data-permission="configurator.release"><i class="ti ti-lock me-1"></i>Release&hellip;</button>
                <div class="dropdown" id="fb-assign-wrap" style="display:none" data-permission="configurator.release">
                  <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Move the pre-released doors onto the work order issued for this opening"><i class="ti ti-arrow-right me-1"></i>Assign to WO</button>
                  <div class="dropdown-menu dropdown-menu-end" id="fb-assign-menu"></div>
                </div>
                <button class="btn btn-outline-danger" id="fb-unrelease-btn" onclick="fbUnrelease()" style="display:none" data-permission="configurator.release"><i class="ti ti-lock-open me-1"></i>Un-release</button>
                <div class="dropdown">
                  <button type="button" class="btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button>
                  <div class="dropdown-menu dropdown-menu-end">
                    <button type="button" class="dropdown-item" id="fb-reserve-toggle-btn" onclick="fbToggleReserve()" style="display:none" data-permission="configurator.release"><i class="ti ti-bookmark me-2"></i>Reserve</button>
                    <button type="button" class="dropdown-item" id="fb-material-btn" onclick="fbOpenMaterial()" style="display:none" data-permission="configurator.view" title="Preview the stock this draft would consume before reserving"><i class="ti ti-list-details me-2"></i>Material</button>
                    <button type="button" class="dropdown-item" id="fb-reserve-btn" onclick="fbCreateReservation()" style="display:none" data-permission="configurator.release"><i class="ti ti-package me-2"></i>Create Reservation</button>
                    <button type="button" class="dropdown-item" id="fb-prerelease-btn" onclick="fbOpenRelease('pre')" style="display:none" data-permission="configurator.release" title="Release only the doors to the shop ahead of the work order; the frame stays editable"><i class="ti ti-door-enter me-2"></i>Pre-release doors&hellip;</button>
                    <button type="button" class="dropdown-item" id="fb-undo-prerelease-btn" onclick="fbUndoPreRelease()" style="display:none" data-permission="configurator.release"><i class="ti ti-arrow-back-up me-2"></i>Undo pre-release</button>
                    <button type="button" class="dropdown-item" id="fb-cutrelease-btn" onclick="fbOpenRelease('cut')" style="display:none" data-permission="configurator.release" title="Send the cut list to CutFlow now; hardware stays editable"><i class="ti ti-cut me-2"></i>Release to CutFlow&hellip;</button>
                    <div class="dropdown-divider"></div>
                    <button type="button" class="dropdown-item" id="fb-edit-btn" onclick="fbOpenEditModal()" data-permission="configurator.edit"><i class="ti ti-pencil me-2"></i>Edit Details</button>
                    <button type="button" class="dropdown-item" onclick="fbOpenDuplicateModal()" data-permission="configurator.edit"><i class="ti ti-copy me-2"></i>Duplicate</button>
                    <button type="button" class="dropdown-item" onclick="fbOpenMergeModal()" data-permission="configurator.edit" title="Join the other leaf of a pair that has its own tag"><i class="ti ti-arrows-join me-2"></i>Merge as Pair</button>
                    <div class="dropdown-divider"></div>
                    <button type="button" class="dropdown-item" onclick="fbExportPdf()" data-permission="configurator.view"><i class="ti ti-file-download me-2"></i>Export PDF</button>
                    <button type="button" class="dropdown-item" onclick="fbExportCsv()" data-permission="configurator.view"><i class="ti ti-file-spreadsheet me-2"></i>Export CSV</button>
                    <button type="button" class="dropdown-item" onclick="window.open('/config/labels?config=' + fbSelectedId, '_blank')" data-permission="configurator.view"><i class="ti ti-tag me-2"></i>Labels</button>
                    <div class="dropdown-divider"></div>
                    <button type="button" class="dropdown-item text-danger" id="fb-delete-btn" onclick="fbDeleteConfig()" data-permission="configurator.delete" title="Delete this configuration (admin)"><i class="ti ti-trash me-2"></i>Delete</button>
                  </div>
                </div>
              </div>
            </div>
            <div class="card-body py-2 d-none" id="fb-linked-banner">
              <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0 py-2">
                <div><i class="ti ti-link me-1"></i><span id="fb-linked-text"></span></div>
                <div class="btn-list">
                  <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fbUnlink('single')" data-permission="configurator.edit">Unlink This One</button>
                  <button type="button" class="btn btn-sm btn-outline-danger" onclick="fbUnlink('all')" data-permission="configurator.edit">Unlink All</button>
                </div>
              </div>
            </div>
            <div class="card-body" id="fb-validation-errors"></div>
          </div>

          <div class="card mb-3">
            <div class="card-header p-0">
              <ul class="nav nav-tabs" data-bs-toggle="tabs" role="tablist">
                <li class="nav-item" role="presentation">
                  <a href="#fb-tab-opening" class="nav-link active" data-bs-toggle="tab" role="tab">Opening</a>
                </li>
                <li class="nav-item" role="presentation" id="fb-tab-frame-nav" style="display:none">
                  <a href="#fb-tab-frame" class="nav-link" data-bs-toggle="tab" role="tab">Frame</a>
                </li>
                <li class="nav-item" role="presentation" id="fb-tab-door-nav" style="display:none">
                  <a href="#fb-tab-door" class="nav-link" id="fb-door-tab-link" data-bs-toggle="tab" role="tab" data-leaf="active">Door</a>
                </li>
                <li class="nav-item" role="presentation" id="fb-tab-door2-nav" style="display:none">
                  <a href="#fb-tab-door" class="nav-link" id="fb-door2-tab-link" data-bs-toggle="tab" role="tab" data-leaf="inactive">Door 2</a>
                </li>
                <li class="nav-item" role="presentation">
                  <a href="#fb-tab-hardware" class="nav-link" data-bs-toggle="tab" role="tab">Hardware</a>
                </li>
              </ul>
            </div>
            <div class="card-body">
              <div id="fb-rule-messages"></div>
              <div class="tab-content">

                <div class="tab-pane active show" id="fb-tab-opening" role="tabpanel">
                  <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fbOpenGlobalSettings()" data-permission="configurator.catalog.manage" title="Global gap settings">
                      <i class="ti ti-settings me-1"></i>Global Settings
                    </button>
                  </div>
                  <div class="alert alert-info py-2" id="fb-op-schedule-note" style="display:none"></div>
                  <form id="fb-opening-form" class="row g-3">
                    <div class="col-md-4">
                      <label class="form-label">Scope</label>
                      <select class="form-select" id="fb-op-scope">
                        <option value="door_and_frame">Door and Frame</option>
                        <option value="frame_only">Frame Only</option>
                        <option value="door_only">Door Only</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Opening Type</label>
                      <select class="form-select" id="fb-op-type" onchange="fbToggleHand()">
                        <option value="single">Single</option>
                        <option value="pair">Pair</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Finish</label>
                      <select class="form-select" id="fb-op-finish">
                        <option value="c2">C2 - Clear Anodized</option>
                        <option value="db">DB - Dark Bronze</option>
                        <option value="bl">BL - Black</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Glazing</label>
                      <select class="form-select" id="fb-op-glazing"></select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Manufacturer</label>
                      <select class="form-select" id="fb-op-manufacturer">@foreach (\App\Services\Configurator\BackerSelection::MANUFACTURERS as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select>
                      <div class="form-text" id="fb-op-manufacturer-hint" style="display:none">Set by the frame system.</div>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Backers</label>
                      <select class="form-select" id="fb-op-backers"><option value="">Same as manufacturer</option>@foreach (\App\Services\Configurator\BackerSelection::BACKER_CHOICES as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select>
                      <div class="form-text">Applies to door and frame backers. "Same as manufacturer" means Kawneer (if available) for Kawneer openings. Individual hardware items can override it.</div>
                    </div>

                    <div class="col-12"><hr class="my-2"></div>

                    <div class="col-md-4" id="fb-op-hand-single-wrap">
                      <label class="form-label">Hand</label>
                      <select class="form-select" id="fb-op-hand-single">
                        <option value="lh_inswing">LH Inswing</option>
                        <option value="rh_inswing">RH Inswing</option>
                        <option value="lhr">LHR</option>
                        <option value="rhr">RHR</option>
                      </select>
                    </div>
                    <div class="col-md-4" id="fb-op-hand-pair-wrap" style="display:none">
                      <label class="form-label">Hand (Pair)</label>
                      <select class="form-select" id="fb-op-hand-pair" onchange="fbCheckNonStandardPairHand(this)">
                        <option value="rhr_active">RHR Active</option>
                        <option value="lhra_active">LHR Active</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Hinging</label>
                      <select class="form-select" id="fb-op-hinging" onchange="fbToggleButtHingeFields()">
                        <option value="continuous">Continuous</option>
                        <option value="butt">Butt</option>
                        <option value="pivot_offset">Pivot Offset</option>
                        <option value="pivot_center">Pivot Center</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Opening Degree <span class="text-muted small">(overhead stop)</span></label>
                      <select class="form-select" id="fb-op-angle">
                        <option value="85">85°</option>
                        <option value="90">90°</option>
                        <option value="95">95°</option>
                        <option value="100">100°</option>
                        <option value="105">105°</option>
                        <option value="110">110°</option>
                      </select>
                    </div>
                    <div class="col-md-4" id="fb-op-angle-inactive-wrap" style="display:none">
                      <label class="form-label">Inactive Leaf Degree <span class="text-muted small">(overhead stop)</span></label>
                      <select class="form-select" id="fb-op-angle-inactive">
                        <option value="">Same as active</option>
                        <option value="85">85°</option>
                        <option value="90">90°</option>
                        <option value="95">95°</option>
                        <option value="100">100°</option>
                        <option value="105">105°</option>
                        <option value="110">110°</option>
                      </select>
                    </div>
                    <div class="col-md-4" id="fb-op-butt-hinge-count-wrap" style="display:none">
                      <label class="form-label">Number of Hinges</label>
                      <input type="number" step="1" min="2" max="20" class="form-control" id="fb-op-butt-hinge-count">
                    </div>
                    <div class="col-md-4" id="fb-op-hinge-standard-wrap" style="display:none">
                      <label class="form-label">Hinge Spacing Standard</label>
                      <select class="form-select" id="fb-op-hinge-standard"></select>
                    </div>
                    <div class="col-12" id="fb-op-hinge-locations-wrap" style="display:none">
                      <div class="text-muted small" id="fb-op-hinge-locations"></div>
                    </div>

                    <div class="col-12"><hr class="my-2"></div>

                    <div class="col-md-4">
                      <label class="form-label">Door Opening Width (in)</label>
                      <input type="number" step="any" class="form-control" id="fb-op-width" required>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Door Opening Height (in)</label>
                      <input type="number" step="any" class="form-control" id="fb-op-height" required>
                    </div>
                    <div class="col-md-4" id="fb-op-split-wrap" style="display:none">
                      <label class="form-label" for="fb-op-split">Leaf sizes</label>
                      <select class="form-select" id="fb-op-split" onchange="fbToggleSplit(true)">
                        <option value="equal">Equal</option>
                        <option value="unequal">Unequal pair</option>
                      </select>
                      <div class="form-text" id="fb-op-split-equal"></div>
                    </div>
                    <div class="col-md-4 fb-op-leaf-width" style="display:none">
                      <label class="form-label" id="fb-op-active-label">Active leaf width (in)</label>
                      <input type="number" step="any" class="form-control" id="fb-op-active-leaf">
                    </div>
                    <div class="col-md-4 fb-op-leaf-width" style="display:none">
                      <label class="form-label" id="fb-op-inactive-label">Inactive leaf width (in)</label>
                      <input type="number" step="any" class="form-control" id="fb-op-inactive-leaf">
                    </div>
                    <div class="col-12 form-text fb-op-leaf-width mt-0" style="display:none">The two add up to the door opening width: type either one and the other follows.</div>

                    <div class="col-12">
                      <button type="submit" class="btn btn-primary" data-permission="configurator.edit">Save Opening Specs</button>
                    </div>
                  </form>
                </div>

                <div class="tab-pane" id="fb-tab-frame" role="tabpanel">
                  <form id="fb-frame-form" class="mb-4">
                    <div class="row g-3">
                      <div class="col-md-4">
                        <label class="form-label">Frame System</label>
                        <select class="form-select" id="fb-frame-system" onchange="fbFilterSeries()" data-sort></select>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label">Frame Series</label>
                        <select class="form-select" id="fb-frame-series" required data-sort></select>
                      </div>
                      <div class="col-md-3 form-check form-switch pt-4">
                        <input class="form-check-input" type="checkbox" id="fb-frame-threshold">
                        <label class="form-check-label">Has Threshold</label>
                      </div>
                    </div>

                    <hr>

                    <div class="border rounded p-3">
                      <div class="row g-3">
                        <div class="col-md-3 form-check form-switch pt-4">
                          <input class="form-check-input" type="checkbox" id="fb-frame-transom" onchange="fbToggleTransom()">
                          <label class="form-check-label">Has Transom</label>
                        </div>
                        <div class="col-md-4" id="fb-frame-transom-glazing-wrap" style="display:none">
                          <label class="form-label">Transom Glazing</label>
                          <select class="form-select" id="fb-frame-transom-glazing">
                            <option value="0.25">1/4"</option>
                            <option value="0.5">1/2"</option>
                            <option value="1.0">1"</option>
                          </select>
                        </div>
                        <div class="col-md-4" id="fb-frame-height-wrap" style="display:none">
                          <label class="form-label">Total Frame Height (in)</label>
                          <input type="number" step="any" class="form-control" id="fb-frame-height">
                        </div>
                      </div>
                    </div>

                    <hr>

                    <button type="submit" class="btn btn-primary" data-permission="configurator.edit">Save Frame Configuration</button>
                  </form>

                  <hr>
                  <div class="alert alert-warning py-2 d-none" id="fb-frame-rule-stale">
                    <i class="ti ti-alert-triangle me-1"></i>These parts are out of date: the opening, its hardware or the catalog changed since they were generated.
                    <a href="#" class="alert-link" onclick="fbGenerateParts(); return false;" data-permission="configurator.edit">Generate / Recalculate</a> to apply it.
                  </div>
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <h4 class="mb-0">Frame Parts BOM</h4>
                    <div class="btn-list">
                      <button class="btn btn-outline-primary btn-sm" onclick="fbAddManualPart('frame')" data-permission="configurator.edit"><i class="ti ti-plus me-1"></i>Add Manual Part</button>
                      <button class="btn btn-primary btn-sm" onclick="fbGenerateParts()" data-permission="configurator.edit"><i class="ti ti-refresh me-1"></i>Generate / Recalculate</button>
                    </div>
                  </div>
                  <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                      <thead><tr><th>Part</th><th>Product</th><th>Length</th><th>Qty</th><th>Source</th><th class="w-1"></th></tr></thead>
                      <tbody id="fb-parts-tbody"></tbody>
                    </table>
                    <div class="text-muted p-3" id="fb-parts-empty">No parts yet — save a frame series above, then click Generate.</div>
                  </div>
                </div>

                <div class="tab-pane" id="fb-tab-door" role="tabpanel">
                  <div class="alert alert-info py-2" id="fb-door-leaf-note" style="display:none"></div>
                  <div class="alert alert-warning py-2" id="fb-door-maker-note" style="display:none"></div>
                  <form id="fb-door-form" class="row g-3 mb-4">
                    <div class="col-md-4">
                      <label class="form-label">Door Series</label>
                      <select class="form-select" id="fb-door-series" onchange="fbFilterDoorStiles(true)" required>
                        <option value="STANDARD">Standard</option>
                        <option value="THERMAL">Thermal</option>
                        <option value="MONUMENTAL">Heavy Duty</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Stile Width</label>
                      <select class="form-select" id="fb-door-stile" onchange="fbApplyStandardRails()" required data-sort></select>
                    </div>
                    <div class="col-md-4 text-muted small d-flex align-items-end pb-2">
                      Handing, hinging, glazing and bottom gap are set on the Opening tab.
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Top Rail</label>
                      <select class="form-select" id="fb-door-toprail" required></select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Bottom Rail</label>
                      <select class="form-select" id="fb-door-botrail" required></select>
                    </div>
                    <div class="col-md-4">
                      <label class="form-label">Mid Rail Qty</label>
                      <select class="form-select" id="fb-door-midqty" onchange="fbToggleMidRail()">
                        <option value="0">None</option>
                        <option value="1">1</option>
                        <option value="2">2</option>
                      </select>
                    </div>
                    <div class="col-md-4" id="fb-door-midrail-wrap" style="display:none">
                      <label class="form-label">Mid Rail</label>
                      <select class="form-select" id="fb-door-midrail"></select>
                    </div>
                    <div class="col-md-4" id="fb-door-midloc1-wrap" style="display:none">
                      <label class="form-label">Mid Rail Location #1 (in from bottom)</label>
                      <input type="number" step="any" class="form-control" id="fb-door-midloc1">
                    </div>
                    <div class="col-md-4" id="fb-door-midloc2-wrap" style="display:none">
                      <label class="form-label">Mid Rail Location #2 (in from bottom)</label>
                      <input type="number" step="any" class="form-control" id="fb-door-midloc2">
                    </div>
                    <div class="col-12">
                      <button type="submit" class="btn btn-primary" data-permission="configurator.edit">Save Door Configuration</button>
                    </div>
                  </form>

                  <hr>
                  <div class="alert alert-warning py-2 d-none" id="fb-door-rule-stale">
                    <i class="ti ti-alert-triangle me-1"></i>These parts are out of date: the opening, its hardware or the catalog changed since they were generated.
                    <a href="#" class="alert-link" onclick="fbGenerateDoorParts(); return false;" data-permission="configurator.edit">Generate / Recalculate</a> to apply it.
                  </div>
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <h4 class="mb-0">Door Parts BOM</h4>
                    <div class="btn-list">
                      <button class="btn btn-outline-primary btn-sm" onclick="fbAddManualPart('door')" data-permission="configurator.edit"><i class="ti ti-plus me-1"></i>Add Manual Part</button>
                      <button class="btn btn-primary btn-sm" onclick="fbGenerateDoorParts()" data-permission="configurator.edit"><i class="ti ti-refresh me-1"></i>Generate / Recalculate</button>
                    </div>
                  </div>
                  <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                      <thead><tr><th>Part</th><th>Product</th><th>Length</th><th>Qty</th><th>Source</th><th class="w-1"></th></tr></thead>
                      <tbody id="fb-door-parts-tbody"></tbody>
                    </table>
                    <div class="text-muted p-3" id="fb-door-parts-empty">No parts yet — save a door configuration above, then click Generate.</div>
                  </div>
                </div>

                <div class="tab-pane" id="fb-tab-hardware" role="tabpanel">
                  <div class="card card-sm mb-3" id="fb-hwset-card">
                    <div class="card-body">
                      <div class="d-flex flex-wrap gap-2 align-items-end">
                        <div class="flex-fill" style="min-width:220px">
                          <label class="form-label mb-1">Apply a hardware set</label>
                          <select class="form-select" id="fb-hwset-select" data-sort><option value="">— choose a set —</option></select>
                        </div>
                        <button type="button" class="btn btn-primary" id="fb-hwset-apply-btn" onclick="fbApplyHardwareSet()" data-permission="configurator.edit"><i class="ti ti-package-import me-1"></i>Apply set</button>
                      </div>
                      <div class="form-text">Applying a set links all of its hardware to this opening. Those items follow later changes to the set; editing any of them detaches the set from this opening (after a confirmation) and leaves its hardware here as normal editable items.</div>
                      <div id="fb-hwset-applied" class="mt-2"></div>
                    </div>
                  </div>
                  <ul class="nav nav-pills mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                      <a href="#fb-hw-sub-standard" class="nav-link active" data-bs-toggle="tab" role="tab"><i class="ti ti-checklist me-1"></i>Standard Hardware</a>
                    </li>
                    <li class="nav-item" role="presentation">
                      <a href="#fb-hw-sub-custom" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-tools me-1"></i>Custom Hardware</a>
                    </li>
                  </ul>
                  <div class="tab-content">
                  <div class="tab-pane active show" id="fb-hw-sub-standard" role="tabpanel">
                    <ul class="nav nav-tabs mb-3" role="tablist">
                      <li class="nav-item" role="presentation"><a href="#fb-hws-selection" class="nav-link active" data-bs-toggle="tab" role="tab"><i class="ti ti-checklist me-1"></i>Hardware Selection</a></li>
                      <li class="nav-item" role="presentation"><a href="#fb-hws-linked" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-link me-1"></i>Linked Hardware <span class="badge bg-secondary-lt ms-1" id="fb-hws-linked-count">0</span></a></li>
                      <li class="nav-item" role="presentation"><a href="#fb-hws-values" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-adjustments-horizontal me-1"></i>Prep Values</a></li>
                      <li class="nav-item" role="presentation"><a href="#fb-hws-bom" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-list-details me-1"></i>Hardware BOM <span class="badge bg-secondary-lt ms-1" id="fb-hws-bom-count">0</span></a></li>
                    </ul>
                    <div class="tab-content">
                      <div class="tab-pane active show" id="fb-hws-selection" role="tabpanel">
                    <div class="text-muted small mb-3">Tick the VOS Standard hardware this opening gets. Apply adds, updates and removes links to match; use Custom Hardware for anything not listed here.</div>
                    <div class="row g-2 align-items-end mb-3">
                      <div class="d-none">
                        <label class="form-label">Series</label>
                        <select class="form-select" id="fb-hws-series">
                          <option value="Standard">Standard</option>
                          <option value="Thermal">Thermal</option>
                          <option value="Monumental">Heavy Duty</option>
                        </select>
                      </div>
                      <div class="col-auto">
                        <button type="button" class="btn btn-primary" onclick="fbApplyStandardHardware()" data-permission="configurator.edit"><i class="ti ti-check me-1"></i>Apply Standard Hardware</button>
                      </div>
                    </div>
                    <div class="row g-3" id="fb-hws-sections"></div>
                      </div>
                      <div class="tab-pane" id="fb-hws-linked" role="tabpanel">
                        <table class="table table-vcenter card-table">
                          <thead><tr><th>Item</th><th>Category</th><th>Backers</th><th>Leaf</th><th>Qty</th><th class="w-1"></th></tr></thead>
                          <tbody id="fb-hws-links-tbody"></tbody>
                        </table>
                        <div class="text-muted p-3" id="fb-hws-links-empty">No standard hardware linked yet.</div>
                      </div>
                      <div class="tab-pane" id="fb-hws-values" role="tabpanel">
                        <div class="text-muted small mb-3">Prep values for this opening. They start from the hardware's catalog standard; change one here to override it for this configuration only (the catalog is not touched), or reset it to go back to the standard. Recalculate the Hardware BOM after changing values.</div>
                        <div id="fb-hws-resolved"></div>
                        <div class="text-muted p-3" id="fb-hws-resolved-empty">No prep values yet &mdash; link hardware first.</div>
                      </div>
                      <div class="tab-pane" id="fb-hws-bom" role="tabpanel">
                        <div class="alert alert-warning py-2 d-none" id="fb-hws-bom-stale">
                          <i class="ti ti-alert-triangle me-1"></i>These parts are out of date: the opening, its hardware or the catalog changed since they were generated. Recalculate to update them.
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <div class="text-muted small">Parts generated from the VOS Standard hardware on this opening. Generate / Recalculate rebuilds the whole hardware BOM, standard and custom.</div>
                          <button class="btn btn-primary btn-sm" onclick="fbGenerateHardwareParts()" data-permission="configurator.edit"><i class="ti ti-refresh me-1"></i>Generate / Recalculate</button>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Part</th><th>Product</th><th>Qty</th><th>Source</th><th class="w-1"></th></tr></thead>
                            <tbody id="fb-hws-parts-tbody"></tbody>
                          </table>
                          <div class="text-muted p-3" id="fb-hws-parts-empty">No standard hardware parts yet &mdash; select hardware, then click Generate.</div>
                        </div>
                        <div class="mt-3 d-none" id="fb-hws-parts-unsorted">
                          <h5 class="mb-1">Not yet sorted</h5>
                          <div class="text-muted small mb-2">Generated before backers, covers and fasteners were tied to their hardware. Click Generate / Recalculate to sort them into Standard or Custom.</div>
                          <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                              <thead><tr><th>Part</th><th>Product</th><th>Qty</th><th>Source</th><th class="w-1"></th></tr></thead>
                              <tbody id="fb-hws-parts-unsorted-tbody"></tbody>
                            </table>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                  <div class="tab-pane" id="fb-hw-sub-custom" role="tabpanel">
                    <ul class="nav nav-tabs mb-3" role="tablist">
                      <li class="nav-item" role="presentation"><a href="#fb-hwc-add" class="nav-link active" data-bs-toggle="tab" role="tab"><i class="ti ti-plus me-1"></i>Add Hardware</a></li>
                      <li class="nav-item" role="presentation"><a href="#fb-hwc-linked" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-link me-1"></i>Linked Hardware <span class="badge bg-secondary-lt ms-1" id="fb-hwc-linked-count">0</span></a></li>
                      <li class="nav-item" role="presentation"><a href="#fb-hwc-values" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-adjustments-horizontal me-1"></i>Prep Values</a></li>
                      <li class="nav-item" role="presentation"><a href="#fb-hwc-bom" class="nav-link" data-bs-toggle="tab" role="tab"><i class="ti ti-list-details me-1"></i>Hardware BOM <span class="badge bg-secondary-lt ms-1" id="fb-hwc-bom-count">0</span></a></li>
                    </ul>
                    <div class="tab-content">
                      <div class="tab-pane active show" id="fb-hwc-add" role="tabpanel">
                  <input type="hidden" id="fb-hw-scope" value="custom">
                  <form id="fb-hardware-add-form" class="row g-2 align-items-end mb-3">
                    <div class="col-md-3">
                      <label class="form-label">Category</label>
                      <select class="form-select" id="fb-hw-category" onchange="fbFilterHwItems()" required data-sort></select>
                    </div>
                    <div class="col-md-2">
                      <label class="form-label">Manufacturer</label>
                      <select class="form-select" id="fb-hw-manufacturer" onchange="fbOnHwManufacturerChange()" data-sort></select>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label">Item</label>
                      <select class="form-select" id="fb-hw-item" required onchange="fbRenderHwFunctionPicker()" data-sort></select>
                    </div>
                    <div class="d-none">
                      <label class="form-label">Series</label>
                      <select class="form-select" id="fb-hw-series">
                        <option value="Standard">Standard</option>
                        <option value="Thermal">Thermal</option>
                        <option value="Monumental">Heavy Duty</option>
                      </select>
                    </div>
                    <div class="col-md-2" id="fb-hw-leaf-wrap" style="display:none">
                      <label class="form-label">Leaf</label>
                      <select class="form-select" id="fb-hw-leaf">
                        <option value="both">Both</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                      </select>
                    </div>
                    <div class="col-md-1">
                      <label class="form-label">Qty</label>
                      <input type="number" class="form-control" id="fb-hw-qty" value="1" min="1">
                    </div>
                    <div class="col-md-1">
                      <button type="submit" class="btn btn-primary w-100" data-permission="configurator.edit"><i class="ti ti-plus"></i></button>
                    </div>
                    <div class="col-12 small">
                      <a href="#" onclick="event.preventDefault(); fbToggleHwQuickAdd()">+ Add new part</a>
                      <div id="fb-hw-quickadd-form" class="d-none d-flex gap-2 mt-1 align-items-center">
                        <select class="form-select form-select-sm" id="fb-hw-qa-mfr" aria-label="Manufacturer" style="max-width:200px"></select>
                        <input type="text" class="form-control form-control-sm" id="fb-hw-qa-name" placeholder="Part name" style="max-width:220px">
                        <input type="text" class="form-control form-control-sm" id="fb-hw-qa-pn" placeholder="PN" style="max-width:140px">
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="fbHwQuickAddSave()">Add</button>
                      </div>
                    </div>
                    <div class="col-12" id="fb-hw-companions"></div>
                    <div class="col-12" id="fb-hw-functions-wrap" style="display:none">
                      <label class="form-label mb-1">Functions</label>
                      <div id="fb-hw-functions" class="d-flex flex-wrap gap-3"></div>
                    </div>
                  </form>
                      </div>
                      <div class="tab-pane" id="fb-hwc-linked" role="tabpanel">
                        <div class="text-muted small mb-2 fb-hwc-includes-standard">Everything linked to this opening, including the standard hardware chosen in the Standard Hardware tab (marked <span class="badge bg-blue-lt">Standard</span>).</div>
                        <table class="table table-vcenter card-table">
                          <thead><tr><th>Item</th><th>Category</th><th>Backers</th><th>Leaf</th><th>Qty</th><th class="w-1"></th></tr></thead>
                          <tbody id="fb-hwc-links-tbody"></tbody>
                        </table>
                        <div class="text-muted p-3" id="fb-hwc-links-empty">No hardware linked yet.</div>
                      </div>
                      <div class="tab-pane" id="fb-hwc-values" role="tabpanel">
                        <div class="text-muted small mb-2 fb-hwc-includes-standard">Includes the standard hardware linked to this opening.</div>
                        <div class="text-muted small mb-3">Prep values for this opening. They start from the hardware's catalog standard; change one here to override it for this configuration only (the catalog is not touched), or reset it to go back to the standard. Recalculate the Hardware BOM after changing values.</div>
                        <div id="fb-hwc-resolved"></div>
                        <div class="text-muted p-3" id="fb-hwc-resolved-empty">No prep values yet &mdash; link hardware first.</div>
                      </div>
                      <div class="tab-pane" id="fb-hwc-bom" role="tabpanel">
                        <div class="alert alert-warning py-2 d-none" id="fb-hwc-bom-stale">
                          <i class="ti ti-alert-triangle me-1"></i>These parts are out of date: the opening, its hardware or the catalog changed since they were generated. Recalculate to update them.
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <div class="text-muted small">The whole hardware BOM for this opening: standard and custom hardware with their backers, covers and fasteners, plus any manually added parts. Generate / Recalculate rebuilds it.</div>
                          <button class="btn btn-primary btn-sm" onclick="fbGenerateHardwareParts()" data-permission="configurator.edit"><i class="ti ti-refresh me-1"></i>Generate / Recalculate</button>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Part</th><th>Product</th><th>Qty</th><th>Source</th><th class="w-1"></th></tr></thead>
                            <tbody id="fb-hwc-parts-tbody"></tbody>
                          </table>
                          <div class="text-muted p-3" id="fb-hwc-parts-empty">No hardware parts yet &mdash; link hardware, then click Generate.</div>
                        </div>
                        <div class="mt-3 d-none" id="fb-hwc-parts-unsorted">
                          <h5 class="mb-1">Not yet sorted</h5>
                          <div class="text-muted small mb-2">Generated before backers, covers and fasteners were tied to their hardware. Click Generate / Recalculate to sort them into Standard or Custom.</div>
                          <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                              <thead><tr><th>Part</th><th>Product</th><th>Qty</th><th>Source</th><th class="w-1"></th></tr></thead>
                              <tbody id="fb-hwc-parts-unsorted-tbody"></tbody>
                            </table>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div><!-- /fb-hw-sub-custom -->
                  </div><!-- /hw sub tab-content -->
                </div>

              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>

<!-- New Configuration Modal -->
<div class="modal modal-blur fade" id="fb-schedule-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Import door schedule</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="text-muted small">A CSV with <strong>Heading ID</strong> and <strong>Door Number</strong> columns, and optionally HwSet, Width, Height (the door opening, such as 3'0"), Hand, Degree Active and Degree Inactive.
          Each Heading ID becomes a hardware set on the job and each door a draft configuration that follows it. Hinging and finish are entered afterwards.</p>
        <div class="row g-2 align-items-end">
          <div class="col-md-5"><label class="form-label mb-1" for="fb-sched-job">Job</label><select class="form-select" id="fb-sched-job" onchange="fbScheduleChanged()" data-sort></select></div>
          <div class="col-md-3"><label class="form-label mb-1" for="fb-sched-scope">Scope for every door</label>
            <select class="form-select" id="fb-sched-scope" onchange="fbScheduleChanged()">
              <option value="door_and_frame">Door and Frame</option><option value="door_only">Door Only</option><option value="frame_only">Frame Only</option>
            </select></div>
          <div class="col-md-4"><label class="form-label mb-1" for="fb-sched-file">Schedule file</label><input type="file" class="form-control" id="fb-sched-file" accept=".csv,.txt" onchange="fbScheduleChanged()"></div>
        </div>
        <div id="fb-sched-result" class="mt-3" aria-live="polite"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-outline-primary" id="fb-sched-preview" onclick="fbSchedulePreview()">Preview</button>
        <button type="button" class="btn btn-primary" id="fb-sched-create" onclick="fbScheduleCreate()" disabled>Create</button>
      </div>
    </div>
  </div>
</div>

<div class="modal modal-blur fade" id="fb-new-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="fb-new-form">
        <div class="modal-header"><h5 class="modal-title">New Entry</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Job</label>
            <select class="form-select" id="fb-new-job" required data-sort></select>
          </div>
          <div class="mb-3">
            <label class="form-label">Scope</label>
            <select class="form-select" id="fb-new-scope">
              <option value="door_and_frame">Door and Frame</option>
              <option value="frame_only">Frame Only</option>
              <option value="door_only">Door Only</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Door Tag</label>
            <input type="text" class="form-control" id="fb-new-tags" placeholder="D1" maxlength="50" required>
            <div class="form-text">One door tag per entry &mdash; it names this configuration. For more openings, create one and use <strong>Duplicate</strong>.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Create</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Global Settings Modal -->
<div class="modal modal-blur fade" id="fb-settings-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="fb-settings-form">
        <div class="modal-header">
          <h5 class="modal-title">Global Configurator Settings</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small mb-3">
            Default gaps applied across every opening. Bottom gap is the only one
            a generated BOM currently uses (door stile length); the rest are
            recorded ahead of the calculations that will use them.
          </p>
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label">Top Gap (in)</label>
              <input type="number" step="0.0001" class="form-control" id="fb-settings-top-gap" required>
            </div>
            <div class="col-6">
              <label class="form-label">Bottom Gap (in)</label>
              <input type="number" step="0.0001" class="form-control" id="fb-settings-bottom-gap" required>
            </div>
            <div class="col-6">
              <label class="form-label">Hinge Gap (in)</label>
              <input type="number" step="0.0001" class="form-control" id="fb-settings-hinge-gap" required>
            </div>
            <div class="col-6">
              <label class="form-label">Lock Gap (in)</label>
              <input type="number" step="0.0001" class="form-control" id="fb-settings-lock-gap" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Settings</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Bulk Duplicate Modal -->
<!-- Edit Details Modal -->
<div class="modal modal-blur fade" id="fb-edit-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="fb-edit-form">
        <div class="modal-header"><h5 class="modal-title">Edit Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Job</label>
            <select class="form-select" id="fb-edit-job" data-sort></select>
            <div class="form-text" id="fb-edit-job-hint"></div>
          </div>
          <div class="mb-3">
            <label class="form-label">Door Tag</label>
            <input type="text" class="form-control" id="fb-edit-tag" maxlength="50" required>
            <div class="form-text" id="fb-edit-tag-hint"></div>
          </div>
          <div class="mb-3">
            <label class="form-label">Notes</label>
            <textarea class="form-control" id="fb-edit-notes" rows="3" maxlength="2000"></textarea>
          </div>
          <div class="form-text">Scope, opening, frame, door and hardware are edited on their own tabs.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary" id="fb-edit-submit">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal modal-blur fade" id="fb-duplicate-modal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <form id="fb-duplicate-form">
        <div class="modal-header"><h5 class="modal-title">Duplicate Configuration</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <p class="text-muted small mb-3">
            Each door tag creates its own full copy of this configuration's opening, frame, door and
            hardware data. Type several tags in a row, separated by commas, to make one copy of each.
            Check "Flip Hand" on a row to swap LH/RH throughout its copies, or pick a Degree to change the opening degree on them.
          </p>
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead><tr><th style="width:45%">New Door Tag(s) &mdash; one copy per tag</th><th style="width:20%">Degree</th><th style="width:20%">Flip Hand</th><th></th></tr></thead>
              <tbody id="fb-duplicate-rows"></tbody>
            </table>
          </div>
          <button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="fbAddDuplicateRow()">
            <i class="ti ti-plus me-1"></i>Add Row
          </button>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="fb-duplicate-link" checked>
            <label class="form-check-label" for="fb-duplicate-link">
              Keep these linked — warn before an edit to any one of them diverges it from the others
            </label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary" id="fb-duplicate-submit">Duplicate</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal modal-blur fade" id="fb-merge-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="fb-merge-form">
        <div class="modal-header"><h5 class="modal-title">Merge as Pair</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <p class="text-muted small">
            For a pair whose leaves have different tags (e.g. 1403 and 1409). The configuration you pick is
            folded into this one: this opening becomes a pair sharing one frame, with a <strong>Door 1</strong>
            (active leaf) and <strong>Door 2</strong> tab for each leaf's door settings, and the Hardware tab
            covers both leaves. Its door tag, work-order rows, door settings and hardware move here; its own
            frame is discarded. Regenerate the parts afterwards.
          </p>
          <div class="alert alert-info py-2" id="fb-merge-requirement"></div>
          <label class="form-label">Other leaf's configuration</label>
          <select class="form-select" id="fb-merge-source" required data-sort></select>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary" id="fb-merge-submit">Merge</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Part Edit Modal -->
<div class="modal modal-blur fade" id="fb-part-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="fb-part-form">
        <div class="modal-header"><h5 class="modal-title">Edit Part</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="fb-part-id">
          <input type="hidden" id="fb-part-kind" value="frame">
          <div class="mb-3"><label class="form-label">Label</label><input type="text" class="form-control" id="fb-part-label" required></div>
          <div class="mb-3"><label class="form-label">Product</label><input type="hidden" id="fb-part-product">
            <div class="position-relative">
              <input type="search" class="form-control" id="fb-part-product-search" placeholder="Search part number, SKU or description…" autocomplete="off">
              <div class="list-group position-absolute w-100 shadow" id="fb-part-product-results" style="z-index:1060;max-height:260px;overflow-y:auto;display:none"></div>
            </div>
            <div class="form-hint mt-1" id="fb-part-product-picked"></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Unit Type</label>
              <select class="form-select" id="fb-part-unittype">
                <option value="length">Length</option>
                <option value="qty">Quantity</option>
              </select>
            </div>
            <div class="col-md-6 mb-3"><label class="form-label">Length / Qty</label><input type="number" step="0.001" class="form-control" id="fb-part-amount" required></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal modal-blur fade" id="fb-material-modal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Material consumption (draft preview)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="fb-material-body">Loading&hellip;</div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal modal-blur fade" id="fb-cost-modal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Material cost</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="fb-cost-body">Loading&hellip;</div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-primary me-auto" onclick="fbExportCostPdf()"><i class="ti ti-file-type-pdf me-1"></i>Export PDF</button>
        <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal modal-blur fade" id="fb-release-modal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="fb-release-title">Release to production</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="fb-release-body">Checking&hellip;</div>
      <div class="modal-footer">
        <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" id="fb-release-confirm" onclick="fbConfirmRelease()" disabled><i class="ti ti-lock me-1"></i>Release &amp; lock</button>
      </div>
    </div>
  </div>
</div>

@if($split)
<style>
  .fb-pane { position: sticky; top: .5rem; height: calc(100vh - 150px); min-height: 420px; display: flex; flex-direction: column; overflow: hidden; }
  .fb-scroll { overflow-y: auto; overflow-x: hidden; flex: 1 1 auto; min-height: 0; }
  .fb-row { display: flex; align-items: center; gap: 6px; padding: 5px 8px; border-radius: var(--tblr-border-radius); cursor: pointer; }
  .fb-row:hover { background: var(--tblr-bg-surface-secondary); }
  .fb-row.active { background: var(--tblr-primary-lt); }
  .fb-job .fb-chev { transition: transform .15s; flex: none; color: var(--tblr-secondary-color); }
  .fb-job.collapsed .fb-chev { transform: rotate(-90deg); }
  .fb-job.collapsed .fb-entries { display: none; }
  .fb-entries { margin-left: 14px; padding-left: 8px; border-left: 1px solid var(--tblr-border-color); }
  .fb-entry-name { min-width: 0; flex: 1 1 auto; }
  @media (max-width: 991.98px) { .fb-pane { position: static; height: 360px; } }
</style>
@endif
@include('configurator.partials.manufacturer-select')
@include('configurator.partials.panic-companions')
<script>
const FB_SPLIT = @json($split);
let fbConfigs = [];
let fbSelectedId = null;
let fbSelectedDetail = null;
// Merged pair: which leaf's door config the Door tab is showing ('active' = Door 1, 'inactive' = Door 2).
let fbDoorLeaf = 'active';

// The door config the Door tab is editing: the selected leaf's on a merged pair, the one config otherwise.
function fbDoorCfg(c = fbSelectedDetail) {
  if (c?.is_merged_pair) return (c.door_configs || []).find(d => d.leaf === fbDoorLeaf) || null;
  return c?.door_config || null;
}
function fbDoorLeafTag(leaf, c = fbSelectedDetail) {
  return (c?.door_leaves || []).find(d => d.leaf === leaf)?.tag || '';
}
let fbCatalogTree = [];
let fbProducts = [];
let fbDoorCatalog = null;

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

async function fbLoadProducts() {
  if (fbProducts.length) return fbProducts;
  try {
    const data = await authenticatedFetch('/products?per_page=500');
    fbProducts = data.data || [];
  } catch (e) { fbProducts = []; }
  return fbProducts;
}
// Product picker for the part modal: type to search, click a result to pick it.
let fbPartSearchTimer = null;
function fbSetPartProduct(product) {
  document.getElementById('fb-part-product').value = product?.id ?? '';
  document.getElementById('fb-part-product-search').value = '';
  document.getElementById('fb-part-product-results').style.display = 'none';
  document.getElementById('fb-part-product-picked').innerHTML = product
    ? `<strong>${esc(product.part_number || product.sku)}</strong> — ${esc(product.description || '')}` : '<span class="text-danger">No product selected</span>';
}
async function fbSearchPartProducts(term) {
  const box = document.getElementById('fb-part-product-results');
  if (!term.trim()) { box.style.display = 'none'; return; }
  let items = [];
  try {
    items = (await authenticatedFetch(`/products?per_page=25&search=${encodeURIComponent(term.trim())}`)).data || [];
  } catch (e) { items = []; }
  fbPartSearchResults = items;
  box.innerHTML = items.length
    ? items.map((p, i) => `<button type="button" class="list-group-item list-group-item-action py-1" onclick="fbSetPartProduct(fbPartSearchResults[${i}])"><strong>${esc(p.part_number || p.sku)}</strong>${p.finish ? ' · ' + esc(p.finish) : ''}<div class="text-muted small">${esc(p.description || '')}</div></button>`).join('')
    : '<div class="list-group-item text-muted">No matching products</div>';
  box.style.display = '';
}
let fbPartSearchResults = [];
document.getElementById('fb-part-product-search').addEventListener('input', (e) => {
  clearTimeout(fbPartSearchTimer);
  fbPartSearchTimer = setTimeout(() => fbSearchPartProducts(e.target.value), 250);
});
document.getElementById('fb-part-product-search').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') e.preventDefault();
});

function fbProductOptions(selectedId) {
  return '<option value="">— select —</option>' + fbProducts.map(p =>
    `<option value="${p.id}" ${p.id == selectedId ? 'selected' : ''}>${esc(p.part_number || p.sku)} — ${esc(p.description || '')}</option>`
  ).join('');
}

// Active jobs only, A-Z by name. keepId keeps one non-active job (the entry's current job) so it still displays.
async function fbFetchJobs(keepId) {
  const data = await authenticatedFetch('/business-jobs');
  return (data.jobs || [])
    .filter(j => j.status === 'active' || (keepId && j.id == keepId))
    .sort((a, b) => (a.job_name || '').localeCompare(b.job_name || '', undefined, { sensitivity: 'base', numeric: true }));
}

async function fbLoadJobsInto(select, keepId) {
  const jobs = await fbFetchJobs(keepId);
  select.innerHTML = jobs.map(j => `<option value="${j.id}">${esc(j.job_name)} (${esc(j.job_number)})</option>`).join('');
}

async function fbLoadCatalogTree() {
  if (fbCatalogTree.length) return fbCatalogTree;
  const data = await authenticatedFetch('/config/catalog/tree');
  fbCatalogTree = data.frame_systems || [];
  const systemSelect = document.getElementById('fb-frame-system');
  systemSelect.innerHTML = '<option value="">All Systems</option>' + fbCatalogTree.map(s => `<option value="${s.id}">${esc(s.name)} (${esc(s.manufacturer)})</option>`).join('');
  return fbCatalogTree;
}

async function fbLoadDoorCatalog() {
  if (fbDoorCatalog) return fbDoorCatalog;
  fbDoorCatalog = await authenticatedFetch('/config/door-catalog?manufacturer=all');
  return fbDoorCatalog;
}

const fbMaker = () => fbSelectedDetail?.manufacturing?.manufacturer || FB_MAKERS[0];
const fbMakerHasDoors = () => (fbDoorCatalog?.door_types || []).some(t => t.manufacturer === fbMaker());
// The opening's manufacturer's rows. One with no doors yet borrows the default's, so the door's series (which
// picks the backers) can still be saved.
function fbDoorRows(key) {
  const maker = fbMakerHasDoors() ? fbMaker() : FB_MAKERS[0];
  return (fbDoorCatalog?.[key] || []).filter(r => r.manufacturer === maker);
}

// Display-only — underlying values (used for lookups/validation) stay as
// the catalog's stored casing; only the label text shown to the user changes.
function fbTitleCase(str) {
  return String(str ?? '').toLowerCase().replace(/\b\w/g, c => c.toUpperCase());
}

// Pre-select the catalog's standard top/bottom rail for the chosen stile (user can still change them).
function fbApplyStandardRails() {
  const series = document.getElementById('fb-door-series').value;
  const stile = document.getElementById('fb-door-stile').value;
  const type = fbDoorRows('door_types').find(t => t.series === series && t.stile_name === stile);
  const setIfListed = (id, label) => {
    const sel = document.getElementById(id);
    if (label && [...sel.options].some(o => o.value === label)) sel.value = label;
  };
  setIfListed('fb-door-toprail', type?.std_top_rail_label);
  setIfListed('fb-door-botrail', type?.std_bot_rail_label);
}

function fbFilterDoorStiles(applyStandard = false) {
  const series = document.getElementById('fb-door-series').value;
  const stileSelect = document.getElementById('fb-door-stile');
  const stiles = fbDoorRows('door_types').filter(t => t.series === series);
  const current = fbDoorCfg()?.stile_width;
  stileSelect.innerHTML = stiles.map(t => `<option value="${esc(t.stile_name)}" ${t.stile_name === current ? 'selected' : ''}>${esc(fbTitleCase(t.stile_name))}</option>`).join('');
  if (applyStandard) fbApplyStandardRails();
}

function fbPopulateRailSelects() {
  const rails = fbDoorRows('rails');
  const dc = fbDoorCfg();
  const byType = (type) => rails.filter(r => r.rail_type === type);
  const opts = (list, current) => list.map(r => `<option value="${esc(r.label)}" ${r.label === current ? 'selected' : ''}>${esc(r.label)}</option>`).join('');
  document.getElementById('fb-door-toprail').innerHTML = opts(byType('top'), dc?.top_rail_label);
  document.getElementById('fb-door-botrail').innerHTML = opts(byType('bot'), dc?.bot_rail_label || '10"');
  document.getElementById('fb-door-midrail').innerHTML = '<option value="">— none —</option>' + opts(byType('mid'), dc?.mid_rail_label);
}

function fbPopulateGlazingSelect() {
  const thicknesses = [...new Set((fbDoorCatalog?.glass_specs || []).map(g => g.thickness))];
  const current = fbSelectedDetail?.opening_specs?.glazing;
  document.getElementById('fb-op-glazing').innerHTML =
    '<option value="">— select —</option>' + thicknesses.map(t => `<option value="${esc(t)}" ${t === current ? 'selected' : ''}>${esc(t)}</option>`).join('');
}

function fbPopulateHingeStandardSelect() {
  const standards = fbDoorCatalog?.hinge_spacing_standards || [];
  // Default to the "Standard" spacing until one has been saved for this opening.
  const current = fbSelectedDetail?.opening_specs?.hinge_spacing_standard_id
    ?? standards.find(s => String(s.name).trim().toLowerCase() === 'standard')?.id;
  document.getElementById('fb-op-hinge-standard').innerHTML =
    '<option value="">— select —</option>' + standards.map(s => `<option value="${s.id}" ${s.id == current ? 'selected' : ''}>${esc(s.name)}</option>`).join('');
}

function fbToggleButtHingeFields() {
  const isButt = document.getElementById('fb-op-hinging').value === 'butt';
  document.getElementById('fb-op-butt-hinge-count-wrap').style.display = isButt ? '' : 'none';
  document.getElementById('fb-op-hinge-standard-wrap').style.display = isButt ? '' : 'none';
  document.getElementById('fb-op-hinge-locations-wrap').style.display = isButt ? '' : 'none';
}

function fbRenderHingeLocations() {
  const locations = fbSelectedDetail?.opening_specs?.hinge_locations || [];
  const wrap = document.getElementById('fb-op-hinge-locations');
  if (!locations.length) { wrap.innerHTML = ''; return; }
  wrap.innerHTML = '<strong>Hinge prep locations (from door top):</strong><br>' +
    locations.map(l => `${esc(l.label)}: ${l.distance_from_top.toFixed(3)}"`).join(' &nbsp;|&nbsp; ');
}

function fbToggleMidRail() {
  const midQty = parseInt(document.getElementById('fb-door-midqty').value || 0, 10);
  document.getElementById('fb-door-midrail-wrap').style.display = midQty > 0 ? '' : 'none';
  document.getElementById('fb-door-midloc1-wrap').style.display = midQty >= 1 ? '' : 'none';
  document.getElementById('fb-door-midloc2-wrap').style.display = midQty >= 2 ? '' : 'none';
}

// ---- Hardware ----
let fbHwCategories = [];

async function fbLoadHwCatalog() {
  if (fbHwCategories.length) { fbRenderHwCategorySelect(); return fbHwCategories; }
  const data = await authenticatedFetch('/config/hwlib-catalog');
  fbHwCategories = (data.categories || []).slice().sort((a, b) => a.name.localeCompare(b.name));
  fbRenderHwCategorySelect();
  return fbHwCategories;
}

// A "Butt Hinge"/"Continuous Hinge" category only shows when the door's
// configured hinge_type matches it — other categories are never filtered by
// hinging. If the door config hasn't been saved yet, nothing is hidden.
function fbHwCategoryAllowedForHinging(categoryName) {
  const isButt = /butt hinge/i.test(categoryName);
  const isContinuous = /continuous hinge/i.test(categoryName);
  if (!isButt && !isContinuous) return true;
  const hingeType = fbSelectedDetail?.door_config?.hinge_type;
  if (!hingeType) return true;
  if (isButt) return hingeType === 'BUTT HINGES';
  if (isContinuous) return hingeType === 'CONTINUOUS HINGE';
  return true;
}

// Categories with subcategories (e.g. Cylinders -> Rim/Mortise/Cores/Rings)
// flatten into one option per subcategory, labeled "Category - Subcategory";
// a category with no subcategories (or with items that aren't assigned one)
// keeps/gets a plain "Category" option. Option values are "c<id>" (category,
// no subcategory filter) or "s<id>" (a specific subcategory).
function fbBuildHwCategoryOptions() {
  const scope = document.getElementById('fb-hw-scope').value;
  const matchesScope = i => scope !== 'standard' || i.vos_standard;
  const options = [];
  fbHwCategories.forEach(c => {
    if (!fbHwCategoryAllowedForHinging(c.name)) return;
    const items = c.items || [];
    const subs = c.subcategories || [];
    subs.forEach(s => {
      const subItems = items.filter(i => i.subcategory_id == s.id);
      if (subItems.some(matchesScope)) options.push({ value: `s${s.id}`, label: `${c.name} - ${s.name}`, categoryId: c.id, subcategoryId: s.id });
    });
    const uncategorized = items.filter(i => !i.subcategory_id);
    if (uncategorized.some(matchesScope)) options.push({ value: `c${c.id}`, label: c.name, categoryId: c.id, subcategoryId: null });
  });
  return options;
}

function fbRenderHwCategorySelect() {
  const catSelect = document.getElementById('fb-hw-category');
  const current = catSelect.value;
  const options = fbBuildHwCategoryOptions();
  catSelect.innerHTML = options.map(o => `<option value="${o.value}">${esc(o.label)}</option>`).join('');
  if (options.some(o => o.value === current)) catSelect.value = current;
  fbFilterHwItems();
}

// Items for the currently selected category option (ignoring manufacturer) —
// the base set that fbFilterHwItems narrows by scope/subcategory, and that
// the Manufacturer select's option list is built from.
function fbHwItemsForSelectedCategory() {
  const value = document.getElementById('fb-hw-category').value;
  const selected = fbBuildHwCategoryOptions().find(o => o.value === value);
  const cat = selected ? fbHwCategories.find(c => c.id == selected.categoryId) : null;
  const scope = document.getElementById('fb-hw-scope').value;
  let items = (cat?.items || []).filter(i => scope !== 'standard' || i.vos_standard);
  if (selected) {
    items = selected.subcategoryId
      ? items.filter(i => i.subcategory_id == selected.subcategoryId)
      : items.filter(i => !i.subcategory_id);
  }
  return { cat, items };
}

function fbFilterHwItems() {
  const { cat, items } = fbHwItemsForSelectedCategory();

  const mfrSelect = document.getElementById('fb-hw-manufacturer');
  const mfrs = Array.from(new Set(items.map(i => i.manufacturer || ''))).sort((a, b) => a.localeCompare(b));
  mfrSelect.innerHTML = mfrs.map(m => `<option value="${esc(m)}">${m ? esc(m) : '(none)'}</option>`).join('');

  fbOnHwManufacturerChange();

  // Butt-hinge hardware quantity always matches the hinge count set on the
  // Opening tab — it's read-only here; change it on Opening instead.
  const qtyInput = document.getElementById('fb-hw-qty');
  const isButtHinge = /butt hinge/i.test(cat?.name || '');
  qtyInput.readOnly = isButtHinge;
  if (isButtHinge) {
    const buttHingeCount = fbSelectedDetail?.opening_specs?.butt_hinge_count;
    if (buttHingeCount) qtyInput.value = buttHingeCount;
  }
}

function fbOnHwManufacturerChange() {
  const { items } = fbHwItemsForSelectedCategory();
  const manufacturer = document.getElementById('fb-hw-manufacturer').value;
  const filtered = items.filter(i => (i.manufacturer || '') === manufacturer);

  const itemSelect = document.getElementById('fb-hw-item');
  itemSelect.innerHTML = filtered.map(i =>
    `<option value="${i.id}">${esc(i.name)}${i.pn ? ' — ' + esc(i.pn) : ''}${i.needs_review ? ' (needs review)' : ''}</option>`
  ).join('');

  fbRenderHwFunctionPicker();
}

function fbToggleHwQuickAdd() {
  const form = document.getElementById('fb-hw-quickadd-form');
  const opening = form.classList.contains('d-none');
  form.classList.toggle('d-none');
  if (opening) {
    fillManufacturerSelect(document.getElementById('fb-hw-qa-mfr'), fbHwCategories.flatMap(c => c.items || []), document.getElementById('fb-hw-manufacturer').value);
    document.getElementById('fb-hw-qa-name').focus();
  }
}

async function fbHwQuickAddSave() {
  const value = document.getElementById('fb-hw-category').value;
  const selected = fbBuildHwCategoryOptions().find(o => o.value === value);
  const categoryId = selected?.categoryId;
  const manufacturer = document.getElementById('fb-hw-qa-mfr').value.trim();
  const name = document.getElementById('fb-hw-qa-name').value.trim();
  const pn = document.getElementById('fb-hw-qa-pn').value.trim();
  if (!categoryId) { showNotification('Pick a category first', 'warning'); return; }
  if (!name) { showNotification('Part name is required', 'warning'); return; }
  try {
    const res = await authenticatedFetch('/config/hwlib-items', {
      method: 'POST',
      body: JSON.stringify({
        category_id: categoryId,
        subcategory_id: selected?.subcategoryId || null,
        manufacturer: manufacturer || null,
        name, pn: pn || null,
        needs_review: true,
      }),
    });
    const cat = fbHwCategories.find(c => c.id == categoryId);
    if (cat) (cat.items ||= []).push(res.item);

    // A quick-added part isn't marked VOS Standard yet, so the "Standard"
    // scope filter would hide it immediately after adding it — switch to
    // Custom so the part just created is actually selectable.
    document.getElementById('fb-hw-scope').value = 'custom';
    fbRenderHwCategorySelect();
    document.getElementById('fb-hw-manufacturer').value = res.item.manufacturer || '';
    fbOnHwManufacturerChange();
    document.getElementById('fb-hw-item').value = res.item.id;
    fbRenderHwFunctionPicker();

    document.getElementById('fb-hw-quickadd-form').classList.add('d-none');
    document.getElementById('fb-hw-qa-mfr').value = '';
    document.getElementById('fb-hw-qa-name').value = '';
    document.getElementById('fb-hw-qa-pn').value = '';
    showNotification('Part added — flagged for review', 'success');
  } catch (err) { showNotification(err.message, 'danger'); }
}

function fbFindHwItem(id) {
  for (const c of fbHwCategories) {
    const item = (c.items || []).find(i => i.id == id);
    if (item) return item;
  }
  return null;
}

// Functions sharing a group_name (e.g. EO/NL/DT) render as a radio group
// (mutually exclusive, "None" allowed); ungrouped functions (e.g. QEL, CD)
// render as independent checkboxes that can stack freely.
function fbRenderHwFunctionPicker() {
  const itemId = document.getElementById('fb-hw-item').value;
  const item = itemId ? fbFindHwItem(itemId) : null;
  PanicCompanions.render(document.getElementById('fb-hw-companions'), item, fbHwCategories, (fbSelectedDetail?.hardware_links || []).map(l => l.item.id));
  const functions = item?.functions || [];
  const wrap = document.getElementById('fb-hw-functions-wrap');
  const container = document.getElementById('fb-hw-functions');
  if (!functions.length) {
    wrap.style.display = 'none';
    container.innerHTML = '';
    return;
  }
  const byGroup = {};
  functions.forEach(f => { (byGroup[f.group_name || ''] ||= []).push(f); });
  container.innerHTML = Object.keys(byGroup).sort().map(group => {
    const groupFns = byGroup[group];
    if (group) {
      const name = `fb-hw-func-group-${group.replace(/[^a-z0-9]/gi, '_')}`;
      return `<div>
        <div class="text-muted small mb-1">${esc(group)}</div>
        <div class="d-flex flex-wrap gap-2">
          <label class="form-check form-check-inline"><input class="form-check-input fb-hw-func-radio" type="radio" name="${name}" value="" checked><span class="form-check-label text-muted">None</span></label>
          ${groupFns.map(f => `<label class="form-check form-check-inline"><input class="form-check-input fb-hw-func-radio" type="radio" name="${name}" value="${f.id}"><span class="form-check-label">${esc(f.label)} <span class="text-muted small">(${esc(f.code)})</span></span></label>`).join('')}
        </div>
      </div>`;
    }
    return `<div>
      <div class="text-muted small mb-1">Options</div>
      <div class="d-flex flex-wrap gap-2">
        ${groupFns.map(f => `<label class="form-check form-check-inline"><input class="form-check-input fb-hw-func-cb" type="checkbox" value="${f.id}"><span class="form-check-label">${esc(f.label)} <span class="text-muted small">(${esc(f.code)})</span></span></label>`).join('')}
      </div>
    </div>`;
  }).join('');
  wrap.style.display = '';
}

function fbCollectHwFunctionIds() {
  const radios = Array.from(document.querySelectorAll('.fb-hw-func-radio:checked')).map(r => r.value).filter(Boolean);
  const checks = Array.from(document.querySelectorAll('.fb-hw-func-cb:checked')).map(c => c.value);
  return [...radios, ...checks].map(v => parseInt(v, 10));
}

function fbSelectButtHingeCategory() {
  const match = fbHwCategories.find(c => /butt hinge/i.test(c.name));
  if (!match) return;
  const opt = fbBuildHwCategoryOptions().find(o => o.categoryId == match.id);
  if (!opt) return;
  document.getElementById('fb-hw-category').value = opt.value;
  fbFilterHwItems();
}

// ---- Standard Hardware (VOS) ----
// Simple checklist over vos_standard hwlib items, one card per category.
// Writes the same hwlib links the Custom form does, so the linked-hardware
// table and BOM below are shared.
function fbStdItems(c) { return (c.items || []).filter(i => i.vos_standard); }

function fbStdFunctionsHtml(item, link) {
  const chosen = new Set((link?.functions || []).map(f => f.id));
  const byGroup = {};
  (item.functions || []).forEach(f => { (byGroup[f.group_name || ''] ||= []).push(f); });
  return Object.keys(byGroup).sort().map(group => {
    const fns = byGroup[group];
    const lbl = f => `${esc(f.label)} <span class="text-muted small">(${esc(f.code)})</span>`;
    if (group) {
      const name = `fbs-fg-${item.id}-${group.replace(/[^a-z0-9]/gi, '_')}`;
      return `<div class="small text-muted mt-1">${esc(group)}</div><div class="d-flex flex-wrap gap-2">
        <label class="form-check form-check-inline"><input class="form-check-input fbs-fn-radio" type="radio" name="${name}" value="" ${fns.some(f => chosen.has(f.id)) ? '' : 'checked'}><span class="form-check-label text-muted">None</span></label>
        ${fns.map(f => `<label class="form-check form-check-inline"><input class="form-check-input fbs-fn-radio" type="radio" name="${name}" value="${f.id}" ${chosen.has(f.id) ? 'checked' : ''}><span class="form-check-label">${lbl(f)}</span></label>`).join('')}</div>`;
    }
    return `<div class="d-flex flex-wrap gap-2 mt-1">${fns.map(f => `<label class="form-check form-check-inline"><input class="form-check-input fbs-fn-cb" type="checkbox" value="${f.id}" ${chosen.has(f.id) ? 'checked' : ''}><span class="form-check-label">${lbl(f)}</span></label>`).join('')}</div>`;
  }).join('');
}

function fbRenderStdHardware(links) {
  const wrap = document.getElementById('fb-hws-sections');
  if (!wrap) return;
  links = links || fbSelectedDetail?.hardware_links || [];
  const isPair = fbSelectedDetail?.opening_specs?.opening_type === 'pair';
  const buttCount = fbSelectedDetail?.opening_specs?.butt_hinge_count;
  const linkFor = (itemId, leaf) => links.find(l => l.item.id == itemId && l.leaf === leaf);
  const cats = fbHwCategories.filter(c => fbStdItems(c).length && fbHwCategoryAllowedForHinging(c.name));
  if (!cats.length) { wrap.innerHTML = '<div class="text-muted">No VOS Standard hardware flagged in the library.</div>'; return; }
  const firstSeries = links.find(l => fbFindHwItem(l.item.id)?.vos_standard)?.series;
  if (firstSeries) document.getElementById('fb-hws-series').value = firstSeries;

  wrap.innerHTML = cats.map(c => {
    const rows = fbStdItems(c).map(item => {
      const isButt = /butt hinge/i.test(c.name);
      // A pair can carry one link per leaf; show both/active/inactive as the
      // saved link says, defaulting to "both".
      const link = links.find(l => l.item.id == item.id);
      const on = !!link;
      const qty = isButt && buttCount ? buttCount : (link?.quantity || 1);
      const leaf = link?.leaf || 'both';
      return `<div class="fbs-row mb-2" data-item-id="${item.id}">
        <div class="d-flex align-items-center gap-2">
          <label class="form-check mb-0 flex-fill"><input class="form-check-input fbs-on" type="checkbox" ${on ? 'checked' : ''} onchange="this.closest('.fbs-row').querySelector('.fbs-opts').style.display = this.checked ? '' : 'none'">
            <span class="form-check-label">${esc(item.name)}${item.pn ? ` <span class="text-muted small">${esc(item.pn)}</span>` : ''}</span></label>
        </div>
        <div class="fbs-opts ps-4" style="display:${on ? '' : 'none'}">
          <div class="d-flex gap-2 align-items-center">
            <input type="number" class="form-control form-control-sm fbs-qty" style="width:80px" min="1" value="${qty}" ${isButt ? 'readonly title="Set on the Opening tab"' : ''}>
            ${isPair ? `<select class="form-select form-select-sm fbs-leaf" style="width:110px">${['both','active','inactive'].map(v => `<option value="${v}" ${v === leaf ? 'selected' : ''}>${v[0].toUpperCase() + v.slice(1)}</option>`).join('')}</select>` : ''}
          </div>
          ${fbStdFunctionsHtml(item, link)}
        </div>
      </div>`;
    }).join('');
    return `<div class="col-md-6 col-xl-4"><div class="card card-sm h-100"><div class="card-header"><h4 class="card-title">${esc(c.name)}</h4></div><div class="card-body">${rows}</div></div></div>`;
  }).join('');
}

// ---- Hardware sets ----
// Hardware applied from a set stays linked to it. Hand-editing one of those links detaches the whole
// set from this opening, so the API asks for confirmation first (409 code 'set_decouple').
let fbSetDecoupleConfirmed = false;

function fbSetName(setId) {
  const s = (fbSelectedDetail?.applied_hardware_sets || []).find(x => x.id == setId);
  return s ? s.name : 'set';
}

// Set whenever a prep-value edit was written into a set's defaults (the opening stays attached).
let fbSetDefaultsUpdated = null;

// Three-way prompt for a prep-value edit on set-applied hardware: 'update' | 'detach' | null (cancel).
function fbAskSetValueChoice(data) {
  return new Promise(resolve => {
    document.getElementById('fb-set-choice-modal')?.remove();
    const n = data.set_opening_count || 1;
    const el = document.createElement('div');
    el.className = 'modal modal-blur fade';
    el.id = 'fb-set-choice-modal';
    el.tabIndex = -1;
    el.innerHTML = `<div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Part of hardware set "${esc(data.set_name)}"</h5><button type="button" class="btn-close" data-choice="cancel"></button></div>
      <div class="modal-body">
        <p>This item follows the set. How should this change apply?</p>
        <div class="list-group">
          <button type="button" class="list-group-item list-group-item-action" data-choice="update">
            <div class="fw-bold">Update the set defaults to match</div>
            <div class="text-muted small">Changes the set itself, so ${n === 1 ? 'this opening keeps' : `all ${n} openings using it get`} the new value. Released openings are left as they are.</div></button>
          <button type="button" class="list-group-item list-group-item-action" data-choice="detach">
            <div class="fw-bold">Only this opening (detach from the set)</div>
            <div class="text-muted small">All of the set's hardware stays here as normal editable items, but later changes to the set no longer update this opening.</div></button>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn" data-choice="cancel">Cancel</button></div></div></div>`;
    document.body.appendChild(el);
    let done = false;
    const finish = choice => { if (done) return; done = true; hideModal(el); resolve(choice); };
    el.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => finish(b.dataset.choice === 'cancel' ? null : b.dataset.choice)));
    el.addEventListener('hidden.bs.modal', () => { finish(null); el.remove(); });
    showModal(el);
  });
}

// Runs one hardware-link request, asking before it detaches a set (asked once per user action).
// Prep-value edits can instead update the set's own defaults when the API offers it.
async function fbHwLinkCall(path, method, body) {
  const send = (extra) => authenticatedFetch(path, {
    method, body: body || extra ? JSON.stringify({ ...(body || {}), ...(extra || {}) }) : undefined,
  });
  try {
    return await send(fbSetDecoupleConfirmed ? { confirm_decouple: true } : null);
  } catch (err) {
    if (err.code !== 'set_decouple') throw err;
    const cancel = () => { const c = new Error('Cancelled'); c.cancelled = true; return c; };
    if (err.data?.can_update_set) {
      const choice = await fbAskSetValueChoice(err.data);
      if (!choice) throw cancel();
      if (choice === 'update') {
        const res = await send({ update_set: true });
        fbSetDefaultsUpdated = res;
        return res;
      }
    } else if (!confirm(err.message + '\n\nDetach the set and continue?')) throw cancel();
    fbSetDecoupleConfirmed = true;
    return await send({ confirm_decouple: true });
  }
}

async function fbLoadHwSetOptions() {
  const c = fbSelectedDetail;
  const select = document.getElementById('fb-hwset-select');
  if (!select || !c) return;
  try {
    const data = await authenticatedFetch(`/config/hwlib-sets?business_job_id=${c.business_job.id}`);
    const isPair = c.opening_specs?.opening_type === 'pair';
    const applied = new Set((c.applied_hardware_sets || []).map(x => x.id));
    const hasType = !!c.opening_specs?.opening_type;
    const sets = (data.sets || data || []).filter(x => !applied.has(x.id) && (!hasType || !!x.is_pair === isPair));
    select.innerHTML = '<option value="">— choose a set —</option>' + sets.map(x => `<option value="${x.id}">${esc(x.name)}${x.is_pair ? ' (Pair)' : ''}</option>`).join('');
  } catch (err) { /* non-fatal: the picker just stays empty */ }
}

function fbRenderHwSetCard() {
  const c = fbSelectedDetail;
  const card = document.getElementById('fb-hwset-card');
  if (!card) return;
  const canApply = !!c.can_edit_hardware;
  document.getElementById('fb-hwset-select').disabled = !canApply;
  document.getElementById('fb-hwset-apply-btn').disabled = !canApply;
  const applied = c.applied_hardware_sets || [];
  document.getElementById('fb-hwset-applied').innerHTML = applied.length
    ? applied.map(x => `<span class="badge bg-purple-lt me-1">${esc(x.name)}${canApply ? ` <a href="#" class="text-reset ms-1" title="Remove this set and its hardware from the opening" onclick="fbRemoveHardwareSet(${x.id}); return false;"><i class="ti ti-x"></i></a>` : ''}</span>`).join('')
    : '<span class="text-muted small">No set applied.</span>';
  fbLoadHwSetOptions();
}

async function fbApplyHardwareSet() {
  const setId = document.getElementById('fb-hwset-select').value;
  if (!setId) { showNotification('Choose a hardware set first', 'warning'); return; }
  try {
    await authenticatedFetch(`/config/hwlib-sets/${setId}/apply`, { method: 'POST', body: JSON.stringify({ configuration_ids: [fbSelectedId] }) });
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); return; }
  // The set is linked at this point; a BOM failure (e.g. Opening tab not filled in yet) must not read as a failed apply.
  try {
    const genRes = await fbGenerateWithDiffPrompt('hardware');
    showNotification(genRes ? 'Hardware set applied' : 'Hardware set applied (BOM unchanged)', 'success');
  } catch (err) { showNotification(`Hardware set applied, but the BOM was not generated: ${err.message}`, 'warning'); }
  await fbLoadDetail();
}

async function fbRemoveHardwareSet(setId) {
  if (!confirm('Remove this set from the opening? The hardware it added is removed too (hardware you added by hand stays).')) return;
  try {
    await authenticatedFetch(`/config/hwlib-sets/${setId}/apply/${fbSelectedId}`, { method: 'DELETE' });
    await fbLoadDetail();
    showNotification('Hardware set removed', 'success');
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbApplyStandardHardware() {
  fbSetDecoupleConfirmed = false;
  const series = document.getElementById('fb-hws-series').value;
  const links = fbSelectedDetail?.hardware_links || [];
  const desired = new Map(); // itemId -> payload
  document.querySelectorAll('#fb-hws-sections .fbs-row').forEach(row => {
    if (!row.querySelector('.fbs-on').checked) return;
    const fnIds = [
      ...Array.from(row.querySelectorAll('.fbs-fn-radio:checked')).map(r => r.value).filter(Boolean),
      ...Array.from(row.querySelectorAll('.fbs-fn-cb:checked')).map(c => c.value),
    ].map(v => parseInt(v, 10));
    desired.set(parseInt(row.dataset.itemId, 10), {
      quantity: parseInt(row.querySelector('.fbs-qty').value || 1, 10),
      leaf: row.querySelector('.fbs-leaf')?.value || 'both',
      series, function_ids: fnIds,
    });
  });
  // Only touch links for items the standard checklist actually shows, so
  // custom-only links on the same opening are never removed from here.
  const shown = new Set(Array.from(document.querySelectorAll('#fb-hws-sections .fbs-row')).map(r => parseInt(r.dataset.itemId, 10)));
  const base = `/door-frame-configurations/${fbSelectedId}/hardware-links`;
  try {
    const kept = new Set();
    for (const l of links.filter(l => shown.has(l.item.id))) {
      const want = desired.get(l.item.id);
      if (kept.has(l.item.id)) continue; // extra per-leaf link on the same item — leave as is
      if (!want) {
        await fbHwLinkCall(`${base}/${l.id}`, 'DELETE');
        continue;
      }
      kept.add(l.item.id);
      // PUT without `values` so any per-link prep overrides survive.
      await fbHwLinkCall(`${base}/${l.id}`, 'PUT', want);
    }
    for (const [itemId, want] of desired) {
      if (!kept.has(itemId)) await authenticatedFetch(base, { method: 'POST', body: JSON.stringify({ item_id: itemId, ...want }) });
    }
    await fbLoadDetail();
    const genRes = await fbGenerateWithDiffPrompt('hardware');
    if (genRes) showNotification('Standard hardware applied', 'success');
    await fbLoadDetail();
  } catch (err) { if (err.cancelled) { await fbLoadDetail(); return; } showNotification(err.message, 'danger'); }
}

// Standard = a VOS Standard catalog item; everything else is custom. The Standard and Custom
// sections each show only their own links, prep values and BOM parts.
// `section` is computed by the API (a default strike/cover follows the item it accompanies).
const fbIsStdLink = (l) => l.section ? l.section === 'standard' : !!(l.item && l.item.vos_standard);

function fbHwLinkRowHtml(l, showStd = false) {
  return `
    <tr>
      <td>${esc(l.item.name)}${l.replaced ? ' <span class="badge bg-yellow-lt" title="Left off the parts list because an electric strike takes its place">Replaced by electric strike</span>' : ''}${showStd && fbIsStdLink(l) ? ' <span class="badge bg-blue-lt">Standard</span>' : ''}${l.source_set_id ? ` <span class="badge bg-purple-lt" title="Follows this hardware set; changing a prep value can update the set, other edits detach it from this opening">Set: ${esc(fbSetName(l.source_set_id))}</span>` : ''}${l.item.pn ? '<div class="text-muted small">' + esc(l.item.pn) + '</div>' : ''}${(l.functions || []).length ? '<div>' + l.functions.map(f => `<span class="badge bg-blue-lt me-1">${esc(f.code)}</span>`).join('') + '</div>' : ''}</td>
      <td>${esc(l.item.category.name)}${l.item.subcategory ? ' - ' + esc(l.item.subcategory.name) : ''}</td>
      <td>${fbLinkBackerSelectHtml(l)}</td>
      <td>${esc(l.leaf)}</td>
      <td>${l.quantity}</td>
      <td class="text-end">
        <button type="button" class="btn btn-sm btn-icon text-danger" onclick="fbDeleteHwLink(${l.id})" data-permission="configurator.edit"><i class="ti ti-trash"></i></button>
      </td>
    </tr>`;
}

const FB_MAKERS = @json(\App\Services\Configurator\BackerSelection::MANUFACTURERS);
const FB_BACKER_CHOICES = @json(\App\Services\Configurator\BackerSelection::BACKER_CHOICES);

// Per-item choice of whose backers to use; blank follows the Opening tab.
function fbLinkBackerSelectHtml(l) {
  const openingChoice = fbSelectedDetail?.manufacturing?.backer_manufacturer || FB_MAKERS[0];
  return `<select class="form-select form-select-sm w-auto" aria-label="Backers for ${esc(l.item.name)}" onchange="fbSetLinkBackers(${l.id}, this.value)" ${fbSelectedDetail?.can_edit_hardware ? '' : 'disabled'}>
    <option value="">Opening (${esc(openingChoice)})</option>
    ${FB_BACKER_CHOICES.map(m => `<option value="${esc(m)}" ${l.backer_manufacturer === m ? 'selected' : ''}>${esc(m)}</option>`).join('')}
  </select>`;
}

async function fbSetLinkBackers(linkId, maker) {
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/hardware-links/${linkId}`, { method: 'PUT', body: JSON.stringify({ backer_manufacturer: maker || null }) });
    await fbLoadDetail();
    await fbRefreshHardwareBom();
  } catch (err) { showNotification(err.message, 'danger'); await fbLoadDetail(); }
}

// After the door's size or leaf split changes, offer to update already generated door parts.
async function fbRefreshDoorBom() {
  if (!fbSelectedDetail?.can_edit || !fbExistingAutoParts('door').length) return;
  try {
    if (await fbGenerateWithDiffPrompt('door')) await fbLoadDetail();
  } catch (err) { showNotification(`Saved, but the door parts were not updated: ${err.message}`, 'warning'); }
}

// After a change that can pick different backers, offer to update an already generated hardware BOM.
async function fbRefreshHardwareBom() {
  if (!fbSelectedDetail?.can_edit_hardware || !(fbSelectedDetail.hardware_parts || []).some(p => p.is_auto_generated)) return;
  try {
    if (await fbGenerateWithDiffPrompt('hardware')) await fbLoadDetail();
  } catch (err) { showNotification(`Saved, but the hardware BOM was not updated: ${err.message}`, 'warning'); }
}

function fbRenderHwLinks(links) {
  // Standard shows only standard hardware; Custom shows everything linked (standard rows are badged),
  // so an opening that mixes both can be worked from either tab.
  [['hws', links.filter(fbIsStdLink), false], ['hwc', links, true]].forEach(([prefix, subset, showStd]) => {
    document.getElementById(`fb-${prefix}-links-empty`).style.display = subset.length ? 'none' : 'block';
    document.getElementById(`fb-${prefix}-links-tbody`).innerHTML = subset.map(l => fbHwLinkRowHtml(l, showStd)).join('');
    document.getElementById(`fb-${prefix}-linked-count`).textContent = subset.length;
  });
  applyActionPermissions();
}

document.getElementById('fb-hardware-add-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const payload = {
    item_id: document.getElementById('fb-hw-item').value,
    series: document.getElementById('fb-hw-series').value,
    leaf: document.getElementById('fb-hw-leaf').value,
    quantity: parseInt(document.getElementById('fb-hw-qty').value || 1, 10),
    function_ids: fbCollectHwFunctionIds(),
    ...PanicCompanions.read(document.getElementById('fb-hw-companions')),
  };
  if (!payload.item_id) { showNotification('Select an item first', 'warning'); return; }
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/hardware-links`, { method: 'POST', body: JSON.stringify(payload) });
    await fbLoadDetail();
    const genRes = await fbGenerateWithDiffPrompt('hardware');
    if (genRes) showNotification('Hardware parts generated', 'success');
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
});

async function fbDeleteHwLink(linkId) {
  if (!confirm('Remove this hardware item?')) return;
  fbSetDecoupleConfirmed = false;
  try {
    await fbHwLinkCall(`/door-frame-configurations/${fbSelectedId}/hardware-links/${linkId}`, 'DELETE');
    await fbLoadDetail();
  } catch (err) { if (!err.cancelled) showNotification(err.message, 'danger'); }
}

// Prep values: the effective value for each variable (override -> catalog -> formula -> default), editable
// per configuration. Editing writes this link's own override; clearing it falls back to the catalog value.
let fbPrepStale = false;

function fbPrepInputHtml(linkId, v, canEdit) {
  const shown = v.value ?? '';
  if (!canEdit) return `<strong>${esc(shown) || '—'}</strong>`;
  const handler = `onchange="fbSavePrepValue(${linkId}, '${esc(v.code)}', this.value)"`;
  const cls = 'form-control form-control-sm';
  if (v.var_type === 'boolean') {
    return `<select class="form-select form-select-sm" ${handler}>${shown === '' ? '<option value="" selected>—</option>' : ''}<option value="true" ${shown === 'true' ? 'selected' : ''}>Yes</option><option value="false" ${shown === 'false' ? 'selected' : ''}>No</option></select>`;
  }
  if (v.var_type === 'select') {
    const opts = (v.options || []).map(o => `<option value="${esc(o)}" ${String(shown) === String(o) ? 'selected' : ''}>${esc(o)}</option>`).join('');
    return `<select class="form-select form-select-sm" ${handler}>${shown === '' ? '<option value="" selected>—</option>' : ''}${opts}</select>`;
  }
  if (v.var_type === 'degree_matrix') {
    return `<input type="number" step="any" class="${cls}" value="${esc(shown)}" ${handler} title="Value at this opening's ${esc(v.angle)}° (edits only that angle)">`;
  }
  if (v.var_type === 'number') {
    return `<input type="number" step="any" class="${cls}" value="${esc(shown)}" ${handler}>`;
  }
  return `<input type="text" class="${cls}" value="${esc(shown)}" ${handler}>`;
}

// A degree matrix (e.g. overhead stop points) has a value per opening angle: show the whole table, this
// opening's angle highlighted and this opening's own overrides marked. The full table is edited in the hardware library.
function fbPrepMatrixHtml(v) {
  if (v.var_type !== 'degree_matrix' || !v.matrix) return '';
  const cells = Object.entries(v.matrix).map(([deg, c]) => {
    const cur = String(deg) === String(v.angle);
    return `<td class="text-center px-1 ${cur ? 'bg-primary-lt fw-bold' : ''}" ${c.overridden ? 'title="Override on this opening"' : ''}>
        <div class="text-muted" style="font-size:.7rem">${esc(deg)}°</div>${c.value !== null ? esc(c.value) : '<span class="text-muted">—</span>'}${c.overridden ? '<span class="text-warning">*</span>' : ''}</td>`;
  }).join('');
  return `<details class="mt-1"><summary class="text-muted small" style="cursor:pointer">All angles</summary>
      <table class="table table-sm table-bordered mb-0 mt-1 small"><tr>${cells}</tr></table></details>`;
}

function fbPrepStatusHtml(linkId, v, canEdit) {
  if (v.overridden) {
    return `<span class="badge bg-yellow-lt">Override</span>${canEdit ? ` <button type="button" class="btn btn-sm btn-ghost-secondary p-0 px-1" title="Reset to the catalog value" onclick="fbSavePrepValue(${linkId}, '${esc(v.code)}', '')"><i class="ti ti-restore"></i></button>` : ''}`;
  }
  if (v.rule) return `<span class="badge bg-purple-lt" title="Set by the rule &quot;${esc(v.rule)}&quot;. Type a value to override it for this opening.">Rule</span>`;
  return v.is_calculated ? '<span class="badge bg-secondary-lt">Calculated</span>' : '<span class="text-muted small">Catalog</span>';
}

function fbPrepLinkHtml(l, canEdit, showStd = false) {
  return `<div class="card card-sm mb-3"><div class="card-header">
      <h4 class="card-title mb-0">${esc(l.item_name)}${showStd && l.section === 'standard' ? ' <span class="badge bg-blue-lt ms-1">Standard</span>' : ''}</h4>
      <div class="card-actions text-muted small">${esc(l.category || '')}${l.leaf && l.leaf !== 'both' ? ' · ' + esc(l.leaf) : ''}</div>
    </div>
    <div class="table-responsive"><table class="table table-vcenter card-table table-sm mb-0"><tbody>
      ${l.values.map(v => `<tr>
        <td style="width:34%">${esc(v.label)}${v.angle ? ` <span class="text-muted small">@ ${esc(v.angle)}°</span>` : ''}${v.group_name ? `<div class="text-muted small">${esc(v.group_name)}</div>` : ''}${fbPrepMatrixHtml(v)}</td>
        <td style="width:30%">${fbPrepInputHtml(l.link_id, v, canEdit)}</td>
        <td style="width:8%" class="text-muted">${v.unit ? esc(v.unit) : ''}</td>
        <td>${fbPrepStatusHtml(l.link_id, v, canEdit)}</td>
      </tr>`).join('')}
    </tbody></table></div></div>`;
}

async function fbLoadHwResolvedValues() {
  try {
    const data = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/hardware-values`);
    const canEdit = !!fbSelectedDetail?.can_edit_hardware && hasPermission('configurator.edit');
    const links = (data.links || []).filter(l => l.values.length);
    [['hws', links.filter(l => l.section === 'standard'), false], ['hwc', links, true]].forEach(([prefix, subset, showStd]) => {
      document.getElementById(`fb-${prefix}-resolved`).innerHTML = subset.map(l => fbPrepLinkHtml(l, canEdit, showStd)).join('');
      document.getElementById(`fb-${prefix}-resolved-empty`).style.display = subset.length ? 'none' : 'block';
    });
  } catch (err) { /* non-fatal: prep values are shown for convenience; the BOM does not depend on this call */ }
}

async function fbSavePrepValue(linkId, code, value) {
  fbSetDecoupleConfirmed = false;
  fbSetDefaultsUpdated = null;
  try {
    await fbHwLinkCall(`/door-frame-configurations/${fbSelectedId}/hardware-links/${linkId}/values`, 'PUT', { values: { [code]: value } });
    fbPrepStale = true;
    fbShowBomStale();
    if (fbSetDefaultsUpdated) {
      const n = (fbSetDefaultsUpdated.reapplied_to || []).length;
      showNotification(`Set "${fbSetDefaultsUpdated.set_name}" updated${n > 1 ? ` — ${n} openings re-synced` : ''}.`, 'success');
      await fbLoadDetail(); // links were rebuilt from the set
    } else if (fbSetDecoupleConfirmed) await fbLoadDetail(); // a set was just detached
    else { await fbLoadHwResolvedValues(); fbLoadRuleStatus(); }
  } catch (err) {
    if (!err.cancelled) showNotification(err.message, 'danger');
    await fbLoadHwResolvedValues(); // put the field back to what is actually saved
  }
}

function fbShowBomStale() {
  const stale = fbPrepStale || !!(fbRuleStatus.stale?.hardware || fbRuleStatus.outdated?.hardware);
  ['hws', 'hwc'].forEach(prefix => document.getElementById(`fb-${prefix}-bom-stale`).classList.toggle('d-none', !stale));
}

// Configurator rules (Configurator Admin > Rules): which apply to this opening, their warnings /
// errors, and whether a BOM was generated before the hardware or rule it depends on last changed.
let fbRuleStatus = { fired: [], messages: [], stale: {}, outdated: {} };

async function fbLoadRuleStatus() {
  const id = fbSelectedId;
  try {
    const status = await authenticatedFetch(`/door-frame-configurations/${id}/rule-status`);
    if (id !== fbSelectedId) return; // another opening was selected meanwhile
    fbRuleStatus = status;
  } catch (err) {
    fbRuleStatus = { fired: [], messages: [], stale: {}, outdated: {} }; // non-fatal: release preflight checks again
  }
  const editable = !!fbSelectedDetail?.can_edit;
  ['frame', 'door'].forEach(scope => document.getElementById(`fb-${scope}-rule-stale`).classList.toggle('d-none', !(editable && (fbRuleStatus.stale?.[scope] || fbRuleStatus.outdated?.[scope]))));
  fbShowBomStale();
  const applied = fbRuleStatus.fired.length
    ? `<div class="text-muted small mb-2"><i class="ti ti-git-branch me-1"></i>Rules applied to this opening: ${fbRuleStatus.fired.map(f => `<span class="badge bg-purple-lt me-1">${esc(f.name)}</span>`).join('')}</div>`
    : '';
  document.getElementById('fb-rule-messages').innerHTML = fbRuleStatus.messages.map(m =>
    `<div class="alert ${m.severity === 'error' ? 'alert-danger' : 'alert-warning'} py-2 mb-2"><i class="ti ti-alert-triangle me-1"></i><strong>${esc(m.rule)}:</strong> ${esc(m.text)}${m.severity === 'error' ? ' <span class="text-muted">(blocks release)</span>' : ''}</div>`
  ).join('') + applied;
}

// A rule action that had to be skipped (a value it needs is missing) is said out loud, not just logged.
// Returns the remaining, non-rule warnings.
function fbShowRuleWarnings(res) {
  const all = res?.warnings || [];
  all.filter(w => w.startsWith('Rule "')).forEach(w => showNotification(w, 'warning'));
  return all.filter(w => !w.startsWith('Rule "'));
}

const fbRuleBadge = p => p.rule ? ` <span class="badge bg-purple-lt ms-1" title="Added or changed by the rule &quot;${esc(p.rule)}&quot;">rule</span>` : '';

// BOM parts follow the section of the link they were generated from, so a hardware item's backers,
// covers (default accessories) and fasteners stay with it. Manual parts have no link and belong to
// Custom. Auto-generated rows from before backers/fasteners were attributed have no section yet:
// they are listed (never hidden) in a "not yet sorted" group in both tabs until Recalculate.
function fbRenderHwParts(parts) {
  const sourceBadge = { item: 'bg-blue-lt', backer: 'bg-azure-lt', fastener: 'bg-purple-lt', manual: 'bg-secondary-lt' };
  const rowHtml = (p, showStd = false) => `
    <tr>
      <td>${esc(p.formatted_label)}${fbRuleBadge(p)}${showStd && p.section === 'standard' ? ' <span class="badge bg-blue-lt ms-1">Standard</span>' : ''}</td>
      <td>${p.product
        ? `${esc(p.product.part_number)}<div class="text-muted small">${esc(p.product.description || '')}</div>`
        : p.supply
          ? `<span class="badge bg-secondary-lt" title="Not stocked, reserved or ordered — supplied with the lockset or by others; prep for it only">Prep only</span>${p.model_number ? `<div class="text-muted small">${esc(p.model_number)}</div>` : ''}`
          : `<span class="badge bg-orange-lt">Special order</span><div class="text-muted small">${esc([p.manufacturer, p.model_number].filter(Boolean).join(' · '))}</div>`}</td>
      <td>${p.quantity}</td>
      <td><span class="badge ${sourceBadge[p.source_type] || 'bg-secondary-lt'}">${esc(p.source_type)}</span></td>
      <td class="text-end">
        ${!p.is_auto_generated ? `<button type="button" class="btn btn-sm btn-icon text-danger" onclick="fbDeleteHwPart(${p.id})" data-permission="configurator.edit"><i class="ti ti-trash"></i></button>` : ''}
      </td>
    </tr>`;
  const unsorted = parts.filter(p => !p.section && p.is_auto_generated);
  const sorted = parts.filter(p => !(!p.section && p.is_auto_generated));
  // Standard: its own parts, plus (until Recalculate) the unsorted group. Custom: the whole BOM.
  [['hws', sorted.filter(p => p.section === 'standard'), false, true], ['hwc', parts, true, false]].forEach(([prefix, subset, showStd, withUnsorted]) => {
    const extra = withUnsorted ? unsorted : [];
    document.getElementById(`fb-${prefix}-parts-empty`).style.display = subset.length || extra.length ? 'none' : 'block';
    document.getElementById(`fb-${prefix}-parts-tbody`).innerHTML = subset.map(p => rowHtml(p, showStd)).join('');
    document.getElementById(`fb-${prefix}-bom-count`).textContent = subset.length;
    document.getElementById(`fb-${prefix}-parts-unsorted`).classList.toggle('d-none', !extra.length);
    document.getElementById(`fb-${prefix}-parts-unsorted-tbody`).innerHTML = extra.map(p => rowHtml(p)).join('');
  });
  applyActionPermissions();
}

async function fbGenerateHardwareParts() {
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/hardware-parts/generate`, { method: 'POST' });
    fbPrepStale = false;
    fbShowBomStale();
    showNotification('Hardware parts generated', 'success');
    const warnings = fbShowRuleWarnings(res);
    if (warnings.length) {
      showNotification(`${warnings.length} PN(s) could not be matched to a product — see console.`, 'warning');
      console.warn('Hardware BOM warnings:', warnings);
    }
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbDeleteHwPart(partId) {
  if (!confirm('Remove this part?')) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/hardware-parts/${partId}`, { method: 'DELETE' });
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

const FB_DUTY_LABELS = @json(\App\Services\Configurator\BackerSelection::DUTIES);

function fbFilterSeries() {
  const systemId = document.getElementById('fb-frame-system').value;
  const seriesSelect = document.getElementById('fb-frame-series');
  const all = [];
  fbCatalogTree.forEach(sys => {
    if (systemId && sys.id != systemId) return;
    (sys.series || []).forEach(ser => all.push({ id: ser.id, label: `${sys.name} — ${ser.name} (${sys.manufacturer} · ${FB_DUTY_LABELS[ser.duty] || ser.duty})` }));
  });
  const current = fbSelectedDetail?.frame_config?.frame_series?.id;
  seriesSelect.innerHTML = all.map(s => `<option value="${s.id}" ${s.id == current ? 'selected' : ''}>${esc(s.label)}</option>`).join('');
}

async function fbLoadJobFilterOptions() {
  const select = document.getElementById('fb-list-job-filter');
  const current = select.value;
  // Only jobs that have configurations (the picker in New Configuration lists every active job).
  const [allJobs, cfgData] = await Promise.all([
    fbFetchJobs(fbSelectedDetail?.business_job?.id),
    authenticatedFetch('/door-frame-configurations?archived=0'),
  ]);
  const withConfigs = new Set((cfgData.configurations || []).map(c => String(c.business_job_id)));
  const jobs = allJobs.filter(j => withConfigs.has(String(j.id)));
  select.innerHTML = '<option value="">All Jobs</option>' +
    jobs.map(j => `<option value="${j.id}">${esc(j.job_name)} (${esc(j.job_number)})</option>`).join('');
  select.value = current;
}

async function fbLoadList() {
  // Split layout always loads every job; the tree does the grouping.
  const jobId = FB_SPLIT ? '' : document.getElementById('fb-list-job-filter').value;
  const qs = jobId ? `?business_job_id=${jobId}&archived=0` : '?archived=0';
  const data = await authenticatedFetch(`/door-frame-configurations${qs}`);
  // Job number in natural order, then the job's entries as the tree lists them (fbCompareEntries).
  fbConfigs = (data.configurations || []).slice().sort((a, b) =>
    fbNat(a.job_number, b.job_number) || fbCompareEntries(a, b));
  fbRenderList();
}

function fbStatusBadgeClass(status) {
  if (status === 'reserved') return 'bg-blue-lt';
  if (status === 'pre_released') return 'bg-cyan-lt';
  if (status === 'cut_released') return 'bg-teal-lt';
  if (status === 'released' || status === 'in_progress' || status === 'completed') return 'bg-green-lt';
  return 'bg-yellow-lt';
}

// Entry label: "Door tags · Scope · Status · WO", prefixed with the job number when several jobs are listed.
function fbEntryLabel(c, withJob) {
  const name = (c.door_tags && String(c.door_tags).trim()) || c.scope_label;
  const parts = [name, c.scope_label, c.status_label];
  if (c.work_order_release_token) parts.push(c.work_order_release_token);
  return (withJob ? `${c.job_number} — ` : '') + parts.filter((p, i) => p && !(i === 1 && p === name)).join(' · ');
}

// Fills the entry dropdown, keeps it on the selected entry, and refreshes the status badges + prev/next state.
function fbRenderList() {
  const select = document.getElementById('fb-entry-select');
  const withJob = !document.getElementById('fb-list-job-filter').value;
  select.innerHTML = '<option value="">' + (fbConfigs.length ? 'Select an entry…' : 'No entries for this job yet') + '</option>' +
    fbConfigs.map(c => `<option value="${c.id}">${esc(fbEntryLabel(c, withJob))}</option>`).join('');
  select.value = fbConfigs.some(c => c.id == fbSelectedId) ? String(fbSelectedId) : '';
  document.getElementById('fb-entry-count').textContent = fbConfigs.length ? `(${fbConfigs.length})` : '';

  const index = fbConfigs.findIndex(c => c.id == fbSelectedId);
  document.getElementById('fb-entry-prev').disabled = !(fbConfigs.length > 1 && index !== 0);
  document.getElementById('fb-entry-next').disabled = !(fbConfigs.length > 1 && index !== fbConfigs.length - 1);

  const current = fbConfigs[index];
  document.getElementById('fb-entry-badges').innerHTML = current
    ? `<span class="badge ${fbStatusBadgeClass(current.status)}">${esc(current.status_label)}</span>` +
      (current.work_order_release_token ? `<span class="badge bg-blue-lt">${esc(current.work_order_release_token)}</span>` : '')
    : '';
  if (FB_SPLIT) fbRenderTree();
}

// ---- Split layout: collapsible job -> entry tree ----
let fbOpenJobs = new Set();
let fbRevealedId = null;

function fbSetAllJobs(open) {
  fbOpenJobs = open ? new Set(fbConfigs.map(c => String(c.business_job_id))) : new Set();
  fbRenderTree();
}

function fbToggleJob(jobId) {
  jobId = String(jobId);
  if (fbOpenJobs.has(jobId)) fbOpenJobs.delete(jobId); else fbOpenJobs.add(jobId);
  fbRenderTree();
}

// Natural order: numbers compare as numbers ("2" before "10", "A2" before "A10", 1131A before 1131B).
const fbNat = (x, y) => String(x || '').localeCompare(String(y || ''), undefined, { numeric: true, sensitivity: 'base' });
const fbEntryName = e => (e.door_tags && String(e.door_tags).trim()) || e.scope_label || '';
// Entries in a job: by status as work moves along (draft, then reserved, then the released stages),
// then by name; id breaks ties.
const FB_STATUS_ORDER = ['draft', 'reserved', 'pre_released', 'cut_released', 'released', 'in_progress', 'on_hold', 'completed', 'cancelled'];
const fbStatusRank = s => { const i = FB_STATUS_ORDER.indexOf(s); return i < 0 ? FB_STATUS_ORDER.length : i; };
function fbCompareEntries(a, b) {
  return fbStatusRank(a.status) - fbStatusRank(b.status) || fbNat(fbEntryName(a), fbEntryName(b)) || a.id - b.id;
}

function fbRenderTree() {
  const host = document.getElementById('fb-tree');
  if (!host) return;
  const q = document.getElementById('fb-tree-search').value.trim();
  const status = document.getElementById('fb-tree-status').value;
  const filtering = !!(q || status);

  // Open the selected entry's job once per selection (not on every re-render, so it can still be collapsed).
  const selected = fbConfigs.find(c => c.id == fbSelectedId);
  if (selected && fbRevealedId !== fbSelectedId) {
    fbOpenJobs.add(String(selected.business_job_id));
    fbRevealedId = fbSelectedId;
  }

  const jobs = new Map();
  fbConfigs.forEach(c => {
    if (status === 'awaiting_wo' ? !c.awaiting_work_order : (status && c.status !== status)) return;
    const jobHit = fdSearch.match(q, c.job_number, c.job_name);
    const entryHit = jobHit || fdSearch.match(q, c.door_tags, c.scope_label, c.work_order_release_token);
    if (!entryHit) return;
    if (!jobs.has(c.business_job_id)) jobs.set(c.business_job_id, { id: c.business_job_id, number: c.job_number, name: c.job_name, entries: [] });
    jobs.get(c.business_job_id).entries.push(c);
  });

  const list = [...jobs.values()].sort((a, b) => String(a.number).localeCompare(String(b.number), undefined, { numeric: true }));
  host.innerHTML = list.map(j => {
    const open = filtering || fbOpenJobs.has(String(j.id));
    const hasActive = j.entries.some(e => e.id == fbSelectedId);
    const entries = [...j.entries].sort(fbCompareEntries).map(e => {
      const name = fbEntryName(e);
      return `<div class="fb-row ${e.id == fbSelectedId ? 'active' : ''}" onclick="fbSelect(${e.id})">
        <div class="fb-entry-name text-truncate" title="${esc(fbEntryLabel(e, false))}">${esc(name)}
          <span class="text-muted small">${esc(e.scope_label)}</span></div>
        <span class="badge ${fbStatusBadgeClass(e.status)}">${esc(e.status_label)}</span>
      </div>`;
    }).join('');
    return `<div class="fb-job ${open ? '' : 'collapsed'}">
      <div class="fb-row ${hasActive && !open ? 'active' : ''}" onclick="fbToggleJob('${j.id}')">
        <i class="ti ti-chevron-down fb-chev"></i>
        <div class="fb-entry-name text-truncate"><strong>${esc(j.number)}</strong> <span class="text-muted">${esc(j.name)}</span></div>
        <span class="badge bg-secondary-lt">${j.entries.length}</span>
      </div>
      <div class="fb-entries">${entries}</div>
    </div>`;
  }).join('') || `<div class="text-center text-muted py-5">${fbConfigs.length ? 'No entries match your filters.' : 'No entries yet. Click "New Configuration" to create one.'}</div>`;

  const shown = list.reduce((n, j) => n + j.entries.length, 0);
  document.getElementById('fb-tree-count').textContent = `${list.length} job${list.length === 1 ? '' : 's'} · ${shown} entr${shown === 1 ? 'y' : 'ies'}`;
}

// Changing the job clears the current entry (it may belong to another job); a job with one entry opens it.
async function fbOnJobChange() {
  fbSelectedId = null;
  fbSelectedDetail = null;
  document.getElementById('fb-detail-col').style.display = 'none';
  document.getElementById('fb-empty').style.display = '';
  await fbLoadList();
  if (document.getElementById('fb-list-job-filter').value && fbConfigs.length === 1) await fbSelect(fbConfigs[0].id);
}

function fbOnEntryChange() {
  const id = parseInt(document.getElementById('fb-entry-select').value, 10);
  if (id) fbSelect(id);
}

function fbStep(delta) {
  const index = fbConfigs.findIndex(c => c.id == fbSelectedId);
  const next = fbConfigs[index + delta];
  if (next) fbSelect(next.id);
}

async function fbSelect(id) {
  fbSelectedId = id;
  fbPrepStale = false;
  fbRenderList();
  document.getElementById('fb-detail-col').style.display = '';
  document.getElementById('fb-empty').style.display = 'none';
  await fbLoadCatalogTree();
  await fbLoadDoorCatalog();
  await fbLoadHwCatalog();
  await fbLoadDetail();

  // Opened from outside the bar's current job (new entry, deep link): move the bar to that entry's job.
  const jobId = fbSelectedDetail?.business_job?.id;
  const jobSelect = document.getElementById('fb-list-job-filter');
  if (jobId && jobSelect.value && jobSelect.value != jobId) {
    jobSelect.value = String(jobId);
    await fbLoadList();
  }
}

async function fbLoadDetail() {
  const data = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}`);
  fbSelectedDetail = data.configuration;
  fbRenderDetail();
  fbLoadRuleStatus();
}

function fbRenderDetail() {
  const c = fbSelectedDetail;
  document.getElementById('fb-detail-title').textContent = `${c.business_job.job_number} — ${(c.door_tags || []).join(', ') || c.scope_label}`;
  const woLabel = c.work_order ? ` · ${c.work_order.release_token}` : ' · No work order yet';
  const resLabel = c.job_reservation ? ` · Reservation ${c.job_reservation.reservation_id}` : '';
  document.getElementById('fb-detail-subtitle').textContent = `${c.business_job.job_name} · Qty ${c.quantity} · ${c.door_tags.join(', ')}${woLabel}${resLabel}`;
  // Delete only while draft/reserved (later ones are tied to a work order); details editable like the rest.
  document.getElementById('fb-delete-btn').style.display = ['draft', 'reserved'].includes(c.status) ? '' : 'none';
  document.getElementById('fb-edit-btn').style.display = c.can_edit ? '' : 'none';
  const badge = document.getElementById('fb-status-badge');
  badge.textContent = c.status_label;
  badge.className = 'badge ' + fbStatusBadgeClass(c.status);
  // One primary path per state: draft -> Reserve / Release; reserved -> Back to draft / Release;
  // released -> locked (only Un-release, and only until cutting starts).
  const isDraftOrReserved = c.status === 'draft' || c.status === 'reserved';
  const reserveToggleBtn = document.getElementById('fb-reserve-toggle-btn');
  reserveToggleBtn.style.display = isDraftOrReserved ? '' : 'none';
  document.getElementById('fb-material-btn').style.display = c.status === 'draft' ? '' : 'none';
  if (c.status === 'reserved') {
    reserveToggleBtn.innerHTML = '<i class="ti ti-bookmark-off me-2"></i>Back to draft';
  } else {
    reserveToggleBtn.innerHTML = '<i class="ti ti-bookmark me-2"></i>Reserve';
  }
  const isCutReleased = c.status === 'cut_released';
  const isPreReleased = c.status === 'pre_released';
  const awaiting = !!c.awaiting_work_order;
  const hasDoors = ['door_and_frame', 'door_only'].includes(c.job_scope);
  document.getElementById('fb-release-btn').style.display = ((isDraftOrReserved || isCutReleased || (isPreReleased && !awaiting)) && c.is_complete) ? '' : 'none';
  document.getElementById('fb-cutrelease-btn').style.display = ((isDraftOrReserved || (isPreReleased && !awaiting && ['door_and_frame', 'frame_only'].includes(c.job_scope))) && c.is_complete) ? '' : 'none';
  document.getElementById('fb-prerelease-btn').style.display = (isDraftOrReserved && hasDoors) ? '' : 'none';
  const undoPre = document.getElementById('fb-undo-prerelease-btn');
  undoPre.style.display = isPreReleased ? '' : 'none';
  undoPre.disabled = !!c.pre_release_doors_cut;
  undoPre.title = c.pre_release_doors_cut ? 'The doors have been cut — the pre-release can no longer be undone.' : 'Unlock the doors and hardware again (before any work on them)';
  document.getElementById('fb-assign-wrap').style.display = awaiting ? '' : 'none';
  if (awaiting) {
    const wos = c.assignable_work_orders || [];
    document.getElementById('fb-assign-menu').innerHTML = wos.length
      ? wos.map(w => `<button type="button" class="dropdown-item" onclick="fbAssignWorkOrder(${w.id}, '${esc(w.release_token)}')">${esc(w.release_token)}</button>`).join('')
      : '<span class="dropdown-item-text text-muted small">No open work orders on this job yet.</span>';
  }
  document.getElementById('fb-reserve-btn').style.display = (c.status === 'released' && !c.job_reservation) ? '' : 'none';
  const unreleaseBtn = document.getElementById('fb-unrelease-btn');
  unreleaseBtn.style.display = (c.status === 'released' || isCutReleased) ? '' : 'none';
  // Locked only once one of this opening's own pieces is cut; other openings on the list being cut is a warning.
  const cutStarted = !!(c.cut_list && c.cut_list.opening_cut_started);
  const listCutting = !cutStarted && !!(c.cut_list && c.cut_list.cut_started);
  unreleaseBtn.disabled = cutStarted;
  unreleaseBtn.title = cutStarted ? 'Parts of this opening have been cut — it can no longer be un-released.' : 'Unlock this opening for edits (until its own parts are cut)';

  const errBox = document.getElementById('fb-validation-errors');
  errBox.innerHTML = (c.validation_errors && c.validation_errors.length)
    ? `<div class="alert alert-warning mb-0"><strong>Incomplete:</strong> ${c.validation_errors.map(esc).join(', ')}</div>` : '';
  if (c.status === 'released') {
    errBox.innerHTML += `<div class="alert alert-secondary mb-0 mt-2"><i class="ti ti-lock me-1"></i>Released and locked. ${cutStarted ? 'Its parts are being cut.' : 'Un-release to edit (until one of its parts is cut).'}</div>`;
  }
  if (listCutting && (c.status === 'released' || isCutReleased)) {
    errBox.innerHTML += `<div class="alert alert-warning mb-0 mt-2"><i class="ti ti-alert-triangle me-1"></i><strong>The work order's cut list is being cut.</strong> ${c.cut_list.opening_on_saw ? 'Parts of this opening are on the stick loaded at the saw right now.' : 'No parts of this opening are logged as cut yet.'} Check with the saw before un-releasing it.</div>`;
  }
  if (isPreReleased) {
    const where = awaiting
      ? `They are on <strong>${esc(c.work_order?.release_token || 'the pre-release work order')}</strong> until you assign this opening to its work order (<em>Assign to WO</em>, or attach it from the work order's Door Schedule).`
      : `Then release the opening as usual once the frame is final — only the frame is sent to CutFlow then.`;
    errBox.innerHTML += `<div class="alert alert-info mb-0 mt-2"><i class="ti ti-door-enter me-1"></i><strong>Doors pre-released</strong>${c.doors_pre_released_at ? ' ' + esc(c.doors_pre_released_at.slice(0, 10)) : ''}. The opening sizes, door and hardware are locked; <strong>the frame is still editable</strong>. ${c.cutflow_include_door ? 'Door cuts went to CutFlow' + (c.pre_release_work_order ? ' on ' + esc(c.pre_release_work_order.release_token) : '') + '.' : 'Door cuts were withheld from CutFlow.'} ${where}</div>`;
  }
  if (isCutReleased) {
    errBox.innerHTML += `<div class="alert alert-info mb-0 mt-2"><i class="ti ti-cut me-1"></i>Released to CutFlow. The opening, frame and door are locked; <strong>hardware is still editable</strong> until the full release. ${fbCutflowSentText(c)}${cutStarted ? '' : ' <a href="#" onclick="fbOpenRelease(\'options\'); return false;">Change what is sent</a>'}</div>`;
  }
  if (c.cut_list && c.cut_list.diverged) {
    errBox.innerHTML += `<div class="alert alert-warning mb-0 mt-2"><i class="ti ti-alert-triangle me-1"></i><strong>Cut list edited by hand</strong> (${esc((c.cut_list.diverged_at || '').slice(0, 10))}) — it no longer matches this configuration's BOM. Check it before re-running this opening (e.g. after install damage).</div>`;
  }

  const linkedBanner = document.getElementById('fb-linked-banner');
  if (c.duplicate_group_id && (c.linked_siblings || []).length) {
    linkedBanner.classList.remove('d-none');
    const tags = c.linked_siblings.map(s => s.door_tags.join('/') || ('#' + s.id)).join(', ');
    document.getElementById('fb-linked-text').textContent =
      `Linked to ${c.linked_siblings.length} other configuration(s): ${tags}. Edits here won't warn siblings — unlink before diverging this one.`;
  } else {
    linkedBanner.classList.add('d-none');
  }

  const includesFrame = ['door_and_frame', 'frame_only'].includes(c.job_scope);
  const includesDoor = ['door_and_frame', 'door_only'].includes(c.job_scope);
  document.getElementById('fb-tab-frame-nav').style.display = includesFrame ? '' : 'none';
  document.getElementById('fb-tab-door-nav').style.display = includesDoor ? '' : 'none';
  const merged = !!c.is_merged_pair;
  document.getElementById('fb-tab-door2-nav').style.display = includesDoor && merged ? '' : 'none';
  if (!merged) fbDoorLeaf = 'active';
  document.getElementById('fb-door-tab-link').textContent = merged ? `Door 1 · ${fbDoorLeafTag('active')}` : 'Door';
  document.getElementById('fb-door2-tab-link').textContent = merged ? `Door 2 · ${fbDoorLeafTag('inactive')}` : 'Door 2';
  // If the currently-active tab just got hidden (e.g. scope changed), fall back to Opening.
  const activeTabLink = document.querySelector('#fb-detail-col .nav-link.active');
  if (activeTabLink && activeTabLink.closest('.nav-item').style.display === 'none') {
    const openingTab = document.querySelector('a[href="#fb-tab-opening"]');
    if (window.bootstrap?.Tab) new bootstrap.Tab(openingTab).show();
  }

  const editable = c.can_edit;
  document.querySelectorAll('#fb-opening-form input, #fb-opening-form select, #fb-door-form input, #fb-door-form select').forEach(el => el.disabled = !editable);
  // Pre-released doors: the frame stays editable on its own.
  document.querySelectorAll('#fb-frame-form input, #fb-frame-form select').forEach(el => el.disabled = !c.can_edit_frame);

  // Opening specs. Until they're saved, a schedule-created opening starts from what the schedule said.
  const os = c.opening_specs;
  const sched = !os ? c.schedule : null;
  const from = os || sched?.defaults;
  const schedNote = document.getElementById('fb-op-schedule-note');
  schedNote.style.display = sched ? '' : 'none';
  if (sched) {
    const size = sched.opening_width && sched.opening_height ? `${sched.opening_width}" × ${sched.opening_height}"` : 'size incomplete';
    const said = [size, sched.hand || 'no hand', sched.degree_active ? sched.degree_active + '°' : 'no opening degree'].join(', ');
    schedNote.textContent = `From the door schedule (heading ${sched.heading_id}): ${said}. Check the values, hinging and finish, fill in anything missing, then save.`;
  }
  document.getElementById('fb-op-scope').value = c.job_scope || 'door_and_frame';
  document.getElementById('fb-op-type').value = from?.opening_type || (c.looks_like_pair ? 'pair' : 'single');
  fbToggleHand();
  document.getElementById('fb-op-hand-single').value = from?.hand_single || 'lh_inswing';
  document.getElementById('fb-op-hand-pair').value = from?.hand_pair || 'rhr_active';
  // A schedule with no hand must not turn into the first choice on the list.
  if (sched && !sched.hand) ['fb-op-hand-single', 'fb-op-hand-pair'].forEach(id => { document.getElementById(id).selectedIndex = -1; });
  document.getElementById('fb-op-hinging').value = os?.hinging || 'continuous';
  document.getElementById('fb-op-angle').value = from?.opening_angle ?? 90;
  document.getElementById('fb-op-angle-inactive').value = from?.opening_angle_inactive ?? '';
  document.getElementById('fb-op-butt-hinge-count').value = os?.butt_hinge_count ?? 3;
  fbPopulateHingeStandardSelect();
  fbToggleButtHingeFields();
  fbRenderHingeLocations();
  // No stand-in size for a scheduled door: it is the schedule's or blank.
  document.getElementById('fb-op-width').value = os ? (os.door_opening_width ?? '') : (sched ? (sched.defaults.door_opening_width ?? '') : (c.looks_like_pair ? 72 : 36));
  fdRefresh('fb-op-width');
  document.getElementById('fb-op-height').value = os ? (os.door_opening_height ?? '') : (sched ? (sched.defaults.door_opening_height ?? '') : 84);
  fdRefresh('fb-op-height');
  const unequal = !!os?.is_unequal_pair;
  document.getElementById('fb-op-split').value = unequal ? 'unequal' : 'equal';
  fbSetDimension('fb-op-active-leaf', unequal ? Number(os.active_leaf_width) : NaN);
  fbSetDimension('fb-op-inactive-leaf', unequal ? Number(os.door_opening_width) - Number(os.active_leaf_width) : NaN);
  fbToggleSplit();
  document.getElementById('fb-op-finish').value = os?.finish || 'c2';
  fbPopulateGlazingSelect();
  const mfg = c.manufacturing || {};
  const makerSelect = document.getElementById('fb-op-manufacturer');
  makerSelect.value = (mfg.from_frame_system ? mfg.manufacturer : os?.manufacturer) || FB_MAKERS[0];
  makerSelect.disabled = !c.can_edit || !!mfg.from_frame_system;
  document.getElementById('fb-op-manufacturer-hint').style.display = mfg.from_frame_system ? '' : 'none';
  document.getElementById('fb-op-backers').value = os?.backer_manufacturer || '';
  const makerNote = document.getElementById('fb-door-maker-note');
  makerNote.style.display = fbMakerHasDoors() ? 'none' : '';
  makerNote.textContent = fbMakerHasDoors() ? '' : `${fbMaker()} door parts can't be generated yet — there are no ${fbMaker()} doors in the door catalog.`;

  // Frame config
  fbFilterSeries();
  const fc = c.frame_config;
  document.getElementById('fb-frame-system').value = fc?.frame_series?.frame_system?.id || '';
  fbFilterSeries();
  document.getElementById('fb-frame-transom').checked = !!fc?.has_transom;
  document.getElementById('fb-frame-threshold').checked = !!fc?.has_threshold;
  document.getElementById('fb-frame-transom-glazing').value = fc?.transom_glazing || '0.25';
  document.getElementById('fb-frame-height').value = fc?.total_frame_height ?? '';
  fdRefresh('fb-frame-height');
  fbToggleTransom();

  fbRenderParts('fb-parts-tbody', 'fb-parts-empty', fc?.parts || [], 'frame');

  // Door config
  if (includesDoor) {
    const dc = fbDoorCfg(c);
    document.getElementById('fb-door-series').value = dc?.door_series || 'STANDARD';
    fbFilterDoorStiles();
    document.getElementById('fb-door-stile').value = dc?.stile_width || '';
    fbPopulateRailSelects();
    if (!dc?.top_rail_label && !dc?.bot_rail_label) fbApplyStandardRails(); // nothing saved yet: start from the stile's standard rails
    document.getElementById('fb-door-midqty').value = dc?.mid_qty ?? 0;
    document.getElementById('fb-door-midloc1').value = dc?.mid_loc1 ?? '';
    fdRefresh('fb-door-midloc1');
    document.getElementById('fb-door-midloc2').value = dc?.mid_loc2 ?? '';
    fdRefresh('fb-door-midloc2');
    fbToggleMidRail();

    fbRenderParts('fb-door-parts-tbody', 'fb-door-parts-empty', dc?.parts || [], 'door');
    document.getElementById('fb-door-leaf-note').style.display = merged ? '' : 'none';
    if (merged) {
      document.getElementById('fb-door-leaf-note').innerHTML = `<i class="ti ti-arrows-join me-1"></i>Editing <strong>Door ${fbDoorLeaf === 'active' ? '1 (active leaf)' : '2 (inactive leaf)'}</strong> of the pair — tag <strong>${esc(fbDoorLeafTag(fbDoorLeaf))}</strong>. Width, handing, hinging and glazing are shared on the Opening tab.`;
    }
  }

  // Hardware
  document.getElementById('fb-hw-leaf-wrap').style.display = c.opening_specs?.opening_type === 'pair' ? '' : 'none';
  fbRenderHwCategorySelect();
  fbRenderHwLinks(c.hardware_links || []);
  fbRenderHwSetCard();
  fbRenderStdHardware(c.hardware_links || []);
  fbRenderHwParts(c.hardware_parts || []);
  if ((c.hardware_links || []).length) {
    fbLoadHwResolvedValues();
  } else {
    ['hws', 'hwc'].forEach(prefix => {
      document.getElementById(`fb-${prefix}-resolved`).innerHTML = '';
      document.getElementById(`fb-${prefix}-resolved-empty`).style.display = 'block';
    });
  }
  fbShowBomStale();
}

function fbCheckNonStandardPairHand(sel) {
  if (sel.value === 'lhra_active') {
    if (!confirm('"LHR Active" is a non-standard configuration. Please verify this is correct before continuing.')) {
      sel.value = 'rhr_active';
    }
  }
}

// ---- Unequal pairs: two leaf widths that always add up to the door opening width ----
const fbNumberOf = id => parseFloat(document.getElementById(id).value);
function fbSetDimension(id, value) {
  document.getElementById(id).value = Number.isFinite(value) && value > 0 ? String(Math.round(value * 10000) / 10000) : '';
  fdRefresh(id);
}
function fbIsUnequal() {
  return document.getElementById('fb-op-type').value === 'pair' && document.getElementById('fb-op-split').value === 'unequal';
}
// Shows the controls that apply. `chosen` is true when the user just picked a leaf-size option.
function fbToggleSplit(chosen = false) {
  const isPair = document.getElementById('fb-op-type').value === 'pair', unequal = fbIsUnequal();
  document.getElementById('fb-op-split-wrap').style.display = isPair ? '' : 'none';
  document.querySelectorAll('.fb-op-leaf-width').forEach(el => { el.style.display = unequal ? '' : 'none'; });
  const activeHand = document.getElementById('fb-op-hand-pair').value === 'lhra_active' ? 'LH' : document.getElementById('fb-op-hand-pair').value ? 'RH' : '';
  const hands = activeHand ? [` — ${activeHand}`, ` — ${activeHand === 'LH' ? 'RH' : 'LH'}`] : ['', ''];
  document.getElementById('fb-op-active-label').textContent = `Active leaf width${hands[0]} (in)`;
  document.getElementById('fb-op-inactive-label').textContent = `Inactive leaf width${hands[1]} (in)`;
  const width = fbNumberOf('fb-op-width');
  document.getElementById('fb-op-split-equal').textContent = isPair && !unequal && width > 0 ? `Two leaves of ${Math.round(width / 2 * 10000) / 10000}"` : '';
  // Switching to unequal starts from the equal halves.
  if (chosen && unequal && width > 0) {
    fbSetDimension('fb-op-active-leaf', width / 2);
    fbSetDimension('fb-op-inactive-leaf', width / 2);
  }
}
// Called as the user types in the width or either leaf box.
function fbLeafWidthTyped(changed) {
  if (!fbIsUnequal()) { fbToggleSplit(); return; }
  const width = fbNumberOf('fb-op-width');
  // Editing the inactive leaf moves the active one; otherwise the active leaf holds and the inactive one follows.
  const [source, target] = changed === 'fb-op-inactive-leaf' ? ['fb-op-inactive-leaf', 'fb-op-active-leaf'] : ['fb-op-active-leaf', 'fb-op-inactive-leaf'];
  fbSetDimension(target, width - fbNumberOf(source));
}

function fbToggleHand() {
  const isPair = document.getElementById('fb-op-type').value === 'pair';
  document.getElementById('fb-op-hand-single-wrap').style.display = isPair ? 'none' : '';
  document.getElementById('fb-op-hand-pair-wrap').style.display = isPair ? '' : 'none';
  document.getElementById('fb-hw-leaf-wrap').style.display = isPair ? '' : 'none';
  document.getElementById('fb-op-angle-inactive-wrap').style.display = isPair ? '' : 'none';

  // If the width is still sitting at the untouched default for the other
  // opening type, flip it to this type's default too — never overwrites a
  // value the user actually typed.
  const widthInput = document.getElementById('fb-op-width');
  const widthVal = parseFloat(widthInput.value);
  if ((widthVal === 36 || widthVal === 72) && !(fbSelectedDetail?.schedule && !fbSelectedDetail.opening_specs)) {
    widthInput.value = isPair ? 72 : 36;
    fdRefresh('fb-op-width');
  }
  fbToggleSplit();
}
function fbToggleTransom() {
  const on = document.getElementById('fb-frame-transom').checked;
  document.getElementById('fb-frame-transom-glazing-wrap').style.display = on ? '' : 'none';
  document.getElementById('fb-frame-height-wrap').style.display = on ? '' : 'none';
}

function fbRenderParts(tbodyId, emptyId, parts, kind) {
  const tbody = document.getElementById(tbodyId);
  document.getElementById(emptyId).style.display = parts.length ? 'none' : 'block';
  const sourceBadge = { profile: 'bg-blue-lt', component: 'bg-azure-lt', fastener: 'bg-purple-lt', extrusion: 'bg-blue-lt', manual: 'bg-secondary-lt' };
  tbody.innerHTML = parts.map(p => `
    <tr>
      <td>${esc(p.formatted_label)}${p.leaf ? ` <span class="badge bg-azure-lt">${esc(p.leaf)} leaf</span>` : ''}${fbRuleBadge(p)}</td>
      <td>${esc(p.product.part_number)}<div class="text-muted small">${esc(p.product.description || '')}</div></td>
      <td>${p.unit_type === 'length' ? (p.calculated_length ?? '—') + '"' : '—'}</td>
      <td>${p.unit_type === 'qty' ? p.quantity : '—'}</td>
      <td><span class="badge ${sourceBadge[p.source_type] || 'bg-secondary-lt'}">${esc(p.source_type)}</span></td>
      <td class="text-end">
        <button type="button" class="btn btn-sm btn-icon" onclick="fbOpenPartModal('${kind}', ${p.id})" data-permission="configurator.edit"><i class="ti ti-pencil"></i></button>
        ${!p.is_auto_generated ? `<button type="button" class="btn btn-sm btn-icon text-danger" onclick="fbDeletePart('${kind}', ${p.id})" data-permission="configurator.edit"><i class="ti ti-trash"></i></button>` : ''}
      </td>
    </tr>`).join('');
  applyActionPermissions();
}

// ---- Save-and-continue: auto-advance + auto-generate-on-first-save ----

// Jumps to the next relevant tab after a section save, skipping Frame/Door
// when the current scope doesn't include them. Hardware is always last —
// there's nowhere further to advance to from there.
function fbAdvanceTab(fromTab) {
  const c = fbSelectedDetail;
  const includesFrame = ['door_and_frame', 'frame_only'].includes(c.job_scope);
  const includesDoor = ['door_and_frame', 'door_only'].includes(c.job_scope);
  const order = ['opening', ...(includesFrame ? ['frame'] : []), ...(includesDoor ? ['door'] : []), 'hardware'];
  const next = order[order.indexOf(fromTab) + 1];
  if (!next) return;
  const link = document.querySelector(`a[href="#fb-tab-${next}"]`);
  if (link && window.bootstrap?.Tab) new bootstrap.Tab(link).show();
}

// Builds a human-readable +/-/~ diff between two BOM row lists, matched by
// part label + part number. Empty string means no meaningful change.
function fbDiffParts(oldParts, newParts) {
  // An unequal pair lists the same part once per leaf.
  const key = p => `${p.part_label}|${p.product?.part_number}|${p.leaf || ''}`;
  const name = p => p.part_label + (p.leaf ? ` (${p.leaf} leaf)` : '');
  const oldMap = new Map(oldParts.map(p => [key(p), p]));
  const newMap = new Map(newParts.map(p => [key(p), p]));
  const describe = p => `${p.product?.part_number || '?'} qty ${p.quantity}${p.calculated_length != null ? ', ' + p.calculated_length + '"' : ''}`;
  const lines = [];
  new Set([...oldMap.keys(), ...newMap.keys()]).forEach(k => {
    const o = oldMap.get(k), n = newMap.get(k);
    if (!o) { lines.push(`+ ${name(n)}: ${describe(n)}`); return; }
    if (!n) { lines.push(`− ${name(o)}: ${describe(o)}`); return; }
    if (String(o.quantity) !== String(n.quantity) || String(o.calculated_length ?? '') !== String(n.calculated_length ?? '') || o.product?.part_number !== n.product?.part_number) {
      lines.push(`~ ${name(o)}: ${describe(o)}  →  ${describe(n)}`);
    }
  });
  return lines.join('\n');
}

const FB_GENERATE_ENDPOINTS = {
  frame: 'frame-parts/generate',
  door: 'door-parts/generate',
  hardware: 'hardware-parts/generate',
};

function fbExistingAutoParts(kind) {
  const c = fbSelectedDetail;
  if (kind === 'frame') return (c.frame_config?.parts || []).filter(p => p.is_auto_generated);
  if (kind === 'door') return (c.door_configs || []).flatMap(d => d.parts || []).filter(p => p.is_auto_generated);
  return (c.hardware_parts || []).filter(p => p.is_auto_generated);
}

// First run for this section: always generate immediately, no prompt. A
// later run (BOM already exists): preview what would change and only
// overwrite the saved BOM if the user confirms — a spec edit made through
// another tab shouldn't silently rewrite parts someone hand-tweaked.
async function fbGenerateWithDiffPrompt(kind) {
  const res = await fbGenerateWithDiffPromptInner(kind);
  if (res && !res.preview) {
    const others = fbShowRuleWarnings(res);
    // Missing backers and door/frame duty mismatches must not pass silently.
    if (kind === 'hardware') others.filter(w => /backer/i.test(w)).forEach(w => showNotification(w, 'warning'));
    // A leaf with no tie rod must be seen, not buried with unmatched part numbers.
    if (kind === 'door') others.filter(w => /tie rod/i.test(w)).forEach(w => showNotification(w, 'warning'));
  }
  return res;
}

async function fbGenerateWithDiffPromptInner(kind) {
  const endpoint = FB_GENERATE_ENDPOINTS[kind];
  const existing = fbExistingAutoParts(kind);

  if (existing.length === 0) {
    return authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${endpoint}`, { method: 'POST' });
  }

  const preview = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${endpoint}?preview=1`, { method: 'POST' });
  const diff = fbDiffParts(existing, preview.parts || []);
  if (!diff) {
    return null; // nothing changed — leave the saved BOM alone
  }
  // Parts someone swapped to a different profile/product: the regenerate would put the standard one back.
  const standardPn = new Map((preview.parts || []).map(p => [p.part_label, p.product?.part_number]));
  const swapped = existing.filter(p => standardPn.has(p.part_label) && standardPn.get(p.part_label) !== p.product?.part_number);
  if (swapped.length) {
    const list = swapped.map(p => `• ${p.part_label}: ${p.product?.part_number} (standard: ${standardPn.get(p.part_label)})`).join('\n');
    if (!confirm(`Custom part changes have already been saved on this ${kind}:\n\n${list}\n\nDo you wish to continue and reset to standard parts? Cancel keeps your custom parts.`)) {
      return null;
    }
    return authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${endpoint}`, { method: 'POST' });
  }
  if (!confirm(`The generated ${kind} BOM has changed based on your updated inputs:\n\n${diff}\n\nApply the updated BOM? Cancel keeps the current parts list.`)) {
    return null;
  }
  return authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${endpoint}`, { method: 'POST' });
}

async function fbUnlink(scope) {
  const msg = scope === 'all'
    ? 'Unlink every configuration in this group? Each one will edit independently from now on.'
    : 'Unlink this configuration from the others? It will edit independently from now on.';
  if (!confirm(msg)) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/unlink`, { method: 'POST', body: JSON.stringify({ scope }) });
    showNotification('Unlinked successfully', 'success');
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

// ---- Bulk duplication ----
let fbDuplicateRowId = 0;

function fbOpenDuplicateModal() {
  document.getElementById('fb-duplicate-rows').innerHTML = '';
  fbDuplicateRowId = 0;
  document.getElementById('fb-duplicate-link').checked = true;
  fbAddDuplicateRow();
  showModal(document.getElementById('fb-duplicate-modal'));
}

function fbAddDuplicateRow() {
  const id = ++fbDuplicateRowId;
  const tr = document.createElement('tr');
  tr.id = `fb-dup-row-${id}`;
  tr.innerHTML = `
    <td><input type="text" class="form-control form-control-sm fb-dup-tags" placeholder="e.g. 105A or 105A, 106A"></td>
    <td>
      <select class="form-select form-select-sm fb-dup-angle">
        <option value="">Same</option>
        ${[85, 90, 95, 100, 105, 110].map(d => `<option value="${d}">${d}°</option>`).join('')}
      </select>
    </td>
    <td class="text-center"><input type="checkbox" class="form-check-input fb-dup-flip"></td>
    <td class="text-end">
      <button type="button" class="btn btn-sm btn-ghost-danger" onclick="document.getElementById('fb-dup-row-${id}').remove()">
        <i class="ti ti-x"></i>
      </button>
    </td>`;
  document.getElementById('fb-duplicate-rows').appendChild(tr);
}

// LH/RH counterparts for opening hand, pair hand, and door handing — used to
// flip an entire duplicated opening's handedness in one click instead of
// re-picking every hand-related field by hand.
const FB_HAND_SINGLE_FLIP = { lh_inswing: 'rh_inswing', rh_inswing: 'lh_inswing', lhr: 'rhr', rhr: 'lhr' };
const FB_HAND_PAIR_FLIP = { rhr_active: 'lhra_active', lhra_active: 'rhr_active' };
const FB_DOOR_HANDING_FLIP = {
  'LH (INSWING)': 'RH (INSWING)', 'RH (INSWING)': 'LH (INSWING)',
  LHR: 'RHR', RHR: 'LHR',
  'PAIR-RHRA': 'PAIR-LHRA', 'PAIR-LHRA': 'PAIR-RHRA',
};

function fbFlipHandOverrides() {
  const c = fbSelectedDetail;
  const overrides = {};
  const os = c.opening_specs;
  if (os?.opening_type === 'pair') {
    if (FB_HAND_PAIR_FLIP[os.hand_pair]) overrides.opening_specs = { hand_pair: FB_HAND_PAIR_FLIP[os.hand_pair] };
  } else if (FB_HAND_SINGLE_FLIP[os?.hand_single]) {
    overrides.opening_specs = { hand_single: FB_HAND_SINGLE_FLIP[os.hand_single] };
  }
  const handing = c.door_config?.handing;
  if (FB_DOOR_HANDING_FLIP[handing]) {
    overrides.door_config = { handing: FB_DOOR_HANDING_FLIP[handing] };
  }
  return overrides;
}

document.getElementById('fb-duplicate-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const rows = document.querySelectorAll('#fb-duplicate-rows tr');
  const duplicates = [];
  rows.forEach(row => {
    const tags = row.querySelector('.fb-dup-tags').value.split(',').map(s => s.trim()).filter(Boolean);
    if (!tags.length) return;
    const flip = row.querySelector('.fb-dup-flip').checked;
    const angle = parseInt(row.querySelector('.fb-dup-angle').value, 10);
    const overrides = flip ? fbFlipHandOverrides() : {};
    if (angle) {
      // Opening degree drives the overhead stop for the door and the frame; the door config row mirrors it.
      overrides.opening_specs = { ...overrides.opening_specs, opening_angle: angle };
      overrides.door_config = { ...overrides.door_config, opening_angle: angle };
    }
    // One configuration per door tag: a comma list in a row becomes several copies.
    tags.forEach(tag => duplicates.push({ door_tags: [tag], overrides }));
  });
  if (!duplicates.length) { showNotification('Enter at least one door tag', 'warning'); return; }

  const btn = document.getElementById('fb-duplicate-submit');
  btn.disabled = true;
  btn.textContent = 'Duplicating…';
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/duplicate`, {
      method: 'POST',
      body: JSON.stringify({ duplicates, link: document.getElementById('fb-duplicate-link').checked }),
    });
    hideModal(document.getElementById('fb-duplicate-modal'));
    showNotification(res.message, 'success');
    await fbLoadList();
  } catch (err) {
    showNotification(err.message, 'danger');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Duplicate';
  }
});

// ---- Merge as pair ----
// A pair needs opposite hands. A door with a hand set needs its opposite; one with no hand set yet is treated as
// LHR, so it needs an RHR. (The server enforces the same rule.)
const FB_MERGE_PARTNER_HAND = { lhr: 'rhr', rhr: 'lhr', lh_inswing: 'rh_inswing', rh_inswing: 'lh_inswing' };
const FB_HAND_LABELS = { lh_inswing: 'LH Inswing', rh_inswing: 'RH Inswing', lhr: 'LHR', rhr: 'RHR' };

function fbOpenMergeModal() {
  const c = fbSelectedDetail;
  if (c.is_merged_pair) { showNotification('This opening is already a merged pair.', 'warning'); return; }
  if (c.opening_specs?.opening_type === 'pair') { showNotification('This opening is already a pair — merge applies to two single doors.', 'warning'); return; }
  const own = c.opening_specs?.opening_type === 'single' ? c.opening_specs.hand_single : null;
  const required = FB_MERGE_PARTNER_HAND[own] || 'rhr';
  const others = fbConfigs.filter(o => o.id !== c.id && o.business_job_id === c.business_job.id && o.can_edit && o.job_scope !== 'frame_only'
    && !o.is_merged_pair && o.opening_type === 'single' && o.hand_single === required);
  document.getElementById('fb-merge-requirement').innerHTML = own
    ? `This door is <strong>${FB_HAND_LABELS[own]}</strong>, so the other leaf must be <strong>${FB_HAND_LABELS[required]}</strong>.`
    : `This opening has no hand set, so it is treated as <strong>LHR</strong> and the other leaf must be <strong>RHR</strong>.`;
  if (!others.length) { showNotification(`No other editable single ${FB_HAND_LABELS[required]} door on this job to merge.`, 'warning'); return; }
  document.getElementById('fb-merge-source').innerHTML = others.map(o => `<option value="${o.id}">${esc(fbEntryLabel(o, false))} · ${FB_HAND_LABELS[o.hand_single]}</option>`).join('');
  showModal(document.getElementById('fb-merge-modal'));
}

document.getElementById('fb-merge-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const sourceId = document.getElementById('fb-merge-source').value;
  if (!confirm('Merge the selected configuration into this one as a pair? The selected configuration will be deleted.')) return;
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/merge-pair`, { method: 'POST', body: JSON.stringify({ source_id: parseInt(sourceId, 10) }) });
    hideModal(document.getElementById('fb-merge-modal'));
    showNotification(res.message, 'success');
    await fbLoadJobFilterOptions();
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
});

// ---- Global settings ----
async function fbOpenGlobalSettings() {
  try {
    const data = await authenticatedFetch('/config/settings');
    const s = data.settings || {};
    document.getElementById('fb-settings-top-gap').value = s.top_gap ?? 0.125;
    document.getElementById('fb-settings-bottom-gap').value = s.bottom_gap ?? 0.6875;
    document.getElementById('fb-settings-hinge-gap').value = s.hinge_gap ?? 0.0625;
    document.getElementById('fb-settings-lock-gap').value = s.lock_gap ?? 0.0625;
    showModal(document.getElementById('fb-settings-modal'));
  } catch (err) { showNotification(err.message, 'danger'); }
}

document.getElementById('fb-settings-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const payload = {
    top_gap: parseFloat(document.getElementById('fb-settings-top-gap').value),
    bottom_gap: parseFloat(document.getElementById('fb-settings-bottom-gap').value),
    hinge_gap: parseFloat(document.getElementById('fb-settings-hinge-gap').value),
    lock_gap: parseFloat(document.getElementById('fb-settings-lock-gap').value),
  };
  try {
    await authenticatedFetch('/config/settings', { method: 'PUT', body: JSON.stringify(payload) });
    hideModal(document.getElementById('fb-settings-modal'));
    showNotification('Global settings saved', 'success');
  } catch (err) { showNotification(err.message, 'danger'); }
});

// ---- Edit details / delete ----
async function fbOpenEditModal() {
  const c = fbSelectedDetail;
  if (!c) return;
  await fbLoadJobsInto(document.getElementById('fb-edit-job'), c.business_job.id);
  const jobSelect = document.getElementById('fb-edit-job');
  jobSelect.value = String(c.business_job.id);
  const jobLocked = c.status !== 'draft' || !!c.duplicate_group_id;
  jobSelect.disabled = jobLocked;
  document.getElementById('fb-edit-job-hint').textContent = jobLocked
    ? (c.duplicate_group_id ? 'Linked to duplicates, so it stays on this job. Unlink it to move it.' : 'The job can only be changed while this is a draft.')
    : '';

  const tags = c.door_tags || [];
  const tagInput = document.getElementById('fb-edit-tag');
  tagInput.value = tags.join(', ');
  const tagLocked = !['draft', 'reserved'].includes(c.status) || tags.length > 1;
  tagInput.disabled = tagLocked;
  tagInput.required = !tagLocked;
  document.getElementById('fb-edit-tag-hint').textContent = tags.length > 1
    ? 'This older entry has several door tags. Use Duplicate to make one configuration per tag.'
    : (tagLocked ? 'The door tag can only be changed while this is a draft or reserved.' : '');

  document.getElementById('fb-edit-notes').value = c.notes || '';
  showModal(document.getElementById('fb-edit-modal'));
}

document.getElementById('fb-edit-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const c = fbSelectedDetail;
  const jobSelect = document.getElementById('fb-edit-job');
  const tagInput = document.getElementById('fb-edit-tag');
  const payload = { notes: document.getElementById('fb-edit-notes').value };
  if (!jobSelect.disabled && String(jobSelect.value) !== String(c.business_job.id)) payload.business_job_id = jobSelect.value;
  if (!tagInput.disabled && tagInput.value.trim() !== (c.door_tags || []).join(', ')) {
    if (tagInput.value.includes(',')) { showNotification('Enter a single door tag. Use Duplicate for more openings.', 'warning'); return; }
    payload.door_tag = tagInput.value.trim();
  }

  const btn = document.getElementById('fb-edit-submit');
  btn.disabled = true;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}`, { method: 'PUT', body: JSON.stringify(payload) });
    hideModal(document.getElementById('fb-edit-modal'));
    if (payload.business_job_id) document.getElementById('fb-list-job-filter').value = String(payload.business_job_id);
    showNotification('Details saved', 'success');
    await fbLoadJobFilterOptions();
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) {
    showNotification(err.message, 'danger');
  } finally {
    btn.disabled = false;
  }
});

async function fbDeleteConfig() {
  const c = fbSelectedDetail;
  if (!c) return;
  const name = `${c.business_job.job_number} ${(c.door_tags || []).join(', ') || c.scope_label}`.trim();
  const ok = await fabConfirm({
    title: 'Delete configuration?',
    message: `Delete ${name}? Its opening, frame, door and hardware settings and generated parts are removed.`
      + (c.status === 'reserved' ? ' Its reserved stock is released back to the job.' : ''),
    confirmLabel: 'Delete',
    confirmClass: 'btn-danger',
  });
  if (!ok) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}`, { method: 'DELETE' });
    fbSelectedId = null;
    fbSelectedDetail = null;
    document.getElementById('fb-detail-col').style.display = 'none';
    document.getElementById('fb-empty').style.display = '';
    showNotification('Configuration deleted', 'success');
    await fbLoadJobFilterOptions();
    await fbLoadList();
  } catch (err) {
    showNotification(err.message, 'danger');
  }
}

// ---- New configuration ----
// ---- Door schedule import: preview first; Create is only offered for the file and job just previewed. ----
async function fbOpenScheduleImport() {
  const current = fbSelectedDetail?.business_job?.id || document.getElementById('fb-list-job-filter')?.value || '';
  const jobs = await fbFetchJobs(current);
  const select = document.getElementById('fb-sched-job');
  select.innerHTML = '<option value="">— select a job —</option>' + jobs.map(j => `<option value="${j.id}">${esc(j.job_name)} (${esc(j.job_number)})</option>`).join('');
  select.value = current;
  document.getElementById('fb-sched-file').value = '';
  fbScheduleChanged();
  showModal(document.getElementById('fb-schedule-modal'));
}

let fbScheduleSeq = 0;
function fbScheduleChanged() {
  fbScheduleSeq++;
  document.getElementById('fb-sched-result').innerHTML = '';
  const create = document.getElementById('fb-sched-create');
  create.disabled = true;
  create.textContent = 'Create';
}

async function fbScheduleSend(commit) {
  const job = document.getElementById('fb-sched-job').value, file = document.getElementById('fb-sched-file').files[0];
  if (!job || !file) { showNotification('Choose a job and a schedule file.', 'warning'); return null; }
  const body = new FormData();
  body.append('business_job_id', job);
  body.append('job_scope', document.getElementById('fb-sched-scope').value);
  body.append('file', file);
  if (commit) body.append('commit', '1');
  const response = await authenticatedUpload('/door-frame-configurations/import-schedule', body);
  const data = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data.message || 'The schedule could not be read.');
  return data;
}

function fbScheduleResultHtml(plan) {
  const s = plan.summary;
  const tile = (n, label) => `<span class="badge bg-secondary-lt fs-4 me-2 mb-1">${n} ${label}</span>`;
  const angle = d => [d.degree_active, d.degree_inactive].filter(x => x !== null).map(x => x + '°').join(' / ') || '—';
  // Rows needing attention come first.
  const doors = [...plan.doors].sort((a, b) => (b.notes.length > 0) - (a.notes.length > 0) || a.line - b.line);
  return `
    <div class="mb-2">${plan.committed
      ? tile(s.doors_to_create, 'draft(s) created') + tile(s.sets_to_create, 'hardware set(s) created')
      : tile(s.doors_to_create, 'draft(s) to create') + tile(s.sets_to_create, 'new set(s)')}${s.sets_existing ? tile(s.sets_existing, 'set(s) already there') : ''}${s.doors_skipped ? tile(s.doors_skipped, 'row(s) skipped') : ''}${s.doors_flagged ? tile(s.doors_flagged, 'door(s) to check') : ''}</div>
    ${plan.warnings.map(w => `<div class="alert alert-warning py-2">${esc(w)}</div>`).join('')}
    <details class="mb-2"><summary>${plan.sets.length} hardware set(s)</summary>
      <table class="table table-sm mb-0"><thead><tr><th>Set (Heading ID)</th><th>Type</th><th>Doors</th><th>Schedule HwSet</th><th></th></tr></thead><tbody>
      ${plan.sets.map(x => `<tr><td>${esc(x.name)}</td><td>${x.is_pair ? 'Pair' : 'Single'}</td><td>${x.doors}</td><td class="text-muted">${esc(x.hw_sets.join(', '))}</td>
        <td>${x.action === 'create' ? '<span class="badge bg-green-lt">new</span>' : `<span class="badge bg-secondary-lt">exists · ${x.items} item(s)</span>`}</td></tr>`).join('')}
      </tbody></table></details>
    <table class="table table-sm table-vcenter mb-0"><thead><tr><th>Door</th><th>Set</th><th>Opening (in)</th><th>Hand</th><th>Degree</th><th></th><th>Notes</th></tr></thead><tbody>
      ${doors.map(d => `<tr class="${d.action === 'skip' ? 'text-muted' : ''}"><td><strong>${esc(d.door || '(blank)')}</strong></td><td>${esc(d.heading)}</td><td class="text-nowrap">${d.width ?? '—'} × ${d.height ?? '—'}</td><td>${esc(d.hand || '—')}</td><td>${angle(d)}</td>
        <td>${d.action === 'skip' ? '<span class="badge bg-secondary-lt">skip</span>' : '<span class="badge bg-green-lt">draft</span>'}</td>
        <td class="small ${d.notes.length ? 'text-warning' : ''}">${d.notes.map(esc).join('<br>')}</td></tr>`).join('')}
    </tbody></table>`;
}

async function fbSchedulePreview() {
  fbScheduleChanged();
  const mine = fbScheduleSeq;
  try {
    const plan = await fbScheduleSend(false);
    // The job, scope or file may have changed while this was loading.
    if (!plan || mine !== fbScheduleSeq) return;
    document.getElementById('fb-sched-result').innerHTML = fbScheduleResultHtml(plan);
    const n = plan.summary.doors_to_create, sets = plan.summary.sets_to_create, create = document.getElementById('fb-sched-create');
    create.disabled = !n && !sets;
    create.textContent = n || sets ? `Create ${n} draft(s) and ${sets} set(s)` : 'Nothing new to create';
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbScheduleCreate() {
  const create = document.getElementById('fb-sched-create'), preview = document.getElementById('fb-sched-preview');
  create.disabled = preview.disabled = true;
  try {
    const plan = await fbScheduleSend(true);
    if (!plan) return;
    document.getElementById('fb-sched-result').innerHTML = fbScheduleResultHtml(plan);
    create.textContent = 'Created';
    showNotification(`${plan.summary.doors_to_create} draft configuration(s) and ${plan.summary.sets_to_create} hardware set(s) created`, 'success');
    await Promise.all([fbLoadJobFilterOptions(), fbLoadList()]);
  } catch (err) {
    create.disabled = false;
    showNotification(err.message, 'danger');
  } finally { preview.disabled = false; }
}

async function fbOpenNewModal() {
  await fbLoadJobsInto(document.getElementById('fb-new-job'));
  document.getElementById('fb-new-form').reset();
  const jobSelect = document.getElementById('fb-new-job');
  const currentJobId = document.getElementById('fb-list-job-filter').value || fbSelectedDetail?.business_job?.id;
  if (currentJobId && [...jobSelect.options].some(o => o.value === String(currentJobId))) {
    jobSelect.value = String(currentJobId);
  }
  showModal(document.getElementById('fb-new-modal'));
}
document.getElementById('fb-new-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const payload = {
    business_job_id: document.getElementById('fb-new-job').value,
    job_scope: document.getElementById('fb-new-scope').value,
    door_tags: [document.getElementById('fb-new-tags').value.trim()].filter(Boolean),
  };
  if (document.getElementById('fb-new-tags').value.includes(',')) {
    showNotification('Enter a single door tag. Use Duplicate afterwards for more openings.', 'warning');
    return;
  }
  try {
    const res = await authenticatedFetch('/door-frame-configurations', { method: 'POST', body: JSON.stringify(payload) });
    hideModal(document.getElementById('fb-new-modal'));
    await fbLoadJobFilterOptions();
    await fbLoadList();
    await fbSelect(res.configuration.id);
  } catch (err) { showNotification(err.message, 'danger'); }
});

// ---- Opening specs ----
// The dimension boxes are text fields beside the real inputs; their typing bubbles up to the form.
document.getElementById('fb-opening-form').addEventListener('input', e => {
  const id = e.target.previousElementSibling?.id;
  if (['fb-op-width', 'fb-op-active-leaf', 'fb-op-inactive-leaf'].includes(id)) fbLeafWidthTyped(id);
});
document.getElementById('fb-op-hand-pair').addEventListener('change', () => fbToggleSplit());

document.getElementById('fb-opening-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const isPair = document.getElementById('fb-op-type').value === 'pair';
  const isButt = document.getElementById('fb-op-hinging').value === 'butt';
  const payload = {
    job_scope: document.getElementById('fb-op-scope').value,
    opening_type: document.getElementById('fb-op-type').value,
    hand_single: isPair ? null : document.getElementById('fb-op-hand-single').value,
    hand_pair: isPair ? document.getElementById('fb-op-hand-pair').value : null,
    door_opening_width: parseFloat(document.getElementById('fb-op-width').value),
    door_opening_height: parseFloat(document.getElementById('fb-op-height').value),
    active_leaf_width: fbIsUnequal() ? (fbNumberOf('fb-op-active-leaf') || null) : null,
    hinging: document.getElementById('fb-op-hinging').value,
    opening_angle: parseInt(document.getElementById('fb-op-angle').value, 10) || 90,
    opening_angle_inactive: isPair ? (parseInt(document.getElementById('fb-op-angle-inactive').value, 10) || null) : null,
    butt_hinge_count: isButt ? parseInt(document.getElementById('fb-op-butt-hinge-count').value || 3, 10) : null,
    hinge_spacing_standard_id: isButt ? (document.getElementById('fb-op-hinge-standard').value || null) : null,
    finish: document.getElementById('fb-op-finish').value,
    glazing: document.getElementById('fb-op-glazing').value || null,
    backer_manufacturer: document.getElementById('fb-op-backers').value || null,
  };
  // With a frame system chosen the dropdown only mirrors it, so there is nothing to save.
  if (!fbSelectedDetail?.manufacturing?.from_frame_system) payload.manufacturer = document.getElementById('fb-op-manufacturer').value;
  if (isButt && !payload.hinge_spacing_standard_id) { showNotification('Select a hinge spacing standard', 'warning'); return; }
  if (fbIsUnequal()) {
    const active = payload.active_leaf_width, inactive = payload.door_opening_width - (active || 0);
    if (!active || inactive <= 0) { showNotification('Enter leaf widths that are both above zero and add up to the opening width.', 'warning'); return; }
  }
  if (payload.door_opening_width < 30 && !confirm(`${payload.door_opening_width}" is narrower than the usual 30" minimum. Please verify this is correct before continuing.`)) return;
  if (payload.door_opening_height < 70 && !confirm(`${payload.door_opening_height}" is shorter than the usual 70" minimum. Please verify this is correct before continuing.`)) return;
  try {
    // Door parts depend on the width and the leaf split, so a generated list is re-checked when either changes.
    const before = fbSelectedDetail?.opening_specs;
    const doorSizeChanged = !!before && (Number(before.door_opening_width) !== payload.door_opening_width
      || Number(before.is_unequal_pair ? before.active_leaf_width : 0) !== Number(payload.active_leaf_width && payload.active_leaf_width * 2 !== payload.door_opening_width ? payload.active_leaf_width : 0));
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/opening-specs`, { method: 'PUT', body: JSON.stringify(payload) });
    showNotification('Opening specs saved', 'success');
    if (res.warnings && res.warnings.length) {
      res.warnings.forEach(w => showNotification(w, 'warning'));
    }
    await fbLoadDetail();
    if (doorSizeChanged) await fbRefreshDoorBom();
    await fbRefreshHardwareBom();

    fbAdvanceTab('opening');
  } catch (err) { showNotification(err.message, 'danger'); }
});

// ---- Frame config ----
document.getElementById('fb-frame-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const hasTransom = document.getElementById('fb-frame-transom').checked;
  const payload = {
    frame_series_id: document.getElementById('fb-frame-series').value,
    has_transom: hasTransom,
    has_threshold: document.getElementById('fb-frame-threshold').checked,
    transom_glazing: hasTransom ? document.getElementById('fb-frame-transom-glazing').value : null,
    total_frame_height: hasTransom ? parseFloat(document.getElementById('fb-frame-height').value || 0) : null,
  };
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/frame-config`, { method: 'PUT', body: JSON.stringify(payload) });
    showNotification('Frame configuration saved', 'success');
    const genRes = await fbGenerateWithDiffPrompt('frame');
    if (genRes) showNotification('Frame parts generated', 'success');
    await fbLoadDetail();
    await fbRefreshHardwareBom();
    fbAdvanceTab('frame');
  } catch (err) { showNotification(err.message, 'danger'); }
});

// ---- Door 1 / Door 2 tabs (merged pair): both links show the one Door pane, filled for the chosen leaf ----
['fb-door-tab-link', 'fb-door2-tab-link'].forEach(id => {
  document.getElementById(id).addEventListener('shown.bs.tab', (e) => {
    const leaf = e.target.dataset.leaf;
    if (!fbSelectedDetail?.is_merged_pair || leaf === fbDoorLeaf) return;
    fbDoorLeaf = leaf;
    fbRenderDetail();
  });
});

// ---- Door config ----
document.getElementById('fb-door-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const midQty = parseInt(document.getElementById('fb-door-midqty').value || 0, 10);
  const payload = {
    ...(fbSelectedDetail.is_merged_pair ? { leaf: fbDoorLeaf } : {}),
    door_series: document.getElementById('fb-door-series').value,
    stile_width: document.getElementById('fb-door-stile').value,
    top_rail_label: document.getElementById('fb-door-toprail').value,
    bot_rail_label: document.getElementById('fb-door-botrail').value,
    mid_rail_label: midQty > 0 ? (document.getElementById('fb-door-midrail').value || null) : null,
    mid_qty: midQty,
    mid_loc1: midQty >= 1 ? parseFloat(document.getElementById('fb-door-midloc1').value || 0) : null,
    mid_loc2: midQty >= 2 ? parseFloat(document.getElementById('fb-door-midloc2').value || 0) : null,
  };
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/door-config`, { method: 'PUT', body: JSON.stringify(payload) });
    showNotification('Door configuration saved', 'success');
    // Without doors in the catalog there is nothing to generate; the Door tab says so.
    const genRes = fbMakerHasDoors() ? await fbGenerateWithDiffPrompt('door') : null;
    if (genRes) {
      showNotification('Door parts generated', 'success');
      if (genRes.warnings && genRes.warnings.length) {
        showNotification(`${genRes.warnings.length} PN(s) could not be matched to a product — see console.`, 'warning');
        console.warn('Door BOM warnings:', genRes.warnings);
      }
    }
    await fbLoadDetail();
    await fbRefreshHardwareBom();
    fbAdvanceTab('door');
  } catch (err) { showNotification(err.message, 'danger'); }
});

// ---- BOM ----
async function fbGenerateParts() {
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/frame-parts/generate`, { method: 'POST' });
    showNotification('Parts generated', 'success');
    fbShowRuleWarnings(res);
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbGenerateDoorParts() {
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/door-parts/generate`, { method: 'POST' });
    showNotification('Door parts generated', 'success');
    const warnings = fbShowRuleWarnings(res);
    if (warnings.length) {
      showNotification(`${warnings.length} PN(s) could not be matched to a product — see console.`, 'warning');
      console.warn('Door BOM warnings:', warnings);
    }
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

function fbPartsSource(kind) {
  return kind === 'door' ? (fbSelectedDetail.door_configs || []).flatMap(d => d.parts || []) : (fbSelectedDetail.frame_config?.parts || []);
}
function fbPartsEndpoint(kind) {
  return kind === 'door' ? 'door-parts' : 'frame-parts';
}

async function fbOpenPartModal(kind, id) {
  const part = fbPartsSource(kind).find(p => p.id == id);
  document.getElementById('fb-part-id').value = id;
  document.getElementById('fb-part-kind').value = kind;
  document.getElementById('fb-part-label').value = part.part_label;
  document.getElementById('fb-part-label').disabled = part.is_auto_generated;
  fbSetPartProduct(part.product);
  document.getElementById('fb-part-unittype').value = part.unit_type;
  document.getElementById('fb-part-unittype').disabled = part.is_auto_generated;
  document.getElementById('fb-part-amount').value = part.unit_type === 'length' ? part.calculated_length : part.quantity;
  showModal(document.getElementById('fb-part-modal'));
}
function fbAddManualPart(kind) {
  {
    document.getElementById('fb-part-id').value = '';
    document.getElementById('fb-part-kind').value = kind;
    document.getElementById('fb-part-label').value = '';
    document.getElementById('fb-part-label').disabled = false;
    fbSetPartProduct(null);
    document.getElementById('fb-part-unittype').value = 'length';
    document.getElementById('fb-part-unittype').disabled = false;
    document.getElementById('fb-part-amount').value = '';
    showModal(document.getElementById('fb-part-modal'));
  }
}
document.getElementById('fb-part-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = document.getElementById('fb-part-id').value;
  const kind = document.getElementById('fb-part-kind').value;
  const endpoint = fbPartsEndpoint(kind);
  const unitType = document.getElementById('fb-part-unittype').value;
  const amount = parseFloat(document.getElementById('fb-part-amount').value || 0);
  if (!document.getElementById('fb-part-product').value) { showNotification('Search for and select a product', 'warning'); return; }
  try {
    if (id) {
      await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${endpoint}/${id}`, {
        method: 'PUT',
        body: JSON.stringify({
          product_id: document.getElementById('fb-part-product').value,
          calculated_length: unitType === 'length' ? amount : null,
          quantity: unitType === 'qty' ? amount : 1,
        }),
      });
    } else if (kind === 'door') {
      // Door parts have no bulk-manual endpoint — generate first, then add via the single-part PUT isn't
      // available pre-creation, so manual door parts are created through frame-parts-style bulk isn't offered;
      // fall back to requiring at least one generate pass first.
      showNotification('Generate door parts at least once before adding a manual part.', 'warning');
      return;
    } else {
      // Frame manual add: merge with existing manual parts and bulk-save.
      const existingManual = fbPartsSource('frame').filter(p => !p.is_auto_generated).map(p => ({
        part_label: p.part_label, product_id: p.product?.id ?? null, calculated_length: p.calculated_length,
        quantity: p.quantity, unit_type: p.unit_type,
      }));
      existingManual.push({
        part_label: document.getElementById('fb-part-label').value,
        product_id: document.getElementById('fb-part-product').value,
        calculated_length: unitType === 'length' ? amount : null,
        quantity: unitType === 'qty' ? amount : 1,
        unit_type: unitType,
      });
      await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/frame-parts`, {
        method: 'PUT', body: JSON.stringify({ parts: existingManual }),
      });
    }
    hideModal(document.getElementById('fb-part-modal'));
    await fbLoadDetail();
    if (id && kind === 'frame') showNotification('Part saved — related frame dimensions were recalculated for the new profile', 'info');
  } catch (err) { showNotification(err.message, 'danger'); }
});
async function fbDeletePart(kind, id) {
  if (!confirm('Remove this part?')) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${fbPartsEndpoint(kind)}/${id}`, { method: 'DELETE' });
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

// ---- Material consumption preview (draft, before reserving) ----
async function fbOpenMaterial(scope) {
  const body = document.getElementById('fb-material-body');
  if (!scope) {
    body.textContent = 'Loading…';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('fb-material-modal')).show();
  }
  try {
    const d = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/material-consumption${scope ? '?scope=' + scope : ''}`);
    if (d.needs_scope) {
      // More than one draft on this job: ask which to check.
      body.innerHTML = `<p>This job has <strong>${d.drafts.length}</strong> draft openings. Which should be checked?</p>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <button class="btn btn-primary" onclick="fbOpenMaterial('this')">This opening only</button>
          <button class="btn btn-outline-primary" onclick="fbOpenMaterial('drafts')">All ${d.drafts.length} drafts for this job</button>
        </div>
        <div class="text-muted small">Drafts: ${d.drafts.map(x => esc(x.label) + (x.current ? ' (this one)' : '')).join(', ')}</div>`;
      return;
    }
    const rows = d.rows.map(r => `<tr class="${r.short > 0 ? 'table-danger' : ''}">
        <td>${esc(r.part_number)}${r.finish ? ' <span class="text-muted">' + esc(r.finish) + '</span>' : ''}<div class="text-muted small">${esc(r.description || '')}</div></td>
        <td class="text-end">${r.needed}</td><td class="text-end">${r.available}</td>
        <td class="text-end">${r.short > 0 ? '<span class="badge bg-red-lt">short ' + r.short + '</span>' : '<span class="text-success">OK</span>'}</td></tr>`).join('');
    body.innerHTML = `<div class="mb-2 text-muted">${d.scope === 'drafts' ? 'All drafts' : 'This opening'}: ${d.openings.map(o => esc(o.label)).join(', ')}
        ${d.scope === 'drafts' ? '<a href="#" class="ms-2" onclick="fbOpenMaterial(\'this\');return false">this opening only</a>' : ''}</div>
      ${d.warnings.map(w => `<div class="alert alert-warning py-2">${esc(w)}</div>`).join('')}
      ${d.rows.length ? `<table class="table table-sm"><thead><tr><th>Part</th><th class="text-end">Needed</th><th class="text-end">Available</th><th></th></tr></thead><tbody>${rows}</tbody></table>
        <div class="text-muted small">Needed is what reserving would commit (extrusions in tenths of a stick). Available is current stock less other reservations. ${d.short_count ? '<strong>' + d.short_count + ' part(s) short.</strong>' : ''}</div>`
        : '<div class="text-muted">Nothing to consume yet.</div>'}`;
  } catch (e) {
    body.innerHTML = '<div class="alert alert-danger">' + esc(e.message || 'Could not load material consumption.') + '</div>';
  }
}

// ---- Material cost (BOM quantities x product net price) ----
async function fbOpenCost() {
  const body = document.getElementById('fb-cost-body');
  body.textContent = 'Loading…';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('fb-cost-modal')).show();
  const money = (v, maxDp = 2) => v == null ? '—' : '$' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: maxDp });
  try {
    const d = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/cost`);
    const notes = [...d.warnings];
    if (d.missing_price) notes.push(`${d.missing_price} item(s) have no net price set and are counted at $0 — the total is understated.`);
    if (d.unpriced_special_order) notes.push(`${d.unpriced_special_order} special-order hardware item(s) have no inventory product and are not priced.`);
    const rows = d.rows.map(r => `<tr class="${r.net_price > 0 ? '' : 'table-warning'}">
        <td>${esc(r.part_number)}${r.finish ? ' <span class="text-muted">' + esc(r.finish) + '</span>' : ''}<div class="text-muted small">${esc(r.description || '')}</div></td>
        <td class="text-end">${r.quantity}</td><td class="text-end">${r.net_price > 0 ? money(r.net_price, 4) + (r.pack_size > 1 ? '<div class="text-muted small">' + money(r.pack_net_price) + ' / pack of ' + r.pack_size + '</div>' : '') : '<span class="badge bg-yellow-lt">no net price</span>'}</td>
        <td class="text-end">${money(r.extended)}</td></tr>`).join('');
    body.innerHTML = `${notes.map(w => `<div class="alert alert-warning py-2">${esc(w)}</div>`).join('')}
      ${d.rows.length ? `<table class="table table-sm"><thead><tr><th>Part</th><th class="text-end">Qty</th><th class="text-end">Net price</th><th class="text-end">Extended</th></tr></thead>
        <tbody>${rows}</tbody><tfoot><tr><th colspan="3" class="text-end">Material total</th><th class="text-end">${money(d.total)}</th></tr></tfoot></table>
        <div class="text-muted small">Quantities match the material list (extrusions and roll stock in tenths of a stick/roll); price is the item's Net Price per stock unit (per piece for pack items, from the pack price).</div>`
        : '<div class="text-muted">No parts generated yet.</div>'}`;
  } catch (e) {
    body.innerHTML = '<div class="alert alert-danger">' + esc(e.message || 'Could not load cost.') + '</div>';
  }
}

async function fbExportCostPdf() {
  try {
    const res = await fetch(`/api/v1/door-frame-configurations/${fbSelectedId}/cost/export`, {
      credentials: 'include',
      headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    });
    if (!res.ok) throw new Error('Export failed');
    const name = (res.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || `Cost_${fbSelectedId}.pdf`;
    const url = URL.createObjectURL(await res.blob());
    const a = Object.assign(document.createElement('a'), { href: url, download: name });
    document.body.appendChild(a); a.click(); a.remove();
    URL.revokeObjectURL(url);
  } catch (err) { showNotification(err.message, 'danger'); }
}

// ---- Reserve ----
function fbToggleReserve() {
  return fbSelectedDetail.status === 'reserved' ? fbUnreserveConfiguration() : fbReserveConfiguration();
}

async function fbReserveConfiguration() {
  try {
    const data = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/reserve`, { method: 'POST' });
    showNotification('Configuration reserved', 'success');
    (data.warnings || []).forEach(w => showNotification(w, 'warning'));
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbUnreserveConfiguration() {
  if (!confirm('Move this opening back to draft? It drops out of the job reservation (other openings stay reserved).')) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/unreserve`, { method: 'POST' });
    showNotification('Configuration moved back to draft', 'success');
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

// ---- Release (preflight + confirmations) ----
// Modes: 'full' = release & lock; 'cut' = release to CutFlow only (hardware stays editable);
// 'options' = change which cut lists a cut-released opening sends.
let fbPreflight = null;
let fbReleaseMode = 'full';

function fbCutflowSentText(c) {
  const parts = [];
  if (c.cutflow_include_frame) parts.push('frame');
  if (c.cutflow_include_door) parts.push('door');
  const withheld = ['frame', 'door'].filter(x => !parts.includes(x));
  return `Sent to CutFlow: ${parts.join(' + ') || 'nothing'}${withheld.length ? ` (${withheld.join(' + ')} withheld)` : ''}.`;
}

// "Send frame / door cut list to CutFlow" checkboxes; a part that isn't in this opening's scope is off and disabled.
function fbCutflowCheckboxesHtml(c, allowNone = false) {
  const includesFrame = ['door_and_frame', 'frame_only'].includes(c.job_scope);
  const includesDoor = ['door_and_frame', 'door_only'].includes(c.job_scope);
  const box = (id, label, scoped, checked) => `<label class="form-check"><input class="form-check-input fb-cf-flag" type="checkbox" id="${id}" ${scoped && checked ? 'checked' : ''} ${scoped ? '' : 'disabled'}><span class="form-check-label">${label}</span></label>`;
  return `<div class="mb-3"><div class="form-label">Cut lists to send to CutFlow</div>
    ${box('fb-cf-frame', 'Frame', includesFrame, c.cutflow_include_frame)}
    ${box('fb-cf-door', 'Door', includesDoor, c.cutflow_include_door)}
    <div class="form-text">Uncheck one if it is ordered precut.${allowNone ? ' Uncheck both to release without sending anything to CutFlow (e.g. precut doors that only need hardware).' : ''} Withheld parts still stay in the BOM and reservation.</div>
    <div class="form-text text-warning fb-cf-none" style="display:none"><i class="ti ti-info-circle me-1"></i>Nothing will be sent to CutFlow for this opening.</div></div>`;
}

async function fbOpenRelease(mode = 'full') {
  fbReleaseMode = mode;
  const body = document.getElementById('fb-release-body');
  const confirmBtn = document.getElementById('fb-release-confirm');
  const c = fbSelectedDetail;
  body.textContent = 'Checking…';
  confirmBtn.disabled = true;
  document.getElementById('fb-release-title').textContent = { cut: 'Release to CutFlow', options: 'CutFlow cut lists', pre: 'Pre-release doors' }[mode] || 'Release to production';
  confirmBtn.innerHTML = { cut: '<i class="ti ti-cut me-1"></i>Release to CutFlow', options: '<i class="ti ti-check me-1"></i>Save &amp; rebuild', pre: '<i class="ti ti-door-enter me-1"></i>Pre-release doors' }[mode]
    || '<i class="ti ti-lock me-1"></i>Release &amp; lock';
  bootstrap.Modal.getOrCreateInstance(document.getElementById('fb-release-modal')).show();

  if (mode === 'options') {
    fbPreflight = { ready: true };
    body.innerHTML = `<p>Choose what goes to CutFlow. The work order's generated cut-list lines are rebuilt to match (not possible once cutting has started).</p>${fbCutflowCheckboxesHtml(c)}`;
    fbReleaseCheck();
    return;
  }

  try {
    fbPreflight = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/release-preflight${mode === 'full' ? '' : '?mode=' + mode}`);
  } catch (err) { body.innerHTML = `<div class="alert alert-danger">${esc(err.message)}</div>`; return; }

  const p = fbPreflight;
  const list = (items, cls) => items.length ? `<div class="alert alert-${cls}"><ul class="mb-0 ps-3">${items.map(i => `<li>${esc(i)}</li>`).join('')}</ul></div>` : '';
  const preSent = c.doors_pre_released_at ? `<p class="text-muted">The doors were pre-released; ${c.cutflow_include_door ? 'their cuts are already in CutFlow' : 'their cuts were withheld'}. Only the frame is sent now.</p>` : '';
  const intro = mode === 'pre'
    ? `<p>Releases <strong>only the doors</strong> to the shop ahead of the work order, so they can be cut, prepped and have hardware applied. The opening sizes, door and hardware <strong>lock</strong>; <strong>the frame stays editable</strong> until the normal release.</p>
       <div class="mb-3"><label class="form-check"><input class="form-check-input" type="checkbox" id="fb-pre-cut-door" ${c.cutflow_include_door ? 'checked' : ''}><span class="form-check-label">Send the door cut list to CutFlow</span></label>
       <div class="form-text">Uncheck for precut doors that only need prep and hardware.</div></div>`
    : mode === 'cut' && c.doors_pre_released_at
    ? `<p>Sends this opening's frame cut list to CutFlow so cutting can start. The frame <strong>locks</strong>.</p>${preSent}`
    : mode === 'full' && c.doors_pre_released_at && c.status !== 'cut_released'
    ? `<p>Releasing <strong>locks</strong> this opening and sends the frame's extrusions to the cut list.</p>${preSent}${['door_and_frame', 'frame_only'].includes(c.job_scope) ? `<label class="form-check mb-3"><input class="form-check-input fb-cf-flag" type="checkbox" id="fb-cf-frame" ${c.cutflow_include_frame ? 'checked' : ''}><span class="form-check-label">Send the frame cut list to CutFlow</span></label>` : ''}`
    : mode === 'cut'
    ? `<p>Sends this opening's cut list to CutFlow so cutting can start. The opening, frame and door <strong>lock</strong>; <strong>hardware stays editable</strong> until you do the full release.</p>${fbCutflowCheckboxesHtml(c)}`
    : `<p>Releasing <strong>locks</strong> this opening, sends its extrusions to the cut list. Inventory is only held if this opening was <strong>Reserved</strong> first — release does not reserve on its own.</p>${c.status === 'cut_released' ? `<p class="text-muted">${esc(fbCutflowSentText(c))}</p>` : fbCutflowCheckboxesHtml(c, true)}`;
  body.innerHTML =
    list(p.blockers, 'danger') +
    list(p.warnings, 'warning') +
    (p.ready ? `${intro}
      ${p.confirmations.map(x => `<label class="form-check"><input class="form-check-input fb-rel-confirm" type="checkbox" data-key="${x.key}" onchange="fbReleaseCheck()"><span class="form-check-label">${esc(x.label)}</span></label>`).join('')}` : '<p class="text-muted mb-0">Fix the items above, then try again.</p>');
  fbReleaseCheck();
}

function fbReleaseCheck() {
  const boxes = [...document.querySelectorAll('.fb-rel-confirm')];
  const flags = [...document.querySelectorAll('.fb-cf-flag')];
  // A full release may send nothing (precut doors needing only hardware); CutFlow release must send something.
  const sendsSomething = fbReleaseMode === 'full' || !flags.length || flags.some(f => f.checked);
  const none = document.querySelector('.fb-cf-none');
  if (none) none.style.display = (fbReleaseMode === 'full' && flags.length && !flags.some(f => f.checked)) ? '' : 'none';
  const boxesOk = fbReleaseMode === 'options' || (boxes.length && boxes.every(b => b.checked));
  document.getElementById('fb-release-confirm').disabled = !(fbPreflight && fbPreflight.ready && boxesOk && sendsSomething);
  document.querySelectorAll('.fb-cf-flag').forEach(f => { f.onchange = fbReleaseCheck; });
}

async function fbConfirmRelease() {
  const payload = {};
  document.querySelectorAll('.fb-rel-confirm').forEach(b => { payload[b.dataset.key] = b.checked; });
  if (document.getElementById('fb-cf-frame')) payload.cutflow_include_frame = document.getElementById('fb-cf-frame').checked;
  if (document.getElementById('fb-cf-door')) payload.cutflow_include_door = document.getElementById('fb-cf-door').checked;
  if (document.getElementById('fb-pre-cut-door')) payload.cutflow_include_door = document.getElementById('fb-pre-cut-door').checked;
  const path = { full: 'release', cut: 'cut-release', options: 'cutflow-options', pre: 'pre-release' }[fbReleaseMode];
  const method = fbReleaseMode === 'options' ? 'PUT' : 'POST';
  const discard = !!(fbSelectedDetail.cut_list && fbSelectedDetail.cut_list.diverged);
  if (fbReleaseMode === 'options') {
    if (discard && !confirm('The work order\'s cut list has hand edits. Rebuilding discards edits to the generated lines. Continue?')) return;
    payload.confirm_discard_cut_edits = discard;
    if (fbSelectedDetail.cut_list?.cut_started) {
      if (!confirm(fbCutInProgressText())) return;
      payload.confirm_cut_in_progress = true;
    }
  }
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/${path}`, { method, body: JSON.stringify(payload) });
    bootstrap.Modal.getInstance(document.getElementById('fb-release-modal')).hide();
    showNotification(fbReleaseMode === 'pre' ? (res.message || 'Doors pre-released')
      : { full: 'Configuration released and locked', cut: 'Released to CutFlow', options: 'CutFlow cut lists updated' }[fbReleaseMode], 'success');
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

// The list is being cut, but nothing of this opening's has been logged yet.
function fbCutInProgressText() {
  return 'The work order\'s cut list is being cut right now. No parts of this opening are logged as cut, but some may already have been cut or be on the saw.'
    + (fbSelectedDetail.cut_list.opening_on_saw ? '\n\nParts of this opening ARE on the stick loaded at the saw. Tell the operator before you continue.' : '')
    + '\n\nOnly this opening\'s lines change; the rest of the cut list is left alone. Continue?';
}

async function fbUnrelease() {
  const diverged = fbSelectedDetail.cut_list && fbSelectedDetail.cut_list.diverged;
  const cutting = !!(fbSelectedDetail.cut_list && fbSelectedDetail.cut_list.cut_started);
  const msg = (fbSelectedDetail.doors_pre_released_at
      ? 'Un-release this opening? It goes back to pre-released: the frame becomes editable again, the doors stay locked, and the frame\'s cut-list lines are rebuilt.'
      : 'Un-release this opening? It becomes fully editable again (still reserved) and its generated cut-list lines are rebuilt.')
    + (diverged ? '\n\nThe work order\'s cut list has hand edits — rebuilding discards edits to the generated lines.' : '');
  if (!confirm(msg)) return;
  if (cutting && !confirm(fbCutInProgressText())) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/unrelease`, { method: 'POST', body: JSON.stringify({ confirm_discard_cut_edits: !!diverged, confirm_cut_in_progress: cutting }) });
    showNotification(fbSelectedDetail.doors_pre_released_at ? 'Back to pre-released — the frame is editable again' : 'Configuration is editable again (reserved)', 'success');
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbUndoPreRelease() {
  if (!confirm('Undo the pre-release? The doors and hardware become editable again, their rows on the pre-release work order are removed and their lines come off the CutFlow list.')) return;
  try {
    await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/undo-pre-release`, { method: 'POST' });
    showNotification('Pre-release undone', 'success');
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbAssignWorkOrder(workOrderId, label) {
  if (!confirm(`Move these pre-released doors onto ${label}? Their production progress moves with them, and the opening's frame row is added there.`)) return;
  try {
    const res = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/assign-work-order`, { method: 'POST', body: JSON.stringify({ work_order_id: workOrderId }) });
    showNotification(res.message || `Assigned to ${label}`, 'success');
    await fbLoadList();
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbCreateReservation() {
  try {
    const data = await authenticatedFetch(`/door-frame-configurations/${fbSelectedId}/create-reservation`, { method: 'POST' });
    showNotification(`Reservation ${data.job_reservation_number || data.job_reservation_id} created`, 'success');
    await fbLoadDetail();
  } catch (err) { showNotification(err.message, 'danger'); }
}

async function fbExportPdf() {
  try {
    showNotification('Generating cut sheet PDF...', 'info');
    const response = await apiCall(`/door-frame-configurations/${fbSelectedId}/export-pdf`);
    if (!response.ok) {
      const err = await response.json().catch(() => ({}));
      showNotification(err.message || 'PDF export failed', 'danger');
      return;
    }
    const blob = await response.blob();
    const disposition = response.headers.get('Content-Disposition') || '';
    const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
    const filename = match ? match[1].replace(/['"]/g, '') : `CutSheet_${fbSelectedId}.pdf`;
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  } catch (err) {
    console.error('Cut sheet PDF export error:', err);
    showNotification('Failed to export cut sheet PDF', 'danger');
  }
}

async function fbExportCsv() {
  try {
    showNotification('Generating cut list CSV...', 'info');
    const response = await apiCall(`/door-frame-configurations/${fbSelectedId}/export-csv`);
    if (!response.ok) {
      const err = await response.json().catch(() => ({}));
      showNotification(err.message || 'CSV export failed', 'danger');
      return;
    }
    const blob = await response.blob();
    const disposition = response.headers.get('Content-Disposition') || '';
    const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
    const filename = match ? match[1].replace(/['"]/g, '') : `CutList_${fbSelectedId}.csv`;
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  } catch (err) {
    console.error('Cut list CSV export error:', err);
    showNotification('Failed to export cut list CSV', 'danger');
  }
}

// ==================== Fractional dimension entry ====================
// Each of these number inputs holds a plain decimal inch value that every
// other bit of JS on this page reads/writes via .value — fdAttach() hides
// the original input and drops a free-text input next to it that accepts
// either a decimal ("3.3125") or a fraction ("3 5/16", "5/16") and keeps
// the hidden input's decimal value in sync, so nothing else on the page
// needs to change. fdRefresh() re-syncs the text whenever code elsewhere
// sets the hidden input's .value directly (e.g. loading a saved configuration).
const FD_DIMENSION_IDS = ['fb-op-width', 'fb-op-height', 'fb-op-active-leaf', 'fb-op-inactive-leaf', 'fb-frame-height', 'fb-door-midloc1', 'fb-door-midloc2'];

function fdGcd(a, b) { return b === 0 ? a : fdGcd(b, a % b); }

// Accepts "3.3125", "3 5/16", "3-5/16", "5/16", "36" — anything else is NaN.
function fdParseInches(str) {
  str = String(str ?? '').trim();
  if (str === '') return NaN;

  let m = str.match(/^(-?\d+(?:\.\d+)?)[\s-]+(\d+)\/(\d+)$/);
  if (m) {
    const whole = parseFloat(m[1]);
    const frac = parseFloat(m[2]) / parseFloat(m[3]);
    return whole < 0 ? whole - frac : whole + frac;
  }

  m = str.match(/^(-?\d+)\/(\d+)$/);
  if (m) return parseFloat(m[1]) / parseFloat(m[2]);

  if (/^-?\d+(\.\d+)?$/.test(str)) return parseFloat(str);

  return NaN;
}

// Renders a decimal back out as "whole num/den" (nearest 1/32nd), e.g.
// 3.3125 -> "3 5/16", 0.5 -> "1/2", 36 -> "36".
function fdFormatInches(value) {
  if (value == null || isNaN(value)) return '';
  const negative = value < 0;
  const abs = Math.abs(value);
  const whole = Math.floor(abs);
  let n = Math.round((abs - whole) * 32);
  let wholeOut = whole;
  if (n === 32) { wholeOut += 1; n = 0; }
  const sign = negative ? '-' : '';
  if (n === 0) return `${sign}${wholeOut}`;
  const g = fdGcd(n, 32);
  const fracStr = `${n / g}/${32 / g}`;
  return wholeOut === 0 ? `${sign}${fracStr}` : `${sign}${wholeOut} ${fracStr}`;
}

function fdAttach(id) {
  const original = document.getElementById(id);
  if (!original || original.dataset.fdAttached) return;
  original.dataset.fdAttached = '1';
  original.style.display = 'none';

  const input = document.createElement('input');
  input.type = 'text';
  input.className = 'form-control';
  input.placeholder = 'e.g. 3 5/16 or 3.3125';
  input.autocomplete = 'off';
  original.parentNode.insertBefore(input, original.nextSibling);

  const sync = () => {
    const parsed = fdParseInches(input.value);
    original.value = isNaN(parsed) ? '' : parsed.toString();
    input.classList.toggle('is-invalid', input.value.trim() !== '' && isNaN(parsed));
  };
  input.addEventListener('input', sync);
  input.addEventListener('blur', () => {
    sync();
    if (original.value !== '') input.value = fdFormatInches(parseFloat(original.value));
  });

  fdRefresh(id);
}

function fdRefresh(id) {
  const original = document.getElementById(id);
  const input = original?.nextElementSibling;
  if (!original || !input || input.type !== 'text') return;
  const value = original.value === '' ? NaN : parseFloat(original.value);
  input.value = isNaN(value) ? '' : fdFormatInches(value);
  input.classList.remove('is-invalid');
}

document.addEventListener('DOMContentLoaded', () => {
  // window.sessionReady is defined by partials.auth-scripts, which is
  // included after this page's content in layouts/app — by the time
  // DOMContentLoaded fires the whole document (including that script)
  // has run, so it's safe to reference here unguarded.
  window.sessionReady.then(async () => {
    FD_DIMENSION_IDS.forEach(fdAttach);

    const params = new URLSearchParams(window.location.search);
    const deepLinkJobId = params.get('job');
    const deepLinkConfigId = params.get('config');

    await fbLoadJobFilterOptions();
    if (deepLinkJobId) document.getElementById('fb-list-job-filter').value = deepLinkJobId;
    await fbLoadList();

    if (deepLinkConfigId) await fbSelect(parseInt(deepLinkConfigId, 10));
  });
});
</script>
@endsection
