<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marks the dev items fixed in the Dec 6–9 work as resolved, with a short note
 * on what changed. Only items still open or in progress are touched, so a
 * status set by hand in the app is never overwritten.
 */
return new class extends Migration
{
    private const NOTES = [
        13 => 'Quality report problem types now match the paper form (e.g. "Fitment Issue"), so imported reports no longer fall under Other. Existing reports were renamed to match.',
        14 => 'Suppliers have a sales tax rate (6% for MSC Direct). POs add the tax to their total and show it on the form, view and PDF; the rate is locked in once the PO is approved.',
        16 => 'Door entry (new work order wizard and door schedule) now asks for one requested date to apply to every door and frame, as elevation entry already did.',
        27 => 'Pickup-by-others cards on the shipping queue have a dashed teal outline and read "Pickup by others" / "Picked up by <name>" instead of the draft status.',
        33 => 'The partial-delivery dialog asks how many units of a split elevation ship on the trip (e.g. 3 of 5); the follow-up trip is pre-filled with the units still owed and the shipment shows "3 of 5".',
        34 => 'Field app Post-Trip has a "Signed shipping ticket" card (up to 4 photos), filed as the shipment\'s signed-ticket documents on sync.',
        35 => 'Cycle Counting has a "Last Counted" report: last count date and counter, days since, times counted and ABC class by annual usage value, with filters and CSV export. The product modal shows the last count.',
        37 => 'Office staff who can request but not approve shipments now file a pending reschedule request (managers/admins notified) from a calendar drag, the edit form or a new shipment, instead of changing the date directly.',
        38 => 'New and revised shipping requests wait two minutes unchanged before emailing; a later change replaces the held email, and a withdrawn or decided request sends nothing.',
        39 => 'Admin > People > Edit user has "Send reset email" so the user picks their own new password; the password field is labelled as a temporary password.',
        40 => 'Field app checkboxes (e.g. Metal on New shipment) show their tick again; the global input style no longer hides it.',
        41 => 'A Cut step auto-completed by a linked cut list is credited to whoever cut the last piece; the tooltip labels the assignee as "Assigned:".',
        42 => 'A job completes from its work orders\' own Complete status, and archiving a work order re-checks the job. jobs:sync-status catches up stuck jobs (incl. GRCC Learning Center).',
        43 => 'The package report now prints calculated preps that use the standard door gaps, such as PANIC_CL_BOD, and adds the missing *_CL_BOD, PANIC_CYL_CL, CHINGE_TOPHOLE_FR and EPT_CL_TOD rows.',
        44 => 'Jobsite can be a pickup as well as a drop-off, and Admin > Shipping Settings has an Address Book to edit, deactivate and delete saved pickup / drop-off places.',
        50 => 'Work order and shop floor API calls ask for JSON, so a failed validation shows its message instead of a token error.',
        51 => 'Reject and Withdraw on a shipping request\'s details now open their dialog (the modal waits for the details modal to close).',
        52 => 'The Entry Builder sort by job number, then door tag (natural order) is now in the app repo, replacing the lost live-only hotfix.',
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
