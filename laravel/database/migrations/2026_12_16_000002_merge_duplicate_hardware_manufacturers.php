<?php

use App\Models\ConfiguratorHwlibItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Hardware manufacturers typed more than one way ("Zero" / "ZERO") get the spelling most items use. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('configurator_hwlib_items')->whereNotNull('manufacturer')->selectRaw('manufacturer, count(*) as uses')
            ->groupBy('manufacturer')->orderByDesc('uses')->orderBy('manufacturer')->pluck('manufacturer')
            ->groupBy(fn ($m) => ConfiguratorHwlibItem::manufacturerKey($m))
            ->reject(fn ($names, $key) => $key === '' || $names->count() < 2)
            ->each(fn ($names) => DB::table('configurator_hwlib_items')->whereIn('manufacturer', $names->slice(1)->all())->update(['manufacturer' => $names->first()]));
    }

    public function down(): void
    {
        // Which items had which misspelling isn't kept.
    }
};
