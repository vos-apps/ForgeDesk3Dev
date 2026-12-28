<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where an elevation type's sampling stands: picks_left of the block's remaining lines are still to be picked. */
class InspectionSamplingBlock extends Model
{
    protected $fillable = ['elevation_type_id', 'rate', 'block_size', 'position', 'picks_left', 'block_number'];

    protected $casts = ['rate' => 'integer', 'block_size' => 'integer', 'position' => 'integer', 'picks_left' => 'integer', 'block_number' => 'integer'];
}
