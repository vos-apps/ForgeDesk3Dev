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

    /** @return Collection<int, ConfiguratorHwlibItemBacker> */
    public function rows(DoorFrameConfiguration $config, ConfiguratorHwlibLink $link, string $side): Collection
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
        if (! ConfiguratorHwlibItemBacker::where('item_id', $link->item_id)->where('side', $side)->exists()
            || $this->rows($config, $link, $side)->isNotEmpty()) {
            return null;
        }

        $choice = $this->backerManufacturer($config, $link);

        return sprintf('No %s %s %s backer is set up for "%s" — none was added.',
            $choice === self::KAWNEER_IF_AVAILABLE ? 'Kawneer or Tubelite' : $choice, self::dutyLabel($this->duty($config, $side, $link)), $side, $link->item->name);
    }
}
