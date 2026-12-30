<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DoorFrameConfiguration extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_job_id',
        'work_order_id',
        'job_reservation_id',
        'job_scope',
        'quantity',
        'duplicate_group_id',
        'status',
        'archived',
        'archived_at',
        'cutflow_include_frame',
        'cutflow_include_door',
        'cutflow_supplement',
        'pre_release_work_order_id',
        'doors_pre_released_at',
        'notes',
        'created_by_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'archived' => 'boolean',
        'cutflow_include_frame' => 'boolean',
        'cutflow_include_door' => 'boolean',
        'inventory_reserved' => 'boolean',
        'archived_at' => 'datetime',
        'doors_pre_released_at' => 'datetime',
        'parts_consumed_at' => 'datetime',
        'rule_signatures' => 'array',
    ];

    protected $appends = [
        'status_label',
        'scope_label',
    ];

    // Job scope configuration
    public static $jobScopes = [
        'door_and_frame' => 'Door and Frame',
        'frame_only' => 'Frame Only',
        'door_only' => 'Door Only',
    ];

    // Status configuration
    public static $statuses = [
        'draft' => 'Draft',
        'reserved' => 'Reserved',
        'pre_released' => 'Pre-released',
        'cut_released' => 'Cut Released',
        'released' => 'Released',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'on_hold' => 'On Hold',
        'cancelled' => 'Cancelled',
    ];

    /** Configurations not archived by a completed work order. */
    public function scopeNotArchived($query)
    {
        return $query->where('archived', false);
    }

    /**
     * Get the business job this configuration belongs to
     */
    public function businessJob()
    {
        return $this->belongsTo(BusinessJob::class, 'business_job_id');
    }

    /**
     * The work order that will actually produce this configuration, once one
     * exists. Null for a job pre-configured ahead of production scheduling.
     */
    public function workOrder()
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    /**
     * The work order whose CutFlow list took this opening's door cuts when its doors were pre-released —
     * the job's holding work order, or the real one if the opening already had it. Stays set after the
     * opening moves on, so the door lines stay where they were cut.
     */
    public function preReleaseWorkOrder()
    {
        return $this->belongsTo(FdWorkOrder::class, 'pre_release_work_order_id');
    }

    /** Whether this opening's doors went to the shop ahead of the rest (see preRelease). */
    public function doorsPreReleased(): bool
    {
        return $this->doors_pre_released_at !== null;
    }

    /** Pre-released and still on the job's holding work order: waiting for its real work order. */
    public function awaitingWorkOrder(): bool
    {
        return $this->status === 'pre_released'
            && $this->work_order_id !== null
            && $this->work_order_id === $this->pre_release_work_order_id
            && (bool) $this->workOrder?->is_pre_release;
    }

    /** The status an un-release goes back to: pre-released doors stay locked; otherwise reserved/draft. */
    public function unreleasedStatus(): string
    {
        if ($this->doorsPreReleased()) {
            return 'pre_released';
        }

        return $this->inventory_reserved ? 'reserved' : 'draft';
    }

    /**
     * The production elevation row(s) this configuration specs — 1-3 rows
     * per opening (e.g. a pair = 2 Door elevations + 1 Frame elevation).
     * See ElevationConfigurationMatcher for how the link gets stamped.
     */
    /**
     * Whether every door on a job is built: each opening that isn't cancelled has work order lines, all complete.
     * One with no lines yet still counts as open, unless it is archived.
     */
    public static function allFinishedForJob(int $businessJobId): bool
    {
        $openings = static::where('business_job_id', $businessJobId)->where('status', '!=', 'cancelled')
            ->withCount(['elevations', 'elevations as open_lines_count' => fn ($q) => $q->whereNull('date_completed')])->get();

        return $openings->isNotEmpty()
            && $openings->every(fn ($c) => $c->open_lines_count === 0 && ($c->elevations_count > 0 || $c->archived));
    }

    public function elevations()
    {
        return $this->hasMany(FdWoElevation::class, 'door_frame_configuration_id');
    }

    /**
     * The reservation that commits this configuration's generated BOM
     * (frame + door + hardware parts) against real inventory. Set on
     * release — see ConfigurationReservationBridge.
     */
    public function jobReservation()
    {
        return $this->belongsTo(JobReservation::class, 'job_reservation_id');
    }

    /**
     * Get the user who created this configuration
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Get door tags for this configuration
     */
    public function doors()
    {
        return $this->hasMany(DoorFrameConfigurationDoor::class, 'configuration_id');
    }

    /**
     * Other configurations created alongside this one via bulk duplication
     * that are still linked to it (share duplicate_group_id). Empty when
     * this configuration was never duplicated, or has since been unlinked.
     */
    public function linkedSiblings()
    {
        return self::where('duplicate_group_id', $this->duplicate_group_id)
            ->where('id', '!=', $this->id)
            ->when(! $this->duplicate_group_id, fn ($q) => $q->whereRaw('1 = 0'));
    }

    /**
     * Get opening specifications
     */
    public function openingSpecs()
    {
        return $this->hasOne(DoorFrameOpeningSpec::class, 'configuration_id');
    }

    /** What the door schedule said, for a configuration created from one. */
    public function scheduleEntry()
    {
        return $this->hasOne(DoorFrameScheduleEntry::class, 'configuration_id');
    }

    /**
     * Get frame configuration
     */
    public function frameConfig()
    {
        return $this->hasOne(DoorFrameFrameConfig::class, 'configuration_id');
    }

    /**
     * Get door configurations
     */
    /**
     * Opening degree for the overhead stop matrix — set on the Opening tab and shared by the door and the frame.
     */
    public function openingAngle(?string $leaf = null): int
    {
        $specs = $this->openingSpecs;
        if ($leaf === 'inactive' && $specs?->opening_type === 'pair' && $specs->opening_angle_inactive) {
            return (int) $specs->opening_angle_inactive;
        }

        return (int) ($specs?->opening_angle ?? $this->doorConfigs->first()?->opening_angle ?? 90);
    }

    public function doorConfigs()
    {
        return $this->hasMany(DoorFrameDoorConfig::class, 'configuration_id')->orderByRaw("CASE leaf WHEN 'active' THEN 0 WHEN 'inactive' THEN 1 ELSE 2 END")->orderBy('id');
    }

    /**
     * A pair built by merging two configurations: one door config and one door tag per leaf. Different from a
     * pair imported under a single tag, which has one door config covering both leaves.
     */
    public function isMergedPair(): bool
    {
        return $this->doorConfigs->whereNotNull('leaf')->count() === 2
            || $this->doors->whereNotNull('leaf')->count() === 2;
    }

    /**
     * Get hardware items linked to this configuration
     */
    public function hardwareLinks()
    {
        return $this->hasMany(ConfiguratorHwlibLink::class, 'configuration_id');
    }

    public function appliedHardwareSets()
    {
        return $this->belongsToMany(ConfiguratorHwlibSet::class, 'door_frame_configuration_hwlib_sets', 'configuration_id', 'set_id')
            ->withPivot('applied_at');
    }

    /**
     * Get the generated hardware BOM parts
     */
    public function hardwareParts()
    {
        return $this->hasMany(DoorFrameHardwarePart::class, 'configuration_id');
    }

    /**
     * Check if configuration includes frame
     */
    public function includesFrame()
    {
        return in_array($this->job_scope, ['door_and_frame', 'frame_only']);
    }

    /**
     * Check if configuration includes door
     */
    public function includesDoor()
    {
        return in_array($this->job_scope, ['door_and_frame', 'door_only']);
    }

    /** 2 for a pair opening, else 1 — each leaf is its own production line. */
    public function leavesPerDoor(): int
    {
        return $this->openingSpecs?->opening_type === 'pair' ? 2 : 1;
    }

    /**
     * The work order lines this configuration produces, one per leaf and per frame: for every door tag, a
     * single gets one Door line (the tag), a pair gets two (tag-LH, tag-RH), and each tag gets one Frame
     * line (the tag) when the scope includes frames. Frame-only scope has no Door lines.
     *
     * @return array<int, array{type: string, tag: string}>
     */
    public function desiredElevationLines(): array
    {
        $this->loadMissing(['doors', 'openingSpecs']);
        $lines = [];

        $merged = $this->doors->whereNotNull('leaf')->count() === 2;

        foreach ($this->doors->sortBy(fn ($d) => $d->leaf === 'inactive' ? 1 : 0)->values() as $i => $door) {
            if ($merged) {
                // Each tag is its own leaf (one Door line each); the pair hangs in a single frame.
                if ($this->includesDoor()) {
                    $lines[] = ['type' => 'Door', 'tag' => $door->door_tag];
                }
                if ($this->includesFrame() && $i === 0) {
                    $lines[] = ['type' => 'Frame', 'tag' => $door->door_tag];
                }

                continue;
            }
            if ($this->includesDoor()) {
                if ($this->leavesPerDoor() === 2) {
                    $lines[] = ['type' => 'Door', 'tag' => $door->door_tag.'-LH'];
                    $lines[] = ['type' => 'Door', 'tag' => $door->door_tag.'-RH'];
                } else {
                    $lines[] = ['type' => 'Door', 'tag' => $door->door_tag];
                }
            }
            if ($this->includesFrame()) {
                $lines[] = ['type' => 'Frame', 'tag' => $door->door_tag];
            }
        }

        return $lines;
    }

    /**
     * Get formatted status label
     */
    public function getStatusLabelAttribute()
    {
        return self::$statuses[$this->status] ?? $this->status;
    }

    /**
     * Get formatted scope label
     */
    public function getScopeLabelAttribute()
    {
        return self::$jobScopes[$this->job_scope] ?? $this->job_scope;
    }

    /**
     * Check if configuration can be edited
     */
    public function canEdit()
    {
        return in_array($this->status, ['draft', 'reserved', 'on_hold']);
    }

    /**
     * The frame (series, transom, threshold, frame parts) stays editable while only the doors are
     * pre-released; the opening sizes, door and hardware are locked with the doors.
     */
    public function canEditFrame()
    {
        return $this->canEdit() || $this->status === 'pre_released';
    }

    /**
     * Hardware (links, prep values, BOM) stays editable once the cut list has gone to CutFlow
     * ("cut_released"); the rest of the opening locks until it is un-released.
     */
    public function canEditHardware()
    {
        return $this->canEdit() || $this->status === 'cut_released';
    }

    /**
     * Check if configuration is complete
     */
    public function isComplete()
    {
        // Check required relationships exist
        if (! $this->openingSpecs) {
            return false;
        }

        if ($this->includesFrame() && ! $this->frameConfig) {
            return false;
        }

        if ($this->includesDoor() && $this->doorConfigs->isEmpty()) {
            return false;
        }

        return true;
    }

    /**
     * Get validation errors
     */
    public function getValidationErrors()
    {
        $errors = [];

        if (! $this->openingSpecs) {
            $errors[] = 'Opening specifications are required';
        }

        if ($this->includesFrame() && ! $this->frameConfig) {
            $errors[] = 'Frame configuration is required';
        }

        if ($this->includesDoor() && $this->doorConfigs->isEmpty()) {
            $errors[] = 'Door configuration is required';
        }

        return $errors;
    }
}
