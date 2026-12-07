<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoorInspectionLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['door_inspection_id', 'door_inspection_item_id', 'fd_user_id', 'user_id', 'action', 'message'];

    protected $casts = ['created_at' => 'datetime'];

    public function fdUser(): BelongsTo
    {
        return $this->belongsTo(FdUser::class, 'fd_user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
