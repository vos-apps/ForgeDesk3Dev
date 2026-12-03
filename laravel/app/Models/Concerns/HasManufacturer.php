<?php

namespace App\Models\Concerns;

use App\Services\Configurator\BackerSelection;
use Illuminate\Database\Eloquent\Builder;

/** A door catalog row, which belongs to one manufacturer (Tubelite unless given). */
trait HasManufacturer
{
    public function initializeHasManufacturer(): void
    {
        $this->mergeFillable(['manufacturer']);
        $this->attributes['manufacturer'] ??= BackerSelection::DEFAULT_MANUFACTURER;
    }

    public function scopeMadeBy(Builder $query, string $manufacturer): void
    {
        $query->where('manufacturer', $manufacturer);
    }
}
