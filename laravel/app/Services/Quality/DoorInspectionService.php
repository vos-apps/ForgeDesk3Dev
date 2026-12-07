<?php

namespace App\Services\Quality;

use App\Models\DoorInspection;
use App\Models\DoorInspectionItem;
use App\Models\DoorInspectionLog;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\User;
use App\Services\Configurator\PackageReportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Digital sign-off of a packet sheet's inspection points (PackageReportService's "Inspection Sign-Off" block).
 *
 * An inspection belongs to one door / frame work order line. Until it is signed off its items follow the
 * live configuration: a point whose expected value changed is reset, new points are added and dropped ones
 * removed. After sign-off it is a frozen record. Fabricators mark each point Pass / Fail / N/A; sign-off needs
 * every point marked and none failed, and completes the line's Inspection step.
 */
class DoorInspectionService
{
    /**
     * The line's inspection, brought up to date with its packet sheet (created on first use). Null when the
     * line has no packet sheet.
     *
     * @param  array|null  $packet  an already-built sheetForElevation() result, to avoid building it twice
     */
    public function sync(FdWoElevation $elevation, ?array $packet = null): ?DoorInspection
    {
        $existing = DoorInspection::where('elevation_id', $elevation->id)->first();
        if ($existing?->isSignedOff()) {
            return $existing;
        }

        $packet ??= $this->packet($elevation);
        if (! $packet) {
            return $existing;
        }

        $points = array_values($packet['sheet']['data']['hwlib_inspection'] ?? []);

        return DB::transaction(function () use ($elevation, $packet, $points) {
            $inspection = DoorInspection::lockForUpdate()->firstOrNew(['elevation_id' => $elevation->id]);
            if ($inspection->isSignedOff()) {
                return $inspection;
            }
            $inspection->fill([
                'door_frame_configuration_id' => $elevation->door_frame_configuration_id,
                'work_order_id' => $elevation->work_order_id,
                'business_job_id' => $elevation->workOrder?->business_job_id,
                'kind' => $packet['sheet']['kind'],
                'sheet_title' => $packet['sheet']['title'],
            ]);
            if (! $inspection->exists) {
                $inspection->status = 'not_started';
            }
            $inspection->save();

            $items = $inspection->items()->get()->keyBy('point_key');
            $keys = [];
            foreach ($points as $i => $p) {
                $keys[] = $p['key'];
                $item = $items->get($p['key']);
                if (! $item) {
                    $inspection->items()->create(['point_key' => $p['key'], 'code' => $p['code'], 'label' => $p['label'], 'expected' => $p['value'], 'sort_order' => $i]);

                    continue;
                }
                if ($item->expected !== $p['value'] && $item->result !== null) {
                    $this->log($inspection, $item, null, null, 'value_changed',
                        "{$item->label}: changed from {$item->expected} to {$p['value']} in the configuration — check again");
                    $item->fill(['result' => null, 'note' => null, 'checked_by_id' => null, 'checked_at' => null]);
                }
                $item->fill(['code' => $p['code'], 'label' => $p['label'], 'expected' => $p['value'], 'sort_order' => $i])->save();
            }
            // (Eloquent's except() goes by model id, not by these point keys.)
            foreach ($items->reject(fn ($item) => in_array($item->point_key, $keys, true)) as $gone) {
                if ($gone->result !== null) {
                    $this->log($inspection, null, null, null, 'point_removed', "{$gone->label}: no longer on the sheet");
                }
                $gone->delete();
            }

            return $this->recount($inspection);
        });
    }

