@extends('layouts.app')

@section('title', 'Configurator Admin - ForgeDesk')

@section('content')
<div class="page-wrapper">
  <div class="page-header d-print-none">
    <div class="container-xl">
      <div class="row g-2 align-items-center">
        <div class="col">
          <div class="page-pretitle">Configurator</div>
          <h1 class="page-title">Configurator Admin</h1>
          <p class="text-muted">Catalog data used to auto-generate frame, door, and hardware BOMs in the <a href="/config">Frame Builder</a>.</p>
        </div>
      </div>
    </div>
  </div>

  <main class="page-body">
    <div class="container-xl">
      <div class="row">
        <div class="col-12">
          <div class="card">
            <div class="card-header">
              <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs" role="tablist">
                <li class="nav-item" role="presentation">
                  <a href="#tab-configurator-catalog" class="nav-link active" data-bs-toggle="tab" aria-selected="true" role="tab">
                    <i class="ti ti-door me-2"></i>Frame Catalog
                  </a>
                </li>
                <li class="nav-item" role="presentation">
                  <a href="#tab-door-catalog" class="nav-link" data-bs-toggle="tab" aria-selected="false" role="tab" tabindex="-1">
                    <i class="ti ti-door-enter me-2"></i>Door Catalog
                  </a>
                </li>
                <li class="nav-item" role="presentation">
                  <a href="#tab-hardware-library" class="nav-link" data-bs-toggle="tab" aria-selected="false" role="tab" tabindex="-1">
                    <i class="ti ti-tools me-2"></i>Hardware Library
                  </a>
                </li>
                <li class="nav-item" role="presentation">
                  <a href="#tab-configurator-rules" class="nav-link" data-bs-toggle="tab" aria-selected="false" role="tab" tabindex="-1">
                    <i class="ti ti-git-branch me-2"></i>Rules
                  </a>
                </li>
              </ul>
            </div>

            <div class="card-body">
              <div class="tab-content">

                <div class="tab-pane active show" id="tab-configurator-catalog" role="tabpanel">
@include('configurator.partials.frame-catalog')
                </div><!-- /tab-configurator-catalog -->

                <div class="tab-pane" id="tab-door-catalog" role="tabpanel">
                  <div class="mb-3">
                    <h3 class="mb-1">Door Catalog</h3>
                    <p class="text-muted mb-0">Door types, rails, lugs, glass specs, setting block kits, and tie rods used to auto-generate a door BOM in the <a href="/config">Configurator</a>.</p>
                  </div>

                  <div class="row row-cards">
                    <!-- Door Types -->
                    <div class="col-12">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Door Types <span class="text-muted ms-1">(stile height + hinge-type PN variants)</span></h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('doorType')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Series</th><th>Stile</th><th>Height</th><th>Std Top Rail</th><th>Std Bot Rail</th><th>Bevel PN</th><th>Rabbet PN</th><th>Center Pivot PN</th><th>Astragal PN</th><th>Inactive PN</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-doorType-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Rails -->
                    <div class="col-12">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Rails <span class="text-muted ms-1">(top / bottom / mid, per series)</span></h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('rail')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Type</th><th>Label</th><th>Value</th><th>Std PN</th><th>Thermal PN</th><th>Heavy Duty PN</th><th>Stacked PNs</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-rail-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Rail Lugs -->
                    <div class="col-12 col-lg-6">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Rail Lugs</h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('railLug')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Rail PN</th><th>Lug PN</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-railLug-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Mid Lugs -->
                    <div class="col-12 col-lg-6">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Mid / Stacked Rail Lugs</h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('midLug')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Rail PN</th><th>Lug PN</th><th>Fastener #1</th><th>Fastener #2</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-midLug-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Glass Specs -->
                    <div class="col-12 col-lg-7">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Glass Specs</h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('glassSpec')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Thickness</th><th>Stop PN</th><th>Gasket PN</th><th>Gasket #2 PN</th><th>Qty Factor</th><th>Stop Height</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-glassSpec-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Setting Block Kits -->
                    <div class="col-12 col-lg-5">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Setting Block Kits</h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('sbk')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Series</th><th>Glass</th><th>Kit 1</th><th>Kit 2</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-sbk-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Tie Rods -->
                    <div class="col-12">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Tie Rods <span class="text-muted ms-1">(by door-width range)</span></h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('tieRod')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Series</th><th>PN</th><th>Min Len</th><th>Max Len</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-tieRod-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>

                    <!-- Hinge Spacing Standards -->
                    <div class="col-12">
                      <div class="card">
                        <div class="card-header">
                          <h3 class="card-title">Hinge Spacing Standards <span class="text-muted ms-1">(butt hinges)</span></h3>
                          <div class="card-actions">
                            <button class="btn btn-sm btn-primary" onclick="dcOpenModal('hingeSpacingStandard')" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add</button>
                          </div>
                        </div>
                        <div class="table-responsive">
                          <table class="table table-vcenter card-table">
                            <thead><tr><th>Name</th><th>From Door Top</th><th>From Door Bottom / Floor</th><th class="w-1"></th></tr></thead>
                            <tbody id="dc-hingeSpacingStandard-tbody"></tbody>
                          </table>
                        </div>
                      </div>
                    </div>
                  </div>
                </div><!-- /tab-door-catalog -->

                <div class="tab-pane" id="tab-hardware-library" role="tabpanel">
                  @include('configurator.partials.hwlib-admin')
                </div><!-- /tab-hardware-library -->

                <div class="tab-pane" id="tab-configurator-rules" role="tabpanel">
                  @include('configurator.partials.rules-admin')
                </div><!-- /tab-configurator-rules -->

              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>

