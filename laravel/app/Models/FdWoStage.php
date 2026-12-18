<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FdWoStage extends Model
{
    protected $table = 'fd_wo_stages';

    /** Every status a stage may hold. */
    public const STATUSES = ['pending', 'in_progress', 'complete', 'blocked', 'not_required', 'on_hold'];

    /** Statuses that count as "done" for gating purposes. */
    public const TERMINAL = ['complete', 'not_required'];

    protected $fillable = [
        'work_order_id', 'elevation_id', 'template_id', 'name', 'description',
        'sort_order', 'phase', 'blocks_next', 'minutes_per_joint', 'status', 'assigned_to_id', 'completed_by_id', 'started_at', 'completed_at', 'notes',
    ];

    protected static function booted(): void
    {
        // Programming steps default to the shop's programmer, whichever path created them (templates,
        // configurator sync, manual add). An explicit assignee on create is respected.
        static::created(function (FdWoStage $stage) {
            if ($stage->assigned_to_id || ! $stage->isProgramming()) {
                return;
            }
            if ($programmer = self::defaultProgrammerId()) {
                $stage->syncAssignees([$programmer]);
            }
        });

        // Here rather than in each controller: steps are finished from the kiosk, the office, the queue and the cut list.
        static::updated(function (FdWoStage $stage) {
            if ($stage->wasChanged('status') && $stage->isTerminal() && $stage->elevation_id) {
                FdWoElevation::find($stage->elevation_id)?->closeIfFinished($stage);
            }
        });
    }

    /** True for any step whose name contains "program" (Program, Programmed, CNC Programming). */
    public function isProgramming(): bool
    {
        return str_contains(mb_strtolower((string) $this->name), 'program');
    }

    /** The Door / Frame "Inspection" step: completed by signing off the packet's inspection points. */
    public function isInspection(): bool
    {
        return mb_strtolower(trim((string) $this->name)) === 'inspection';
    }

    public static function defaultProgrammerId(): ?int
    {
        $name = config('fabrication.default_programmer');

        return $name ? FdUser::where('active', true)->where('name', $name)->value('id') : null;
    }

    /** Gate ordering key: explicit phase, or the row's sort_order when unset. */
    public function getEffectivePhaseAttribute(): int
    {
        return $this->phase ?? $this->sort_order;
    }

    protected $casts = [
        'blocks_next' => 'boolean',
        'minutes_per_joint' => 'decimal:2',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL, true);
    }

    /**
     * Stages that are "in play": pending/in_progress, on an open elevation of a
     * live work order. Joins `e` (fd_wo_elevations) and `w` (fd_work_orders) so
     * callers can order by `w.priority` / `e.date_requested`.
     */
    public function scopeActionable($query)
    {
        return $query
            ->select('fd_wo_stages.*')
            ->join('fd_wo_elevations as e', 'e.id', '=', 'fd_wo_stages.elevation_id')
            ->join('fd_work_orders as w', 'w.id', '=', 'e.work_order_id')
            ->whereIn('fd_wo_stages.status', ['pending', 'in_progress'])
            ->whereNull('e.date_completed')
            ->where('w.archived', false);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(FdWorkOrder::class, 'work_order_id');
    }

    public function elevation(): BelongsTo
    {
        return $this->belongsTo(FdWoElevation::class, 'elevation_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'assigned_to_id');
    }

    /**
     * Every operator this stage is assigned to. A stage in multiple operators'
     * queues is still one row — whoever moves it to a terminal status clears it
     * for all of them.
     */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(FdUser::class, 'fd_wo_stage_assignees', 'stage_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * The single writer for stage assignment. Keeps the assignees pivot and the
     * legacy `assigned_to_id` "primary assignee" column in sync. Pass an empty
     * array to unassign entirely.
     */
    public function syncAssignees(array $userIds): void
    {
        $ids = collect($userIds)
            ->map(fn ($v) => (int) $v)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->assignees()->sync($ids);

        $primary = $ids[0] ?? null;
        if ((int) $this->assigned_to_id !== (int) $primary) {
            $this->assigned_to_id = $primary;
            $this->save();
        }

        // An operator taken off their last open stage of a work order loses their schedule window on it.
        if ($woId = $this->work_order_id ?? $this->elevation()->value('work_order_id')) {
            FdWoOperatorSchedule::pruneFor((int) $woId);
        }
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'completed_by_id');
    }

    public function log(): HasMany
    {
        return $this->hasMany(FdStageLog::class, 'stage_id')->orderBy('created_at');
    }
}
