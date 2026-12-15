<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FdUser extends Model
{
    protected $table = 'fd_users';

    protected $fillable = ['name', 'initials', 'role', 'email', 'active', 'fab_pin', 'label_printer_id'];

    protected $hidden = ['fab_pin', 'fab_pin_enc'];

    protected $casts = ['active' => 'boolean'];

    /** Where shop-floor labels print while this fab user is signed in on a tablet. */
    public function labelPrinter(): BelongsTo
    {
        return $this->belongsTo(LabelPrinter::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(FdWorkOrder::class, 'assigned_to_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(FdWoStage::class, 'assigned_to_id');
    }
}
