<?php

namespace App\Services\Configurator;

use App\Models\ConfiguratorHwlibItemBacker;
use App\Models\ConfiguratorHwlibLink;
use App\Models\DoorFrameConfiguration;
use Illuminate\Support\Collection;

/**
 * The one place that decides which of a hardware item's backers an opening uses. The parts list and the package
 * reports both go through here so they can't disagree.
 *
 * Backers are chosen by manufacturer, duty and side. Nothing is substituted except by the "Kawneer (if available)"
 * choice, which takes the item's Kawneer backers when it has any for that duty and side and Tubelite's otherwise.
 * If the chosen combination has no backer, none is used, and missingWarning() says so.
 *
 * A backer row may also be for one hand (shims, e.g. CP6TFL1 vs CP6TFR1): L for LH / RHR doors, R for RH / LHR.
 * Rows with no hand go on every door. A pair's leaves are told apart (RHRA: the active leaf is RHR), so a link
 * on both leaves gets one leaf's worth of each hand's rows.
 */
class BackerSelection
{
    public const SIDES = ['door', 'frame'];

    public const MANUFACTURERS = ['Tubelite', 'Kawneer'];

    public const DEFAULT_MANUFACTURER = 'Tubelite';

    /** Backer choice: Kawneer's backers where the item lists them, Tubelite's where it doesn't. */
    public const KAWNEER_IF_AVAILABLE = 'Kawneer (if available)';

    /** What an opening or a hardware item may choose for its backers. */
    public const BACKER_CHOICES = [...self::MANUFACTURERS, self::KAWNEER_IF_AVAILABLE];

    /** Stored value => label. Heavy Duty keeps the original "Monumental" value. */
    public const DUTIES = ['Standard' => 'Standard', 'Monumental' => 'Heavy Duty', 'Thermal' => 'Thermal'];

    /** Stored hand => label. Same grouping as handed hardware: LH and RHR share a part, RH and LHR the other. */
    public const HANDS = ['L' => 'LH / RHR', 'R' => 'RH / LHR'];

    public static function dutyLabel(?string $duty): string
    {
        return self::DUTIES[$duty] ?? (string) $duty;
    }

    private function frameSeries(DoorFrameConfiguration $config)
    {
        return $config->includesFrame() ? $config->frameConfig?->frameSeries : null;
    }

    /** Door and frame are never mixed: a chosen frame system decides, otherwise the Opening tab does. */
    public function manufacturer(DoorFrameConfiguration $config): string
    {
        return $this->frameSeries($config)?->frameSystem?->manufacturer
            ?: $config->openingSpecs?->manufacturer
            ?: self::DEFAULT_MANUFACTURER;
    }

    /**
     * Whose backers to use: the link's own choice, then the opening's, then the opening's manufacturer. A Kawneer
     * opening defaults to Kawneer's backers where the item lists them and Tubelite's where it doesn't.
     */
    public function backerManufacturer(DoorFrameConfiguration $config, ?ConfiguratorHwlibLink $link = null): string
    {
        $choice = $link?->backer_manufacturer ?: $config->openingSpecs?->backer_manufacturer;
        if ($choice) {
            return $choice;
        }
        $manufacturer = $this->manufacturer($config);

        return $manufacturer === 'Kawneer' ? self::KAWNEER_IF_AVAILABLE : $manufacturer;
    }

    /** The door's duty from its door series, or null if the opening has no saved door. */
    public function doorDuty(DoorFrameConfiguration $config, ?string $leaf = null): ?string
    {
        if (! $config->includesDoor()) {
            return null;
        }
        $door = ($leaf === 'inactive' ? $config->doorConfigs->firstWhere('leaf', 'inactive') : null)
            ?? $config->doorConfigs->first();

        return $door?->door_series ? ucfirst(strtolower($door->door_series)) : null;
    }

    /** The frame's duty from its frame series, or null if the opening has no saved frame. */
    public function frameDuty(DoorFrameConfiguration $config): ?string
    {
        return $this->frameSeries($config)?->duty;
    }

    /**
     * Duty used for one side's backers: that side's own, else the other side's (e.g. a frame not saved yet),
     * else the link's series, which is all there was before openings carried a duty.
     */
    public function duty(DoorFrameConfiguration $config, string $side, ?ConfiguratorHwlibLink $link = null): string
    {
        $door = $this->doorDuty($config, $link?->leaf);
        $frame = $this->frameDuty($config);

        return ($side === 'door' ? $door ?? $frame : $frame ?? $door) ?: ($link?->series ?: 'Standard');
    }

    /** A warning when the saved door and frame disagree on duty, else null. */
    public function dutyMismatchWarning(DoorFrameConfiguration $config): ?string
    {
        $door = $this->doorDuty($config);
        $frame = $this->frameDuty($config);

        return $door && $frame && $door !== $frame
            ? 'The door is '.self::dutyLabel($door).' but the frame series is '.self::dutyLabel($frame).' — each side uses its own backers.'
            : null;
    }

