<?php

use App\Services\Configurator\ElevationConfigurationMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Work orders list a pair as two door lines (103-LH, 103-RH). Those used to be added to the opening as extra door
 * tags, and every tag counts as another opening. They become the opening's one tag (103).
 */
return new class extends Migration
{
    public function up(): void
    {
        $configs = DB::table('door_frame_configurations')->whereNull('deleted_at')->where('quantity', '>', 1)->get(['id', 'business_job_id', 'status']);
        foreach ($configs as $config) {
            $doors = DB::table('door_frame_configuration_doors')->where('configuration_id', $config->id)->orderBy('id')->get();
            $open = in_array($config->status, ['draft', 'reserved', 'on_hold'], true);

            if ($doors->whereNotNull('leaf')->count() === 2) { // merged pair: a tag per leaf, one opening
                if ($open) {
                    DB::table('door_frame_configurations')->where('id', $config->id)->update(['quantity' => 1]);
                }

                continue;
            }

            $collapsed = false;
            foreach ($doors->groupBy(fn ($d) => ElevationConfigurationMatcher::stripLeafSuffix($d->door_tag)) as $base => $group) {
                $base = (string) $base;
                $leaves = $group->filter(fn ($d) => $d->door_tag !== $base);
                if ($leaves->count() < 2 || $this->takenElsewhere($config, $base)) {
                    continue;
                }
                // Released parts can't be regenerated, so they must already be for one opening: made before the leaf tags.
                if (! $open && ($leaves->count() === $group->count() || $this->partsMadeAt($config->id) > $leaves->min('created_at'))) {
                    continue;
                }
                $keep = $group->firstWhere('door_tag', $base) ?? $leaves->first();
                DB::table('door_frame_configuration_doors')->whereIn('id', $group->pluck('id')->reject(fn ($id) => $id === $keep->id))->delete();
                DB::table('door_frame_configuration_doors')->where('id', $keep->id)->update(['door_tag' => $base]);
                $collapsed = true;
            }
            if ($collapsed) {
                DB::table('door_frame_configurations')->where('id', $config->id)
                    ->update(['quantity' => DB::table('door_frame_configuration_doors')->where('configuration_id', $config->id)->count()]);
            }
        }
    }

    public function down(): void
    {
        // The extra tags were a mistake; there is nothing to go back to.
    }

    private function takenElsewhere(object $config, string $tag): bool
    {
        return DB::table('door_frame_configuration_doors as d')->join('door_frame_configurations as c', 'c.id', '=', 'd.configuration_id')
            ->where('c.business_job_id', $config->business_job_id)->where('c.id', '!=', $config->id)->whereNull('c.deleted_at')->where('d.door_tag', $tag)->exists();
    }

    private function partsMadeAt(int $id): string
    {
        return (string) max(
            (string) DB::table('door_frame_frame_parts')->whereIn('frame_config_id', DB::table('door_frame_frame_configs')->where('configuration_id', $id)->pluck('id'))->max('created_at'),
            (string) DB::table('door_frame_door_parts')->whereIn('door_config_id', DB::table('door_frame_door_configs')->where('configuration_id', $id)->pluck('id'))->max('created_at'),
            (string) DB::table('door_frame_hardware_parts')->where('configuration_id', $id)->max('created_at'),
        );
    }
};
