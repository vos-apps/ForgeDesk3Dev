<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * When each active item was last counted, and its ABC class.
 *
 * Last count: the latest counted line for the product in any session that wasn't cancelled or deleted.
 * ABC: by annual usage value = average daily use (eaches) × 365 × cost per each (unit_cost is per pack for
 * pack products). Ranked high to low, items making up the first 80% of total value are A, the next 15% B,
 * and the rest, including anything with no usage or cost, C.
 */
class CycleCountCoverage
{
    public const A_SHARE = 0.80;

    public const B_SHARE = 0.95;

    /** @return Collection<int, array> one row per active product, ABC-ranked */
    public function rows(): Collection
    {
        // Every counted line, newest first: the first per product is its last count (date and who).
        $counts = $this->countedLines()->get(['i.product_id', 'i.session_id', 'i.counted_at', 'u.name']);
        $latest = $counts->unique('product_id')->keyBy('product_id');
        $times = $counts->groupBy('product_id')->map(fn ($g) => $g->pluck('session_id')->unique()->count());

        $products = DB::table('products as p')
            ->leftJoin('category_product as cp', fn ($j) => $j->on('cp.product_id', '=', 'p.id')->where('cp.is_primary', true))
            ->leftJoin('categories as c', 'c.id', '=', 'cp.category_id')
            ->leftJoin('categories as c2', 'c2.id', '=', 'p.category_id')   // older single category
            ->whereNull('p.deleted_at')->where('p.is_active', true)->where(fn ($q) => $q->whereNull('p.is_discontinued')->orWhere('p.is_discontinued', false))
            ->get(['p.id', 'p.sku', 'p.description', 'p.unit_cost', 'p.pack_size', 'p.average_daily_use', 'p.quantity_on_hand', DB::raw('COALESCE(c.name, c2.name) as category')]);

        $rows = $products->map(function ($p) use ($latest, $times) {
            $l = $latest->get($p->id);
            $each = (float) $p->unit_cost / max(1, (int) ($p->pack_size ?: 1));
            $value = round((float) $p->average_daily_use * 365 * $each, 2);
            $at = $l ? Carbon::parse($l->counted_at) : null;

            return [
                'product_id' => $p->id, 'sku' => $p->sku, 'description' => $p->description, 'category' => $p->category,
                'quantity_on_hand' => (int) $p->quantity_on_hand,
                'last_counted_at' => $at?->toIso8601String(),
                'last_counted_by' => $l?->name,
                'days_since_count' => $at ? (int) $at->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null,
                'times_counted' => (int) ($times[$p->id] ?? 0),
                'annual_usage_value' => $value,
            ];
        })->sortByDesc('annual_usage_value')->values();

        $total = $rows->sum('annual_usage_value');
        $running = 0.0;

        return $rows->map(function ($r) use ($total, &$running) {
            if ($total <= 0 || $r['annual_usage_value'] <= 0) {
                return $r + ['abc' => 'C'];
            }
            $before = $running / $total;   // share held by items ranked above this one
            $running += $r['annual_usage_value'];

            return $r + ['abc' => $before < self::A_SHARE ? 'A' : ($before < self::B_SHARE ? 'B' : 'C')];
        });
    }

    /** Counted lines in sessions that still count (not cancelled or deleted), newest first. */
    private function countedLines(): \Illuminate\Database\Query\Builder
    {
        return DB::table('cycle_count_items as i')
            ->join('cycle_count_sessions as s', 's.id', '=', 'i.session_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.counted_by')
            ->whereNotNull('i.counted_quantity')->whereNotNull('i.counted_at')
            ->where(fn ($q) => $q->whereNull('i.box_result')->orWhere('i.box_result', '!=', 'missing'))   // nobody saw a missing box
            ->where('s.status', '!=', 'cancelled')->whereNull('s.deleted_at')
            ->orderByDesc('i.counted_at')->orderByDesc('i.id');
    }

    /** Last count for one product (for its detail page). */
    public function forProduct(int $productId): ?array
    {
        $row = $this->countedLines()->where('i.product_id', $productId)->first(['i.counted_at', 'u.name', 's.session_number']);

        return $row ? ['at' => Carbon::parse($row->counted_at)->toIso8601String(), 'by' => $row->name, 'session' => $row->session_number] : null;
    }
}
