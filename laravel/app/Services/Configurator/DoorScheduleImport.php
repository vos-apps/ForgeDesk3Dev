<?php

namespace App\Services\Configurator;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibSet;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\DoorFrameOpeningSpec;
use App\Models\DoorFrameScheduleEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns a door schedule CSV into a job's hardware sets and draft configurations: one set per Heading ID
 * (named by it; the HwSet column is only kept as a note) and one draft per Door Number, following its set.
 *
 * plan() says what would happen without writing anything; create() carries out a fresh plan. Nothing that
 * already exists on the job is changed, so loading the same file again creates nothing.
 */
class DoorScheduleImport
{
    public const MAX_ROWS = 2000;

    /** CSV header (lower-cased, spaces removed) => row key. */
    private const COLUMNS = [
        'headingid' => 'heading', 'hwset' => 'hw_set', 'doornumber' => 'door',
        'hand' => 'hand', 'degreeactive' => 'degree_active', 'degreeinactive' => 'degree_inactive',
        // Door opening size.
        'width' => 'width', 'height' => 'height',
    ];

    /**
     * @return array<int, array<string, mixed>> one entry per data line, with its line number
     *
     * @throws RuntimeException when the file as a whole can't be read as a schedule
     */
    public function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        // Excel's plain "CSV" is Windows-1252.
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $contents);
        rewind($handle);

        $header = fgetcsv($handle, 0, ',', '"', '') ?: [];
        $columns = [];
        foreach ($header as $index => $name) {
            $key = self::COLUMNS[Str::lower(preg_replace('/\s+/', '', (string) $name))] ?? null;
            if ($key) {
                $columns[$key] = $index;
            }
        }
        $missing = array_diff(['heading', 'door'], array_keys($columns));
        if ($missing) {
            throw new RuntimeException('This doesn\'t look like a door schedule: it needs "Heading ID" and "Door Number" columns.');
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if (! array_filter($cells, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            $row = ['line' => $line];
            foreach (self::COLUMNS as $key) {
                $row[$key] = isset($columns[$key]) ? trim((string) ($cells[$columns[$key]] ?? '')) : '';
            }
            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('The schedule has more than '.self::MAX_ROWS.' doors. Split it and upload the parts.');
            }
        }
        fclose($handle);

        if (! $rows) {
            throw new RuntimeException('The schedule has no door rows.');
        }

        return $rows;
    }

    /**
     * A schedule dimension in inches: feet and inches (6'0", 3'1-11/16", 3' 2 1/2", 8') or plain inches
     * (36, 36.5", 37 11/16). Null for anything else, so a size is never guessed.
     */
    public static function inches(string $text): ?float
    {
        // Curly quotes and doubled apostrophes arrive from word processors.
        $text = trim(str_replace(["\u{2019}", "\u{2032}", "\u{201D}", "\u{201C}", "\u{2033}", "''"], ["'", "'", '"', '"', '"', '"'], $text));
        $inch = '(?:(\d+(?:\.\d+)?)(?![\d\/.]))?(?:(?:(?<=\d)[\s-]+)?(\d+)\s*\/\s*(\d+))?';
        if (! preg_match('/^(?:(\d+)\s*\\\'\s*-?\s*)?'.$inch.'\s*"?$/', $text, $m)) {
            return null;
        }
        [$feet, $whole, $top, $bottom] = [$m[1] ?? '', $m[2] ?? '', $m[3] ?? '', $m[4] ?? ''];
        if (($feet === '' && $whole === '' && $top === '') || ($top !== '' && ((int) $bottom === 0 || (int) $top >= (int) $bottom))) {
            return null;
        }
        // After feet, twelve or more inches is a typo.
        if ($feet !== '' && (float) $whole >= 12) {
            return null;
        }
        $total = (int) $feet * 12 + (float) $whole + ($top !== '' ? (int) $top / (int) $bottom : 0);

        return $total > 0 && $total <= 999 ? round($total, 4) : null;
    }

    /**
     * @return array{sets: array<int, array>, doors: array<int, array>, warnings: array<int, string>, summary: array<string, int>}
     */
    public function plan(BusinessJob $job, array $rows): array
    {
        $existingSets = ConfiguratorHwlibSet::where('business_job_id', $job->id)->withCount('setItems')->get()
            ->keyBy(fn ($s) => Str::lower(trim($s->name)));
        $existingTags = DoorFrameConfigurationDoor::whereHas('configuration', fn ($q) => $q->where('business_job_id', $job->id))
            ->pluck('door_tag');
        $taken = $existingTags->mapWithKeys(fn ($t) => [Str::lower($t) => $t]);

        $sets = [];
        $doors = [];
        $warnings = [];
        $seen = [];
        $hasSizes = collect($rows)->contains(fn ($r) => $r['width'] !== '' || $r['height'] !== '');
        if (! $hasSizes) {
            $warnings[] = 'This schedule has no widths or heights; enter them on each Opening tab.';
        }

        foreach ($rows as $row) {
            $door = [
                'line' => $row['line'], 'door' => $row['door'], 'heading' => $row['heading'], 'hw_set' => $row['hw_set'] ?: null,
                'hand' => null, 'opening_type' => null, 'width' => null, 'height' => null, 'degree_active' => null, 'degree_inactive' => null,
                'action' => 'create', 'follows_set' => true, 'notes' => [],
            ];
            $skip = function (string $why) use (&$door) {
                $door['action'] = 'skip';
                $door['follows_set'] = false;
                $door['notes'][] = $why;
            };

            if ($row['door'] === '' || $row['heading'] === '') {
                $skip($row['door'] === '' ? 'No door number.' : 'No Heading ID.');
            } elseif (mb_strlen($row['door']) > 50 || str_contains($row['door'], ',') || mb_strlen($row['heading']) > 255) {
                $skip('The door number must be 50 characters or fewer with no commas, and the Heading ID 255 or fewer.');
            } elseif (isset($seen[Str::lower($row['door'])])) {
                $skip('Listed twice — line '.$seen[Str::lower($row['door'])].' is used.');
            } elseif ($taken->has(Str::lower($row['door']))) {
                $skip('Already has a configuration on this job.');
            }
            if ($row['door'] !== '') {
                $seen[Str::lower($row['door'])] ??= $row['line'];
            }

            $hand = Str::upper(str_replace(' ', '', $row['hand']));
            if (isset(DoorFrameScheduleEntry::HANDS[$hand])) {
                $door['hand'] = $hand;
                $door['opening_type'] = DoorFrameScheduleEntry::HANDS[$hand][0];
            } elseif ($door['action'] === 'create') {
                $door['notes'][] = $hand === '' ? 'No hand in the schedule — choose it on the Opening tab.' : "Unknown hand \"{$row['hand']}\" — choose it on the Opening tab.";
            }

            foreach (['width', 'height'] as $key) {
                $door[$key] = self::inches($row[$key]);
                if ($door[$key] === null && $door['action'] === 'create' && $hasSizes) {
                    $door['notes'][] = $row[$key] === '' ? "No {$key} in the schedule — enter it on the Opening tab." : ucfirst($key)." \"{$row[$key]}\" can't be read as a size — left blank.";
                }
            }
            // The same limits the Opening tab asks you to confirm.
            if ($door['action'] === 'create') {
                if ($door['width'] !== null && $door['width'] < 30) {
                    $door['notes'][] = "Width {$door['width']}\" is under the usual 30\" minimum — check it.";
                }
                if ($door['height'] !== null && $door['height'] < 70) {
                    $door['notes'][] = "Height {$door['height']}\" is under the usual 70\" minimum — check it.";
                }
            }

            foreach (['degree_active', 'degree_inactive'] as $key) {
                if ($row[$key] === '') {
                    continue;
                }
                if (ctype_digit($row[$key]) && in_array((int) $row[$key], DoorFrameOpeningSpec::$openingAngleOptions, true)) {
                    $door[$key] = (int) $row[$key];
                } elseif ($door['action'] === 'create') {
                    $door['notes'][] = "Opening degree \"{$row[$key]}\" isn't one the configurator offers — left unset.";
                }
            }
            if ($door['action'] === 'create' && $door['degree_active'] === null && $row['degree_active'] === '') {
                $door['notes'][] = 'No opening degree in the schedule.';
            }

            // A skipped row still contributes its heading, so every listed hardware set exists.
            if ($row['heading'] !== '' && mb_strlen($row['heading']) <= 255) {
                $key = Str::lower($row['heading']);
                $found = $existingSets->get($key);
                $sets[$key] ??= [
                    'name' => $found?->name ?? $row['heading'], 'action' => $found ? 'existing' : 'create', 'id' => $found?->id,
                    'is_pair' => $found ? (bool) $found->is_pair : null, 'items' => $found?->set_items_count ?? 0,
                    'hw_sets' => [], 'doors' => 0,
                ];
                if ($row['hw_set'] !== '' && ! in_array($row['hw_set'], $sets[$key]['hw_sets'], true)) {
                    $sets[$key]['hw_sets'][] = $row['hw_set'];
                }
                // A new set is single or pair according to the first door that says which.
                $sets[$key]['is_pair'] ??= $door['opening_type'] ? $door['opening_type'] === 'pair' : null;
            }

            $doors[] = $door;
        }

        foreach ($sets as &$set) {
            $set['is_pair'] ??= false;
        }
        unset($set);

        foreach ($doors as &$door) {
            if ($door['action'] !== 'create') {
                continue;
            }
            $set = &$sets[Str::lower($door['heading'])];
            $door['heading'] = $set['name'];
            // A set is for singles or for pairs; a door of the other kind can't follow it.
            if ($door['opening_type'] && ($door['opening_type'] === 'pair') !== $set['is_pair']) {
                $door['follows_set'] = false;
                $door['notes'][] = "Set \"{$set['name']}\" is for ".($set['is_pair'] ? 'pairs' : 'singles').' — this door is not linked to it.';
            } else {
                $set['doors']++;
            }
            unset($set);

            // "1060" on the schedule may be the "1060-1" already configured.
            $similar = $existingTags->filter(fn ($t) => preg_match('/^'.preg_quote($door['door'], '/').'-\d$/i', $t)
                || preg_match('/^'.preg_quote($t, '/').'-\d$/i', $door['door']));
            if ($similar->isNotEmpty()) {
                $door['notes'][] = 'This job already has door '.$similar->implode(', ').' — check this is not the same door.';
            }
        }
        unset($door);

        $listed = array_keys($sets);
        $others = $existingSets->reject(fn ($s, $key) => in_array($key, $listed, true));
        if ($others->isNotEmpty()) {
            $warnings[] = 'This job already has other hardware sets, which are left as they are: '.$others->pluck('name')->implode(', ').'.';
        }
        $filled = collect($sets)->where('action', 'existing')->where('items', '>', 0);
        if ($filled->isNotEmpty()) {
            $warnings[] = 'These sets already exist with hardware in them; new doors that follow them get that hardware: '.$filled->pluck('name')->implode(', ').'.';
        }

        $doors = collect($doors);

        return [
            'sets' => array_values($sets),
            'doors' => $doors->values()->all(),
            'warnings' => $warnings,
            'summary' => [
                'sets_to_create' => collect($sets)->where('action', 'create')->count(),
                'sets_existing' => collect($sets)->where('action', 'existing')->count(),
                'doors_to_create' => $doors->where('action', 'create')->count(),
                'doors_skipped' => $doors->where('action', 'skip')->count(),
                'doors_flagged' => $doors->where('action', 'create')->filter(fn ($d) => $d['notes'])->count(),
            ],
        ];
    }

    /**
     * Plans again under a lock on the job (so a double submit can't create twice) and creates it all, or nothing.
     *
     * @param  \Closure(array): void  $authorize  sees the plan before anything is written
     */
    public function create(BusinessJob $job, array $rows, string $jobScope, int $userId, ?string $fileName, \Closure $authorize): array
    {
        return DB::transaction(function () use ($job, $rows, $jobScope, $userId, $fileName, $authorize) {
            BusinessJob::whereKey($job->id)->lockForUpdate()->first();
            $plan = $this->plan($job, $rows);
            $authorize($plan);

            $sets = [];
            foreach ($plan['sets'] as $row) {
                $sets[$row['name']] = $row['action'] === 'existing'
                    ? ConfiguratorHwlibSet::findOrFail($row['id'])
                    : ConfiguratorHwlibSet::create([
                        'business_job_id' => $job->id, 'name' => $row['name'], 'is_pair' => $row['is_pair'],
                        'notes' => $row['hw_sets'] ? 'Door schedule HwSet '.implode(', ', $row['hw_sets']) : null,
                    ]);
                $sets[$row['name']]->load('setItems.values', 'setItems.functions');
            }

            $sync = app(HwlibSetSync::class);
            foreach ($plan['doors'] as $door) {
                if ($door['action'] !== 'create') {
                    continue;
                }
                $config = DoorFrameConfiguration::create([
                    'business_job_id' => $job->id, 'job_scope' => $jobScope, 'quantity' => 1,
                    'status' => 'draft', 'created_by_id' => $userId,
                ]);
                DoorFrameConfigurationDoor::create(['configuration_id' => $config->id, 'door_tag' => $door['door']]);
                DoorFrameScheduleEntry::create([
                    'configuration_id' => $config->id, 'heading_id' => $door['heading'], 'hw_set' => $door['hw_set'],
                    'door_number' => $door['door'], 'opening_width' => $door['width'], 'opening_height' => $door['height'], 'hand' => $door['hand'], 'degree_active' => $door['degree_active'],
                    'degree_inactive' => $door['degree_inactive'], 'source_file' => $fileName,
                ]);
                if ($door['follows_set']) {
                    // Following the set means hardware added to it later reaches this opening.
                    $set = $sets[$door['heading']];
                    $sync->materialize($set, $config);
                    DB::table('door_frame_configuration_hwlib_sets')->insert([
                        'configuration_id' => $config->id, 'set_id' => $set->id, 'applied_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            return $plan;
        });
    }
}
