<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Company-wide settings singleton (branding, etc.). Always accessed through
 * {@see CompanySetting::current()} — there is exactly one row.
 */
class CompanySetting extends Model
{
    /** default_door_printer_id / default_box_printer_id: label printers for people with no default of their own (see LabelPrinter::defaultFor). */
    protected $fillable = ['logo_path', 'dashboard_default_layout', 'default_door_printer_id', 'default_box_printer_id', 'shipment_request_notify_user_ids'];

    protected $casts = ['dashboard_default_layout' => 'array', 'shipment_request_notify_user_ids' => 'array'];

    protected $appends = ['logo_url'];

    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? url('storage/'.$this->logo_path) : null;
    }
}
