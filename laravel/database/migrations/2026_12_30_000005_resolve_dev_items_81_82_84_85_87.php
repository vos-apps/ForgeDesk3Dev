<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks dev items 81, 82, 84, 85 and 87 as resolved, with a short note on what changed. Only items still open
 * or in progress are touched, so a status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        81 => 'Finishing the last work order line of a reserved opening takes its stocked parts (hardware, backers, fasteners, clips, gasket) out of inventory, and reopening a line puts them back. Extrusions still come out as they are cut. Doors finished before this, unreserved doors and completed reservations are left alone.',
        82 => 'The status page shows the size of each directory and the free space on its disk, and whether the field app sync is up, down or off with its last sent and received times.',
        84 => 'The stage widget query failed on PostgreSQL; it loads again.',
        85 => 'New Backlog Hours dashboard widget: estimated hours left on open work orders, in total or by active, pending, on hold, overdue, due in 7 days and no due date.',
        87 => 'The icon did not exist in the icon font; it is now a saw blade.',
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::NOTES as $id => $note) {
            DB::table('dev_items')
                ->where('id', $id)
                ->whereIn('status', ['open', 'in_progress'])
                ->update([
                    'status' => 'resolved',
                    'resolution_notes' => $note,
                    'resolved_at' => $now,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        // Reopen only the items this migration resolved (their note is still ours).
        foreach (self::NOTES as $id => $note) {
            DB::table('dev_items')
                ->where('id', $id)
                ->where('status', 'resolved')
                ->where('resolution_notes', $note)
                ->update([
                    'status' => 'open',
                    'resolution_notes' => null,
                    'resolved_at' => null,
                    'updated_at' => now(),
                ]);
        }
    }
};
