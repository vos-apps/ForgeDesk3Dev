<?php

namespace App\Livewire\CutFlow;

use App\Support\Search;
use App\Models\CutFlow\CutFlowSetting;
use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\CutLogEntry;
use App\Models\CutFlow\Part;
use App\Models\CutFlow\StickItem;
use App\Models\CutFlow\StickSession;
use App\Models\FdUser;
use App\Models\Product;
use App\Services\CutFlow\CutListProgress;
use App\Services\CutFlow\CutPlanner;
use App\Services\CutFlow\DropLabel;
use App\Services\CutFlow\DropPlanner;
use App\Services\CutFlow\TigerBridgeClient;
use App\Support\Dimension;
use App\Support\IpAllowlist;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.cutflow.layout')]
class Dashboard extends Component
{
    // null | 'manual' | 'stick' | 'login' | 'jobs'
    public ?string $modal = null;

    /** Finish problems found by the last cut-list import (flashed by ImportController). */
    public array $importWarnings = [];

    public string $keypadValue = '';

    // Drop Label modal: part number + finish + length for a one-off drop-rack tag.
    public string $dropPart = '';

    public ?string $dropFinish = null;

    public string $dropLength = '';

    public string $dropError = '';

    public ?int $activeStickId = null;

    // true right after a profile's last piece is cut, so the idle panel can say so
    public bool $profileComplete = false;

    // "Rail · C2" of the profile that just finished, for the "<part> complete" note
    public ?string $completedProfileLabel = null;

    // which part_id+finish list the sidebar/stick-entry flow is scoped to
    public ?string $activeProfileName = null;

    public ?string $activeProfileFinish = null;

    // ids of the cut_jobs currently selected — the pool CutPlanner optimizes
    // across is the union of all parts belonging to these jobs
    public array $activeJobIds = [];

    // filters the job list inside the job-picker modal — shops running
    // 20-40 active jobs at once need to search rather than scan a wall of
    // checkboxes
    public string $jobSearch = '';

    // The picker is two steps: 'jobs' (ForgeDesk jobs) then 'orders' (the work orders / cut lists
    // under the chosen jobs). $pickJobKeys holds the step-1 checkmarks; see jobGroupKey().
    public string $pickStep = 'jobs';

    public array $pickJobKeys = [];

    // hides "Done" rows from the active profile's cut-list table — a
    // finished job's list is mostly completed pieces, which buries the
    // handful still pending under noise.
    public bool $showCompleted = true;

    // The job picker lists only lists with work left (pending / in progress). Completed lists stay
    // hidden until asked for, and only one can be selected at a time. Reset each time the picker opens.
    public bool $showCompletedJobs = false;

    // idle | positioning | printing — just tracks whether a move/print
    // request is in flight, to disable buttons and block concurrent
    // actions. The red/orange/yellow/green cut state and the "awaiting cut
    // sensor" state are both computed (see currentItemState()/
    // awaitingSensor()), not stored here.
    #[Locked]
    public string $tigerStatus = 'idle';

    // Last known TigerStop connection/position, from tiger-bridge's GET
    // /status — see refreshTigerBridgeStatus(). The amp has no "read
    // current position" query, so lastPosition is the last inches value
    // tiger-bridge successfully moved it to (see TigerBridgeClient).
    #[Locked]
    public bool $tigerConnected = false;

    #[Locked]
    public ?float $tigerPosition = null;

    #[Locked]
    public ?string $tigerPositionAt = null;

    // The stop's travel limits (inches), read by tiger-bridge from the amp's
    // D10/D11 on connect and passed through GET /status. Null until known —
    // then nothing is range-checked here and the amp's own error applies.
    // Kept across a failed status poll rather than reset, since they only
    // change if someone reconfigures the amp.
    #[Locked]
    public ?float $tigerLimitMin = null;

    #[Locked]
    public ?float $tigerLimitMax = null;

    // tiger-bridge's own version (from GET /status) and whether it's older
    // than TigerBridgeClient::MIN_BRIDGE_VERSION — i.e. the shop box is
    // still running a stale copy of the bridge.
    #[Locked]
    public ?string $tigerBridgeVersion = null;

    #[Locked]
    public bool $tigerBridgeOutdated = false;

    // Unix timestamp of the last manual move/cut action (see
    // markBridgeActivity()) — drives the fast-vs-slow status poll interval
    // in bridgePollIntervalMs() below.
    #[Locked]
    public ?int $lastBridgeActivityAt = null;

    public string $lastError = '';

    public string $loginError = '';

    // Why the entered stick length couldn't be planned, shown in the New Stick modal.
    public string $stickError = '';

    // Unix timestamp of the last full render; see pollTigerBridge().
    #[Locked]
    public int $renderedAt = 0;

    // --- operator identity ------------------------------------------------
    // Multiple operators can be signed in at once (second-person help on
    // high-volume runs). $crew is the roster of everyone currently signed in
    // on this tablet; each entry is
    // ['key' => <session-local uuid>, 'operator_id' => ?int, 'name' => string].
    // operator_id is a ForgeDesk FdUser id (fab_pin-verified) — there is no
    // "Unknown"/bypass entry anymore (see openManual()): with an empty crew
    // the dashboard restricts to manual entry only, so there's nothing left
    // for a bypass to unlock.
    // $activeCrewKey picks who gets credited on the *next* action — tapping
    // a crew chip switches it without re-entering a PIN, so two people can
    // trade off the "next cut" button without signing each other out.

    #[Locked]
    public array $crew = [];

    #[Locked]
    public ?string $activeCrewKey = null;

    public function mount(Request $request, CutPlanner $planner, TigerBridgeClient $bridge): void
    {
        $this->refreshTigerBridgeStatus($bridge);

        $this->importWarnings = session('finish_warnings', []);
        $this->crew = session('cutflow_crew', []);
        $this->activeCrewKey = session('cutflow_active_crew_key');

        if (! empty($this->crew) && ! $this->activeOperator()) {
            $this->activeCrewKey = $this->crew[0]['key'];
            $this->persistCrew();
        }

        $this->activeJobIds = session('cutflow_active_job_ids', []);
        $this->showCompleted = session('cutflow_show_completed', true);

        if ($request->filled('job')) {
            $jobId = (int) $request->query('job');

            if (CutJob::whereKey($jobId)->exists() && ! in_array($jobId, $this->activeJobIds, true)) {
                // A completed list is only ever selected on its own.
                $this->activeJobIds = in_array($jobId, CutJob::completedIds(), true) ? [$jobId] : [...$this->activeJobIds, $jobId];
            }
        }

        // drop any job ids that no longer exist
        $this->activeJobIds = $this->normalizedSelection(CutJob::whereIn('id', $this->activeJobIds)->pluck('id')->all());

        $this->persistJobSelection();

        // Nothing selected (fresh sign-in): ask which jobs/work orders instead of loading a default page.
        if ($this->signedIn() && empty($this->activeJobIds)) {
            $this->openJobsModal();
        }

        $active = $this->availableSticks()->last();
        $this->activeStickId = $active?->id;

        if ($active) {
            $this->activeProfileName = $active->part_name;
            $this->activeProfileFinish = $active->finish;

            return;
        }

        $firstProfile = $planner->activeProfiles($this->activeJobIds, $this->viewingCompleted())->first();
        $this->activeProfileName = $firstProfile?->name;
        $this->activeProfileFinish = $firstProfile?->finish;
    }

    /** Runs at the end of every request, polls included: keeps this device's claim on its stick alive. */
    public function dehydrate(): void
    {
        if ($this->signedIn() && $this->activeStickId && ! $this->heldElsewhere($this->activeStickId)) {
            Cache::put($this->stickHoldKey($this->activeStickId), $this->deviceKey(), now()->addMinutes((int) config('session.lifetime')));
        }
    }

    /** Identifies this browser session, so a sign-in elsewhere can't end or pick up the stick being cut here. */
    protected function deviceKey(): string
    {
        return session()->remember('cutflow_device_key', fn () => (string) Str::uuid());
    }

    protected function stickHoldKey(int $stickId): string
    {
        return 'cutflow:stick-held-by:'.$stickId;
    }

    protected function heldElsewhere(int $stickId): bool
    {
        $holder = Cache::get($this->stickHoldKey($stickId));

        return $holder !== null && $holder !== $this->deviceKey();
    }

