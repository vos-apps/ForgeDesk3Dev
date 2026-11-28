<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DoorFrameOpeningSpec extends Model
{
    use HasFactory;

    protected $fillable = [
        'configuration_id',
        'opening_type',
        'hand_single',
        'hand_pair',
        'door_opening_width',
        'door_opening_height',
        'active_leaf_width',
        'hinging',
        'opening_angle',
        'opening_angle_inactive',
        'butt_hinge_count',
        'hinge_spacing_standard_id',
        'finish',
        'glazing',
        'manufacturer',
        'backer_manufacturer',
    ];

    protected $casts = [
        'door_opening_width' => 'decimal:4',
        'door_opening_height' => 'decimal:4',
        'active_leaf_width' => 'decimal:4',
        'opening_angle' => 'integer',
        'opening_angle_inactive' => 'integer',
    ];

    public static $openingAngleOptions = [85, 90, 95, 100, 105, 110];

    protected $appends = [
        'opening_type_label',
        'hinging_label',
        'finish_label',
        'hand_label',
    ];

    // Configuration arrays
    public static $openingTypes = [
        'single' => 'Single',
        'pair' => 'Pair',
    ];

    public static $handSingleOptions = [
        'lh_inswing' => 'LH Inswing',
        'rh_inswing' => 'RH Inswing',
        'lhr' => 'LHR',
        'rhr' => 'RHR',
    ];

    public static $handPairOptions = [
        'rhr_active' => 'RHR Active',
        'lhra_active' => 'LHRA Active',
    ];

    public static $hingingOptions = [
        'continuous' => 'Continuous',
        'butt' => 'Butt',
        'pivot_offset' => 'Pivot Offset',
        'pivot_center' => 'Pivot Center',
    ];

    public static $finishOptions = [
        'c2' => 'C2 - Clear Anodized',
        'db' => 'DB - Dark Bronze',
        'bl' => 'BL - Black',
    ];

    protected static function booted(): void
    {
        // A single opening has no leaf split to remember.
        static::saving(function (self $specs) {
            if ($specs->opening_type !== 'pair') {
                $specs->active_leaf_width = null;
            }
        });
    }

    public function isUnequalPair(): bool
    {
        return $this->opening_type === 'pair' && $this->active_leaf_width !== null
            && abs((float) $this->active_leaf_width * 2 - (float) $this->door_opening_width) > 0.0001;
    }

    /** One leaf's share of a pair's opening width. $leaf is 'active' or 'inactive'. */
    public function leafWidth(string $leaf): float
    {
        $total = (float) $this->door_opening_width;
        if (! $this->isUnequalPair()) {
            return $total / 2;
        }
        $active = (float) $this->active_leaf_width;

        return round($leaf === 'active' ? $active : $total - $active, 4);
    }

    /** "Active 24" / Inactive 48"" for an unequal pair, else null. */
    public function getLeafWidthsLabelAttribute(): ?string
    {
        return $this->isUnequalPair()
            ? 'Active '.($this->leafWidth('active') + 0).'" / Inactive '.($this->leafWidth('inactive') + 0).'"'
            : null;
    }

    /**
     * Get the configuration this spec belongs to
     */
    public function configuration()
    {
        return $this->belongsTo(DoorFrameConfiguration::class, 'configuration_id');
    }

    public function hingeSpacingStandard()
    {
        return $this->belongsTo(ConfiguratorHingeSpacingStandard::class, 'hinge_spacing_standard_id');
    }

    /**
     * Computed hinge prep locations for the Opening tab preview and cut-sheet
     * PDF — only meaningful for butt hinges with a count + standard set.
     *
     * @return array<int, array{index: int, distance_from_top: float, label: string}>
     */
    public function hingeLocations(): array
    {
        if ($this->hinging !== 'butt' || ! $this->butt_hinge_count || ! $this->hinge_spacing_standard_id) {
            return [];
        }

        $standard = $this->hingeSpacingStandard ?? $this->hingeSpacingStandard()->first();
        if (! $standard) {
            return [];
        }

        $bottomGap = (float) ConfiguratorSetting::current()->bottom_gap;

        return $standard->locations((float) $this->door_opening_height, (int) $this->butt_hinge_count, $bottomGap);
    }

    /**
     * Get formatted opening type label
     */
    public function getOpeningTypeLabelAttribute()
    {
        return self::$openingTypes[$this->opening_type] ?? $this->opening_type;
    }

    /**
     * Get formatted hinging label
     */
    public function getHingingLabelAttribute()
    {
        return self::$hingingOptions[$this->hinging] ?? $this->hinging;
    }

    /**
     * Get formatted finish label
     */
    public function getFinishLabelAttribute()
    {
        return self::$finishOptions[$this->finish] ?? strtoupper($this->finish);
    }

    /**
     * Get formatted hand label based on opening type
     */
    public function getHandLabelAttribute()
    {
        if ($this->opening_type === 'single') {
            return self::$handSingleOptions[$this->hand_single] ?? $this->hand_single;
        } elseif ($this->opening_type === 'pair') {
            return self::$handPairOptions[$this->hand_pair] ?? $this->hand_pair;
        }

        return null;
    }

    /**
     * The door config's `handing` value (LH (INSWING)/RH (INSWING)/LHR/RHR/
     * CP SINGLE/PAIR-RHRA/PAIR-LHRA/CP PAIR), derived from opening type +
     * hand + hinging so it never needs entering a second time on the Door
     * tab. Center-pivot hinging takes priority over hand, matching the old
     * per-door "CP SINGLE"/"CP PAIR" handing values, which carried no
     * separate hand information of their own.
     */
    public function deriveDoorHanding(): string
    {
        $isPair = $this->opening_type === 'pair';
        if ($this->hinging === 'pivot_center') {
            return $isPair ? 'CP PAIR' : 'CP SINGLE';
        }
        if ($isPair) {
            return $this->hand_pair === 'lhra_active' ? 'PAIR-LHRA' : 'PAIR-RHRA';
        }

        return match ($this->hand_single) {
            'rh_inswing' => 'RH (INSWING)',
            'lhr' => 'LHR',
            'rhr' => 'RHR',
            default => 'LH (INSWING)',
        };
    }

    /**
     * The door config's `hinge_type` value, derived from opening hinging so
     * it never needs entering a second time on the Door tab.
     */
    public function deriveHingeType(): string
    {
        return match ($this->hinging) {
            'butt' => 'BUTT HINGES',
            'pivot_offset' => 'OFFSET PIVOTS',
            'pivot_center' => 'CENTER PIVOTS',
            default => 'CONTINUOUS HINGE',
        };
    }

    /**
     * Check if dimensions are below recommended minimums
     */
    public function hasWarnings()
    {
        $warnings = [];

        if ($this->door_opening_width < 30) {
            $warnings[] = 'Width below 30" - verify with fabrication';
        }

        if ($this->door_opening_height < 70) {
            $warnings[] = 'Height below 70" - potential building code issue';
        }

        return $warnings;
    }
}
