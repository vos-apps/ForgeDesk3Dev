<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Company-wide settings singleton (branding, etc.). Always accessed through
 * {@see CompanySetting::current()} — there is exactly one row.
 */
class CompanySetting extends Model
{
    protected $fillable = ['logo_path', 'dashboard_default_layout', 'label_printer_host', 'label_size', 'shipment_request_notify_user_ids'];

    protected $casts = ['dashboard_default_layout' => 'array', 'shipment_request_notify_user_ids' => 'array'];

    protected $appends = ['logo_url'];

    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    /** Saved label stock ('4x3' or '4x6'), falling back to the default. */
    public function labelSize(): string
    {
        $size = (string) $this->label_size;

        return array_key_exists($size, config('services.label_printer.sizes'))
            ? $size
            : config('services.label_printer.default_size');
    }

    /** The configured printer URL, with its host (and port, if given) swapped for the saved one. */
    public function labelPrinterUrl(): string
    {
        $url = config('services.label_printer.url');
        if (! $this->label_printer_host) {
            return $url;
        }

        $parts = parse_url($url);
        [$host, $port] = array_pad(explode(':', $this->label_printer_host, 2), 2, null);

        return ($parts['scheme'] ?? 'http').'://'.$host.':'.($port ?: $parts['port'] ?? 631).($parts['path'] ?? '');
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? url('storage/'.$this->logo_path) : null;
    }
}
