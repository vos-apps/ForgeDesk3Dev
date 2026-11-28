<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguratorFrameProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'frame_series_id',
        'role_label',
        'product_id',
        'formula',
        'condition',
        'glass_thicknesses',
        'section_height',
        'qty_per_opening',
        'sort_order',
        'jamb_side',
        'formula_variants',
    ];

    protected $casts = [
        'formula' => 'array',
        'formula_variants' => 'array',
        'glass_thicknesses' => 'array',
        'section_height' => 'decimal:4',
        'qty_per_opening' => 'integer',
        'sort_order' => 'integer',
    ];

    // A null condition applies regardless of opening type / transom / threshold.
    public static $conditions = [
        'single' => 'Single',
        'pair' => 'Pair',
        'transom' => 'Transom',
        'threshold' => 'Threshold',
        'transom_pair' => 'Transom + Pair',
    ];

    /**
     * The standard part names offered by the series editor, taken from the 14000 series. LH / RH jambs and
     * jamb stops are left out because a hinge-side part produces them on pairs. Other names can still be typed.
     * "Door Head", "Threshold" and "Lock Jamb Stop" are looked up by exact spelling elsewhere.
     */
    public const STANDARD_ROLES = [
        'Door Head', 'Door Head Stop', 'Hinge Jamb', 'Hinge Jamb Stop', 'Lock Jamb', 'Lock Jamb Stop', 'Threshold',
        'Transom Head', 'Transom Head Stop', 'Transom Head Reducer', 'Head Jamb Reducer', 'Head Transom Gutter',
        'Head Transom Stop', 'Vertical Transom Gutter', 'Vertical Transom Stop', 'LH Jamb Reducer', 'RH Jamb Reducer',
    ];

    public const JAMB_SIDES = ['hinge', 'lock'];

    public const FORMULA_VARIANTS = ['threshold', 'transom', 'transom_threshold'];

    /**
     * The names this profile is cut under for one opening. A hinge-side jamb (or stop) is both jambs of a
     * pair, so there it is cut twice, as LH and RH.
     *
     * @return array<int, string>
     */
    public function labelsFor(string $openingType): array
    {
        return $this->jamb_side === 'hinge' && $openingType === 'pair'
            ? [self::handedLabel($this->role_label, 'LH'), self::handedLabel($this->role_label, 'RH')]
            : [(string) $this->role_label];
    }

    /** "Hinge Jamb Stop" -> "LH Jamb Stop"; a name without "Hinge" gets the hand in front. */
    public static function handedLabel(string $label, string $hand): string
    {
        $swapped = preg_replace('/\bHinge\b/i', $hand, $label, -1, $count);

        return $count ? $swapped : "{$hand} {$label}";
    }

    /** Which cut length an opening uses: a variant key, or null for the standard formula. */
    public function variantFor(bool $hasTransom, bool $hasThreshold): ?string
    {
        $order = match (true) {
            $hasTransom && $hasThreshold => ['transom_threshold', 'transom', 'threshold'],
            $hasTransom => ['transom'],
            $hasThreshold => ['threshold'],
            default => [],
        };
        foreach ($order as $key) {
            if (! empty($this->formula_variants[$key])) {
                return $key;
            }
        }

        return null;
    }

    public function formulaFor(bool $hasTransom, bool $hasThreshold): array
    {
        $variant = $this->variantFor($hasTransom, $hasThreshold);

        return $variant ? $this->formula_variants[$variant] : ($this->formula ?? []);
    }

    public function frameSeries()
    {
        return $this->belongsTo(ConfiguratorFrameSeries::class, 'frame_series_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function components()
    {
        return $this->hasMany(ConfiguratorFrameComponent::class, 'frame_profile_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Whether this profile applies to the given opening conditions.
     * A null condition means the profile is always included.
     */
    public function appliesTo(string $openingType, bool $hasTransom, bool $hasThreshold, ?float $transomGlazing = null): bool
    {
        // A pair has two hinge jambs and no lock jamb.
        if ($this->jamb_side === 'lock' && $openingType === 'pair') {
            return false;
        }

        switch ($this->condition) {
            case 'single':
                if ($openingType !== 'single') {
                    return false;
                }
                break;
            case 'pair':
                if ($openingType !== 'pair') {
                    return false;
                }
                break;
            case 'transom':
                if (! $hasTransom) {
                    return false;
                }
                break;
            case 'threshold':
                if (! $hasThreshold) {
                    return false;
                }
                break;
            case 'transom_pair':
                if (! $hasTransom || $openingType !== 'pair') {
                    return false;
                }
                break;
        }

        if ($transomGlazing !== null && ! empty($this->glass_thicknesses)) {
            $allowed = array_map(fn ($v) => round((float) $v, 4), $this->glass_thicknesses);
            if (! in_array(round($transomGlazing, 4), $allowed, true)) {
                return false;
            }
        }

        return true;
    }
}
