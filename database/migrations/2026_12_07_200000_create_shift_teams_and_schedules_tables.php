<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('shift_teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 50)->nullable()->unique();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('color', 30)->default('blue');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_team_id')->constrained('shift_teams')->cascadeOnDelete();
            $table->foreignId('emp_id')->constrained('emp_data')->cascadeOnDelete();
            $table->boolean('is_leader')->default(false);
            $table->timestamps();

            $table->unique(['shift_team_id', 'emp_id']);
        });

        Schema::create('shift_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('late_tolerance_minutes')->default(0);
            $table->boolean('is_overnight')->default(false);
            $table->string('color', 30)->default('sky');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_team_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_team_id')->constrained('shift_teams')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('shift_type_id')->nullable()->constrained('shift_types')->nullOnDelete();
            $table->string('shift_code', 20)->nullable();
            $table->boolean('is_off')->default(false);
            $table->string('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['shift_team_id', 'date']);
            $table->index(['date', 'shift_team_id']);
        });

        // Seed default shift types (Pagi & Malam)
        $now = now();
        DB::table('shift_types')->insert([
            [
                'code' => 'P',
                'name' => 'Pagi',
                'start_time' => '08:00:00',
                'end_time' => '20:15:00',
                'late_tolerance_minutes' => 0,
                'is_overnight' => false,
                'color' => 'sky',
                'description' => 'Shift Pagi (08:00 s/d 20:15, termasuk 15 menit serah terima jaga)',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'M',
                'name' => 'Malam',
                'start_time' => '20:00:00',
                'end_time' => '08:15:00',
                'late_tolerance_minutes' => 0,
                'is_overnight' => true,
                'color' => 'indigo',
                'description' => 'Shift Malam (20:00 s/d 08:15 keesokan hari, termasuk 15 menit serah terima jaga)',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shift_team_schedules');
        Schema::dropIfExists('shift_types');
        Schema::dropIfExists('shift_team_members');
        Schema::dropIfExists('shift_teams');
    }
};
