<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where an elevation type's sampling stands: one random slot of every block_size lines is picked. */
class InspectionSamplingBlock extends Model
{
    protected $fillable = ['elevation_type_id', 'block_size', 'position', 'selected_slot', 'block_number'];

    protected $casts = ['block_size' => 'integer', 'position' => 'integer', 'selected_slot' => 'integer', 'block_number' => 'integer'];
}