    /** Active sticks, oldest first, that no other device is working on: this device's own and abandoned ones. */
    protected function availableSticks(): Collection
    {
        return StickSession::where('status', 'active')->whereNull('cancelled_at')->orderBy('id')->get()
            ->reject(fn (StickSession $stick) => $this->heldElsewhere($stick->id))
            ->values();
    }

    protected function signedIn(): bool
    {
        return ! empty($this->crew);
    }

    protected function persistJobSelection(): void
    {
        session(['cutflow_active_job_ids' => $this->activeJobIds]);
    }

    public function toggleJob(int $jobId): void
    {
        if (! $this->signedIn()) {
            return;
        }

        $completed = CutJob::completedIds();

        if (in_array($jobId, $this->activeJobIds, true)) {
            $this->activeJobIds = array_values(array_diff($this->activeJobIds, [$jobId]));
        } elseif (in_array($jobId, $completed, true)) {
            // A completed list replaces whatever was selected: one at a time, never mixed with open lists.
            $this->activeJobIds = [$jobId];
        } else {
            $this->activeJobIds = [...array_diff($this->activeJobIds, $completed), $jobId];
        }

        $this->persistJobSelection();
    }

    /**
     * A selection is either any number of open lists or exactly one completed list. Mixed selections
     * (e.g. left over in the session) keep the open lists; several completed lists keep the first.
     */
    protected function normalizedSelection(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $completed = array_values(array_intersect($ids, CutJob::completedIds()));

        if (! $completed) {
            return $ids;
        }

        return count($ids) > count($completed)
            ? array_values(array_diff($ids, $completed))
            : [$completed[0]];
    }

    /** True when every selected list is completed: the cut list then shows finished pieces so one can be recut. */
    protected function viewingCompleted(): bool
    {
        return $this->activeJobIds !== []
            && count(array_intersect($this->activeJobIds, CutJob::completedIds())) === count($this->activeJobIds);
    }

    /**
     * The job picker: a checkbox wall doesn't scale past a handful of jobs,
     * so this is a searchable modal instead of the old always-visible pill
     * bar. Query is filtered in filteredJobs() below.
     */
    public function openJobsModal(): void
    {
        if (! $this->signedIn()) {
            return;
        }

        $this->modal = 'jobs';
        $this->jobSearch = '';
        $this->showCompletedJobs = false;
        $this->pickStep = 'jobs';

        // Pre-check the jobs that already have a selected work order.
        $this->pickJobKeys = CutJob::withDisplayLabels(CutJob::whereIn('id', $this->activeJobIds)->get())
            ->map(fn ($job) => $this->jobGroupKey($job))->unique()->values()->all();
    }

    /** Step-1 identity of a cut list's parent job: the ForgeDesk job id, else its own name (CSV imports). */
    protected function jobGroupKey(CutJob $job): string
    {
        return $job->getAttribute('group_key') ?? 'n:'.$job->name;
    }

    /** All cut lists with their step-1 group key and title attached. */
    protected function groupedCutJobs()
    {
        $jobs = CutJob::withDisplayLabels(CutJob::all());
        $wos = \App\Models\FdWorkOrder::whereIn('id', $jobs->pluck('work_order_id')->filter()->all())->pluck('business_job_id', 'id');

        return $jobs->each(function (CutJob $job) use ($wos) {
            $bj = $job->work_order_id ? $wos->get($job->work_order_id) : null;
            $job->setAttribute('group_key', $bj ? 'b:'.$bj : 'n:'.$job->name);
        });
    }

    /** Step 1 list: one row per job, with how many open work orders it has. */
    protected function jobGroups()
    {
        $completed = CutJob::completedIds();
        return $this->groupedCutJobs()->groupBy('group_key')->map(fn ($lists, $key) => (object) [
            'key' => $key,
            'title' => $lists->first()->job_title,
            'open' => $lists->reject(fn ($j) => in_array($j->id, $completed, true))->count(),
            'total' => $lists->count(),
        ])->filter(fn ($g) => ($g->open > 0 || $this->showCompletedJobs)
            && Search::matches($this->jobSearch, $g->title))
            ->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function togglePickJob(string $key): void
    {
        $this->pickJobKeys = in_array($key, $this->pickJobKeys, true)
            ? array_values(array_diff($this->pickJobKeys, [$key]))
            : [...$this->pickJobKeys, $key];
    }

    public function continueToWorkOrders(): void
    {
        if (empty($this->pickJobKeys)) {
            return;
        }

        $this->pickStep = 'orders';
        $this->jobSearch = '';

        // Drop previously selected work orders that belong to jobs no longer checked.
        $keep = $this->groupedCutJobs()->filter(fn ($j) => in_array($j->group_key, $this->pickJobKeys, true))->pluck('id')->all();
        $this->activeJobIds = array_values(array_intersect($this->activeJobIds, $keep));
        $this->persistJobSelection();
    }

    public function backToJobs(): void
    {
        $this->pickStep = 'jobs';
        $this->jobSearch = '';
    }

    /** Closes the picker and loads the first profile of the chosen work orders. */
    public function finishPicking(CutPlanner $planner): void
    {
        if (empty($this->activeJobIds)) {
            return;
        }

        $this->modal = null;

        if (! $this->activeStickId) {
            $first = $planner->activeProfiles($this->activeJobIds, $this->viewingCompleted())->first();
            $this->activeProfileName = $first?->name;
            $this->activeProfileFinish = $first?->finish;
        }
    }

    /** Parts-cut breakdown for the selected cut lists, with a projected time to finish. */
    public function openProgressModal(): void
    {
        if (! $this->signedIn() || $this->activeJobIds === []) {
            return;
        }

        $this->modal = 'progress';
    }

    /** Part photo enlarged over the cut card. Lives here (not in the DOM) so it survives Livewire's auto-refreshes. */
    public bool $partPhotoOpen = false;

    public function togglePartPhoto(): void
    {
        $this->partPhotoOpen = ! $this->partPhotoOpen;
    }

    public function toggleShowCompletedJobs(): void
    {
        $this->showCompletedJobs = ! $this->showCompletedJobs;
    }

    protected function filteredJobs()
    {
        $completed = CutJob::completedIds();

        // Completed lists are hidden unless asked for; a completed list that is already selected stays
        // visible so it can be deselected.
        $jobs = $this->groupedCutJobs()
            ->filter(fn ($job) => $this->pickJobKeys === [] || in_array($job->group_key, $this->pickJobKeys, true))
            ->reject(fn ($job) => ! $this->showCompletedJobs
                && in_array($job->id, $completed, true)
                && ! in_array($job->id, $this->activeJobIds, true))
            ->values();
        $jobs->each(fn ($job) => $job->setAttribute('is_completed', in_array($job->id, $completed, true)));

        if ($this->jobSearch === '') {
            return $jobs;
        }

        // Matches the job name, the release code, or the raw cut-job name
        // (job number + release for work-order jobs, e.g. "3260901-WO1").
        return $jobs->filter(fn ($job) => Search::matches($this->jobSearch, $job->job_title, $job->release_label, $job->name))->values();
    }

    /**
     * Adds every job currently matching the search box to the selection
     * (union, not replace) — searching "kitchen" then "Select visible"
     * twice with different search terms should keep stacking jobs, not
     * wipe out an earlier pick.
     */
    public function selectVisibleJobs(): void
    {
        // Open lists only: completed lists are selected one at a time.
        $ids = $this->filteredJobs()->reject(fn ($job) => $job->is_completed)->pluck('id')->all();
        $this->activeJobIds = array_values(array_unique([...array_diff($this->activeJobIds, CutJob::completedIds()), ...$ids]));
        $this->persistJobSelection();
    }

    public function clearJobSelection(): void
    {
        $this->activeJobIds = [];
        $this->persistJobSelection();
    }

    public function toggleShowCompleted(): void
    {
        $this->showCompleted = ! $this->showCompleted;
        session(['cutflow_show_completed' => $this->showCompleted]);
    }

    public function switchProfile(string $name, ?string $finish): void
    {
        $finish = $finish ?: null;

        if ($this->activeProfileName === $name && $this->activeProfileFinish === $finish) {
            $this->activeProfileName = null;
            $this->activeProfileFinish = null;

            return;
        }

        $this->activeProfileName = $name;
        $this->activeProfileFinish = $finish;
        $this->profileComplete = false;
        $this->completedProfileLabel = null;
    }

    // --- operator crew (multiple signed-in operators) ----------------------

    protected function persistCrew(): void
    {
        session([
            'cutflow_crew' => $this->crew,
            'cutflow_active_crew_key' => $this->activeCrewKey,
        ]);
    }

    /**
     * The crew entry currently credited for the next action, or null if
     * nobody's signed in.
     */
    protected function activeOperator(): ?array
    {
        foreach ($this->crew as $entry) {
            if ($entry['key'] === $this->activeCrewKey) {
                return $entry;
            }
        }

        return null;
    }

    protected function activeOperatorId(): ?int
    {
        return $this->activeOperator()['operator_id'] ?? null;
    }

    protected function activeOperatorName(): string
    {
        return $this->activeOperator()['name'] ?? 'Unknown';
    }

    /**
     * PIN lookup against ForgeDesk's own fabrication users — mirrors
     * ShopFloorController::pinLogin() exactly (same hash-check-every-active-
     * user approach), so operator identity here is the same identity used
     * everywhere else on the shop floor rather than a separate local table.
     */
    protected function findUserByPin(string $pin): ?FdUser
    {
        $key = 'cutflow-pin:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return null;
        }

        $user = $this->lookupPin($pin);
        $user ? RateLimiter::clear($key) : RateLimiter::hit($key, 60);

        return $user;
    }

