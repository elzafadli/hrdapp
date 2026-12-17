<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (!Schema::hasColumn('attendances', 'attendance_setting_id')) {
                    $table->unsignedBigInteger('attendance_setting_id')->nullable()->after('emp_id');
                }
                if (!Schema::hasColumn('attendances', 'schedule_mode')) {
                    $table->string('schedule_mode', 20)->nullable()->after('attendance_setting_id');
                }
                if (!Schema::hasColumn('attendances', 'shift_type_id')) {
                    $table->unsignedBigInteger('shift_type_id')->nullable()->after('schedule_mode');
                }
                if (!Schema::hasColumn('attendances', 'work_schedule_id')) {
                    $table->unsignedBigInteger('work_schedule_id')->nullable()->after('shift_type_id');
                }
                if (!Schema::hasColumn('attendances', 'check_in_location_name')) {
                    $table->string('check_in_location_name')->nullable()->after('check_in_distance');
                }
                if (!Schema::hasColumn('attendances', 'check_out_location_name')) {
                    $table->string('check_out_location_name')->nullable()->after('check_out_distance');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                $cols = array_filter([
                    Schema::hasColumn('attendances', 'attendance_setting_id') ? 'attendance_setting_id' : null,
                    Schema::hasColumn('attendances', 'schedule_mode') ? 'schedule_mode' : null,
                    Schema::hasColumn('attendances', 'shift_type_id') ? 'shift_type_id' : null,
                    Schema::hasColumn('attendances', 'work_schedule_id') ? 'work_schedule_id' : null,
                    Schema::hasColumn('attendances', 'check_in_location_name') ? 'check_in_location_name' : null,
                    Schema::hasColumn('attendances', 'check_out_location_name') ? 'check_out_location_name' : null,
                ]);
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
