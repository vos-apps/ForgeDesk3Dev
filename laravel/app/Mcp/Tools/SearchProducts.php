<?php

namespace App\Mcp\Tools;

use App\Models\Product;
use App\Models\User;
use App\Support\Search;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class SearchProducts extends ReadOnlyTool
{
    protected string $name = 'search_products';

    protected string $description = 'Find inventory products by SKU, part number, description or finish, with stock on hand, committed, available and on order. Use get_product for bins and the jobs holding stock.';

    private const STATUSES = ['in_stock', 'low', 'very_low', 'critical', 'out_of_stock', 'on_order'];

    protected function permission(): string
    {
        return 'inventory.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Words that must all match, in any order. Leave out to list by status.'),
            'status' => $schema->string()->enum(self::STATUSES)->description('Only products with this stock status.'),
            'include_inactive' => $schema->boolean()->description('Include inactive products. Default false.'),
            'limit' => $schema->integer()->min(1)->max(50)->description('How many to return. Default 20.'),
        ];
    }

    protected function rules(): array
    {
        return [
            'query' => 'nullable|required_without:status|string|max:200',
            'status' => 'nullable|in:'.implode(',', self::STATUSES),
            'include_inactive' => 'nullable|boolean',
            'limit' => 'nullable|integer|between:1,50',
        ];
    }

    protected function read(array $args, User $user): array|string
    {
        $query = Product::query()->when(empty($args['include_inactive']), fn ($q) => $q->where('is_active', true));
        Search::apply($query, $args['query'] ?? null, ['sku', 'part_number', 'description', 'finish']);
        if (! empty($args['status'])) {
            $query->where('status', $args['status']);
        }

        $total = $query->count();
        if (! empty($args['query'])) {
            // The search forgives typos, so P1135 also finds P1130: put real matches ahead of lookalikes.
            $query->orderByRaw("CASE WHEN LOWER(sku) LIKE ? ESCAPE '\\' THEN 0 ELSE 1 END", ['%'.Search::escapeLike(mb_strtolower(trim($args['query']))).'%']);
        }
        $products = $query->orderBy('sku')->limit((int) ($args['limit'] ?? 20))->get();

        return [
            'total_matches' => $total,
            'returned' => $products->count(),
            'products' => $products->map(self::summary(...))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(Product $p): array
    {
        $committed = (float) $p->committed_from_reservations;

        return [
            'id' => $p->id,
            'sku' => $p->sku,
            'part_number' => $p->part_number,
            'finish' => $p->finish,
            'description' => $p->description,
            'status' => $p->status,
            'is_active' => $p->is_active,
            'on_hand' => (float) $p->quantity_on_hand,
            'committed' => $committed,
            // Same sum as Product::quantity_available, without querying the reservations again.
            'available' => (int) floor((float) $p->quantity_on_hand - $committed),
            'on_order' => (float) $p->on_order_qty,
            'unit' => $p->unit_of_measure,
            'pack_size' => $p->pack_size,
            'unit_cost' => $p->unit_cost === null ? null : (float) $p->unit_cost,
            'net_cost' => $p->net_cost === null ? null : (float) $p->net_cost,
        ];
    }
}
