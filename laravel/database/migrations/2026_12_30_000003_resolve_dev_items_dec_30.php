<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks the dev items finished on Dec 30 as resolved, with a short note on what changed. Only items still open
 * or in progress are touched, so a status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        83 => 'The QC backfill migration was renamed to 2026_12_28_100003, so it runs after the migrations that add the columns it needs.',
        86 => 'Picking a panic asks for its strike (the default is preselected) and its trim, on an opening and in hardware sets. Trim has its own Panic Trim category, so it no longer counts as a second panic, and a chosen strike of the same make replaces the default on the parts list. Strikes can be marked Rim, Mortise or CVR in the item editor.',
        88 => 'The status page shows email deliveries for today, the last 7 days, the last 30 days and in total, one per recipient. Counting starts when this is deployed.',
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
