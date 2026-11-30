<?php

namespace App\Models\CutFlow;

use App\Models\FdWorkOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CutJob extends Model
{
    protected $connection = 'cutflow';

    protected $fillable = [
        'name',
        'work_order_id',
        'sequence',
        'bom_diverged_at',
    ];

    protected $casts = ['bom_diverged_at' => 'datetime'];

    /**
     * Name to print on labels: the ForgeDesk job's name when this cut job came
     * from a work order, else the cut job's own name (CSV imports).
     */
    public function labelJobName(): string
    {
        $name = $this->work_order_id
            ? FdWorkOrder::with('businessJob')->find($this->work_order_id)?->businessJob?->job_name
            : null;

        return trim((string) $name) ?: (string) $this->name;
    }

    /**
     * Sets `job_title` and `release_label` on each job for display: the
     * ForgeDesk job's name and its work order tag (e.g. "WO1") when the cut
     * job came from a work order, else the cut job's own name and no release.
     * Work orders live in the main DB, so they're loaded in one query for the
     * whole set rather than per job. Returns the jobs sorted by title, then
     * release number.
     */
    public static function withDisplayLabels(Collection $jobs): Collection
    {
        $workOrders = FdWorkOrder::with('businessJob')
            ->whereIn('id', $jobs->pluck('work_order_id')->filter()->all())
            ->get()
            ->keyBy('id');

        return $jobs->each(function (CutJob $job) use ($workOrders) {
            $wo = $job->work_order_id ? $workOrders->get($job->work_order_id) : null;

            $job->setAttribute('job_title', trim((string) $wo?->businessJob?->job_name) ?: $job->name);
            $release = (string) $wo?->release_token;
            if ($wo && ($job->sequence ?? 1) > 1) {
                $release = trim($release.' · Add-on '.($job->sequence - 1));
            }
            $job->setAttribute('release_label', $release);
            $job->setAttribute('release_sort', (string) $wo?->release_token);
        })->sortBy([
            fn ($a, $b) => strcasecmp($a->job_title, $b->job_title),
            fn ($a, $b) => strnatcasecmp($a->release_sort, $b->release_sort),
        ])->values();
    }

    /**
     * Ids of cut lists with nothing left to cut: has parts, and every part's qty_remaining is 0.
     * A list with no parts yet is not "completed".
     *
     * @return array<int>
     */
    public static function completedIds(): array
    {
        return Part::query()
            ->groupBy('cut_job_id')
            ->havingRaw('sum(qty_remaining) <= 0')
            ->pluck('cut_job_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function parts()
    {
        return $this->hasMany(Part::class);
    }
}
