<?php

namespace App\Support;

use App\Models\User;

/**
 * Who sees prices (`pricing.view`), and what counts as one. JSON is filtered by the RedactPricing middleware;
 * CSV and PDF exports have to ask here themselves. Work with no signed-in user (queue, console) is unfiltered.
 */
class Pricing
{
    /** JSON keys that carry a price or a money total. A new price field has to be added here. */
    public const KEYS = [
        'unit_cost', 'net_cost', 'pack_cost', 'display_cost', 'unit_price', 'list_price', 'net_price', 'pack_net_price',
        'price_per_length', 'price_per_package',
        // Net price = list price x these.
        'finish_multiplier', 'category_multiplier',
        'line_total', 'total_cost', 'total_amount', 'pending_value', 'total_value', 'total_inventory_value',
        'estimated_value_at_risk', 'total_value_at_risk', 'total_value_committed', 'total_order_value',
        'recommended_order_value', 'beginning_value', 'ending_value', 'value_change', 'total_beginning_value',
        'total_ending_value', 'total_value_change', 'available_value_list', 'available_value_net',
        'total_value_list', 'total_value_net', 'subtotal', 'ez_list_price', 'minimum_order_amount', 'tax_amount',
    ];

    /** CSV column headings that hold a price. */
    public const CSV_HEADINGS = [
        'Unit Cost', 'Net Cost', 'Unit Price', 'Line Total', 'Value', 'Total Value', 'Recommended Value',
        'Beginning Value', 'Ending Value', 'Value Change', 'Available Value (List)', 'Available Value (Net)',
    ];

    public static function visible(?User $user = null): bool
    {
        $user ??= auth()->user();

        return ! $user || $user->hasPermission('pricing.view');
    }

    /** Drops price keys at any depth from decoded JSON. Objects stay objects, so `{}` doesn't turn into `[]`. */
    public static function redact(mixed $data): mixed
    {
        if (is_object($data)) {
            $out = new \stdClass;
            foreach (get_object_vars($data) as $key => $value) {
                if (! in_array($key, self::KEYS, true)) {
                    $out->{$key} = self::redact($value);
                }
            }

            return $out;
        }

        return is_array($data) ? array_map(self::redact(...), $data) : $data;
    }

    /**
     * Column positions a CSV must leave out for the current user.
     *
     * @param  list<string>  $headings
     * @return array<int, true>
     */
    public static function hiddenColumns(array $headings): array
    {
        return self::visible() ? [] : array_fill_keys(array_keys(array_intersect($headings, self::CSV_HEADINGS)), true);
    }

    /** @param array<int, true> $hidden */
    public static function columns(array $row, array $hidden): array
    {
        return $hidden === [] ? $row : array_values(array_diff_key(array_values($row), $hidden));
    }
}
