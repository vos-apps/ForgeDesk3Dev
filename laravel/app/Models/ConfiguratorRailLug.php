<?php

namespace App\Models;

use App\Models\Concerns\HasManufacturer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguratorRailLug extends Model
{
    use HasFactory, HasManufacturer;

    protected $fillable = ['rail_pn', 'lug_pn'];
}
