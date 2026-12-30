<!-- Hardware Library: Category Modal -->
<div class="modal modal-blur fade" id="hwlib-cat-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="hwlib-cat-form">
        <div class="modal-header"><h5 class="modal-title">Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-cat-id">
          <div class="row">
            <div class="col-md-8 mb-3"><label class="form-label">Name</label><input type="text" class="form-control" id="hwlib-cat-name" required></div>
            <div class="col-md-4 mb-3"><label class="form-label">Sort Order</label><input type="number" class="form-control" id="hwlib-cat-sort" value="0"></div>
          </div>
          <div class="mb-3"><label class="form-label">Description</label><textarea class="form-control" id="hwlib-cat-description" rows="2"></textarea></div>
          <label class="form-label">Variables</label>
          <div class="form-text mb-2">Variables assigned here are the ones shown when editing an item in this category.</div>
          <div id="hwlib-cat-variables" class="border rounded p-2" style="max-height:320px; overflow-y:auto;"></div>

          <label class="form-label mt-3">Subcategories <span class="text-muted">(optional — items shown in hardware lists as "Category - Subcategory")</span></label>
          <div id="hwlib-cat-subcats" class="mb-2"></div>
          <div id="hwlib-cat-subcat-add-wrap" class="input-group input-group-sm" style="max-width:320px">
            <input type="text" class="form-control" id="hwlib-cat-subcat-new" placeholder="New subcategory name">
            <button type="button" class="btn btn-outline-primary" onclick="hwSubcatAdd()">Add</button>
          </div>
          <div class="form-text" id="hwlib-cat-subcat-hint" style="display:none">Save the category first to add subcategories.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Hardware Library: Variable Modal -->
<div class="modal modal-blur fade" id="hwlib-var-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="hwlib-var-form">
        <div class="modal-header"><h5 class="modal-title">Variable</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-var-id">
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Code</label><input type="text" class="form-control text-uppercase" id="hwlib-var-code" placeholder="e.g. CYL_MORTISE" required></div>
            <div class="col-md-4 mb-3"><label class="form-label">Label</label><input type="text" class="form-control" id="hwlib-var-label" required></div>
            <div class="col-md-4 mb-3"><label class="form-label">Group</label><input type="text" class="form-control" id="hwlib-var-group" list="hwlib-var-group-list" required>
              <datalist id="hwlib-var-group-list" data-sort></datalist>
            </div>
          </div>
          <div class="row">
            <div class="col-md-3 mb-3"><label class="form-label">Type</label>
              <select class="form-select" id="hwlib-var-type" onchange="hwVarToggleOptions()">
                <option value="number">Number</option>
                <option value="text">Text</option>
                <option value="boolean">Boolean</option>
                <option value="select">Select</option>
                <option value="degree_matrix">Degree Matrix</option>
              </select>
            </div>
            <div class="col-md-3 mb-3"><label class="form-label">Unit</label><input type="text" class="form-control" id="hwlib-var-unit"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Side</label>
              <select class="form-select" id="hwlib-var-side">
                <option value="">—</option>
                <option value="door">Door</option>
                <option value="frame">Frame</option>
                <option value="both">Both</option>
              </select>
            </div>
            <div class="col-md-3 mb-3"><label class="form-label">Sort Order</label><input type="number" class="form-control" id="hwlib-var-sort" value="0"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Push / pull <span class="text-muted">(only asked for hardware on that side)</span></label>
              <select class="form-select" id="hwlib-var-pushpull">
                <option value="">Both — always asked</option>
                <option value="push">Push side only</option>
                <option value="pull">Pull side only</option>
              </select>
            </div>
          </div>
          <div class="mb-3" id="hwlib-var-options-wrap" style="display:none">
            <label class="form-label">Options <span class="text-muted">(comma-separated, for Select type)</span></label>
            <input type="text" class="form-control" id="hwlib-var-options" placeholder="e.g. Left, Right, Both">
          </div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Default Value</label><input type="text" class="form-control" id="hwlib-var-default"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Overrides Variable</label>
              <select class="form-select" id="hwlib-var-overrides" data-sort><option value="">— none —</option></select>
            </div>
          </div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" id="hwlib-var-notes" rows="2"></textarea></div>
          <div class="mb-3" id="hwlib-var-formula-wrap" style="display:none">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <label class="form-label mb-0">Formula</label>
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick="hwVarAddBranch()"><i class="ti ti-plus"></i> Condition</button>
            </div>
            <div id="hwlib-var-branches"></div>
            <div class="form-text">Value = sum of signed terms. A term is another variable (optionally × a multiplier, e.g. × 0.5 for half) or a fixed number. Add a condition to pick different terms depending on another variable being true or on the hardware on the opening; the first matching condition wins, and a branch with no condition is the fallback. If nothing matches, the variable has no calculated value.</div>
          </div>
          <div class="row">
            <div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-var-calculated" onchange="hwVarToggleFormula()"><span class="form-check-label">Calculated</span></label></div>
            <div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-var-showreport"><span class="form-check-label">Show in report</span></label></div>
            <div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-var-inspection"><span class="form-check-label">Inspection field</span></label></div>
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

