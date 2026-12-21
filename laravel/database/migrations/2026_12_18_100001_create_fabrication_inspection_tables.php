<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fabrication inspections: the random finished-elevation QC sample (which gates shipping) and the first article
 * inspection (FAI) of a CNC program, the first time it runs on each job. See docs/quality-control-plan.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The share of an elevation type's lines picked for a QC inspection, 0–100.
        Schema::table('fd_elevation_types', function (Blueprint $table) {
            $table->unsignedTinyInteger('inspection_rate')->default(0)->after('standard_joint_count');
        });
        $rates = ['sf' => 25, 'storefront' => 25, 'store front' => 25, 'cw' => 100, 'curtainwall' => 100, 'curtain wall' => 100, 'door' => 25, 'frame' => 25];
        foreach (DB::table('fd_elevation_types')->get(['id', 'name', 'aliases']) as $type) {
            $terms = collect([$type->name])->merge(json_decode((string) $type->aliases, true) ?: [])
                ->map(fn ($s) => mb_strtolower(trim((string) $s)));
            $rate = $terms->map(fn ($t) => $rates[$t] ?? null)->filter()->first();
            if ($rate) {
                DB::table('fd_elevation_types')->where('id', $type->id)->update(['inspection_rate' => $rate]);
            }
        }

        // Where each type's sampling stands: one random slot in every block of round(100 / rate) lines is picked.
        Schema::create('inspection_sampling_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('elevation_type_id')->unique()->constrained('fd_elevation_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('block_size');
            $table->unsignedSmallInteger('position')->default(0);     // lines already drawn in this block
            $table->unsignedSmallInteger('selected_slot');            // 0-based slot that gets inspected
            $table->unsignedInteger('block_number')->default(1);
            $table->timestamps();
        });

        // One row per line drawn, picked or not, so the audit can show every draw and the rate in force.
        Schema::create('elevation_inspection_samples', function (Blueprint $table) {
            $table->id();
            // Kept (voided) when the line is deleted, so the draw record survives.
            $table->foreignId('elevation_id')->nullable()->unique()->constrained('fd_wo_elevations')->nullOnDelete();
            $table->string('elevation_label', 120)->nullable();       // "<job>-<WO> <tag>" at draw time
            $table->foreignId('elevation_type_id')->nullable()->constrained('fd_elevation_types')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('fd_work_orders')->nullOnDelete();
            $table->foreignId('business_job_id')->nullable()->constrained('business_jobs')->nullOnDelete();
            $table->unsignedTinyInteger('rate');
            $table->string('block_key', 40)->nullable();              // "<type id>:<block number>:<slot>/<size>"
            $table->boolean('selected')->default(false);
            // not_selected | required | passed | failed | overridden | voided
            $table->string('status', 20);
            $table->timestamp('revealed_at')->nullable();             // the line was marked complete: inspect now
            $table->foreignId('satisfied_by_inspection_id')->nullable();
            $table->foreignId('override_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('override_reason')->nullable();
            $table->timestamp('overridden_at')->nullable();
            $table->timestamps();

            $table->index(['selected', 'status']);
            $table->index('created_at');
        });

        // A CNC program, reusable across jobs. Its first run on each job needs a first article inspection.
        Schema::create('fab_programs', function (Blueprint $table) {
            $table->id();
            $table->string('program_number', 80);
            $table->string('revision', 20)->default('');
            $table->foreignId('machine_id')->nullable()->constrained('machines')->nullOnDelete();
            $table->string('description')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['program_number', 'revision']);
        });

        // Which programs a line was cut with, as recorded by the programmer.
        Schema::create('elevation_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('elevation_id')->constrained('fd_wo_elevations')->cascadeOnDelete();
            $table->foreignId('fab_program_id')->constrained('fab_programs')->cascadeOnDelete();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['elevation_id', 'fab_program_id']);
        });

        // One FAI owed per program per job.
        Schema::create('fai_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fab_program_id')->constrained('fab_programs')->cascadeOnDelete();
            $table->foreignId('business_job_id')->constrained('business_jobs')->cascadeOnDelete();
            $table->foreignId('first_elevation_id')->nullable()->constrained('fd_wo_elevations')->nullOnDelete();
            $table->string('status', 20)->default('required');       // required | passed | failed | waived
            $table->foreignId('satisfied_by_inspection_id')->nullable();
            $table->foreignId('waived_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('waive_reason')->nullable();
            $table->timestamp('waived_at')->nullable();
            $table->timestamps();

            $table->unique(['fab_program_id', 'business_job_id']);
            $table->index('status');
        });

        // The check sheet lines. Door / frame lines with a packet use its inspection points instead.
        Schema::create('inspection_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);                               // fai | elevation
            $table->string('section', 60)->nullable();
            $table->string('label');
            $table->string('input_type', 20)->default('pass_fail');   // pass_fail | measurement | text
            $table->string('unit', 20)->nullable();
            $table->decimal('tol_plus', 10, 4)->nullable();
            $table->decimal('tol_minus', 10, 4)->nullable();
            $table->boolean('required')->default(true);
            $table->boolean('critical')->default(false);
            $table->boolean('photo_required')->default(false);
            $table->json('elevation_type_ids')->nullable();           // null = every type
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['kind', 'is_active']);
        });

        // A submitted inspection. Never edited: a re-inspection is a new row that supersedes the last.
        Schema::create('quality_inspections', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);                               // fai | elevation
            $table->string('source', 12)->default('checklist');       // checklist | packet (door / frame points)
            $table->foreignId('elevation_id')->nullable()->constrained('fd_wo_elevations')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('fd_work_orders')->nullOnDelete();
            $table->foreignId('business_job_id')->nullable()->constrained('business_jobs')->nullOnDelete();
            $table->foreignId('sample_id')->nullable()->constrained('elevation_inspection_samples')->nullOnDelete();
            $table->foreignId('fai_requirement_id')->nullable()->constrained('fai_requirements')->nullOnDelete();
            $table->foreignId('fab_program_id')->nullable()->constrained('fab_programs')->nullOnDelete();
            $table->foreignId('machine_id')->nullable()->constrained('machines')->nullOnDelete();
            $table->json('header')->nullable();                       // FAI: part, finish, operator...
            $table->string('result', 10);                             // pass | fail
            $table->text('notes')->nullable();
            $table->foreignId('inspected_by_fd_user_id')->nullable()->constrained('fd_users')->nullOnDelete();
            $table->foreignId('inspected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('inspected_at');
            $table->boolean('self_inspected')->default(false);        // the inspector worked on the line
            $table->string('signature_path')->nullable();
            $table->string('signed_by_name', 120)->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('quality_inspections')->nullOnDelete();
            $table->foreignId('quality_report_id')->nullable()->constrained('quality_reports')->nullOnDelete();
            $table->timestamps();

            $table->index(['kind', 'inspected_at']);
            $table->index('elevation_id');
        });

        Schema::create('quality_inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_inspection_id')->constrained('quality_inspections')->cascadeOnDelete();
            $table->foreignId('criterion_id')->nullable()->constrained('inspection_criteria')->nullOnDelete();
            $table->string('point_key', 120)->nullable();             // packet point, for door / frame lines
            $table->string('section', 60)->nullable();
            $table->string('label');
            $table->string('input_type', 20);
            $table->string('expected', 80)->nullable();
            $table->string('unit', 20)->nullable();
            $table->decimal('nominal', 12, 4)->nullable();
            $table->decimal('tol_plus', 10, 4)->nullable();
            $table->decimal('tol_minus', 10, 4)->nullable();
            $table->decimal('measured', 12, 4)->nullable();
            $table->text('value')->nullable();
            $table->string('result', 10)->nullable();                 // pass | fail | na
            $table->boolean('critical')->default(false);
            $table->text('comment')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quality_inspection_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_inspection_id')->constrained('quality_inspections')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('quality_inspection_items')->nullOnDelete();
            $table->string('file_path');
            $table->unsignedInteger('file_size')->default(0);
            $table->string('file_mime', 40);
            $table->string('original_name', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_inspection_photos');
        Schema::dropIfExists('quality_inspection_items');
        Schema::dropIfExists('quality_inspections');
        Schema::dropIfExists('inspection_criteria');
        Schema::dropIfExists('fai_requirements');
        Schema::dropIfExists('elevation_programs');
        Schema::dropIfExists('fab_programs');
        Schema::dropIfExists('elevation_inspection_samples');
        Schema::dropIfExists('inspection_sampling_blocks');
        Schema::table('fd_elevation_types', fn (Blueprint $table) => $table->dropColumn('inspection_rate'));
    }
};
