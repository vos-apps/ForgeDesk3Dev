<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks dev items 18, 19 and 76 as resolved. Only items still open
 * or in progress are touched, so a status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        18 => 'The fabrication package has a Hardware templates option: it lists the templates for the hardware on its sheets and opens them as one PDF to print at 100%.',
        19 => 'Each PDF on a hardware item has a Print with package checkbox, on by default for templates.',
        76 => 'A job\'s door reservation is fulfilled once every door on the job is completed. Unused material goes back to available, and reopening or adding a door opens it again.',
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
