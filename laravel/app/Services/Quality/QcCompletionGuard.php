<?php

namespace App\Services\Quality;

use App\Models\ElevationInspectionSample;
use App\Models\FdWoElevation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Asks for the QC inspection before a picked line is completed. Admins see the QC step on the line, so they are
 * not asked. Everyone else does not know which lines were picked: finishing a picked line's last step is answered
 * with a 409 `qc_before_complete`, the screen offers the check sheet, and the call is repeated with `qc_ack`
 * (inspected, or completing without it: the line then stays due for QC and tagged on the shipment).
 */
class QcCompletionGuard
{
    /**
     * @param  list<array{0: FdWoElevation, 1: list<int>|null}>  $targets  each line with the ids of the steps this
     *                                                                     action completes; null when the line itself is being marked complete
     */
    public function check(Request $request, array $targets, bool $isAdmin): ?JsonResponse
    {
        if ($isAdmin || $request->boolean('qc_ack')) {
            return null;
        }
        $lines = [];
        foreach ($targets as [$elevation, $completing]) {
            if (! $this->wouldClose($elevation, $completing) || $this->awaitingPacketSignOff($elevation)) {
                continue;
            }
            $sample = ElevationInspectionSample::where('elevation_id', $elevation->id)->where('selected', true)
                ->whereIn('status', ElevationInspectionSample::OPEN)->first();
            if ($sample) {
                $elevation->loadMissing('elevationType:id,name');
                $lines[] = ['elevation_id' => $elevation->id, 'sample_id' => $sample->id, 'tag' => $elevation->elevation_tag,
                    'type' => $elevation->elevationType?->name, 'status' => $sample->status];
            }
        }
        if (! $lines) {
            return null;
        }
        $what = count($lines) === 1 ? ($lines[0]['tag'] ?: 'This elevation').' was' : count($lines).' of these elevations were';

        return response()->json([
            'code' => 'qc_before_complete',
            'message' => "{$what} picked for a QC inspection. Inspect before completing.",
            'lines' => $lines,
        ], 409);
    }

    /**
     * A configured door/frame line's QC re-checks the packet points the fabricator signs off, so it cannot come
     * first: until the sign-off, its own gate stops completion, and the sign-off asks for the QC check instead.
     */
    private function awaitingPacketSignOff(FdWoElevation $elevation): bool
    {
        if (! $elevation->hasPacket()) {
            return false;
        }
        $door = \App\Models\DoorInspection::where('elevation_id', $elevation->id)->first();

        return ! $door || ($door->total_count > 0 && ! $door->isSignedOff());
    }

    /** Whether this action leaves every step of the line finished (or marks the line complete itself). */
    public function wouldClose(FdWoElevation $elevation, ?array $completing): bool
    {
        if ($elevation->date_completed) {
            return false;
        }
        if ($completing === null) {
            return true;
        }
        $stages = $elevation->stages()->get();

        return $stages->isNotEmpty()
            && $stages->every(fn ($s) => in_array($s->id, $completing, true) || $s->isTerminal())
            && $stages->contains(fn ($s) => in_array($s->id, $completing, true) || $s->status === 'complete');
    }
}
