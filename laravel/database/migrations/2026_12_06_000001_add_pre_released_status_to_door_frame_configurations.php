<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-release: an opening's doors (and hardware) are locked and released to the shop ahead of the
 * work order that will carry the opening, so they can be cut, prepped and have hardware applied.
 * Until that work order exists the door rows live on a per-job holding work order
 * (`fd_work_orders.is_pre_release`); the frame stays editable until the normal release.
 *
 * `pre_release_work_order_id` is the work order whose CutFlow list took the door cuts. It stays set
 * after the opening moves to its real work order, so those door lines (and any cut progress on them)
 * remain on the list they were sent to.
 */
return new class extends Migration
{
    private const WITH = "'draft', 'reserved', 'pre_released', 'cut_released', 'released', 'in_progress', 'completed', 'on_hold', 'cancelled'";

    private const WITHOUT = "'draft', 'reserved', 'cut_released', 'released', 'in_progress', 'completed', 'on_hold', 'cancelled'";

    public function up(): void
    {
        Schema::table('fd_work_orders', function (Blueprint $table) {
            $table->boolean('is_pre_release')->default(false);
        });

        Schema::table('door_frame_configurations', function (Blueprint $table) {
            $table->foreignId('pre_release_work_order_id')->nullable()->constrained('fd_work_orders')->nullOnDelete();
            $table->timestamp('doors_pre_released_at')->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE door_frame_configurations DROP CONSTRAINT door_frame_configurations_status_check');
            DB::statement('ALTER TABLE door_frame_configurations ADD CONSTRAINT door_frame_configurations_status_check CHECK (status IN ('.self::WITH.'))');
        } elseif (DB::connection()->getDriverName() === 'sqlite') {
            // The test database: the original enum's CHECK still lists only the first statuses.
            Schema::table('door_frame_configurations', function (Blueprint $table) {
                $table->string('status', 30)->default('draft')->change();
            });
        }
    }

    public function down(): void
    {
        DB::table('door_frame_configurations')->where('status', 'pre_released')->update(['status' => 'reserved']);

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE door_frame_configurations DROP CONSTRAINT door_frame_configurations_status_check');
            DB::statement('ALTER TABLE door_frame_configurations ADD CONSTRAINT door_frame_configurations_status_check CHECK (status IN ('.self::WITHOUT.'))');
        }

        Schema::table('door_frame_configurations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pre_release_work_order_id');
            $table->dropColumn('doors_pre_released_at');
        });

        Schema::table('fd_work_orders', function (Blueprint $table) {
            $table->dropColumn('is_pre_release');
        });
    }
};
