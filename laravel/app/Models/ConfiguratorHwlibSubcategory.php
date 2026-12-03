<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguratorHwlibSubcategory extends Model
{
    /** Yes/no prep values that used to say what kind of hardware an item is: category => [variable code => subcategory]. */
    public const REPLACES_VARIABLES = [
        'Panic' => ['PANIC_RIM' => 'Rim', 'PANIC_CVR' => 'CVR', 'PANIC_MORTISE' => 'Mortise', 'PANIC_DUMMY' => 'Dummy'],
        'Cylinder' => ['CYL_RIM' => 'Rim', 'CYL_MORTISE' => 'Mortise', 'CYL_CORE' => 'Core', 'CYL_DUMMY' => 'Dummy'],
    ];

    use HasFactory;

    protected $fillable = ['category_id', 'name', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function category()
    {
        return $this->belongsTo(ConfiguratorHwlibCategory::class, 'category_id');
    }

    public function items()
    {
        return $this->hasMany(ConfiguratorHwlibItem::class, 'subcategory_id');
    }
}