@include('configurator.partials.frame-catalog-modals')

<!-- Door Catalog: Door Type Modal -->
<div class="modal modal-blur fade" id="dc-doorType-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="dc-doorType-form">
        <div class="modal-header"><h5 class="modal-title">Door Type</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-doorType-id">
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Series</label>
              <select class="form-select" id="dc-doorType-series" required>
                <option value="STANDARD">Standard</option><option value="THERMAL">Thermal</option><option value="MONUMENTAL">Heavy Duty</option>
              </select>
            </div>
            <div class="col-md-4 mb-3"><label class="form-label">Stile Name</label><input type="text" class="form-control" id="dc-doorType-stileName" placeholder="e.g. NARROW STILE" required></div>
            <div class="col-md-4 mb-3"><label class="form-label">Stile Height (in)</label><input type="number" step="0.0001" class="form-control" id="dc-doorType-stileHeight" required></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Standard Top Rail</label><select class="form-select" id="dc-doorType-stdTopRail"></select></div>
            <div class="col-md-6 mb-3"><label class="form-label">Standard Bottom Rail</label><select class="form-select" id="dc-doorType-stdBotRail"></select></div>
            <div class="col-md-4 mb-3"><label class="form-label">Bevel PN</label><input type="text" class="form-control" id="dc-doorType-bevPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Rabbet PN <span class="text-muted">(continuous hinge)</span></label><input type="text" class="form-control" id="dc-doorType-rabPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Center Pivot PN</label><input type="text" class="form-control" id="dc-doorType-cpPn"></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Astragal Stile PN</label><input type="text" class="form-control" id="dc-doorType-astPn"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Inactive Meeting Stile PN</label><input type="text" class="form-control" id="dc-doorType-inactPn"></div>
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

