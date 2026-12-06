<?php

namespace App\Services\Configurator;

use App\Models\BusinessJob;
use App\Models\DoorFrameConfiguration;
use App\Models\FdWoElevation;
use App\Models\FdWorkOrder;
use Illuminate\Support\Collection;

/**
 * Builds the door-leaf checklist label *data* — renderer-agnostic on purpose: the /config/labels
 * page lays it out on label sheets, and the pdfs.door-labels-* views on label-printer stock.
 *
 * Port of fab_utils' door-labels.html "Leaf Checklist": one label per (physical door, leaf) —
 * a pair prints an LH and an RH leaf, a single prints one — carrying job/WO, the door tag, the
 * hand, a physical-verification checklist and an initials line.
 *
 * Hand is shown as fill (LH/LHR = solid) vs outline (RH/RHR), not colour, so it survives
 * black-and-white sheets and thermal labels alike.
 */
class DoorLabelService
{
    /** Verification items printed on every leaf's label. */
    public const CHECKLIST_ITEMS = ['Glass Stops', 'Set Blocks', 'Hinge Screws', 'Glass Jack'];

    /** Hardware categories that add their own checklist item when linked to the opening. */
    public const CHECKLIST_HARDWARE_CATEGORIES = ['Strike', 'EPT', 'Overhead Stop'];

    public function __construct(private PackageReportService $packageReport) {}

    /**
     * @param  Collection<int, DoorFrameConfiguration>  $configs
     * @return array<int, array>
     */
    public function build(Collection $configs): array
    {
        $configs->loadMissing([
            'businessJob', 'workOrder', 'doors', 'openingSpecs',
            'doorConfigs.parts', 'hardwareLinks.item.category', 'hardwareLinks.item.defaultStrikeItem.category',
        ]);

        $entries = [];
        foreach ($configs as $config) {
            if (! $config->includesDoor() || ! $config->doorConfigs->count()) {
                continue;
            }

            // One set per physical door (a config's qty is its number of door tags).
            $tags = $config->doors->pluck('door_tag')->filter()->values();
            if ($tags->isEmpty()) {
                $tags = collect(["Config #{$config->id}"]);
            }

            foreach ($tags as $tag) {
                $entries[] = ['config' => $config, 'tag' => (string) $tag];
            }
        }

        usort($entries, fn ($a, $b) => $this->compare($a, $b));

        $labels = [];
        foreach ($entries as ['config' => $config, 'tag' => $tag]) {
            $this->leafLabels($labels, $config, $tag);
        }

        return $labels;
    }

    /**
     * Labels for one Door line of a work order. A pair's "-LH"/"-RH" line gets just its own leaf. A door
     * that isn't in the configurator (or isn't filled in there) gets the standard checklist.
     *
     * @return array<int, array>
     */
    public function forElevation(FdWoElevation $elevation): array
    {
        $elevation->loadMissing(['workOrder.businessJob', 'doorFrameConfiguration.openingSpecs']);
        $config = $elevation->doorFrameConfiguration;
        $tag = trim((string) $elevation->elevation_tag);
        $base = ElevationConfigurationMatcher::stripLeafSuffix($tag);
        $side = $base === $tag ? null : strtoupper($tag[strlen($base) + 1]);

        $labels = array_filter(
            $config ? $this->build($config->newCollection([$config])) : [],
            fn ($l) => in_array($l['door'], [$tag, $base], true)
        );

        if (! $labels) {
            $handing = $config?->openingSpecs?->deriveDoorHanding() ?? ($side ? 'PAIR' : null);
            $labels = array_map(fn ($hand) => [
                'job' => $this->jobLine($elevation->workOrder?->businessJob, $elevation->workOrder),
                'door' => $base,
                ...$hand,
                'items' => self::CHECKLIST_ITEMS,
            ], $this->handInfo($handing));
        }

        return array_values(array_filter($labels, fn ($l) => ! $side || ! $l['pair'] || $l['side'] === $side));
    }

