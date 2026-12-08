<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class FdWorkOrder extends Model
{
    protected $table = 'fd_work_orders';

    /**
     * Every lifecycle status a work order may hold. A work order is `pending` until all of its job-level steps
     * are done, then `active` (see refreshPhase()); `on_hold` and `complete` are set by hand.
     */
    public const STATUSES = ['pending', 'active', 'on_hold', 'complete'];

    /** Statuses of a work order that is still open (not complete) — what "open work orders" lists should include. */
    public const OPEN_STATUSES = ['pending', 'active', 'on_hold'];

    /** Set true around bulk creates (seeders/importers) to skip auto-resequencing. */
    public static bool $suspendResequence = false;

    protected static function boot(): void
    {
        parent::boot();

        static::created(function (FdWorkOrder $wo) {
            // A job's pre-release holding work order only carries pre-released door rows: no job steps, no shipment.
            if ($wo->is_pre_release) {
                $wo->refreshPhase(log: false); // nothing to wait for: active

                return;
            }

            // Steps come from the admin-managed templates; later template edits don't touch existing work orders.
            $templates = FdJobStepTemplate::where('active', true)->orderBy('sort_order')->orderBy('id')->get();
            $needsPe = (bool) $wo->businessJob?->requiresPeReview();
            foreach ($templates as $i => $template) {
                FdJobStep::create([
                    'work_order_id' => $wo->id,
                    'name' => $template->name,
                    'sort_order' => $i + 1,
                    // Project Engineer Review only applies to job numbers starting with 1 or 4 (not dates).
                    'status' => ($template->name === FdJobStep::PE_REVIEW && ! $needsPe) ? 'not_required' : 'pending',
                ]);
            }

            // Pending until those steps are done (no steps at all means nothing to wait for).
            $wo->unsetRelation('steps');
            $wo->refreshPhase(log: false);

            // Every work order gets a draft shipment (job numbers starting with 3 are exempt for now).
            try {
                app(\App\Services\Shipping\WorkOrderShipmentService::class)->createDraftFor($wo);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Failed to create draft shipment for work order', ['work_order_id' => $wo->id, 'message' => $e->getMessage()]);
            }
        });
    }

    protected $fillable = [
        'business_job_id', 'release_number', 'release_code', 'date_issued', 'due_date',
        'planned_start_date', 'planned_completion_date', 'planned_start_quarter', 'planned_completion_quarter',
        'material_delivery', 'estimated_minutes_override', 'notes', 'archived', 'priority', 'priority_locked',
        'status', 'completed_at', 'completed_by_user_id', 'completion_email_sent_at', 'is_pre_release',
    ];

    protected $casts = [
        'date_issued' => 'date',
        'due_date' => 'date',
        'planned_start_date' => 'date',
        'planned_completion_date' => 'date',
        'archived' => 'boolean',
        'is_pre_release' => 'boolean',
        'priority_locked' => 'boolean',
        'estimated_minutes_override' => 'integer',
        'completed_at' => 'datetime',
        'completion_email_sent_at' => 'datetime',
    ];

    /** The number given to a job's pre-release holding work order ("WO PRE"). */
    public const PRE_RELEASE_CODE = 'PRE';

    /**
     * The job's open pre-release holding work order — where doors released ahead of their real work
     * order are tracked (stages, CutFlow list, labels) until that work order exists — created on first
     * use. A completed or archived one is left alone and a fresh one ("WO PRE 2", …) is started.
     */
    public static function preReleaseFor(int $businessJobId): self
    {
        $open = static::where('business_job_id', $businessJobId)->where('is_pre_release', true)
            ->where('archived', false)->where('status', '!=', 'complete')->orderBy('id')->first();
        if ($open) {
            return $open;
        }

        $code = self::PRE_RELEASE_CODE;
        for ($n = 2; static::numberTaken($businessJobId, $code); $n++) {
            $code = self::PRE_RELEASE_CODE.' '.$n;
        }

        $wo = static::create([
            'business_job_id' => $businessJobId,
            'release_number' => (int) static::where('business_job_id', $businessJobId)->max('release_number') + 1,
            'release_code' => $code,
            'date_issued' => now()->toDateString(),
            'notes' => 'Holds doors pre-released ahead of their work order. Assign each opening to its work order once it is issued.',
            'priority' => (int) static::where('archived', false)->max('priority') + 1,
            'is_pre_release' => true,
        ]);
        static::resequencePriorities();

        return $wo;
    }

    /** Real work orders only — not a job's pre-release holding work order. */
    public function scopeNotPreRelease($query)
    {
        return $query->where('is_pre_release', false);
    }

    /**
     * A complete or archived work order archives its door/frame configurations (off the configurator, label
     * and package lists; still shown on the job dashboard); re-opening it brings them back.
     */
    public function syncConfigurationArchive(): void
    {
        $complete = $this->status === 'complete' || $this->archived;

        DoorFrameConfiguration::where('work_order_id', $this->id)
            ->where('archived', ! $complete)
            ->update(['archived' => $complete, 'archived_at' => $complete ? now() : null]);
    }

    /**
     * The work order's labour-time estimate: every elevation's effective
     * estimate summed, unless a manual override is set on the work order.
     *
     * @return array{computed: int|null, override: int|null, effective: int|null}
     */
    public function estimateMinutes(): array
    {
        $elevations = $this->relationLoaded('elevations')
            ? $this->elevations
            : $this->elevations()->with(['stages', 'templateSet'])->get();

        $sum = 0;
        $any = false;
        foreach ($elevations as $elev) {
            $eff = $elev->estimateMinutes()['effective'];
            if ($eff !== null) {
                $sum += $eff;
                $any = true;
            }
        }

        $computed = $any ? $sum : null;
        $override = $this->estimated_minutes_override;

        return [
            'computed' => $computed,
            'override' => $override,
            'effective' => $override ?? $computed,
        ];
    }

    /**
     * Estimated labour-time remaining: every elevation's not-yet-complete
     * share summed. Unlike estimateMinutes(), there's no manual override —
     * this always reflects current stage progress.
     *
     * @return array{computed: int|null, effective: int|null}
     */
    public function estimateRemainingMinutes(): array
    {
        $elevations = $this->relationLoaded('elevations')
            ? $this->elevations
            : $this->elevations()->with(['stages', 'templateSet'])->get();

        $sum = 0;
        $any = false;
        foreach ($elevations as $elev) {
            $eff = $elev->remainingMinutes()['effective'];
            if ($eff !== null) {
                $sum += $eff;
                $any = true;
            }
        }

        $computed = $any ? $sum : null;

        return [
            'computed' => $computed,
            'effective' => $computed,
        ];
    }

    /**
     * Rebuild the global `priority` ranking over non-archived, not-yet-complete
     * work orders.
     *
     * Locked WOs keep the position their stored `priority` names (de-duped and
     * clamped into range). Everything else is ordered by due date (nulls last),
     * then issue date, then id, and slotted into the remaining positions.
     * Completed work orders never occupy a ranking slot — any leftover
     * priority from before completion is cleared here regardless of whether
     * anything else is left to rank.
     */
    public static function resequencePriorities(): void
    {
        if (self::$suspendResequence) {
            return;
        }

        DB::transaction(function () {
            self::where('archived', false)
                ->where('status', 'complete')
                ->whereNotNull('priority')
                ->update(['priority' => null]);

            $all = self::where('archived', false)->where('status', '!=', 'complete')->get();
            $total = $all->count();
            if ($total === 0) {
                return;
            }

            $locked = $all->where('priority_locked', true)
                ->sortBy(fn ($w) => [$w->priority === null, $w->priority ?? PHP_INT_MAX, $w->id])
                ->values();

            $reserved = [];   // position (1-based) => wo id
            $cursor = 1;
            foreach ($locked as $w) {
                $want = ($w->priority >= 1 && $w->priority <= $total && ! isset($reserved[$w->priority]))
                    ? (int) $w->priority
                    : null;
                if ($want === null) {
                    while (isset($reserved[$cursor])) {
                        $cursor++;
                    }
                    $want = $cursor;
                }
                $reserved[$want] = $w->id;
            }

            $auto = $all->where('priority_locked', false)
                ->sortBy(fn ($w) => [
                    // On-hold work always ranks below every active one, no
                    // matter how soon its due date is — due date only breaks
                    // ties within each status bucket, not across them.
                    $w->status === 'on_hold' ? 1 : 0,
                    $w->due_date === null,
                    optional($w->due_date)->format('Y-m-d') ?? '9999-99-99',
                    optional($w->date_issued)->format('Y-m-d') ?? '9999-99-99',
                    $w->id,
                ])
                ->values();

            $pos = 1;
            foreach ($auto as $w) {
                while (isset($reserved[$pos])) {
                    $pos++;
                }
                if ((int) $w->priority !== $pos) {
                    self::whereKey($w->id)->update(['priority' => $pos]);
                }
                $pos++;
            }

            foreach ($reserved as $p => $id) {
                self::whereKey($id)->update(['priority' => $p]);
            }
        });
    }

    /**
     * Re-derive `due_date` from the elevations: the earliest elevation
     * `date_requested` wins ("closest date"). Null when no elevation carries a
     * date. Persists only on a real change. Callers should follow with
     * resequencePriorities() so the ranking picks up the move.
     */
    public function recalcDueDateFromElevations(): void
    {
        $earliest = $this->elevations()->whereNotNull('date_requested')->min('date_requested');
        $value = $earliest ? \Illuminate\Support\Carbon::parse($earliest)->format('Y-m-d') : null;

        if (optional($this->due_date)->format('Y-m-d') !== $value) {
            $this->forceFill(['due_date' => $value])->save();
        }
    }

    public function businessJob(): BelongsTo
    {
        return $this->belongsTo(BusinessJob::class, 'business_job_id');
    }

    public function elevations(): HasMany
    {
        return $this->hasMany(FdWoElevation::class, 'work_order_id')->orderBy('created_at')->orderBy('id');
    }

    /** Per-operator planning windows (Work Queue schedule). */
    public function operatorSchedules(): HasMany
    {
        return $this->hasMany(FdWoOperatorSchedule::class, 'work_order_id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'work_order_id');
    }

    public function drawings(): HasMany
    {
        return $this->hasMany(FdWoDrawing::class, 'work_order_id')->orderBy('created_at');
    }

    /** A typed work order number, without any "WO" the user added: "wo-1b" -> "1B". */
    public static function normalizeNumber(?string $input): string
    {
        return strtoupper(preg_replace('/^\s*w\/?o[\s\-#.:]*/i', '', trim((string) $input)));
    }

    /** Whether another work order on the job already has this number. */
    public static function numberTaken(int $businessJobId, string $number, ?int $exceptId = null): bool
    {
        return static::where('business_job_id', $businessJobId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->get()
            ->contains(fn (self $w) => strcasecmp($w->release_token, 'WO '.$number) === 0);
    }

    /**
     * The work order tag, "WO {number}". The number is `release_code`; rows created without one
     * use release_number. Used to build the release label.
     */
    public function getReleaseTokenAttribute(): string
    {
        $code = trim((string) $this->release_code);

        return 'WO '.($code !== '' ? $code : $this->release_number);
    }

    public function releaseLabel(): string
    {
        $jobNumber = $this->businessJob?->job_number ?? '?';

        return "{$jobNumber}-{$this->release_token}";
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(FdUser::class, 'fd_wo_assignments', 'work_order_id', 'user_id')
            ->withTimestamps();
    }

    /** True when every elevation stage is complete (or there are no stages). */
    public function isComplete(): bool
    {
        foreach ($this->elevations as $elev) {
            foreach ($elev->stages as $stage) {
                if (! in_array($stage->status, ['complete', 'not_required'])) {
                    return false;
                }
            }
        }

        return true;
    }

    public function steps(): HasMany
    {
        return $this->hasMany(FdJobStep::class, 'work_order_id')->orderBy('sort_order');
    }

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    public function statusLog(): HasMany
    {
        return $this->hasMany(FdWoStatusLog::class, 'work_order_id')->orderByDesc('created_at');
    }

    /** A pending work order still waiting on its Project Engineer Review step (shown as "Pending PE"). */
    public function isPendingPe(): bool
    {
        return $this->status === 'pending'
            && $this->steps->contains(fn ($s) => $s->name === FdJobStep::PE_REVIEW && ! in_array($s->status, FdJobStep::TERMINAL, true));
    }

    /** True when every work-order-level step is terminal (complete / not_required). */
    public function stepsComplete(): bool
    {
        return $this->steps->every(fn ($s) => in_array($s->status, FdJobStep::TERMINAL, true));
    }

    /**
     * The status a work order should hold given its job steps: `pending` while any are open, `active` once all
     * are done. Only pending/active are derived — on_hold and complete are set by hand and left alone here.
     */
    public function derivedPhase(): string
    {
        $this->unsetRelation('steps');

        return $this->stepsComplete() ? 'active' : 'pending';
    }

    /**
     * Move a pending/active work order to match its job steps (call after any step is added, changed or
     * removed). Logs the change to the status history. Returns true when the status changed.
     */
    public function refreshPhase(bool $log = true): bool
    {
        $from = $this->status ?? 'active'; // a just-created row still carries the column default only in the DB
        if (! in_array($from, ['pending', 'active'], true)) {
            return false;
        }

        $to = $this->derivedPhase();
        if ($to === $from) {
            return false;
        }

        $this->status = $to;
        $this->saveQuietly();

        if ($log) {
            FdWoStatusLog::create([
                'work_order_id' => $this->id,
                'user_id' => auth()->id(),
                'from_status' => $from,
                'to_status' => $to,
                'note' => $to === 'active' ? 'All job steps complete' : 'A job step is open again',
            ]);
        }

        return true;
    }

    /** True when the WO has elevations and every one of them carries a completion date. */
    public function elevationsComplete(): bool
    {
        return $this->elevations->isNotEmpty()
            && $this->elevations->every(fn ($e) => $e->date_completed !== null);
    }

    /**
     * True when every elevation is marked complete AND every WO-level step is
     * done — the point at which the office is prompted to tag the WO complete.
     * Callers must eager-load `elevations.stages` and `steps`.
     */
    public function isReadyToComplete(): bool
    {
        return $this->elevationsComplete() && $this->stepsComplete() && $this->isComplete()
            && $this->waitingPreReleaseOpenings() === 0;
    }

    /**
     * On a job's pre-release holding work order: the openings whose doors still wait here for their real
     * work order. While any do, the holding work order can't be completed or archived — that would archive
     * those openings off the configurator lists with nowhere to go.
     */
    public function waitingPreReleaseOpenings(): int
    {
        if (! $this->is_pre_release) {
            return 0;
        }

        return DoorFrameConfiguration::where('work_order_id', $this->id)->where('status', 'pre_released')->count();
    }

    /** Human-readable reasons the WO is not yet ready to complete. */
    public function completionBlockers(): array
    {
        $reasons = [];
        if ($this->elevations->isEmpty()) {
            $reasons[] = 'No elevations have been added.';
        } elseif (! $this->elevationsComplete()) {
            $open = $this->elevations->filter(fn ($e) => $e->date_completed === null)->count();
            $reasons[] = "{$open} elevation(s) not yet marked complete.";
        }
        if (! $this->stepsComplete()) {
            $open = $this->steps->filter(fn ($s) => ! in_array($s->status, FdJobStep::TERMINAL, true))->count();
            $reasons[] = "{$open} work-order step(s) still open.";
        }
        if ($waiting = $this->waitingPreReleaseOpenings()) {
            $reasons[] = "{$waiting} pre-released opening(s) still waiting here for their work order — assign them first.";
        }

        return $reasons;
    }

    /** Completed or archived: new releases no longer merge into its cut list, they open an add-on list. */
    public function isClosed(): bool
    {
        return $this->status === 'complete' || (bool) $this->archived;
    }

    public function scopeActive($query)
    {
        return $query->where('archived', false);
    }
}
