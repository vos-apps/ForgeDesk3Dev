<?php

use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibLink;
use App\Models\DoorFrameConfiguration;
use App\Services\Configurator\ConfigurationReservationBridge;
use App\Services\Configurator\StandardStrikes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * By-others hardware (the ASA strike) is prep only: the shop preps for it, but it is never stocked, reserved or
 * ordered. A part row now carries `supply = 'prep'`, so it is no longer counted as special-order hardware.
 *
 * - Rows generated before items could be flagged by-others still point at a stock product (an "ASA" product)
 *   and commit it on their job's reservation: they lose the product, and those jobs' reservations are recomputed.
 * - A lockset whose ASA strike was never linked (linked before default strikes were wired) gets the link, so
 *   the strike, its backers and its prep dimensions print with the opening.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('door_frame_hardware_parts', function (Blueprint $table) {
            $table->string('supply', 20)->nullable();
        });

        $byOthers = ConfiguratorHwlibItem::where('by_others', true)->pluck('id')->all();
        if (! $byOthers) {
            return;
        }

        // Missing default strikes that are prep-only, on openings still in use.
        $locks = ConfiguratorHwlibLink::with('item')
            ->whereHas('item', fn ($q) => $q->whereIn('default_strike_item_id', $byOthers))
            ->whereHas('configuration', fn ($q) => $q->where('archived', false))
            ->get();
        foreach ($locks as $lock) {
            $strikeId = $lock->item->default_strike_item_id;
            if (ConfiguratorHwlibLink::where('configuration_id', $lock->configuration_id)->where('item_id', $strikeId)->exists()) {
                continue;
            }
            ConfiguratorHwlibLink::create([
                'configuration_id' => $lock->configuration_id, 'item_id' => $strikeId, 'quantity' => 1,
                'series' => $lock->series, 'leaf' => $lock->leaf, 'backer_manufacturer' => $lock->backer_manufacturer,
            ]);
        }

        $configs = DoorFrameConfiguration::with(['hardwareLinks.item', 'hardwareParts', 'businessJob'])
            ->whereHas('hardwareLinks', fn ($q) => $q->whereIn('item_id', $byOthers))
            ->get();
        $names = ConfiguratorHwlibItem::whereIn('id', $byOthers)->pluck('name')->all();

        $jobs = [];
        foreach ($configs as $config) {
            $links = $config->hardwareLinks->keyBy('id');
            foreach ($config->hardwareParts->where('source_type', 'item') as $part) {
                $link = $links->get($part->hwlib_link_id);
                // A strike that was implied (never linked) was attributed to its lockset's link: match it by name.
                if (! $link?->item?->by_others) {
                    $link = $config->hardwareLinks->first(fn ($l) => $l->item?->by_others
                        && collect($names)->contains(fn ($n) => $n === $l->item->name && str_starts_with((string) $part->part_label, $n)));
                }
                if (! $link) {
                    continue;
                }
                if ($part->product_id && $config->inventory_reserved) {
                    $jobs[$config->business_job_id] = $config->businessJob;
                }
                $part->update([
                    'supply' => StandardStrikes::supply($link),
                    'product_id' => null,
                    'part_label' => $link->item->name.' ('.StandardStrikes::supplyLabel('prep').')',
                ]);
            }
        }

        foreach (array_filter($jobs) as $job) {
            try {
                app(ConfigurationReservationBridge::class)->syncJob($job);
            } catch (\Throwable $e) {
                Log::warning('Could not resync the reservation after clearing prep-only hardware', ['business_job_id' => $job->id, 'message' => $e->getMessage()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('door_frame_hardware_parts', function (Blueprint $table) {
            $table->dropColumn('supply');
        });
    }
};
