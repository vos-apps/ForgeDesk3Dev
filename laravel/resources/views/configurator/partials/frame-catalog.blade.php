                  <div class="mb-3">
                    <h3 class="mb-1">Frame Catalog</h3>
                    <p class="text-muted mb-0">Frame systems, series, extrusion profiles, and components used to auto-generate a frame BOM in the <a href="/config">Configurator</a>.</p>
                  </div>

                  <style>
                    /* A theme surface, not .table-light, which stays white in dark mode. */
                    .table .cfg-system-row > td { background-color: var(--tblr-bg-surface-secondary); }
                  </style>
                  <div class="card">
                    <div class="card-header">
                      <h3 class="card-title">Systems and series</h3>
                      <div class="card-actions d-flex gap-2">
                        <select class="form-select form-select-sm w-auto" id="cfg-system-filter-manufacturer" aria-label="Filter by manufacturer" onchange="cfgRenderCatalog()"><option value="">All manufacturers</option>@foreach (\App\Services\Configurator\BackerSelection::MANUFACTURERS as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select>
                        <button class="btn btn-sm btn-primary text-nowrap" onclick="cfgOpenSystemModal()" data-permission="configurator.catalog.manage"><i class="ti ti-plus me-1"></i>Add System</button>
                      </div>
                    </div>
                    <div class="table-responsive">
                      <table class="table table-vcenter card-table table-sm">
                        <thead><tr><th>System / series</th><th>Duty</th><th>Parts</th><th>Openings</th><th>Checks</th><th class="w-1"></th></tr></thead>
                        <tbody id="cfg-catalog-tbody"></tbody>
                      </table>
                    </div>
                  </div>
