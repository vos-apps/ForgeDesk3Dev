<?php

namespace App\Services\Configurator;

use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\FdElevationType;
use App\Models\FdStageTemplate;
use App\Models\FdStageTemplateSet;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use App\Models\FdWoStage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ensures every Door/Frame elevation on a work order has a matching
 * DoorFrameConfiguration (the configurator's job-level record), grouped by
 * opening rather than by raw elevation row — and keeps a real, stored link
 * (FdWoElevation.door_frame_configuration_id) between the two in both
 * directions, rather than only being able to re-derive the relationship by
 * matching tag strings at call time.
 *
 * Real work-order data shows pair openings recorded as two Door elevations
 * with "-LH"/"-RH" suffixes against a single unsuffixed Frame elevation
 * (e.g. Door "13B-LH" + Door "13B-RH" + Frame "13B" — all one opening). This
 * strips that suffix to group elevations by their shared base tag before
 * matching, since the configurator's job_scope (door_and_frame/frame_only/
 * door_only) and multi-tag door_tags list already model exactly this.
 *
 * Idempotent on existing data: an opening already covered by a configuration
 * (matched by any of its door_tags on the same business job) is never
 * duplicated. A pre-existing configuration for a job that was configured
 * ahead of production scheduling — before any work order existed — gets its
 * work_order_id backfilled the first time a matching elevation shows up,
 * rather than being left permanently unlinked.
 */
class ElevationConfigurationMatcher
{
    /**
     * @return array{created: int, skipped: int, groups: array}
     */
    public function syncWorkOrder(FdWorkOrder $workOrder): array
    {
        // A pre-release holding work order only ever holds rows made from a configuration.
        if ($workOrder->is_pre_release) {
            return ['created' => 0, 'skipped' => 0, 'groups' => []];
        }

        $elevations = FdWoElevation::where('work_order_id', $workOrder->id)
            ->with('elevationType')
            ->whereHas('elevationType', fn ($q) => $q->whereIn('name', ['Door', 'Frame']))
            ->get();

        $groups = $this->groupByOpening($elevations);

        $created = 0;
        $skipped = 0;

        foreach ($groups as $baseTag => $group) {
            $rows = $group['door']->merge($group['frame']);
            $tags = $rows->pluck('elevation_tag')->all();

            $existing = $this->findMatchingConfiguration($workOrder->business_job_id, [...$tags, (string) $baseTag]);
            // Pre-released doors waiting on the holding work order are moved in by assigning them
            // (assignPreRelease), which takes these rows over; matching here would half-link them.
            if ($existing && $existing->workOrder?->is_pre_release) {
                $skipped++;

                continue;
            }
            if ($existing) {
                if ($existing->work_order_id === null) {
                    $existing->update(['work_order_id' => $workOrder->id]);
                }
                // Elevations for one opening often get created one at a time
                // (LH, then RH, then Frame) — each create fires this sync via
                // FdWoElevation::booted(), so the *first* one may auto-create
                // a config from an incomplete group (e.g. door_only, one
                // tag). Widen the existing config to match as siblings show
                // up; never narrows what's already there.
                $this->widenConfigurationToGroup($existing, (string) $baseTag, $group);
                $this->stampConfigurationOnElevations($rows, $existing);
                $skipped++;

                continue;
            }

            $config = $this->createConfiguration($workOrder, (string) $baseTag, $group);
            $this->stampConfigurationOnElevations($rows, $config);
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped, 'groups' => array_keys($groups)];
    }

