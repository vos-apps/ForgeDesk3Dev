<?php

namespace Tests\Feature;

use App\Models\QualityReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A report's problem type is always one of QualityReport::PROBLEM_TYPES. */
class QualityProblemTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_any_saved_value_becomes_a_listed_type(): void
    {
        $this->assertSame('Hardware Fitment Issue', QualityReport::create(['problem_type' => 'Fitment Issue'])->problem_type);
        $this->assertSame('Missing Stops', QualityReport::create(['problem_type' => '  missing   STOPS '])->problem_type);
        $this->assertSame('Missing Accessories (Setting blocks, screws, ect)', QualityReport::create(['problem_type' => 'Missing Accessories'])->problem_type);
        $this->assertSame('Other', QualityReport::create(['problem_type' => 'Workmanship'])->problem_type);
        $this->assertNull(QualityReport::create(['problem_type' => ''])->problem_type);
    }

    public function test_the_api_only_accepts_listed_types(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]), ['*']);
        $report = QualityReport::create(['status' => 'pending_review']);

        $this->putJson("/api/v1/quality-reports/{$report->id}", ['problem_type' => 'Workmanship'])->assertUnprocessable();
        $this->putJson("/api/v1/quality-reports/{$report->id}", ['problem_type' => 'Missing Extrusion'])->assertOk();
        $this->assertSame('Missing Extrusion', $report->fresh()->problem_type);
    }

    public function test_migration_moves_existing_reports_onto_the_list(): void
    {
        $now = now();
        $id = fn ($type, $desc) => DB::table('quality_reports')->insertGetId(['problem_type' => $type, 'issue_description' => $desc, 'status' => 'verified', 'created_at' => $now, 'updated_at' => $now]);
        $fit = $id('Fitment Issue', 'Hinge rubs');
        $work = $id('Workmanship', 'Bead looks rough');
        $ok = $id('Missing Vinyl', 'No vinyl');

        (require database_path('migrations/2026_12_15_000001_restrict_quality_problem_types_to_the_list.php'))->up();

        $row = fn ($i) => DB::table('quality_reports')->find($i);
        $this->assertSame('Hardware Fitment Issue', $row($fit)->problem_type);
        $this->assertSame('Hinge rubs', $row($fit)->issue_description);
        $this->assertSame('Other', $row($work)->problem_type);
        $this->assertSame('[Problem type: Workmanship] Bead looks rough', $row($work)->issue_description);
        $this->assertSame('Missing Vinyl', $row($ok)->problem_type);
    }
}
