<?php

namespace App\Services\Configurator;

use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameDoorPart;
use App\Models\DoorFrameFramePart;
use App\Models\DoorFrameHardwarePart;

/**
 * Whether a saved parts list is out of date: generating it now would give something other than it gave when it was
 * saved. Compared against what was generated, not what is saved, so parts changed by hand don't count.
 */
class BomDrift
{
    private const GENERATORS = ['frame' => FrameBomGenerator::class, 'door' => DoorBomGenerator::class, 'hardware' => HwlibBomGenerator::class];

    /** @return array<string, bool> scope => out of date */
    public function outdated(DoorFrameConfiguration $config): array
    {
        $result = [];
        foreach (array_keys(self::GENERATORS) as $scope) {
            $result[$scope] = $this->isOutdated($config, $scope);
        }

        return $result;
    }

    public function hash(iterable $rows): string
    {
        return md5(collect($rows)->map(fn ($r) => implode('|', [
            $r['part_label'] ?? '', $r['product_id'] ?? '', round((float) ($r['calculated_length'] ?? 0), 3), round((float) $r['quantity'], 3),
        ]))->sort()->implode("\n"));
    }

    private function isOutdated(DoorFrameConfiguration $config, string $scope): bool
    {
        // Locked parts can't be regenerated, so there is nothing to say about them.
        if (! ($scope === 'hardware' ? $config->canEditHardware() : $config->canEdit())) {
            return false;
        }
        $saved = match ($scope) {
            'frame' => DoorFrameFramePart::whereIn('frame_config_id', $config->frameConfig()->pluck('id')),
            'door' => DoorFrameDoorPart::whereIn('door_config_id', $config->doorConfigs()->pluck('id')),
            'hardware' => DoorFrameHardwarePart::where('configuration_id', $config->id),
        };
        $saved = $saved->where('is_auto_generated', true)->get();
        if ($saved->isEmpty()) {
            return false;
        }

        try {
            // A fresh copy: the generators load (and narrow) relations of their own.
            $rows = app(self::GENERATORS[$scope])->generate(DoorFrameConfiguration::findOrFail($config->id))['rows'];
        } catch (\RuntimeException) {
            return false; // not set up far enough to generate
        }

        if ($stored = $config->rule_signatures["{$scope}_bom"] ?? null) {
            return $stored !== $this->hash($rows);
        }

        // Generated before this was recorded: the saved parts are all there is to go by. Products and lengths are
        // what people change by hand, so only the pieces and how many of each are compared.
        $pieces = fn (iterable $parts) => collect($parts)->groupBy('part_label')->map(fn ($g) => round((float) $g->sum('quantity'), 3))->sortKeys()->all();

        return $pieces($saved) !== $pieces($rows);
    }
}