<!-- Door Catalog: Rail Modal -->
<div class="modal modal-blur fade" id="dc-rail-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="dc-rail-form">
        <div class="modal-header"><h5 class="modal-title">Rail</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-rail-id">
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Rail Type</label>
              <select class="form-select" id="dc-rail-railType" required>
                <option value="top">Top</option><option value="bot">Bottom</option><option value="mid">Mid</option>
              </select>
            </div>
            <div class="col-md-4 mb-3"><label class="form-label">Label</label><input type="text" class="form-control" id="dc-rail-label" placeholder='e.g. 2 1/8"' required></div>
            <div class="col-md-4 mb-3"><label class="form-label">Value (in)</label><input type="number" step="0.00001" class="form-control" id="dc-rail-valueIn" required></div>
          </div>
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Standard PN</label><input type="text" class="form-control" id="dc-rail-stdPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Thermal PN</label><input type="text" class="form-control" id="dc-rail-thermalPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Heavy Duty PN</label><input type="text" class="form-control" id="dc-rail-monPn"></div>
          </div>
          <div class="form-text mb-2">Stacked variants (bottom rails only — label should include "stacked", e.g. 12" (stacked))</div>
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Stacked Standard PN</label><input type="text" class="form-control" id="dc-rail-stackedStdPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Stacked Thermal PN</label><input type="text" class="form-control" id="dc-rail-stackedThermalPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Stacked Heavy Duty PN</label><input type="text" class="form-control" id="dc-rail-stackedMonPn"></div>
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

<!-- Door Catalog: Rail Lug Modal -->
<div class="modal modal-blur fade" id="dc-railLug-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="dc-railLug-form">
        <div class="modal-header"><h5 class="modal-title">Rail Lug</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-railLug-id">
          <div class="mb-3"><label class="form-label">Rail PN</label><input type="text" class="form-control" id="dc-railLug-railPn" required></div>
          <div class="mb-3"><label class="form-label">Lug PN</label><input type="text" class="form-control" id="dc-railLug-lugPn" required></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Door Catalog: Mid Lug Modal -->
<div class="modal modal-blur fade" id="dc-midLug-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="dc-midLug-form">
        <div class="modal-header"><h5 class="modal-title">Mid / Stacked Rail Lug</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-midLug-id">
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Rail PN</label><input type="text" class="form-control" id="dc-midLug-railPn" required></div>
            <div class="col-md-6 mb-3"><label class="form-label">Lug PN</label><input type="text" class="form-control" id="dc-midLug-lugPn" required></div>
          </div>
          <div class="row">
            <div class="col-md-3 mb-3"><label class="form-label">Fastener #1 PN</label><input type="text" class="form-control" id="dc-midLug-f1Pn"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Fastener #1 Qty</label><input type="number" step="0.01" class="form-control" id="dc-midLug-f1Qty" value="0"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Fastener #2 PN</label><input type="text" class="form-control" id="dc-midLug-f2Pn"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Fastener #2 Qty</label><input type="number" step="0.01" class="form-control" id="dc-midLug-f2Qty" value="0"></div>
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

<!-- Door Catalog: Glass Spec Modal -->
<div class="modal modal-blur fade" id="dc-glassSpec-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="dc-glassSpec-form">
        <div class="modal-header"><h5 class="modal-title">Glass Spec</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-glassSpec-id">
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Thickness</label><input type="text" class="form-control" id="dc-glassSpec-thickness" placeholder='e.g. 1/4"' required></div>
            <div class="col-md-4 mb-3"><label class="form-label">Qty Factor</label><input type="number" step="0.01" class="form-control" id="dc-glassSpec-qtyFactor"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Stop Height (in)</label><input type="number" step="0.01" class="form-control" id="dc-glassSpec-stopHeight"></div>
          </div>
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Stop PN</label><input type="text" class="form-control" id="dc-glassSpec-stopPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Gasket PN</label><input type="text" class="form-control" id="dc-glassSpec-gasketPn"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Gasket #2 PN</label><input type="text" class="form-control" id="dc-glassSpec-gasket2Pn"></div>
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

<!-- Door Catalog: Setting Block Kit Modal -->
<div class="modal modal-blur fade" id="dc-sbk-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="dc-sbk-form">
        <div class="modal-header"><h5 class="modal-title">Setting Block Kit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-sbk-id">
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Series</label>
              <select class="form-select" id="dc-sbk-series" required>
                <option value="STANDARD">Standard</option><option value="THERMAL">Thermal</option><option value="MONUMENTAL">Heavy Duty</option>
              </select>
            </div>
            <div class="col-md-6 mb-3"><label class="form-label">Glass Thickness</label><input type="text" class="form-control" id="dc-sbk-glassThickness" placeholder='e.g. 1/4"' required></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Kit 1 PN</label><input type="text" class="form-control" id="dc-sbk-kit1Pn"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Kit 2 PN <span class="text-muted">(used when there's a midrail)</span></label><input type="text" class="form-control" id="dc-sbk-kit2Pn"></div>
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

<!-- Door Catalog: Tie Rod Modal -->
<div class="modal modal-blur fade" id="dc-tieRod-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="dc-tieRod-form">
        <div class="modal-header"><h5 class="modal-title">Tie Rod</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-tieRod-id">
          <div class="mb-3"><label class="form-label">Series <span class="text-muted">(stile-width label, e.g. "NARROW STILE" or "THERMAL NARROW STILE")</span></label><input type="text" class="form-control" id="dc-tieRod-series" required></div>
          <div class="mb-3"><label class="form-label">PN</label><input type="text" class="form-control" id="dc-tieRod-pn" required></div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Min Length (exclusive)</label><input type="number" step="0.0001" class="form-control" id="dc-tieRod-minLen"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Max Length (inclusive)</label><input type="number" step="0.0001" class="form-control" id="dc-tieRod-maxLen"></div>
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

<!-- Door Catalog: Hinge Spacing Standard Modal -->
<div class="modal modal-blur fade" id="dc-hingeSpacingStandard-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="dc-hingeSpacingStandard-form">
        <div class="modal-header"><h5 class="modal-title">Hinge Spacing Standard</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="dc-hingeSpacingStandard-id">
          <div class="mb-3"><label class="form-label">Name</label><input type="text" class="form-control" id="dc-hingeSpacingStandard-name" required></div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Distance from Door Top</label><input type="number" step="0.0001" class="form-control" id="dc-hingeSpacingStandard-topDistance" required></div>
            <div class="col-md-6 mb-3"><label class="form-label">Top Reference Point</label><input type="text" class="form-control" id="dc-hingeSpacingStandard-topLabel" placeholder="e.g. top of prep, center of prep" required></div>
          </div>
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Distance from Bottom Reference</label><input type="number" step="0.0001" class="form-control" id="dc-hingeSpacingStandard-bottomDistance" required></div>
            <div class="col-md-4 mb-3">
              <label class="form-label">Bottom Reference</label>
              <select class="form-select" id="dc-hingeSpacingStandard-bottomReference" required>
                <option value="door_bottom">Bottom of Door</option>
                <option value="floor">Finished Floor</option>
              </select>
            </div>
            <div class="col-md-4 mb-3"><label class="form-label">Bottom Reference Point</label><input type="text" class="form-control" id="dc-hingeSpacingStandard-bottomLabel" placeholder="e.g. bottom of prep, center of prep" required></div>
          </div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" id="dc-hingeSpacingStandard-notes" rows="2"></textarea></div>
          <div class="text-muted small">Additional hinges beyond the top/bottom pair are spaced evenly between them.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

@include('configurator.partials.hwlib-admin-modals')

<script>
  function esc(s) {
    const d = document.createElement('div');
    d.textContent = s ?? '';
    return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

@include('configurator.partials.frame-catalog-script')

  // ==================== Configurator: Door Catalog ====================
  // Flat lookup tables (not a hierarchy) — one generic CRUD driver per entity type.
  let dcData = { door_types: [], rails: [], rail_lugs: [], mid_lugs: [], glass_specs: [], setting_block_kits: [], tie_rods: [], hinge_spacing_standards: [] };

  // field: [domSuffix, jsonKey, 'text'|'number']
  const DC_ENTITIES = {
    doorType: {
      api: 'door-types', dataKey: 'door_type', listKey: 'door_types',
      fields: [['series', 'series', 'text'], ['stileName', 'stile_name', 'text'], ['stileHeight', 'stile_height', 'number'], ['stdTopRail', 'std_top_rail_label', 'text'], ['stdBotRail', 'std_bot_rail_label', 'text'],
               ['bevPn', 'bev_pn', 'text'], ['rabPn', 'rab_pn', 'text'], ['cpPn', 'cp_pn', 'text'], ['astPn', 'ast_pn', 'text'], ['inactPn', 'inact_pn', 'text']],
    },
    rail: {
      api: 'rails', dataKey: 'rail', listKey: 'rails',
      fields: [['railType', 'rail_type', 'text'], ['label', 'label', 'text'], ['valueIn', 'value_in', 'number'],
               ['stdPn', 'std_pn', 'text'], ['thermalPn', 'thermal_pn', 'text'], ['monPn', 'mon_pn', 'text'],
               ['stackedStdPn', 'stacked_std_pn', 'text'], ['stackedThermalPn', 'stacked_thermal_pn', 'text'], ['stackedMonPn', 'stacked_mon_pn', 'text']],
    },
    railLug: {
      api: 'rail-lugs', dataKey: 'rail_lug', listKey: 'rail_lugs',
      fields: [['railPn', 'rail_pn', 'text'], ['lugPn', 'lug_pn', 'text']],
    },
    midLug: {
      api: 'mid-lugs', dataKey: 'mid_lug', listKey: 'mid_lugs',
      fields: [['railPn', 'rail_pn', 'text'], ['lugPn', 'lug_pn', 'text'], ['f1Pn', 'f1_pn', 'text'], ['f1Qty', 'f1_qty', 'number'], ['f2Pn', 'f2_pn', 'text'], ['f2Qty', 'f2_qty', 'number']],
    },
    glassSpec: {
      api: 'glass-specs', dataKey: 'glass_spec', listKey: 'glass_specs',
      fields: [['thickness', 'thickness', 'text'], ['stopPn', 'stop_pn', 'text'], ['gasketPn', 'gasket_pn', 'text'], ['gasket2Pn', 'gasket2_pn', 'text'], ['qtyFactor', 'gasket_qty_factor', 'number'], ['stopHeight', 'stop_height', 'number']],
    },
    sbk: {
      api: 'setting-block-kits', dataKey: 'setting_block_kit', listKey: 'setting_block_kits',
      fields: [['series', 'series', 'text'], ['glassThickness', 'glass_thickness', 'text'], ['kit1Pn', 'kit1_pn', 'text'], ['kit2Pn', 'kit2_pn', 'text']],
    },
    tieRod: {
      api: 'tie-rods', dataKey: 'tie_rod', listKey: 'tie_rods',
      fields: [['series', 'series', 'text'], ['pn', 'pn', 'text'], ['minLen', 'min_len', 'number'], ['maxLen', 'max_len', 'number']],
    },
    hingeSpacingStandard: {
      api: 'hinge-spacing-standards', dataKey: 'hinge_spacing_standard', listKey: 'hinge_spacing_standards',
      fields: [['name', 'name', 'text'], ['topDistance', 'top_distance', 'number'], ['topLabel', 'top_label', 'text'],
               ['bottomDistance', 'bottom_distance', 'number'], ['bottomReference', 'bottom_reference', 'text'], ['bottomLabel', 'bottom_label', 'text'],
               ['notes', 'notes', 'text']],
    },
  };

  async function dcLoadAll() {
    const data = await authenticatedFetch('/config/door-catalog');
    dcData = data;
    Object.keys(DC_ENTITIES).forEach(dcRenderTable);
  }

  function dcFind(type, id) {
    const list = dcData[DC_ENTITIES[type].listKey] || [];
    return list.find(r => r.id == id) || null;
  }

  function dcRenderTable(type) {
    const list = dcData[DC_ENTITIES[type].listKey] || [];
    const tbody = document.getElementById(`dc-${type}-tbody`);
    if (!tbody) return;
    const renderers = {
      doorType: r => `<td>${esc(r.series)}</td><td>${esc(r.stile_name)}</td><td>${r.stile_height}</td><td>${esc(r.std_top_rail_label||'')}</td><td>${esc(r.std_bot_rail_label||'')}</td><td>${esc(r.bev_pn||'')}</td><td>${esc(r.rab_pn||'')}</td><td>${esc(r.cp_pn||'')}</td><td>${esc(r.ast_pn||'')}</td><td>${esc(r.inact_pn||'')}</td>`,
      rail: r => `<td><span class="badge bg-blue-lt">${esc(r.rail_type)}</span></td><td>${esc(r.label)}</td><td>${r.value_in}"</td><td>${esc(r.std_pn||'')}</td><td>${esc(r.thermal_pn||'')}</td><td>${esc(r.mon_pn||'')}</td><td class="small text-muted">${[r.stacked_std_pn,r.stacked_thermal_pn,r.stacked_mon_pn].filter(Boolean).join(', ')}</td>`,
      railLug: r => `<td>${esc(r.rail_pn)}</td><td>${esc(r.lug_pn)}</td>`,
      midLug: r => `<td>${esc(r.rail_pn)}</td><td>${esc(r.lug_pn)}</td><td>${esc(r.f1_pn||'')} ${r.f1_pn?`(${r.f1_qty})`:''}</td><td>${esc(r.f2_pn||'')} ${r.f2_pn?`(${r.f2_qty})`:''}</td>`,
      glassSpec: r => `<td>${esc(r.thickness)}</td><td>${esc(r.stop_pn||'')}</td><td>${esc(r.gasket_pn||'')}</td><td>${esc(r.gasket2_pn||'')}</td><td>${r.gasket_qty_factor ?? ''}</td><td>${r.stop_height ?? ''}</td>`,
      sbk: r => `<td>${esc(r.series)}</td><td>${esc(r.glass_thickness)}</td><td>${esc(r.kit1_pn||'')}</td><td>${esc(r.kit2_pn||'')}</td>`,
      tieRod: r => `<td>${esc(r.series||'')}</td><td>${esc(r.pn)}</td><td>${r.min_len ?? ''}</td><td>${r.max_len ?? ''}</td>`,
      hingeSpacingStandard: r => `<td>${esc(r.name)}</td><td>${r.top_distance}" to ${esc(r.top_label)}</td><td>${r.bottom_distance}" to ${esc(r.bottom_label)} from ${r.bottom_reference === 'floor' ? 'finished floor' : 'bottom of door'}</td>`,
    };
    tbody.innerHTML = list.map(r => `
      <tr>
        ${renderers[type](r)}
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-icon" onclick="dcOpenModal('${type}', ${r.id})" data-permission="configurator.catalog.manage"><i class="ti ti-pencil"></i></button>
          <button type="button" class="btn btn-sm btn-icon text-danger" onclick="dcDelete('${type}', ${r.id})" data-permission="configurator.catalog.manage"><i class="ti ti-trash"></i></button>
        </td>
      </tr>`).join('') || `<tr><td colspan="9" class="text-muted">None yet.</td></tr>`;
    applyActionPermissions();
  }

  function dcOpenModal(type, id) {
    const entity = DC_ENTITIES[type];
    const row = id ? dcFind(type, id) : null;
    if (type === 'doorType') {
      const railOpts = (t) => '<option value="">— none —</option>' + dcData.rails.filter(r => r.rail_type === t)
        .map(r => `<option value="${esc(r.label)}">${esc(r.label)}</option>`).join('');
      document.getElementById('dc-doorType-stdTopRail').innerHTML = railOpts('top');
      document.getElementById('dc-doorType-stdBotRail').innerHTML = railOpts('bot');
    }
    document.getElementById(`dc-${type}-id`).value = id || '';
    entity.fields.forEach(([dom, key, kind]) => {
      const el = document.getElementById(`dc-${type}-${dom}`);
      if (!el) return;
      el.value = row ? (row[key] ?? '') : (kind === 'number' ? (dom.endsWith('Qty') ? 0 : '') : (el.tagName === 'SELECT' ? el.value : ''));
    });
    showModal(document.getElementById(`dc-${type}-modal`));
  }

  async function dcDelete(type, id) {
    if (!confirm('Delete this entry?')) return;
    try {
      await authenticatedFetch(`/config/${DC_ENTITIES[type].api}/${id}`, { method: 'DELETE' });
      await dcLoadAll();
    } catch (err) { showNotification(err.message, 'danger'); }
  }

  Object.keys(DC_ENTITIES).forEach(type => {
    const form = document.getElementById(`dc-${type}-form`);
    if (!form) return;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const entity = DC_ENTITIES[type];
      const id = document.getElementById(`dc-${type}-id`).value;
      const payload = {};
      entity.fields.forEach(([dom, key, kind]) => {
        const el = document.getElementById(`dc-${type}-${dom}`);
        if (!el) return;
        const raw = el.value;
        payload[key] = kind === 'number' ? (raw === '' ? null : parseFloat(raw)) : (raw || null);
      });
      try {
        await authenticatedFetch(id ? `/config/${entity.api}/${id}` : `/config/${entity.api}`, {
          method: id ? 'PUT' : 'POST', body: JSON.stringify(payload),
        });
        hideModal(document.getElementById(`dc-${type}-modal`));
        await dcLoadAll();
      } catch (err) { showNotification(err.message, 'danger'); }
    });
  });

@include('configurator.partials.hwlib-admin-script')

  // Door Catalog PN fields (dc-*-...Pn) autocomplete/validate against
  // Product.part_number — never sku, since a PN here (e.g. "E4544")
  // identifies a part, not one finish's SKU row. Non-blocking: catalog rows
  // are allowed to reference a PN that isn't in inventory yet, same as
  // DoorBomGenerator's own warn-don't-fail resolution at BOM time.
  const PN_MODAL_IDS = [
    'dc-doorType-modal', 'dc-rail-modal', 'dc-railLug-modal', 'dc-midLug-modal',
    'dc-glassSpec-modal', 'dc-sbk-modal', 'dc-tieRod-modal',
  ];

  function initPartNumberHints() {
    PN_MODAL_IDS.forEach(modalId => {
      const modal = document.getElementById(modalId);
      if (!modal) return;

      modal.querySelectorAll('input[id^="dc-"][id$="Pn"]').forEach(input => {
        if (input.dataset.pnHintWired) return;
        input.dataset.pnHintWired = '1';

        const hint = document.createElement('div');
        hint.className = 'form-text pn-match-hint';
        input.insertAdjacentElement('afterend', hint);

        let timer = null;
        input.addEventListener('input', () => {
          clearTimeout(timer);
          timer = setTimeout(() => checkPartNumberHint(input, hint), 350);
        });
      });

      modal.addEventListener('shown.bs.modal', () => {
        modal.querySelectorAll('input[id^="dc-"][id$="Pn"]').forEach(input => {
          const hint = input.nextElementSibling;
          if (hint && hint.classList.contains('pn-match-hint')) checkPartNumberHint(input, hint);
        });
      });
    });
  }

  async function checkPartNumberHint(input, hint) {
    const value = input.value.trim();
    if (!value) { hint.textContent = ''; hint.className = 'form-text pn-match-hint'; return; }
    try {
      const data = await authenticatedFetch(`/config/products/search-by-part-number?q=${encodeURIComponent(value)}`);
      const matches = data.data || [];
      const exact = matches.find(p => (p.part_number || '').toLowerCase() === value.toLowerCase());
      if (exact) {
        hint.textContent = `Matches inventory part ${exact.part_number}${exact.description ? ' — '+exact.description : ''}`;
        hint.className = 'form-text pn-match-hint text-success';
      } else if (matches.length) {
        hint.textContent = `No exact match. Close matches: ${matches.slice(0, 3).map(p => p.part_number).join(', ')}`;
        hint.className = 'form-text pn-match-hint text-warning';
      } else {
        hint.textContent = 'No matching part number in inventory yet.';
        hint.className = 'form-text pn-match-hint text-warning';
      }
    } catch (err) { /* non-blocking — leave hint as-is */ }
  }

  document.addEventListener('DOMContentLoaded', () => {
    window.sessionReady.then(() => {
      cfgLoadTree();
      dcLoadAll();
      hwlibAdminInit();
      initPartNumberHints();
    });
  });
</script>
@include('configurator.partials.rules-admin-modal')
@endsection
