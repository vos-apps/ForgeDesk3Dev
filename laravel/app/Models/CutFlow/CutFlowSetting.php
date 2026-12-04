<?php

namespace App\Models\CutFlow;

use Illuminate\Database\Eloquent\Model;

/**
 * Single-row settings table for the cut station. Always accessed through
 * {@see CutFlowSetting::current()} — same singleton pattern as
 * CompanySetting/ConfiguratorSetting elsewhere in this app.
 */
class CutFlowSetting extends Model
{
    public const OPTIMIZER_OLD = 'old';

    public const OPTIMIZER_NEW = 'new';

    /** @var array<string, string> */
    public const OPTIMIZERS = [
        self::OPTIMIZER_OLD => 'Old Optimizer',
        self::OPTIMIZER_NEW => 'New Optimizer',
    ];

    protected $connection = 'cutflow';

    protected $table = 'cutflow_settings';

    protected $fillable = [
        'cut_sensor_active',
        'show_cut_toast',
        'printer_enabled',
        'kerf_inches',
        'standard_stock_length',
        'optimizer',
        'bridge_url',
        'bridge_token',
        'bridge_fake',
        'tablet_allowed_ips',
    ];

    protected $casts = [
        'cut_sensor_active' => 'boolean',
        'show_cut_toast' => 'boolean',
        'printer_enabled' => 'boolean',
        'kerf_inches' => 'decimal:3',
        'standard_stock_length' => 'decimal:3',
        'bridge_fake' => 'boolean',
    ];

    protected $hidden = [
        'bridge_token',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    /** Master switch for the label printer (off = nothing is sent to the Zebra, labels count as handled). */
    public function printerEnabled(): bool
    {
        return (bool) ($this->attributes['printer_enabled'] ?? true);
    }

    public function kerfInches(): float
    {
        return $this->kerf_inches !== null
            ? (float) $this->kerf_inches
            : (float) config('cutflow.kerf_inches', 0.125);
    }

    public function standardStockLength(): float
    {
        return $this->standard_stock_length !== null
            ? (float) $this->standard_stock_length
            : (float) config('cutflow.standard_stock_length', 288);
    }

    public function selectedOptimizer(): string
    {
        return array_key_exists((string) ($this->attributes['optimizer'] ?? ''), self::OPTIMIZERS)
            ? $this->attributes['optimizer']
            : self::OPTIMIZER_OLD;
    }

    public function bridgeUrl(): string
    {
        return $this->bridge_url !== null && $this->bridge_url !== ''
            ? $this->bridge_url
            : (string) config('services.tiger_bridge.url', 'http://127.0.0.1:9111');
    }

    public function bridgeToken(): string
    {
        return $this->bridge_token !== null && $this->bridge_token !== ''
            ? $this->bridge_token
            : (string) config('services.tiger_bridge.token', '');
    }

    public function bridgeFake(): bool
    {
        return (bool) $this->bridge_fake;
    }

    /**
     * @return array<int, string>
     */
    public function tabletAllowedIps(): array
    {
        if ($this->tablet_allowed_ips === null || $this->tablet_allowed_ips === '') {
            return config('cutflow.tablet_allowed_ips', []);
        }

        return array_values(array_filter(array_map(
            'trim',
            explode(',', $this->tablet_allowed_ips)
        )));
    }

    /**
     * Devices that may run the saw: the one running tiger-bridge (the saw's own tablet), plus any added by hand.
     * With a fake bridge there's no saw to protect, so only the hand-entered list applies.
     *
     * @return array<int, string>
     */
    public function sawAllowedIps(): array
    {
        $ips = $this->tabletAllowedIps();

        if ($this->bridgeFake() || config('services.tiger_bridge.fake', false)) {
            return $ips;
        }

        $host = trim((string) parse_url($this->bridgeUrl(), PHP_URL_HOST), '[]');

        // An unreadable or unresolvable URL still leaves an entry that matches nobody, never an empty (open) list.
        return array_values(array_unique([...$ips, $host === '' ? 'unknown' : gethostbyname($host)]));
    }
}
