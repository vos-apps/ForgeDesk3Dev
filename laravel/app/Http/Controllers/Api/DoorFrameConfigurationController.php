<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibLinkValue;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameDoorConfig;
use App\Models\DoorFrameDoorPart;
use App\Models\DoorFrameFrameConfig;
use App\Models\DoorFrameFramePart;
use App\Models\DoorFrameHardwarePart;
use App\Models\DoorFrameOpeningSpec;
use App\Services\Configurator\DoorBomGenerator;
use App\Services\Configurator\FrameBomGenerator;
use App\Services\Configurator\HwlibBomGenerator;
use App\Services\Configurator\HwlibResolver;
use App\Services\Configurator\HwlibSetSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class DoorFrameConfigurationController extends Controller
{
    /**
     * List all configurations
     */
    public function index(Request $request)
    {
        try {
            $query = DoorFrameConfiguration::query();

            // Configurations of completed/archived work orders are archived. Listed by default (the job
            // dashboard is the source of truth for a job's contents); ?archived=0 hides them, ?archived=1
            // lists only them.
            if ($request->has('archived')) {
                $query->where('archived', $request->boolean('archived'));
            }

            // Filter by job
            if ($request->has('business_job_id')) {
                $query->where('business_job_id', $request->business_job_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            $configurations = $query
                ->with(['businessJob', 'doors', 'createdBy', 'workOrder', 'openingSpecs', 'frameConfig', 'doorConfigs'])
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($config) {
                    return [
                        'id' => $config->id,
                        'business_job_id' => $config->business_job_id,
                        'job_number' => $config->businessJob->job_number,
                        'job_name' => $config->businessJob->job_name,
                        'job_scope' => $config->job_scope,
                        'scope_label' => $config->scope_label,
                        'quantity' => $config->quantity,
                        'status' => $config->status,
                        'status_label' => $config->status_label,
                        'archived' => (bool) $config->archived,
                        'door_tags' => $config->doors->pluck('door_tag')->implode(', '),
                        'opening_type' => $config->openingSpecs?->opening_type,
                        'hand_single' => $config->openingSpecs?->hand_single,
                        'is_merged_pair' => $config->isMergedPair(),
                        'is_complete' => $config->isComplete(),
                        'can_edit' => $config->canEdit(),
                        'can_edit_hardware' => $config->canEditHardware(),
                        'can_edit_frame' => $config->canEditFrame(),
                        'awaiting_work_order' => $config->awaitingWorkOrder(),
                        'work_order_id' => $config->work_order_id,
                        'work_order_release_token' => $config->workOrder?->release_token,
                        'created_at' => $config->created_at->format('Y-m-d H:i:s'),
                    ];
                });

            return response()->json([
                'configurations' => $configurations,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to list configurations', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to list configurations',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get detailed configuration
     */
    public function show($id)
    {
        try {
            $config = DoorFrameConfiguration::with([
                'businessJob',
                'workOrder',
                'jobReservation',
                'doors',
                'openingSpecs.hingeSpacingStandard',
                'frameConfig.frameSeries.frameSystem',
                'frameConfig.parts.product',
                'doorConfigs.parts.product',
                'hardwareLinks.item.category', 'hardwareLinks.item.subcategory', 'hardwareLinks.functions',
                'hardwareParts.product',
                'appliedHardwareSets',
                'createdBy',
            ])->findOrFail($id);

            return response()->json([
                'configuration' => $this->formatConfigurationDetail($config),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch configuration', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to fetch configuration',
                'message' => $e->getMessage(),
            ], 404);
        }
    }

    /**
     * Create new configuration
     */
    /**
     * Returns door tags that either repeat within $tags itself, or already
     * belong to another configuration on this job — one physical opening
     * should only ever be claimed by one DoorFrameConfiguration, since a
     * second claimant makes ElevationConfigurationMatcher::
     * findMatchingConfiguration() match ambiguously (it just takes the
     * first row it finds) once a work-order elevation tries to link up.
     */
    private function conflictingDoorTags(int $businessJobId, array $tags): array
    {
        $withinRequest = array_unique(array_diff_assoc($tags, array_unique($tags)));

        $existing = DoorFrameConfigurationDoor::whereIn('door_tag', $tags)
            ->whereHas('configuration', fn ($q) => $q->where('business_job_id', $businessJobId))
            ->pluck('door_tag')
            ->all();

        return array_values(array_unique(array_merge($withinRequest, $existing)));
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'business_job_id' => 'required|exists:business_jobs,id',
                'job_scope' => 'required|in:door_and_frame,frame_only,door_only',
                // One door tag per configuration; more openings are made with Duplicate.
                'door_tags' => 'required|array|size:1',
                'door_tags.*' => ['required', 'string', 'max:50', 'not_regex:/,/'],
            ], [
                'door_tags.size' => 'A configuration has exactly one door tag. Create it, then use Duplicate for the other openings.',
                'door_tags.*.not_regex' => 'Enter a single door tag (no commas). Use Duplicate for more openings.',
            ]);

            // `message` carries the specific reason: the page's fetch helper shows only that field.
            if ($validator->fails()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }

            $conflicts = $this->conflictingDoorTags((int) $request->business_job_id, $request->door_tags);
            if (! empty($conflicts)) {
                $reason = 'Door tag(s) '.implode(', ', $conflicts).' already belong to another configuration on this job.';

                return response()->json([
                    'message' => $reason,
                    'errors' => ['door_tags' => [$reason]],
                ], 422);
            }

            DB::beginTransaction();

            // Door tags are this configuration's identity — quantity is
            // always just how many of them there are (one set of parts per
            // physical opening), never entered independently.
            $config = DoorFrameConfiguration::create([
                'business_job_id' => $request->business_job_id,
                'job_scope' => $request->job_scope,
                'quantity' => count($request->door_tags),
                'status' => 'draft',
                'notes' => $request->notes,
                'created_by_id' => auth()->id(),
            ]);

            // Create door tags
            foreach ($request->door_tags as $tag) {
                DoorFrameConfigurationDoor::create([
                    'configuration_id' => $config->id,
                    'door_tag' => $tag,
                ]);
            }

            DB::commit();

            Log::info('Configuration created', [
                'config_id' => $config->id,
                'created_by' => auth()->id(),
            ]);

            return response()->json([
                'message' => 'Configuration created successfully',
                'configuration' => [
                    'id' => $config->id,
                    'job_scope' => $config->job_scope,
                    'status' => $config->status,
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to create configuration', [
                'message' => $e->getMessage(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'error' => 'Failed to create configuration',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Edit a configuration's identity details: job, door tag, notes. (Scope, opening, frame,
     * door and hardware are edited through their own endpoints.)
     *
     *  - notes: any editable status.
     *  - door tag: draft or reserved only (a work order matches elevations on it once released);
     *    refused for legacy entries that still carry several tags.
     *  - job: draft only, not while linked to duplicates, and the tag must be free on the new job.
     */
    public function update(Request $request, $id)
    {
        $config = DoorFrameConfiguration::with(['doors', 'businessJob'])->findOrFail($id);

        if (! $config->canEdit()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'business_job_id' => 'sometimes|required|exists:business_jobs,id',
            'door_tag' => ['sometimes', 'required', 'string', 'max:50', 'not_regex:/,/'],
            'notes' => 'sometimes|nullable|string|max:2000',
        ], [
            'door_tag.not_regex' => 'Enter a single door tag (no commas). Use Duplicate for more openings.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $currentTags = $config->doors->pluck('door_tag')->all();
        $newTag = $request->has('door_tag') ? trim((string) $request->door_tag) : null;
        $tagChanged = $newTag !== null && $currentTags !== [$newTag];
        $jobChanged = $request->has('business_job_id') && (int) $request->business_job_id !== (int) $config->business_job_id;

        $fail = fn (string $field, string $message) => response()->json([
            'message' => $message, // shown as-is by the page's fetch helper
            'errors' => [$field => [$message]],
        ], 422);

        if ($tagChanged) {
            if (! in_array($config->status, ['draft', 'reserved'], true)) {
                return $fail('door_tag', 'The door tag can only be changed while the configuration is draft or reserved.');
            }
            if (count($currentTags) > 1) {
                return $fail('door_tag', 'This older entry has several door tags. Create one configuration per tag with Duplicate instead of renaming it.');
            }
        }
        if ($jobChanged) {
            if ($config->status !== 'draft') {
                return $fail('business_job_id', 'The job can only be changed while the configuration is a draft. Un-reserve it first.');
            }
            if ($config->duplicate_group_id) {
                return $fail('business_job_id', 'This configuration is linked to duplicates. Unlink it before moving it to another job.');
            }
        }

        // Tags must stay unique within a job, ignoring this configuration's own rows.
        if ($tagChanged || $jobChanged) {
            $targetJob = $jobChanged ? (int) $request->business_job_id : (int) $config->business_job_id;
            $tags = $tagChanged ? [$newTag] : $currentTags;
            $taken = DoorFrameConfigurationDoor::whereIn('door_tag', $tags)
                ->whereHas('configuration', fn ($q) => $q->where('business_job_id', $targetJob)->where('id', '!=', $config->id))
                ->pluck('door_tag')->unique()->all();
            if ($taken) {
                return $fail($tagChanged ? 'door_tag' : 'business_job_id', 'Door tag(s) '.implode(', ', $taken).' already belong to another configuration on that job.');
            }
        }

        DB::transaction(function () use ($request, $config, $newTag, $tagChanged, $jobChanged) {
            if ($jobChanged) {
                $config->business_job_id = (int) $request->business_job_id;
            }
            if ($request->has('notes')) {
                $config->notes = $request->notes;
            }
            $config->save();

            if ($tagChanged) {
                $config->doors->first()?->update(['door_tag' => $newTag]);
            }
        });

        if ($tagChanged && $config->status === 'reserved') {
            app(\App\Services\Configurator\ConfigurationReservationBridge::class)->syncJob($config->fresh()->businessJob, auth()->user());
        }

        return response()->json([
            'message' => 'Configuration updated',
            'configuration' => ['id' => $config->id],
        ]);
    }

    /**
     * Delete (soft) a configuration. Admin-only via configurator.delete. Only draft or reserved
     * entries can go: released and later ones are tied to a work order and cut list, so they must
     * be un-released first. A reserved entry first drops out of the job's reservation so its
     * committed stock is released, exactly as Un-reserve does.
     */
    public function destroy($id)
    {
        $config = DoorFrameConfiguration::with('businessJob')->findOrFail($id);

        if (! in_array($config->status, ['draft', 'reserved'], true)) {
            return response()->json([
                'error' => 'Cannot delete',
                'message' => "A {$config->status_label} configuration is tied to a work order. Un-release it first, then delete it.",
            ], 422);
        }

        $groupId = $config->duplicate_group_id;
        $wasReserved = $config->status === 'reserved';

        DB::transaction(function () use ($config, $groupId, $wasReserved) {
            if ($wasReserved) {
                $config->status = 'draft';
                $config->job_reservation_id = null;
                $config->save();
            }

            $config->delete();

            // Recompute the job's reservation from the configurations that remain.
            if ($wasReserved) {
                app(\App\Services\Configurator\ConfigurationReservationBridge::class)->syncJob($config->businessJob, auth()->user());
            }

            // A "linked" group of one is no group.
            if ($groupId) {
                $remaining = DoorFrameConfiguration::where('duplicate_group_id', $groupId)->get();
                if ($remaining->count() <= 1) {
                    $remaining->each(fn ($c) => $c->update(['duplicate_group_id' => null]));
                }
            }
        });

        Log::info('Configuration deleted', ['config_id' => $config->id, 'deleted_by' => auth()->id(), 'was_reserved' => $wasReserved]);

        return response()->json(['message' => 'Configuration deleted']);
    }

    /**
     * Bulk-duplicate a configuration: each entry in `duplicates` becomes a new
     * configuration cloning this one's opening/frame/door/hardware data (with
     * that entry's own door tags and any field overrides — e.g. flipped hand),
     * then has its BOM generated immediately from the cloned data. Optionally
     * links the source and every new copy as a group (`link: true`) so the
     * UI can warn before an edit is allowed to quietly diverge one of them.
     */
    public function duplicate(
        Request $request,
        $id,
        FrameBomGenerator $frameGen,
        DoorBomGenerator $doorGen,
        HwlibBomGenerator $hwGen,
        \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge
    ) {
        $source = DoorFrameConfiguration::with(['openingSpecs', 'frameConfig', 'doorConfigs', 'hardwareLinks.values', 'appliedHardwareSets'])
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'duplicates' => 'required|array|min:1|max:50',
            // Each copy is its own configuration with its own single door tag.
            'duplicates.*.door_tags' => 'required|array|size:1',
            'duplicates.*.door_tags.*' => ['required', 'string', 'max:50', 'not_regex:/,/'],
            'duplicates.*.overrides' => 'nullable|array',
            'duplicates.*.overrides.opening_specs' => 'nullable|array',
            'duplicates.*.overrides.frame_config' => 'nullable|array',
            'duplicates.*.overrides.door_config' => 'nullable|array',
            'link' => 'nullable|boolean',
        ], [
            'duplicates.*.door_tags.size' => 'Each copy takes exactly one door tag. Add one row per tag.',
            'duplicates.*.door_tags.*.not_regex' => 'Enter a single door tag per copy (no commas).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $allTags = collect($request->duplicates)->pluck('door_tags')->flatten()->all();
        $conflicts = $this->conflictingDoorTags($source->business_job_id, $allTags);
        if (! empty($conflicts)) {
            $reason = 'Door tag(s) '.implode(', ', $conflicts).' already belong to another configuration on this job.';

            return response()->json([
                'message' => $reason,
                'errors' => ['duplicates' => [$reason]],
            ], 422);
        }

        $groupId = null;
        if ($request->boolean('link')) {
            $groupId = $source->duplicate_group_id ?: (string) \Illuminate\Support\Str::uuid();
        }

        $created = [];

        DB::beginTransaction();

        try {
            if ($groupId && ! $source->duplicate_group_id) {
                $source->duplicate_group_id = $groupId;
                $source->save();
            }

            foreach ($request->duplicates as $entry) {
                $overrides = $entry['overrides'] ?? [];

                $new = DoorFrameConfiguration::create([
                    'business_job_id' => $source->business_job_id,
                    'job_scope' => $source->job_scope,
                    'quantity' => count($entry['door_tags']),
                    'duplicate_group_id' => $groupId,
                    'status' => 'draft',
                    'notes' => $source->notes,
                    'cutflow_include_frame' => $source->cutflow_include_frame,
                    'cutflow_include_door' => $source->cutflow_include_door,
                    'created_by_id' => auth()->id(),
                ]);

                foreach ($entry['door_tags'] as $tag) {
                    DoorFrameConfigurationDoor::create(['configuration_id' => $new->id, 'door_tag' => $tag]);
                }

                if ($source->openingSpecs) {
                    DoorFrameOpeningSpec::create(array_merge(
                        $source->openingSpecs->only(array_diff($source->openingSpecs->getFillable(), ['configuration_id'])),
                        $overrides['opening_specs'] ?? [],
                        ['configuration_id' => $new->id]
                    ));
                }

                if ($source->includesFrame() && $source->frameConfig) {
                    DoorFrameFrameConfig::create(array_merge(
                        $source->frameConfig->only([
                            'frame_system_product_id', 'frame_series_id', 'glazing',
                            'has_transom', 'has_threshold', 'transom_glazing', 'total_frame_height',
                        ]),
                        $overrides['frame_config'] ?? [],
                        ['configuration_id' => $new->id]
                    ));
                }

                if ($source->includesDoor()) {
                    // A copy takes one door tag, so a merged pair (one config per leaf) copies as a plain pair
                    // built from the active leaf's door config.
                    $doorConfigsToCopy = $source->isMergedPair() ? $source->doorConfigs->where('leaf', 'active') : $source->doorConfigs;
                    foreach ($doorConfigsToCopy as $dc) {
                        DoorFrameDoorConfig::create(array_merge(
                            $dc->only(array_diff($dc->getFillable(), ['configuration_id', 'leaf'])),
                            $overrides['door_config'] ?? [],
                            ['configuration_id' => $new->id]
                        ));
                    }
                }

                foreach ($source->hardwareLinks as $link) {
                    $newLink = ConfiguratorHwlibLink::create([
                        'configuration_id' => $new->id,
                        'item_id' => $link->item_id,
                        'source_set_id' => $link->source_set_id,
                        'quantity' => $link->quantity,
                        'notes' => $link->notes,
                        'series' => $link->series,
                        'leaf' => $link->leaf,
                        'backer_manufacturer' => $link->backer_manufacturer,
                    ]);
                    foreach ($link->values as $v) {
                        ConfiguratorHwlibLinkValue::create([
                            'link_id' => $newLink->id,
                            'variable_id' => $v->variable_id,
                            'value_text' => $v->value_text,
                        ]);
                    }
                }

                // Keep the copies in sync with any hardware set the source follows.
                foreach ($source->appliedHardwareSets as $set) {
                    DB::table('door_frame_configuration_hwlib_sets')->insert([
                        'configuration_id' => $new->id, 'set_id' => $set->id,
                        'applied_at' => $set->pivot->applied_at, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }

                $created[] = $new;
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to duplicate configuration', [
                'source_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to duplicate configuration',
                'message' => $e->getMessage(),
            ], 500);
        }

        // Generate BOM immediately for each copy, same as the "always generate
        // on first run through" behavior — best-effort per config/section so
        // one missing piece (e.g. no hardware yet) never blocks the others.
        foreach ($created as $new) {
            $fresh = $new->fresh(['frameConfig', 'doorConfigs', 'openingSpecs', 'hardwareLinks']);

            $silent = new Request();

            try {
                if ($fresh->includesFrame() && $fresh->frameConfig) {
                    $this->generateFrameParts($silent, $fresh->id, $frameGen, $reservationBridge);
                }
            } catch (\Throwable $e) {
                Log::warning('Duplicate: failed to generate frame parts', ['config_id' => $fresh->id, 'message' => $e->getMessage()]);
            }

            try {
                if ($fresh->includesDoor() && $fresh->doorConfigs->isNotEmpty()) {
                    $this->generateDoorParts($silent, $fresh->id, $doorGen, $reservationBridge);
                }
            } catch (\Throwable $e) {
                Log::warning('Duplicate: failed to generate door parts', ['config_id' => $fresh->id, 'message' => $e->getMessage()]);
            }

            try {
                if ($fresh->hardwareLinks->isNotEmpty()) {
                    $this->generateHardwareParts($silent, $fresh->id, $hwGen, $reservationBridge);
                }
            } catch (\Throwable $e) {
                Log::warning('Duplicate: failed to generate hardware parts', ['config_id' => $fresh->id, 'message' => $e->getMessage()]);
            }
        }

        Log::info('Configuration bulk-duplicated', [
            'source_id' => $id,
            'created_ids' => collect($created)->pluck('id'),
            'linked' => (bool) $groupId,
        ]);

        return response()->json([
            'message' => count($created).' configuration(s) duplicated',
            'configurations' => collect($created)->map(fn ($c) => [
                'id' => $c->id,
                'door_tags' => $c->fresh('doors')->doors->pluck('door_tag')->values(),
            ]),
        ], 201);
    }

    /**
     * Break the duplicate-group link — either just this configuration
     * (`scope: single`) or the whole group at once (`scope: all`). Used
     * right before saving an edit to a linked configuration, so a change
     * meant for just one copy never silently drifts unnoticed from siblings
     * that are still supposed to be identical.
     */
    public function unlink(Request $request, $id)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'scope' => 'required|in:single,all',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! $config->duplicate_group_id) {
            return response()->json(['message' => 'Configuration is not linked to any group.']);
        }

        if ($request->scope === 'all') {
            DoorFrameConfiguration::where('duplicate_group_id', $config->duplicate_group_id)
                ->update(['duplicate_group_id' => null]);
        } else {
            $config->update(['duplicate_group_id' => null]);
        }

        return response()->json(['message' => 'Configuration unlinked successfully']);
    }

    /** Opposite-hand single openings that can share a pair; LHR pairs with RHR, LH inswing with RH inswing. */
    private const MERGE_PARTNER_HAND = ['lhr' => 'rhr', 'rhr' => 'lhr', 'lh_inswing' => 'rh_inswing', 'rh_inswing' => 'lh_inswing'];

    /**
     * The hand a configuration must have to be merged with this one into a pair. A door with a hand set needs
     * its opposite; a door whose opening data has no hand yet is treated as the LHR leaf, so it needs an RHR.
     */
    private function mergePartnerHand(DoorFrameConfiguration $config): string
    {
        $own = $config->openingSpecs?->opening_type === 'single' ? $config->openingSpecs->hand_single : null;

        return self::MERGE_PARTNER_HAND[$own] ?? 'rhr';
    }

    /**
     * Merge another configuration into this one as the second leaf of a pair. For the rare pair whose
     * leaves carry unique tags (1403 + 1409) and so were imported as two configurations. The opening becomes a
     * pair and each leaf keeps its own door config and door tag (Door 1 = active leaf, Door 2 = inactive), so both
     * can be edited. The two must be opposite hands — the one merged in must be the partner of this one's hand
     * (RHR when this opening has no hand set yet). Parts must be regenerated afterwards.
     */
    public function mergePair(Request $request, $id, \App\Services\Configurator\ElevationConfigurationMatcher $matcher)
    {
        $data = $request->validate(['source_id' => 'required|integer|exists:door_frame_configurations,id']);

        $target = DoorFrameConfiguration::with(['doors', 'openingSpecs', 'doorConfigs'])->findOrFail($id);
        $source = DoorFrameConfiguration::with(['doors', 'businessJob', 'openingSpecs', 'doorConfigs'])->findOrFail($data['source_id']);

        $required = $this->mergePartnerHand($target);
        $sourceHand = $source->openingSpecs?->opening_type === 'single' ? $source->openingSpecs->hand_single : null;
        $labels = DoorFrameOpeningSpec::$handSingleOptions;

        $problem = match (true) {
            $source->id === $target->id => 'Pick a different configuration to merge.',
            $source->business_job_id !== $target->business_job_id => 'Both configurations must be on the same job.',
            ! $target->canEdit() || ! $source->canEdit() => 'Both configurations must be editable (draft, reserved or on hold). Un-release first.',
            ! $target->includesDoor() || ! $source->includesDoor() => 'Both configurations must include a door.',
            ! $target->includesFrame() => 'This configuration has no frame to share. Merge into the one that has the frame.',
            (bool) ($target->duplicate_group_id || $source->duplicate_group_id) => 'Unlink these from their duplicate group first.',
            $target->isMergedPair() || $source->isMergedPair() => 'One of these is already a merged pair.',
            $target->openingSpecs?->opening_type === 'pair' || $source->openingSpecs?->opening_type === 'pair' => 'Both configurations must be single doors — a pair opening already covers both leaves.',
            $target->doors->count() !== 1 || $source->doors->count() !== 1 => 'Each configuration must have exactly one door tag to become a leaf.',
            $sourceHand !== $required => 'A pair needs opposite hands: merge a '.($labels[$required] ?? $required).' door into this one'
                .($sourceHand ? ' (the one selected is '.($labels[$sourceHand] ?? $sourceHand).').' : ' (the one selected has no hand set on its Opening tab).'),
            default => null,
        };
        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }

        $wasReserved = $source->status === 'reserved';
        $targetHand = $target->openingSpecs?->opening_type === 'single' ? $target->openingSpecs->hand_single : null;
        // RHR Active is the default pair hand, so the right-hand leaf is Door 1 / active.
        $targetIsActive = str_starts_with($targetHand ?? 'lhr', 'r');
        $targetLeaf = $targetIsActive ? 'active' : 'inactive';
        $sourceLeaf = $targetIsActive ? 'inactive' : 'active';

        DB::transaction(function () use ($target, $source, $wasReserved, $targetLeaf, $sourceLeaf) {
            if ($wasReserved) {
                $source->update(['status' => 'draft', 'job_reservation_id' => null]);
            }

            // ---- Opening: becomes a pair ----
            // A target with no opening data yet starts from the other leaf's (height, finish, hinging...).
            $specs = $target->openingSpecs
                ?: ($source->openingSpecs ? $source->openingSpecs->replicate() : new DoorFrameOpeningSpec);
            $widths = [(float) $target->openingSpecs?->door_opening_width, (float) $source->openingSpecs?->door_opening_width];
            $specs->fill([
                'opening_type' => 'pair',
                'hand_single' => null,
                'hand_pair' => $specs->hand_pair ?: 'rhr_active',
            ]);
            // Two single leaves make a pair of their combined width; one known width is a leaf, so double it.
            $known = array_values(array_filter($widths));
            if ($known) {
                $specs->door_opening_width = count($known) === 2 ? array_sum($known) : $known[0] * 2;
            }
            // Different widths make an unequal pair; each door keeps its own size.
            [$targetWidth, $sourceWidth] = $widths;
            $specs->active_leaf_width = $targetWidth && $sourceWidth && abs($targetWidth - $sourceWidth) > 0.0001
                ? ($targetLeaf === 'active' ? $targetWidth : $sourceWidth)
                : null;
            $specs->configuration_id = $target->id;
            $specs->save();
            $handing = $specs->deriveDoorHanding();

            // ---- Door tags and door configs: one per leaf ----
            $target->doors->first()->update(['leaf' => $targetLeaf]);
            $source->doors->first()->update(['configuration_id' => $target->id, 'leaf' => $sourceLeaf]);

            $targetDoorConfig = $target->doorConfigs->first();
            $sourceDoorConfig = $source->doorConfigs->first();
            $targetDoorConfig?->update(['leaf' => $targetLeaf, 'handing' => $handing]);
            $sourceDoorConfig?->update(['configuration_id' => $target->id, 'leaf' => $sourceLeaf, 'handing' => $handing]);
            // Only one side was configured: give the other the same settings to start from.
            if ($targetDoorConfig && ! $sourceDoorConfig) {
                $targetDoorConfig->replicate()->fill(['leaf' => $sourceLeaf])->save();
            } elseif ($sourceDoorConfig && ! $targetDoorConfig) {
                $sourceDoorConfig->replicate()->fill(['leaf' => $targetLeaf])->save();
            }

            // ---- Hardware: each side's links belong to its leaf; generated parts are rebuilt ----
            $target->hardwareLinks()->update(['leaf' => $targetLeaf]);
            $moved = $source->hardwareLinks()->get();
            foreach ($moved as $link) {
                $clash = $target->hardwareLinks()->where('item_id', $link->item_id)->where('leaf', $sourceLeaf)->exists();
                $clash ? $link->delete() : $link->update(['configuration_id' => $target->id, 'leaf' => $sourceLeaf]);
            }
            $target->appliedHardwareSets()->syncWithoutDetaching($source->appliedHardwareSets()->pluck('configurator_hwlib_sets.id')->all());
            $target->hardwareParts()->where('is_auto_generated', true)->delete();
            $source->hardwareParts()->where('is_auto_generated', false)->update(['configuration_id' => $target->id]);

            \App\Models\FdWoElevation::where('door_frame_configuration_id', $source->id)
                ->update(['door_frame_configuration_id' => $target->id]);

            if (! $target->work_order_id && $source->work_order_id) {
                $target->work_order_id = $source->work_order_id;
            }
            // One opening of two leaves: quantity counts openings, not leaves.
            $target->quantity = 1;
            $target->save();

            $source->unsetRelation('doors');
            $source->delete();

            if ($wasReserved || $target->status === 'reserved') {
                app(\App\Services\Configurator\ConfigurationReservationBridge::class)->syncJob($target->businessJob, auth()->user());
            }
        });

        $warnings = [];
        try {
            $sync = $matcher->syncElevationsForConfiguration($target->fresh(['doors', 'openingSpecs', 'workOrder']));
            foreach ($sync['orphaned'] as $orphan) {
                $warnings[] = "Elevation \"{$orphan->elevation_tag}\" no longer matches this opening — review it on the work order.";
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to sync elevations after merge', ['config_id' => $target->id, 'message' => $e->getMessage()]);
        }

        Log::info('Configurations merged as pair', ['target_id' => $target->id, 'source_id' => $source->id, 'by' => auth()->id()]);

        return response()->json(['message' => 'Merged as a pair. Edit Door 1 and Door 2, then regenerate the frame, door and hardware parts.', 'warnings' => $warnings]);
    }

    /**
     * Update opening specifications (Step 1)
     */
    public function updateOpeningSpecs(Request $request, $id, \App\Services\Configurator\ElevationConfigurationMatcher $matcher)
    {
        try {
            $config = DoorFrameConfiguration::findOrFail($id);

            if (! $config->canEdit()) {
                return response()->json([
                    'error' => 'Cannot edit configuration',
                    'message' => 'Configuration is not in editable status',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'job_scope' => 'nullable|in:door_and_frame,frame_only,door_only',
                'opening_type' => 'required|in:single,pair',
                'hand_single' => 'nullable|required_if:opening_type,single|in:lh_inswing,rh_inswing,lhr,rhr',
                'hand_pair' => 'nullable|required_if:opening_type,pair|in:rhr_active,lhra_active',
                'door_opening_width' => 'required|numeric|min:0|max:999.99',
                'door_opening_height' => 'required|numeric|min:0|max:999.99',
                // Pairs only: the active leaf's share of the width. Empty means equal leaves.
                'active_leaf_width' => 'nullable|numeric|gt:0|lt:door_opening_width',
                'hinging' => 'required|in:continuous,butt,pivot_offset,pivot_center',
                'opening_angle' => 'nullable|integer|in:'.implode(',', DoorFrameOpeningSpec::$openingAngleOptions),
                'opening_angle_inactive' => 'nullable|integer|in:'.implode(',', DoorFrameOpeningSpec::$openingAngleOptions),
                'butt_hinge_count' => 'nullable|required_if:hinging,butt|integer|min:2|max:20',
                'hinge_spacing_standard_id' => 'nullable|required_if:hinging,butt|exists:configurator_hinge_spacing_standards,id',
                'finish' => 'required|in:c2,db,bl',
                'glazing' => 'nullable|string|exists:configurator_glass_specs,thickness',
                'manufacturer' => 'nullable|in:'.implode(',', \App\Services\Configurator\BackerSelection::MANUFACTURERS),
                'backer_manufacturer' => ['nullable', \Illuminate\Validation\Rule::in(\App\Services\Configurator\BackerSelection::BACKER_CHOICES)],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            if ($request->opening_type !== 'pair' && $config->isMergedPair()) {
                return response()->json([
                    'message' => 'This opening is a merged pair (Door 1 / Door 2). It has to stay a pair.',
                ], 422);
            }

            DB::beginTransaction();

            DoorFrameOpeningSpec::updateOrCreate(
                ['configuration_id' => $config->id],
                [
                    'opening_type' => $request->opening_type,
                    'hand_single' => $request->opening_type === 'single' ? $request->hand_single : null,
                    'hand_pair' => $request->opening_type === 'pair' ? $request->hand_pair : null,
                    'door_opening_width' => $request->door_opening_width,
                    'door_opening_height' => $request->door_opening_height,
                    'hinging' => $request->hinging,
                    'opening_angle' => $request->opening_angle ?? 90,
                    'opening_angle_inactive' => $request->opening_type === 'pair' ? $request->opening_angle_inactive : null,
                    'butt_hinge_count' => $request->hinging === 'butt' ? $request->butt_hinge_count : null,
                    'hinge_spacing_standard_id' => $request->hinging === 'butt' ? $request->hinge_spacing_standard_id : null,
                    'finish' => $request->finish,
                    'glazing' => $request->glazing,
                    // Left alone unless sent, so other callers of this endpoint don't reset them.
                ] + $request->only(['manufacturer', 'backer_manufacturer', 'active_leaf_width'])
            );
            // A new total width can't leave an old active leaf as wide as the whole opening.
            $specs = $config->openingSpecs()->first();
            if ($specs->active_leaf_width !== null && (float) $specs->active_leaf_width >= (float) $specs->door_opening_width) {
                DB::rollBack();

                return response()->json(['message' => 'The active leaf is as wide as the whole opening or wider — correct the leaf widths.'], 422);
            }

            // Opening degree drives the overhead stop matrix for both the door and the frame; keep the door
            // config rows (which are not rebuilt on an opening save) in step.
            $inactiveAngle = $request->opening_type === 'pair' ? $request->opening_angle_inactive : null;
            $config->doorConfigs()->update(['opening_angle' => $request->opening_angle ?? 90]);
            if ($inactiveAngle) {
                $config->doorConfigs()->where('leaf', 'inactive')->update(['opening_angle' => $inactiveAngle]);
            }

            $scopeChanged = $request->filled('job_scope') && $request->job_scope !== $config->job_scope;
            if ($scopeChanged) {
                $config->job_scope = $request->job_scope;
                $config->save();
            }

            DB::commit();

            $config->load('openingSpecs.hingeSpacingStandard');

            // Scope/pair-vs-single may have changed which elevations this opening
            // needs. Best-effort, mirroring the pattern used on release(): a config
            // not yet tied to a work order is a no-op inside syncElevationsForConfiguration(),
            // and elevations that no longer fit are never deleted — only warned about.
            $warnings = [];
            if ($scopeChanged) {
                try {
                    $sync = $matcher->syncElevationsForConfiguration($config);
                    foreach ($sync['orphaned'] as $orphan) {
                        $warnings[] = "Elevation \"{$orphan->elevation_tag}\" no longer matches this opening's scope — review it on the work order.";
                    }
                } catch (\Throwable $e) {
                    Log::warning('Failed to sync elevations after opening spec change', [
                        'config_id' => $id,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'message' => 'Opening specifications saved successfully',
                'opening_specs' => $this->formatOpeningSpecs($config->openingSpecs),
                'warnings' => $warnings,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update opening specs', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update opening specifications',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update frame configuration (Step 2)
     */
    public function updateFrameConfig(Request $request, $id)
    {
        try {
            $config = DoorFrameConfiguration::findOrFail($id);

            if (! $config->includesFrame()) {
                return response()->json([
                    'error' => 'Invalid operation',
                    'message' => 'Job scope does not include frame',
                ], 422);
            }

            if (! $config->canEditFrame()) {
                return response()->json([
                    'error' => 'Cannot edit configuration',
                    'message' => 'Configuration is not in editable status',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'frame_series_id' => 'required|exists:configurator_frame_series,id',
                'has_transom' => 'required|boolean',
                'has_threshold' => 'required|boolean',
                'transom_glazing' => 'nullable|required_if:has_transom,true|in:0.25,0.5,1.0',
                'total_frame_height' => 'nullable|required_if:has_transom,true|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            $frameConfig = DoorFrameFrameConfig::updateOrCreate(
                ['configuration_id' => $config->id],
                [
                    'frame_series_id' => $request->frame_series_id,
                    'has_transom' => $request->has_transom,
                    'has_threshold' => $request->has_threshold,
                    'transom_glazing' => $request->has_transom ? $request->transom_glazing : null,
                    'total_frame_height' => $request->has_transom ? $request->total_frame_height : null,
                ]
            );

            DB::commit();

            $frameConfig->load('frameSeries.frameSystem');

            return response()->json([
                'message' => 'Frame configuration saved successfully',
                'frame_config' => $this->formatFrameConfig($frameConfig),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update frame config', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update frame configuration',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update frame parts
     */
    public function updateFrameParts(Request $request, $id)
    {
        try {
            $config = DoorFrameConfiguration::with('frameConfig')->findOrFail($id);

            if (! $config->frameConfig) {
                return response()->json([
                    'error' => 'Frame configuration not found',
                    'message' => 'Please configure frame settings first',
                ], 422);
            }

            if (! $config->canEditFrame()) {
                return response()->json([
                    'error' => 'Cannot edit configuration',
                    'message' => 'Configuration is not in editable status',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'parts' => 'required|array',
                'parts.*.part_label' => 'required|string',
                'parts.*.product_id' => 'required|exists:products,id',
                'parts.*.calculated_length' => 'nullable|numeric',
                'parts.*.quantity' => 'nullable|numeric|min:0',
                'parts.*.unit_type' => 'nullable|in:length,qty',
                'parts.*.sort_order' => 'nullable|integer',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            // Delete existing manually-entered parts; auto-generated ones are managed via /generate-parts
            DoorFrameFramePart::where('frame_config_id', $config->frameConfig->id)
                ->where('is_auto_generated', false)
                ->delete();

            foreach ($request->parts as $index => $partData) {
                DoorFrameFramePart::create([
                    'frame_config_id' => $config->frameConfig->id,
                    'part_label' => $partData['part_label'],
                    'product_id' => $partData['product_id'],
                    'calculated_length' => $partData['calculated_length'] ?? null,
                    'quantity' => $partData['quantity'] ?? 1,
                    'unit_type' => $partData['unit_type'] ?? 'length',
                    'source_type' => 'manual',
                    'is_auto_generated' => false,
                    'sort_order' => $partData['sort_order'] ?? $index,
                ]);
            }

            DB::commit();

            $config->frameConfig->load('parts.product');

            return response()->json([
                'message' => 'Frame parts saved successfully',
                'parts' => $config->frameConfig->parts->map(fn ($p) => $this->formatPart($p)),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update frame parts', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update frame parts',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Auto-generate frame parts (extrusions, components, fasteners) from the
     * selected catalog frame series. Replaces previously auto-generated rows;
     * manually-added rows are left untouched.
     */
    public function generateFrameParts(Request $request, $id, FrameBomGenerator $generator, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with(['frameConfig', 'openingSpecs'])->findOrFail($id);

        if (! $config->canEditFrame()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        try {
            $result = $generator->generate($config);
        } catch (RuntimeException $e) {
            return response()->json([
                'error' => 'Cannot generate parts',
                'message' => $e->getMessage(),
            ], 422);
        }

        // A dry run for the "save and continue" flow to diff against what's
        // currently saved before silently overwriting a manually-tweaked BOM.
        if ($request->boolean('preview')) {
            return response()->json([
                'preview' => true,
                'parts' => collect($result['rows'])->map(fn ($r) => $this->formatPreviewRow($r)),
                'warnings' => $result['warnings'],
            ]);
        }

        DB::beginTransaction();

        try {
            DoorFrameFramePart::where('frame_config_id', $config->frameConfig->id)
                ->where('is_auto_generated', true)
                ->delete();

            foreach ($result['rows'] as $row) {
                $row['frame_config_id'] = $config->frameConfig->id;
                DoorFrameFramePart::create($row);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to generate frame parts', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to generate frame parts',
                'message' => $e->getMessage(),
            ], 500);
        }

        $config->frameConfig->load('parts.product');
        $this->storeRuleSignature($config, 'frame', $result['rows']);
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json([
            'message' => 'Frame parts generated successfully',
            'parts' => $config->frameConfig->parts->map(fn ($p) => $this->formatPart($p)),
            'warnings' => $result['warnings'],
        ]);
    }

    /**
     * Override a single generated (or manual) part's product / length / quantity.
     */
    public function updateFramePart(Request $request, $id, $partId, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with('frameConfig')->findOrFail($id);

        if (! $config->canEditFrame()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $part = DoorFrameFramePart::where('frame_config_id', $config->frameConfig?->id)
            ->findOrFail($partId);

        $validator = Validator::make($request->all(), [
            'product_id' => 'sometimes|exists:products,id',
            'calculated_length' => 'sometimes|nullable|numeric',
            'quantity' => 'sometimes|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $part->fill($validator->validated());
        $productChanged = $part->isDirty('product_id');
        $part->save();

        if ($productChanged && $part->source_type === 'profile') {
            $this->recalculateFrameDimensions($config, $part);
        }

        $part->load('product');
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json([
            'message' => 'Part updated successfully',
            'part' => $this->formatPart($part),
        ]);
    }

    /**
     * After a profile part is swapped for a different extrusion, re-derive the lengths/quantities of
     * the other generated parts that depend on its section height (e.g. jamb lengths follow the head's
     * height). The swapped part itself keeps whatever the user entered.
     */
    private function recalculateFrameDimensions(DoorFrameConfiguration $config, DoorFrameFramePart $swapped): void
    {
        $config->load(['frameConfig', 'openingSpecs']);

        try {
            $result = app(FrameBomGenerator::class)->generate($config, honorSwaps: true);
        } catch (RuntimeException $e) {
            return;
        }

        $existing = DoorFrameFramePart::where('frame_config_id', $config->frameConfig->id)
            ->where('is_auto_generated', true)->where('id', '!=', $swapped->id)->get();

        foreach ($result['rows'] as $row) {
            $match = $existing->first(fn ($p) => $p->sort_order === $row['sort_order']
                && $p->part_label === $row['part_label'] && $p->source_type === $row['source_type']);
            if ($match) {
                $match->update(['calculated_length' => $row['calculated_length'], 'quantity' => $row['quantity']]);
            }
        }
    }

    /**
     * Remove a single part (manual rows only — auto-generated rows should be
     * removed by adjusting the catalog and re-running generateFrameParts).
     */
    public function destroyFramePart($id, $partId, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with('frameConfig')->findOrFail($id);

        if (! $config->canEditFrame()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $part = DoorFrameFramePart::where('frame_config_id', $config->frameConfig?->id)
            ->findOrFail($partId);

        if ($part->is_auto_generated) {
            return response()->json([
                'error' => 'Cannot delete part',
                'message' => 'Auto-generated parts can only be removed by adjusting the catalog and regenerating.',
            ], 422);
        }

        $part->delete();
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json(['message' => 'Part removed successfully']);
    }

    /**
     * Update door configuration (Step 3)
     */
    public function updateDoorConfig(Request $request, $id)
    {
        try {
            $config = DoorFrameConfiguration::with('openingSpecs')->findOrFail($id);

            if (! $config->includesDoor()) {
                return response()->json([
                    'error' => 'Invalid operation',
                    'message' => 'Job scope does not include door',
                ], 422);
            }

            if (! $config->canEdit()) {
                return response()->json([
                    'error' => 'Cannot edit configuration',
                    'message' => 'Configuration is not in editable status',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'leaf' => 'nullable|in:active,inactive',
                'door_series' => 'required|in:STANDARD,THERMAL,MONUMENTAL',
                'stile_width' => 'required|string|exists:configurator_door_types,stile_name',
                'top_rail_label' => 'required|string',
                'bot_rail_label' => 'required|string',
                'mid_rail_label' => 'nullable|string',
                'mid_qty' => 'nullable|integer|min:0|max:2',
                'mid_loc1' => 'required_if:mid_qty,1,2|nullable|numeric',
                'mid_loc2' => 'required_if:mid_qty,2|nullable|numeric',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            // One door config per configuration — replaces any previous one. A merged pair has one per leaf,
            // so saving a leaf replaces only that leaf's row (and its parts, via the FK cascade).
            $leaf = $config->isMergedPair() ? $request->input('leaf') : null;
            if ($config->isMergedPair() && ! $leaf) {
                DB::rollBack();

                return response()->json(['message' => 'Pick which door (1 or 2) to save.'], 422);
            }
            DoorFrameDoorConfig::where('configuration_id', $config->id)
                ->when($leaf, fn ($q) => $q->where('leaf', $leaf))
                ->delete();

            // Handing/hinge type/glazing/bottom gap are driven by the Opening
            // tab (and the global gap settings) now, not re-entered here —
            // still mirrored onto the door config row so existing reads of
            // it (formatDoorConfig(), duplication) keep working unchanged.
            $doorConfig = DoorFrameDoorConfig::create([
                'configuration_id' => $config->id,
                'door_series' => $request->door_series,
                'stile_width' => $request->stile_width,
                'leaf_type' => 'single',
                'leaf' => $leaf,
                'handing' => $config->openingSpecs?->deriveDoorHanding(),
                'hinge_type' => $config->openingSpecs?->deriveHingeType(),
                'opening_angle' => $config->openingAngle($leaf),
                'bottom_gap' => \App\Models\ConfiguratorSetting::current()->bottom_gap,
                'top_rail_label' => $request->top_rail_label,
                'bot_rail_label' => $request->bot_rail_label,
                'mid_rail_label' => $request->mid_rail_label,
                'mid_qty' => $request->mid_qty ?? 0,
                'mid_loc1' => $request->mid_loc1,
                'mid_loc2' => $request->mid_loc2,
                'glazing' => $config->openingSpecs?->glazing,
            ]);

            // Merged pair: the other leaf starts as a copy so both exist (and the BOM can be built).
            if ($leaf && ! $config->doorConfigs()->where('leaf', $leaf === 'active' ? 'inactive' : 'active')->exists()) {
                $doorConfig->replicate()->fill(['leaf' => $leaf === 'active' ? 'inactive' : 'active'])->save();
            }

            DB::commit();

            return response()->json([
                'message' => 'Door configuration saved successfully',
                'door_config' => $this->formatDoorConfig($doorConfig),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update door config', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to update door configuration',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Auto-generate door parts (extrusions + hardware) from the catalog.
     * Replaces previously auto-generated rows; manually-added rows are untouched.
     */
    public function generateDoorParts(Request $request, $id, DoorBomGenerator $generator, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with(['doorConfigs', 'openingSpecs'])->findOrFail($id);

        if (! $config->canEdit()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $doorConfig = $config->doorConfigs->first();
        if (! $doorConfig) {
            return response()->json([
                'error' => 'Cannot generate parts',
                'message' => 'Door configuration not found. Please configure door settings first.',
            ], 422);
        }

        try {
            $result = $generator->generate($config);
        } catch (RuntimeException $e) {
            return response()->json([
                'error' => 'Cannot generate parts',
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($request->boolean('preview')) {
            return response()->json([
                'preview' => true,
                'parts' => collect($result['rows'])->map(fn ($r) => $this->formatPreviewRow($r)),
                'warnings' => $result['warnings'],
            ]);
        }

        DB::beginTransaction();

        try {
            // A merged pair stores each leaf's rows against its own door config.
            DoorFrameDoorPart::whereIn('door_config_id', $config->doorConfigs->pluck('id'))
                ->where('is_auto_generated', true)
                ->delete();

            DoorFrameDoorConfig::whereIn('id', $config->doorConfigs->pluck('id'))
                ->update(['parts_manufacturer' => (new \App\Services\Configurator\BackerSelection)->manufacturer($config)]);

            foreach ($result['rows'] as $row) {
                $leafConfig = isset($row['leaf']) ? $config->doorConfigs->firstWhere('leaf', $row['leaf']) : null;
                $row['leaf'] = $row['part_leaf'] ?? null;
                unset($row['part_leaf']);
                $row['door_config_id'] = ($leafConfig ?? $doorConfig)->id;
                DoorFrameDoorPart::create($row);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to generate door parts', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to generate door parts',
                'message' => $e->getMessage(),
            ], 500);
        }

        $config->load('doorConfigs.parts.product');
        $this->storeRuleSignature($config, 'door', $result['rows']);
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json([
            'message' => 'Door parts generated successfully',
            'parts' => $config->doorConfigs->flatMap(fn ($dc) => $dc->parts)->map(fn ($p) => $this->formatPart($p))->values(),
            'warnings' => $result['warnings'],
        ]);
    }

    /**
     * Override a single generated (or manual) door part's product / length / quantity.
     */
    public function updateDoorPart(Request $request, $id, $partId, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with('doorConfigs')->findOrFail($id);

        if (! $config->canEdit()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $doorConfigIds = $config->doorConfigs->pluck('id');
        $part = DoorFrameDoorPart::whereIn('door_config_id', $doorConfigIds)->findOrFail($partId);

        $validator = Validator::make($request->all(), [
            'product_id' => 'sometimes|exists:products,id',
            'calculated_length' => 'sometimes|nullable|numeric',
            'quantity' => 'sometimes|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $part->fill($validator->validated());
        $part->save();
        $part->load('product');
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json([
            'message' => 'Part updated successfully',
            'part' => $this->formatPart($part),
        ]);
    }

    /**
     * Remove a single manual door part row.
     */
    public function destroyDoorPart($id, $partId, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with('doorConfigs')->findOrFail($id);

        if (! $config->canEdit()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $doorConfigIds = $config->doorConfigs->pluck('id');
        $part = DoorFrameDoorPart::whereIn('door_config_id', $doorConfigIds)->findOrFail($partId);

        if ($part->is_auto_generated) {
            return response()->json([
                'error' => 'Cannot delete part',
                'message' => 'Auto-generated parts can only be removed by adjusting the catalog and regenerating.',
            ], 422);
        }

        $part->delete();
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json(['message' => 'Part removed successfully']);
    }

    /**
     * Release configuration to production
     */
    public function release(
        $id,
        \App\Services\Configurator\ElevationConfigurationMatcher $matcher,
        \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge
    ) {
        try {
            $config = DoorFrameConfiguration::with([
                'openingSpecs',
                'frameConfig',
                'doorConfigs',
                'doors',
            ])->findOrFail($id);

            if (! in_array($config->status, ['draft', 'reserved', 'pre_released', 'cut_released'])) {
                return response()->json([
                    'error' => 'Invalid status',
                    'message' => 'Only draft, reserved, pre-released or cut-released configurations can be released',
                ], 422);
            }

            $errors = $config->getValidationErrors();
            if (! empty($errors)) {
                return response()->json([
                    'error' => 'Configuration incomplete',
                    'message' => 'Please complete all required sections',
                    'validation_errors' => $errors,
                ], 422);
            }

            // Release locks the configuration and hands the paper to the shop, so the two
            // attestations fab_utils asked for are required, not optional.
            if (! request()->boolean('confirm_dimensions') || ! request()->boolean('confirm_hardware')) {
                return response()->json([
                    'error' => 'Confirmation required',
                    'message' => 'Confirm that all dimensions are up to date and all hardware has been added before releasing.',
                ], 422);
            }

            $preflight = $this->releasePreflightData($config);
            if (! empty($preflight['blockers'])) {
                return response()->json([
                    'error' => 'Cannot release',
                    'message' => implode(' ', $preflight['blockers']),
                    'blockers' => $preflight['blockers'],
                ], 422);
            }

            // A configuration built ahead of production scheduling may not have
            // a work order yet — try to pick one up now, in case one has since
            // been created (going-forward matching normally handles this from
            // the elevation side, but this covers the reverse timing too). Do
            // this before the work-order gate below, since a successful match
            // here is what lets release proceed.
            $workOrder = null;
            try {
                $workOrder = $matcher->linkConfigurationToWorkOrder($config);
            } catch (\Throwable $e) {
                Log::warning('Failed to auto-link configuration to a work order on release', [
                    'config_id' => $id,
                    'message' => $e->getMessage(),
                ]);
            }

            if (! $config->work_order_id) {
                return response()->json([
                    'error' => 'No work order',
                    'message' => 'Configuration must be tied to a work order before it can be released.',
                ], 422);
            }
            if ($workOrder?->is_pre_release) {
                return response()->json([
                    'error' => 'No work order',
                    'message' => 'These doors are waiting on the pre-release work order — assign the opening to its work order before releasing it.',
                ], 422);
            }

            // Withheld cut lists (e.g. precut doors) can be set here for a straight release;
            // from "cut_released" the choice made then stands (it is already in CutFlow).
            if ($config->status !== 'cut_released') {
                $this->applyCutflowFlags($config);
            }

            $config->status = 'released';
            $config->save();

            // Commit the generated BOM against real inventory the same way
            // every other fulfillment path does. Best-effort: a config with
            // no parts generated yet (frame/door config saved but "Generate"
            // never clicked) shouldn't be blocked from releasing — it just
            // won't have a reservation until parts exist and this is re-run.
            // If the configuration was already "reserved", this syncs its
            // existing reservation rather than creating a second one.
            $reservation = null;
            try {
                $reservation = $reservationBridge->reserve($config, auth()->user())['reservation'];
            } catch (\Throwable $e) {
                Log::warning('Failed to auto-create job reservation on release', [
                    'config_id' => $id,
                    'message' => $e->getMessage(),
                ]);
            }

            // Push the work order's full released cut-list to CutFlow —
            // best-effort, same pattern as the reservation above. Exports the
            // *whole* work order (every released opening on it), not just
            // this configuration, since CutFlow's ingest merges/updates one
            // CutJob per work order rather than one per opening.
            $cutFlowResult = null;
            try {
                $cutFlowResult = app(\App\Services\Configurator\CutFlowExportService::class)->exportWorkOrder($workOrder, $config);
            } catch (\Throwable $e) {
                Log::warning('Failed to export cut list to CutFlow on release', [
                    'config_id' => $id,
                    'work_order_id' => $workOrder?->id,
                    'message' => $e->getMessage(),
                ]);
            }

            Log::info('Configuration released', [
                'config_id' => $id,
                'released_by' => auth()->id(),
                'work_order_id' => $workOrder?->id,
                'job_reservation_id' => $reservation?->id,
                'cutflow_sent' => $cutFlowResult['sent'] ?? false,
            ]);

            return response()->json([
                'message' => 'Configuration released successfully',
                'configuration' => [
                    'id' => $config->id,
                    'status' => $config->status,
                    'status_label' => $config->status_label,
                    'work_order_id' => $config->work_order_id,
                    'work_order_release_token' => $workOrder?->release_token,
                    'job_reservation_id' => $reservation?->id,
                    'job_reservation_number' => $reservation?->reservation_id,
                    'cutflow_sent' => $cutFlowResult['sent'] ?? false,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to release configuration', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to release configuration',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Pre-release the doors: lock the opening sizes, door and hardware and send the doors to the shop
     * ahead of the work order that will carry the opening, so they can be cut, prepped and have their
     * hardware applied. The door rows go on the opening's work order when it already has one, else on
     * the job's pre-release holding work order until it is assigned to its own. Only the door cut list
     * goes to CutFlow (and only if asked); the frame stays editable until the normal release.
     */
    public function preRelease(
        Request $request,
        $id,
        \App\Services\Configurator\ElevationConfigurationMatcher $matcher,
        \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge,
        \App\Services\Configurator\CutFlowExportService $cutFlow
    ) {
        $config = DoorFrameConfiguration::with(['openingSpecs', 'frameConfig', 'doorConfigs', 'doors', 'workOrder'])->findOrFail($id);

        if (! in_array($config->status, ['draft', 'reserved'], true)) {
            return response()->json(['error' => 'Invalid status', 'message' => 'Only a draft or reserved opening can have its doors pre-released.'], 422);
        }
        if (! $config->includesDoor()) {
            return response()->json(['error' => 'No doors', 'message' => 'This opening has no doors to pre-release.'], 422);
        }
        if (! $request->boolean('confirm_dimensions') || ! $request->boolean('confirm_hardware')) {
            return response()->json([
                'error' => 'Confirmation required',
                'message' => 'Confirm that the door dimensions are final and all hardware has been added — both lock with the doors.',
            ], 422);
        }

        if ($request->has('cutflow_include_door')) {
            $config->cutflow_include_door = $request->boolean('cutflow_include_door');
        }

        $preflight = $this->releasePreflightData($config, 'pre');
        if (! empty($preflight['blockers'])) {
            return response()->json(['error' => 'Cannot pre-release', 'message' => implode(' ', $preflight['blockers']), 'blockers' => $preflight['blockers']], 422);
        }

        $config->refresh()->load(['doors', 'openingSpecs', 'workOrder']);
        if ($request->has('cutflow_include_door')) {
            $config->cutflow_include_door = $request->boolean('cutflow_include_door');
        }
        $workOrder = $config->workOrder && ! $config->workOrder->is_pre_release ? $config->workOrder : \App\Models\FdWorkOrder::preReleaseFor($config->business_job_id);

        DB::transaction(function () use ($config, $workOrder, $matcher) {
            $config->fill([
                'status' => 'pre_released',
                'work_order_id' => $workOrder->id,
                'pre_release_work_order_id' => $workOrder->id,
                'doors_pre_released_at' => now(),
            ])->save();
            $matcher->createPreReleaseElevations($config, $workOrder);
        });
        $workOrder->recalcDueDateFromElevations();

        try {
            $reservationBridge->reserve($config, auth()->user());
        } catch (\Throwable $e) {
            Log::warning('Failed to sync job reservation on pre-release', ['config_id' => $id, 'message' => $e->getMessage()]);
        }

        $cutFlowResult = null;
        if ($config->cutflow_include_door) {
            try {
                $cutFlowResult = $cutFlow->exportWorkOrder($workOrder);
            } catch (\Throwable $e) {
                Log::warning('Failed to export door cut list to CutFlow on pre-release', ['config_id' => $id, 'work_order_id' => $workOrder->id, 'message' => $e->getMessage()]);
            }
        }

        Log::info('Configuration doors pre-released', [
            'config_id' => $id,
            'released_by' => auth()->id(),
            'work_order_id' => $workOrder->id,
            'holding' => $workOrder->is_pre_release,
            'cutflow_sent' => $cutFlowResult['sent'] ?? false,
        ]);

        return response()->json([
            'message' => $workOrder->is_pre_release
                ? "Doors pre-released on {$workOrder->release_token}. Assign the opening to its work order once it is issued."
                : "Doors pre-released on {$workOrder->release_token}. The frame stays editable until the release.",
            'configuration' => [
                'id' => $config->id,
                'status' => $config->status,
                'status_label' => $config->status_label,
                'work_order_id' => $workOrder->id,
                'work_order_release_token' => $workOrder->release_token,
                'cutflow_sent' => $cutFlowResult['sent'] ?? false,
            ],
        ]);
    }

    /**
     * Undo a pre-release (e.g. done by mistake): the opening goes back to reserved/draft. Refused once
     * any of its doors has been cut or has work logged. Rows made for it on the holding work order and
     * its lines on the pre-release cut list are removed.
     */
    public function undoPreRelease($id, \App\Services\Configurator\CutFlowExportService $cutFlow)
    {
        $config = DoorFrameConfiguration::with(['workOrder', 'preReleaseWorkOrder', 'businessJob', 'doors'])->findOrFail($id);

        if ($config->status !== 'pre_released') {
            return response()->json(['error' => 'Invalid status', 'message' => 'Only a pre-released opening can have its pre-release undone.'], 422);
        }

        $rows = \App\Models\FdWoElevation::where('door_frame_configuration_id', $config->id)
            ->where('work_order_id', $config->work_order_id)->with(['elevationType', 'stages'])->get();
        $started = $rows->filter(fn ($e) => $e->date_completed
            || $e->stages->contains(fn ($s) => in_array($s->status, ['in_progress', 'complete', 'blocked'], true)));
        if ($started->isNotEmpty()) {
            return response()->json([
                'error' => 'Work has started',
                'message' => 'Production has started on '.$started->pluck('elevation_tag')->unique()->implode(', ').', so the pre-release can no longer be undone.',
            ], 422);
        }

        try {
            DB::transaction(function () use ($config, $rows, $cutFlow) {
                $cutFlow->removePreReleasedDoors($config);
                $onHolding = (bool) $config->workOrder?->is_pre_release;
                if ($onHolding) {
                    $rows->each->delete();
                }
                $config->fill([
                    'status' => $config->inventory_reserved ? 'reserved' : 'draft',
                    'work_order_id' => $onHolding ? null : $config->work_order_id,
                    'pre_release_work_order_id' => null,
                    'doors_pre_released_at' => null,
                ])->save();
            });
        } catch (RuntimeException $e) {
            return response()->json(['error' => 'Cannot undo', 'message' => $e->getMessage()], 422);
        }

        try {
            app(\App\Services\Configurator\ConfigurationReservationBridge::class)->syncJob($config->businessJob, auth()->user());
        } catch (\Throwable $e) {
            Log::warning('Failed to resync reservation after undoing a pre-release', ['config_id' => $config->id, 'message' => $e->getMessage()]);
        }

        return response()->json([
            'message' => 'Pre-release undone — the opening is editable again.',
            'configuration' => ['id' => $config->id, 'status' => $config->status, 'status_label' => $config->status_label],
        ]);
    }

    /**
     * Move pre-released doors waiting on the job's holding work order onto the work order now issued
     * for the opening (the same as attaching them from that work order's Door Schedule).
     */
    public function assignWorkOrder(Request $request, $id, \App\Services\Configurator\ElevationConfigurationMatcher $matcher)
    {
        $data = $request->validate(['work_order_id' => 'required|integer|exists:fd_work_orders,id']);
        $config = DoorFrameConfiguration::with(['workOrder', 'doors', 'openingSpecs'])->findOrFail($id);
        $target = \App\Models\FdWorkOrder::findOrFail($data['work_order_id']);
        $holding = $config->workOrder;

        try {
            $matcher->assignPreRelease($config, $target);
        } catch (RuntimeException $e) {
            return response()->json(['error' => 'Cannot assign', 'message' => $e->getMessage()], 422);
        }

        $holding?->recalcDueDateFromElevations();
        $target->recalcDueDateFromElevations();
        \App\Models\FdWorkOrder::resequencePriorities();

        return response()->json([
            'message' => "Assigned to {$target->release_token}. Release the opening when the frame is ready.",
            'configuration' => ['id' => $config->id, 'status' => $config->status, 'work_order_id' => $target->id, 'work_order_release_token' => $target->release_token],
        ]);
    }

    /**
     * Read the "send frame / send door to CutFlow" choices from the request (each defaults to
     * whatever is already stored) and set them on the configuration; the caller saves.
     */
    private function applyCutflowFlags(DoorFrameConfiguration $config): void
    {
        foreach (['cutflow_include_frame', 'cutflow_include_door'] as $flag) {
            // Pre-released doors already went out on their own list; that choice stands.
            if ($flag === 'cutflow_include_door' && $config->doorsPreReleased()) {
                continue;
            }
            if (request()->has($flag)) {
                $config->{$flag} = request()->boolean($flag);
            }
        }
    }

    /**
     * Release to CutFlow only: sends the cut list so cutting can start after validation, locks the
     * opening/frame/door (their cut data has gone out), but leaves hardware editable until the
     * full release. Honors the frame/door withhold flags.
     */
    public function cutRelease(
        Request $request,
        $id,
        \App\Services\Configurator\ElevationConfigurationMatcher $matcher,
        \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge
    ) {
        $config = DoorFrameConfiguration::with(['openingSpecs', 'frameConfig', 'doorConfigs', 'doors'])->findOrFail($id);

        if (! in_array($config->status, ['draft', 'reserved', 'pre_released'], true)) {
            return response()->json([
                'error' => 'Invalid status',
                'message' => 'Only draft, reserved or pre-released configurations can be released to CutFlow.',
            ], 422);
        }

        if (! $request->boolean('confirm_dimensions')) {
            return response()->json([
                'error' => 'Confirmation required',
                'message' => 'Confirm that all dimensions are up to date before releasing to CutFlow.',
            ], 422);
        }

        $this->applyCutflowFlags($config);
        if ($config->doorsPreReleased() && ! ($config->includesFrame() && $config->cutflow_include_frame)) {
            return response()->json([
                'error' => 'Nothing to send',
                'message' => 'The doors were already sent when they were pre-released, and there is no frame cut list to send.',
            ], 422);
        }
        if (! $config->cutflow_include_frame && ! $config->cutflow_include_door) {
            return response()->json([
                'error' => 'Nothing to send',
                'message' => 'Both the frame and door cut lists are withheld — leave at least one to send, or release the opening without CutFlow.',
            ], 422);
        }

        $preflight = $this->releasePreflightData($config, 'cut');
        if (! empty($preflight['blockers'])) {
            return response()->json([
                'error' => 'Cannot release',
                'message' => implode(' ', $preflight['blockers']),
                'blockers' => $preflight['blockers'],
            ], 422);
        }

        $workOrder = $config->workOrder;
        if (! $workOrder || $workOrder->is_pre_release) {
            return response()->json([
                'error' => 'No work order',
                'message' => 'Configuration must be tied to its work order before it can be released to CutFlow.',
            ], 422);
        }

        $config->status = 'cut_released';
        $config->save();

        $reservation = null;
        try {
            $reservation = $reservationBridge->reserve($config, auth()->user())['reservation'];
        } catch (\Throwable $e) {
            Log::warning('Failed to sync job reservation on cut release', ['config_id' => $id, 'message' => $e->getMessage()]);
        }

        $cutFlowResult = null;
        try {
            $cutFlowResult = app(\App\Services\Configurator\CutFlowExportService::class)->exportWorkOrder($workOrder, $config);
        } catch (\Throwable $e) {
            Log::warning('Failed to export cut list to CutFlow on cut release', ['config_id' => $id, 'work_order_id' => $workOrder->id, 'message' => $e->getMessage()]);
        }

        Log::info('Configuration released to CutFlow', [
            'config_id' => $id,
            'released_by' => auth()->id(),
            'work_order_id' => $workOrder->id,
            'cutflow_sent' => $cutFlowResult['sent'] ?? false,
            'include_frame' => $config->cutflow_include_frame,
            'include_door' => $config->cutflow_include_door,
        ]);

        return response()->json([
            'message' => 'Released to CutFlow. Hardware stays editable until the full release.',
            'configuration' => [
                'id' => $config->id,
                'status' => $config->status,
                'status_label' => $config->status_label,
                'work_order_id' => $config->work_order_id,
                'job_reservation_id' => $reservation?->id,
                'cutflow_sent' => $cutFlowResult['sent'] ?? false,
            ],
        ]);
    }

    /**
     * Change which cut lists (frame / door) go to CutFlow for a cut-released opening, then rebuild
     * the work order's generated lines to match. Refused once any cut has been logged.
     */
    public function updateCutflowOptions(Request $request, $id, \App\Services\Configurator\CutFlowExportService $cutFlow)
    {
        $config = DoorFrameConfiguration::with('workOrder')->findOrFail($id);

        if (! in_array($config->status, ['cut_released', 'released'], true)) {
            return response()->json(['error' => 'Invalid status', 'message' => 'The opening has not been released to CutFlow.'], 422);
        }

        $data = $request->validate([
            'cutflow_include_frame' => 'required|boolean',
            'cutflow_include_door' => 'required|boolean',
        ]);
        if ($config->doorsPreReleased()) {
            $data['cutflow_include_door'] = (bool) $config->cutflow_include_door; // went out with the pre-release
        }
        if (! $data['cutflow_include_frame'] && ! $data['cutflow_include_door']) {
            return response()->json(['error' => 'Nothing to send', 'message' => 'Leave at least one of the frame or door cut lists to send.'], 422);
        }

        $cut = $config->workOrder ? $cutFlow->statusFor($config) : null;
        if ($refused = $this->cutListRefusal($cut, $request, 'what it sends can no longer change')) {
            return $refused;
        }
        if ($cut && $cut['diverged'] && ! $request->boolean('confirm_discard_cut_edits')) {
            return response()->json([
                'error' => 'Confirmation required',
                'code' => 'cut_list_edits',
                'message' => 'The work order\'s cut list has hand edits. Changing this rebuilds the generated lines and discards edits to them.',
            ], 422);
        }

        DB::transaction(function () use ($config, $data, $cut, $cutFlow) {
            $config->update($data);
            if ($config->workOrder) {
                $cut['cut_started'] ? $cutFlow->refreshOpening($config) : $cutFlow->rebuildWorkOrder($config->workOrder, (int) $config->cutflow_supplement);
            }
        });

        // Withheld sections reserve nothing of their own, so the job's reservation follows the flags.
        try {
            app(\App\Services\Configurator\ConfigurationReservationBridge::class)->syncJob($config->businessJob, auth()->user());
        } catch (\Throwable $e) {
            Log::warning('Failed to resync reservation after CutFlow options change', ['config_id' => $config->id, 'message' => $e->getMessage()]);
        }

        return response()->json([
            'message' => 'CutFlow cut lists updated',
            'configuration' => [
                'id' => $config->id,
                'cutflow_include_frame' => $config->cutflow_include_frame,
                'cutflow_include_door' => $config->cutflow_include_door,
            ],
        ]);
    }

    /**
     * Everything to check before release, without changing anything: hard blockers, softer
     * warnings, stock shortages for the job, and the two confirmations release requires.
     */
    public function releasePreflight($id)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        $mode = in_array(request()->query('mode'), ['cut', 'pre'], true) ? request()->query('mode') : 'full';

        return response()->json($this->releasePreflightData($config, $mode));
    }

    /**
     * @param  string  $mode  'full' release; 'cut' = CutFlow-only release (hardware isn't locked, so it is
     *                        neither a blocker nor attested); 'pre' = pre-release of the doors (the frame
     *                        isn't checked, and no work order is needed).
     */
    private function releasePreflightData(DoorFrameConfiguration $config, string $mode = 'full'): array
    {
        $config->load(['openingSpecs', 'frameConfig.parts', 'doorConfigs.parts', 'hardwareLinks', 'hardwareParts', 'workOrder', 'businessJob']);
        $cutOnly = $mode === 'cut';
        $pre = $mode === 'pre';

        $blockers = [];
        $warnings = [];

        $allowed = match ($mode) {
            'pre' => ['draft', 'reserved'],
            'cut' => ['draft', 'reserved', 'pre_released'],
            default => ['draft', 'reserved', 'pre_released', 'cut_released'],
        };
        if (! in_array($config->status, $allowed, true)) {
            $blockers[] = match ($mode) {
                'pre' => 'Only a draft or reserved configuration can have its doors pre-released.',
                'cut' => 'Only a draft, reserved or pre-released configuration can be released to CutFlow.',
                default => 'Only a draft, reserved, pre-released or cut-released configuration can be released.',
            };
        }
        if ($pre && ! $config->includesDoor()) {
            $blockers[] = 'This opening has no doors to pre-release.';
        }
        foreach ($config->getValidationErrors() as $error) {
            if ($pre && $error === 'Frame configuration is required') {
                continue;
            }
            $blockers[] = $error.'.';
        }
        if (! $pre && $config->includesFrame() && ! $config->frameConfig?->parts->count()) {
            $blockers[] = 'Frame parts have not been generated.';
        }
        if ($config->includesDoor() && $config->doorConfigs->flatMap(fn ($dc) => $dc->parts)->isEmpty()) {
            $blockers[] = 'Door parts have not been generated.';
        }
        // A leaf outside the tie rod ranges gets no rod. Two rods go in each leaf, so a short count means one is bare.
        $doorParts = $config->includesDoor() ? $config->doorConfigs->flatMap(fn ($dc) => $dc->parts) : collect();
        $selection = new \App\Services\Configurator\BackerSelection;
        $manufacturer = $selection->manufacturer($config);
        // Doors built without tie rods don't count; a single door config covers both leaves.
        $rodLeaves = $config->doorConfigs->filter(fn ($dc) => \App\Models\ConfiguratorTieRod::usedBy($manufacturer, $dc->door_series, $dc->stile_width))->count()
            * ($config->doorConfigs->count() === 1 ? 2 : 1);
        if ($config->openingSpecs?->isUnequalPair() && $doorParts->isNotEmpty()
            && (float) $doorParts->where('part_label', 'Tie Rod')->sum('quantity') < 2 * $rodLeaves * max(1, (int) $config->quantity)) {
            $warnings[] = 'Unequal pair: the door parts are missing tie rods for a leaf ('.$config->openingSpecs->leaf_widths_label.') — add them by hand.';
        }
        // Generated door parts left over from before the opening switched manufacturer.
        $partsFrom = $config->includesDoor() ? $config->doorConfigs->filter(fn ($dc) => $dc->parts->contains('is_auto_generated', true))
            ->map(fn ($dc) => $dc->parts_manufacturer ?: $selection::DEFAULT_MANUFACTURER)->first(fn ($m) => $m !== $manufacturer) : null;
        if ($partsFrom) {
            $blockers[] = "The generated door parts come from the {$partsFrom} door catalog, but this is a {$manufacturer} opening — save the Door tab again to regenerate them.";
        }
        if (! $cutOnly) {
            if ($mismatch = $selection->dutyMismatchWarning($config)) {
                $warnings[] = $mismatch;
            }
            $sides = array_filter($selection::SIDES, fn ($s) => $s === 'door' ? $config->includesDoor() : $config->includesFrame());
            foreach (\App\Services\Configurator\StandardStrikes::withoutReplaced($config, $config->hardwareLinks) as $link) {
                foreach ($sides as $side) {
                    if ($missing = $selection->missingWarning($config, $link, $side)) {
                        $warnings[] = $missing;
                    }
                }
            }
        }
        if (! $cutOnly && $config->hardwareLinks->isNotEmpty() && $config->hardwareParts->isEmpty()) {
            $blockers[] = 'Hardware is linked but its parts have not been generated.';
        }
        if ($config->hardwareLinks->isEmpty()) {
            $warnings[] = 'No hardware is linked to this opening.';
        }

        // Configurator rules: an error message blocks release; a BOM generated before the hardware
        // (or the rule) it depends on changed has to be regenerated first.
        $rules = $this->ruleStatusData($config);
        foreach ($rules['messages'] as $m) {
            $line = "{$m['rule']}: {$m['text']}";
            $m['severity'] === 'error' ? $blockers[] = $line : $warnings[] = $line;
        }
        foreach (['frame' => $config->includesFrame() && ! $pre, 'door' => $config->includesDoor(), 'hardware' => ! $cutOnly] as $scope => $relevant) {
            if ($relevant && $rules['stale'][$scope]) {
                $blockers[] = ucfirst($scope).' parts were generated before the hardware or rules they depend on changed — Generate / Recalculate them.';
            } elseif ($relevant && $rules['outdated'][$scope]) {
                // Only a warning: someone may have chosen to keep the parts as they are.
                $warnings[] = ucfirst($scope).' parts are out of date: the opening, its hardware or the catalog changed since they were generated. Generate / Recalculate to update them.';
            }
        }

        // Release ties the opening to its work order (matching it now if one has since been created).
        if (! $config->work_order_id) {
            try {
                app(\App\Services\Configurator\ElevationConfigurationMatcher::class)->linkConfigurationToWorkOrder($config);
                $config->refresh();
            } catch (\Throwable $e) {
                // reported below
            }
        }
        if ($pre) {
            if ($config->workOrder?->isClosed()) {
                $blockers[] = 'Its work order is complete — the doors can\'t be pre-released onto it.';
            }
            $warnings[] = $config->work_order_id
                ? "The doors go on {$config->workOrder?->release_token}; the frame stays editable until the release."
                : 'No work order yet: the doors go on the job\'s pre-release work order. Assign the opening to its work order once it is issued.';
        } elseif (! $config->work_order_id) {
            $blockers[] = 'Not tied to a work order yet — create the work order\'s elevation for this opening first.';
        } elseif ($config->workOrder?->is_pre_release) {
            $blockers[] = 'These doors are waiting on the pre-release work order — assign the opening to its work order first.';
        }

        $shortages = [];
        // Only a reserved opening commits stock, so only then can it be short.
        if (! $blockers && $config->inventory_reserved) {
            $shortages = app(\App\Services\Configurator\ConfigurationReservationBridge::class)->shortages($config, $warnings);
            foreach ($shortages as $s) {
                $warnings[] = "Short on {$s['part_number']}: need {$s['needed']}, available {$s['available']}.";
            }
        }

        // By-others items (the ASA strike) are neither stocked nor ordered: not special orders.
        $specialOrder = $config->hardwareParts->whereNull('product_id')->whereNull('supply')->count();
        if ($specialOrder) {
            $warnings[] = "{$specialOrder} special-order hardware item(s) will print on the package but are not reserved from stock.";
        }

        $cutList = $config->workOrder && ! $pre ? app(\App\Services\Configurator\CutFlowExportService::class)->status($config->workOrder, (int) $config->cutflow_supplement) : null;
        if ($cutList && $cutList['diverged']) {
            $warnings[] = 'This work order\'s cut list has hand edits; releasing adds generated lines alongside them.';
        }
        if (! $pre && $config->workOrder?->isClosed() && ! $config->cutflow_supplement) {
            $warnings[] = 'This work order is complete, so releasing this opening starts a new add-on cut list for it; the finished cut list is not changed.';
        }

        return [
            'ready' => ! $blockers,
            'blockers' => $blockers,
            'warnings' => array_values(array_unique($warnings)),
            'shortages' => $shortages,
            'cut_list' => $cutList,
            'confirmations' => array_values(array_filter([
                ['key' => 'confirm_dimensions', 'label' => 'All dimensions are up to date for this opening.'],
                $cutOnly ? null : ['key' => 'confirm_hardware', 'label' => 'All hardware has been added for this opening.'],
            ])),
            'cutflow_include_frame' => (bool) $config->cutflow_include_frame,
            'cutflow_include_door' => (bool) $config->cutflow_include_door,
            'doors_pre_released' => $config->doorsPreReleased(),
        ];
    }

    /**
     * Why an opening's cut-list lines can't be changed right now: one of its own pieces is cut (final), or
     * the list is being cut and the caller hasn't confirmed that yet. Null when it may go ahead.
     */
    private function cutListRefusal(?array $cut, Request $request, string $consequence): ?\Illuminate\Http\JsonResponse
    {
        if (! $cut || ! $cut['cut_started']) {
            return null;
        }
        if ($cut['opening_cut_started']) {
            return response()->json([
                'error' => 'Cutting has started',
                'message' => "Parts of this opening have already been cut, so {$consequence}.",
            ], 422);
        }
        if (! $request->boolean('confirm_cut_in_progress')) {
            return response()->json([
                'error' => 'Confirmation required',
                'code' => 'cut_in_progress',
                'message' => 'This work order\'s cut list is being cut. None of this opening\'s parts are logged as cut yet, but check with the saw first.',
            ], 422);
        }

        return null;
    }

    /**
     * Take a released configuration back to "reserved" (editable, still committed) — the explicit
     * escape hatch for a mistaken release. Allowed until one of this opening's own pieces is cut. While
     * nothing on the work order's list is cut, the generated lines are rebuilt from whatever is still
     * released; once the saw is working on other openings only this one's lines come off, and the caller
     * has to confirm (`confirm_cut_in_progress`).
     */
    public function unrelease(Request $request, $id, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge, \App\Services\Configurator\CutFlowExportService $cutFlow)
    {
        $config = DoorFrameConfiguration::with(['workOrder', 'businessJob'])->findOrFail($id);

        if (! in_array($config->status, ['released', 'cut_released'], true)) {
            return response()->json([
                'error' => 'Cannot un-release',
                'message' => 'Only a released or cut-released configuration can be taken back to reserved (once fabrication is in progress it is locked).',
            ], 422);
        }

        $cut = $config->workOrder ? $cutFlow->statusFor($config) : null;
        if ($refused = $this->cutListRefusal($cut, $request, 'it can no longer be un-released')) {
            return $refused;
        }
        if ($cut && $cut['diverged'] && ! $request->boolean('confirm_discard_cut_edits')) {
            return response()->json([
                'error' => 'Confirmation required',
                'message' => 'The work order\'s cut list has hand edits. Un-releasing rebuilds the generated lines and discards edits to them.',
                'code' => 'cut_list_edits',
            ], 422);
        }

        DB::transaction(function () use ($config, $reservationBridge, $cut, $cutFlow) {
            // An opening that was never reserved goes back to plain draft, not "reserved"; one whose
            // doors were pre-released goes back to pre-released (the doors stay locked).
            $config->status = $config->unreleasedStatus();
            $config->save();
            $reservationBridge->syncJob($config->businessJob, auth()->user());
            if ($config->workOrder) {
                $cut['cut_started'] ? $cutFlow->refreshOpening($config) : $cutFlow->rebuildWorkOrder($config->workOrder, (int) $config->cutflow_supplement);
            }
        });

        return response()->json([
            'message' => match ($config->status) {
                'reserved' => 'Configuration is editable again (reserved).',
                'pre_released' => 'Back to pre-released: the frame is editable again; the doors stay locked.',
                default => 'Configuration is editable again.',
            },
            'configuration' => ['id' => $config->id, 'status' => $config->status, 'status_label' => $config->status_label],
        ]);
    }

    /**
     * Reserve a draft configuration's current BOM against real inventory —
     * unlike release(), this leaves the configuration editable ("reserved"),
     * and further edits/regenerated parts keep syncing into the same
     * reservation (see syncReservationIfReserved()). Also usable to manually
     * re-trigger a sync while already reserved.
     */
    /**
     * Preview the stock a draft opening would consume if reserved — the same quantities the
     * reservation bridge would commit (stick fractions, roll inches, units), against current
     * availability. Read-only; nothing is reserved.
     *
     * scope=this   just this opening.
     * scope=drafts every draft opening on the job, computed together (offcuts shared, so this is
     *              less than the sum of the individual openings).
     * No scope: if the job has more than one draft, answers {needs_scope: true, drafts: [...]} so
     * the UI can ask which to check; otherwise treats it as scope=this.
     */
    public function materialConsumption(Request $request, $id, \App\Services\Configurator\ConfigurationReservationBridge $bridge)
    {
        $config = DoorFrameConfiguration::with('doors')->findOrFail($id);

        if ($config->status !== 'draft') {
            return response()->json([
                'error' => 'Not a draft',
                'message' => 'Material consumption preview is for draft openings; reserved and released openings are already committed.',
            ], 422);
        }

        $drafts = DoorFrameConfiguration::with('doors')
            ->where('business_job_id', $config->business_job_id)
            ->where('status', 'draft')
            ->notArchived()
            ->orderBy('id')
            ->get();

        $label = fn ($c) => ['id' => $c->id, 'label' => trim($c->doors->pluck('door_tag')->implode(', ')) ?: $c->scope_label, 'current' => $c->id === $config->id];

        $scope = $request->query('scope');
        if (! in_array($scope, ['this', 'drafts'], true)) {
            if ($drafts->count() > 1) {
                return response()->json(['needs_scope' => true, 'drafts' => $drafts->map($label)->values()]);
            }
            $scope = 'this';
        }

        $included = $scope === 'drafts' ? $drafts : new \Illuminate\Database\Eloquent\Collection([$config]);
        $included->load(['frameConfig.parts.product', 'doorConfigs.parts.product', 'hardwareParts.product']);

        $warnings = [];
        $desired = $bridge->desiredQuantities($included, $warnings);
        $products = \App\Models\Product::whereIn('id', $desired->keys())->get()->keyBy('id');

        $rows = $desired->map(function ($needed, $pid) use ($products) {
            $p = $products[$pid];
            $available = (float) $p->quantity_available;

            return [
                'product_id' => $pid,
                'part_number' => $p->part_number ?: $p->sku,
                'description' => $p->description,
                'finish' => $p->finish,
                'uom' => $p->unit_of_measure,
                'needed' => round((float) $needed, 2),
                'available' => round($available, 2),
                'short' => max(0, round((float) $needed - $available, 2)),
            ];
        })->sortBy('part_number')->values();

        $special = $included->flatMap(fn ($c) => $c->hardwareParts)->whereNull('product_id')->whereNull('supply')->count();
        if ($special) {
            $warnings[] = "{$special} special-order hardware item(s) are not stocked and are excluded.";
        }
        if ($included->every(fn ($c) => ! $c->frameConfig?->parts->count() && $c->doorConfigs->flatMap(fn ($dc) => $dc->parts)->isEmpty() && $c->hardwareParts->isEmpty())) {
            $warnings[] = 'No parts have been generated for the selected opening(s) yet.';
        }

        return response()->json([
            'scope' => $scope,
            'openings' => $included->map($label)->values(),
            'rows' => $rows,
            'short_count' => $rows->where('short', '>', 0)->count(),
            'warnings' => array_values(array_unique($warnings)),
        ]);
    }

    /** Material cost of one opening (any status): BOM stock quantities x product net price. */
    public function cost($id, \App\Services\Configurator\ConfigurationCostEstimator $estimator)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        return response()->json($estimator->estimate($config));
    }

    /** Opening/door/frame/hardware data plus the material cost, as a PDF. */
    public function exportCostPdf($id, \App\Services\Configurator\ConfigurationCostEstimator $estimator)
    {
        $config = DoorFrameConfiguration::with([
            'businessJob', 'workOrder', 'doors',
            'openingSpecs.hingeSpacingStandard',
            'frameConfig.frameSeries.frameSystem', 'frameConfig.parts.product',
            'doorConfigs.parts.product',
            'hardwareParts.product',
        ])->findOrFail($id);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.configurator-cost', [
            'config' => $config,
            'cost' => $estimator->estimate($config),
        ]);
        $pdf->setPaper('letter', 'portrait');

        $tags = $config->doors->pluck('door_tag')->implode('-') ?: $config->id;

        return $pdf->download('Cost_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $config->businessJob->job_number.'_'.$tags).'.pdf');
    }

    public function reserveConfiguration($id,\App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if (! in_array($config->status, ['draft', 'reserved'])) {
            return response()->json([
                'error' => 'Cannot reserve',
                'message' => 'Only a draft or already-reserved configuration can be reserved.',
            ], 422);
        }

        // The job reservation counts configurations by status, so this one has to be "reserved"
        // before the sync. Never blocks on incomplete/ungenerated sections — reserve() only returns
        // warnings for those.
        if ($config->status === 'draft') {
            $config->status = 'reserved';
        }
        $config->inventory_reserved = true;
        $config->save();

        $result = $reservationBridge->reserve($config, auth()->user());
        $config->refresh();

        return response()->json([
            'message' => 'Configuration reserved',
            'warnings' => $result['warnings'],
            'configuration' => [
                'id' => $config->id,
                'status' => $config->status,
                'status_label' => $config->status_label,
                'job_reservation_id' => $result['reservation']?->id,
                'job_reservation_number' => $result['reservation']?->reservation_id,
            ],
        ]);
    }

    /**
     * Back out of "reserved" to "draft" — cancels the linked reservation
     * (releasing its committed inventory the same way any other cancelled
     * reservation does, via JobReservation's own status-change hooks) rather
     * than leaving inventory committed under a config that no longer claims
     * to be reserved.
     */
    public function unreserveConfiguration($id)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if ($config->status !== 'reserved') {
            return response()->json([
                'error' => 'Cannot unreserve',
                'message' => 'Only a reserved configuration can be moved back to draft.',
            ], 422);
        }

        // Back to draft: this opening drops out of the job's reservation, which is recomputed from
        // the job's remaining reserved/released configurations (other openings stay committed).
        $config->status = 'draft';
        $config->inventory_reserved = false;
        $config->job_reservation_id = null;
        $config->save();

        app(\App\Services\Configurator\ConfigurationReservationBridge::class)->syncJob($config->businessJob, auth()->user());

        return response()->json([
            'message' => 'Configuration moved back to draft',
            'configuration' => [
                'id' => $config->id,
                'status' => $config->status,
                'status_label' => $config->status_label,
            ],
        ]);
    }

    /**
     * Manually (re)trigger reservation creation — for a configuration that
     * was released before its BOM was generated. No-op (returns the existing
     * reservation) if one already exists.
     */
    public function createReservation($id, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if ($config->status !== 'released') {
            return response()->json([
                'error' => 'Cannot reserve',
                'message' => 'Only a released configuration can be committed against inventory.',
            ], 422);
        }

        // Explicitly choosing to reserve this (already released) opening.
        $config->inventory_reserved = true;
        $config->save();

        $reservation = $reservationBridge->reserve($config, auth()->user())['reservation'];

        if (! $reservation) {
            return response()->json([
                'error' => 'Nothing to reserve',
                'message' => 'No parts have been generated yet — generate the frame/door/hardware parts first.',
            ], 422);
        }

        return response()->json([
            'message' => 'Reservation created successfully',
            'job_reservation_id' => $reservation->id,
            'job_reservation_number' => $reservation->reservation_id,
        ]);
    }

    /**
     * If this configuration is "reserved" (editable, possibly already
     * committed against inventory), queue a sync of its current BOM into the
     * linked reservation — creating one now if this is the first time any
     * parts exist to reserve. Called after any endpoint that changes
     * generated parts. No-op if the configuration isn't reserved.
     *
     * Queued rather than run inline: ConfigurationReservationBridge::reserve()
     * reloads the whole BOM tree and mutates reservation items one at a time,
     * each cascading into a Product save + committed-quantity recalculation —
     * expensive enough on every single part edit to be the main source of the
     * configurator's "laggy while editing" complaints. See
     * SyncConfigurationReservationJob.
     */
    private function syncReservationIfReserved(
        DoorFrameConfiguration $config,
        \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge
    ): void {
        if (! in_array($config->status, ['reserved', 'pre_released', 'cut_released'], true)) {
            return;
        }

        \App\Jobs\SyncConfigurationReservationJob::dispatch($config->id, auth()->id());
    }

    /**
     * Export a combined cut-sheet PDF (frame + door + hardware BOM).
     */
    public function exportPdf($id)
    {
        $config = DoorFrameConfiguration::with([
            'businessJob',
            'workOrder',
            'doors',
            'openingSpecs.hingeSpacingStandard',
            'frameConfig.frameSeries.frameSystem',
            'frameConfig.parts.product',
            'doorConfigs.parts.product',
            'hardwareParts.product',
            'hardwareParts.hwlibLink.functions',
        ])->findOrFail($id);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.configurator-cut-sheet', [
            'config' => $config,
        ]);
        $pdf->setPaper('letter', 'portrait');

        $tags = $config->doors->pluck('door_tag')->implode('-') ?: $config->id;
        $filename = 'CutSheet_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $config->businessJob->job_number.'_'.$tags).'.pdf';

        return $pdf->download($filename);
    }

    /**
     * Export the same cut-sheet data (frame + door + hardware BOM) as a flat
     * CSV — Job / Work Order / Elevation / Length / Quantity / Part Number /
     * Color per row, for import into other tools.
     */
    public function exportCsv($id)
    {
        $config = DoorFrameConfiguration::with([
            'businessJob',
            'workOrder',
            'doors',
            'frameConfig.parts.product',
            'doorConfigs.parts.product',
        ])->findOrFail($id);

        $job = $config->businessJob->job_number;
        $workOrder = $config->workOrder->release_token ?? '';
        $elevation = $config->doors->pluck('door_tag')->implode(', ');

        // Cut list only — the actual lineal stock to cut, not the qty-based
        // components/fasteners riding along with it or the hardware BOM.
        $rows = collect()
            ->concat($config->frameConfig?->parts ?? [])
            ->concat($config->doorConfigs->flatMap(fn ($dc) => $dc->parts))
            ->reject(fn ($part) => $part->source_type === 'component')
            ->map(function ($part) use ($job, $workOrder, $elevation) {
                $product = $part->product;
                $partNumber = $product
                    ? $product->part_number.($product->finish ? '-'.$product->finish : '')
                    : '';

                return [
                    $job,
                    $workOrder,
                    $elevation,
                    $part->unit_type === 'length' ? number_format($part->calculated_length, 3) : '',
                    $part->quantity,
                    $partNumber,
                    $product?->finish_name ?? '',
                ];
            });

        $tags = $config->doors->pluck('door_tag')->implode('-') ?: $config->id;
        $filename = 'CutList_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $config->businessJob->job_number.'_'.$tags).'.csv';

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Job', 'Work Order', 'Elevation', 'Length', 'Quantity', 'Part Number', 'Color']);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Helper: Format configuration detail
     */
    /**
     * Which Hardware section ("standard" or "custom") each linked item belongs to, keyed by link id.
     * A link follows its catalog item's `vos_standard` flag, except an item that is another linked
     * item's default strike/cover, which follows that parent so accessories stay with their hardware.
     *
     * @param  \Illuminate\Support\Collection  $links  links with `item` loaded
     * @return array<int, string>
     */
    private function hardwareSections($links): array
    {
        $parentsOf = [];
        foreach ($links as $parent) {
            foreach ([$parent->item->default_strike_item_id, $parent->item->default_cover_item_id] as $accessoryItemId) {
                if ($accessoryItemId && (int) $accessoryItemId !== (int) $parent->item_id) {
                    $parentsOf[(int) $accessoryItemId][] = $parent;
                }
            }
        }

        $sections = [];
        foreach ($links as $link) {
            $parents = $parentsOf[(int) $link->item_id] ?? [];
            $standard = $parents
                ? collect($parents)->contains(fn ($parent) => (bool) $parent->item->vos_standard)
                : (bool) $link->item->vos_standard;
            $sections[$link->id] = $standard ? 'standard' : 'custom';
        }

        return $sections;
    }

    private function formatConfigurationDetail($config)
    {
        $sections = $this->hardwareSections($config->hardwareLinks);
        $needed = \App\Services\Configurator\StandardStrikes::withoutReplaced($config, $config->hardwareLinks)->pluck('id')->all();

        return [
            'id' => $config->id,
            'business_job' => [
                'id' => $config->businessJob->id,
                'job_number' => $config->businessJob->job_number,
                'job_name' => $config->businessJob->job_name,
            ],
            'work_order' => $config->workOrder ? [
                'id' => $config->workOrder->id,
                'release_token' => $config->workOrder->release_token,
                'status' => $config->workOrder->status,
                'is_pre_release' => (bool) $config->workOrder->is_pre_release,
            ] : null,
            'doors_pre_released_at' => $config->doors_pre_released_at?->toIso8601String(),
            'pre_release_work_order' => $config->preReleaseWorkOrder ? [
                'id' => $config->preReleaseWorkOrder->id,
                'release_token' => $config->preReleaseWorkOrder->release_token,
                'is_pre_release' => (bool) $config->preReleaseWorkOrder->is_pre_release,
            ] : null,
            'awaiting_work_order' => $config->awaitingWorkOrder(),
            // The job's work orders the pre-released doors can move to.
            'assignable_work_orders' => $config->awaitingWorkOrder()
                ? \App\Models\FdWorkOrder::where('business_job_id', $config->business_job_id)->notPreRelease()
                    ->where('archived', false)->where('status', '!=', 'complete')->orderBy('release_number')->get()
                    ->map(fn ($wo) => ['id' => $wo->id, 'release_token' => $wo->release_token])->values()
                : [],
            'pre_release_doors_cut' => $config->doorsPreReleased() && app(\App\Services\Configurator\CutFlowExportService::class)->preReleasedDoorsCut($config),
            'job_reservation' => $config->jobReservation ? [
                'id' => $config->jobReservation->id,
                'reservation_id' => $config->jobReservation->reservation_id,
                'status' => $config->jobReservation->status,
            ] : null,
            'job_scope' => $config->job_scope,
            'scope_label' => $config->scope_label,
            'quantity' => $config->quantity,
            'status' => $config->status,
            'status_label' => $config->status_label,
            'notes' => $config->notes,
            'duplicate_group_id' => $config->duplicate_group_id,
            'linked_siblings' => $config->duplicate_group_id
                ? $config->linkedSiblings()->with('doors')->get()->map(fn ($s) => [
                    'id' => $s->id,
                    'door_tags' => $s->doors->pluck('door_tag')->values(),
                ])->values()
                : [],
            'door_tags' => $config->doors->map(fn ($d) => $d->door_tag),
            'opening_specs' => $config->openingSpecs ? $this->formatOpeningSpecs($config->openingSpecs) : null,
            // Not set up yet, but its work order lists two leaves: start the Opening tab as a pair.
            'looks_like_pair' => ! $config->openingSpecs && app(\App\Services\Configurator\ElevationConfigurationMatcher::class)->hasLeafLines($config),
            'manufacturing' => $this->formatManufacturing($config),
            'schedule' => $config->scheduleEntry
                ? $config->scheduleEntry->only(['heading_id', 'hw_set', 'door_number', 'opening_width', 'opening_height', 'hand', 'degree_active', 'degree_inactive', 'source_file'])
                    + ['defaults' => $config->scheduleEntry->openingDefaults()]
                : null,
            'frame_config' => $config->frameConfig ? $this->formatFrameConfig($config->frameConfig) : null,
            'door_config' => $config->doorConfigs->first() ? $this->formatDoorConfig($config->doorConfigs->first()) : null,
            // Merged pair: one entry per leaf (active first); door_config above is the active leaf.
            'is_merged_pair' => $config->isMergedPair(),
            'door_configs' => $config->doorConfigs->map(fn ($dc) => $this->formatDoorConfig($dc))->values(),
            'door_leaves' => $config->doors->map(fn ($d) => ['tag' => $d->door_tag, 'leaf' => $d->leaf])->values(),
            'hardware_links' => $config->hardwareLinks->map(fn ($l) => $this->formatHardwareLink($l) + ['section' => $sections[$l->id] ?? 'custom', 'replaced' => ! in_array($l->id, $needed, true)]),
            // `section` is null for parts with no originating link: manual parts, or auto-generated
            // rows from before backers/fasteners were attributed (they sort themselves on Recalculate).
            'hardware_parts' => $config->hardwareParts->map(fn ($p) => $this->formatPart($p) + ['section' => $sections[$p->hwlib_link_id] ?? null]),
            'is_complete' => $config->isComplete(),
            'can_edit' => $config->canEdit(),
            'can_edit_hardware' => $config->canEditHardware(),
            'can_edit_frame' => $config->canEditFrame(),
            'cutflow_include_frame' => (bool) $config->cutflow_include_frame,
            'cutflow_include_door' => (bool) $config->cutflow_include_door,
            'applied_hardware_sets' => $config->appliedHardwareSets->map(fn ($set) => ['id' => $set->id, 'name' => $set->name, 'is_pair' => (bool) $set->is_pair])->values(),
            'cut_list' => $config->workOrder ? app(\App\Services\Configurator\CutFlowExportService::class)->statusFor($config) : null,
            'validation_errors' => $config->getValidationErrors(),
            'created_at' => $config->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $config->updated_at->format('Y-m-d H:i:s'),
        ];
    }

    /** The opening's resolved manufacturer, backer choice and duty per side. */
    private function formatManufacturing($config): array
    {
        $selection = new \App\Services\Configurator\BackerSelection;

        return [
            'manufacturer' => $selection->manufacturer($config),
            'from_frame_system' => (bool) ($config->includesFrame() && $config->frameConfig?->frameSeries),
            'backer_manufacturer' => $selection->backerManufacturer($config),
            'door_duty' => $selection->doorDuty($config),
            'frame_duty' => $selection->frameDuty($config),
        ];
    }

    /**
     * Helper: Format opening specs
     */
    private function formatOpeningSpecs($specs)
    {
        return [
            'opening_type' => $specs->opening_type,
            'opening_type_label' => $specs->opening_type_label,
            'hand_single' => $specs->hand_single,
            'hand_pair' => $specs->hand_pair,
            'hand_label' => $specs->hand_label,
            'door_opening_width' => $specs->door_opening_width,
            'active_leaf_width' => $specs->active_leaf_width,
            'is_unequal_pair' => $specs->isUnequalPair(),
            'leaf_widths_label' => $specs->leaf_widths_label,
            'door_opening_height' => $specs->door_opening_height,
            'hinging' => $specs->hinging,
            'hinging_label' => $specs->hinging_label,
            'opening_angle' => $specs->opening_angle ?? 90,
            'opening_angle_inactive' => $specs->opening_angle_inactive,
            'butt_hinge_count' => $specs->butt_hinge_count,
            'hinge_spacing_standard_id' => $specs->hinge_spacing_standard_id,
            'hinge_spacing_standard' => $specs->hingeSpacingStandard,
            'hinge_locations' => $specs->hingeLocations(),
            'finish' => $specs->finish,
            'manufacturer' => $specs->manufacturer,
            'backer_manufacturer' => $specs->backer_manufacturer,
            'finish_label' => $specs->finish_label,
            'glazing' => $specs->glazing,
            'warnings' => $specs->hasWarnings(),
        ];
    }

    /**
     * Helper: Format frame config
     */
    private function formatFrameConfig($frameConfig)
    {
        return [
            'frame_series' => $frameConfig->frameSeries ? [
                'id' => $frameConfig->frameSeries->id,
                'name' => $frameConfig->frameSeries->name,
                'code' => $frameConfig->frameSeries->code,
                'duty' => $frameConfig->frameSeries->duty,
                'frame_system' => [
                    'id' => $frameConfig->frameSeries->frameSystem->id,
                    'name' => $frameConfig->frameSeries->frameSystem->name,
                    'manufacturer' => $frameConfig->frameSeries->frameSystem->manufacturer,
                ],
            ] : null,
            'glazing' => $frameConfig->glazing,
            'glazing_label' => $frameConfig->glazing_label,
            'has_transom' => $frameConfig->has_transom,
            'has_threshold' => $frameConfig->has_threshold,
            'transom_glazing' => $frameConfig->transom_glazing,
            'transom_glazing_label' => $frameConfig->transom_glazing_label,
            'total_frame_height' => $frameConfig->total_frame_height,
            'parts' => $frameConfig->parts->map(fn ($p) => $this->formatPart($p)),
        ];
    }

    /**
     * Helper: Format door config
     */
    private function formatDoorConfig($doorConfig)
    {
        return [
            'id' => $doorConfig->id,
            'door_series' => $doorConfig->door_series,
            'stile_width' => $doorConfig->stile_width,
            'leaf' => $doorConfig->leaf,
            'handing' => $doorConfig->handing,
            'handing_label' => DoorFrameDoorConfig::$handingOptions[$doorConfig->handing] ?? $doorConfig->handing,
            'hinge_type' => $doorConfig->hinge_type,
            'hinge_type_label' => DoorFrameDoorConfig::$hingeTypeOptions[$doorConfig->hinge_type] ?? $doorConfig->hinge_type,
            'opening_angle' => $doorConfig->opening_angle,
            'bottom_gap' => $doorConfig->bottom_gap,
            'top_rail_label' => $doorConfig->top_rail_label,
            'bot_rail_label' => $doorConfig->bot_rail_label,
            'mid_rail_label' => $doorConfig->mid_rail_label,
            'mid_qty' => $doorConfig->mid_qty,
            'mid_loc1' => $doorConfig->mid_loc1,
            'mid_loc2' => $doorConfig->mid_loc2,
            'glazing' => $doorConfig->glazing,
            'is_pair' => $doorConfig->isPair(),
            'parts' => $doorConfig->parts->map(fn ($p) => $this->formatPart($p)),
        ];
    }

    /**
     * Helper: Format part
     */
    private function formatPart($part)
    {
        return [
            'id' => $part->id,
            'part_label' => $part->part_label,
            'formatted_label' => $part->formatted_label,
            'product' => $part->product ? [
                'id' => $part->product->id,
                'part_number' => $part->product->part_number,
                'finish' => $part->product->finish,
                'description' => $part->product->description,
            ] : null,
            'manufacturer' => $part->manufacturer ?? null,
            'model_number' => $part->model_number ?? null,
            'non_stock' => $part->product_id === null,
            'supply' => $part->supply ?? null,
            'calculated_length' => $part->calculated_length,
            'quantity' => $part->quantity,
            'unit_type' => $part->unit_type,
            'source_type' => $part->source_type,
            'is_auto_generated' => $part->is_auto_generated,
            'hwlib_link_id' => $part->hwlib_link_id ?? null,
            'rule' => $part->rule_id ? ($this->ruleNames()[$part->rule_id] ?? 'Rule') : null,
            'sort_order' => $part->sort_order,
            'leaf' => $part->leaf ?? null,
        ];
    }

    /** @return array<int, string> rule id => name, for labelling rule-made BOM rows */
    private function ruleNames(): array
    {
        return $this->ruleNames ??= \App\Models\ConfiguratorRule::pluck('name', 'id')->all();
    }

    private ?array $ruleNames = null;

    /** Remembers what was generated, and what the rules depended on at the time (see ruleStatus). */
    private function storeRuleSignature(DoorFrameConfiguration $config, string $scope, array $rows): void
    {
        $signatures = $config->rule_signatures ?? [];
        $signatures[$scope] = app(\App\Services\Configurator\ConfiguratorRuleEngine::class)->signature($config, $scope);
        $signatures["{$scope}_bom"] = app(\App\Services\Configurator\BomDrift::class)->hash($rows);
        DoorFrameConfiguration::whereKey($config->id)->update(['rule_signatures' => json_encode($signatures)]);
        $config->setAttribute('rule_signatures', $signatures);
    }

    /**
     * Which configurator rules apply to this opening, their warnings / errors, and whether a BOM
     * was generated before the hardware or rules it depends on last changed (`stale`), or would come out
     * differently now for any other reason (`outdated`).
     */
    public function ruleStatus($id)
    {
        $config = DoorFrameConfiguration::with(['openingSpecs', 'frameConfig', 'doorConfigs'])->findOrFail($id);

        return response()->json($this->ruleStatusData($config));
    }

    private function ruleStatusData(DoorFrameConfiguration $config): array
    {
        $status = app(\App\Services\Configurator\ConfiguratorRuleEngine::class)->status($config);
        $stored = $config->rule_signatures ?? [];
        $hasAutoParts = [
            'frame' => $config->frameConfig && DoorFrameFramePart::where('frame_config_id', $config->frameConfig->id)->where('is_auto_generated', true)->exists(),
            'door' => DoorFrameDoorPart::whereIn('door_config_id', $config->doorConfigs->pluck('id'))->where('is_auto_generated', true)->exists(),
            'hardware' => DoorFrameHardwarePart::where('configuration_id', $config->id)->where('is_auto_generated', true)->exists(),
        ];
        $stale = [];
        foreach ($status['signatures'] as $scope => $signature) {
            $stale[$scope] = $hasAutoParts[$scope] && ($stored[$scope] ?? null) !== $signature;
        }

        return ['fired' => $status['fired'], 'messages' => $status['messages'], 'stale' => $stale,
            'outdated' => app(\App\Services\Configurator\BomDrift::class)->outdated($config)];
    }

    /**
     * Helper: Format a not-yet-persisted generator row (part_label/product_id/
     * calculated_length/quantity/unit_type) the same shape as formatPart(),
     * for the "save and continue" preview diff — never touches the DB.
     */
    private function formatPreviewRow(array $row)
    {
        $product = \App\Models\Product::find($row['product_id'] ?? null);

        return [
            'part_label' => $row['part_label'] ?? null,
            'product' => $product ? [
                'id' => $product->id,
                'part_number' => $product->part_number,
                'finish' => $product->finish,
                'description' => $product->description,
            ] : null,
            'manufacturer' => $row['manufacturer'] ?? null,
            'model_number' => $row['model_number'] ?? null,
            'calculated_length' => $row['calculated_length'] ?? null,
            'quantity' => $row['quantity'] ?? null,
            'unit_type' => $row['unit_type'] ?? null,
            'leaf' => $row['part_leaf'] ?? null,
        ];
    }

    /**
     * Helper: Format a hardware link (without resolved variable values —
     * see resolvedHardwareValues() for those, fetched separately since
     * resolution requires walking every link on the configuration).
     */
    private function formatHardwareLink($link)
    {
        return [
            'id' => $link->id,
            'item' => [
                'id' => $link->item->id,
                'name' => $link->item->name,
                'manufacturer' => $link->item->manufacturer,
                'model_number' => $link->item->model_number,
                'pn' => $link->item->pn,
                'vos_standard' => (bool) $link->item->vos_standard,
                'category' => [
                    'id' => $link->item->category->id,
                    'name' => $link->item->category->name,
                ],
            ],
            'quantity' => $link->quantity,
            'series' => $link->series,
            'leaf' => $link->leaf,
            'backer_manufacturer' => $link->backer_manufacturer,
            'notes' => $link->notes,
            'source_set_id' => $link->source_set_id,
            'functions' => $link->functions->map(fn ($f) => [
                'id' => $f->id,
                'code' => $f->code,
                'label' => $f->label,
                'group_name' => $f->group_name,
            ]),
        ];
    }

    /**
     * Add a hardware item to a configuration.
     */
    public function addHardwareLink(Request $request, $id)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:configurator_hwlib_items,id',
            'quantity' => 'nullable|integer|min:1',
            'series' => 'nullable|in:Standard,Thermal,Monumental',
            'leaf' => 'nullable|in:both,active,inactive',
            'notes' => 'nullable|string',
            'values' => 'nullable|array',
            'values.*.variable_id' => 'required_with:values|exists:configurator_hwlib_variables,id',
            'values.*.value_text' => 'nullable|string',
            'function_ids' => 'nullable|array',
            'function_ids.*' => 'integer|exists:configurator_hwlib_functions,id',
            // The strike and trim that go with a panic.
            'strike_item_id' => 'nullable|integer|exists:configurator_hwlib_items,id',
            'trim_item_id' => 'nullable|integer|exists:configurator_hwlib_items,id',
        ]);
        $validator->after(function ($v) use ($request) {
            if ($v->errors()->isEmpty()) {
                foreach ($this->panicCompanionErrors($request) as $field => $message) {
                    $v->errors()->add($field, $message);
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $quantity = $request->quantity ?? 1;

        // Butt hinge quantity is driven by the Opening tab's hinge count, not
        // hand-entered per hardware link — force it server-side too, since the
        // frontend field is read-only but the API itself isn't.
        $item = ConfiguratorHwlibItem::with('category')->find($request->item_id);
        if ($item && preg_match('/butt hinge/i', $item->category->name ?? '')) {
            $buttHingeCount = $config->openingSpecs?->butt_hinge_count;
            if ($buttHingeCount) {
                $quantity = $buttHingeCount;
            }
        }

        $link = ConfiguratorHwlibLink::create([
            'configuration_id' => $config->id,
            'item_id' => $request->item_id,
            'quantity' => $quantity,
            'series' => $request->series ?? 'Standard',
            'leaf' => $request->leaf ?? 'both',
            'notes' => $request->notes,
        ]);

        foreach ($request->input('values', []) as $value) {
            if (($value['value_text'] ?? '') === '') {
                continue;
            }
            ConfiguratorHwlibLinkValue::create([
                'link_id' => $link->id,
                'variable_id' => $value['variable_id'],
                'value_text' => $value['value_text'],
            ]);
        }

        if ($request->filled('function_ids')) {
            $link->functions()->sync($request->input('function_ids'));
        }

        $addedDefaults = [];
        foreach (['strike_item_id' => 'strike', 'trim_item_id' => 'trim'] as $field => $label) {
            $companionId = $request->input($field);
            $covered = fn () => ConfiguratorHwlibLink::where('configuration_id', $config->id)->where('item_id', $companionId)
                ->whereIn('leaf', ['both', $link->leaf])->exists();
            if (! $companionId || $covered()) {
                continue;
            }
            $companion = ConfiguratorHwlibLink::create([
                'configuration_id' => $config->id,
                'item_id' => $companionId,
                'quantity' => $quantity,
                'series' => $link->series,
                'leaf' => $link->leaf,
            ]);
            $addedDefaults[] = ['link_id' => $companion->id, 'item_id' => (int) $companionId, 'role' => $label];
        }

        // An item's default strike/cover (e.g. a lock body's cover, a panic device's strike) is
        // added alongside it the first time, unless that item is already on this opening or a panic's
        // strike was chosen instead.
        foreach (['default_strike_item_id' => 'strike', 'default_cover_item_id' => 'cover'] as $field => $label) {
            $defaultId = $item?->{$field};
            if (! $defaultId || ConfiguratorHwlibLink::where('configuration_id', $config->id)->where('item_id', $defaultId)->exists()) {
                continue;
            }
            if ($label === 'strike' && ($request->filled('strike_item_id') || \App\Services\Configurator\StandardStrikes::chosenFor(
                $item, $link->leaf, ConfiguratorHwlibLink::with('item.category')->where('configuration_id', $config->id)->get()
            ))) {
                continue;
            }
            $default = ConfiguratorHwlibLink::create([
                'configuration_id' => $config->id,
                'item_id' => $defaultId,
                'quantity' => 1,
                'series' => $request->series ?? 'Standard',
                'leaf' => $request->leaf ?? 'both',
            ]);
            $addedDefaults[] = ['link_id' => $default->id, 'item_id' => $defaultId, 'role' => $label];
        }

        $link->load('item.category', 'item.subcategory', 'functions');

        return response()->json([
            'message' => 'Hardware item added successfully',
            'hardware_link' => $this->formatHardwareLink($link),
            'added_defaults' => $addedDefaults,
        ], 201);
    }

    /**
     * Why the strike or trim sent with a new hardware item can't go with it, by field.
     *
     * @return array<string, string>
     */
    private function panicCompanionErrors(Request $request): array
    {
        $find = fn (string $field) => $request->filled($field) ? ConfiguratorHwlibItem::with('category')->find($request->input($field)) : null;
        $item = $find('item_id');
        $strike = $find('strike_item_id');
        $trim = $find('trim_item_id');
        if (! $strike && ! $trim) {
            return [];
        }
        if ($item->category?->name !== ConfiguratorHwlibCategory::PANIC) {
            return ['item_id' => 'Only a panic takes a strike and trim with it.'];
        }

        $errors = [];
        if ($strike && $strike->category?->name !== ConfiguratorHwlibCategory::STRIKE) {
            $errors['strike_item_id'] = 'The strike must be in the Strike category.';
        } elseif ($strike && $item->default_strike_item_id && $strike->id !== $item->default_strike_item_id
            && ConfiguratorHwlibItem::manufacturerKey($strike->manufacturer) !== ConfiguratorHwlibItem::manufacturerKey($item->manufacturer)) {
            // Its default would still be added to the parts list, see StandardStrikes::chosenFor.
            $errors['strike_item_id'] = 'The strike must be from the same manufacturer as the panic.';
        }
        if ($trim && $trim->category?->name !== ConfiguratorHwlibCategory::PANIC_TRIM) {
            $errors['trim_item_id'] = 'The trim must be in the Panic Trim category.';
        }

        return $errors;
    }

    /**
     * Links applied from a hardware set follow that set's edits. Hand-editing one detaches the
     * whole set from this opening (every link it created becomes an ordinary manual link and the
     * opening stops re-syncing from the set), so it needs an explicit confirmation first.
     * Returns a response to send back when confirmation is missing, null when it's fine to proceed.
     */
    private function confirmSetDecouple(Request $request, DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, bool $canUpdateSet = false): ?\Illuminate\Http\JsonResponse
    {
        if (! $link->source_set_id) {
            return null;
        }

        if (! $request->boolean('confirm_decouple')) {
            $setName = $link->sourceSet?->name ?? 'a hardware set';

            return response()->json([
                'error' => 'Confirmation required',
                'code' => 'set_decouple',
                'message' => "This item came from the hardware set \"{$setName}\". Editing it detaches the whole set from this opening: all of its hardware stays here as normal editable items, but later changes to the set will no longer update this opening.",
                'set_id' => $link->source_set_id,
                'set_name' => $setName,
                // Prep-value edits can instead be written back to the set's defaults (and re-synced to every opening).
                'can_update_set' => $canUpdateSet && app(HwlibSetSync::class)->setItemForLink($link) !== null,
                'set_opening_count' => app(HwlibSetSync::class)->openingCount((int) $link->source_set_id),
            ], 409);
        }

        $setId = $link->source_set_id;
        DB::transaction(function () use ($config, $setId) {
            ConfiguratorHwlibLink::where('configuration_id', $config->id)->where('source_set_id', $setId)->update(['source_set_id' => null]);
            DB::table('door_frame_configuration_hwlib_sets')->where('configuration_id', $config->id)->where('set_id', $setId)->delete();
        });
        $link->source_set_id = null;

        return null;
    }

    /**
     * Update a hardware link's quantity/series/leaf/overrides.
     */
    public function updateHardwareLink(Request $request, $id, $linkId)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $link = ConfiguratorHwlibLink::with('sourceSet')->where('configuration_id', $config->id)->findOrFail($linkId);

        // Choosing whose backers to use is an opening-level decision that a set re-sync keeps, so it
        // doesn't detach the opening from its set.
        $onlyBackerChoice = array_keys($request->all()) === ['backer_manufacturer'];
        if (! $onlyBackerChoice && ($blocked = $this->confirmSetDecouple($request, $config, $link))) {
            return $blocked;
        }

        $validator = Validator::make($request->all(), [
            'backer_manufacturer' => ['nullable', \Illuminate\Validation\Rule::in(\App\Services\Configurator\BackerSelection::BACKER_CHOICES)],
            'quantity' => 'nullable|integer|min:1',
            'series' => 'nullable|in:Standard,Thermal,Monumental',
            'leaf' => 'nullable|in:both,active,inactive',
            'notes' => 'nullable|string',
            'values' => 'nullable|array',
            'values.*.variable_id' => 'required_with:values|exists:configurator_hwlib_variables,id',
            'values.*.value_text' => 'nullable|string',
            'function_ids' => 'nullable|array',
            'function_ids.*' => 'integer|exists:configurator_hwlib_functions,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $link->update($request->only(['quantity', 'series', 'leaf', 'notes', 'backer_manufacturer']));

        if ($request->has('values')) {
            ConfiguratorHwlibLinkValue::where('link_id', $link->id)->delete();
            foreach ($request->input('values', []) as $value) {
                if (($value['value_text'] ?? '') === '') {
                    continue;
                }
                ConfiguratorHwlibLinkValue::create([
                    'link_id' => $link->id,
                    'variable_id' => $value['variable_id'],
                    'value_text' => $value['value_text'],
                ]);
            }
        }

        if ($request->has('function_ids')) {
            $link->functions()->sync($request->input('function_ids', []));
        }

        $link->load('item.category', 'item.subcategory', 'functions');

        return response()->json([
            'message' => 'Hardware item updated successfully',
            'hardware_link' => $this->formatHardwareLink($link),
        ]);
    }

    /**
     * Set or clear this configuration's own prep-value overrides for one linked hardware item.
     * `values` maps variable code => text; an empty value clears the override so the item's
     * catalog value (or formula/default) applies again. Resolution order is in HwlibResolver.
     * A degree-matrix variable stores a matrix, so an edit sets the cell at this opening's angle.
     * The generated BOM is not recomputed here; the UI offers Recalculate.
     */
    public function updateHardwareLinkValues(Request $request, $id, $linkId)
    {
        $config = DoorFrameConfiguration::with('doorConfigs')->findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $link = ConfiguratorHwlibLink::with('item.category.variables', 'sourceSet')->where('configuration_id', $config->id)->findOrFail($linkId);

        // `update_set`: write the edit into the set's defaults instead of detaching this opening from it.
        $sync = app(HwlibSetSync::class);
        $setItem = $request->boolean('update_set') ? $sync->setItemForLink($link) : null;
        if ($request->boolean('update_set') && ! $setItem) {
            return response()->json(['message' => 'This item is no longer part of its hardware set, so there is no set default to update.'], 422);
        }

        if (! $setItem && ($blocked = $this->confirmSetDecouple($request, $config, $link, true))) {
            return $blocked;
        }

        $validator = Validator::make($request->all(), [
            'values' => 'required|array|min:1',
            'values.*' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $variables = $link->item->applicableVariables()->keyBy('code');
        $angle = (string) ($config->openingAngle($link->leaf));
        $operations = [];

        foreach ($request->input('values') as $code => $raw) {
            $variable = $variables->get($code);
            if (! $variable) {
                return response()->json(['message' => "{$code} is not a prep value of this hardware item."], 422);
            }
            $text = trim((string) $raw);
            if ($text === '') {
                $operations[] = [$variable, null];

                continue;
            }
            $problem = match ($variable->var_type) {
                'number', 'degree_matrix' => is_numeric($text) ? null : "{$variable->label} must be a number.",
                'boolean' => in_array($text, ['true', 'false'], true) ? null : "{$variable->label} must be Yes or No.",
                'select' => in_array($text, $variable->options ?? [], true) ? null : "{$variable->label} must be one of its listed options.",
                default => null,
            };
            if ($problem) {
                return response()->json(['message' => $problem, 'errors' => ['values' => [$problem]]], 422);
            }
            $operations[] = [$variable, $text];
        }

        if ($setItem) {
            $sync->writeSetItemValues($setItem, $operations, $angle);
            $result = $sync->cascade($setItem->set);

            return response()->json([
                'message' => 'Set defaults updated',
                'set_updated' => true,
                'set_name' => $setItem->set->name,
                'reapplied_to' => $result['reapplied'],
                'skipped_released' => $result['skipped_released'],
                'bom_stale' => true,
            ]);
        }

        DB::transaction(function () use ($link, $operations, $angle) {
            foreach ($operations as [$variable, $text]) {
                $existing = ConfiguratorHwlibLinkValue::where('link_id', $link->id)->where('variable_id', $variable->id)->first();

                // A degree matrix is edited one cell at a time (the opening's angle); clearing it clears only that cell.
                if ($variable->var_type === 'degree_matrix') {
                    $matrix = HwlibResolver::decodeMatrix($existing?->value_text);
                    if ($text === null) {
                        unset($matrix[$angle]);
                    } else {
                        $matrix[$angle] = $text;
                    }
                    $text = $matrix ? json_encode($matrix) : null;
                }

                if ($text === null) {
                    $existing?->delete();

                    continue;
                }

                ConfiguratorHwlibLinkValue::updateOrCreate(
                    ['link_id' => $link->id, 'variable_id' => $variable->id],
                    ['value_text' => $text]
                );
            }
        });

        return response()->json(['message' => 'Prep values saved', 'bom_stale' => true]);
    }

    /**
     * Remove a hardware item from a configuration.
     */
    public function destroyHardwareLink(Request $request, $id, $linkId)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $link = ConfiguratorHwlibLink::with('sourceSet')->where('configuration_id', $config->id)->findOrFail($linkId);

        if ($blocked = $this->confirmSetDecouple($request, $config, $link)) {
            return $blocked;
        }

        $link->delete();

        return response()->json(['message' => 'Hardware item removed successfully']);
    }

    /**
     * Resolved prep-location values for every hardware link on this
     * configuration (report-worthy variables only).
     */
    public function resolvedHardwareValues($id)
    {
        $config = DoorFrameConfiguration::with(['hardwareLinks.item.category', 'hardwareLinks.item.subcategory', 'openingSpecs', 'doorConfigs', 'frameConfig'])
            ->findOrFail($id);

        $resolver = new HwlibResolver($config);
        $resolvedByLink = $resolver->resolveAll();

        $variables = \App\Models\ConfiguratorHwlibVariable::whereIn('code', collect($resolvedByLink)->flatMap(fn ($v) => array_keys($v))->unique())
            ->get()->keyBy('code');

        $sections = $this->hardwareSections($config->hardwareLinks);
        $out = [];
        foreach ($config->hardwareLinks as $link) {
            $rows = [];
            foreach ($resolvedByLink[$link->id] ?? [] as $code => $result) {
                $variable = $variables->get($code);
                if (! $variable || ! $variable->show_in_report) {
                    continue;
                }
                $rows[] = [
                    'variable_id' => $variable->id,
                    'code' => $code,
                    'label' => $variable->label,
                    'group_name' => $variable->group_name,
                    'var_type' => $variable->var_type,
                    'options' => $variable->options ?? [],
                    'is_calculated' => (bool) $variable->is_calculated,
                    'value' => $result['value'],
                    'overridden' => $result['overridden'],
                    'rule' => $result['rule'] ?? null,
                    'unit' => $variable->unit,
                    // Degree matrix: the opening's angle, and every angle's value so the whole table can be shown.
                    'angle' => $variable->var_type === 'degree_matrix' ? $resolver->angleFor($link->id) : null,
                    'matrix' => $variable->var_type === 'degree_matrix' ? $resolver->matrixFor($link->id, $code) : null,
                ];
            }
            $out[] = [
                'link_id' => $link->id,
                'item_name' => $link->item->name,
                'category' => $link->item->category->name ?? null,
                'series' => $link->series,
                'leaf' => $link->leaf,
                'vos_standard' => (bool) $link->item->vos_standard,
                'section' => $sections[$link->id] ?? 'custom',
                'values' => $rows,
            ];
        }

        return response()->json(['links' => $out]);
    }

    /**
     * Auto-generate the hardware BOM (item + backers + fasteners) from every
     * linked hardware item. Replaces previously auto-generated rows; manual
     * rows are untouched.
     */
    public function generateHardwareParts(Request $request, $id, HwlibBomGenerator $generator, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::with(['hardwareLinks.item', 'openingSpecs'])->findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        try {
            $result = $generator->generate($config);
        } catch (RuntimeException $e) {
            return response()->json([
                'error' => 'Cannot generate parts',
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($request->boolean('preview')) {
            return response()->json([
                'preview' => true,
                'parts' => collect($result['rows'])->map(fn ($r) => $this->formatPreviewRow($r)),
                'warnings' => $result['warnings'],
            ]);
        }

        DB::beginTransaction();

        try {
            DoorFrameHardwarePart::where('configuration_id', $config->id)
                ->where('is_auto_generated', true)
                ->delete();

            foreach ($result['rows'] as $row) {
                $row['configuration_id'] = $config->id;
                DoorFrameHardwarePart::create($row);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to generate hardware parts', [
                'config_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to generate hardware parts',
                'message' => $e->getMessage(),
            ], 500);
        }

        $config->load('hardwareParts.product');
        $this->storeRuleSignature($config, 'hardware', $result['rows']);
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json([
            'message' => 'Hardware parts generated successfully',
            'parts' => $config->hardwareParts->map(fn ($p) => $this->formatPart($p)),
            'warnings' => $result['warnings'],
        ]);
    }

    /**
     * Override a single generated (or manual) hardware part's product/quantity.
     */
    public function updateHardwarePart(Request $request, $id, $partId, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $part = DoorFrameHardwarePart::where('configuration_id', $config->id)->findOrFail($partId);

        $validator = Validator::make($request->all(), [
            'product_id' => 'sometimes|exists:products,id',
            'quantity' => 'sometimes|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $part->fill($validator->validated());
        $part->save();
        $part->load('product');
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json([
            'message' => 'Part updated successfully',
            'part' => $this->formatPart($part),
        ]);
    }

    /**
     * Remove a single manual hardware part row.
     */
    public function destroyHardwarePart($id, $partId, \App\Services\Configurator\ConfigurationReservationBridge $reservationBridge)
    {
        $config = DoorFrameConfiguration::findOrFail($id);

        if (! $config->canEditHardware()) {
            return response()->json([
                'error' => 'Cannot edit configuration',
                'message' => 'Configuration is not in editable status',
            ], 422);
        }

        $part = DoorFrameHardwarePart::where('configuration_id', $config->id)->findOrFail($partId);

        if ($part->is_auto_generated) {
            return response()->json([
                'error' => 'Cannot delete part',
                'message' => 'Auto-generated parts can only be removed by adjusting the catalog and regenerating.',
            ], 422);
        }

        $part->delete();
        $this->syncReservationIfReserved($config, $reservationBridge);

        return response()->json(['message' => 'Part removed successfully']);
    }
}