    protected function lookupPin(string $pin): ?FdUser
    {
        return FdUser::where('active', true)
            ->whereNotNull('fab_pin')
            ->get()
            ->first(fn (FdUser $user) => Hash::check($pin, $user->fab_pin));
    }

    /**
     * Opens the login modal to add another person to the crew — doesn't
     * touch who's currently signed in, so this is also how a second person
     * joins mid-run without kicking the first one off.
     */
    public function openLogin(): void
    {
        $this->modal = 'login';
        $this->keypadValue = '';
        $this->loginError = '';
    }

    /**
     * Switch who the next action is credited to. Both people stay signed
     * in — this is the "trade off the Next Cut button" path.
     */
    public function setActiveOperator(string $key): void
    {
        if (collect($this->crew)->contains('key', $key)) {
            $this->activeCrewKey = $key;
            $this->persistCrew();
        }
    }

    /**
     * Removes one person from the crew (their shift/help is done). If
     * they were the active operator, hand off to whoever's left.
     */
    public function signOutOperator(string $key): void
    {
        $this->crew = array_values(array_filter($this->crew, fn ($e) => $e['key'] !== $key));

        if ($this->activeCrewKey === $key) {
            $this->activeCrewKey = $this->crew[0]['key'] ?? null;
        }

        if (empty($this->crew)) {
            $this->activeJobIds = [];
            $this->persistJobSelection();

            // Nobody is cutting here any more, so the next sign-in anywhere may clear this stick.
            if ($this->activeStickId && ! $this->heldElsewhere($this->activeStickId)) {
                Cache::forget($this->stickHoldKey($this->activeStickId));
            }
        }

        $this->persistCrew();
    }

    // --- modal open/close -------------------------------------------------

    public function openManual(): void
    {
        $this->modal = 'manual';
        $this->keypadValue = '';
    }

    /** Drop labels are manager/admin only: the active signed-in operator's ForgeDesk role decides. */
    protected function canDropLabel(): bool
    {
        $id = $this->activeOperatorId();

        return $id !== null
            && in_array(FdUser::where('active', true)->whereKey($id)->value('role'), ['manager', 'admin'], true);
    }

    public function openDropLabel(): void
    {
        if (! $this->canDropLabel()) {
            $this->lastError = 'Drop labels are limited to managers and admins - sign in as one first.';

            return;
        }

        $this->modal = 'droplabel';
        $this->dropPart = '';
        $this->dropFinish = null;
        $this->dropLength = '';
        $this->dropError = '';
    }

    /**
     * Finishes available for the typed part number: only products with a drop rack set up.
     * A baked-in suffix ("E14025-BL") is accepted and stripped.
     *
     * @return \Illuminate\Support\Collection<int, string> finish code => label
     */
    public function dropFinishOptions(): Collection
    {
        [$partNumber] = Part::profileKey(trim($this->dropPart), null);

        if (! $partNumber) {
            return collect();
        }

        return Product::whereRaw('LOWER(part_number) = ?', [strtolower($partNumber)])
            ->where('drop_rack_enabled', true)
            ->whereNotNull('finish')
            ->orderBy('finish')
            ->get()
            ->mapWithKeys(fn (Product $p) => [$p->finish => Product::$finishCodes[$p->finish] ?? $p->finish]);
    }

    public function updatedDropPart(): void
    {
        $options = $this->dropFinishOptions();

        if ($this->dropFinish && ! $options->has($this->dropFinish)) {
            $this->dropFinish = null;
        }
        if ($options->count() === 1) {
            $this->dropFinish = (string) $options->keys()->first();
        }
        $this->dropError = '';
    }

    public function printManualDropLabel(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->canDropLabel()) {
            $this->lastError = 'Drop labels are limited to managers and admins.';
            $this->modal = null;

            return;
        }

        if (! $this->authorizedTabletRequest($request)) {
            $this->lastError = $this->wrongDeviceMessage($request);
            $this->modal = null;

            return;
        }

        $options = $this->dropFinishOptions();
        $length = Dimension::parse($this->dropLength);

        if ($options->isEmpty()) {
            $this->dropError = 'No drop-rack part found with that part number.';

            return;
        }
        if (! $this->dropFinish || ! $options->has($this->dropFinish)) {
            $this->dropError = 'Select a color.';

            return;
        }
        if ($length <= 0) {
            $this->dropError = 'Enter the drop length.';

            return;
        }

        // Rack tags carry the floored length, so anything under one tag step can't be racked.
        if (DropPlanner::tagFor($length) <= 0) {
            $this->dropError = 'Drop is shorter than '.DropPlanner::TAG_STEP.'" - too short to rack.';

            return;
        }

        [$partNumber] = Part::profileKey(trim($this->dropPart), null);
        $partNumber = Product::whereRaw('LOWER(part_number) = ?', [strtolower($partNumber)])->value('part_number') ?? $partNumber;

        CutLogEntry::create([
            'uuid' => (string) Str::uuid(),
            'part_id' => null,
            'part_name' => $partNumber,
            'finish' => $this->dropFinish,
            'operator_id' => $this->activeOperatorId(),
            'operator_name' => $this->activeOperatorName(),
            'description' => 'Drop (manual label)',
            'dimension_inches' => $length,
            'type' => 'drop',
        ]);

        $result = $this->printDropTag($bridge, 'drop', $partNumber, $this->dropFinish, $length);

        if (! $result['ok']) {
            $this->dropError = $result['error'] ?? 'Drop label print failed';

            return;
        }

