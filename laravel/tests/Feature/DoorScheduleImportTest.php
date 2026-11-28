<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibSetItem;
use App\Models\DoorFrameConfiguration;
use App\Models\DoorFrameConfigurationDoor;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Configurator\DoorScheduleImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DoorScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    private BusinessJob $job;

    private const SCHEDULE = "\xEF\xBB\xBF\"Heading ID\",\"HwSet\",\"Door Number\",\"Hand\",\"Degree Active\",\"Degree Inactive\"\n"
        ."\"04\",\"04\",\"101\",\"LHR\",\"90\",\n"
        ."\"11-REV\",\"19-REV\",\"102\",\"RHRA\",\"95\",\"90\"\n"
        ."\"04\",\"04\",\"103\",,,\n";

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->job = BusinessJob::create(['job_number' => '4250402', 'job_name' => 'MSU PESB']);
    }

    private function send(string $csv = self::SCHEDULE, bool $commit = false, string $name = 'schedule.csv')
    {
        return $this->post('/api/v1/door-frame-configurations/import-schedule', [
            'business_job_id' => $this->job->id, 'job_scope' => 'door_and_frame', 'commit' => $commit ? 1 : 0,
            'file' => UploadedFile::fake()->createWithContent($name, $csv),
        ], ['Accept' => 'application/json']);
    }

    private function config(string $tag): DoorFrameConfiguration
    {
        return DoorFrameConfigurationDoor::where('door_tag', $tag)->sole()->configuration;
    }

    public function test_preview_saves_nothing(): void
    {
        $this->send()->assertOk()->assertJsonPath('summary.doors_to_create', 3)->assertJsonPath('summary.sets_to_create', 2);

        $this->assertDatabaseCount('door_frame_configurations', 0);
        $this->assertDatabaseCount('configurator_hwlib_sets', 0);
    }

    public function test_creates_sets_named_by_heading_and_a_following_draft_per_door(): void
    {
        $this->send(commit: true)->assertCreated();

        $sets = ConfiguratorHwlibSet::orderBy('name')->get();
        $this->assertSame(['04', '11-REV'], $sets->pluck('name')->all());
        $this->assertSame([false, true], $sets->pluck('is_pair')->all());
        $this->assertSame('Door schedule HwSet 19-REV', $sets[1]->notes);

        $config = $this->config('102');
        $this->assertSame(['draft', 'door_and_frame', 1], [$config->status, $config->job_scope, $config->quantity]);
        $this->assertSame([$sets[1]->id], $config->appliedHardwareSets()->pluck('configurator_hwlib_sets.id')->all());
        // No opening is invented; the schedule's hand and degrees wait for the Opening tab.
        $this->assertNull($config->openingSpecs);
        $detail = $this->getJson("/api/v1/door-frame-configurations/{$config->id}")->assertOk()->json('configuration.schedule');
        $this->assertEquals(['opening_type' => 'pair', 'hand_single' => null, 'hand_pair' => 'rhr_active', 'opening_angle' => 95, 'opening_angle_inactive' => 90,
            'door_opening_width' => null, 'door_opening_height' => null], $detail['defaults']);

        $blank = $this->config('103')->scheduleEntry;
        $this->assertNull($blank->openingDefaults()['opening_type']);
        $this->assertNull($blank->openingDefaults()['opening_angle']);
    }

    public function test_door_opening_sizes_are_read_and_wait_for_the_opening_tab(): void
    {
        $csv = "Heading ID,Door Number,Width,Height,Hand\n"
            ."A,101,\"3'1-11/16\"\"\",\"8'0\"\"\",LHR\n"
            ."A,102,wide,\"2'0\"\"\",LHR\n";

        $doors = collect($this->send($csv, commit: true)->assertCreated()->json('doors'))->keyBy('door');

        $this->assertEquals([37.6875, 96], [$doors['101']['width'], $doors['101']['height']]);
        $this->assertNull($doors['102']['width']);
        $this->assertStringContainsString('can\'t be read', implode(' ', $doors['102']['notes']));
        $this->assertStringContainsString('under the usual 70', implode(' ', $doors['102']['notes']));

        $schedule = $this->getJson("/api/v1/door-frame-configurations/{$this->config('101')->id}")->json('configuration.schedule');
        $this->assertEquals([37.6875, 96], [$schedule['defaults']['door_opening_width'], $schedule['defaults']['door_opening_height']]);
        $this->assertNull($this->config('101')->openingSpecs);
    }

    public function test_sizes_are_never_guessed(): void
    {
        foreach (["6'0\"" => 72, "3'3\"" => 39, "3'1-11/16\"" => 37.6875, "3' 2 1/2\"" => 38.5, "8'" => 96, '36' => 36, '36.5"' => 36.5, '37 11/16' => 37.6875,
            "3\u{2019}0\u{201D}" => 36, "3'-4\"" => 40, '11/16"' => 0.6875, "3''" => 3] as $text => $inches) {
            $this->assertEquals($inches, DoorScheduleImport::inches((string) $text), (string) $text);
        }
        foreach (['', 'wide', '0', "3'14\"", '1/0', '5/4', "3' 0\" x", '-36', '3 0', '36mm', '1000'] as $text) {
            $this->assertNull(DoorScheduleImport::inches($text), $text);
        }
    }

    public function test_the_sample_schedule_reads_completely(): void
    {
        $path = base_path('tests/fixtures/door-schedule.csv');
        $plan = $this->send(file_get_contents($path))->assertOk()->json();

        $this->assertSame([], array_values(array_filter($plan['doors'], fn ($d) => $d['width'] === null || $d['height'] === null)));
    }

    public function test_hardware_added_to_a_set_later_reaches_its_doors(): void
    {
        $this->send(commit: true)->assertCreated();
        $category = ConfiguratorHwlibCategory::create(['name' => 'Locks']);
        $item = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Lock']);
        $set = ConfiguratorHwlibSet::where('name', '04')->sole();

        $this->putJson("/api/v1/config/hwlib-sets/{$set->id}/items", ['items' => [['item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']]])->assertOk();

        foreach (['101', '103'] as $tag) {
            $this->assertSame([$item->id], $this->config($tag)->hardwareLinks()->pluck('item_id')->all());
        }
        $this->assertSame(0, $this->config('102')->hardwareLinks()->count());
    }

    public function test_loading_again_creates_nothing_and_leaves_existing_sets_alone(): void
    {
        $category = ConfiguratorHwlibCategory::create(['name' => 'Locks']);
        $item = ConfiguratorHwlibItem::create(['category_id' => $category->id, 'name' => 'Lock']);
        $existing = ConfiguratorHwlibSet::create(['business_job_id' => $this->job->id, 'name' => '11-rev', 'is_pair' => true, 'notes' => 'mine']);
        ConfiguratorHwlibSetItem::create(['set_id' => $existing->id, 'item_id' => $item->id, 'quantity' => 1, 'series' => 'Standard', 'leaf' => 'both']);

        $this->send(commit: true)->assertCreated()->assertJsonPath('summary.sets_to_create', 1)->assertJsonPath('summary.sets_existing', 1);
        // A door joining a set that already has hardware gets it.
        $this->assertSame(1, $this->config('102')->hardwareLinks()->count());

        $this->send(commit: true)->assertCreated()->assertJsonPath('summary.doors_to_create', 0)->assertJsonPath('summary.doors_skipped', 3);
        $this->assertDatabaseCount('door_frame_configurations', 3);
        $this->assertDatabaseCount('configurator_hwlib_sets', 2);
        $this->assertSame('mine', $existing->fresh()->notes);
    }

    public function test_problem_rows_are_reported_not_guessed(): void
    {
        $old = DoorFrameConfiguration::create(['business_job_id' => $this->job->id, 'job_scope' => 'door_only', 'quantity' => 1, 'status' => 'draft', 'created_by_id' => auth()->id()]);
        DoorFrameConfigurationDoor::create(['configuration_id' => $old->id, 'door_tag' => '1060-1']);
        $csv = "Heading ID,Door Number,Hand,Degree Active\n"
            ."A,1060,SIDEWAYS,92\n"     // unknown hand and degree; looks like 1060-1
            ."A,200,LH,90\nA,200,LH,90\n" // listed twice
            ."A,201,RHRA,90\n"           // a pair under a singles heading
            .",202,LH,90\nB,,LH,90\n";   // missing values

        $plan = $this->send($csv)->assertOk()->json();
        $doors = collect($plan['doors'])->keyBy('line');

        $this->assertNull($doors[2]['hand']);
        $this->assertNull($doors[2]['degree_active']);
        $this->assertStringContainsString('1060-1', implode(' ', $doors[2]['notes']));
        $this->assertSame(['create', 'create', 'skip', 'create', 'skip', 'skip'], $doors->pluck('action')->values()->all());
        $this->assertFalse($doors[5]['follows_set']);
        $this->assertSame(['A', 'B'], array_column($plan['sets'], 'name'));
    }

    public function test_bad_files_and_missing_permission_are_refused(): void
    {
        $this->send("Name,Qty\nx,1\n")->assertStatus(422)->assertJsonPath('message', 'This doesn\'t look like a door schedule: it needs "Heading ID" and "Door Number" columns.');
        $this->send(name: 'schedule.xlsx')->assertStatus(422);

        $role = Role::firstOrCreate(['name' => 'editor'], ['display_name' => 'editor']);
        foreach (['configurator.view', 'configurator.edit'] as $name) {
            Permission::firstOrCreate(['name' => $name], ['display_name' => $name, 'description' => $name, 'category' => 'configurator']);
            $role->assignPermission($name);
        }
        Sanctum::actingAs(User::factory()->create(['role' => 'editor', 'is_active' => true]), ['*']);
        $this->send()->assertOk();
        $this->send(commit: true)->assertForbidden();
        $this->assertDatabaseCount('door_frame_configurations', 0);
    }
}