    /**
     * How many of the link's leaves are of each hand: ['L' => 1], ['L' => 1, 'R' => 1] for a link on both
     * leaves of a pair, ['' => n] when the door has no hand (center pivots). $leaf narrows a pair to one leaf
     * ('active' or 'inactive'), for a sheet printed per leaf.
     *
     * @return array<string, int>
     */
    public function leafHands(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, ?string $leaf = null): array
    {
        $handing = strtoupper($config->openingSpecs?->deriveDoorHanding() ?? '');
        if (! str_contains($handing, 'PAIR')) {
            return [HandedHardware::suffix($handing) => 1];
        }
        $leaf ??= $link->leaf === 'both' ? null : ($link->leaf ?: 'active');
        if ($handing === 'CP PAIR') {
            return ['' => $leaf ? 1 : 2];
        }
        // RHRA: the active leaf is the RHR door (LH / RHR parts), the inactive one LHR. LHRA the other way round.
        $active = $handing === 'PAIR-LHRA' ? 'R' : 'L';
        $inactive = $active === 'L' ? 'R' : 'L';

        return match ($leaf) {
            'active' => [$active => 1],
            'inactive' => [$inactive => 1],
            default => ['L' => 1, 'R' => 1],
        };
    }

    /**
     * The backers this link uses on one side. A handed row is kept only for leaves of its hand; where the link
     * covers both leaves its quantity is scaled to its share of them, so callers can keep multiplying by the
     * link's whole quantity.
     *
     * @return Collection<int, ConfiguratorHwlibItemBacker>
     */
    public function rows(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side, ?string $leaf = null): Collection
    {
        $hands = $this->leafHands($config, $link, $leaf);
        $leaves = array_sum($hands);

        return $this->allHandRows($config, $link, $side)
            ->filter(fn ($row) => ! $row->hand || ($hands[$row->hand] ?? 0) > 0)
            ->map(function ($row) use ($hands, $leaves) {
                if (! $row->hand || $hands[$row->hand] === $leaves) {
                    return $row;
                }
                $share = clone $row;
                $share->qty = (float) $row->qty * $hands[$row->hand] / $leaves;

                return $share;
            })->values();
    }

    /** @return Collection<int, ConfiguratorHwlibItemBacker> */
    private function allHandRows(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side): Collection
    {
        $choice = $this->backerManufacturer($config, $link);
        if ($choice !== self::KAWNEER_IF_AVAILABLE) {
            return $this->rowsFor($config, $link, $side, $choice);
        }
        $kawneer = $this->rowsFor($config, $link, $side, 'Kawneer');

        return $kawneer->isNotEmpty() ? $kawneer : $this->rowsFor($config, $link, $side, 'Tubelite');
    }

    /** @return Collection<int, ConfiguratorHwlibItemBacker> */
    private function rowsFor(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side, string $manufacturer): Collection
    {
        return ConfiguratorHwlibItemBacker::with('backer.fasteners.fastener')
            ->where('item_id', $link->item_id)
            ->where('side', $side)
            ->where('series', $this->duty($config, $side, $link))
            ->where('manufacturer', $manufacturer)
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /**
     * The item takes a backer on this side for some manufacturer or duty, but has none for the one this
     * opening needs. An item with no backers at all on a side is taken to need none there.
     */
    public function missingWarning(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side): ?string
    {
        if (! ConfiguratorHwlibItemBacker::where('item_id', $link->item_id)->where('side', $side)->exists()) {
            return null;
        }
        if ($this->rows($config, $link, $side)->isNotEmpty()) {
            return $this->missingHandWarning($config, $link, $side);
        }

        $choice = $this->backerManufacturer($config, $link);

        return sprintf('No %s %s %s backer is set up for "%s" — none was added.',
            $choice === self::KAWNEER_IF_AVAILABLE ? 'Kawneer or Tubelite' : $choice, self::dutyLabel($this->duty($config, $side, $link)), $side, $link->item->name);
    }

    /** Handed backers are set up for this duty, but not for a hand one of the link's leaves needs. */
    private function missingHandWarning(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side): ?string
    {
        $handed = $this->allHandRows($config, $link, $side)->pluck('hand')->filter()->unique();
        if ($handed->isEmpty()) {
            return null;
        }
        foreach (array_keys($this->leafHands($config, $link)) as $hand) {
            if ($hand === '') {
                return sprintf('"%s" has handed %s backers, but this opening has no hand (center pivot) — only its unhanded backers were added.', $link->item->name, $side);
            }
            if (! $handed->contains($hand)) {
                return sprintf('No %s %s %s backer is set up for "%s" — none was added for that leaf.',
                    self::HANDS[$hand], self::dutyLabel($this->duty($config, $side, $link)), $side, $link->item->name);
            }
        }

        return null;
    }
}
