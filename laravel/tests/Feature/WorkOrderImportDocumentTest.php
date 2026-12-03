<?php

namespace Tests\Feature;

use App\Models\BusinessJob;
use App\Models\JobDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

/** The WO sheet used to autofill a new work order is filed under the job's documents. */
class WorkOrderImportDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
    }

    private function parseSheet(): string
    {
        $ss = new Spreadsheet;
        $ss->getActiveSheet()->setTitle('WO')->fromArray([['Type', 'Elevation'], ['SF', 'A1']], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'wo').'.xlsx';
        (new XlsxWriter($ss))->save($path);

        return $this->post('/api/v1/work-orders/parse-excel', ['file' => new UploadedFile($path, 'wo.xlsx', null, null, true)])
            ->assertOk()->json('import_file_token');
    }

    private function job(): BusinessJob
    {
        return BusinessJob::create(['job_number' => '24-1099', 'job_name' => 'Acme']);
    }

    public function test_imported_sheet_is_filed_under_the_job_when_the_work_order_is_created(): void
    {
        $job = $this->job();
        $token = $this->parseSheet();
        $this->assertSame(0, JobDocument::count());

        $this->postJson('/api/v1/work-orders', ['business_job_id' => $job->id, 'release_code' => '3', 'import_file_token' => $token])
            ->assertCreated();

        $doc = JobDocument::sole();
        $this->assertSame($job->id, $doc->business_job_id);
        $this->assertSame('work_order', $doc->doc_type);
        $this->assertSame('WO 3', $doc->label);
        $this->assertSame('wo.xlsx', $doc->original_name);
        Storage::disk('local')->assertExists($doc->file_path);
        $this->assertSame([], Storage::disk('local')->files('work_order_import_staging'));
    }

    public function test_work_order_is_still_created_without_a_usable_file(): void
    {
        $job = $this->job();

        $this->postJson('/api/v1/work-orders', ['business_job_id' => $job->id, 'release_code' => '1'])->assertCreated();
        $this->postJson('/api/v1/work-orders', ['business_job_id' => $job->id, 'release_code' => '2', 'import_file_token' => 'expired'])->assertCreated();

        $this->assertSame(0, JobDocument::count());
    }
}
