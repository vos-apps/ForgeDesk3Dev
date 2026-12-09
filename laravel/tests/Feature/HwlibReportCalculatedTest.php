<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\ConfiguratorHwlibCategory;
use App\Models\ConfiguratorHwlibItem;
use App\Models\ConfiguratorHwlibLink;
use App\Models\ConfiguratorHwlibVariable;
use App\Models\DoorFrameConfiguration;
use App\Services\Configurator\HwlibResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Package report mode (enteredOnly): a calculated prep such as PANIC_CL_BOD = PANIC_CL_AFF - BOT_GAP
 * prints when PANIC_CL_AFF is entered, using the shop-standard BOT_GAP default nobody enters per item.
 */
class HwlibReportCalculatedTest extends TestCase
{
    use RefreshDatabase;

    private ConfiguratorHwlibCategory $panic;

    private ConfiguratorHwlibVariable $aff;

    private ConfiguratorHwlibVariable $bod;

    protected function setUp(): void
    {
        parent::setUp();
        ConfiguratorHwlibVariable::create(['code' => 'BOT_GAP', 'label' => 'Bottom gap', 'group_name' => 'Frame', 'var_type' => 'number', 'default_value' => '0.6875']);
        $this->aff = ConfiguratorHwlibVariable::create(['code' => 'PANIC_CL_AFF', 'label' => 'Panic CL AFF', 'group_name' => 'Panic', 'var_type' => 'number', 'default_value' => '40', 'side' => 'frame']);
        $this->bod = ConfiguratorHwlibVariable::create(['code' => 'PANIC_CL_BOD', 'label' => 'Panic CL BOD', 'group_name' => 'Panic', 'var_type' => 'number', 'side' => 'door',
            'is_calculated' => true, 'formula' => 'PANIC_CL_AFF - BOT_GAP',
            'formula_def' => ['branches' => [['when' => null, 'terms' => [
                ['sign' => 1, 'kind' => 'var', 'var' => 'PANIC_CL_AFF', 'mult' => 1],
                ['sign' => -1, 'kind' => 'var', 'var' => 'BOT_GAP', 'mult' => 1],
            ]]]]]);
        $this->panic = ConfiguratorHwlibCategory::create(['name' => 'Panic']);
        foreach ([$this->aff, $this->bod] as $i => $v) {
            $this->panic->categoryVariables()->create(['variable_id' => $v->id, 'sort_order' => $i]);
        }
    }

    /** @return array{0: DoorFrameConfiguration, 1: ConfiguratorHwlibLink} */
    private function opening(?string $aff): array
    {
        $item = ConfiguratorHwlibItem::create(['category_id' => $this->panic->id, 'name' => 'Rim Panic '.uniqid()]);
        if ($aff !== null) {
            $item->values()->create(['variable_id' => $this->aff->id, 'value_text' => $aff]);
        }
        $job = BusinessJob::create(['job_number' => 'R-'.uniqid(), 'job_name' => 'Report Job', 'status' => 'active']);
        $config = DoorFrameConfiguration::create(['business_job_id' => $job->id, 'job_scope' => 'door_and_frame', 'status' => 'draft']);
        $link = ConfiguratorHwlibLink::create(['configuration_id' => $config->id, 'item_id' => $item->id, 'quantity' => 1]);

        return [$config->fresh(), $link];
    }

    public function test_report_uses_the_standard_bottom_gap_when_the_panic_height_is_entered(): void
    {
        [$config, $link] = $this->opening('41.3125');

        $report = new HwlibResolver($config, enteredOnly: true);

        $this->assertSame('40.625', $report->resolveVar('PANIC_CL_BOD', $link->id)['value']);
        $this->assertNull($report->resolveVar('BOT_GAP', $link->id)['value']); // the default itself still doesn't print
    }

    public function test_report_drops_a_value_built_only_from_defaults(): void
    {
        [$config, $link] = $this->opening(null);

        $this->assertNull((new HwlibResolver($config, enteredOnly: true))->resolveVar('PANIC_CL_BOD', $link->id)['value']);
        $this->assertSame('39.3125', (new HwlibResolver($config))->resolveVar('PANIC_CL_BOD', $link->id)['value']);
    }
}