        $this->modal = null;
    }

    public function openStick(): void
    {
        if (! $this->signedIn() || ! $this->activeProfileName) {
            return;
        }

        $this->modal = 'stick';
        $this->keypadValue = '';
        $this->stickError = '';
    }

    public function dismissImportWarnings(): void
    {
        $this->importWarnings = [];
    }

    public function closeModal(): void
    {
        $this->modal = null;
        $this->keypadValue = '';
        $this->stickError = '';
    }

    // --- on-screen keypad (tablet, no physical keyboard) -------------------

    // Only these denominators are real fractions on a tape measure/rule —
    // anything else (1/17, 1/23, ...) is almost certainly a typo, so it's
    // rejected at the keystroke rather than let through and misread later.
    protected const ALLOWED_DENOMINATORS = ['2', '4', '8', '16', '32'];

    public function tapDigit(string $digit): void
    {
        if ($this->modal === 'login') {
            if (strlen($this->keypadValue) < 8) {
                $this->keypadValue .= $digit;
            }

            return;
        }

        $token = $this->currentToken();

        if (str_contains($token, '/')) {
            $denominator = substr($token, strpos($token, '/') + 1).$digit;

            if (! $this->isValidDenominatorPrefix($denominator)) {
                return;
            }
        }

        $this->keypadValue .= $digit;
    }

    public function tapDecimal(): void
    {
        $token = $this->currentToken();

        if (! str_contains($token, '.') && ! str_contains($token, '/')) {
            $this->keypadValue .= '.';
        }
    }

    public function tapSlash(): void
    {
        $token = $this->currentToken();

        if ($token === '' || str_contains($token, '/') || str_contains($token, '.')) {
            return;
        }

        $this->keypadValue .= '/';
    }

    protected function isValidDenominatorPrefix(string $partial): bool
    {
        foreach (self::ALLOWED_DENOMINATORS as $denominator) {
            if (str_starts_with($denominator, $partial)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lets a physical/laptop keyboard drive the modal the same way the
     * on-screen keypad does, for testing off the shop-floor tablet.
     * Enter, Escape, Backspace and Space are bound directly in the view
     * (so their existing action methods keep their normal DI); this just
     * covers digits and the punctuation keys.
     */
    public function handleKeydown(string $key): void
    {
        if (! $this->modal) {
            return;
        }

        if (ctype_digit($key) && strlen($key) === 1) {
            $this->tapDigit($key);

            return;
        }

        match ($key) {
            '.' => $this->tapDecimal(),
            '/' => $this->tapSlash(),
            default => null,
        };
    }

    protected function currentToken(): string
    {
        $tokens = preg_split('/\s+/', trim($this->keypadValue));

        return end($tokens) ?: '';
    }

    public function tapSpace(): void
    {
        if ($this->keypadValue !== '' && ! str_ends_with($this->keypadValue, ' ')) {
            $this->keypadValue .= ' ';
        }
    }

    public function tapFraction(string $fraction): void
    {
        $sep = ($this->keypadValue !== '' && ! str_ends_with($this->keypadValue, ' ')) ? ' ' : '';
        $this->keypadValue .= $sep.$fraction;
    }

    /**
     * Quick-length chips on the New Stick modal (standard stock lengths) —
     * unlike tapFraction() these replace the whole entry rather than append
     * to it, since a stick length is one number, not a whole+fraction pair
     * being built up token by token.
     */
    public function setKeypadValue(string $value): void
    {
        $this->keypadValue = $value;
    }

    public function backspace(): void
    {
        $this->keypadValue = substr($this->keypadValue, 0, -1);
    }

    public function clearDisplay(): void
    {
        $this->keypadValue = '';
    }

    // --- confirm: login pin, manual move, or new stick plan -----------------

    /**
     * /cut-station itself stays unauthenticated on purpose (kiosk route —
     * anyone on the network can view it and sign in with a crew PIN, per
     * signedIn()/findUserByPin()). This is a separate, narrower gate: only
     * the tablet running tiger-bridge (plus any address added in System
     * Settings) may move the saw or fire the printer. See
     * CutFlowSetting::sawAllowedIps().
     */
    protected function authorizedTabletRequest(Request $request): bool
    {
        $allowed = IpAllowlist::allows($request->ip(), CutFlowSetting::current()->sawAllowedIps());

        if (! $allowed) {
            Log::warning('[cutflow] rejected saw/printer command from disallowed IP', [
                'ip' => $request->ip(),
            ]);
        }

        return $allowed;
    }

    /** Names the address ForgeDesk saw, so a tablet refused by mistake can be sorted out on the spot. */
    protected function wrongDeviceMessage(Request $request): string
    {
        return "Only the saw's own tablet can do this. This device's address is {$request->ip()}.";
    }

    public function confirmModal(CutPlanner $planner, TigerBridgeClient $bridge, Request $request): void
    {
        $raw = trim($this->keypadValue);

        if ($raw === '') {
            return;
        }

        if ($this->modal === 'login') {
            $user = $this->findUserByPin($raw);

            if (! $user) {
                $this->loginError = 'PIN not recognized.';
                $this->keypadValue = '';

                return;
            }

            $firstLogin = empty($this->crew);
            $existing = collect($this->crew)->firstWhere('operator_id', $user->id);

            if ($existing) {
                $this->activeCrewKey = $existing['key'];
            } else {
                $entry = ['key' => (string) Str::uuid(), 'operator_id' => $user->id, 'name' => $user->name];
                $this->crew[] = $entry;
                $this->activeCrewKey = $entry['key'];
            }

            $this->persistCrew();
            $this->loginError = '';
            $this->modal = null;
            $this->keypadValue = '';

            // First person on this tablet: start clean and ask what they're working on.
            if ($firstLogin) {
                $this->endActiveSticks();
                $this->activeJobIds = [];
                $this->activeProfileName = null;
                $this->activeProfileFinish = null;
                $this->persistJobSelection();
                $this->openJobsModal();
            }

            return;
        }

        if ($this->modal === 'manual') {
            if (! $this->authorizedTabletRequest($request)) {
                $this->lastError = $this->wrongDeviceMessage($request);
                $this->modal = null;
                $this->keypadValue = '';

                return;
            }

            $inches = Dimension::parse($raw);

            if ($error = $this->rangeError($inches)) {
                $this->lastError = $error;

                return;
            }

            $result = $bridge->move($inches);
            $this->lastError = $result['ok'] ? '' : ($result['error'] ?? 'Move failed');
            $this->markBridgeActivity();

            // The saw never got there: nothing was cut, so nothing to log or label.
            if (! $result['ok']) {
                $this->modal = null;
                $this->keypadValue = '';

                return;
            }

            $entry = CutLogEntry::create([
                'uuid' => (string) Str::uuid(),
                'part_id' => null,
                'part_name' => 'Manual entry',
                'operator_id' => $this->activeOperatorId(),
                'operator_name' => $this->activeOperatorName(),
                'dimension_inches' => $inches,
                'saw_position_inches' => $result['data']['ampTarget'] ?? null,
                'stick_length_label' => null,
                'type' => 'manual',
            ]);


            $qrUrl = route('cutflow.cuts.show', $entry->uuid);

            $this->announceCutStarted([
                'size' => Dimension::toFraction($inches),
                'qrSvg' => $this->renderCutQrSvg($qrUrl),
            ]);

            // manual stickers carry only size + cut record data, no job/part fields
            $bridge->printLabel([
                'size' => Dimension::toFraction($inches),
                'operator' => $entry->operator_name,
                'timestamp' => $entry->cut_at_local?->format('n/j/y g:i A'),
                'uuid' => $entry->uuid,
                'qrUrl' => $qrUrl,
            ]);

            $this->modal = null;
            $this->keypadValue = '';

            return;
        }

        if ($this->modal === 'stick') {
            if (! $this->signedIn() || ! $this->activeProfileName) {
                return;
            }

            $session = $planner->buildStick($raw, $this->activeProfileName, $this->activeProfileFinish, $this->activeJobIds);

            if (! $session) {
                $shortest = $planner->unassignedPieces($this->activeProfileName, $this->activeProfileFinish, $this->activeJobIds)->last();
                $this->stickError = $shortest
                    ? 'Nothing left to cut fits that length. The shortest piece is '.Dimension::toFraction((float) $shortest->dimension_inches).'".'
                    : 'There are no pieces of this part left to cut.';
                $this->keypadValue = '';

                return;
            }

            $this->activeStickId = $session->id;
            $this->modal = null;
            $this->keypadValue = '';
            $this->stickError = '';
        }
    }

    // --- active stick actions ----------------------------------------------

    protected function guardTabletAction(Request $request): bool
    {
        if (! $this->signedIn()) {
            return false;
        }

        if (! $this->authorizedTabletRequest($request)) {
            $this->lastError = $this->wrongDeviceMessage($request);

            return false;
        }

        return true;
    }

    /**
     * Whether tiger-bridge's last confirmed position matches this item's
     * dimension — the saw-position half of the red/orange/yellow/green
     * state (see currentItemState()). Uses the bridge's own tolerance, so a
     * move it reports as good is never left waiting for another one.
     */
    protected function positionMatches(StickItem $item): bool
    {
        return $this->tigerPosition !== null
            && TigerBridgeClient::inPosition($this->tigerPosition, (float) $item->dimension_inches);
    }

    /**
     * red: not in position, label not printed — needs both.
     * orange: label already printed but saw isn't in position yet —
     *   shouldn't happen with the tablet driving move+print together for a
     *   fresh piece, but reachable if move and print are triggered out of
     *   order (or a move fails after a print succeeded), so it gets its own
     *   state rather than being silently folded into "red".
     * yellow: in position, not yet printed — e.g. the same dimension cut
     *   twice in a row, so the saw's already sitting where this piece needs
     *   it before its label exists.
     * green: both done — ready for the operator to actually make the cut.
     * range / manual: the length is outside the stop's travel limits, so the
     *   piece is cut by hand (or skipped) instead — see the cases below.
     */
    protected function currentItemState(StickItem $item): string
    {
        $positioned = $this->positionMatches($item);
        // With the printer off there is no label to wait for.
        $printed = $item->isLabelPrinted() || ! $this->printerEnabled();

        return match (true) {
            // Outside the stop's travel: it never moves, so position is moot.
            // range: needs a label (or a skip). manual: label printed, waiting
            // for the operator to confirm they cut it by hand.
            $this->isOutOfRange($item) && ! $printed => 'range',
            $this->isOutOfRange($item) => 'manual',
            ! $positioned && ! $printed => 'red',
            ! $positioned && $printed => 'orange',
            $positioned && ! $printed => 'yellow',
            default => 'green',
        };
    }

    protected function doMove(StickItem $item, TigerBridgeClient $bridge): bool
    {
        if ($error = $this->rangeError((float) $item->dimension_inches)) {
            $this->lastError = $error;

            return false;
        }

        $this->tigerStatus = 'positioning';
        $this->markBridgeActivity();

        $result = $bridge->move((float) $item->dimension_inches);

        if (! $result['ok']) {
            $this->tigerStatus = 'idle';
            $this->lastError = $result['error'] ?? 'Move failed';
            $this->refreshTigerBridgeStatus($bridge);

            return false;
        }

        // Prefer the position tiger-bridge actually confirmed over our own
        // guess — it's what GET /status will keep reporting on every
        // wire:poll refresh, so using anything else here just means the
        // badge flips back within 10s when the poll disagrees with us.
        $data = $result['data'] ?? [];
        $this->tigerPosition = isset($data['lastPosition']) ? (float) $data['lastPosition'] : (float) $item->dimension_inches;
        $this->tigerPositionAt = $data['lastPositionAt'] ?? now()->toIso8601String();
        $this->tigerConnected = true;
        $this->tigerStatus = 'idle';
        $this->lastError = '';

        return true;
    }

    /**
     * Prints straight off the planned StickItem/Part — no CutLogEntry yet,
     * since a label can now be printed before the cut is confirmed (yellow
     * state) or even before the saw is in position (red's combined action).
     * The QR carries a uuid reserved via reservePendingUuid(), which
     * finalizeCutAndAdvance() reuses as the eventual CutLogEntry's uuid, so
     * an early-printed sticker's QR resolves once the cut is confirmed.
     */
    protected function doPrint(StickItem $item, TigerBridgeClient $bridge): bool
    {
        $this->tigerStatus = 'printing';
        $this->markBridgeActivity();

        if ($item->isDrop()) {
            $session = $item->stickSession;
            $result = $this->printDropTag($bridge, 'drop', $session->part_name, $session->finish, (float) $item->dimension_inches);

            $this->tigerStatus = 'idle';

            if (! $result['ok']) {
                $this->lastError = $result['error'] ?? 'Print failed';

                return false;
            }

            $item->update(['label_printed_at' => now()]);
            $this->lastError = '';

            return true;
        }

        $part = $item->part;
        $uuid = $item->reservePendingUuid();
        $qrUrl = route('cutflow.cuts.show', $uuid);

        $this->announceCutStarted([
            'job' => $part->cutJob?->name,
            'part' => $part->profile_label,
            'partUse' => $part->description,
            'elevation' => $part->phase,
            'size' => Dimension::toFraction((float) $item->dimension_inches),
            'qrSvg' => $this->renderCutQrSvg($qrUrl),
        ]);

        $result = $bridge->printLabel([
            'job' => $part->cutJob?->labelJobName(),
            'workOrder' => $part->cutJob?->name,
            'part' => $part->finish ? "{$part->name} - {$part->finish}" : $part->name,
            'partUse' => $part->description,
            'elevation' => $part->phase,
            'size' => Dimension::toFraction((float) $item->dimension_inches),
            'uuid' => $uuid,
            'qrUrl' => $qrUrl,
        ]);

        $this->tigerStatus = 'idle';

        if (! $result['ok']) {
            $this->lastError = $result['error'] ?? 'Print failed';

            return false;
        }

        $item->update(['label_printed_at' => now()]);
        $this->lastError = '';

        return true;
    }

    protected function moveAndPrintItem(StickItem $item, TigerBridgeClient $bridge): void
    {
        // Out of the stop's range: leave it for the operator to cut by hand or skip.
        if ($this->isOutOfRange($item)) {
            return;
        }

        if ($this->doMove($item, $bridge)) {
            $this->doPrint($item, $bridge);
        }
    }

    /** Red state's combined action. */
    public function moveAndPrintCurrent(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->guardTabletAction($request) || $this->tigerStatus !== 'idle') {
            return;
        }

        if ($item = $this->currentItem()) {
            $this->moveAndPrintItem($item, $bridge);
        }
    }

    /** Orange state's action — label's already printed, just needs the move. */
    public function moveCurrentToPosition(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->guardTabletAction($request) || $this->tigerStatus !== 'idle') {
            return;
        }

        if ($item = $this->currentItem()) {
            $this->doMove($item, $bridge);
        }
    }

    /** Yellow state's action — saw's already in position, just needs the label. */
    public function printCurrentLabel(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->guardTabletAction($request) || $this->tigerStatus !== 'idle') {
            return;
        }

        if ($item = $this->currentItem()) {
            $this->doPrint($item, $bridge);
        }
    }

    /**
     * Green state's button when the cut sensor is off — the operator is
     * telling us the cut actually happened. When the sensor is on, this
     * state is status-only instead (see the view) and checkSensor() fires
     * finalizeCutAndAdvance() on its own once the sensor confirms.
     */
    public function confirmCutAndAdvance(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->guardTabletAction($request) || $this->tigerStatus !== 'idle') {
            return;
        }

        $item = $this->currentItem();

        $state = $item ? $this->currentItemState($item) : null;

        // A hand cut never trips the saw's cut sensor, so it's always confirmed by button.
        if ($state === 'manual') {
            $this->finalizeCutAndAdvance($bridge);

            return;
        }

        if ($state !== 'green' || CutFlowSetting::current()->cut_sensor_active) {
            return;
        }

        $this->finalizeCutAndAdvance($bridge);
    }

    /**
     * Skips a piece the stop can't reach. Its StickItem is dropped, which puts
     * the part straight back in the cut list (see stopStick()) for another
     * stick or a manual cut. The material it would have used stays on this
     * stick, so the planned offcut is no longer accurate — the drop plan is
     * cleared rather than tagging a wrong length.
     */
    public function skipCurrent(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->guardTabletAction($request) || $this->tigerStatus !== 'idle') {
            return;
        }

        $item = $this->currentItem();

        if (! $item || ! $this->isOutOfRange($item)) {
            return;
        }

        $stickSession = $item->stickSession;

        $item->delete();

        if ($stickSession->drop_plan) {
            $stickSession->items()->where('kind', 'drop')->where('status', 'pending')->delete();
            $stickSession->update(['drop_plan' => null]);
        }

        $this->lastError = '';

        $this->advanceStick($stickSession->fresh(), $bridge);
    }

    /**
     * Records the cut (CutLogEntry, qty decrement, item marked done) and
     * advances: if the stick has more pending pieces, immediately fires
     * move+print for the next one rather than waiting on another manual
     * action; if the stick is now complete and this profile still has
     * unassigned pieces, prompts for the next stick's length automatically
     * instead of leaving the operator to notice and click "Start Next
     * Stick" themselves. Shared by confirmCutAndAdvance() (button, no
     * sensor) and checkSensor() (sensor confirms the physical cut) — the
     * bookkeeping is identical either way, only what triggers it differs.
     */
    protected function finalizeCutAndAdvance(TigerBridgeClient $bridge): void
    {
        $item = $this->currentItem();

        if (! $item) {
            return;
        }

        // Decided before the status flips; true when the stop couldn't reach it and the operator cut by hand.
        $manual = $this->isOutOfRange($item);

        $item->update(['status' => 'done']);

        $stickSession = $item->stickSession;

        if ($item->isDrop()) {
            // Shows in history, but touches neither the cut list nor stock consumption.
            CutLogEntry::create([
                'uuid' => (string) Str::uuid(),
                'part_id' => null,
                'part_name' => $stickSession->part_name,
                'finish' => $stickSession->finish,
                'operator_id' => $this->activeOperatorId(),
                'operator_name' => $this->activeOperatorName(),
                'description' => 'Drop cut',
                'dimension_inches' => $item->dimension_inches,
                'saw_position_inches' => $this->confirmedSawPosition($item, $manual),
                'stick_length_label' => $stickSession->length_label,
                'stick_session_id' => $item->stick_session_id,
                'type' => 'drop',
                'is_manual_cut' => $manual,
            ]);
            $this->tigerStatus = 'idle';
        } else {
            $this->recordPieceCut($item, $stickSession, $manual);
        }

        $this->advanceStick($stickSession, $bridge);
    }

    /**
     * Whatever follows a piece leaving the stick's queue (cut or skipped): drive
     * the next piece, or wrap the stick up and prompt for the next one.
     */
    protected function advanceStick(StickSession $stickSession, TigerBridgeClient $bridge): void
    {
        if ($stickSession->items()->where('status', 'pending')->exists()) {
            // Same stick, more pieces — drive the next one automatically.
            if ($next = $this->currentItem()) {
                $this->moveAndPrintItem($next, $bridge);
            }

            return;
        }

        $stickSession->update(['status' => 'complete']);
        $this->activeStickId = null;

        $this->printDropLabels($stickSession, $bridge);

        // The stick's own profile, not the one open in the cut list: the operator may be looking at another part.
        $pool = app(CutPlanner::class)->unassignedPieces($stickSession->part_name, $stickSession->finish, $this->activeJobIds);

        if ($pool->isNotEmpty()) {
            $this->activeProfileName = $stickSession->part_name;
            $this->activeProfileFinish = $stickSession->finish;
            $this->modal = 'stick';
            $this->keypadValue = '';
            $this->stickError = '';

            return;
        }

        // Nothing left to cut in this profile: don't ask for another stick of it. Clear the profile; the
        // main panel then offers the remaining profiles (with photos) to pick from.
        $this->completedProfileLabel = $stickSession->finish
            ? "{$stickSession->part_name} · {$stickSession->finish}"
            : $stickSession->part_name;
        $this->activeProfileName = null;
        $this->activeProfileFinish = null;
        $this->profileComplete = true;
    }

    /** Picks the next profile from the profile tiles shown on the main panel. */
    public function pickProfile(string $name, ?string $finish): void
    {
        if (! $this->signedIn() || $this->activeStickId) {
            return;
        }

        $this->activeProfileName = $name;
        $this->activeProfileFinish = $finish ?: null;
        $this->profileComplete = false;
        $this->completedProfileLabel = null;
    }

    /** Opens the recut picker: every already-cut piece on the selected lists, however far down or hidden. */
    public function openRecut(): void
    {
        if (! $this->signedIn() || empty($this->activeJobIds)) {
            return;
        }

        $this->modal = 'recut';
        $this->keypadValue = '';
    }

    /**
     * The target the amp itself echoed for the move that positioned this piece, or null when it can't be
     * vouched for (hand cut, or no confirmed position yet). It's where the saw actually sat, so it may legitimately
     * differ from the piece when the operator confirms without positioning. Stored beside
     * dimension_inches so a gap between what was asked and where the saw was is queryable later.
     */
    protected function confirmedSawPosition(StickItem $item, bool $manual): ?float
    {
        if ($manual || $this->tigerPosition === null) {
            return null;
        }

        $position = round($this->tigerPosition, 3);

        if (! TigerBridgeClient::inPosition($position, (float) $item->dimension_inches)) {
            \Illuminate\Support\Facades\Log::warning('[cutflow] saw position differs from cut dimension', [
                'stick_item_id' => $item->id,
                'dimension_inches' => (float) $item->dimension_inches,
                'saw_position_inches' => $position,
            ]);
        }

        return $position;
    }

    protected function recordPieceCut(StickItem $item, StickSession $stickSession, bool $manual = false): void
    {
        $item->part()->decrement('qty_remaining');

        $part = $item->part()->first();
        \App\Services\CutFlow\CutStepSync::afterPartCut($part, $this->activeOperatorId());

        $entry = CutLogEntry::create([
            'uuid' => $item->pending_uuid ?? (string) Str::uuid(),
            'part_id' => $item->part_id,
            'part_name' => $part->name,
            'finish' => $part->finish,
            'operator_id' => $this->activeOperatorId(),
            'operator_name' => $this->activeOperatorName(),
            'cut_job_id' => $part->cut_job_id,
            'job_name' => $part->cutJob?->name,
            'work_order' => $part->work_order,
            'phase' => $part->phase,
            'description' => $part->description,
            'dimension_inches' => $item->dimension_inches,
            'saw_position_inches' => $this->confirmedSawPosition($item, $manual),
            'stick_length_label' => $stickSession->length_label,
            'stick_session_id' => $item->stick_session_id,
            'type' => 'planned',
            'is_manual_cut' => $manual,
        ]);

        $this->recordCutConsumed($entry);

        $this->tigerStatus = 'idle';
    }

    /**
     * Every real cut draws stock down by its share of a stock length — never a share of the stick on the
     * saw, so a drop and a full stick consume alike (CutConsumptionService). Never allowed to interrupt
     * cutting: a failure is logged and the cut stays in the log for reconciliation.
     */
    protected function recordCutConsumed(CutLogEntry $entry): void
    {
        try {
            app(\App\Services\CutFlow\CutConsumptionService::class)->recordCut($entry);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Cut station: failed to record stock consumption', [
                'cut_log_entry_id' => $entry->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Refreshes the TigerStop connection badge + last-known position shown
     * in the topbar. Polled continuously (low frequency — this is a
     * convenience display, not something a cut waits on) plus called
     * directly after every move for an instant update rather than waiting
     * on the next poll tick.
     */
    public function refreshTigerBridgeStatus(TigerBridgeClient $bridge): void
    {
        $status = $bridge->status();
        $data = $status['data'] ?? [];

        $this->tigerConnected = $status['ok'] && ($data['serialConnected'] ?? false);
        $this->tigerPosition = isset($data['lastPosition']) ? (float) $data['lastPosition'] : null;
        $this->tigerPositionAt = $data['lastPositionAt'] ?? null;

        if ($status['ok']) {
            $this->tigerBridgeVersion = $data['version'] ?? null;
            $this->tigerBridgeOutdated = TigerBridgeClient::isOutdated($this->tigerBridgeVersion);

            if (isset($data['limitMin'], $data['limitMax'])) {
                $this->tigerLimitMin = (float) $data['limitMin'];
                $this->tigerLimitMax = (float) $data['limitMax'];
            }
        }
    }

    /**
     * The status badge's poll. Redrawing the whole page is the expensive part, so it's skipped when nothing the
     * badge or the cut buttons depend on changed. A full redraw still happens every 30s, to pick up imports and
     * pieces cut elsewhere.
     */
    public function pollTigerBridge(TigerBridgeClient $bridge): void
    {
        $state = fn () => [$this->tigerConnected, $this->tigerPosition, $this->tigerLimitMin, $this->tigerLimitMax, $this->tigerBridgeVersion];
        $before = $state();

        $this->refreshTigerBridgeStatus($bridge);

        if ($state() === $before && now()->timestamp - $this->renderedAt < 30) {
            $this->skipRender();
        }
    }

    /** Why the stop can't reach $inches, or null when it can (or the limits aren't known). */
    protected function rangeError(float $inches): ?string
    {
        return TigerBridgeClient::rangeError($inches, $this->tigerLimitMin, $this->tigerLimitMax);
    }

    protected function isOutOfRange(StickItem $item): bool
    {
        return $this->rangeError((float) $item->dimension_inches) !== null;
    }

    protected function markBridgeActivity(): void
    {
        $this->lastBridgeActivityAt = now()->timestamp;
    }

    /**
     * True once the current item is green (in position, label printed) and
     * the shop has the physical cut sensor enabled — the state where
     * there's nothing left for the operator to click, just a wait for the
     * sensor to confirm the cut (see checkSensor(), polled by the view).
     */
    protected function awaitingSensor(): bool
    {
        if (! CutFlowSetting::current()->cut_sensor_active) {
            return false;
        }

        $item = $this->currentItem();

        return $item && $this->currentItemState($item) === 'green';
    }

    /**
     * Poll interval (ms) for the TigerStop status badge's wire:poll (see
     * dashboard.blade.php) — 3s while an operator is signed in, a move/cut
     * is actually in flight, or within 30s of the last manual action;
     * 20s otherwise. tiger-bridge only ever has one tablet talking to it,
     * so this is just trimming idle-hours polling chatter, not a
     * correctness concern — a push/websocket layer would be solving a
     * problem this app doesn't have.
     */
    protected function bridgePollIntervalMs(): int
    {
        $active = $this->signedIn()
            || in_array($this->tigerStatus, ['positioning', 'printing'], true)
            || $this->awaitingSensor()
            || ($this->lastBridgeActivityAt && (now()->timestamp - $this->lastBridgeActivityAt) <= 30);

        return $active ? 3000 : 20000;
    }

    /**
     * Polled from the view (wire:poll) only while awaiting the physical cut
     * sensor (green state + cut_sensor_active — see awaitingSensor() /
     * the view's $awaitingSensor), so this stays a no-op the rest of the
     * time.
     */
    public function checkSensor(TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->awaitingSensor()) {
            return;
        }

        if (! $this->authorizedTabletRequest($request)) {
            return;
        }

        $status = $bridge->sensorStatus();

        if (($status['data']['status'] ?? null) === 'complete') {
            $this->finalizeCutAndAdvance($bridge);
        }
    }

    /**
     * A fresh sign-in never inherits a stick: whatever was left active (a previous operator walked away, or
     * the page was loaded before anyone signed in) is ended the way stopStick() does it — its pending pieces
     * go back to the pool, cuts already made stay in the log. A stick being cut on another device is left alone.
     */
    protected function endActiveSticks(): void
    {
        $this->availableSticks()->each(function (StickSession $session) {
            $session->items()->where('status', 'pending')->delete();
            $session->update(['status' => 'complete', 'cancelled_at' => now()]);
        });

        $this->activeStickId = null;
        $this->activeProfileName = null;
        $this->activeProfileFinish = null;
        $this->profileComplete = false;
        $this->completedProfileLabel = null;
        $this->tigerStatus = 'idle';
    }

    /**
     * Abandons the active stick mid-run. Pieces already cut keep their
     * CutLogEntry history; whatever's still pending on the stick is just
     * dropped, which is all it takes to put those parts back in the cut
     * list — unassignedPieces() only excludes parts with a *pending*
     * StickItem, so once there isn't one they're unassigned again.
     * Blocked while the stop is mid-motion (see the view's disabled state
     * on this button) since there's no bridge call to abort a move in
     * flight.
     */
    public function stopStick(): void
    {
        if (! $this->signedIn() || ! $this->activeStickId || in_array($this->tigerStatus, ['positioning', 'printing'], true) || $this->awaitingSensor()) {
            return;
        }

        $session = StickSession::find($this->activeStickId);

        $session?->items()->where('status', 'pending')->delete();
        $session?->update(['status' => 'complete', 'cancelled_at' => now()]);
        $this->activeStickId = null;
        $this->tigerStatus = 'idle';
    }

    /**
     * Tags the offcut(s) a finished stick leaves behind: a rack tag carrying the floored drop length
     * for each piece worth keeping, or a scrap tag for one that's too short. A failed print is
     * surfaced but never blocks the next stick.
     */
    /** Previews (toast) and prints one drop-rack or scrap tag. */
    protected function printDropTag(TigerBridgeClient $bridge, string $kind, ?string $name, ?string $finish, float $length): array
    {
        $labels = app(DropLabel::class);

        $this->announceCutStarted($labels->preview($kind, $name, $finish, $length));

        return $bridge->printLabel($labels->payload($kind, $name, $finish, $length));
    }

    protected function printDropLabels(StickSession $session, TigerBridgeClient $bridge): void
    {
        foreach ($session->drop_plan ?? [] as $segment) {
            // Split-off pieces were already tagged when the saw cut them.
            if ($segment['cut_at'] !== null) {
                continue;
            }

            // The uncut leftover isn't a saw cut, but the tag that went out is still recorded.
            CutLogEntry::create([
                'uuid' => (string) Str::uuid(),
                'part_id' => null,
                'part_name' => $session->part_name,
                'finish' => $session->finish,
                'operator_id' => $this->activeOperatorId(),
                'operator_name' => $this->activeOperatorName(),
                'description' => $segment['type'] === 'rack' ? 'Drop (not cut)' : 'Scrap - too short',
                'dimension_inches' => $segment['length'],
                'stick_length_label' => $session->length_label,
                'stick_session_id' => $session->id,
                'type' => 'drop',
            ]);

            $result = $this->printDropTag(
                $bridge,
                $segment['type'] === 'rack' ? 'drop' : 'scrap',
                $session->part_name,
                $session->finish,
                (float) $segment['length'],
            );

            if (! $result['ok']) {
                $this->lastError = $result['error'] ?? 'Drop label print failed';
            }
        }
    }

    protected function printLabelForEntry(TigerBridgeClient $bridge, CutLogEntry $entry): void
    {
        $result = $bridge->printLabel([
            'job' => $entry->cutJob?->labelJobName() ?? $entry->job_name,
            'workOrder' => $entry->cutJob?->name ?? $entry->job_name,
            'part' => $entry->finish ? "{$entry->part_name} - {$entry->finish}" : $entry->part_name,
            'partUse' => $entry->description,
            'elevation' => $entry->phase,
            'size' => Dimension::toFraction((float) $entry->dimension_inches),
            'uuid' => $entry->uuid,
            'qrUrl' => route('cutflow.cuts.show', $entry->uuid),
        ]);

        if (! $result['ok']) {
            $this->lastError = $result['error'] ?? 'Print failed';
        }
    }

    /**
     * Fires a browser event carrying a preview of the label that will
     * print for this cut (see the "cut-started" listener in
     * dashboard.blade.php, which renders it as a bottom-right toast).
     * Settings-gated since some shops find a popup on every cut distracting.
     *
     * For planned cuts this fires from doPrint() (the item's reserved
     * pending_uuid gives it a real qrUrl before the CutLogEntry exists),
     * not from finalizeCutAndAdvance() — the toast previews the label at
     * print time, whenever that happens to fall relative to the move.
     */
    protected function printerEnabled(): bool
    {
        return CutFlowSetting::current()->printerEnabled();
    }

    protected function announceCutStarted(array $label): void
    {
        // The toast previews a label; no label, no toast.
        if (! $this->printerEnabled()) {
            return;
        }

        if (! CutFlowSetting::current()->show_cut_toast) {
            return;
        }

        $this->dispatch('cut-started', label: $label);
    }

    /**
     * Renders the same QR a cut's printed label carries — a real scannable
     * code, not the CSS placeholder the toast used before this pointed at
     * a live qrUrl. SVG keeps it dependency-free (no GD) and cheap enough
     * to inline straight into the Livewire payload.
     */
    protected function renderCutQrSvg(string $url): string
    {
        $svg = (new Builder(writer: new SvgWriter))
            ->build(
                data: $url,
                errorCorrectionLevel: ErrorCorrectionLevel::Low,
                size: 56,
                margin: 0,
            )
            ->getString();

        // strip the XML prolog — harmless if left in (browsers treat it as
        // a bogus comment when set via innerHTML) but pointless to ship.
        return preg_replace('/^<\?xml.*?\?>\s*/', '', $svg);
    }

    // --- recut / reprint -----------------------------------------------

    /**
     * The piece came out bad (or was lost) after already being marked cut:
     * it goes back on the cut list, and onto the stick being cut when it is
     * the same profile and still fits (CutPlanner::addToStick()).
     */
    public function recutEntry(int $cutLogEntryId, CutPlanner $planner): void
    {
        if (! $this->signedIn()) {
            return;
        }

        $entry = CutLogEntry::findOrFail($cutLogEntryId);

        if (! $entry->part_id) {
            return; // manual entries have nothing to re-queue
        }

        $part = $entry->part;

        // Never more pieces to cut than the list calls for.
        if (! $part || ! Part::whereKey($part->id)->whereColumn('qty_remaining', '<', 'qty_original')->increment('qty_remaining')) {
            $this->lastError = 'Every piece of this part is already waiting to be cut.';

            return;
        }

        $stick = $this->activeStickId ? StickSession::where('status', 'active')->find($this->activeStickId) : null;
        $this->lastError = $stick && ! $planner->addToStick($stick, $part)
            ? "{$part->profile_label} is back on the cut list. It can't be cut from the stick on the saw."
            : '';

        CutLogEntry::create([
            'uuid' => (string) Str::uuid(),
            'part_id' => $entry->part_id,
            'part_name' => $entry->part_name,
            'finish' => $entry->finish,
            'operator_id' => $this->activeOperatorId(),
            'operator_name' => $this->activeOperatorName(),
            'cut_job_id' => $entry->cut_job_id,
            'job_name' => $entry->job_name,
            'work_order' => $entry->work_order,
            'phase' => $entry->phase,
            'description' => $entry->description,
            'dimension_inches' => $entry->dimension_inches,
            'stick_length_label' => $entry->stick_length_label,
            'type' => $entry->type,
            'is_recut' => true,
        ]);
    }

    /**
     * Flags one already-cut piece of a cut list part for recut, straight from the cut list (the
     * counterpart of recutEntry(), which starts from a cut-log row). The piece goes back into the
     * unassigned pool, so the next stick built for this profile picks it up; it works the same on a
     * completed list. Logged as a recut for the reports.
     */
    public function recutPart(int $partId): void
    {
        if (! $this->signedIn()) {
            return;
        }

        $part = Part::with('cutJob')->find($partId);

        if (! $part || ! in_array($part->cut_job_id, $this->activeJobIds, true) || $part->qty_remaining >= $part->qty_original) {
            return; // not on a selected list, or no piece of it has been cut yet
        }

        $part->increment('qty_remaining');

        // With no stick loaded, point the working profile at the recut piece so the next stick entry picks it up.
        if (! $this->activeStickId) {
            $this->activeProfileName = $part->name;
            $this->activeProfileFinish = $part->finish;
        }

        CutLogEntry::create([
            'uuid' => (string) Str::uuid(),
            'part_id' => $part->id,
            'part_name' => $part->name,
            'finish' => $part->finish,
            'operator_id' => $this->activeOperatorId(),
            'operator_name' => $this->activeOperatorName(),
            'cut_job_id' => $part->cut_job_id,
            'job_name' => $part->cutJob?->name,
            'work_order' => $part->work_order,
            'phase' => $part->phase,
            'description' => $part->description,
            'dimension_inches' => $part->dimension_inches,
            'type' => 'planned',
            'is_recut' => true,
        ]);
    }

    /**
     * Reprints a past cut's label unchanged and logs a linked entry (same
     * uuid family via the original entry's data) with is_reprint set, so
     * there's a record a second label went out for this cut.
     */
    public function reprintEntry(int $cutLogEntryId, TigerBridgeClient $bridge, Request $request): void
    {
        if (! $this->authorizedTabletRequest($request)) {
            $this->lastError = $this->wrongDeviceMessage($request);

            return;
        }

        if (! $this->printerEnabled()) {
            $this->lastError = 'The label printer is turned off in Settings.';

            return;
        }

        $entry = CutLogEntry::findOrFail($cutLogEntryId);

        $reprint = CutLogEntry::create([
            'uuid' => (string) Str::uuid(),
            'part_id' => $entry->part_id,
            'part_name' => $entry->part_name,
            'finish' => $entry->finish,
            'operator_id' => $this->activeOperatorId(),
            'operator_name' => $this->activeOperatorName(),
            'cut_job_id' => $entry->cut_job_id,
            'job_name' => $entry->job_name,
            'work_order' => $entry->work_order,
            'phase' => $entry->phase,
            'description' => $entry->description,
            'dimension_inches' => $entry->dimension_inches,
            'stick_length_label' => $entry->stick_length_label,
            'type' => $entry->type,
            'is_reprint' => true,
        ]);

        if ($entry->type === 'drop') {
            $bridge->printLabel(app(DropLabel::class)->payload(
                str_starts_with((string) $entry->description, 'Scrap') ? 'scrap' : 'drop',
                $entry->part_name, $entry->finish, (float) $entry->dimension_inches
            ));
        } elseif ($entry->part_id) {
            $this->printLabelForEntry($bridge, $reprint);
        } else {
            $bridge->printLabel([
                'size' => Dimension::toFraction((float) $reprint->dimension_inches),
                'operator' => $reprint->operator_name,
                'timestamp' => $reprint->cut_at_local?->format('n/j/y g:i A'),
                'uuid' => $reprint->uuid,
                'qrUrl' => route('cutflow.cuts.show', $reprint->uuid),
            ]);
        }
    }

    protected function currentItem(): ?StickItem
    {
        if (! $this->activeStickId) {
            return null;
        }

        return StickItem::where('stick_session_id', $this->activeStickId)
            ->where('status', 'pending')
            ->orderBy('sequence')
            ->with('part')
            ->first();
    }

    public function render(CutPlanner $planner)
    {
        $this->renderedAt = now()->timestamp;
        $signedIn = $this->signedIn();

        $parts = ($signedIn && $this->activeProfileName)
            ? Part::where('name', $this->activeProfileName)
                ->where('finish', $this->activeProfileFinish)
                ->whereIn('cut_job_id', $this->activeJobIds)
                ->orderByDesc('dimension_inches')
                ->get()
            : collect();

        $completedCount = $parts->where('status_label', 'Done')->count();
        $viewingCompleted = $signedIn && $this->viewingCompleted();

        // Finished pieces are the whole point of a completed list, so they are never hidden there.
        if (! $this->showCompleted && ! $viewingCompleted) {
            $parts = $parts->reject(fn ($part) => $part->status_label === 'Done')->values();
        }

        $projection = ($signedIn && $this->activeProfileName)
            ? $planner->projectRemainingStandardSticks($this->activeProfileName, $this->activeProfileFinish, $this->activeJobIds)
            : null;

        $currentItem = $signedIn ? $this->currentItem() : null;

        $recutGroups = collect();
        if ($signedIn && $this->modal === 'recut') {
            $recutGroups = Part::whereIn('cut_job_id', $this->activeJobIds)
                ->whereColumn('qty_remaining', '<', 'qty_original')
                ->orderBy('name')->orderBy('finish')->orderByDesc('dimension_inches')
                ->get()
                ->groupBy(fn ($p) => $p->name.'|'.$p->finish)
                ->sortBy(fn ($g, $k) => ($g->first()->name === $this->activeProfileName && $g->first()->finish === $this->activeProfileFinish) ? 0 : 1);
        }

        return view('cutflow.livewire.dashboard', [
            'signedIn' => $signedIn,
            'tigerPollIntervalMs' => $this->bridgePollIntervalMs(),
            'progress' => ($signedIn && $this->modal === 'progress') ? CutListProgress::forJobs($this->activeJobIds) : null,
            'jobs' => ($this->modal === 'jobs' && $this->pickStep === 'orders') ? $this->filteredJobs() : collect(),
            'jobGroups' => ($this->modal === 'jobs' && $this->pickStep === 'jobs') ? $this->jobGroups() : collect(),
            'selectedJobs' => $signedIn ? CutJob::withDisplayLabels(CutJob::whereIn('id', $this->activeJobIds)->get()) : collect(),
            'totalJobCount' => CutJob::count(),
            // "Showing completed" also keeps profiles with nothing left to cut in the panel (listed after the open ones).
            'profiles' => $signedIn
                ? $planner->activeProfiles($this->activeJobIds, $viewingCompleted || $this->showCompleted)
                    ->sortBy(fn ($p) => $p->qty_remaining_total > 0 ? 0 : 1)->values()
                : collect(),
            'viewingCompleted' => $viewingCompleted,
            'parts' => $parts,
            'completedCount' => $completedCount,
            'projection' => $projection,
            'stick' => ($signedIn && $this->activeStickId) ? StickSession::with('items.part')->find($this->activeStickId) : null,
            'profilePhotoUrl' => ($signedIn && $this->activeProfileName && ! $this->activeStickId)
                ? Part::photoProductFor($this->activeProfileName, $this->activeProfileFinish)?->photo_url
                : null,
            'recutGroups' => $recutGroups,
            'canDropLabel' => $this->canDropLabel(),
            'dropFinishOptions' => $this->modal === 'droplabel' ? $this->dropFinishOptions() : collect(),
            'nextProfiles' => ($signedIn && ! $this->activeStickId && ! $this->activeProfileName)
                ? $planner->activeProfiles($this->activeJobIds)->each(fn ($p) => $p->photo_url = Part::photoProductFor($p->name, $p->finish)?->photo_url)
                : collect(),
            'currentItem' => $currentItem,
            'currentItemState' => $currentItem ? $this->currentItemState($currentItem) : null,
            'printerEnabled' => $this->printerEnabled(),
            'awaitingSensor' => $this->awaitingSensor(),
            'log' => CutLogEntry::latest()->limit(6)->get(),
        ]);
    }
}
