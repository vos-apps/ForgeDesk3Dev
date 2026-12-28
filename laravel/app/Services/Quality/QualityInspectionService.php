<?php

namespace App\Services\Quality;

use App\Models\DoorInspection;
use App\Models\ElevationInspectionSample;
use App\Models\FaiRequirement;
use App\Models\FdUser;
use App\Models\FdWoElevation;
use App\Models\InspectionCriterion;
use App\Models\QualityInspection;
use App\Models\QualityInspectionItem;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\ImageSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Records QC (finished elevation) and first article inspections.
 *
 * The check sheet comes from inspection_criteria, except for a door / frame line with a configured packet: its
 * QC inspection re-checks the packet's own inspection points, after the fabricator has signed them off
 * (DoorInspectionService). An inspection is submitted whole and never changed; a re-inspection supersedes it.
 */
class QualityInspectionService
{
    public const MAX_PHOTOS = 20;

    // ── Check sheets ─────────────────────────────────────────────────────────

    /**
     * The QC check sheet for a line, with where it came from.
     *
     * @return array{source: string, items: list<array>}
     */
    public function elevationChecklist(FdWoElevation $elevation): array
    {
        // Synced, not just looked up: a packet nobody has opened yet still has to be signed off first.
        $door = $elevation->hasPacket() ? app(DoorInspectionService::class)->sync($elevation)?->load('items') : null;
        if ($door && $door->total_count > 0) {
            if (! $door->isSignedOff()) {
                throw new RuntimeException('The fabricator signs off the packet inspection first; the QC check re-confirms those points.');
            }
            $items = $door->items->sortBy('sort_order')->values()->map(fn ($i) => [
                'key' => 'p:'.$i->point_key, 'point_key' => $i->point_key, 'criterion_id' => null, 'section' => 'Packet inspection points',
                'label' => $i->label, 'input_type' => 'pass_fail', 'expected' => $i->expected, 'unit' => null,
                'tol_plus' => null, 'tol_minus' => null, 'required' => true, 'critical' => false, 'photo_required' => false,
                'fabricator_result' => $i->result,
            ])->all();
            // Photo / record lines from the general sheet still apply to every type.
            $extra = $this->criteria('elevation', null)->filter(fn ($c) => $c->photo_required && $c->elevation_type_ids === null);

            return ['source' => 'packet', 'items' => [...$items, ...$extra->map(fn ($c) => $this->criterionItem($c))->all()]];
        }

        return ['source' => 'checklist', 'items' => $this->criteria('elevation', $elevation->elevation_type_id)->map(fn ($c) => $this->criterionItem($c))->values()->all()];
    }

    /** @return list<array> */
    public function faiChecklist(): array
    {
        return $this->criteria('fai', null)->map(fn ($c) => $this->criterionItem($c))->values()->all();
    }

