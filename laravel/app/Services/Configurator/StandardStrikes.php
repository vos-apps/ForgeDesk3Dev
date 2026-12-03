<?php

namespace App\Services\Configurator;

use App\Models\ConfiguratorHwlibLink;
use App\Models\DoorFrameConfiguration;
use Illuminate\Support\Collection;

/**
 * Panics and locksets bring a standard strike. An electric strike on the same opening takes its place, so the
 * standard one (with its backers) is left out of the parts list and the shop package. The link itself stays on
 * the opening: taking the electric strike off again brings the standard one back.
 */
class StandardStrikes
{
    /**
     * @param  Collection<int, ConfiguratorHwlibLink>  $links  with their item loaded
     * @return Collection<int, ConfiguratorHwlibLink>
     */
    public static function withoutReplaced(DoorFrameConfiguration $config, Collection $links): Collection
    {
        $electric = $links->filter(fn ($l) => ! empty($l->item->replaces_strike_for));
        if ($electric->isEmpty()) {
            return $links;
        }
        $isPair = $config->openingSpecs?->opening_type === 'pair';
        $shareLeaf = fn ($a, $b) => ! $isPair || $a->leaf === $b->leaf || in_array('both', [$a->leaf, $b->leaf], true);
        // On a pair, an electric strike on one leaf leaves the other leaf's strike alone.
        $covers = fn ($strike, $lock) => in_array((int) $lock->item->category_id, array_map('intval', $strike->item->replaces_strike_for), true)
            && (! $isPair || $strike->leaf === 'both' || $strike->leaf === $lock->leaf);

        return $links->reject(function ($link) use ($links, $electric, $shareLeaf, $covers) {
            if (! empty($link->item->replaces_strike_for)) {
                return false;
            }
            $locks = $links->filter(fn ($l) => $l->item->default_strike_item_id === $link->item_id && $shareLeaf($l, $link));

            // Kept as long as any lock still relies on it.
            return $locks->isNotEmpty() && $locks->every(fn ($lock) => $electric->contains(fn ($strike) => $covers($strike, $lock)));
        })->values();
    }
}