    /**
     * The label for any other work order line. A frame from the configurator lists the hardware that goes
     * on it; everything else (and a frame with none) gets a plain label with its type.
     *
     * @return array{job: string, tag: string, badge: string, solid: bool, note: ?string, items: array<int, array{text: string, detail: string}>}
     */
    public function frameLabel(FdWoElevation $elevation): array
    {
        $elevation->loadMissing(['elevationType', 'workOrder.businessJob', 'doorFrameConfiguration.openingSpecs']);
        $type = mb_strtoupper($elevation->elevationType?->name ?? 'Frame');
        $config = $elevation->elevationType?->name === 'Frame' ? $elevation->doorFrameConfiguration : null;
        $hands = $this->handInfo($config?->openingSpecs?->deriveDoorHanding());
        $hand = count($hands) > 1 ? 'PAIR' : $hands[0]['hand'];

        return [
            'job' => $this->jobLine($elevation->workOrder?->businessJob, $elevation->workOrder),
            'tag' => (string) $elevation->elevation_tag,
            'badge' => $hand ?? $type,
            'solid' => $hand !== null && $hand !== 'PAIR' && $hands[0]['side'] === 'L',
            'note' => $hand ? $type.($hands[0]['inswing'] ? ' · INSWING' : '') : null,
            'items' => $config?->includesFrame() ? $this->packageReport->frameHardware($config)->map(fn ($h) => [
                'text' => ($h['category'] ?: $h['name']).($h['qty'] > 1 ? " ×{$h['qty']}" : ''),
                'detail' => $h['name'],
            ])->all() : [],
        ];
    }

    private function leafLabels(array &$labels, DoorFrameConfiguration $config, string $tag): void
    {
        $doorConfig = $config->doorConfigs->first();
        $hasMid = $doorConfig->parts->contains(fn ($p) => strtoupper((string) $p->part_label) === 'MIDRAIL');
        // The hardware the BOM and sheets use: a lockset's default strike counts even if never linked.
        $links = StandardStrikes::withoutReplaced($config, StandardStrikes::withDefaults($config, $config->hardwareLinks))
            ->reject(fn ($l) => $l->item?->field_install);
        // Prep-only items (the ASA strike) are named on the door's label; they don't stand in for the Strike check.
        [$prepOnly, $ours] = $links->partition(fn ($l) => $l->item?->by_others);
        $linkedCategories = $ours->map(fn ($l) => $l->item?->category?->name)->filter()->all();
        $hardware = array_values(array_filter(
            self::CHECKLIST_HARDWARE_CATEGORIES,
            fn ($c) => in_array($c, $linkedCategories, true)
        ));
        $prep = $prepOnly->map(fn ($l) => $l->item->name.' (prep)')->unique()->values()->all();
        $items = [...($hasMid ? ['Midrail'] : []), ...self::CHECKLIST_ITEMS, ...$hardware, ...$prep];

        foreach ($this->handInfo($config->openingSpecs?->deriveDoorHanding()) as $hand) {
            $labels[] = [
                'job' => $this->jobLine($config->businessJob, $config->workOrder),
                'door' => $tag,
                'hand' => $hand['hand'],
                'side' => $hand['side'],
                'pair' => $hand['pair'],
                'inswing' => $hand['inswing'],
                'items' => $items,
            ];
        }
    }

    /**
     * One entry per leaf. A pair prints an LH and an RH leaf (which leaf is active doesn't change
     * which is which); a single prints its one hand; center-pivot singles have no hinge side.
     *
     * @return array<int, array{hand: ?string, side: ?string, inswing: bool, pair: bool}>
     */
    public function handInfo(?string $handing): array
    {
        return match ($handing) {
            'PAIR-RHRA', 'PAIR-LHRA', 'PAIR', 'CP PAIR' => [
                ['hand' => 'LH', 'side' => 'L', 'inswing' => false, 'pair' => true],
                ['hand' => 'RH', 'side' => 'R', 'inswing' => false, 'pair' => true],
            ],
            'LH (INSWING)' => [['hand' => 'LH', 'side' => 'L', 'inswing' => true, 'pair' => false]],
            'LHR' => [['hand' => 'LHR', 'side' => 'L', 'inswing' => false, 'pair' => false]],
            'RH (INSWING)' => [['hand' => 'RH', 'side' => 'R', 'inswing' => true, 'pair' => false]],
            'RHR' => [['hand' => 'RHR', 'side' => 'R', 'inswing' => false, 'pair' => false]],
            default => [['hand' => null, 'side' => null, 'inswing' => false, 'pair' => false]],
        };
    }

    private function jobLine(?BusinessJob $job, ?FdWorkOrder $workOrder): string
    {
        $name = $job?->job_name ?: $job?->job_number;

        return trim(implode(' · ', array_filter([
            $name,
            $workOrder?->release_token,
        ])));
    }

    /** Group a run physically: job, then work order, then door tag (natural order: 9 < 10). */
    private function compare(array $a, array $b): int
    {
        $key = fn ($e) => [
            (string) ($e['config']->businessJob?->job_name ?? ''),
            (string) ($e['config']->workOrder?->release_token ?? ''),
            $e['tag'],
        ];
        [$ka, $kb] = [$key($a), $key($b)];
        foreach ([0, 1, 2] as $i) {
            $c = strnatcasecmp($ka[$i], $kb[$i]);
            if ($c !== 0) {
                return $c;
            }
        }

        return 0;
    }
}
