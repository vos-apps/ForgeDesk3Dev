<?php

namespace App\Services\Configurator;

use App\Models\DoorFrameConfiguration;

/**
 * Splits the frame parts a hardware backer interrupts (e.g. an electric strike's backer in the lock jamb stop)
 * into the pieces above and below it. Set per backer on the hardware item: which parts, and what it's centered on.
 * A cut that can't be worked out is skipped with a warning and the part stays whole.
 */
class BackerCuts
{
    public function __construct(
        private BackerSelection $backers = new BackerSelection,
        private FrameFormulaEvaluator $evaluator = new FrameFormulaEvaluator,
    ) {}

    /** Changes when the hardware would split the frame differently; null when nothing is split. */
    public function signature(DoorFrameConfiguration $config): ?string
    {
        $cuts = $this->cuts($config);

        return $cuts ? md5(json_encode(array_map(fn ($c) => [$c['parts'], $c['center'], $c['length']], $cuts))) : null;
    }

    /**
     * @param  array<int, array>  $rows  frame generator rows
     * @param  array<int, string>  $warnings
     * @param  array  $dims  FrameBomGenerator::dimensions()
     * @return array<int, array>
     */
    public function apply(DoorFrameConfiguration $config, array $rows, array &$warnings, array $dims): array
    {
        $byPart = [];
        foreach ($this->cuts($config) as $cut) {
            $present = array_intersect($cut['parts'], array_column($rows, 'part_label'));
            if (! $present) {
                // A pair's strikes are usually in the other leaf, so there is nothing to cut.
                if ($dims['opening_type'] === 'pair') {
                    continue;
                }
                $warnings[] = "{$cut['item']}: this frame has no ".implode(' or ', $cut['parts']).' for its backer to cut into — nothing was split.';
            } elseif ($cut['center'] === null || ! $cut['length']) {
                $warnings[] = "{$cut['item']}: ".($cut['length'] ? "{$cut['centered_on']} has no value" : "backer {$cut['backer']} has no length").' — '.implode(' and ', $present).' was not split.';
            } else {
                foreach ($present as $part) {
                    $byPart[$part][] = $cut;
                }
            }
        }
        if (! $byPart) {
            return $rows;
        }

        $out = [];
        foreach ($rows as $row) {
            $cuts = $byPart[$row['part_label']] ?? null;
            $pieces = $cuts && $row['source_type'] === 'profile' ? $this->pieces($row, $cuts, $dims) : null;
            if ($cuts && $pieces === null && $row['source_type'] === 'profile') {
                $warnings[] = implode(' and ', array_unique(array_column($cuts, 'item'))).": the backers don't fit along the {$row['part_label']} — it was not split.";
            }
            if (! $pieces) {
                $out[] = $row;

                continue;
            }

            // One row can be several pieces per frame (both sides' stops); only one of them has the backer.
            $split = min((float) $row['quantity'], (float) $dims['opening_qty']);
            foreach ($pieces as $name => $length) {
                $out[] = array_merge($row, ['part_label' => "{$row['part_label']} — {$name}", 'calculated_length' => $length, 'quantity' => $split]);
            }
            if ($row['quantity'] > $split) {
                $out[] = array_merge($row, ['quantity' => $row['quantity'] - $split]);
            }
        }
        foreach ($out as $i => &$row) {
            $row['sort_order'] = $i;
        }

        return $out;
    }

    /** @return array<string, float>|null piece name => length, bottom up; null when the backers don't fit */
    private function pieces(array $row, array $cuts, array $dims): ?array
    {
        // Heights are from the floor, but a part can stand on the threshold: it starts as high as the threshold shortens it.
        $bottom = 0.0;
        if ($dims['has_threshold']) {
            $profile = $dims['series']->profiles->first(fn ($p) => in_array($row['part_label'], $p->labelsFor($dims['opening_type']), true)
                && $p->appliesTo($dims['opening_type'], $dims['has_transom'], true, $dims['transom_glazing']));
            $length = fn (bool $threshold) => $this->evaluator->evaluate($profile->formulaFor($dims['has_transom'], $threshold), ['has_threshold' => $threshold] + $dims['context'], $dims['section_heights']);
            $bottom = $profile ? max(0.0, $length(false) - $length(true)) : 0.0;
        }

        $top = $bottom + $row['calculated_length'];
        $from = $bottom;
        $lengths = [];
        foreach (collect($cuts)->sortBy('center') as $cut) {
            $lengths[] = $cut['center'] - $cut['length'] / 2 - $from;
            $from = $cut['center'] + $cut['length'] / 2;
        }
        $lengths[] = $top - $from;
        if (min($lengths) <= 1e-6) {
            return null;
        }

        $last = count($lengths) - 1;
        $pieces = [];
        foreach ($lengths as $i => $length) {
            $pieces[match ($i) {
                0 => 'Lower', $last => 'Upper', default => $last > 2 ? "Middle {$i}" : 'Middle'
            }] = round($length, 4);
        }

        return $pieces;
    }

    /** @return array<int, array{item: string, backer: ?string, parts: array<int, string>, centered_on: ?string, center: ?float, length: float}> */
    private function cuts(DoorFrameConfiguration $config): array
    {
        if (! $config->exists || ! $config->includesFrame() || ! $config->frameConfig?->frame_series_id) {
            return [];
        }
        $cuts = [];
        $resolver = null;
        foreach (StandardStrikes::withoutReplaced($config, $config->hardwareLinks()->with('item')->get()) as $link) {
            foreach ($this->backers->rows($config, $link, 'frame')->filter(fn ($b) => ! empty($b->cuts_into)) as $row) {
                $resolver ??= new HwlibResolver($config);
                $center = $row->centered_on ? $resolver->toNum($resolver->resolveVar($row->centered_on, $link->id)['value']) : null;
                $cuts[] = ['item' => $link->item->name, 'backer' => $row->pn ?: $row->backer?->pn, 'parts' => $row->cuts_into,
                    'centered_on' => $row->centered_on, 'center' => $center, 'length' => (float) $row->backer?->length];
            }
        }

        return $cuts;
    }
}
