<?php

namespace App\Services\Configurator;

use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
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

    /**
     * The opening's links plus each item's default strike/cover that isn't linked (openings linked before
     * defaults were wired, or whose link was removed by mistake) — unsaved links attributed to the item they
     * are the default for (`attached_to_link_id`). A panic whose strike was chosen (see chosenFor) gets no
     * default strike on top of it. The BOM and the shop package both work from this list.
     *
     * @param  Collection<int, ConfiguratorHwlibLink>  $links  with their item loaded
     * @return Collection<int, ConfiguratorHwlibLink>
     */
    public static function withDefaults(DoorFrameConfiguration $config, Collection $links): Collection
    {
        $links = $links->values(); // copy, so pushes don't leak into the config's loaded relation
        $linkedItemIds = $links->pluck('item_id')->all();
        foreach ($links->all() as $link) {
            foreach (['default_strike_item_id' => 'defaultStrikeItem', 'default_cover_item_id' => 'defaultCoverItem'] as $field => $relation) {
                $defaultId = $link->item?->{$field};
                if (! $defaultId || in_array($defaultId, $linkedItemIds, true) || ! ($default = $link->item->{$relation})) {
                    continue;
                }
                if ($relation === 'defaultStrikeItem' && self::chosenFor($link->item, $link->leaf, $links)) {
                    continue;
                }
                $defaultLink = new ConfiguratorHwlibLink([
                    'configuration_id' => $config->id,
                    'item_id' => $defaultId,
                    'quantity' => 1,
                    'series' => $link->series,
                    'leaf' => $link->leaf,
                    'backer_manufacturer' => $link->backer_manufacturer,
                ]);
                $defaultLink->setRelation('item', $default);
                $defaultLink->setRelation('values', collect());
                $defaultLink->setAttribute('attached_to_link_id', $link->id);
                $links->push($defaultLink);
                $linkedItemIds[] = $defaultId;
            }
        }

        return $links;
    }

    /**
     * The strike picked for a panic in place of its default: another strike of the same make on the same leaf, or
     * one of any make that was picked with the panic (`for_panic`). Another make's strike that was only added next
     * to it leaves the default alone; an electric one says for itself what it replaces, see withoutReplaced.
     *
     * @param  Collection<int, ConfiguratorHwlibLink>  $links  with their item loaded
     */
    public static function chosenFor(ConfiguratorHwlibItem $panic, ?string $leaf, Collection $links): ?ConfiguratorHwlibLink
    {
        $maker = ConfiguratorHwlibItem::manufacturerKey($panic->manufacturer);
        if ($panic->category?->name !== ConfiguratorHwlibCategory::PANIC) {
            return null;
        }

        return $links->first(fn ($l) => $l->item
            && $l->item_id !== $panic->default_strike_item_id
            && in_array($l->leaf, ['both', $leaf], true)
            && ($l->for_panic || ($maker !== '' && ConfiguratorHwlibItem::manufacturerKey($l->item->manufacturer) === $maker))
            && $l->item->category?->name === ConfiguratorHwlibCategory::STRIKE);
    }

    /**
     * By-others items (the ASA strike) are prep only: the shop preps for them, but they are never
     * stocked, reserved or ordered (they come with the lockset, or from whoever supplies it).
     * Returns the part's `supply` marker, or null for an item we supply ourselves.
     */
    public static function supply(?ConfiguratorHwlibLink $link): ?string
    {
        return $link?->item?->by_others ? 'prep' : null;
    }

    /** The words after a prep-only item's name on the parts list, BOM and package. */
    public static function supplyLabel(?string $supply): ?string
    {
        return $supply ? 'prep only' : null;
    }
}
