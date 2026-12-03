<?php

namespace App\Models;

use App\Services\Configurator\BackerSelection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguratorTieRod extends Model
{
    use HasFactory;

    protected $fillable = ['pn', 'min_len', 'max_len', 'series', 'mid_val'];

    protected $casts = [
        'min_len' => 'decimal:4',
        'max_len' => 'decimal:4',
        'mid_val' => 'decimal:4',
    ];

    /** Door series + stile => the name this catalog files its rods under. */
    private const LABELS = [
        'STANDARD NARROW STILE' => 'NARROW STILE',
        'STANDARD MEDIUM STILE' => 'MEDIUM STILE',
        'STANDARD MEDIUM STILE 4in.' => 'MEDIUM STILE 4in.',
        'STANDARD WIDE STILE' => 'WIDE STILE',
        'MONUMENTAL NARROW STILE' => 'MONUMENTAL NARROW STILE',
        'MONUMENTAL MEDIUM STILE' => 'MONUMENTAL MEDIUM STILE',
        'MONUMENTAL WIDE STILE' => 'MONUMENTAL WIDE STILE',
        'THERMAL NARROW STILE' => 'THERMAL NARROW STILE',
        'THERMAL MEDIUM STILE' => 'THERMAL MEDIUM STILE',
        'THERMAL WIDE STILE' => 'THERMAL WIDE STILE',
    ];

    public static function labelFor(?string $doorSeries, ?string $stile): string
    {
        return self::LABELS[$doorSeries.' '.$stile] ?? '';
    }

    /** Only Tubelite doors have tie rods, and not those whose stile has none in the catalog. */
    public static function usedBy(string $manufacturer, ?string $doorSeries, ?string $stile): bool
    {
        return $manufacturer === BackerSelection::DEFAULT_MANUFACTURER
            && self::where('series', self::labelFor($doorSeries, $stile))->exists();
    }
}
