<?php

namespace App\Models;

use App\Services\Configurator\ElevationConfigurationMatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

class FdWoElevation extends Model
{
    protected $table = 'fd_wo_elevations';

    protected $fillable = [
        'work_order_id', 'elevation_type_id', 'template_set_id', 'door_frame_configuration_id', 'elevation_tag',
        'quantity', 'joint_qty', 'date_requested', 'previously_delivered_on', 'previously_delivered_note', 'previously_delivered_by', 'previously_delivered_marked_at', 'date_completed', 'completed_by_id', 'notes', 'scope',
    ];

    protected $casts = [
        'date_requested' => 'date',
        'date_completed' => 'date',
        'joint_qty' => 'integer',
    ];

    protected static function booted(): void
    {
        // Every Door/Frame elevation should have a matching configurator
        // record going forward. Best-effort: a failure here (e.g. the
        // elevation type isn't Door/Frame, or the matcher errors) must never
        // block creating the elevation itself, which is the primary,
        // load-bearing action.
        static::created(function (FdWoElevation $elevation) {
            try {
                app(\App\Services\Shipping\WorkOrderShipmentService::class)->attachElevation($elevation);
            } catch (\Throwable $e) {
                Log::error('Failed to attach elevation to draft shipment', ['elevation_id' => $elevation->id, 'message' => $e->getMessage()]);
            }

            // QC sampling draw. Like the shipment attach, it must never block creating the line.
            try {
                app(\App\Services\Quality\InspectionSampler::class)->selectFor($elevation);
            } catch (\Throwable $e) {
                Log::error('Failed to draw the QC inspection sample for an elevation', ['elevation_id' => $elevation->id, 'message' => $e->getMessage()]);
            }

            if (! in_array($elevation->elevationType?->name, ['Door', 'Frame'], true)) {
                return;
            }

            // Created straight from a configuration (attach / sync): already linked, nothing to match. Matching
            // would also mistake a pair's "-LH"/"-RH" leaf lines for unconfigured openings.
            if ($elevation->door_frame_configuration_id) {
                return;
            }

            try {
                app(ElevationConfigurationMatcher::class)->syncWorkOrder($elevation->workOrder);
            } catch (\Throwable $e) {
                Log::error('Failed to auto-match configurator configuration for elevation', [
                    'elevation_id' => $elevation->id,
                    'message' => $e->getMessage(),
                ]);
            }
        });

        // Finished before the truck left but only marked so afterwards: it was never a part delivery.
        static::updated(function (FdWoElevation $elevation) {
            if ($elevation->date_completed && $elevation->wasChanged('date_completed')) {
                app(\App\Services\Shipping\WorkOrderShipmentService::class)->clearIncompleteTags($elevation);
                // A line picked for QC shows up for inspection only once it is finished.
                app(\App\Services\Quality\InspectionSampler::class)->reveal($elevation);
            } elseif ($elevation->wasChanged('date_completed')) {
                app(\App\Services\Quality\InspectionSampler::class)->hide([$elevation->id]);
            }

            if ($elevation->wasChanged('date_completed')) {
                app(\App\Services\Configurator\DoorPartConsumer::class)->linesChanged([$elevation->door_frame_configuration_id]);
            }
        });

        // The draw stays on record for the audit; it just no longer needs an inspection.
        static::deleting(function (FdWoElevation $elevation) {
            app(\App\Services\Quality\InspectionSampler::class)->void($elevation);
        });
    }

    /**
     * Completes the elevation once its last open step is done (`$last`, which gives the date and the credit).
     * An elevation whose steps are all "not required" had no work to finish, so that is left to a person.
     */
    public function closeIfFinished(FdWoStage $last): void
    {
        if ($this->date_completed) {
            return;
        }
        $stages = $this->stages()->get();
        if (! $stages->every(fn ($s) => $s->isTerminal()) || ! $stages->contains('status', 'complete')) {
            return;
        }

        $at = $last->completed_at ?? now();
        // A backdated completion is a plain date; a real one is UTC, which in the evening is already tomorrow.
        $this->date_completed = $at->format('H:i:s') === '00:00:00'
            ? $at->toDateString()
            : $at->copy()->setTimezone(\App\Services\CutFlow\CutStationStats::SHOP_TIMEZONE)->toDateString();
        $this->completed_by_id = $last->completed_by_id;
        $this->save();
    }

