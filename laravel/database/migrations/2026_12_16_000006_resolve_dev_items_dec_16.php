<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks the dev items finished on Dec 16 as resolved, with a short note on what changed. Only items still open
 * or in progress are touched, so a status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        53 => 'Maintenance has a Calibration tab: schedule a calibration per machine (weekly or any interval) with its expected dimensions and tolerances, record the actual ones, and see the variance charted over time. Due and overdue ones show in the alerts and on the calendar.',
        65 => 'An opening can be un-released until one of its own parts is cut, even while the rest of the cut list is being cut. It warns first, and only that opening\'s lines come off the list.',
        67 => 'The user form shows whether mobile app access is already allowed. It used to open unticked, and saving then switched the access off.',
        68 => 'Hardware manufacturer is a dropdown with "Add new manufacturer"; a name that only differs in case, spaces or punctuation uses the one already on the list. Existing duplicates (ZERO / Zero) were merged.',
        69 => 'Development tracker items take pictures: paste, drop, pick a file, or Take screenshot (that button needs HTTPS).',
        70 => 'An elevation is completed with its last step, whoever finishes it. Mark shipped lists what is still open so it can be settled then, and an elevation completed before its truck left is no longer treated as a part delivery.',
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
