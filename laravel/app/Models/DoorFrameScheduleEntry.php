<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoorFrameScheduleEntry extends Model
{
    protected $fillable = ['configuration_id', 'heading_id', 'hw_set', 'door_number', 'opening_width', 'opening_height', 'hand', 'degree_active', 'degree_inactive', 'source_file'];

    protected $casts = ['degree_active' => 'integer', 'degree_inactive' => 'integer', 'opening_width' => 'float', 'opening_height' => 'float'];

    /** Schedule hand => [opening type, hand_single, hand_pair] */
    public const HANDS = [
        'LH' => ['single', 'lh_inswing', null],
        'RH' => ['single', 'rh_inswing', null],
        'LHR' => ['single', 'lhr', null],
        'RHR' => ['single', 'rhr', null],
        'RHRA' => ['pair', null, 'rhr_active'],
        'LHRA' => ['pair', null, 'lhra_active'],
    ];

    /**
     * Opening-tab values this schedule line implies. Anything it doesn't say is null.
     *
     * @return array{opening_type: ?string, hand_single: ?string, hand_pair: ?string, opening_angle: ?int, opening_angle_inactive: ?int, door_opening_width: ?float, door_opening_height: ?float}
     */
    public function openingDefaults(): array
    {
        [$type, $single, $pair] = self::HANDS[$this->hand] ?? [null, null, null];

        return ['opening_type' => $type, 'hand_single' => $single, 'hand_pair' => $pair,
            'opening_angle' => $this->degree_active, 'opening_angle_inactive' => $type === 'pair' ? $this->degree_inactive : null,
            'door_opening_width' => $this->opening_width, 'door_opening_height' => $this->opening_height];
    }
}
