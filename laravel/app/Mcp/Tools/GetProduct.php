<?php

namespace App\Mcp\Tools;

use App\Models\JobReservationItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class GetProduct extends ReadOnlyTool
{
    protected string $name = 'get_product';

    protected string $description = 'One product in detail: stock, reorder settings, supplier, how much is in each bin, and which open jobs hold it.';

    private const MAX_ROWS = 50;

    protected function permission(): string
    {
        return 'inventory.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'sku' => $schema->string()->description('The exact SKU, such as P1135-BL. Use search_products if unsure.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['sku' => 'required|string|max:255'];
    }

    protected function read(array $args, User $user): array|string
    {
        $product = Product::with(['supplier:id,name', 'inventoryLocations.storageLocation:id,name'])
            ->whereRaw('LOWER(sku) = ?', [mb_strtolower(trim($args['sku']))])->first();
        if (! $product) {
            return "No product has the SKU \"{$args['sku']}\". Try search_products.";
        }

        $out = SearchProducts::summary($product) + [
            'reorder_point' => $product->reorder_point,
            'safety_stock' => $product->safety_stock,
            'maximum_quantity' => $product->maximum_quantity,
            'average_daily_use' => (float) $product->average_daily_use,
            'lead_time_days' => $product->lead_time_days,
            'supplier' => $product->supplier?->name,
            'supplier_sku' => $product->supplier_sku,
            'is_special_order' => $product->is_special_order,
            'is_discontinued' => $product->is_discontinued,
            'bins' => $product->inventoryLocations->where('quantity', '!=', 0)->sortByDesc('is_primary')->take(self::MAX_ROWS)
                ->map(fn ($l) => [
                    'location' => $l->storageLocation?->name,
                    'quantity' => (float) $l->quantity,
                    'is_primary' => $l->is_primary,
                    'boxed' => $l->box_label_id !== null,
                ])->values()->all(),
        ];

        if ($user->hasPermission('jobs.view')) {
            $open = JobReservationItem::with('reservation')->where('product_id', $product->id)
                ->whereHas('reservation', fn ($q) => $q->whereIn('status', ['active', 'in_progress', 'on_hold']));
            $out['open_reservations_total'] = $open->count();
            $out['open_reservations'] = $open->latest('id')->limit(self::MAX_ROWS)->get()->map(fn ($i) => [
                'job_number' => $i->reservation->job_number,
                'job_name' => $i->reservation->job_name,
                'release_number' => $i->reservation->release_number,
                'status' => $i->reservation->status,
                'needed_by' => $i->reservation->needed_by?->toDateString(),
                'requested' => (float) $i->requested_qty,
                'committed' => (float) $i->committed_qty,
                'consumed' => (float) $i->consumed_qty,
            ])->all();
        }

        return $out;
    }
}
