<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Company-wide settings singleton (branding, etc.). Always accessed through
 * {@see CompanySetting::current()} — there is exactly one row.
 */
class CompanySetting extends Model
{
    protected $fillable = ['logo_path', 'dashboard_default_layout', 'label_printer_host', 'label_size', 'shop_printer_host', 'shop_label_size', 'shop_printer_dpi', 'shipment_request_notify_user_ids'];

    /** Label printers to choose from: the shop's Zebra, and the office print server. */
    public const LABEL_PRINTERS = ['shop', 'office'];

    protected $casts = ['dashboard_default_layout' => 'array', 'shipment_request_notify_user_ids' => 'array'];

    protected $appends = ['logo_url'];

    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    /** Label stock saved for a printer ('4x3' or '4x6'), falling back to the default. */
    public function labelSize(string $printer = 'office'): string
    {
        $size = (string) ($printer === 'shop' ? $this->shop_label_size : $this->label_size);

        return array_key_exists($size, config('services.label_printer.sizes'))
            ? $size
            : config('services.label_printer.default_size');
    }

    /** Where door labels go unless told otherwise: the shop Zebra, or the office until one is set up. */
    public function defaultDoorLabelPrinter(): string
    {
        return $this->shop_printer_host ? 'shop' : 'office';
    }

    /** The configured office printer URL, with its host (and port, if given) swapped for the saved one. */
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