<!-- Hardware Library: Function Modal -->
<div class="modal modal-blur fade" id="hwlib-func-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="hwlib-func-form">
        <div class="modal-header"><h5 class="modal-title">Function</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-func-id">
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Code</label><input type="text" class="form-control text-uppercase" id="hwlib-func-code" placeholder="e.g. EO" required></div>
            <div class="col-md-6 mb-3"><label class="form-label">Label</label><input type="text" class="form-control" id="hwlib-func-label" placeholder="e.g. Exit Only" required></div>
          </div>
          <div class="mb-3"><label class="form-label">Group <span class="text-muted">(optional — functions sharing a group are mutually exclusive when selected, e.g. EO/NL/DT)</span></label>
            <input type="text" class="form-control" id="hwlib-func-group" list="hwlib-func-group-list" placeholder="e.g. Function">
            <datalist id="hwlib-func-group-list" data-sort></datalist>
          </div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" id="hwlib-func-notes" rows="2"></textarea></div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Sort Order</label><input type="number" class="form-control" id="hwlib-func-sort" value="0"></div>
            <div class="col-md-6 mb-3 d-flex align-items-end">
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-func-active" checked><span class="form-check-label">Active</span></label>
            </div>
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

<!-- Hardware Library: Item Modal -->
<div class="modal modal-blur fade" id="hwlib-item-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content">
      <form id="hwlib-item-form">
        <div class="modal-header"><h5 class="modal-title">Item</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-item-id">
          <div class="row">
            <div class="col-md-3 mb-3"><label class="form-label">Category</label>
              <select class="form-select" id="hwlib-item-category" onchange="hwItemOnCategoryChange()" required data-sort></select>
            </div>
            <div class="col-md-3 mb-3" id="hwlib-item-subcategory-wrap">
              <label class="form-label">Subcategory</label>
              <select class="form-select" id="hwlib-item-subcategory" onchange="hwItemOnSubcategoryChange(this)"><option value="">— none —</option></select>
            </div>
            <div class="col-md-3 mb-3"><label class="form-label">Name</label><input type="text" class="form-control" id="hwlib-item-name" required></div>
            <div class="col-md-3 mb-3"><label class="form-label">PN</label><input type="text" class="form-control" id="hwlib-item-pn"></div>
          </div>
          <div class="row">
            <div class="col-md-4 mb-3"><label class="form-label">Manufacturer</label><select class="form-select" id="hwlib-item-manufacturer"></select></div>
            <div class="col-md-4 mb-3"><label class="form-label">Model Number</label><input type="text" class="form-control" id="hwlib-item-model"></div>
            <div class="col-md-4 mb-3"><label class="form-label">Notes</label><input type="text" class="form-control" id="hwlib-item-notes"></div>
          </div>
          <div class="row">
            <div class="col-md-3 mb-3"><label class="form-label">Min Width</label><input type="number" step="0.0001" class="form-control" id="hwlib-item-minwidth"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Max Width</label><input type="number" step="0.0001" class="form-control" id="hwlib-item-maxwidth"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Min Height</label><input type="number" step="0.0001" class="form-control" id="hwlib-item-minheight"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Max Height</label><input type="number" step="0.0001" class="form-control" id="hwlib-item-maxheight"></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Default Strike Item</label>
              <select class="form-select" id="hwlib-item-strike"><option value="">— none —</option></select>
            </div>
            <div class="col-md-6 mb-3"><label class="form-label">Default Cover Item</label>
              <select class="form-select" id="hwlib-item-cover"><option value="">— none —</option></select>
            </div>
          </div>
          <div class="mb-3" id="hwlib-item-striketypes-wrap" style="display:none">
            <div class="form-label">Fits panic type <span class="text-muted">(which panics offer this strike; none ticked = not set)</span></div>
            @foreach (\App\Models\ConfiguratorHwlibItem::STRIKE_TYPES as $type)
              <label class="form-check form-check-inline"><input class="form-check-input hwlib-item-striketype" type="checkbox" value="{{ $type }}"><span class="form-check-label">{{ $type }}</span></label>
            @endforeach
          </div>
          <div class="row" id="hwlib-item-pushpull-wrap" style="display:none">
            <div class="col-md-6 mb-3"><label class="form-label">Push or pull? <span class="text-muted">(limits the prep values asked for)</span></label>
              <select class="form-select" id="hwlib-item-pushpull" onchange="hwItemRenderValueInputs()">
                <option value="">Not set — ask for both sides</option>
                <option value="push">Push side</option>
                <option value="pull">Pull side</option>
              </select>
            </div>
          </div>
          <div class="row mb-3">
            <div class="col-12">
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-item-active" checked><span class="form-check-label">Active</span></label>
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-item-vosstandard"><span class="form-check-label">VOS Standard</span></label>
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-item-fieldinstall"><span class="form-check-label">Field Install</span></label>
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-item-byothers"><span class="form-check-label">By Others <span class="text-muted">(listed, not reserved; backers still are)</span></span></label>
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-item-handed"><span class="form-check-label">Handed</span></label>
              <label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-item-needsreview"><span class="form-check-label">Needs Review <span class="text-muted">(quick-added, not yet verified)</span></span></label>
            </div>
          </div>

          <hr>
          <label class="form-label">Prep Values <span class="text-muted">(fields from the item's category)</span></label>
          <div id="hwlib-item-values" class="row g-2 mb-3"></div>

          <hr>
          <label class="form-label">Functions <span class="text-muted">(options/modes this item can be built with, e.g. EO/NL/DT, QEL, CD)</span></label>
          <div id="hwlib-item-functions" class="border rounded p-2 mb-3" style="max-height:220px; overflow-y:auto;"></div>

          <hr>
          <label class="form-label">Documents <span class="text-muted">(templates, instructions, parts manuals, spec sheets — uploaded immediately, no need to press Save)</span></label>
          <div id="hwlib-item-docs-new" class="text-muted small" style="display:none">Save the item first, then reopen it to attach documents.</div>
          <div id="hwlib-item-docs-wrap">
            <div id="hwlib-item-docs" class="mb-2"></div>
            <div class="row g-2 align-items-center">
              <div class="col-md-3">
                <select class="form-select form-select-sm" id="hwlib-doc-type">
                  <option value="template">Template</option>
                  <option value="instructions">Instructions</option>
                  <option value="parts_manual">Parts manual</option>
                  <option value="spec_sheet">Spec sheet</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div class="col-md-3"><input type="text" class="form-control form-control-sm" id="hwlib-doc-title" placeholder="Title (defaults to file name)"></div>
              <div class="col-md-4"><input type="file" class="form-control form-control-sm" id="hwlib-doc-file"></div>
              <div class="col-md-2"><button type="button" class="btn btn-sm btn-outline-primary w-100" id="hwlib-doc-upload" onclick="hwItemUploadDoc()"><i class="ti ti-upload"></i> Upload</button></div>
            </div>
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

<!-- Hardware Library: Backer Modal -->
<div class="modal modal-blur fade" id="hwlib-backer-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form id="hwlib-backer-form">
        <div class="modal-header"><h5 class="modal-title">Backer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-backer-id">
          <div class="row">
            <div class="col-md-3 mb-3"><label class="form-label">PN</label><input type="text" class="form-control" id="hwlib-backer-pn" required></div>
            <div class="col-md-2 mb-3"><label class="form-label">Manufacturer</label><select class="form-select" id="hwlib-backer-manufacturer">@foreach (\App\Services\Configurator\BackerSelection::MANUFACTURERS as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select></div>
            <div class="col-md-4 mb-3"><label class="form-label">Description</label><input type="text" class="form-control" id="hwlib-backer-description"></div>
            <div class="col-md-3 mb-3"><label class="form-label">Length / height (in)</label><input type="number" step="any" min="0" class="form-control" id="hwlib-backer-length" title="Used by configurator rules, e.g. P2451.length"></div>
          </div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" id="hwlib-backer-notes" rows="2"></textarea></div>
          <div class="mb-3"><label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-backer-active" checked><span class="form-check-label">Active</span></label></div>

          <div id="hwlib-backer-fasteners-wrap">
          <hr>
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="form-label mb-0">Fasteners</label>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="hwBackerAddFastenerRow()"><i class="ti ti-plus"></i> Fastener</button>
          </div>
          <div id="hwlib-backer-fasteners"></div>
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

<!-- Hardware Library: Fastener Modal -->
<div class="modal modal-blur fade" id="hwlib-fastener-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="hwlib-fastener-form">
        <div class="modal-header"><h5 class="modal-title">Fastener</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-fastener-id">
          <div class="mb-3"><label class="form-label">PN</label><input type="text" class="form-control" id="hwlib-fastener-pn" required></div>
          <div class="mb-3"><label class="form-label">Description</label><input type="text" class="form-control" id="hwlib-fastener-description"></div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" id="hwlib-fastener-notes" rows="2"></textarea></div>
          <div class="mb-3"><label class="form-check"><input class="form-check-input" type="checkbox" id="hwlib-fastener-active" checked><span class="form-check-label">Active</span></label></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Hardware Library: Set Modal -->
<style>
  #hwlib-set-modal .hwlib-si-functions:empty, #hwlib-set-modal .hwlib-si-values:empty { display: none; }
</style>
<div class="modal modal-blur fade" id="hwlib-set-modal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content">
      <form id="hwlib-set-form">
        <div class="modal-header"><h5 class="modal-title" id="hwlib-set-modal-title">Hardware set</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <input type="hidden" id="hwlib-set-id">
          <div class="row">
            <div class="col-md-5 mb-3"><label class="form-label required">Job</label>
              <select class="form-select" id="hwlib-set-job" required data-sort><option value="">— select —</option></select>
            </div>
            <div class="col-md-4 mb-3"><label class="form-label required">Set name</label><input type="text" class="form-control" id="hwlib-set-name" required placeholder="e.g. 01"></div>
            <div class="col-md-3 mb-3 d-flex align-items-end">
              <label class="form-check mb-2" title="Check if this set is for a pair of doors; each item can then go on the active leaf, the inactive leaf, or both">
                <input class="form-check-input" type="checkbox" id="hwlib-set-ispair" onchange="hwSetSyncLeafColumn()"><span class="form-check-label">Pair of doors</span>
              </label>
            </div>
          </div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" id="hwlib-set-notes" rows="1" placeholder="Optional"></textarea></div>

          <hr class="my-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="mb-0">Hardware <span class="text-muted fw-normal" id="hwlib-set-items-count"></span></h4>
          </div>
          <div class="row g-2 px-2 mb-1 text-muted small d-none d-md-flex" id="hwlib-set-items-head">
            <div class="col-md-2">Category</div>
            <div class="col-md-2">Manufacturer</div>
            <div class="col">Part</div>
            <div class="col-md-2 hwlib-si-leaf-col">Leaf</div>
            <div class="col-md-1">Qty</div>
            <div class="col-auto" style="width:2.25rem"></div>
          </div>
          <div id="hwlib-set-items"></div>
          <div id="hwlib-set-items-empty" class="text-center text-muted border rounded py-4 mb-2 d-none" style="border-style:dashed !important">No hardware in this set yet.</div>
          <button type="button" class="btn btn-outline-primary w-100" onclick="hwSetAddItemRow(null, true)"><i class="ti ti-plus me-1"></i>Add hardware</button>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>