    /**
     * @param  array{door: Collection<int, FdWoElevation>, frame: Collection<int, FdWoElevation>}  $group
     */
    private function widenConfigurationToGroup(DoorFrameConfiguration $config, string $baseTag, array $group): void
    {
        if (! $config->canEdit()) {
            return;
        }

        $hasDoor = $group['door']->isNotEmpty();
        $hasFrame = $group['frame']->isNotEmpty();

        $widenedScope = match (true) {
            $config->job_scope === 'door_and_frame' => 'door_and_frame',
            $hasDoor && $hasFrame => 'door_and_frame',
            $hasDoor && $config->job_scope === 'frame_only' => 'door_and_frame',
            $hasFrame && $config->job_scope === 'door_only' => 'door_and_frame',
            default => $config->job_scope,
        };

        if ($widenedScope !== $config->job_scope) {
            $config->update(['job_scope' => $widenedScope]);
        }

        if ($hasDoor) {
            $config->load('doors');
            if ($config->isMergedPair()) {
                return; // already one opening with a tag per leaf
            }
            $existingTags = $config->doors->pluck('door_tag')->all();
            // An opening tagged with the base tag already covers its leaves.
            $covered = in_array($baseTag, $existingTags, true) ? $group['door']->pluck('elevation_tag')->filter(fn ($t) => self::stripLeafSuffix($t) === $baseTag)->all() : [];
            $tags = $this->openingTags($baseTag, $group['door']);
            $newTags = array_diff($tags, $existingTags, $covered);
            if ($newTags === [$baseTag]) {
                // The second leaf just showed up: the first one's tag becomes the opening's.
                $config->doors->filter(fn ($d) => self::stripLeafSuffix($d->door_tag) === $baseTag)->each->delete();
            }
            foreach ($newTags as $tag) {
                DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $tag]);
            }
            if (! empty($newTags)) {
                $config->unsetRelation('doors');
                $config->update(['quantity' => $config->doors()->count()]);
            }
        }
    }

    private function stampConfigurationOnElevations(Collection $elevations, DoorFrameConfiguration $config): void
    {
        foreach ($elevations as $elevation) {
            if ($elevation->door_frame_configuration_id !== $config->id) {
                $elevation->update(['door_frame_configuration_id' => $config->id]);
            }
        }
    }

    /**
     * @return array<string, array{door: Collection<int, FdWoElevation>, frame: Collection<int, FdWoElevation>}>
     */
    private function groupByOpening($elevations): array
    {
        $groups = [];

        foreach ($elevations as $elevation) {
            $type = $elevation->elevationType->name;
            $tag = trim((string) $elevation->elevation_tag);
            if ($tag === '') {
                continue;
            }

            $baseTag = $type === 'Door' ? self::stripLeafSuffix($tag) : $tag;

            $groups[$baseTag] ??= ['door' => collect(), 'frame' => collect()];

            if ($type === 'Door') {
                $groups[$baseTag]['door']->push($elevation);
            } else {
                $groups[$baseTag]['frame']->push($elevation);
            }
        }

        return $groups;
    }

    /**
     * Strips a trailing "-LH"/"-RH"/"-L"/"-R" leaf suffix so a pair's two
     * door elevations resolve to the same base opening tag as their frame.
     */
    public static function stripLeafSuffix(string $tag): string
    {
        return preg_replace('/-(LH|RH|L|R)$/i', '', $tag);
    }

    /**
     * The door tags a group of Door lines stands for. A pair's two leaf lines are one opening, so they count as one
     * tag (the base), the same as a pair made in the configurator; quantities are per opening.
     *
     * @param  Collection<int, FdWoElevation>  $doors
     * @return array<int, string>
     */
    private function openingTags(string $baseTag, Collection $doors): array
    {
        [$leaves, $whole] = $doors->pluck('elevation_tag')->unique()->partition(fn ($t) => self::stripLeafSuffix($t) !== $t);

        return $leaves->count() > 1 ? [$baseTag] : $leaves->merge($whole)->values()->all();
    }

    /** Whether the opening's work order lists two leaves for it. */
    public function hasLeafLines(DoorFrameConfiguration $config): bool
    {
        return FdWoElevation::where('door_frame_configuration_id', $config->id)->where('work_order_id', $config->work_order_id)
            ->whereHas('elevationType', fn ($q) => $q->where('name', 'Door'))->pluck('elevation_tag')
            ->filter(fn ($t) => self::stripLeafSuffix((string) $t) !== (string) $t)->unique()->count() > 1;
    }

    /**
     * The reverse direction: given a configuration (possibly pre-made for a
     * job well before any work order existed), search every Door/Frame
     * elevation on that same business job for one whose opening tag matches
     * this configuration's door_tags, and tie the two together if found —
     * including every sibling elevation in that same opening (e.g. both
     * leaves of a pair plus its frame), not just the one that matched.
     * Used at release time so a long-since-configured opening picks up its
     * work order as soon as one shows up, without waiting on the elevation
     * side to trigger the match first.
     */
    public function linkConfigurationToWorkOrder(DoorFrameConfiguration $config): ?FdWorkOrder
    {
        if ($config->work_order_id) {
            return $config->workOrder;
        }

        $tags = $config->doors->pluck('door_tag')->all();
        if (empty($tags)) {
            return null;
        }

        $baseTags = array_map(fn ($t) => self::stripLeafSuffix($t), $tags);
        $leafTags = array_merge(...array_map(fn ($t) => ["{$t}-LH", "{$t}-RH"], $tags));

        $elevation = FdWoElevation::with('workOrder', 'elevationType')
            ->whereHas('workOrder', fn ($q) => $q->where('business_job_id', $config->business_job_id)->where('is_pre_release', false))
            ->whereHas('elevationType', fn ($q) => $q->whereIn('name', ['Door', 'Frame']))
            ->where(function ($q) use ($tags, $baseTags) {
                $q->whereIn('elevation_tag', [...$tags, ...$baseTags, ...$leafTags]);
            })
            ->first();

        if (! $elevation) {
            return null;
        }

        $config->update(['work_order_id' => $elevation->work_order_id]);

        // Stamp every sibling elevation in the same opening group too (the
        // match above only guarantees finding one of possibly 2-3 rows).
        $workOrderElevations = FdWoElevation::where('work_order_id', $elevation->work_order_id)
            ->with('elevationType')
            ->whereHas('elevationType', fn ($q) => $q->whereIn('name', ['Door', 'Frame']))
            ->get();
        $groups = $this->groupByOpening($workOrderElevations);
        $matchedBaseTag = $elevation->elevationType->name === 'Door'
            ? self::stripLeafSuffix($elevation->elevation_tag)
            : $elevation->elevation_tag;
        if (isset($groups[$matchedBaseTag])) {
            $this->stampConfigurationOnElevations(
                $groups[$matchedBaseTag]['door']->merge($groups[$matchedBaseTag]['frame']),
                $config
            );
        }

        return $elevation->workOrder;
    }

    public function findMatchingConfiguration(int $businessJobId, array $tags): ?DoorFrameConfiguration
    {
        $door = DoorFrameConfigurationDoor::whereIn('door_tag', $tags)
            ->whereHas('configuration', fn ($q) => $q->where('business_job_id', $businessJobId))
            ->with('configuration')
            ->first();

        return $door?->configuration;
    }

    /**
     * @param  array{door: Collection<int, FdWoElevation>, frame: Collection<int, FdWoElevation>}  $group
     */
    private function createConfiguration(FdWorkOrder $workOrder, string $baseTag, array $group): DoorFrameConfiguration
    {
        $hasDoor = $group['door']->isNotEmpty();
        $hasFrame = $group['frame']->isNotEmpty();

        $jobScope = match (true) {
            $hasDoor && $hasFrame => 'door_and_frame',
            $hasDoor => 'door_only',
            default => 'frame_only',
        };

        // A frame-only opening has no door leaf tag of its own — use the
        // shared base tag as the configuration's sole identifying tag.
        // Quantity is always just how many door tags there are — one set of
        // parts per physical opening, same invariant as manual creation.
        $tags = $hasDoor ? $this->openingTags($baseTag, $group['door']) : [$baseTag];

        return DB::transaction(function () use ($workOrder, $jobScope, $tags) {
            $config = DoorFrameConfiguration::create([
                'business_job_id' => $workOrder->business_job_id,
                'work_order_id' => $workOrder->id,
                'job_scope' => $jobScope,
                'quantity' => count($tags),
                'status' => 'draft',
                'notes' => "Auto-matched from work order #{$workOrder->id} ({$workOrder->release_token}).",
            ]);

            foreach ($tags as $tag) {
                DoorFrameConfigurationDoor::create([
                    'configuration_id' => $config->id,
                    'door_tag' => $tag,
                ]);
            }

            return $config;
        });
    }

    /**
     * Pulls an already-configured, not-yet-scheduled opening into a work
     * order's Door Schedule: creates its Door/Frame elevation row(s) (same
     * shape createConfiguration()'s callers already produce) and links both
     * sides. Throws if the configuration is already tied to a work order or
     * belongs to a different business job — callers should check first.
     *
     * @return Collection<int, FdWoElevation>
     */
    public function attachConfigurationToWorkOrder(DoorFrameConfiguration $config, FdWorkOrder $workOrder): Collection
    {
        if ($config->work_order_id) {
            throw new \RuntimeException('This configuration is already tied to a work order.');
        }
        if ($config->business_job_id !== $workOrder->business_job_id) {
            throw new \RuntimeException('This configuration belongs to a different job.');
        }

        return DB::transaction(function () use ($config, $workOrder) {
            $created = $this->createElevationRowsFor($config, $workOrder);
            $config->update(['work_order_id' => $workOrder->id]);

            return $created;
        });
    }

    /**
     * Unlinks a configuration from its work order (e.g. to move a door to another work order): removes the
     * elevation rows it created, and restores it to the active lists. Refused once production has started on
     * any of those rows, since deleting them would lose real work.
     */
    public function detachConfigurationFromWorkOrder(DoorFrameConfiguration $config): void
    {
        if ($config->workOrder?->is_pre_release) {
            throw new \RuntimeException('These doors are pre-released. Assign them to their work order, or undo the pre-release in the configurator.');
        }
        if ($config->status === 'pre_released' && $config->preReleaseWorkOrder?->is_pre_release) {
            $this->returnToPreRelease($config);

            return;
        }

        $elevations = FdWoElevation::where('door_frame_configuration_id', $config->id)->with('stages')->get();

        $started = $elevations->filter(fn ($e) => $e->date_completed
            || $e->stages->contains(fn ($s) => in_array($s->status, ['in_progress', 'complete', 'blocked'], true)));
        if ($started->isNotEmpty()) {
            throw new \RuntimeException('Production has started on '.$started->pluck('elevation_tag')->unique()->implode(', ')." — it can't be moved off this work order.");
        }

        DB::transaction(function () use ($config, $elevations) {
            $elevations->each->delete();
            $config->update(['work_order_id' => null, 'archived' => false, 'archived_at' => null]);
        });
    }

    /**
     * Pre-release: the opening's Door rows go on the work order its doors are released on, ready
     * for production (stages seeded). On the job's holding work order these are the only rows it
     * gets; on a real work order the usual sync fills in whatever is missing.
     *
     * @return Collection<int, FdWoElevation>
     */
    public function createPreReleaseElevations(DoorFrameConfiguration $config, FdWorkOrder $workOrder): Collection
    {
        if (! $workOrder->is_pre_release) {
            return $this->syncElevationsForConfiguration($config)['created'];
        }

        $doorTypeId = FdElevationType::where('name', 'Door')->value('id');
        if (! $doorTypeId) {
            return collect();
        }
        $existing = FdWoElevation::where('door_frame_configuration_id', $config->id)->where('work_order_id', $workOrder->id)
            ->pluck('elevation_tag')->all();

        $rows = collect();
        foreach ($config->desiredElevationLines() as $line) {
            if ($line['type'] !== 'Door' || in_array($line['tag'], $existing, true)) {
                continue;
            }
            $rows->push($this->createElevationRow($workOrder, [
                'elevation_tag' => $line['tag'],
                'elevation_type_id' => $doorTypeId,
                'door_frame_configuration_id' => $config->id,
            ]));
        }

        return $rows;
    }

    /**
     * Moves a pre-released opening from the job's holding work order onto the real work order now
     * issued for it. Its Door rows move across with their stage progress (and onto that work
     * order's draft shipment); its Frame row is taken from the work order's schedule when one was
     * already entered there, else created. A row the work order already had for one of the doors
     * gives way to the moved one when no work has been logged on it.
     *
     * @return Collection<int, FdWoElevation> the rows now on the work order for this opening
     */
    public function assignPreRelease(DoorFrameConfiguration $config, FdWorkOrder $target): Collection
    {
        $holding = $config->workOrder;
        if ($config->status !== 'pre_released' || ! $holding?->is_pre_release) {
            throw new \RuntimeException('Only pre-released doors waiting for their work order can be assigned to one.');
        }
        if ($target->is_pre_release) {
            throw new \RuntimeException('Choose the work order issued for this opening, not a pre-release one.');
        }
        if ($target->business_job_id !== $config->business_job_id) {
            throw new \RuntimeException('This opening belongs to a different job.');
        }
        if ($target->status === 'complete' || $target->archived) {
            throw new \RuntimeException('That work order is complete or archived.');
        }

        return DB::transaction(function () use ($config, $holding, $target) {
            $moving = FdWoElevation::where('door_frame_configuration_id', $config->id)->where('work_order_id', $holding->id)
                ->with(['elevationType', 'stages'])->get();
            $wanted = collect($config->desiredElevationLines())->map(fn ($l) => $l['type'].'|'.$l['tag'])->all();

            // Rows the target already lists for this opening, typed in or imported before the assignment.
            $present = FdWoElevation::where('work_order_id', $target->id)->with(['elevationType', 'stages'])->get()
                ->filter(fn ($e) => in_array($e->elevationType?->name.'|'.$e->elevation_tag, $wanted, true)
                    && in_array($e->door_frame_configuration_id, [null, $config->id], true));

            foreach ($moving as $row) {
                $twin = $present->first(fn ($e) => $e->elevation_type_id === $row->elevation_type_id && $e->elevation_tag === $row->elevation_tag);
                if ($twin) {
                    if (! $this->hasProgress($twin)) {
                        $twin->delete();
                    } elseif (! $this->hasProgress($row)) {
                        $row->delete(); // keep the target's row, which has the work on it

                        continue;
                    } else {
                        throw new \RuntimeException("{$row->elevation_tag} has work logged on both the pre-release and the target work order — clear one before assigning.");
                    }
                }
                $row->update(['work_order_id' => $target->id]);
                try {
                    app(\App\Services\Shipping\WorkOrderShipmentService::class)->attachElevation($row);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to attach moved pre-release door to draft shipment', ['elevation_id' => $row->id, 'message' => $e->getMessage()]);
                }
            }

            // The rest of the opening's rows already entered on the target (its frame) are taken over.
            $present->filter(fn ($e) => $e->door_frame_configuration_id === null && FdWoElevation::whereKey($e->id)->exists())
                ->each(fn ($e) => $e->update(['door_frame_configuration_id' => $config->id]));

            // Un-archive too, in case it was archived with a holding work order closed before this check existed.
            $config->update(['work_order_id' => $target->id, 'archived' => false, 'archived_at' => null]);
            $config->setRelation('workOrder', $target);
            $this->syncElevationsForConfiguration($config);

            return FdWoElevation::where('door_frame_configuration_id', $config->id)->where('work_order_id', $target->id)->get();
        });
    }

    /**
     * Reverses assignPreRelease(): a pre-released opening goes back to the job's holding work order
     * (e.g. it was assigned to the wrong one). The Door rows move back with their progress; the
     * other rows it got on the work order are removed, refused once work is logged on any of them.
     */
    public function returnToPreRelease(DoorFrameConfiguration $config): void
    {
        $holding = $config->preReleaseWorkOrder;
        if (! $holding?->is_pre_release || $config->status !== 'pre_released') {
            throw new \RuntimeException('Only pre-released doors can go back to the pre-release work order.');
        }

        $rows = FdWoElevation::where('door_frame_configuration_id', $config->id)->where('work_order_id', $config->work_order_id)
            ->with(['elevationType', 'stages'])->get();
        [$doors, $others] = $rows->partition(fn ($e) => $e->elevationType?->name === 'Door');
        $started = $others->filter(fn ($e) => $this->hasProgress($e));
        if ($started->isNotEmpty()) {
            throw new \RuntimeException('Production has started on '.$started->pluck('elevation_tag')->unique()->implode(', ')." — it can't be moved off this work order.");
        }

        DB::transaction(function () use ($config, $holding, $doors, $others) {
            $others->each->delete();
            $drafts = \App\Models\Shipment::where('work_order_id', $config->work_order_id)->where('status', 'draft')->get();
            foreach ($doors as $row) {
                $drafts->each(fn ($shipment) => $shipment->elevations()->detach($row->id));
                $row->update(['work_order_id' => $holding->id]);
            }
            $config->update(['work_order_id' => $holding->id, 'archived' => false, 'archived_at' => null]);
            $config->setRelation('workOrder', $holding);
        });
    }

    private function hasProgress(FdWoElevation $elevation): bool
    {
        return (bool) $elevation->date_completed
            || $elevation->stages->contains(fn ($s) => in_array($s->status, ['in_progress', 'complete', 'blocked'], true));
    }

    /**
     * Keeps a configuration's linked elevations in sync with its *current*
     * job_scope/door_tags after they've changed post-creation (e.g.
     * single-to-pair, or scope narrowing). Only ever creates rows that are
     * missing — an elevation that no longer fits the new shape is left
     * exactly as-is (it may carry real completed production work) and
     * reported back under "orphaned" for a human to act on.
     *
     * @return array{created: Collection<int, FdWoElevation>, orphaned: Collection<int, FdWoElevation>}
     */
    public function syncElevationsForConfiguration(DoorFrameConfiguration $config): array
    {
        if (! $config->work_order_id) {
            return ['created' => collect(), 'orphaned' => collect()];
        }

        $workOrder = $config->workOrder;
        $desired = $config->desiredElevationLines();
        $key = fn (string $type, string $tag) => $type.'|'.$tag;

        $linked = FdWoElevation::where('door_frame_configuration_id', $config->id)
            ->with('elevationType')
            ->get();
        $linkedKeys = $linked->map(fn ($e) => $key((string) $e->elevationType?->name, (string) $e->elevation_tag))->all();
        $desiredKeys = array_map(fn ($l) => $key($l['type'], $l['tag']), $desired);

        $missing = array_filter($desired, fn ($l) => ! in_array($key($l['type'], $l['tag']), $linkedKeys, true));

        $created = collect();

        if ($missing) {
            $typeIds = [
                'Door' => FdElevationType::where('name', 'Door')->value('id'),
                'Frame' => FdElevationType::where('name', 'Frame')->value('id'),
            ];

            DB::transaction(function () use (&$created, $missing, $typeIds, $workOrder, $config) {
                foreach ($missing as $line) {
                    if (! $typeIds[$line['type']]) {
                        continue;
                    }
                    $created->push($this->createElevationRow($workOrder, [
                        'elevation_tag' => $line['tag'],
                        'elevation_type_id' => $typeIds[$line['type']],
                        'door_frame_configuration_id' => $config->id,
                    ]));
                }
            });
        }

        // Linked rows that no longer fit the current desired shape — never
        // deleted, only reported.
        $orphaned = $linked->filter(function ($e) use ($desiredKeys, $key) {
            $type = $e->elevationType?->name;

            return in_array($type, ['Door', 'Frame'], true)
                && ! in_array($key($type, (string) $e->elevation_tag), $desiredKeys, true);
        })->values();

        return ['created' => $created, 'orphaned' => $orphaned];
    }

    /**
     * @return Collection<int, FdWoElevation>
     */
    private function createElevationRowsFor(DoorFrameConfiguration $config, FdWorkOrder $workOrder): Collection
    {
        $typeIds = [
            'Door' => FdElevationType::where('name', 'Door')->value('id'),
            'Frame' => FdElevationType::where('name', 'Frame')->value('id'),
        ];

        $rows = collect();
        foreach ($config->desiredElevationLines() as $line) {
            if (! $typeIds[$line['type']]) {
                continue;
            }
            $rows->push($this->createElevationRow($workOrder, [
                'elevation_tag' => $line['tag'],
                'elevation_type_id' => $typeIds[$line['type']],
                'door_frame_configuration_id' => $config->id,
            ]));
        }

        return $rows;
    }

    /**
     * The shared elevation-creation path — same template-set resolution,
     * joint_qty defaulting, and stage seeding as ElevationController::store()
     * (which now delegates here), so an elevation created from the
     * configurator side is production-ready exactly like a manually-added
     * one, not a bare row.
     */
    public function createElevationRow(FdWorkOrder $workOrder, array $attributes): FdWoElevation
    {
        $elevationTypeId = $attributes['elevation_type_id'] ?? null;
        $quantity = $attributes['quantity'] ?? 1;

        $setId = $attributes['template_set_id'] ?? null;
        if ($elevationTypeId && ! $setId) {
            $setId = FdStageTemplateSet::where('elevation_type_id', $elevationTypeId)
                ->where('is_default', true)->value('id')
                ?? FdStageTemplateSet::where('elevation_type_id', $elevationTypeId)
                    ->orderBy('sort_order')->value('id');
        }

        $joinQty = array_key_exists('joint_qty', $attributes) && $attributes['joint_qty'] !== null
            ? (int) $attributes['joint_qty']
            : $this->defaultJointQty($elevationTypeId, $quantity);

        return DB::transaction(function () use ($workOrder, $attributes, $elevationTypeId, $setId, $quantity, $joinQty) {
            $elevation = FdWoElevation::create([
                'work_order_id' => $workOrder->id,
                'elevation_type_id' => $elevationTypeId,
                'template_set_id' => $setId,
                'door_frame_configuration_id' => $attributes['door_frame_configuration_id'] ?? null,
                'elevation_tag' => $attributes['elevation_tag'],
                'quantity' => $quantity,
                'joint_qty' => $joinQty,
                'date_requested' => $attributes['date_requested'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'scope' => $attributes['scope'] ?? 'assemble',
            ]);

            if ($setId) {
                $templates = FdStageTemplate::where('template_set_id', $setId)->orderBy('sort_order')->get();
                foreach ($templates as $tpl) {
                    FdWoStage::create([
                        'elevation_id' => $elevation->id,
                        'work_order_id' => null,
                        'template_id' => $tpl->id,
                        'name' => $tpl->name,
                        'description' => $tpl->description,
                        'sort_order' => $tpl->sort_order,
                        'phase' => $tpl->phase,
                        'blocks_next' => $tpl->blocks_next ?? true,
                        'minutes_per_joint' => $tpl->minutes_per_joint,
                        'status' => 'pending',
                        'assigned_to_id' => $tpl->default_user_id,
                    ]);
                }
            }

            return $elevation;
        });
    }

    /** quantity x the elevation type's standard_joint_count (e.g. 6 per door, 3 per frame), or null when the type has no standard set. */
    private function defaultJointQty(?int $elevationTypeId, int $quantity): ?int
    {
        if (! $elevationTypeId) {
            return null;
        }

        $standard = FdElevationType::find($elevationTypeId)?->standard_joint_count;

        return $standard !== null ? $quantity * $standard : null;
    }
}
