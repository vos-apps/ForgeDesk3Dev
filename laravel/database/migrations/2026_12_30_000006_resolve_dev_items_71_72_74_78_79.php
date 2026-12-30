<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks dev items 71, 72 and 74 as resolved (already done on Dec 18) and closes 78 and 79 as they are. Only items still open
 * or in progress are touched, so a status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        71 => 'The process tags in email footers are in the app itself since Dec 18, so the live hotfix is no longer needed.',
        72 => 'The status page lists the mounted volumes; it now shows the size of each directory and the free space on its disk.',
        74 => 'Starting a line in the programming queue keeps it in place.',
        78 => 'Closed as is.',
        79 => 'Closed as is.',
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
