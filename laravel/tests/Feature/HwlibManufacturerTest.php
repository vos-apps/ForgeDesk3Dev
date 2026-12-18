<?php

namespace Tests\Feature;

use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A hardware manufacturer is one name, however it is typed. */
class HwlibManufacturerTest extends TestCase
{
    use RefreshDatabase;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $this->category = ConfiguratorHwlibCategory::create(['name' => 'MF', 'code' => 'MF'])->id;
    }

    private function save(?string $manufacturer, ?int $id = null)
    {
        $body = ['category_id' => $this->category, 'name' => 'Part', 'manufacturer' => $manufacturer];

        return $id ? $this->putJson("/api/v1/config/hwlib-items/{$id}", $body)->assertOk() : $this->postJson('/api/v1/config/hwlib-items', $body)->assertCreated();
    }

    public function test_a_known_manufacturer_keeps_its_spelling(): void
    {
        $id = $this->save('  Qorbin   Test ')->assertJsonPath('item.manufacturer', 'Qorbin Test')->json('item.id');
        $this->save('QORBIN-TEST')->assertJsonPath('item.manufacturer', 'Qorbin Test');
        $this->save('')->assertJsonPath('item.manufacturer', null);
        $this->save('qorbintest', $id)->assertJsonPath('item.manufacturer', 'Qorbin Test');
    }

    public function test_the_only_item_of_a_manufacturer_can_be_respelled(): void
    {
        $id = $this->save('Vonqtest')->json('item.id');
        $this->save('Von Qtest', $id)->assertJsonPath('item.manufacturer', 'Von Qtest');
    }

    public function test_the_migration_merges_existing_duplicates_onto_the_common_spelling(): void
    {
        foreach (['Zeqo', 'ZEQO', 'Zeqo', 'Other Q'] as $m) {
            ConfiguratorHwlibItem::create(['category_id' => $this->category, 'name' => 'P', 'manufacturer' => $m]);
        }
        (require database_path('migrations/2026_12_16_000002_merge_duplicate_hardware_manufacturers.php'))->up();

        $this->assertSame(['Other Q' => 1, 'Zeqo' => 3], ConfiguratorHwlibItem::where('category_id', $this->category)->get()->countBy('manufacturer')->sortKeys()->all());
    }
}
