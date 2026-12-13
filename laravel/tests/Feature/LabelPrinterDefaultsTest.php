<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\LabelPrinter;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BoxLabelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Label printers can be added in Admin > System Settings, and each person can have their own default printers. */
class LabelPrinterDefaultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.label_printer.fake' => true]);
        LabelPrinter::query()->delete(); // none carried over by the migration
    }

    private function admin(array $attrs = []): User
    {
        $u = User::factory()->create(['role' => 'admin', 'is_active' => true] + $attrs);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function addPrinter(array $attrs = []): int
    {
        return $this->postJson('/api/v1/company-settings/label-printers', $attrs + [
            'name' => 'Shop printer', 'type' => 'zebra', 'host' => '192.168.4.31', 'label_size' => '4x3', 'dpi' => 203,
        ])->assertCreated()->json('id');
    }

    public function test_printers_can_be_added_edited_and_deleted(): void
    {
        $this->admin();
        $zebra = $this->addPrinter();
        $pi = $this->addPrinter(['name' => 'Office printer', 'type' => 'pi', 'host' => '192.168.4.40:8631', 'label_size' => '4x6', 'dpi' => null]);
        $this->postJson('/api/v1/company-settings/label-printers', ['name' => 'X', 'type' => 'laser', 'host' => '1.2.3.4', 'label_size' => '4x3'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->postJson('/api/v1/company-settings/label-printers', ['name' => 'X', 'type' => 'pi', 'host' => 'http://1.2.3.4/', 'label_size' => '4x3'])
            ->assertUnprocessable()->assertJsonValidationErrors('host');

        // Moving the office printer to the shop floor is a rename.
        $this->putJson("/api/v1/company-settings/label-printers/{$pi}", [
            'name' => 'Shop floor printer', 'type' => 'pi', 'host' => '192.168.4.41', 'label_size' => '4x6',
        ])->assertOk()->assertJsonPath('name', 'Shop floor printer');

        $this->getJson('/api/v1/label-printers')
            ->assertJsonCount(2, 'printers')
            ->assertJsonPath('printers.0.name', 'Shop floor printer')
            ->assertJsonPath('printers.0.label_size', '4x6')
            ->assertJsonPath('defaults.door', $zebra)
            ->assertJsonPath('defaults.box', $pi);

        $this->deleteJson("/api/v1/company-settings/label-printers/{$zebra}")->assertOk();
        $this->getJson('/api/v1/label-printers')->assertJsonCount(1, 'printers')->assertJsonPath('defaults.door', $pi);
    }

    public function test_company_defaults_apply_until_a_user_has_their_own(): void
    {
        $admin = $this->admin();
        $zebra = $this->addPrinter();
        $second = $this->addPrinter(['name' => 'Assembly Zebra', 'host' => '192.168.4.32']);

        $this->putJson('/api/v1/company-settings/label-printers/defaults', ['default_door_printer_id' => $second, 'default_box_printer_id' => $zebra])->assertOk();
        $this->getJson('/api/v1/label-printers')->assertJsonPath('defaults.door', $second)->assertJsonPath('defaults.box', $zebra);

        $this->putJson("/api/v1/users/{$admin->id}", ['door_label_printer_id' => $zebra, 'box_label_printer_id' => $second])->assertOk();
        Sanctum::actingAs($admin->fresh(), ['*']); // a real request loads the user fresh
        $this->getJson("/api/v1/users/{$admin->id}")
            ->assertJsonPath('door_label_printer_id', $zebra)
            ->assertJsonPath('box_label_printer_id', $second);
        $this->getJson('/api/v1/label-printers')->assertJsonPath('defaults.door', $zebra)->assertJsonPath('defaults.box', $second);

        $this->putJson("/api/v1/users/{$admin->id}", ['box_label_printer_id' => 9999])->assertUnprocessable();

        // Deleting a printer someone picked sends them back to the company default.
        $this->deleteJson("/api/v1/company-settings/label-printers/{$second}")->assertOk();
        Sanctum::actingAs($admin->fresh(), ['*']);
        $this->assertNull($admin->fresh()->box_label_printer_id);
        $this->assertNull(CompanySetting::current()->refresh()->default_door_printer_id);
        $this->getJson('/api/v1/label-printers')->assertJsonPath('defaults.box', $zebra);
    }

    public function test_box_labels_go_to_the_users_default_and_are_counted(): void
    {
        $zebra = LabelPrinter::create(['name' => 'Zebra by the saw', 'type' => 'zebra', 'host' => '192.168.4.31']);
        $pi = LabelPrinter::create(['name' => 'Office printer', 'type' => 'pi', 'host' => '192.168.4.40']);
        $this->admin(['box_label_printer_id' => $zebra->id]);
        config(['services.label_printer.fake' => false]);
        $this->mock(\App\Services\LabelPrinterClient::class, function ($m) {
            $m->shouldReceive('printPdf')->andReturnUsing(function ($pdf, $name, LabelPrinter $printer, $labels = 1) {
                $printer->recordPrinted($labels);

                return ['job_id' => null, 'fake' => false];
            });
        });
        $product = Product::create(['sku' => 'A-1', 'description' => 'A', 'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id]);
        $box = app(BoxLabelService::class)->save(null, ['items' => [['product_id' => $product->id, 'quantity' => 1]]]);

        $this->postJson("/api/v1/box-labels/{$box->id}/print", [])
            ->assertOk()->assertJsonPath('printer', $zebra->id)->assertJsonPath('printer_name', 'Zebra by the saw');
        $this->postJson("/api/v1/box-labels/{$box->id}/print", ['printer' => $pi->id])->assertOk()->assertJsonPath('printer', $pi->id);
        $this->postJson("/api/v1/box-labels/{$box->id}/print", ['printer' => 9999])->assertUnprocessable();

        $this->assertSame(1, $zebra->fresh()->labels_printed);
        $this->assertSame(1, $pi->fresh()->labels_printed);

        $this->postJson("/api/v1/company-settings/label-printers/{$zebra->id}/reset-count")->assertOk()->assertJsonPath('labels_printed', 0);
    }

    public function test_printing_with_no_printers_set_up_says_so(): void
    {
        $this->admin();
        $product = Product::create(['sku' => 'A-1', 'description' => 'A', 'supplier_id' => Supplier::firstOrCreate(['name' => 'Acme'])->id]);
        $box = app(BoxLabelService::class)->save(null, ['items' => [['product_id' => $product->id, 'quantity' => 1]]]);

        $this->postJson("/api/v1/box-labels/{$box->id}/print", [])->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'No label printers'));
        $this->get("/api/v1/box-labels/{$box->id}/pdf")->assertOk(); // a PDF only needs a label size
    }
}