    public function shipments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Shipment::class, 'shipment_elevations', 'elevation_id', 'shipment_id')
            ->withPivot(['quantity', 'partial', 'partial_note'])->withTimestamps();
    }

    /**
     * The line's effective "minutes per joint": the sum of the per-step rates
     * when any step sets one, otherwise the tier-level fallback rate.
     */
    public function minutesPerJoint(): float
    {
        $stages = $this->relationLoaded('stages') ? $this->stages : $this->stages()->get();

        $stepRates = $stages->map(fn ($s) => $s->minutes_per_joint)->filter(fn ($v) => $v !== null);
        if ($stepRates->isNotEmpty()) {
            return (float) $stepRates->sum();
        }

        $set = $this->relationLoaded('templateSet') ? $this->templateSet : $this->templateSet()->first();

        return (float) ($set?->minutes_per_joint ?? 0);
    }

    /**
     * Time estimate for this line: joint quantity x the summed per-joint rate.
     * Null when either side is missing — nothing to contribute to the total.
     *
     * @return array{computed: int|null, rate: float, effective: int|null}
     */
    public function estimateMinutes(): array
    {
        $rate = $this->minutesPerJoint();
        $joints = $this->joint_qty;

        $computed = ($joints !== null && $rate > 0)
            ? (int) round($joints * $rate)
            : null;

        return [
            'computed' => $computed,
            'rate' => $rate,
            'effective' => $computed,
        ];
    }

    /**
     * Time estimate for the portion of this line not yet complete. Mirrors
     * estimateMinutes(), but when per-step rates exist it only sums the rate
     * for stages that aren't terminal yet, so a partially-worked line only
     * counts its open steps' share. A line with no per-step rates (only a
     * tier-level fallback) can't be split by stage, so its full rate counts
     * as remaining until the whole line is marked complete.
     *
     * @return array{computed: int|null, rate: float, effective: int|null}
     */
    public function remainingMinutes(): array
    {
        if ($this->date_completed) {
            return ['computed' => 0, 'rate' => 0.0, 'effective' => 0];
        }

        $stages = $this->relationLoaded('stages') ? $this->stages : $this->stages()->get();
        $stepRates = $stages->map(fn ($s) => $s->minutes_per_joint)->filter(fn ($v) => $v !== null);

        $rate = $stepRates->isNotEmpty()
            ? (float) $stages->filter(fn ($s) => $s->minutes_per_joint !== null && ! $s->isTerminal())->sum('minutes_per_joint')
            : $this->minutesPerJoint();

        $joints = $this->joint_qty;
        $computed = ($joints !== null && $rate > 0) ? (int) round($joints * $rate) : null;

        return [
            'computed' => $computed,
            'rate' => $rate,
            'effective' => $computed,
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    public function elevationType(): BelongsTo
    {
        return $this->belongsTo(FdElevationType::class, 'elevation_type_id');
    }

    public function doorFrameConfiguration(): BelongsTo
    {
        return $this->belongsTo(DoorFrameConfiguration::class, 'door_frame_configuration_id');
    }

    public function templateSet(): BelongsTo
    {
        return $this->belongsTo(FdStageTemplateSet::class, 'template_set_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'completed_by_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(FdWoStage::class, 'elevation_id')->orderBy('sort_order');
    }

    public function doorInspection(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DoorInspection::class, 'elevation_id');
    }

    /** A door or frame line built from a configurator opening: it has a packet sheet (and inspection points). */
    public function hasPacket(): bool
    {
        return $this->door_frame_configuration_id !== null
            && in_array($this->elevationType?->name, ['Door', 'Frame'], true);
    }

    public function inspectionSample(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ElevationInspectionSample::class, 'elevation_id');
    }

    public function qualityInspections(): HasMany
    {
        return $this->hasMany(QualityInspection::class, 'elevation_id')->orderByDesc('inspected_at')->orderByDesc('id');
    }

    public function programs(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(FabProgram::class, 'elevation_programs', 'elevation_id', 'fab_program_id')
            ->withPivot('recorded_by_user_id')->withTimestamps();
    }

    public function qualityReports(): HasMany
    {
        return $this->hasMany(QualityReport::class, 'elevation_id');
    }
}
