<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguratorHwlibItemDocument extends Model
{
    public const TYPES = [
        'template' => 'Template',
        'instructions' => 'Instructions',
        'parts_manual' => 'Parts manual',
        'spec_sheet' => 'Spec sheet',
        'other' => 'Other',
    ];

    protected $fillable = ['item_id', 'doc_type', 'title', 'file_name', 'file_path', 'file_size', 'file_mime', 'uploaded_by', 'print_with_package'];

    protected $casts = ['file_size' => 'integer', 'print_with_package' => 'boolean'];

    protected $appends = ['url'];

    public function item()
    {
        return $this->belongsTo(ConfiguratorHwlibItem::class, 'item_id');
    }

    /** Only PDFs can be joined into the package's template file. */
    public function isPdf(): bool
    {
        return strtolower(pathinfo($this->file_path, PATHINFO_EXTENSION)) === 'pdf';
    }

    public function getUrlAttribute(): string
    {
        return '/storage/'.$this->file_path;
    }
}
