<?php

namespace App\Mcp\Tools;

use App\Models\BusinessJob;
use App\Models\JobReservationItem;
use App\Models\User;
use App\Support\Search;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class GetJob extends ReadOnlyTool
{
    protected string $name = 'get_job';

    protected string $description = 'Look up a job by number, name or customer. One match returns the job with its material reservations, work orders and shipments; several return a list to choose from.';

    private const MAX_ROWS = 50;

    protected function permission(): string
    {
        return 'jobs.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'job' => $schema->string()->description('A job number (best), or words from the job or customer name.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['job' => 'required|string|max:200'];
    }

    protected function read(array $args, User $user): array|string
    {
        $term = trim($args['job']);
        $job = BusinessJob::whereRaw('LOWER(job_number) = ?', [mb_strtolower($term)])->first();

        if (! $job) {
            $query = Search::apply(BusinessJob::query(), $term, ['job_number', 'job_name', 'customer_name']);
            $total = $query->count();
            if ($total === 0) {
                return "No job matches \"{$term}\".";
            }
            if ($total > 1) {
                return [
                    'total_matches' => $total,
                    'matches' => $query->latest('id')->limit(self::MAX_ROWS)->get()->map(fn (BusinessJob $j) => [
                        'job_number' => $j->job_number,
                        'job_name' => $j->job_name,
                        'customer_name' => $j->customer_name,
                        'status' => $j->status,
                    ])->all(),
                ];
            }

            // The search forgives typos, so this may be a neighbouring job number: say so.
            return ['match_note' => "No job is numbered \"{$term}\". This is the only job whose number, name or customer resembles it; confirm it is the right one."]
                + $this->detail($query->first(), $user);
        }

        return $this->detail($job, $user);
    }

    /** @return array<string, mixed> */
    private function detail(BusinessJob $job, User $user): array
    {
        $out = [
            'job_number' => $job->job_number,
            'job_name' => $job->job_name,
            'customer_name' => $job->customer_name,
            'status' => $job->status,
            'project_manager' => $job->project_manager,
            'superintendent' => $job->superintendent,
            'site_address' => $job->site_address,
            'contact_name' => $job->contact_name,
            'contact_phone' => $job->contact_phone,
            'contact_email' => $job->contact_email,
            'start_date' => $job->start_date?->toDateString(),
            'target_completion_date' => $job->target_completion_date?->toDateString(),
            'actual_completion_date' => $job->actual_completion_date?->toDateString(),
            'notes' => $job->notes,
            'reservations_total' => $job->jobReservations()->count(),
            'reservations' => $job->jobReservations()->withCount('items')->latest('id')->limit(self::MAX_ROWS)->get()->map(fn ($r) => [
                'release_number' => $r->release_number,
                'status' => $r->status,
                'needed_by' => $r->needed_by?->toDateString(),
                'requested_by' => $r->requested_by,
                'items' => $r->items_count,
                'notes' => $r->notes,
            ])->all(),
        ];

        // What the job is still short of: asked for more than stock could cover.
        $short = JobReservationItem::with(['product:id,sku,description,on_order_qty', 'reservation:id,release_number'])
            ->whereColumn('requested_qty', '>', 'committed_qty')
            ->whereHas('reservation', fn ($q) => $q->where('business_job_id', $job->id)->whereIn('status', ['active', 'in_progress', 'on_hold']));
        $out['short_items_total'] = $short->count();
        $out['short_items'] = $short->orderBy('id')->limit(self::MAX_ROWS)->get()->map(fn ($i) => [
            'release_number' => $i->reservation?->release_number,
            'sku' => $i->product?->sku,
            'description' => $i->product?->description,
            'requested' => (float) $i->requested_qty,
            'committed' => (float) $i->committed_qty,
            'on_order' => (float) $i->product?->on_order_qty,
        ])->all();

        if ($user->hasPermission('fabrication.work-orders.view')) {
            $orders = $job->workOrders()->notPreRelease();
            $out['work_orders_total'] = $orders->count();
            $out['work_orders'] = $orders->withCount([
                'elevations',
                'elevations as elevations_complete' => fn ($q) => $q->whereNotNull('date_completed'),
            ])->limit(self::MAX_ROWS)->get()->map(fn ($w) => [
                'work_order' => $w->release_token,
                'status' => $w->status,
                'archived' => (bool) $w->archived,
                'date_issued' => $w->date_issued?->toDateString(),
                'due_date' => $w->due_date?->toDateString(),
                'material_delivery' => $w->material_delivery,
                'elevations' => $w->elevations_count,
                'elevations_complete' => $w->elevations_complete,
            ])->all();
        }

        if ($user->hasPermission('shipments.view')) {
            $shipments = $job->shipments()->where('shipments.status', '!=', 'cancelled');
            $out['shipments_total'] = $shipments->count();
            $out['shipments'] = $shipments->orderByDesc('shipments.id')->limit(self::MAX_ROWS)->get()->map(fn ($s) => [
                'shipment_number' => $s->shipment_number,
                'status' => $s->status,
                'ship_date' => $s->ship_date?->toDateString(),
                'destination' => $s->destination,
            ])->all();
        }

        return $out;
    }
}