    private function criteria(string $kind, ?int $typeId)
    {
        return InspectionCriterion::where('kind', $kind)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn ($c) => $typeId === null ? true : $c->appliesToType($typeId))->values();
    }

    private function criterionItem(InspectionCriterion $c): array
    {
        return [
            'key' => 'c:'.$c->id, 'point_key' => null, 'criterion_id' => $c->id, 'section' => $c->section, 'label' => $c->label,
            'input_type' => $c->input_type, 'expected' => null, 'unit' => $c->unit, 'tol_plus' => $c->tol_plus, 'tol_minus' => $c->tol_minus,
            'required' => $c->required, 'critical' => $c->critical, 'photo_required' => $c->photo_required,
        ];
    }

    // ── Recording ────────────────────────────────────────────────────────────

    /**
     * QC inspection of a picked, finished line.
     *
     * @param  array<string, array>  $answers  keyed by checklist item key: {result, nominal, measured, value, comment, photos: [index]}
     * @param  list<array{bytes: string, name?: string}>  $photos
     */
    public function recordElevation(FdWoElevation $elevation, array $answers, array $photos, array $meta, ?FdUser $fdUser, ?User $user): QualityInspection
    {
        $sample = ElevationInspectionSample::where('elevation_id', $elevation->id)->first();
        if (! $sample || ! $sample->isOpen()) {
            throw new RuntimeException('This line is not waiting for a QC inspection.');
        }
        $sheet = $this->elevationChecklist($elevation);
        $rows = $this->grade($sheet['items'], $answers, $photos);

        return DB::transaction(function () use ($elevation, $sample, $sheet, $rows, $photos, $meta, $fdUser, $user) {
            $sample = ElevationInspectionSample::lockForUpdate()->findOrFail($sample->id);
            if (! $sample->isOpen()) {
                throw new RuntimeException('This line was just inspected or released by someone else.');
            }
            $result = collect($rows)->contains('result', 'fail') ? 'fail' : 'pass';
            $inspection = $this->store([
                'kind' => 'elevation', 'source' => $sheet['source'], 'elevation_id' => $elevation->id,
                'work_order_id' => $elevation->work_order_id, 'business_job_id' => $sample->business_job_id ?? $elevation->workOrder?->business_job_id,
                'sample_id' => $sample->id, 'result' => $result,
                'self_inspected' => $fdUser !== null && $this->workedOn($elevation, $fdUser),
                'supersedes_id' => $sample->inspections()->value('id'),
            ], $rows, $photos, $meta, $fdUser, $user);

            // Inspected before it was completed (the completion prompt): the inspection itself shows the pick.
            $sample->update(['status' => $result === 'pass' ? 'passed' : 'failed', 'satisfied_by_inspection_id' => $result === 'pass' ? $inspection->id : null,
                'revealed_at' => $sample->revealed_at ?? now()]);
            $this->notifyResult($inspection, $elevation->elevation_tag ?: 'Elevation #'.$elevation->id);

            return $inspection;
        });
    }

    /** First article inspection of a program's first part on a job. */
    public function recordFai(FaiRequirement $requirement, array $answers, array $photos, array $meta, ?FdUser $fdUser, ?User $user): QualityInspection
    {
        if (! $requirement->isOpen()) {
            throw new RuntimeException('This program does not need a first article inspection on this job.');
        }
        $rows = $this->grade($this->faiChecklist(), $answers, $photos);

        return DB::transaction(function () use ($requirement, $rows, $photos, $meta, $fdUser, $user) {
            $requirement = FaiRequirement::with('program')->lockForUpdate()->findOrFail($requirement->id);
            if (! $requirement->isOpen()) {
                throw new RuntimeException('This first article was just inspected or waived by someone else.');
            }
            $elevation = isset($meta['elevation_id']) ? FdWoElevation::find($meta['elevation_id']) : $requirement->firstElevation;
            $result = collect($rows)->contains('result', 'fail') ? 'fail' : 'pass';
            $inspection = $this->store([
                'kind' => 'fai', 'source' => 'checklist', 'elevation_id' => $elevation?->id, 'work_order_id' => $elevation?->work_order_id,
                'business_job_id' => $requirement->business_job_id, 'fai_requirement_id' => $requirement->id,
                'fab_program_id' => $requirement->fab_program_id,
                'machine_id' => $meta['machine_id'] ?? $requirement->program?->machine_id,
                'header' => array_filter([
                    'part' => $meta['part'] ?? null, 'finish' => $meta['finish'] ?? null, 'operator' => $meta['operator'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
                'result' => $result, 'self_inspected' => false,
                'supersedes_id' => $requirement->inspections()->value('id'),
            ], $rows, $photos, $meta, $fdUser, $user);

            $requirement->update(['status' => $result === 'pass' ? 'passed' : 'failed', 'satisfied_by_inspection_id' => $result === 'pass' ? $inspection->id : null]);
            $this->notifyResult($inspection, 'First article '.$requirement->program->label());

            return $inspection;
        });
    }

    /** Pass / fail for every line of the sheet from the submitted answers. Throws on anything missing. */
    private function grade(array $items, array $answers, array $photos): array
    {
        $rows = [];
        $missing = [];
        foreach (array_values($items) as $i => $item) {
            $a = $answers[$item['key']] ?? [];
            $comment = isset($a['comment']) ? (trim((string) $a['comment']) ?: null) : null;
            $photoIdx = array_values(array_filter((array) ($a['photos'] ?? []), fn ($n) => is_numeric($n) && isset($photos[(int) $n])));
            $row = [
                'criterion_id' => $item['criterion_id'], 'point_key' => $item['point_key'], 'section' => $item['section'],
                'label' => $item['label'], 'input_type' => $item['input_type'], 'expected' => $item['expected'], 'unit' => $item['unit'],
                'tol_plus' => $item['tol_plus'], 'tol_minus' => $item['tol_minus'], 'critical' => $item['critical'],
                'nominal' => null, 'measured' => null, 'value' => null, 'result' => null, 'comment' => $comment, 'sort_order' => $i,
                'photo_indexes' => $photoIdx,
            ];

            $given = $a['result'] ?? null;
            if ($given === 'na') {
                $row['result'] = 'na';
            } elseif ($item['input_type'] === 'measurement') {
                $nominal = $this->number($a['nominal'] ?? null);
                $measured = $this->number($a['measured'] ?? null);
                if ($nominal !== null && $measured !== null) {
                    $row['nominal'] = $nominal;
                    $row['measured'] = $measured;
                    $row['result'] = $this->withinTolerance($nominal, $measured, $item['tol_plus'], $item['tol_minus']) ? 'pass' : 'fail';
                }
            } elseif ($item['input_type'] === 'text') {
                $value = trim((string) ($a['value'] ?? ''));
                if ($value !== '') {
                    $row['value'] = mb_substr($value, 0, 2000);
                    $row['result'] = in_array($given, ['pass', 'fail'], true) ? $given : 'pass';
                }
            } elseif (in_array($given, ['pass', 'fail'], true)) {
                $row['result'] = $given;
            }

            if ($row['result'] === null && $item['required']) {
                $missing[] = $item['label'];
            }
            if ($row['result'] === 'fail' && ! $comment) {
                throw new RuntimeException("Describe what is wrong with \"{$item['label']}\".");
            }
            if ($item['photo_required'] && $row['result'] !== 'na' && $photoIdx === []) {
                throw new RuntimeException("\"{$item['label']}\" needs a photo.");
            }
            $rows[] = $row;
        }
        if ($missing) {
            $n = count($missing);
            throw new RuntimeException("{$n} item".($n === 1 ? ' is' : 's are').' not checked: '.implode(', ', array_slice($missing, 0, 5)).($n > 5 ? '…' : '').'.');
        }

        if (! collect($rows)->contains(fn ($r) => in_array($r['result'], ['pass', 'fail'], true))) {
            throw new RuntimeException($rows ? 'Nothing was checked: every item is N/A or blank.' : 'This check sheet has no items. Add some under Quality → Inspections → Check sheets.');
        }

        return $rows;
    }

    public function withinTolerance(float $nominal, float $measured, ?float $plus, ?float $minus): bool
    {
        $diff = round($measured - $nominal, 6);

        return $diff <= (float) ($plus ?? 0) + 1e-9 && -$diff <= (float) ($minus ?? $plus ?? 0) + 1e-9;
    }

    private function number(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $v = trim((string) $v);
        // Shop fractions: "48 1/4", "13/16", "-1/16". The space is what separates the whole number (QcForm's num() matches).
        if (preg_match('/^(-)?\s*(?:(\d+)\s+)?(\d+)\/(\d+)$/', $v, $m)) {
            if ((int) $m[4] === 0) {
                return null;
            }
            $n = (int) $m[2] + (int) $m[3] / (int) $m[4];

            return $m[1] === '-' ? -$n : $n;
        }

        return is_numeric($v) ? (float) $v : null;
    }

    private function store(array $attrs, array $rows, array $photos, array $meta, ?FdUser $fdUser, ?User $user): QualityInspection
    {
        if (! $fdUser && ! $user) {
            throw new RuntimeException('Who inspected it?');
        }
        $inspection = QualityInspection::create($attrs + [
            'notes' => isset($meta['notes']) ? (mb_substr(trim((string) $meta['notes']), 0, 5000) ?: null) : null,
            'inspected_by_fd_user_id' => $fdUser?->id, 'inspected_by_user_id' => $fdUser ? null : $user?->id,
            'inspected_at' => now(),
        ]);

        $stored = [];
        foreach ($rows as $row) {
            $idx = $row['photo_indexes'];
            unset($row['photo_indexes']);
            $item = $inspection->items()->create($row);
            foreach ($idx as $n) {
                $stored[(int) $n] = $item->id;
            }
        }
        foreach ($photos as $n => $photo) {
            $this->storePhoto($inspection, $stored[$n] ?? null, $photo);
        }
        if (! empty($meta['signature'])) {
            $this->storeSignature($inspection, (string) $meta['signature'], (string) ($meta['signed_by'] ?? ($fdUser?->name ?? $user?->name ?? '')));
        }

        return $inspection;
    }

    private function storePhoto(QualityInspection $inspection, ?int $itemId, array $photo): void
    {
        $bytes = $photo['bytes'] ?? '';
        $mime = ImageSanitizer::sniff($bytes);
        if (! $mime) {
            return; // not a real image: dropped, never stored
        }
        $bytes = ImageSanitizer::reencode($bytes, $mime);
        $path = "quality_inspections/{$inspection->id}/".Str::uuid().'.'.ImageSanitizer::MIMES[$mime];
        Storage::disk('local')->put($path, $bytes);
        $inspection->photos()->create([
            'item_id' => $itemId, 'file_path' => $path, 'file_size' => strlen($bytes), 'file_mime' => $mime,
            'original_name' => Str::limit(basename((string) ($photo['name'] ?? '')), 100, '') ?: 'photo.'.ImageSanitizer::MIMES[$mime],
        ]);
    }

    /** The inspector's signature, drawn on the page and sent as PNG bytes. Saved without touching the record's fields. */
    private function storeSignature(QualityInspection $inspection, string $bytes, string $signedBy): void
    {
        if (ImageSanitizer::sniff($bytes) !== 'image/png') {
            return;
        }
        $path = "quality_inspections/{$inspection->id}/signature-".Str::uuid().'.png';
        Storage::disk('local')->put($path, ImageSanitizer::reencode($bytes, 'image/png'));
        // Part of the submission itself, so written before anyone can read the record.
        DB::table('quality_inspections')->where('id', $inspection->id)
            ->update(['signature_path' => $path, 'signed_by_name' => Str::limit(trim($signedBy), 120, '') ?: null]);
        $inspection->signature_path = $path;
        $inspection->syncOriginalAttribute('signature_path');
    }

    /** Whether the fab user worked on the line: completed one of its steps, signed off its packet, or is completing it now. */
    public function workedOn(FdWoElevation $elevation, FdUser $fdUser): bool
    {
        if ((int) $elevation->completed_by_id === $fdUser->id || QcCompletionGuard::askedUserId($elevation->id) === $fdUser->id) {
            return true;
        }
        if ($elevation->stages()->where('completed_by_id', $fdUser->id)->exists()) {
            return true;
        }

        return DoorInspection::where('elevation_id', $elevation->id)->where('signed_off_by_id', $fdUser->id)->exists();
    }

    private function notifyResult(QualityInspection $inspection, string $what): void
    {
        if ($inspection->result !== 'fail') {
            return;
        }
        $by = $inspection->inspectorFdUser?->name ?? $inspection->inspectorUser?->name ?? 'An inspector';
        $title = $inspection->kind === 'fai' ? "First article failed: {$what}" : "QC inspection failed: {$what}";
        $message = $inspection->kind === 'fai'
            ? "{$by} failed the first article. Correct the program and inspect a new first part."
            : "{$by} failed the QC inspection. Fix the unit and re-inspect it; it stays flagged on its shipment until it passes.";
        SystemNotification::create(['type' => 'quality_inspection_failed', 'level' => 'danger', 'title' => $title, 'message' => $message,
            'data' => ['quality_inspection_id' => $inspection->id, 'elevation_id' => $inspection->elevation_id]]);
    }

    /** API shape of a submitted inspection, with its items and photos. */
    public function toApi(QualityInspection $i, bool $withItems = false): array
    {
        $i->loadMissing(['inspectorFdUser:id,name', 'inspectorUser:id,name', 'program', 'machine:id,name', 'elevation.elevationType:id,name',
            'workOrder.businessJob:id,job_number,job_name', 'qualityReport:id']);
        $wo = $i->workOrder;
        $out = [
            'id' => $i->id, 'kind' => $i->kind, 'source' => $i->source, 'result' => $i->result, 'notes' => $i->notes,
            'inspected_at' => $i->inspected_at?->toIso8601String(), 'inspector' => $i->inspectorName(),
            'inspector_kind' => $i->inspected_by_fd_user_id ? 'shop' : 'office', 'self_inspected' => $i->self_inspected,
            'elevation_id' => $i->elevation_id, 'elevation_tag' => $i->elevation?->elevation_tag, 'elevation_type' => $i->elevation?->elevationType?->name,
            'work_order_id' => $i->work_order_id, 'work_order' => $wo ? ($wo->businessJob?->job_number ? $wo->businessJob->job_number.'-' : '').$wo->release_token : null,
            'job_name' => $wo?->businessJob?->job_name, 'program' => $i->program?->label(), 'machine' => $i->machine?->name,
            'header' => $i->header ?? [], 'supersedes_id' => $i->supersedes_id, 'quality_report_id' => $i->quality_report_id,
            'has_signature' => (bool) $i->signature_path, 'signed_by_name' => $i->signed_by_name,
        ];
        if ($withItems) {
            $i->loadMissing(['items', 'photos']);
            $photosByItem = $i->photos->groupBy('item_id');
            $out['items'] = $i->items->map(fn (QualityInspectionItem $it) => [
                'id' => $it->id, 'section' => $it->section, 'label' => $it->label, 'input_type' => $it->input_type, 'expected' => $it->expected,
                'unit' => $it->unit, 'nominal' => $it->nominal, 'measured' => $it->measured, 'tol_plus' => $it->tol_plus, 'tol_minus' => $it->tol_minus,
                'value' => $it->value, 'result' => $it->result, 'critical' => $it->critical, 'comment' => $it->comment,
                'photo_ids' => ($photosByItem[$it->id] ?? collect())->pluck('id')->values(),
            ])->values();
            $out['photo_ids'] = $i->photos->pluck('id')->values();
        }

        return $out;
    }
}
