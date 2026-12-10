<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibFunction;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibSet;
use App\Models\ConfiguratorHwlibSetItemValue;
use App\Models\ConfiguratorHwlibVariable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Duplicating a hardware set within its job. */
class ConfiguratorHwlibSetDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private ConfiguratorHwlibSet $set;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));

        $item = ConfiguratorHwlibItem::create(['name' => 'DP Hinge', 'manufacturer' => 'M',
            'category_id' => ConfiguratorHwlibCategory::create(['name' => 'DP Hinges'])->id]);
        $variable = ConfiguratorHwlibVariable::create(['code' => 'DP_TOP', 'label' => 'Top hole', 'var_type' => 'number', 'group_name' => 'DP']);
        $function = ConfiguratorHwlibFunction::create(['code' => 'EPT', 'label' => 'Power transfer']);

        $this->set = ConfiguratorHwlibSet::create(['name' => '01', 'notes' => 'lobby', 'is_pair' => true,
            'business_job_id' => BusinessJob::create(['job_number' => 'DP1', 'job_name' => 'DP'])->id]);
        $row = $this->set->setItems()->create(['item_id' => $item->id, 'quantity' => 3, 'series' => 'Standard', 'leaf' => 'active', 'notes' => 'trim']);
        ConfiguratorHwlibSetItemValue::create(['set_item_id' => $row->id, 'variable_id' => $variable->id, 'value_text' => '1.5']);
        $row->functions()->sync([$function->id]);
    }

    public function test_copies_the_set_with_its_items_values_and_functions(): void
    {
        $res = $this->postJson("/api/v1/config/hwlib-sets/{$this->set->id}/duplicate")->assertCreated()
            ->assertJsonPath('set.name', '01 (copy)')
            ->assertJsonPath('set.business_job_id', $this->set->business_job_id);

        $copy = ConfiguratorHwlibSet::with('setItems.values', 'setItems.functions')->findOrFail($res->json('set.id'));
        $this->assertSame('lobby', $copy->notes);
        $this->assertTrue($copy->is_pair);
        $this->assertCount(1, $copy->setItems);
        $row = $copy->setItems->first();
        $this->assertSame([3, 'active', 'trim'], [$row->quantity, $row->leaf, $row->notes]);
        $this->assertSame(['1.5'], $row->values->pluck('value_text')->all());
        $this->assertSame(['EPT'], $row->functions->pluck('code')->all());
        $this->assertCount(0, $copy->appliedConfigurations);

        // The original is untouched.
        $this->assertCount(1, $this->set->fresh()->setItems);
    }

    public function test_picks_a_free_name_or_uses_the_one_given(): void
    {
        $this->postJson("/api/v1/config/hwlib-sets/{$this->set->id}/duplicate")->assertJsonPath('set.name', '01 (copy)');
        $this->postJson("/api/v1/config/hwlib-sets/{$this->set->id}/duplicate")->assertJsonPath('set.name', '01 (copy 2)');
        $this->postJson("/api/v1/config/hwlib-sets/{$this->set->id}/duplicate", ['name' => '02'])->assertJsonPath('set.name', '02');
    }

    public function test_requires_catalog_manage_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]));

        $this->postJson("/api/v1/config/hwlib-sets/{$this->set->id}/duplicate")->assertForbidden();
        $this->assertSame(1, ConfiguratorHwlibSet::count());
    }
}
