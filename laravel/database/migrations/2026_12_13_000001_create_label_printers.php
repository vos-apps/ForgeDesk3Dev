<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Label printers become a list people can add to (each a networked Zebra or a Raspberry Pi print server), instead of
 * the fixed shop + office pair on company_settings. The two existing printers carry over with their settings and keep
 * their old keys ('shop' / 'office') so the field app's print requests still find them. Each person can pick their own
 * default printer for door labels and for box labels; the company defaults cover everyone else and the shop-floor tablets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_printers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('type', 16); // zebra | pi
            $table->string('host');
            $table->string('label_size', 8)->default('4x3');
            $table->unsignedSmallInteger('dpi')->default(203); // Zebra only
            $table->string('legacy_key', 16)->nullable()->unique();
            $table->unsignedInteger('labels_printed')->default(0);
            $table->timestamp('labels_counted_since')->nullable();
            $table->timestamp('last_printed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->foreignId('default_door_printer_id')->nullable()->constrained('label_printers')->nullOnDelete();
            $table->foreignId('default_box_printer_id')->nullable()->constrained('label_printers')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('door_label_printer_id')->nullable()->constrained('label_printers')->nullOnDelete();
            $table->foreignId('box_label_printer_id')->nullable()->constrained('label_printers')->nullOnDelete();
        });

        $this->carryOverExistingPrinters();

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['label_printer_host', 'label_size', 'shop_printer_host', 'shop_label_size', 'shop_printer_dpi']);
        });
    }

    private function carryOverExistingPrinters(): void
    {
        $now = now();
        $settings = DB::table('company_settings')->first();
        if (! $settings) {
            return; // a fresh install: printers get added in Admin > System Settings
        }

        // The office print server: its saved address, or the one printing has been falling back to.
        $default = parse_url((string) config('services.label_printer.url'));
        $officeHost = $settings->label_printer_host
            ?: (($default['host'] ?? null) ? $default['host'].(isset($default['port']) && $default['port'] != 631 ? ':'.$default['port'] : '') : null);
        $officeId = $officeHost ? DB::table('label_printers')->insertGetId([
            'name' => 'Office printer', 'type' => 'pi', 'host' => $officeHost,
            'label_size' => $settings->label_size ?: '4x3', 'dpi' => 203, 'legacy_key' => 'office',
            'labels_counted_since' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]) : null;

        $shopId = $settings->shop_printer_host ? DB::table('label_printers')->insertGetId([
            'name' => 'Shop printer', 'type' => 'zebra', 'host' => $settings->shop_printer_host,
            'label_size' => $settings->shop_label_size ?: '4x3', 'dpi' => $settings->shop_printer_dpi ?: 203, 'legacy_key' => 'shop',
            'labels_counted_since' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]) : null;

        // Same as before: door labels on the shop Zebra once it's set up, box labels in the office.
        DB::table('company_settings')->where('id', $settings->id)->update([
            'default_door_printer_id' => $shopId ?? $officeId,
            'default_box_printer_id' => $officeId ?? $shopId,
        ]);
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('label_printer_host')->nullable();
            $table->string('label_size', 8)->default('4x3');
            $table->string('shop_printer_host')->nullable();
            $table->string('shop_label_size', 8)->default('4x3');
            $table->unsignedSmallInteger('shop_printer_dpi')->default(203);
        });

        $office = DB::table('label_printers')->where('legacy_key', 'office')->first();
        $shop = DB::table('label_printers')->where('legacy_key', 'shop')->first();
        DB::table('company_settings')->update(array_filter([
            'label_printer_host' => $office?->host, 'label_size' => $office?->label_size,
            'shop_printer_host' => $shop?->host, 'shop_label_size' => $shop?->label_size, 'shop_printer_dpi' => $shop?->dpi,
        ], fn ($v) => $v !== null));

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('door_label_printer_id');
            $table->dropConstrainedForeignId('box_label_printer_id');
        });
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_door_printer_id');
            $table->dropConstrainedForeignId('default_box_printer_id');
        });
        Schema::dropIfExists('label_printers');
    }
};
