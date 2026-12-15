<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks the dev items finished up to Dec 15 as resolved, with a short note on what changed. Only items still open
 * or in progress are touched, so a status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        4 => 'Push and pull hardware only asks for its own side\'s variables (set Push / Pull on the hardware library item and variable).',
        24 => 'New Year\'s Day, Memorial Day, July 4th, Labor Day, Thanksgiving and Christmas are added to the company calendar automatically for this year and next (Saturday holidays observed Friday, Sunday ones Monday). Admin > Company Calendar has "Add holidays for <year>"; one deleted by hand is not added back.',
        25 => 'Cut lists sort by status by default (in progress, then not cut, then done), and every column is sortable.',
        31 => 'Shipping queue cards can be dragged up or down within a day to set their order.',
        36 => 'Entries in the configurator sort by status (draft, reserved, then the released stages), then by name in natural order.',
        54 => 'Quality report problem types are a fixed list that matches the paper form, and the PDF parser reads every page.',
        55 => 'The Hardware Library set modal redesign is in the app repo, no longer a live-only hotfix.',
        56 => 'The Hardware Library Duplicate set button is in the app repo, no longer a live-only hotfix.',
        57 => 'Post-Trip has a receiver signature, on the field app and the office form.',
        58 => 'The shop floor (and the rest of ForgeDesk) has colour fallbacks for older Safari, which cannot read Tabler\'s oklch(), color-mix() or light-dark() colours, and its overlays no longer rely on the inset property.',
        59 => 'Each fab user has a label printer (Admin > Fab Users); shop-floor labels print there while they are signed in with their PIN. A tablet can also pick its own printer in the shop-floor header, used when no one is signed in.',
        60 => 'Automatic work-order shipping cards start with pickup at Vos - GR and drop-off at the Jobsite (the job\'s site address); existing drafts were filled in. A load type is not required when elevations are on the shipment or its work order, and piece counts are never required.',
        61 => 'Field sync locks expire after 10 minutes instead of 24 hours, and the app container clears leftover scheduler locks when it starts.',
        62 => 'The field app checks the server\'s build on launch, on return to view and every 2 minutes, and reloads itself when a new build is out and nothing is being typed; otherwise it shows "Update available, tap to reload".',
        63 => 'A storage location can be marked in use with a note (e.g. "Stock touch-up paint") from Edit Location; it counts as in use on the page and shows the note.',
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
