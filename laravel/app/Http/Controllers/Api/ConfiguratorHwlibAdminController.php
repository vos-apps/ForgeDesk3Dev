<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConfiguratorHwlibBacker;
use App\Models\ConfiguratorHwlibBackerFastener;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibFastener;
use App\Models\ConfiguratorHwlibFunction;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibItemBacker;
use App\Models\ConfiguratorHwlibItemValue;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibLinkValue;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibSetItem;
use App\Models\ConfiguratorHwlibSetItemValue;
use App\Models\ConfiguratorHwlibSubcategory;
use App\Models\ConfiguratorHwlibItemDocument;
use App\Models\ConfiguratorHwlibVariable;
use App\Services\Configurator\BackerSelection;
use App\Services\Configurator\HwlibFormulaConverter;
use App\Services\Configurator\HwlibSetSync;
use App\Models\ConfiguratorSetting;
use App\Models\DoorFrameConfiguration;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConfiguratorHwlibAdminController extends Controller
{
    /**
     * Flat admin payload — everything the Hardware Library admin screen needs
     * that isn't already covered by the nested hwlib-catalog browse endpoint:
     * the full item list (including inactive), and the backer/fastener/set
     * master lists (not scoped to any one item).
     */
    /**
     * Configurator-wide gap defaults (the gear/globe icon on the Opening
     * tab) — top/bottom/hinge/lock gap. Only bottom_gap actually drives a
     * calculation today (DoorBomGenerator's stile length); the rest are
     * stored ahead of the generators that will consume them.
     */
    public function settings()
    {
        return response()->json(['settings' => ConfiguratorSetting::current()]);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'top_gap' => 'required|numeric|min:0',
            'bottom_gap' => 'required|numeric|min:0',
            'hinge_gap' => 'required|numeric|min:0',
            'lock_gap' => 'required|numeric|min:0',
        ]);

        $settings = ConfiguratorSetting::current();
        $settings->update($validated);

        return response()->json(['settings' => $settings]);
    }

    public function adminIndex()
    {
        return response()->json([
            'items' => ConfiguratorHwlibItem::with('values.variable', 'backers.backer', 'functions', 'documents')->orderBy('name')->get(),
            'backers' => ConfiguratorHwlibBacker::with('fasteners.fastener')->orderBy('pn')->get(),
            'fasteners' => ConfiguratorHwlibFastener::orderBy('pn')->get(),
            'sets' => ConfiguratorHwlibSet::with('businessJob', 'setItems.item', 'setItems.values.variable', 'setItems.functions')->orderBy('name')->get(),
        ]);
    }

    // ---- Categories ----

    public function storeCategory(Request $request)
    {
        $data = $this->validateOrFail($request, $this->categoryRules());

        return response()->json(['category' => ConfiguratorHwlibCategory::create($data)], 201);
    }

    public function updateCategory(Request $request, $id)
    {
        $category = ConfiguratorHwlibCategory::findOrFail($id);
        $data = $this->validateOrFail($request, $this->categoryRules());
        $category->update($data);

        return response()->json(['category' => $category]);
    }

    public function destroyCategory($id)
    {
        ConfiguratorHwlibCategory::findOrFail($id)->delete();

        return response()->json(['message' => 'Category deleted']);
    }

    private function categoryRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer',
        ];
    }

    // ---- Subcategories ----

    public function storeSubcategory(Request $request)
    {
        $data = $this->validateOrFail($request, $this->subcategoryRules());

        return response()->json(['subcategory' => ConfiguratorHwlibSubcategory::create($data)], 201);
    }

    public function updateSubcategory(Request $request, $id)
    {
        $subcategory = ConfiguratorHwlibSubcategory::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'category_id' => 'sometimes|exists:configurator_hwlib_categories,id',
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer',
        ]);
        $subcategory->update($data);

        return response()->json(['subcategory' => $subcategory]);
    }

    public function destroySubcategory($id)
    {
        // Items keep their category — only the subcategory link is cleared
        // (subcategory_id ->nullOnDelete() at the DB level already does
        // this; findOrFail+delete() here goes through the same path).
        ConfiguratorHwlibSubcategory::findOrFail($id)->delete();

        return response()->json(['message' => 'Subcategory deleted']);
    }

    private function subcategoryRules(): array
    {
        return [
            'category_id' => 'required|exists:configurator_hwlib_categories,id',
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer',
        ];
    }

    /**
     * Full-replace the category's assigned variables (pivot rows), preserving
     * the given order as sort_order — mirrors the reference app's
     * set_category_variables (delete-all-then-reinsert, not a diff).
     */
    public function setCategoryVariables(Request $request, $id)
    {
        $category = ConfiguratorHwlibCategory::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'variable_ids' => 'present|array',
            'variable_ids.*' => 'integer|exists:configurator_hwlib_variables,id',
        ]);

        DB::transaction(function () use ($category, $data) {
            $category->categoryVariables()->delete();
            foreach (array_values($data['variable_ids']) as $i => $variableId) {
                $category->categoryVariables()->create(['variable_id' => $variableId, 'sort_order' => $i]);
            }
        });

        return response()->json(['message' => 'Category variables updated']);
    }

    // ---- Variables ----

    public function indexVariables()
    {
        return response()->json(['variables' => ConfiguratorHwlibVariable::orderBy('group_name')->orderBy('sort_order')->orderBy('label')->get()]);
    }

    public function storeVariable(Request $request)
    {
        $data = $this->validateOrFail($request, $this->variableRules());
        $data = $this->applyFormulaDef($data, null);

        return response()->json(['variable' => ConfiguratorHwlibVariable::create($data)], 201);
    }

    public function updateVariable(Request $request, $id)
    {
        $variable = ConfiguratorHwlibVariable::findOrFail($id);
        $data = $this->validateOrFail($request, $this->variableRules($id));
        $data = $this->applyFormulaDef($data, $variable);
        $variable->update($data);

        return response()->json(['variable' => $variable]);
    }

    public function destroyVariable($id)
    {
        ConfiguratorHwlibVariable::findOrFail($id)->delete();

        return response()->json(['message' => 'Variable deleted']);
    }

    /**
     * Normalises the structured formula: not calculated -> cleared; otherwise the readable
     * `formula` text is regenerated from it, every referenced code must exist, and it must not
     * (directly or through other formulas) depend on itself.
     */
    private function applyFormulaDef(array $data, ?ConfiguratorHwlibVariable $existing): array
    {
        $code = $data['code'];
        if (empty($data['is_calculated']) || empty($data['formula_def'])) {
            if (! empty($data['is_calculated']) && empty($data['formula_def'])) {
                throw ValidationException::withMessages(['formula_def' => 'A calculated variable needs a formula.']);
            }
            $data['formula_def'] = null;
            $data['formula'] = null;

            return $data;
        }

        $def = $data['formula_def'];
        $refs = HwlibFormulaConverter::referencedCodes($def);
        $known = ConfiguratorHwlibVariable::pluck('formula_def', 'code');
        $unknown = array_values(array_filter($refs, fn ($c) => $c !== $code && ! $known->has($c)));
        if ($unknown) {
            throw ValidationException::withMessages(['formula_def' => 'Unknown variable(s): '.implode(', ', $unknown)]);
        }

        // Cycle check: can $code be reached from its own references?
        $stack = $refs;
        $seen = [];
        while ($stack) {
            $c = array_pop($stack);
            if ($c === $code) {
                throw ValidationException::withMessages(['formula_def' => 'Formula depends on itself (circular reference).']);
            }
            if (isset($seen[$c])) {
                continue;
            }
            $seen[$c] = true;
            if (is_array($known[$c] ?? null)) {
                array_push($stack, ...HwlibFormulaConverter::referencedCodes($known[$c]));
            }
        }

        $data['formula'] = HwlibFormulaConverter::toText($def);

        return $data;
    }

    private function variableRules($ignoreId = null): array
    {
        return [
            'code' => 'required|string|max:255|unique:configurator_hwlib_variables,code,'.($ignoreId ?? 'NULL'),
            'label' => 'required|string|max:255',
            'group_name' => 'required|string|max:255',
            'var_type' => 'required|in:number,text,boolean,select,degree_matrix',
            'unit' => 'nullable|string|max:50',
            'push_pull' => 'nullable|in:push,pull',
            'options' => 'nullable|array',
            'is_calculated' => 'boolean',
            'formula' => 'nullable|string',
            'formula_def' => 'nullable|array',
            'formula_def.branches' => 'required_with:formula_def|array|min:1',
            'formula_def.branches.*.when' => 'nullable|array',
            'formula_def.branches.*.when.type' => 'required_with:formula_def.branches.*.when|in:var_true,var_is,category',
            'formula_def.branches.*.when.var' => 'required_if:formula_def.branches.*.when.type,var_true,var_is|nullable|string|max:50',
            'formula_def.branches.*.when.value' => 'required_if:formula_def.branches.*.when.type,var_is|nullable|string|max:100',
            'formula_def.branches.*.when.match' => 'required_if:formula_def.branches.*.when.type,category|nullable|string|max:100',
            'formula_def.branches.*.terms' => 'required|array|min:1',
            'formula_def.branches.*.terms.*.sign' => 'required|in:1,-1',
            'formula_def.branches.*.terms.*.kind' => 'required|in:var,fixed',
            'formula_def.branches.*.terms.*.var' => 'required_if:formula_def.branches.*.terms.*.kind,var|nullable|string|max:50',
            'formula_def.branches.*.terms.*.mult' => 'nullable|numeric',
            'formula_def.branches.*.terms.*.value' => 'required_if:formula_def.branches.*.terms.*.kind,fixed|nullable|numeric',
            'default_value' => 'nullable|string',
            'notes' => 'nullable|string',
            'sort_order' => 'nullable|integer',
            'overrides_variable_id' => [
                'nullable', 'integer', 'exists:configurator_hwlib_variables,id',
                function ($attribute, $value, $fail) use ($ignoreId) {
                    if ($ignoreId && $value == $ignoreId) {
                        $fail('A variable cannot override itself.');
                    }
                },
            ],
            'side' => 'nullable|string|max:50',
            'show_in_report' => 'boolean',
            'is_inspection' => 'boolean',
        ];
    }

    // ---- Functions ----

    public function indexFunctions()
    {
        return response()->json(['functions' => ConfiguratorHwlibFunction::orderBy('group_name')->orderBy('sort_order')->orderBy('label')->get()]);
    }

    public function storeFunction(Request $request)
    {
        $data = $this->validateOrFail($request, $this->functionRules());

        return response()->json(['function' => ConfiguratorHwlibFunction::create($data)], 201);
    }

    public function updateFunction(Request $request, $id)
    {
        $function = ConfiguratorHwlibFunction::findOrFail($id);
        $data = $this->validateOrFail($request, $this->functionRules($id));
        $function->update($data);

        return response()->json(['function' => $function]);
    }

    public function destroyFunction($id)
    {
        ConfiguratorHwlibFunction::findOrFail($id)->delete();

        return response()->json(['message' => 'Function deleted']);
    }

    private function functionRules($ignoreId = null): array
    {
        return [
            'code' => 'required|string|max:50|unique:configurator_hwlib_functions,code,'.($ignoreId ?? 'NULL'),
            'label' => 'required|string|max:255',
            'group_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'sort_order' => 'nullable|integer',
            'active' => 'boolean',
        ];
    }

    // ---- Items ----

    public function storeItem(Request $request)
    {
        $data = $this->validateOrFail($request, $this->itemRules());
        if (array_key_exists('manufacturer', $data)) {
            $data['manufacturer'] = ConfiguratorHwlibItem::canonicalManufacturer($data['manufacturer']);
        }
        $item = ConfiguratorHwlibItem::create($data);
        $item->load('category', 'values.variable', 'backers.backer', 'functions');

        return response()->json(['item' => $item], 201);
    }

    public function updateItem(Request $request, $id)
    {
        $item = ConfiguratorHwlibItem::findOrFail($id);
        $data = $this->validateOrFail($request, $this->itemRules($id));
        if (array_key_exists('manufacturer', $data)) {
            $data['manufacturer'] = ConfiguratorHwlibItem::canonicalManufacturer($data['manufacturer'], $item->id);
        }
        $item->update($data);
        $item->load('category', 'values.variable', 'backers.backer', 'functions');

        return response()->json(['item' => $item]);
    }

    public function destroyItem($id)
    {
        $item = ConfiguratorHwlibItem::with('documents')->findOrFail($id);
        $paths = $item->documents->pluck('file_path')->all();
        $item->delete();
        Storage::disk('public')->delete($paths); // rows cascade; files don't

        return response()->json(['message' => 'Item deleted']);
    }

    // ---- Item documents (templates, instructions, parts manuals, ...) ----

    public function storeItemDocument(Request $request, $id)
    {
        $item = ConfiguratorHwlibItem::findOrFail($id);
        $request->validate([
            'file' => ['required', 'file', 'max:51200', $this->safeExtensionRule()],
            'doc_type' => 'required|in:'.implode(',', array_keys(ConfiguratorHwlibItemDocument::TYPES)),
            'title' => 'nullable|string|max:255',
            'print_with_package' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $path = $file->storeAs(
            'hwlib-item-documents/'.$item->id,
            Str::random(12).'.'.strtolower($file->getClientOriginalExtension()),
            'public'
        );

        $item->documents()->create([
            'doc_type' => $request->input('doc_type'),
            'title' => trim((string) $request->input('title')) ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'file_mime' => $file->getMimeType(),
            'uploaded_by' => $request->user()?->id,
            'print_with_package' => $request->has('print_with_package') ? $request->boolean('print_with_package') : $request->input('doc_type') === 'template',
        ]);

        return response()->json(['documents' => $item->documents()->get()], 201);
    }

    public function updateItemDocument(Request $request, $docId)
    {
        $doc = ConfiguratorHwlibItemDocument::findOrFail($docId);
        $data = $request->validate([
            'doc_type' => 'required|in:'.implode(',', array_keys(ConfiguratorHwlibItemDocument::TYPES)),
            'title' => 'required|string|max:255',
            'print_with_package' => 'sometimes|boolean',
        ]);
        $doc->update($data);

        return response()->json(['documents' => $doc->item->documents()->get()]);
    }

    public function destroyItemDocument($docId)
    {
        $doc = ConfiguratorHwlibItemDocument::findOrFail($docId);
        $item = $doc->item;
        Storage::disk('public')->delete($doc->file_path);
        $doc->delete();

        return response()->json(['documents' => $item->documents()->get()]);
    }

    /**
     * Uploads land on the public disk and are served same-origin from /storage, so anything a
     * browser would render or a server would execute is refused (same list as fabrication docs).
     */
    private function safeExtensionRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $blocked = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'xsl', 'js', 'mjs', 'jsp', 'asp', 'aspx', 'cgi', 'sh', 'exe', 'bat'];
            $ext = strtolower($value->getClientOriginalExtension());
            if (in_array($ext, $blocked, true) || preg_match('/\.(?:'.implode('|', $blocked).')\./i', $value->getClientOriginalName())) {
                $fail('This file type is not allowed.');
            }
        };
    }

    private function itemRules($ignoreId = null): array
    {
        return [
            'category_id' => 'required|exists:configurator_hwlib_categories,id',
            'subcategory_id' => [
                'nullable', 'integer', 'exists:configurator_hwlib_subcategories,id',
                function ($attribute, $value, $fail) {
                    if (! $value) {
                        return;
                    }
                    $categoryId = request('category_id');
                    if (! ConfiguratorHwlibSubcategory::where('id', $value)->where('category_id', $categoryId)->exists()) {
                        $fail('Subcategory does not belong to the selected category.');
                    }
                },
            ],
            'name' => 'required|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'model_number' => 'nullable|string|max:255',
            'pn' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'active' => 'boolean',
            'needs_review' => 'boolean',
            'vos_standard' => 'boolean',
            'finishes' => 'nullable|array',
            'min_width' => 'nullable|numeric',
            'max_width' => 'nullable|numeric',
            'min_height' => 'nullable|numeric',
            'max_height' => 'nullable|numeric',
            'field_install' => 'boolean',
            'by_others' => 'boolean',
            'handed' => 'boolean',
            'push_pull' => 'nullable|in:push,pull',
            'strike_types' => 'nullable|array',
            'strike_types.*' => 'in:'.implode(',', ConfiguratorHwlibItem::STRIKE_TYPES),
            'default_strike_item_id' => [
                'nullable', 'integer', 'exists:configurator_hwlib_items,id',
                function ($attribute, $value, $fail) use ($ignoreId) {
                    if ($ignoreId && $value == $ignoreId) {
                        $fail('An item cannot be its own default strike item.');
                    } elseif ($value && ConfiguratorHwlibItem::with('category')->find($value)?->category?->name !== 'Strike') {
                        $fail('The default strike item must be in the Strike category.');
                    }
                },
            ],
            'default_cover_item_id' => [
                'nullable', 'integer', 'exists:configurator_hwlib_items,id',
                function ($attribute, $value, $fail) use ($ignoreId) {
                    if ($ignoreId && $value == $ignoreId) {
                        $fail('An item cannot be its own default cover item.');
                    }
                },
            ],
        ];
    }

    /**
     * Full-replace an item's per-variable values.
     */
    public function setItemValues(Request $request, $id)
    {
        $item = ConfiguratorHwlibItem::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'values' => 'present|array',
            'values.*.variable_id' => 'required|integer|exists:configurator_hwlib_variables,id',
            'values.*.value_text' => 'nullable|string',
        ]);
        $this->checkDegreeMatrixValues($data['values'], 'values');

        DB::transaction(function () use ($item, $data) {
            $item->values()->delete();
            foreach ($data['values'] as $value) {
                if (($value['value_text'] ?? '') === '') {
                    continue;
                }
                ConfiguratorHwlibItemValue::create([
                    'item_id' => $item->id,
                    'variable_id' => $value['variable_id'],
                    'value_text' => $value['value_text'],
                ]);
            }
        });

        return response()->json(['message' => 'Item values updated']);
    }

    /**
     * Full-replace an item's allowed functions (its picklist when linking
     * this item to a configuration).
     */
    public function setItemFunctions(Request $request, $id)
    {
        $item = ConfiguratorHwlibItem::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'function_ids' => 'present|array',
            'function_ids.*' => 'integer|exists:configurator_hwlib_functions,id',
        ]);

        $item->functions()->sync($data['function_ids']);

        return response()->json(['message' => 'Item functions updated']);
    }

    /**
     * Full-replace an item's backer assignments (side/series rows).
     */
    public function setItemBackers(Request $request, $id)
    {
        $item = ConfiguratorHwlibItem::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'backers' => 'present|array',
            'backers.*.side' => 'required|in:door,frame',
            'backers.*.series' => 'required|in:Standard,Thermal,Monumental',
            'backers.*.manufacturer' => 'sometimes|required|in:'.implode(',', BackerSelection::MANUFACTURERS),
            'backers.*.backer_id' => 'nullable|integer|exists:configurator_hwlib_backers,id',
            'backers.*.pn' => 'nullable|string|max:255',
            'backers.*.description' => 'nullable|string|max:255',
            'backers.*.qty' => 'required|numeric',
            'backers.*.notes' => 'nullable|string',
            'backers.*.hand' => 'nullable|in:'.implode(',', array_keys(BackerSelection::HANDS)),
        ]);

        DB::transaction(function () use ($item, $data) {
            ConfiguratorHwlibItemBacker::replace(ConfiguratorHwlibItemBacker::where('item_id', $item->id), array_map(fn ($row, $i) => [
                'item_id' => $item->id,
                'side' => $row['side'],
                'series' => $row['series'],
                'manufacturer' => $row['manufacturer'] ?? BackerSelection::DEFAULT_MANUFACTURER,
                'backer_id' => $row['backer_id'] ?? null,
                'pn' => $row['pn'] ?? null,
                'description' => $row['description'] ?? null,
                'qty' => $row['qty'],
                'notes' => $row['notes'] ?? null,
                'hand' => $row['hand'] ?? null,
                'sort_order' => $i,
            ], array_values($data['backers']), array_keys(array_values($data['backers']))));
        });

        return response()->json(['message' => 'Item backers updated']);
    }

    // ---- Backers ----

    public function storeBacker(Request $request)
    {
        $data = $this->validateOrFail($request, $this->backerRules());

        return response()->json(['backer' => ConfiguratorHwlibBacker::create($data)], 201);
    }

    public function updateBacker(Request $request, $id)
    {
        $backer = ConfiguratorHwlibBacker::findOrFail($id);
        $data = $this->validateOrFail($request, $this->backerRules($id));
        $backer->update($data);

        return response()->json(['backer' => $backer]);
    }

    public function destroyBacker($id)
    {
        try {
            ConfiguratorHwlibBacker::findOrFail($id)->delete();
        } catch (QueryException $e) {
            if ((int) $e->getCode() === 23503 || str_contains($e->getMessage(), 'foreign key')) {
                return response()->json([
                    'message' => 'This backer is still assigned to one or more items and cannot be deleted.',
                ], 409);
            }
            throw $e;
        }

        return response()->json(['message' => 'Backer deleted']);
    }

    private function backerRules($ignoreId = null): array
    {
        return [
            'pn' => 'required|string|max:255|unique:configurator_hwlib_backers,pn,'.($ignoreId ?? 'NULL'),
            'description' => 'nullable|string|max:255',
            'length' => 'nullable|numeric|min:0|max:999',
            'manufacturer' => 'sometimes|required|in:'.implode(',', BackerSelection::MANUFACTURERS),
            'notes' => 'nullable|string',
            'active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ];
    }

    /**
     * Full-replace a backer's fastener list.
     */
    public function setBackerFasteners(Request $request, $id)
    {
        $backer = ConfiguratorHwlibBacker::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'fasteners' => 'present|array',
            'fasteners.*.fastener_id' => 'required|integer|exists:configurator_hwlib_fasteners,id',
            'fasteners.*.qty' => 'required|numeric',
            'fasteners.*.notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($backer, $data) {
            $backer->fasteners()->delete();
            foreach (array_values($data['fasteners']) as $i => $row) {
                ConfiguratorHwlibBackerFastener::create([
                    'backer_id' => $backer->id,
                    'fastener_id' => $row['fastener_id'],
                    'qty' => $row['qty'],
                    'notes' => $row['notes'] ?? null,
                    'sort_order' => $i,
                ]);
            }
        });

        return response()->json(['message' => 'Backer fasteners updated']);
    }

    // ---- Fasteners ----

    public function storeFastener(Request $request)
    {
        $data = $this->validateOrFail($request, $this->fastenerRules());

        return response()->json(['fastener' => ConfiguratorHwlibFastener::create($data)], 201);
    }

    public function updateFastener(Request $request, $id)
    {
        $fastener = ConfiguratorHwlibFastener::findOrFail($id);
        $data = $this->validateOrFail($request, $this->fastenerRules($id));
        $fastener->update($data);

        return response()->json(['fastener' => $fastener]);
    }

    public function destroyFastener($id)
    {
        try {
            ConfiguratorHwlibFastener::findOrFail($id)->delete();
        } catch (QueryException $e) {
            if ((int) $e->getCode() === 23503 || str_contains($e->getMessage(), 'foreign key')) {
                return response()->json([
                    'message' => 'This fastener is still attached to a backer and cannot be deleted.',
                ], 409);
            }
            throw $e;
        }

        return response()->json(['message' => 'Fastener deleted']);
    }

    private function fastenerRules($ignoreId = null): array
    {
        return [
            'pn' => 'required|string|max:255|unique:configurator_hwlib_fasteners,pn,'.($ignoreId ?? 'NULL'),
            'description' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ];
    }

    // ---- Sets ----

    /**
     * A job's hardware sets, with items/values and the openings each set is
     * currently applied to — the data source for the Job Dashboard's
     * Hardware Sets tab.
     */
    public function indexSets(Request $request)
    {
        $data = $this->validateOrFail($request, [
            'business_job_id' => 'required|integer|exists:business_jobs,id',
        ]);

        $sets = ConfiguratorHwlibSet::where('business_job_id', $data['business_job_id'])
            ->with([
                'setItems.item',
                'setItems.values.variable',
                'setItems.functions',
                'appliedConfigurations' => fn ($q) => $q->with('doors'),
            ])
            ->orderBy('name')
            ->get();

        return response()->json(['sets' => $sets]);
    }

    public function storeSet(Request $request)
    {
        $data = $this->validateOrFail($request, $this->setRules());

        return response()->json(['set' => ConfiguratorHwlibSet::create($data)], 201);
    }

    public function updateSet(Request $request, $id)
    {
        $set = ConfiguratorHwlibSet::findOrFail($id);
        $data = $this->validateOrFail($request, $this->setRules());
        $set->update($data);

        return response()->json(['set' => $set]);
    }

    public function destroySet($id)
    {
        ConfiguratorHwlibSet::findOrFail($id)->delete();

        return response()->json(['message' => 'Set deleted']);
    }

    /**
     * Copy a set within its job: name, notes, pair flag and every item row with its prep values and
     * functions. The copy is not applied to any openings. Without a name it becomes "<name> (copy)",
     * then "(copy 2)", ... so it never collides with another set in the job.
     */
    public function duplicateSet(Request $request, $id)
    {
        $source = ConfiguratorHwlibSet::with('setItems.values', 'setItems.functions')->findOrFail($id);
        $data = $this->validateOrFail($request, ['name' => 'nullable|string|max:255']);

        $name = trim($data['name'] ?? '');
        if ($name === '') {
            $taken = ConfiguratorHwlibSet::where('business_job_id', $source->business_job_id)->pluck('name')->all();
            $name = "{$source->name} (copy)";
            for ($n = 2; in_array($name, $taken, true); $n++) {
                $name = "{$source->name} (copy {$n})";
            }
        }

        $copy = DB::transaction(function () use ($source, $name) {
            $copy = ConfiguratorHwlibSet::create([
                'business_job_id' => $source->business_job_id,
                'name' => $name,
                'notes' => $source->notes,
                'is_pair' => $source->is_pair,
            ]);
            foreach ($source->setItems as $row) {
                $setItem = ConfiguratorHwlibSetItem::create([
                    'set_id' => $copy->id,
                    'item_id' => $row->item_id,
                    'quantity' => $row->quantity,
                    'series' => $row->series,
                    'leaf' => $row->leaf,
                    'notes' => $row->notes,
                    'for_panic' => $row->for_panic,
                ]);
                foreach ($row->values as $value) {
                    ConfiguratorHwlibSetItemValue::create([
                        'set_item_id' => $setItem->id,
                        'variable_id' => $value->variable_id,
                        'value_text' => $value->value_text,
                    ]);
                }
                $setItem->functions()->sync($row->functions->pluck('id')->all());
            }

            return $copy;
        });

        return response()->json(['set' => $copy], 201);
    }

    private function setRules(): array
    {
        return [
            'business_job_id' => 'required|integer|exists:business_jobs,id',
            'name' => 'required|string|max:255',
            'notes' => 'nullable|string',
            'is_pair' => 'boolean',
        ];
    }

    /**
     * Full-replace a set's item rows (and each row's per-variable value
     * overrides), then cascade: re-materialize the set into every opening
     * it's currently applied to, skipping any that are already released.
     */
    public function setSetItems(Request $request, $id)
    {
        $set = ConfiguratorHwlibSet::findOrFail($id);
        $data = $this->validateOrFail($request, [
            'items' => 'present|array',
            'items.*.item_id' => 'required|integer|exists:configurator_hwlib_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.series' => 'required|string|max:50',
            'items.*.leaf' => 'required|string|max:50',
            'items.*.notes' => 'nullable|string',
            'items.*.id' => 'nullable|integer',
            'items.*.for_panic' => 'nullable|boolean',
            'items.*.values' => 'nullable|array',
            'items.*.values.*.variable_id' => 'required_with:items.*.values|integer|exists:configurator_hwlib_variables,id',
            'items.*.values.*.value_text' => 'nullable|string',
            'items.*.function_ids' => 'nullable|array',
            'items.*.function_ids.*' => 'integer|exists:configurator_hwlib_functions,id',
        ]);

        foreach ($data['items'] as $i => $row) {
            $this->checkDegreeMatrixValues($row['values'] ?? [], "items.{$i}.values");
        }

        // A row sent without a `values` key keeps the defaults it already had (matched by its set-item id),
        // so saving a set from a screen that doesn't edit prep values can never wipe them.
        $previous = $set->setItems()->with('values')->get()->keyBy('id');

        DB::transaction(function () use ($set, $data, $previous) {
            $set->setItems()->delete();
            foreach ($data['items'] as $row) {
                if (! array_key_exists('values', $row) && isset($row['id']) && $previous->has((int) $row['id'])) {
                    $row['values'] = $previous[(int) $row['id']]->values
                        ->map(fn ($v) => ['variable_id' => $v->variable_id, 'value_text' => $v->value_text])->all();
                }
                $setItem = ConfiguratorHwlibSetItem::create([
                    'set_id' => $set->id,
                    'item_id' => $row['item_id'],
                    'quantity' => $row['quantity'],
                    'series' => $row['series'],
                    'leaf' => $row['leaf'],
                    'notes' => $row['notes'] ?? null,
                    // The editors send this only when the strike is picked; after that the set remembers it.
                    'for_panic' => $row['for_panic'] ?? $previous->contains(fn ($p) => $p->for_panic && $p->item_id === (int) $row['item_id']),
                ]);
                foreach ($row['values'] ?? [] as $value) {
                    if (($value['value_text'] ?? '') === '') {
                        continue;
                    }
                    ConfiguratorHwlibSetItemValue::create([
                        'set_item_id' => $setItem->id,
                        'variable_id' => $value['variable_id'],
                        'value_text' => $value['value_text'],
                    ]);
                }
                $setItem->functions()->sync($row['function_ids'] ?? []);
            }
        });

        $result = app(HwlibSetSync::class)->cascade($set);
        $reappliedTo = $result['reapplied'];
        $skippedReleased = $result['skipped_released'];

        return response()->json([
            'message' => 'Set items updated',
            'reapplied_to' => $reappliedTo,
            'skipped_released' => $skippedReleased,
        ]);
    }

    /**
     * Apply a set to one or more openings (door/frame configurations) —
     * materializes the set's items as hardware links on each, tagged with
     * source_set_id so a later edit-and-resync knows which links to replace.
     */
    public function applySet(Request $request, $id)
    {
        $set = ConfiguratorHwlibSet::with('setItems.values', 'setItems.functions')->findOrFail($id);
        $data = $this->validateOrFail($request, [
            'configuration_ids' => 'required|array|min:1',
            'configuration_ids.*' => 'integer|exists:door_frame_configurations,id',
        ]);

        $configurations = DoorFrameConfiguration::whereIn('id', $data['configuration_ids'])->with('openingSpecs')->get();

        $invalidJob = $configurations->where('business_job_id', '!=', $set->business_job_id)->pluck('id');
        if ($invalidJob->isNotEmpty()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => ['configuration_ids' => ['Configuration(s) '.$invalidJob->implode(', ')." do not belong to this set's job."]],
            ], 422);
        }

        $notEditable = $configurations->reject(fn ($c) => $c->canEditHardware())->pluck('id');
        if ($notEditable->isNotEmpty()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => ['configuration_ids' => ['Configuration(s) '.$notEditable->implode(', ').' are not editable (already released).']],
            ], 422);
        }

        // A Pair set carries leaf-specific (active/inactive) items, which
        // only make sense on a Pair opening, and vice versa. Only enforced
        // once an opening actually has a type — a brand-new configuration
        // with no opening_type set yet has nothing to conflict with (e.g.
        // pairing a set at creation time, before the Opening tab is filled
        // in), so those are left to pass through here.
        $mismatched = $configurations->reject(function ($c) use ($set) {
            $openingType = $c->openingSpecs?->opening_type;

            return $openingType === null || ($openingType === 'pair') === $set->is_pair;
        })->pluck('id');
        if ($mismatched->isNotEmpty()) {
            $setType = $set->is_pair ? 'Pair' : 'Single';

            return response()->json([
                'message' => 'Validation failed',
                'errors' => ['configuration_ids' => ['Configuration(s) '.$mismatched->implode(', ')." are not a {$setType} opening, which does not match this set."]],
            ], 422);
        }

        foreach ($configurations as $configuration) {
            DB::transaction(function () use ($set, $configuration) {
                app(HwlibSetSync::class)->materialize($set, $configuration);
                DB::table('door_frame_configuration_hwlib_sets')->updateOrInsert(
                    ['configuration_id' => $configuration->id, 'set_id' => $set->id],
                    ['applied_at' => now(), 'updated_at' => now(), 'created_at' => now()]
                );
            });
        }

        return response()->json(['message' => 'Set applied', 'applied_to' => $configurations->pluck('id')]);
    }

    /**
     * Remove a set from one opening — deletes the pivot row and the hardware
     * links it materialized there. Manually-added links (source_set_id null)
     * are untouched.
     */
    public function unapplySet($id, $configurationId)
    {
        $set = ConfiguratorHwlibSet::findOrFail($id);
        $configuration = DoorFrameConfiguration::findOrFail($configurationId);

        if (! $configuration->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        DB::transaction(function () use ($set, $configuration) {
            ConfiguratorHwlibLink::where('configuration_id', $configuration->id)
                ->where('source_set_id', $set->id)
                ->delete();
            DB::table('door_frame_configuration_hwlib_sets')
                ->where('configuration_id', $configuration->id)
                ->where('set_id', $set->id)
                ->delete();
        });

        return response()->json(['message' => 'Set removed from configuration']);
    }

    /**
     * A degree-matrix value is a table of one number per opening angle ({"85": "9.3125", "90": ...}). Refuse
     * anything else, so a single number from an outdated form can never replace a whole table.
     */
    private function checkDegreeMatrixValues(array $values, string $field): void
    {
        $matrixVars = ConfiguratorHwlibVariable::where('var_type', 'degree_matrix')->pluck('label', 'id');
        $angles = array_map('strval', \App\Models\DoorFrameOpeningSpec::$openingAngleOptions);
        foreach ($values as $value) {
            $text = $value['value_text'] ?? '';
            $label = $matrixVars->get((int) ($value['variable_id'] ?? 0));
            if ($label === null || $text === '') {
                continue;
            }
            $matrix = json_decode($text, true);
            $ok = is_array($matrix) && ! array_is_list($matrix)
                && collect($matrix)->every(fn ($v, $k) => in_array((string) $k, $angles, true) && (is_numeric($v) || $v === '' || $v === null));
            if (! $ok) {
                $message = "{$label} must be a table with one number per opening angle (".implode(', ', $angles).').';
                abort(response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422));
            }
        }
    }

    private function validateOrFail(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            abort(response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422));
        }

        return $validator->validated();
    }
}
