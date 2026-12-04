<?php

namespace Tests\Feature;

use App\Livewire\CutFlow\Dashboard;
use App\Models\CutFlow\CutFlowSetting;
use App\Models\CutFlow\CutJob;
use App\Models\CutFlow\CutLogEntry;
use App\Models\CutFlow\Part;
use App\Models\CutFlow\StickSession;
use App\Models\FdUser;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CutStationStickTest extends TestCase
{
    use RefreshDatabase;

    private CutJob $job;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::connection('cutflow')->hasTable('cut_log_entries')) {
            $this->artisan('migrate', ['--database' => 'cutflow', '--path' => 'database/migrations/cutflow', '--force' => true]);
        }

        config(['services.tiger_bridge.fake' => true]);
        Http::preventStrayRequests();
        CutFlowSetting::current()->update(['bridge_url' => 'http://127.0.0.1:9111', 'bridge_fake' => false]);
        // The migration that allows type 'drop' only widens the CHECK on Postgres; SQLite keeps the old one.
        DB::connection('cutflow')->statement('PRAGMA ignore_check_constraints = ON');

        $this->job = CutJob::create(['name' => 'Job '.uniqid()]);
    }

    private function part(string $name, float $length, int $qty = 1): Part
    {
        return Part::create(['cut_job_id' => $this->job->id, 'name' => $name, 'finish' => 'C2', 'dimension_inches' => $length, 'qty_original' => $qty, 'qty_remaining' => $qty]);
    }

    private function station()
    {
        session([
            'cutflow_crew' => [['key' => 'k', 'operator_id' => 7, 'name' => 'Ann']],
            'cutflow_active_crew_key' => 'k',
            'cutflow_active_job_ids' => [$this->job->id],
        ]);

        return Livewire::test(Dashboard::class);
    }

    private function load($page, string $name, string $length)
    {
        return $page->set('activeProfileName', $name)->set('activeProfileFinish', 'C2')
            ->call('openStick')->set('keypadValue', $length)->call('confirmModal');
    }

    private function cut($page)
    {
        return $page->call('moveAndPrintCurrent')->call('confirmCutAndAdvance');
    }

    private function signInOnAnotherDevice()
    {
        FdUser::firstOrCreate(['name' => 'Office'], ['role' => 'worker', 'active' => true, 'fab_pin' => Hash::make('4321')]);
        session()->flush();

        return Livewire::test(Dashboard::class)->call('openLogin')->set('keypadValue', '4321')->call('confirmModal');
    }

    public function test_signing_in_elsewhere_leaves_the_running_stick_alone(): void
    {
        $this->part('AAA', 40, 3);
        $stick = StickSession::find($this->load($this->station(), 'AAA', '288')->get('activeStickId'));

        $this->signInOnAnotherDevice()->assertSet('activeStickId', null);

        $this->assertSame('active', $stick->fresh()->status);
        $this->assertSame(3, $stick->items()->where('status', 'pending')->count());
    }

    public function test_a_stick_left_by_someone_who_signed_out_is_cleared_by_the_next_sign_in(): void
    {
        $this->part('AAA', 40, 3);
        $page = $this->load($this->station(), 'AAA', '288');
        $stick = StickSession::find($page->get('activeStickId'));
        $page->call('signOutOperator', 'k');

        $this->signInOnAnotherDevice();

        $this->assertNotNull($stick->fresh()->cancelled_at);
        $this->assertSame(0, $stick->items()->count());
    }

    public function test_reloading_the_page_keeps_this_devices_stick(): void
    {
        $this->part('AAA', 40, 3);
        $id = $this->load($this->station(), 'AAA', '288')->get('activeStickId');

        $this->station()->assertSet('activeStickId', $id)->assertSet('activeProfileName', 'AAA');
    }

    public function test_collapsing_the_part_mid_stick_does_not_break_the_last_cut(): void
    {
        $this->part('AAA', 40);
        $page = $this->load($this->station(), 'AAA', '288')->call('switchProfile', 'AAA', 'C2')->assertSet('activeProfileName', null);

        $this->cut($page)->assertSet('profileComplete', true)->assertSet('completedProfileLabel', 'AAA · C2')->assertSet('activeStickId', null);
        $this->assertSame(1, CutLogEntry::where('type', 'planned')->count());
    }

    public function test_looking_at_another_part_mid_stick_still_asks_for_the_next_stick_of_the_one_being_cut(): void
    {
        $this->part('AAA', 200, 2);
        $this->part('BBB', 30);
        $page = $this->load($this->station(), 'AAA', '288')->call('switchProfile', 'BBB', 'C2');

        $this->cut($page)->assertSet('modal', 'stick')->assertSet('activeProfileName', 'AAA');
    }

    public function test_a_stick_too_short_for_any_piece_is_not_started(): void
    {
        $this->part('AAA', 40.5);
        $page = $this->load($this->station(), 'AAA', '12')
            ->assertSet('modal', 'stick')->assertSet('activeStickId', null)
            ->assertSee('The shortest piece is 40 1/2')->assertDontSee('Stick complete');
        $this->assertSame(0, StickSession::count());

        $page->set('keypadValue', '288')->call('confirmModal')->assertSet('modal', null)->assertSet('stickError', '');
        $this->assertSame(1, StickSession::count());
    }

    public function test_a_failed_manual_move_is_not_logged_or_labelled(): void
    {
        config(['services.tiger_bridge.fake' => false]);
        Http::fake(['*/move' => Http::response(['error' => 'amp fault'], 500), '*' => Http::response(['serialConnected' => true, 'version' => '0.5.0'])]);

        $this->station()->call('openManual')->set('keypadValue', '40')->call('confirmModal')
            ->assertSet('modal', null)->assertSet('lastError', 'amp fault');

        $this->assertSame(0, CutLogEntry::count());
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/print'));
    }

    public function test_recut_joins_the_stick_when_it_fits_and_only_once_per_cut_piece(): void
    {
        $part = $this->part('AAA', 40, 2);
        $page = $this->cut($this->load($this->station(), 'AAA', '288'));
        $entry = CutLogEntry::where('part_id', $part->id)->sole();
        $stick = StickSession::find($page->get('activeStickId'));

        $page->call('recutEntry', $entry->id)->assertSet('lastError', '');
        $this->assertSame([2, 3], [$part->fresh()->qty_remaining, $stick->items()->count()]);
        $this->assertEqualsWithDelta(288 - 3 * 40 - 2 * 0.125, (float) $stick->fresh()->waste_inches, 0.001);

        $page->call('recutEntry', $entry->id)->assertSee('already waiting to be cut');
        $this->assertSame([2, 3], [$part->fresh()->qty_remaining, $stick->items()->count()]);
    }

    public function test_recut_that_cannot_come_off_the_stick_goes_back_to_the_cut_list(): void
    {
        $long = $this->part('AAA', 100, 3);
        $page = $this->cut($this->load($this->station(), 'AAA', '250'));
        $entry = CutLogEntry::where('part_id', $long->id)->sole();
        $stick = StickSession::find($page->get('activeStickId'));

        // Too long for what's left of this stick.
        $page->call('recutEntry', $entry->id)->assertSee('back on the cut list');
        $this->assertSame([3, 2], [$long->fresh()->qty_remaining, $stick->items()->count()]);

        // A different profile never joins it, however short.
        $other = $this->part('BBB', 5);
        $other->update(['qty_remaining' => 0]);
        $otherEntry = CutLogEntry::create(['uuid' => 'x', 'part_id' => $other->id, 'part_name' => 'BBB', 'finish' => 'C2', 'dimension_inches' => 5, 'type' => 'planned']);
        $page->call('recutEntry', $otherEntry->id);
        $this->assertSame([1, 2], [$other->fresh()->qty_remaining, $stick->items()->count()]);
    }

    public function test_recut_re_plans_the_drop_cuts_behind_it(): void
    {
        Product::create([
            'sku' => 'AAA-C2', 'description' => 'Profile', 'part_number' => 'AAA', 'finish' => 'C2',
            'supplier_id' => Supplier::create(['name' => 'S'])->id,
            'drop_rack_enabled' => true, 'minimum_drop_length' => 20, 'drop_min_split' => 40, 'drop_max_length' => 60,
        ]);
        $part = $this->part('AAA', 40, 2);
        $page = $this->cut($this->load($this->station(), 'AAA', '200'));
        $stick = StickSession::find($page->get('activeStickId'));
        $before = $stick->items()->where('kind', 'drop')->count();
        $this->assertGreaterThan(0, $before);

        $page->call('recutEntry', CutLogEntry::where('part_id', $part->id)->sole()->id)->assertSet('lastError', '');

        $items = $stick->items()->get();
        $this->assertSame(3, $items->whereNotNull('part_id')->count());
        $this->assertLessThan($before, $items->where('kind', 'drop')->count());
        $this->assertNotNull($items[2]->part_id); // pieces first, drop cuts last
        $this->assertSame($items->count(), $items->pluck('sequence')->unique()->count());
        $this->assertLessThanOrEqual(200, $items->sum(fn ($i) => (float) $i->dimension_inches));
    }

    public function test_signed_out_screens_cannot_stop_a_stick_or_recut(): void
    {
        $part = $this->part('AAA', 40, 2);
        $page = $this->cut($this->load($this->station(), 'AAA', '288'));
        $entry = CutLogEntry::where('part_id', $part->id)->sole();
        $stick = StickSession::find($page->get('activeStickId'));

        session()->forget(['cutflow_crew', 'cutflow_active_crew_key']);
        Livewire::test(Dashboard::class)->assertSet('activeStickId', $stick->id)->call('stopStick')->call('recutEntry', $entry->id);

        $this->assertSame('active', $stick->fresh()->status);
        $this->assertSame(1, $part->fresh()->qty_remaining);
    }

    public function test_only_the_device_running_the_bridge_can_move_the_saw(): void
    {
        config(['services.tiger_bridge.fake' => false]);
        CutFlowSetting::current()->update(['bridge_url' => 'http://192.168.1.115:9111']);
        Http::fake(['*' => Http::response(['serialConnected' => true, 'version' => '0.5.0'])]);
        $moves = fn () => Http::recorded(fn ($request) => str_ends_with($request->url(), '/move'))->count();

        $this->station()->call('openManual')->set('keypadValue', '40')->call('confirmModal')->assertSee('address is 127.0.0.1');
        $this->assertSame(0, $moves());

        $this->assertSame(['192.168.1.115'], CutFlowSetting::current()->sawAllowedIps());

        // Same address as the bridge: allowed.
        CutFlowSetting::current()->update(['bridge_url' => 'http://127.0.0.1:9111']);
        $this->station()->call('openManual')->set('keypadValue', '40')->call('confirmModal')->assertSet('lastError', '');
        $this->assertSame(1, $moves());
    }

    public function test_a_stop_within_tolerance_can_be_cut_and_one_outside_cannot(): void
    {
        config(['services.tiger_bridge.fake' => false]);
        $position = 40.02;
        Http::fake(function () use (&$position) {
            return Http::response(['serialConnected' => true, 'version' => '0.6.0', 'lastPosition' => $position]);
        });
        $this->part('AAA', 40, 2);

        $page = $this->load($this->station(), 'AAA', '288');
        $this->cut($page);
        $this->assertSame(0, CutLogEntry::count());

        $position = 40.005;
        $page->call('moveCurrentToPosition')->call('confirmCutAndAdvance');
        $this->assertSame('40.005', CutLogEntry::sole()->saw_position_inches);
    }

    public function test_status_poll_only_redraws_when_something_changed_or_after_30_seconds(): void
    {
        $this->travelTo(now()->startOfMinute());
        config(['services.tiger_bridge.fake' => false]);
        $position = 10.0;
        Http::fake(function () use (&$position) {
            return Http::response(['serialConnected' => true, 'version' => '0.5.0', 'lastPosition' => $position]);
        });

        $page = $this->station();
        $first = $page->get('renderedAt');

        $this->travel(3)->seconds();
        $page->call('pollTigerBridge')->assertSet('renderedAt', $first);

        $position = 20.0;
        $this->travel(3)->seconds();
        $page->call('pollTigerBridge')->assertSet('tigerPosition', 20.0)->assertSet('renderedAt', $first + 6);

        $this->travel(31)->seconds();
        $page->call('pollTigerBridge')->assertSet('renderedAt', $first + 37);
    }
}
