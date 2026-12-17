<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class AttendanceSetting extends Model
{
    use HasFactory;

    protected $table = 'attendance_settings';

    protected $fillable = [
        'company_id',
        'project_id',
        'office_name',
        'latitude',
        'longitude',
        'radius_meters',
        'allow_outside_radius',
    ];

    protected $casts = [
        'company_id'           => 'integer',
        'project_id'           => 'integer',
        'latitude'             => 'decimal:7',
        'longitude'            => 'decimal:7',
        'radius_meters'        => 'integer',
        'allow_outside_radius' => 'boolean',
    ];

    /**
     * Relasi ke Perusahaan (Company).
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * Relasi ke Proyek (Project).
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * Dapatkan setting presensi berdasarkan prioritas Employee:
     * 1. Prioritas Utama : Company & Project sesuai data karyawan
     * 2. Prioritas Kedua : Company saja (kantor pusat/cabang perusahaan tanpa project khusus)
     * 3. Prioritas Ketiga: Setting Global (Company & Project null)
     * 4. Fallback        : Setting pertama yang ada atau default dummy
     */
    public static function getSettingForEmployee($employee = null): self
    {
        if (!Schema::hasTable('attendance_settings')) {
            return self::defaultFallback();
        }

        $hasCompanyCol = Schema::hasColumn('attendance_settings', 'company_id');
        $hasProjectCol = Schema::hasColumn('attendance_settings', 'project_id');

        if ($employee && $hasCompanyCol) {
            // Prioritas 0: Cek Lokasi berdasarkan Tim Shift aktif karyawan (hari ini / tim yang diikuti)
            if ($hasProjectCol && method_exists($employee, 'getTeamShiftForDate')) {
                try {
                    $teamShift = $employee->getTeamShiftForDate();
                    $activeTeam = $teamShift?->team ?? $employee->shiftTeams()->where('shift_teams.is_active', true)->first();

                    if ($activeTeam) {
                        if (!empty($activeTeam->project_id)) {
                            $teamSetting = self::with(['company', 'project'])
                                ->where('project_id', $activeTeam->project_id)
                                ->when(!empty($activeTeam->company_id), fn($q) => $q->orderByRaw('CASE WHEN company_id = ? THEN 0 ELSE 1 END', [$activeTeam->company_id]))
                                ->first();
                            if ($teamSetting) {
                                return $teamSetting;
                            }
                        }

                        if (!empty($activeTeam->company_id)) {
                            $teamSetting = self::with(['company', 'project'])
                                ->where('company_id', $activeTeam->company_id)
                                ->whereNull('project_id')
                                ->first();
                            if ($teamSetting) {
                                return $teamSetting;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                }
            }

            // Prioritas 1: Project sesuai data karyawan (dengan atau tanpa company_id)
            if ($hasProjectCol && !empty($employee->project_id)) {
                $setting = self::with(['company', 'project'])
                    ->where('project_id', $employee->project_id)
                    ->when(!empty($employee->company_id), fn($q) => $q->orderByRaw('CASE WHEN company_id = ? THEN 0 ELSE 1 END', [$employee->company_id]))
                    ->first();
                if ($setting) {
                    return $setting;
                }
            }

            // Prioritas 2: Company saja (project_id null)
            if (!empty($employee->company_id)) {
                $query = self::with(['company', 'project'])->where('company_id', $employee->company_id);
                if ($hasProjectCol) {
                    $query->whereNull('project_id');
                }
                $setting = $query->first();
                if ($setting) {
                    return $setting;
                }
            }
        }

        // Prioritas 3: Setting Global (company_id null)
        if ($hasCompanyCol) {
            $general = self::with(['company', 'project'])->whereNull('company_id')->first();
            if ($general) {
                return $general;
            }
        }

        // Prioritas 4: Record pertama yang ada di tabel
        $first = self::with(['company', 'project'])->first();
        if ($first) {
            return $first;
        }

        return self::defaultFallback();
    }

    /**
     * Dapatkan seluruh daftar lokasi presensi yang diizinkan untuk karyawan:
     * - Lokasi utama (Tim Shift / Proyek karyawan)
     * - Lokasi Kantor Pusat perusahaan (company_id sama, project_id null) agar karyawan shift/proyek tetap bisa absen di kantor.
     */
    public static function getAllowedSettingsForEmployee($employee = null): \Illuminate\Support\Collection
    {
        $primary = self::getSettingForEmployee($employee);
        $settings = collect([$primary]);

        if (!$employee || !Schema::hasTable('attendance_settings')) {
            return $settings;
        }

        $hasCompanyCol = Schema::hasColumn('attendance_settings', 'company_id');
        $hasProjectCol = Schema::hasColumn('attendance_settings', 'project_id');

        if (!$hasCompanyCol || !$hasProjectCol) {
            return $settings;
        }

        $companyIds = collect([$employee->company_id])->filter();
        if (method_exists($employee, 'getTeamShiftForDate')) {
            try {
                $teamShift = $employee->getTeamShiftForDate();
                $activeTeam = $teamShift?->team ?? $employee->shiftTeams()->where('shift_teams.is_active', true)->first();
                if ($activeTeam && !empty($activeTeam->company_id)) {
                    $companyIds->push($activeTeam->company_id);
                }
            } catch (\Throwable $e) {
            }
        }
        $companyIds = $companyIds->unique()->values();

        if ($companyIds->isNotEmpty()) {
            $officeSettings = self::with(['company', 'project'])
                ->whereIn('company_id', $companyIds)
                ->whereNull('project_id')
                ->get();
            $settings = $settings->merge($officeSettings);
        }

        return $settings->unique(fn($item) => $item->id ?? spl_object_id($item))->values();
    }

    /**
     * Cek apakah titik lokasi ini merupakan lokasi proyek / tim shift (bukan kantor reguler).
     */
    public function isShiftLocation(): bool
    {
        return !empty($this->project_id);
    }

    /**
     * Konversi setting lokasi menjadi array ringan untuk konsumsi frontend Alpine.js.
     */
    public function toLocationOption(): array
    {
        return [
            'id'                   => $this->id,
            'office_name'          => $this->office_name ?? 'Kantor Pusat',
            'project_id'           => $this->project_id,
            'is_shift_location'    => $this->isShiftLocation(),
            'project_name'         => $this->project?->name,
            'company_name'         => $this->company?->name,
            'latitude'             => (float) ($this->latitude ?? 0),
            'longitude'            => (float) ($this->longitude ?? 0),
            'radius_meters'        => (int) ($this->radius_meters ?? 100),
            'allow_outside_radius' => (bool) ($this->allow_outside_radius ?? true),
        ];
    }

    /**
     * Dapatkan setting aktif atau default jika belum ada di database.
     * Kompatibel dengan pemanggilan legacy.
     */
    public static function getActiveSetting($employee = null): self
    {
        return self::getSettingForEmployee($employee);
    }

    /**
     * Objek fallback default jika belum ada data di database.
     */
    public static function defaultFallback(): self
    {
        $dummy = new self();
        $dummy->office_name = 'Kantor Pusat (Default)';
        $dummy->latitude = -6.2000000;
        $dummy->longitude = 106.8166660;
        $dummy->radius_meters = 150;
        $dummy->allow_outside_radius = true;
        return $dummy;
    }
}