    /** The line's packet sheet, or null. A configuration that cannot be built is logged, not thrown. */
    public function packet(FdWoElevation $elevation): ?array
    {
        if (! $elevation->hasPacket()) {
            return null;
        }
        try {
            return app(PackageReportService::class)->sheetForElevation($elevation);
        } catch (\Throwable $e) {
            Log::error('Failed to build the packet sheet for an elevation', ['elevation_id' => $elevation->id, 'message' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Whether completing this line's Inspection step must wait for a sign-off: it has a packet with at least
     * one inspection point and is not signed off yet.
     */
    public function awaitingSignOff(FdWoElevation $elevation): bool
    {
        if (! $elevation->hasPacket()) {
            return false;
        }
        $inspection = $this->sync($elevation);

        return $inspection !== null && ! $inspection->isSignedOff() && $inspection->total_count > 0;
    }

    public function mark(DoorInspectionItem $item, ?string $result, ?string $note, FdUser $by): DoorInspectionItem
    {
        if ($result !== null && ! in_array($result, DoorInspectionItem::RESULTS, true)) {
            throw new RuntimeException('Unknown result.');
        }

        return DB::transaction(function () use ($item, $result, $note, $by) {
            $inspection = DoorInspection::lockForUpdate()->findOrFail($item->door_inspection_id);
            if ($inspection->isSignedOff()) {
                throw new RuntimeException('This inspection is already signed off.');
            }
            $item->refresh();
            $item->fill([
                'result' => $result,
                'note' => $result === null ? null : ($note !== null ? (trim($note) ?: null) : $item->note),
                'checked_by_id' => $result === null ? null : $by->id,
                'checked_at' => $result === null ? null : now(),
            ]);
            if ($result === 'fail') {
                $item->ever_failed = true;
            }
            $item->save();

            $label = ['pass' => 'Pass', 'fail' => 'Fail', 'na' => 'N/A'][$result] ?? 'cleared';
            $this->log($inspection, $item, $by, null, 'marked', "{$item->label}: {$label}".($item->note ? " — {$item->note}" : ''));
            $this->recount($inspection);

            return $item->load('checkedBy');
        });
    }

    /**
     * The fabricator's sign-off — final. Every point must be marked and none may be failed. Runs inside the
     * caller's transaction so the Inspection step's completion can roll it back if that step is gated.
     */
    public function signOff(DoorInspection $inspection, FdUser $by): DoorInspection
    {
        $inspection = DoorInspection::lockForUpdate()->findOrFail($inspection->id);
        if ($inspection->isSignedOff()) {
            throw new RuntimeException('This inspection is already signed off.');
        }
        $items = $inspection->items()->get();
        if ($open = $items->whereNull('result')->count()) {
            throw new RuntimeException("{$open} point".($open === 1 ? ' is' : 's are').' not checked yet.');
        }
        if ($failed = $items->where('result', 'fail')->count()) {
            throw new RuntimeException("{$failed} point".($failed === 1 ? ' is' : 's are').' marked Fail — fix and re-check before signing off.');
        }

        $inspection->fill(['status' => 'signed_off', 'signed_off_by_id' => $by->id, 'signed_off_at' => now()])->save();
        $this->log($inspection, null, $by, null, 'signed_off', "Signed off by {$by->name}");

        return $this->recount($inspection);
    }

    /** The optional supervisor double-check, from the kiosk (a manager / admin fab user) or the office. */
    public function verify(DoorInspection $inspection, string $result, ?string $note, ?FdUser $fdUser, ?User $user): DoorInspection
    {
        if (! in_array($result, ['ok', 'issue'], true)) {
            throw new RuntimeException('Unknown result.');
        }
        if (! $inspection->isSignedOff()) {
            throw new RuntimeException('Only a signed-off inspection can be checked.');
        }
        $note = $note !== null ? (trim($note) ?: null) : null;
        if ($result === 'issue' && ! $note) {
            throw new RuntimeException('Describe the issue.');
        }

        return DB::transaction(function () use ($inspection, $result, $note, $fdUser, $user) {
            $inspection->fill([
                'verify_result' => $result, 'verify_note' => $note, 'verified_at' => now(),
                'verified_by_fd_user_id' => $fdUser?->id, 'verified_by_user_id' => $fdUser ? null : $user?->id,
            ])->save();
            $who = $fdUser?->name ?? $user?->name ?? 'Unknown';
            $this->log($inspection, null, $fdUser, $fdUser ? null : $user, 'verified',
                ($result === 'ok' ? "Supervisor check OK by {$who}" : "Supervisor found an issue ({$who})").($note ? " — {$note}" : ''));

            return $inspection;
        });
    }

    private function recount(DoorInspection $inspection): DoorInspection
    {
        $items = $inspection->items()->get(['result', 'ever_failed']);
        $inspection->total_count = $items->count();
        $inspection->checked_count = $items->whereNotNull('result')->count();
        $inspection->failed_count = $items->where('result', 'fail')->count();
        $inspection->corrected_count = $items->filter(fn ($i) => $i->ever_failed && $i->result !== 'fail')->count();
        if (! $inspection->isSignedOff()) {
            $inspection->status = $inspection->checked_count > 0 ? 'in_progress' : 'not_started';
        }
        $inspection->save();

        return $inspection;
    }

    private function log(DoorInspection $inspection, ?DoorInspectionItem $item, ?FdUser $fdUser, ?User $user, string $action, string $message): void
    {
        DoorInspectionLog::create([
            'door_inspection_id' => $inspection->id, 'door_inspection_item_id' => $item?->id,
            'fd_user_id' => $fdUser?->id, 'user_id' => $user?->id, 'action' => $action, 'message' => mb_substr($message, 0, 255),
        ]);
    }
}
