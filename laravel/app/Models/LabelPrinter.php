<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A label printer on the network, set up in Admin > System Settings: a Zebra the app sends ZPL to directly, or a
 * Raspberry Pi print server (CUPS) it sends IPP print jobs to. See {@see \App\Services\LabelPrinterClient}.
 */
class LabelPrinter extends Model
{
    public const TYPES = ['zebra', 'pi'];

    /** The two printers from before printers could be added, as the field app still names them. */
    public const LEGACY_KEYS = ['shop', 'office'];

    protected $fillable = ['name', 'type', 'host', 'label_size', 'dpi', 'legacy_key'];

    protected $casts = [
        'dpi' => 'integer',
        'labels_printed' => 'integer',
        'labels_counted_since' => 'datetime',
        'last_printed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->labels_counted_since ??= now());
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('name')->orderBy('id');
    }

    public function isZebra(): bool
    {
        return $this->type === 'zebra';
    }

    /** Label stock loaded in this printer ('4x3' or '4x6'), falling back to the default. */
    public function labelSize(): string
    {
        return array_key_exists((string) $this->label_size, config('services.label_printer.sizes'))
            ? $this->label_size
            : config('services.label_printer.default_size');
    }

    /** A Pi's CUPS queue URL: the configured URL's scheme and path, at this printer's address (port 631 unless given). */
    public function printServerUrl(): string
    {
        $parts = parse_url(config('services.label_printer.url'));
        [$host, $port] = array_pad(explode(':', $this->host, 2), 2, null);

        return ($parts['scheme'] ?? 'http').'://'.$host.':'.($port ?: 631).($parts['path'] ?? '/printers/label');
    }

    /** Count labels that really went out (not simulated ones). */
    public function recordPrinted(int $labels): void
    {
        $this->forceFill([
            'labels_printed' => $this->labels_printed + max(0, $labels),
            'last_printed_at' => now(),
        ])->save();
    }

    /** What a print menu needs. */
    public function forMenu(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'type' => $this->type, 'label_size' => $this->labelSize()];
    }

    /** A printer from a request: its id, or the field app's 'shop' / 'office'. */
    public static function resolve(mixed $ref): ?self
    {
        if ($ref === null || $ref === '') {
            return null;
        }
        if (is_int($ref) || ctype_digit((string) $ref)) {
            return static::find((int) $ref);
        }

        return in_array($ref, self::LEGACY_KEYS, true) ? static::where('legacy_key', $ref)->first() : null;
    }

    /**
     * Where door or box labels go unless someone picks another printer: the person's own default, else the company
     * default, else the first Zebra (door labels) or the first Pi (box labels), else any printer.
     */
    public static function defaultFor(string $kind, ?User $user = null): ?self
    {
        $settings = CompanySetting::current();
        [$userId, $companyId, $type] = $kind === 'door'
            ? [$user?->door_label_printer_id, $settings->default_door_printer_id, 'zebra']
            : [$user?->box_label_printer_id, $settings->default_box_printer_id, 'pi'];

        foreach ([$userId, $companyId] as $id) {
            if ($id && ($printer = static::find($id))) {
                return $printer;
            }
        }

        return static::ordered()->where('type', $type)->first() ?? static::ordered()->first();
    }

    /** The printer a request asked for (id or old key), or the default for door / box labels; 422 if there is none. */
    public static function pick(mixed $ref, string $kind, ?User $user = null): self
    {
        $asked = $ref !== null && $ref !== '';
        $printer = $asked ? static::resolve($ref) : static::defaultFor($kind, $user);
        abort_if(! $printer, 422, $asked
            ? 'That label printer no longer exists. Pick another one.'
            : 'No label printers are set up yet. Add one in Admin > System Settings.');

        return $printer;
    }
}
