<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A part number that is always used in mill finish (0R). See FinishFallbackResolver. */
class ConfiguratorMillPart extends Model
{
    protected $fillable = ['part_number'];
}
