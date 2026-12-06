<?php

namespace App\Services;

use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\Part;
use App\Models\FdWorkOrder;
use App\Support\Dimension;
use Illuminate\Support\Collection;

/**
 * Data for the printed work order packet (header, elevations, then every cut list linked to the work order)
 * and for a single printed cut list. Cut list items print as a shop pick sheet: grouped by profile and finish,
 * longest first, with a box to tick off.
 */
class WorkOrderPrintService
{
    public function workOrder(FdWorkOrder $wo): array
    {
        $wo->loadMissing(['businessJob', 'elevations.elevationType', 'assignedUsers']);
        $job = $wo->businessJob;

        $cutLists = CutJob::where('work_order_id', $wo->id)->orderBy('sequence')->orderBy('id')->get()
            ->map(fn (CutJob $c) => $this->cutListSection($c, $wo))->all();

        return [
            'title' => $wo->releaseLabel(),
            'job' => $job?->job_name,
            'facts' => array_filter([
                'Job #' => $job?->job_number,
                'Work order' => $wo->release_token,
                'Status' => ucwords(str_replace('_', ' ', (string) $wo->status)),
                'Issued' => $wo->date_issued?->format('M j, Y'),
                'Due' => $wo->due_date?->format('M j, Y'),
                'PM' => $job?->project_manager,
                'Material' => $wo->material_delivery,
                'Assigned' => $wo->assignedUsers->pluck('name')->implode(', '),
            ], fn ($v) => $v !== null && $v !== ''),
            'notes' => trim((string) $wo->notes),
            'elevations' => $wo->elevations->map(fn ($e) => [
                'tag' => (string) $e->elevation_tag,
                'type' => (string) $e->elevationType?->name,
                'qty' => (int) ($e->quantity ?: 1),
                'scope' => ucfirst((string) ($e->scope ?? 'assemble')),
                'notes' => trim((string) $e->notes),
                'done' => $e->date_completed?->format('M j, Y'),
            ])->all(),
            'cut_lists' => $cutLists,
        ];
    }

    public function cutList(CutJob $cutList): array
    {
        $wo = $cutList->work_order_id ? FdWorkOrder::with('businessJob')->find($cutList->work_order_id) : null;

        return [
            'title' => $cutList->name,
            'job' => $wo?->businessJob?->job_name,
            'facts' => array_filter([
                'Job #' => $wo?->businessJob?->job_number,
                'Work order' => $wo?->release_token,
                'Due' => $wo?->due_date?->format('M j, Y'),
            ]),
            'cut_lists' => [$this->cutListSection($cutList, $wo)],
        ];
    }

    private function cutListSection(CutJob $cutList, ?FdWorkOrder $wo): array
    {
        $parts = Part::where('cut_job_id', $cutList->id)->get();
        $sequence = (int) ($cutList->sequence ?? 1);

        return [
            'name' => $cutList->name.($wo && $sequence > 1 ? ' · Add-on '.($sequence - 1) : ''),
            'pieces' => (int) $parts->sum('qty_original'),
            'groups' => $this->groups($parts),
        ];
    }

    /** Parts by profile + finish, profiles in name order, each one's pieces longest first, identical lines merged. */
    private function groups(Collection $parts): array
    {
        return $parts->groupBy(fn (Part $p) => $p->name."\0".$p->finish)
            ->sortKeysUsing(fn ($a, $b) => strnatcasecmp($a, $b))
            ->map(function (Collection $rows) {
                $first = $rows->first();

                return [
                    'name' => (string) $first->name,
                    'finish' => (string) $first->finish,
                    'pieces' => (int) $rows->sum('qty_original'),
                    'rows' => $rows->sortBy([
                        fn ($a, $b) => $b->dimension_inches <=> $a->dimension_inches,
                        fn ($a, $b) => strnatcasecmp((string) $a->phase, (string) $b->phase),
                    ])->map(fn (Part $p) => [
                        'qty' => (int) $p->qty_original,
                        'length' => Dimension::toFraction((float) $p->dimension_inches).'"',
                        'angles' => $this->angles($p),
                        'tag' => (string) $p->phase,
                        'description' => trim((string) $p->description),
                    ])
                        // Identical lines (same length, angles, tag and description) print once with their total.
                        ->groupBy(fn ($r) => implode("\0", [$r['length'], $r['angles'], $r['tag'], $r['description']]))
                        ->map(fn ($same) => ['qty' => $same->sum('qty')] + $same->first())
                        ->values()->all(),
                ];
            })->values()->all();
    }

    /** "45° / 90°" when either end is set, blank when both are square-cut by default. */
    private function angles(Part $p): string
    {
        if ($p->left_cut_angle === null && $p->right_cut_angle === null) {
            return '';
        }
        $fmt = fn ($a) => $a === null ? '90°' : rtrim(rtrim(number_format((float) $a, 2, '.', ''), '0'), '.').'°';

        return $fmt($p->left_cut_angle).' / '.$fmt($p->right_cut_angle);
    }
}
