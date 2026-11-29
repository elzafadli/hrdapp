<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class AttendanceTolerance extends Model
{
    use HasFactory;

    protected $table = 'attendance_tolerances';

    protected $fillable = [
        'date',
        'tolerance_time',
        'company_id',
        'project_id',
        'reason',
        'notes',
        'auto_recalculate',
        'created_by',
        'is_active',
    ];

    protected $casts = [
        'date'             => 'date:Y-m-d',
        'company_id'       => 'integer',
        'project_id'       => 'integer',
        'auto_recalculate' => 'boolean',
        'is_active'        => 'boolean',
        'created_by'       => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Cari toleransi khusus untuk tanggal dan karyawan tertentu.
     * Prioritas:
     * 1. Company + Project
     * 2. Company saja
     * 3. Global (company_id & project_id null)
     */
    public static function getToleranceForDate(string|Carbon $date, $employee = null): ?self
    {
        if (!Schema::hasTable('attendance_tolerances')) {
            return null;
        }

        $dateStr = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        $query = self::where('date', $dateStr)
            ->where('is_active', true);

        if ($employee) {
            // Prioritas 1: Company + Project
            if (!empty($employee->company_id) && !empty($employee->project_id)) {
                $tolerance = (clone $query)
                    ->where('company_id', $employee->company_id)
                    ->where('project_id', $employee->project_id)
                    ->first();
                if ($tolerance) return $tolerance;
            }

            // Prioritas 2: Company saja
            if (!empty($employee->company_id)) {
                $tolerance = (clone $query)
                    ->where('company_id', $employee->company_id)
                    ->whereNull('project_id')
                    ->first();
                if ($tolerance) return $tolerance;
            }
        }

        // Prioritas 3: Global (berlaku untuk semua perusahaan)
        return (clone $query)
            ->whereNull('company_id')
            ->whereNull('project_id')
            ->first();
    }
}
