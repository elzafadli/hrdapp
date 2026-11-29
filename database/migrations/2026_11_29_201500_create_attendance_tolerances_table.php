<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('attendance_tolerances', function (Blueprint $table) {
            $table->id();
            $table->date('date')->comment('Tanggal berlakunya toleransi keterlambatan khusus / dispensasi');
            $table->time('tolerance_time')->comment('Batas jam toleransi keterlambatan (contoh: 09:00:00)');
            
            // Relasi opsional jika hanya berlaku untuk perusahaan atau proyek tertentu
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            
            // Alasan & catatan dispensasi
            $table->string('reason')->comment('Alasan dispensasi: misal Hujan Deras/Banjir, Kendala Sistem, dll.');
            $table->text('notes')->nullable()->comment('Catatan atau memo penjelasan tambahan dari HRD/Manajemen');
            
            // Opsi kalkulasi otomatis presensi eksisting pada tanggal tersebut
            $table->boolean('auto_recalculate')->default(true)->comment('Otomatis perbarui status presensi yang sudah tercatat pada tanggal tersebut');
            
            // Audit & Status
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Index pencarian cepat
            $table->index(['date', 'company_id', 'project_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_tolerances');
    }
};
