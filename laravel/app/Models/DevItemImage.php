<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A screenshot on a development tracker item. Private: served only through DevItemController::image(). */
class DevItemImage extends Model
{
    public const DISK = 'local';

    protected $fillable = ['dev_item_id', 'original_name', 'file_path', 'file_mime', 'file_size', 'uploaded_by'];

    protected $hidden = ['file_path'];

    protected static function booted(): void
    {
        static::deleted(fn (DevItemImage $image) => Storage::disk(self::DISK)->delete($image->file_path));
    }
}
